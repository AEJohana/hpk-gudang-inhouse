<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class Component extends Model
{
    use HasFactory;

    protected $fillable = [
        'part_number',
        'name',
        'category',
        'sub_assembly_type',
        'component_category_id',
        'uom',
        'length_mm',
        'width_or_diameter_mm',
        'thickness_or_height_mm',
        'uom_id',
        'specification',
        'current_revision',
        'replaced_by_component_id',
        'minimum_stock',
        'maximum_stock',
        'default_location_id',
        'default_shelf_level',
        'default_slot_number',
        'image_path',
        'qr_code_payload',
        'is_active',
        'source',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'minimum_stock' => 'integer',
        'maximum_stock' => 'integer',
    ];

    public function defaultLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'default_location_id');
    }

    public function componentCategory(): BelongsTo
    {
        return $this->belongsTo(ComponentCategory::class, 'component_category_id');
    }

    public function categoryRelation(): BelongsTo
    {
        return $this->componentCategory();
    }

    public function uomRelation(): BelongsTo
    {
        return $this->belongsTo(Uom::class, 'uom_id');
    }

    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function ecrs(): HasMany
    {
        return $this->hasMany(Ecr::class);
    }

    public function replacedByComponent(): BelongsTo
    {
        return $this->belongsTo(Component::class, 'replaced_by_component_id');
    }

    public function workRequests(): HasMany
    {
        return $this->hasMany(WorkRequest::class);
    }

    public function scopeMasterCatalog($query)
    {
        return $query->where(function ($q) {
            $q->where('source', 'master')
              ->orWhereNull('source');
        });
    }

    public function scopeWrAdhoc($query)
    {
        return $query->where('source', 'wr_adhoc');
    }

    /**
     * Scope: Komponen yang stok fisiknya strictly berada di bawah batas minimum (Saldo < Saldo Minimum & minimum_stock > 0).
     */
    public function scopeLowStock($query)
    {
        return $query->where('minimum_stock', '>', 0)
            ->whereRaw('(SELECT COALESCE(SUM(quantity), 0) FROM stock_balances WHERE stock_balances.component_id = components.id) < components.minimum_stock');
    }

    public function getIsMasterAttribute(): bool
    {
        return ($this->source ?? 'master') === 'master';
    }

    public function getIsWrAdhocAttribute(): bool
    {
        return ($this->source ?? 'master') === 'wr_adhoc';
    }

    public function getTotalStockAttribute(): float
    {
        if (array_key_exists('total_stock_sum', $this->attributes)) {
            return (float) ($this->attributes['total_stock_sum'] ?? 0);
        }
        if ($this->relationLoaded('stockBalances')) {
            return (float) $this->stockBalances->sum('quantity');
        }
        return (float) $this->stockBalances()->sum('quantity');
    }

    public function getIsLowStockAttribute(): bool
    {
        if (empty($this->minimum_stock) || $this->minimum_stock <= 0) {
            return false;
        }
        return $this->total_stock < $this->minimum_stock;
    }

    public function getHasLocationAttribute(): bool
    {
        return !empty($this->default_location_id);
    }

    public function getDimensionFormattedAttribute(): string
    {
        $parts = [];
        if (!is_null($this->length_mm) && trim((string)$this->length_mm) !== '') {
            $p = trim((string)$this->length_mm);
            $parts[] = 'P: ' . (is_numeric(str_replace(',', '.', $p)) ? $p . 'mm' : $p);
        }
        if (!is_null($this->width_or_diameter_mm) && trim((string)$this->width_or_diameter_mm) !== '') {
            $ld = trim((string)$this->width_or_diameter_mm);
            $parts[] = 'L/D: ' . (is_numeric(str_replace(',', '.', $ld)) ? $ld . 'mm' : $ld);
        }
        if (!is_null($this->thickness_or_height_mm) && trim((string)$this->thickness_or_height_mm) !== '') {
            $t = trim((string)$this->thickness_or_height_mm);
            $parts[] = 'T: ' . (is_numeric(str_replace(',', '.', $t)) ? $t . 'mm' : $t);
        }

        return !empty($parts) ? implode(' x ', $parts) : '-';
    }

    public function getDefaultFullLocationCodeAttribute(): string
    {
        if (!$this->default_location_id && !$this->relationLoaded('defaultLocation')) {
            return '-';
        }
        $loc = $this->defaultLocation;
        if (!$loc) {
            return '-';
        }
        if (strtoupper((string) $loc->rack_code) === 'HOLDING') {
            return 'HOLDING';
        }
        $rackCode = $loc->clean_rack_code ?: 'R1';
        if ($loc->is_pallet) {
            return $rackCode;
        }
        $level = $this->default_shelf_level ?: 'L1';
        $levelNum = preg_replace('/[^0-9]/', '', $level) ?: '1';
        $slotNum = str_pad(preg_replace('/[^0-9]/', '', $this->default_slot_number ?: '01') ?: '01', 2, '0', STR_PAD_LEFT);
        return "{$rackCode}-L{$levelNum}-{$slotNum}";
    }

    public function getCategoryLabelAttribute(): string
    {
        if ($this->relationLoaded('componentCategory') && $this->componentCategory && !empty($this->componentCategory->name)) {
            return (string) $this->componentCategory->name;
        }

        if (empty($this->category)) {
            return 'Belum Dikategorikan';
        }

        return match($this->category) {
            'subframe' => 'Subframe',
            'assy' => 'Assy',
            'accessories' => 'Aksesoris',
            'pto' => 'PTO',
            'potong_chassis' => 'Potong Chassis',
            'spo' => 'SPO',
            // Legacy fallbacks
            'hydraulic' => 'Komponen Hidrolik & Presisi',
            'raw_material' => 'Raw Material Baja',
            'fastener' => 'Hardware & Fastener',
            'electrical' => 'Electrical & Lighting',
            'chemical_paint' => 'Chemical & Cat',
            default => ucfirst(str_replace('_', ' ', $this->category)),
        };
    }

    /**
     * Payload komposit QR Code: Nama Komponen ; Kode Komponen ; Kode Rak
     */
    public function getQrCompositePayloadAttribute(): string
    {
        $rackCode = 'Gudang HPK';
        if ($this->default_location_id || $this->relationLoaded('defaultLocation')) {
            $locCode = $this->default_full_location_code;
            if ($locCode !== '-') {
                $rackCode = $locCode;
            } elseif ($this->defaultLocation) {
                $rackCode = $this->defaultLocation->clean_rack_code ?: 'Gudang HPK';
            }
        }

        return "{$this->name};{$this->part_number};{$rackCode}";
    }

    public function getQrCodeSvgAttribute(): string
    {
        $payload = $this->qr_composite_payload;
        $options = new QROptions([
            'outputType' => QRCode::OUTPUT_MARKUP_SVG,
            'outputBase64' => false,
            'svgUseFill' => true,
            'addQuietzone' => true,
        ]);
        return (new QRCode($options))->render($payload);
    }

    public function getQrCodeDataUriAttribute(): string
    {
        $svg = $this->qr_code_svg;
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * Cari path file foto lokal fisik (di D:\Ali Magang\KOMPONEN atau uploads/)
     */
    public function getLocalPhotoFilePathAttribute(): ?string
    {
        if (empty($this->part_number)) {
            return null;
        }

        $storageService = new \App\Services\ComponentPhotoStorageService();
        return $storageService->findLocalPhoto($this->part_number, $this->image_path);
    }

    /**
     * Cek apakah gambar teknik berupa dokumen CAD PDF
     */
    public function getIsPdfDrawingAttribute(): bool
    {
        if ($this->image_path && str_ends_with(strtolower($this->image_path), '.pdf')) {
            return true;
        }

        $path = $this->local_photo_file_path ?: $this->image_path;
        if (!$path) {
            return false;
        }
        $ext = strtolower(pathinfo(parse_url($path, PHP_URL_PATH), PATHINFO_EXTENSION));
        return $ext === 'pdf';
    }

    /**
     * Get lightweight version string for browser cache-busting using in-memory DB timestamp.
     * Avoids synchronous SMB/filesystem I/O during SSR page rendering.
     */
    public function getPhotoVersionAttribute(): string
    {
        return (string) ($this->updated_at?->timestamp ?? '1');
    }

    public function getImageUrlAttribute(): string
    {
        // 1. Asynchronous Photo Streaming Route (Zero-Blocking Stream with Lightweight DB Cache-Buster)
        if ($this->id && \Illuminate\Support\Facades\Route::has('components.photo-stream')) {
            return route('components.photo-stream', [
                'component' => $this->id,
                'v' => $this->photo_version,
            ]);
        }

        // 2. Fallback: Google Drive URL lama (Hanya aktif jika COMPONENT_ENABLE_GDRIVE_FALLBACK=true)
        $enableGdriveFallback = false;
        if (function_exists('config') && app()->has('config')) {
            $enableGdriveFallback = (bool) config('services.components.enable_gdrive_fallback', false);
        } else {
            $enableGdriveFallback = filter_var(env('COMPONENT_ENABLE_GDRIVE_FALLBACK', false), FILTER_VALIDATE_BOOLEAN);
        }

        if ($enableGdriveFallback && $this->image_path) {
            if (str_starts_with($this->image_path, 'http://') || str_starts_with($this->image_path, 'https://')) {
                // If Google Drive link, convert to direct thumbnail URL
                if (preg_match('/(?:id=|file\/d\/)([a-zA-Z0-9_-]+)/', $this->image_path, $matches)) {
                    return "https://drive.google.com/thumbnail?id={$matches[1]}&sz=w800";
                }
                return $this->image_path;
            }

            if (file_exists(public_path($this->image_path))) {
                return asset($this->image_path);
            }
        }

        // 3. Default placeholder SVG (Pure Local Mode jika file fisik belum ada)
        return asset('images/placeholder_part.svg');
    }
}
