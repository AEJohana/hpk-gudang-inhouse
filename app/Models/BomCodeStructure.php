<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BomCodeStructure extends Model
{
    use HasFactory;

    public const LEVEL_LABELS = [
        'A' => 'Level 1 — Assembly (A)',
        'S' => 'Level 2 — Sub Assembly (S)',
        'C' => 'Level 3 — Component (C)',
    ];

    protected $fillable = [
        'level_code',
        'sub_assembly_code',
        'name',
        'description',
        'total_length',
        'segments',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'total_length' => 'integer',
        'segments' => 'array',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('level_code')->orderBy('sub_assembly_code');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->ordered();
    }

    public function getLevelLabelAttribute(): string
    {
        return self::LEVEL_LABELS[$this->level_code] ?? ('Level ' . $this->level_code);
    }

    public function getIsCoreStaticAttribute(): bool
    {
        return in_array($this->level_code, ['A', 'C'], true) && $this->sub_assembly_code === null;
    }

    public function getComputedTotalLengthAttribute(): int
    {
        $segments = is_array($this->segments) ? $this->segments : [];
        $sum = 0;
        foreach ($segments as $seg) {
            $sum += (int) ($seg['length'] ?? 0);
        }

        return $sum;
    }
}
