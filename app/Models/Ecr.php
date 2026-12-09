<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ecr extends Model
{
    use HasFactory;

    protected $fillable = [
        'ecr_number',
        'revision_code',
        'component_id',
        'title',
        'revision_type', // spec_change, part_replacement, discontinue
        'old_name',
        'new_name',
        'old_dimensions',
        'new_dimensions',
        'old_specification',
        'new_specification',
        'reason',
        'document_path',
        'old_document_path',
        'apply_document_to_master',
        'replacement_component_id',
        'stock_policy', // run_out, immediate_scrap, rework
        'impact_snapshot',
        'status', // submitted, approved, rejected
        'requested_by',
        'approved_by',
        'approval_notes',
        'approved_at',
    ];

    protected $casts = [
        'old_dimensions' => 'array',
        'new_dimensions' => 'array',
        'impact_snapshot' => 'array',
        'apply_document_to_master' => 'boolean',
        'approved_at' => 'datetime',
    ];

    public function component(): BelongsTo
    {
        return $this->belongsTo(Component::class);
    }

    public function replacementComponent(): BelongsTo
    {
        return $this->belongsTo(Component::class, 'replacement_component_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by')->withTrashed();
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    public function getStatusBadgeAttribute(): array
    {
        return match($this->status) {
            'submitted' => ['label' => 'Menunggu Persetujuan', 'class' => 'bg-amber-100 text-amber-800 border-amber-300'],
            'approved' => ['label' => 'Disetujui', 'class' => 'bg-emerald-100 text-emerald-800 border-emerald-300'],
            'rejected' => ['label' => 'Ditolak', 'class' => 'bg-rose-100 text-rose-800 border-rose-300'],
            default => ['label' => ucfirst((string) $this->status), 'class' => 'bg-gray-100 text-gray-800 border-gray-300'],
        };
    }

    public function getRevisionTypeLabelAttribute(): string
    {
        return match($this->revision_type) {
            'spec_change' => 'Revisi Nama / Dimensi / CAD',
            'part_replacement' => 'Pergantian Part Alternatif',
            'discontinue' => 'Penghentian Komponen (Discontinue)',
            default => ucfirst((string) $this->revision_type),
        };
    }

    public function getStockPolicyLabelAttribute(): string
    {
        return match($this->stock_policy) {
            'run_out' => 'Habiskan Stok Lama (Run-Out)',
            'immediate_scrap' => 'Langsung Scrap / Disposal',
            'rework' => 'Rework di Workshop',
            default => ucfirst((string) $this->stock_policy),
        };
    }

    public function getIsPdfDocumentAttribute(): bool
    {
        return $this->document_path && str_ends_with(strtolower($this->document_path), '.pdf');
    }

    public function getIsImageDocumentAttribute(): bool
    {
        if (!$this->document_path) {
            return false;
        }
        $ext = strtolower(pathinfo($this->document_path, PATHINFO_EXTENSION));
        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'], true);
    }
}
