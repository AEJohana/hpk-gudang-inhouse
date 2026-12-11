<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'transaction_id',
        'component_id',
        'from_location_id',
        'from_specific_code',
        'to_location_id',
        'to_specific_code',
        'quantity',
        'unit_price',
        'notes',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'unit_price' => 'decimal:2',
    ];

    public function getFromDisplayCodeAttribute(): string
    {
        if (!empty($this->from_specific_code)) {
            return trim((string) $this->from_specific_code);
        }

        if ($this->fromLocation) {
            return strtoupper((string) $this->fromLocation->rack_code) === 'HOLDING'
                ? 'HOLDING'
                : $this->fromLocation->clean_rack_code;
        }

        return 'Gudang';
    }

    public function getToDisplayCodeAttribute(): string
    {
        if (!empty($this->to_specific_code)) {
            return trim((string) $this->to_specific_code);
        }

        if ($this->toLocation) {
            return strtoupper((string) $this->toLocation->rack_code) === 'HOLDING'
                ? 'HOLDING'
                : $this->toLocation->clean_rack_code;
        }

        return 'Gudang';
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(Component::class);
    }

    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }
}
