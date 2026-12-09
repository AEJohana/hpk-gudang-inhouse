<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConsignedComponent extends Model
{
    use HasFactory;

    protected $fillable = [
        'component_name',
        'initial_quantity',
        'remaining_quantity',
        'uom',
        'storage_note',
        'photo_path',
        'depositor_name',
        'signature_path',
        'deposited_at',
        'status',
        'created_by',
    ];

    protected $casts = [
        'initial_quantity' => 'decimal:2',
        'remaining_quantity' => 'decimal:2',
        'deposited_at' => 'date',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function pickups(): HasMany
    {
        return $this->hasMany(ConsignedComponentPickup::class)->orderByDesc('picked_up_at')->orderByDesc('id');
    }

    public function getStatusBadgeAttribute(): array
    {
        return match ($this->status) {
            'stored' => [
                'label' => 'Dititipkan',
                'class' => 'bg-blue-50 text-blue-700 border-blue-200',
            ],
            'partial' => [
                'label' => 'Diambil Sebagian',
                'class' => 'bg-amber-50 text-amber-700 border-amber-200',
            ],
            'picked_up' => [
                'label' => 'Sudah Diambil',
                'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            ],
            default => [
                'label' => ucfirst((string) $this->status),
                'class' => 'bg-slate-100 text-slate-700 border-slate-200',
            ],
        };
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path ? asset($this->photo_path) : null;
    }

    public function getIsPdfPhotoAttribute(): bool
    {
        return $this->photo_path && str_ends_with(strtolower($this->photo_path), '.pdf');
    }

    public function getSignatureUrlAttribute(): ?string
    {
        return $this->signature_path ? asset($this->signature_path) : null;
    }
}
