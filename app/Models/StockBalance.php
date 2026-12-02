<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBalance extends Model
{
    use HasFactory;

    protected $fillable = [
        'component_id',
        'location_id',
        'quantity',
        'shelf_level',
        'slot_number',
        'specific_location_code',
        'batch_lot_number',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
    ];

    public function component(): BelongsTo
    {
        return $this->belongsTo(Component::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * Compute standardized location code: e.g. 1-R3-L3-05
     */
    public function getComputedLocationCodeAttribute(): string
    {
        if ($this->specific_location_code) {
            return $this->specific_location_code;
        }

        $loc = $this->location;
        if (!$loc) {
            return 'R1-L1-01';
        }

        return $loc->formatSpecificCode($this->shelf_level, $this->slot_number);
    }

    /**
     * Human-readable detail location text: e.g. "Rak 3, Lantai 3 di slot No. 5" or "Floor 1"
     */
    public function getDetailLocationLabelAttribute(): string
    {
        $loc = $this->location;
        if ($loc && $loc->is_pallet) {
            return $loc->clean_rack_code;
        }

        $rackName = $loc->rack_number ?? 'Rak 1';
        $levelNum = preg_replace('/[^0-9]/', '', $this->shelf_level ?? '1') ?: '1';
        $slotNum = preg_replace('/[^0-9]/', '', $this->slot_number ?? '1') ?: '1';

        return "{$rackName}, Lantai {$levelNum} di slot No. {$slotNum}";
    }
}
