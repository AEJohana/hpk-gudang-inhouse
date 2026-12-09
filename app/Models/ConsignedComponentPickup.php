<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsignedComponentPickup extends Model
{
    use HasFactory;

    protected $fillable = [
        'consigned_component_id',
        'quantity_taken',
        'picker_name',
        'signature_path',
        'picked_up_at',
        'notes',
        'recorded_by',
    ];

    protected $casts = [
        'quantity_taken' => 'decimal:2',
        'picked_up_at' => 'datetime',
    ];

    public function consignedComponent(): BelongsTo
    {
        return $this->belongsTo(ConsignedComponent::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function getSignatureUrlAttribute(): ?string
    {
        return $this->signature_path ? asset($this->signature_path) : null;
    }
}
