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

    public function getCurrentStepNumberAttribute(): int
    {
        return match ($this->status) {
            'submitted' => 2,
            'pending_head_approval' => 3,
            'approved_engineering' => 4,
            'completed', 'closed_rejected' => 5,
            default => 1,
        };
    }

    public function getIsFinalAttribute(): bool
    {
        return in_array($this->status, ['completed', 'closed_rejected'], true);
    }

    public function getWaitingStageLabelAttribute(): string
    {
        return match ($this->status) {
            'submitted' => 'Menunggu Cek Engineering',
            'pending_head_approval' => 'Menunggu Approval Ka. Eng',
            'approved_engineering' => 'Menunggu Finalisasi Gudang',
            'completed' => 'Selesai (Terdaftar Master)',
            'closed_rejected' => 'Ditutup (Tidak Disetujui)',
            default => ucfirst((string) $this->status),
        };
    }

    public function getItemProgressSummaryAttribute(): array
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();

        $total = $items->count();
        $pendingEng = $items->where('item_status', 'pending_engineering')->count();
        $verified = $items->where('item_status', 'verified_engineering')->count();
        $eliminated = $items->where('item_status', 'eliminated_duplicate')->count();
        $approvedHead = $items->where('item_status', 'approved_head')->count();
        $rejectedHead = $items->where('item_status', 'rejected_head')->count();
        $registered = $items->where('item_status', 'registered')->count();

        return [
            'total' => $total,
            'pending_eng' => $pendingEng,
            'checked_eng' => $total - $pendingEng,
            'verified' => $verified,
            'eliminated' => $eliminated,
            'approved_head' => $approvedHead,
            'rejected_head' => $rejectedHead,
            'registered' => $registered,
            'approved_total' => $approvedHead + $registered,
            'discarded_total' => $eliminated + $rejectedHead,
        ];
    }

    public function getAvailableActionForUser(?User $user): ?array
    {
        if (!$user) {
            return null;
        }

        $p = $this->item_progress_summary;

        if ($this->status === 'submitted' && $user->can('generator-komponen.verify')) {
            return [
                'mode' => 'verify',
                'label' => "Cek Engineering ({$p['checked_eng']}/{$p['total']})",
                'short_label' => 'Cek Engineering',
                'cta_label' => 'Mulai Verifikasi Engineering',
                'icon' => 'fa-magnifying-glass-chart',
                'color' => 'amber',
                'description' => 'Cek kode & nama di ERP, upload foto/CAD resmi, atau eliminasi item duplikat.',
            ];
        }

        if ($this->status === 'pending_head_approval' && $user->can('generator-komponen.approve')) {
            return [
                'mode' => 'approve',
                'label' => "Approval Ka. Eng ({$p['verified']} lolos)",
                'short_label' => 'Approval Ka. Eng',
                'cta_label' => 'Buka Panel Approval',
                'icon' => 'fa-user-check',
                'color' => 'purple',
                'description' => 'Tinjau hasil verifikasi Engineering & berikan keputusan Setujui atau Tolak per item.',
            ];
        }

        if ($this->status === 'approved_engineering' && $user->can('generator-komponen.finalize')) {
            return [
                'mode' => 'finalize',
                'label' => "Finalisasi Master ({$p['registered']}/{$p['approved_total']})",
                'short_label' => 'Finalisasi Master',
                'cta_label' => 'Lengkapi & Sahkan Master',
                'icon' => 'fa-boxes-packing',
                'color' => 'blue',
                'description' => 'Lengkapi kategori, satuan (UoM), safety stock, & lokasi rak lalu sahkan ke Master.',
            ];
        }

        return null;
    }
}
