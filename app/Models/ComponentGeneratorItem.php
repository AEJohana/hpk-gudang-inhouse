<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComponentGeneratorItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'batch_id',
        'requested_name',
        'material_type',
        'length_mm',
        'width_or_diameter_mm',
        'thickness_or_height_mm',
        'requester_notes',
        'generated_code',
        'final_code',
        'final_name',
        'photo_path',
        'duplicate_reference_component_id',
        'engineering_notes',
        'head_approval_notes',
        'category',
        'sub_assembly_type',
        'unit_type',
        'bom_level',
        'bom_sub_assembly_code',
        'bom_segments_payload',
        'uom',
        'minimum_stock',
        'default_location_id',
        'default_shelf_level',
        'default_slot_number',
        'warehouse_notes',
        'finalized_by',
        'finalized_at',
        'registered_component_id',
        'item_status', // pending_engineering, verified_engineering, eliminated_duplicate, approved_head, rejected_head, registered
    ];

    protected $casts = [
        'minimum_stock' => 'integer',
        'finalized_at' => 'datetime',
        'bom_segments_payload' => 'array',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ComponentGeneratorBatch::class, 'batch_id');
    }

    public function duplicateReferenceComponent(): BelongsTo
    {
        return $this->belongsTo(Component::class, 'duplicate_reference_component_id');
    }

    public function registeredComponent(): BelongsTo
    {
        return $this->belongsTo(Component::class, 'registered_component_id');
    }

    public function defaultLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'default_location_id');
    }

    public function finalizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by')->withTrashed();
    }

    public function getEffectiveCodeAttribute(): string
    {
        return trim((string) ($this->final_code ?: $this->generated_code));
    }

    public function getEffectiveNameAttribute(): string
    {
        return trim((string) ($this->final_name ?: $this->requested_name));
    }

    public function getDimensionsSummaryAttribute(): string
    {
        $parts = [];
        if (!empty($this->length_mm)) {
            $parts[] = 'P:' . $this->length_mm;
        }
        if (!empty($this->width_or_diameter_mm)) {
            $parts[] = 'L/D:' . $this->width_or_diameter_mm;
        }
        if (!empty($this->thickness_or_height_mm)) {
            $parts[] = 'T:' . $this->thickness_or_height_mm;
        }

        return !empty($parts) ? implode(' × ', $parts) . ' mm' : '-';
    }

    public function getDimensionsCombinedAttribute(): string
    {
        $tokens = [];
        foreach ([$this->length_mm, $this->width_or_diameter_mm, $this->thickness_or_height_mm] as $val) {
            $trimmed = trim((string) ($val ?? ''));
            if ($trimmed !== '') {
                $tokens[] = $trimmed;
            }
        }

        return !empty($tokens) ? implode(' × ', $tokens) . ' mm' : '-';
    }

    public function getCategoryLabelAttribute(): string
    {
        $raw = trim((string) ($this->category ?? ''));
        if ($raw === '') {
            return '-';
        }

        $key = strtolower($raw);
        $fallback = [
            'subframe' => 'Subframe',
            'assy' => 'Assy',
            'accessories' => 'Aksesoris',
            'pto' => 'PTO',
            'potong_chassis' => 'Potong Chassis',
            'spo' => 'SPO',
            'hydraulic' => 'Komponen Hidrolik & Presisi',
            'raw_material' => 'Raw Material Baja',
            'fastener' => 'Hardware & Fastener',
            'electrical' => 'Electrical & Lighting',
            'chemical_paint' => 'Chemical & Cat',
        ];

        if (isset($fallback[$key])) {
            return $fallback[$key];
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('component_categories')) {
            $matched = ComponentCategory::whereRaw('LOWER(code) = ?', [$key])
                ->orWhereRaw('LOWER(name) = ?', [$key])
                ->value('name');
            if ($matched) {
                return (string) $matched;
            }
        }

        return ucfirst(str_replace('_', ' ', $raw));
    }

    public function getPhotoUrlAttribute(): ?string
    {
        if (!$this->photo_path) {
            return null;
        }

        $normalized = ltrim(str_replace('\\', '/', trim($this->photo_path)), '/');
        if (is_file(public_path($normalized))) {
            return asset($normalized);
        }

        if ($this->registered_component_id && $this->relationLoaded('registeredComponent') && $this->registeredComponent) {
            return $this->registeredComponent->image_url;
        }

        return asset($normalized);
    }

    public function getIsPdfPhotoAttribute(): bool
    {
        return $this->photo_path && str_ends_with(strtolower($this->photo_path), '.pdf');
    }

    public function getStatusBadgeAttribute(): array
    {
        return match ($this->item_status) {
            'pending_engineering' => ['label' => 'Belum Dicek Eng', 'class' => 'bg-amber-100 text-amber-800 border-amber-300'],
            'verified_engineering' => ['label' => 'Lolos Verifikasi Eng', 'class' => 'bg-indigo-100 text-indigo-800 border-indigo-300'],
            'eliminated_duplicate' => ['label' => 'Dieliminasi (Sudah Ada)', 'class' => 'bg-rose-100 text-rose-800 border-rose-300'],
            'approved_head' => ['label' => 'Disetujui Ka. Eng', 'class' => 'bg-blue-100 text-blue-800 border-blue-300'],
            'rejected_head' => ['label' => 'Ditolak Ka. Eng', 'class' => 'bg-rose-100 text-rose-800 border-rose-300'],
            'registered' => ['label' => 'Terdaftar di Master', 'class' => 'bg-emerald-100 text-emerald-800 border-emerald-300'],
            default => ['label' => ucfirst((string) $this->item_status), 'class' => 'bg-slate-100 text-slate-700 border-slate-300'],
        };
    }
}
