<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ComponentGeneratorBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'batch_number',
        'title',
        'notes',
        'status', // submitted, pending_head_approval, approved_engineering, completed, closed_rejected
        'requested_by',
        'engineering_checked_by',
        'engineering_checked_at',
        'head_approved_by',
        'head_approved_at',
        'head_summary_notes',
    ];

    protected $casts = [
        'engineering_checked_at' => 'datetime',
        'head_approved_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(ComponentGeneratorItem::class, 'batch_id')->orderBy('id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by')->withTrashed();
    }

    public function engineeringCheckedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'engineering_checked_by')->withTrashed();
    }

    public function headApprovedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_approved_by')->withTrashed();
    }

    public function getStatusBadgeAttribute(): array
    {
        return match ($this->status) {
            'submitted' => ['label' => 'Menunggu Cek Engineering', 'class' => 'bg-amber-100 text-amber-800 border-amber-300'],
            'pending_head_approval' => ['label' => 'Menunggu Approval Ka. Eng', 'class' => 'bg-purple-100 text-purple-800 border-purple-300'],
            'approved_engineering' => ['label' => 'Menunggu Finalisasi Gudang', 'class' => 'bg-blue-100 text-blue-800 border-blue-300'],
            'completed' => ['label' => 'Selesai (Terdaftar Master)', 'class' => 'bg-emerald-100 text-emerald-800 border-emerald-300'],
            'closed_rejected' => ['label' => 'Ditutup (Ditolak / Duplikat)', 'class' => 'bg-rose-100 text-rose-800 border-rose-300'],
            default => ['label' => ucfirst((string) $this->status), 'class' => 'bg-slate-100 text-slate-700 border-slate-300'],
        };
    }
}
