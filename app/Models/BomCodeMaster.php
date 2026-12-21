<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BomCodeMaster extends Model
{
    use HasFactory;

    protected $fillable = [
        'group_key',
        'code',
        'name',
        'description',
        'parent_group_key',
        'parent_code',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Definisi 9 grup kamus master kode BoM standar PT Hydraxle Perkasa (EPC-FO-018 Rev 0.3).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function groupDefinitions(): array
    {
        return [
            'karoseri' => [
                'label' => 'Tipe Karoseri',
                'short' => 'Karoseri',
                'code_length' => 2,
                'parent_group' => null,
                'parent_label' => null,
                'icon' => 'fa-truck',
                'color' => 'indigo',
                'stage1_badge' => 'Dropdown Untuk Unit',
                'description' => 'Tabel C — Kode 2 huruf tipe karoseri (DT, TK, SP). Dipakai di Level 1–2 sekaligus menjadi sumber dropdown "Untuk Unit" pada Tahap 1 Gudang.',
            ],
            'body' => [
                'label' => 'Tipe Body',
                'short' => 'Body',
                'code_length' => 2,
                'parent_group' => 'karoseri',
                'parent_label' => 'Tipe Karoseri',
                'icon' => 'fa-cube',
                'color' => 'sky',
                'stage1_badge' => null,
                'description' => 'Tabel E — Kode 2 karakter tipe body yang terikat pada Tipe Karoseri induk (mis. UT/KO/SE milik DT, TW–TL milik TK, HC–LR milik SP).',
            ],
            'sub_assembly' => [
                'label' => 'Tipe Sub Assembly',
                'short' => 'Sub Assembly',
                'code_length' => 2,
                'parent_group' => null,
                'parent_label' => null,
                'icon' => 'fa-layer-group',
                'color' => 'violet',
                'stage1_badge' => 'Dropdown Tahap 1',
                'description' => 'Tabel D & F — Kode 2 karakter kelompok Sub Assembly (SF, MF, SP, FP, RD, LO, SA, LH, ST, SR, SB). Menjadi sumber tunggal dropdown Tahap 1 Gudang.',
            ],
            'material' => [
                'label' => 'Tipe Material',
                'short' => 'Material',
                'code_length' => 2,
                'parent_group' => null,
                'parent_label' => null,
                'icon' => 'fa-cubes',
                'color' => 'emerald',
                'stage1_badge' => 'Saran Bahan Tahap 1',
                'description' => 'Tabel G — Kode 2 karakter jenis bahan dasar komponen Level 3 (P1–P5, PS, T1–T3, A1–A4, HA–HR, UN, IW, HE, HX, SI, KC) & saran bahan Tahap 1.',
            ],
            'hydraulic' => [
                'label' => 'Tipe Hidrolik',
                'short' => 'Hidrolik',
                'code_length' => 2,
                'parent_group' => null,
                'parent_label' => null,
                'icon' => 'fa-gears',
                'color' => 'amber',
                'stage1_badge' => null,
                'description' => 'Tabel I — Kode 2 karakter sistem hidrolik pada struktur Level 2 (D1 ADR 7, D2 ADR 15, D3 ADR 25 C).',
            ],
            'extra_material' => [
                'label' => 'Material Tambahan',
                'short' => 'Mat. Tambahan',
                'code_length' => 2,
                'parent_group' => null,
                'parent_label' => null,
                'icon' => 'fa-puzzle-piece',
                'color' => 'teal',
                'stage1_badge' => null,
                'description' => 'Tabel J — Kode 2 karakter penggunaan material tambahan Level 2 (KY Kayu, NA Tanpa material tambahan, CY Karet).',
            ],
            'chassis' => [
                'label' => 'Tipe Chassis',
                'short' => 'Chassis',
                'code_length' => 2,
                'parent_group' => null,
                'parent_label' => null,
                'icon' => 'fa-truck-front',
                'color' => 'blue',
                'stage1_badge' => null,
                'description' => 'Tabel K — Kode 2 karakter tipe chassis kendaraan (FI, HI, QU, MA, IS, MB, FA, HY, TA, KM, RE).',
            ],
            'variant' => [
                'label' => 'Varian Sub Assembly',
                'short' => 'Varian',
                'code_length' => 1,
                'parent_group' => null,
                'parent_label' => null,
                'icon' => 'fa-code-branch',
                'color' => 'fuchsia',
                'stage1_badge' => null,
                'description' => 'Pasal 4.2.3.3 — Kode 1 karakter varian Tipe Lodge (0 Standar; varian tambahan dapat ditambah sesuai lampiran).',
            ],
            'special_char' => [
                'label' => 'Karakter Spesial',
                'short' => 'Kar. Spesial',
                'code_length' => 1,
                'parent_group' => 'sub_assembly',
                'parent_label' => 'Tipe Sub Assembly',
                'icon' => 'fa-asterisk',
                'color' => 'rose',
                'stage1_badge' => null,
                'description' => 'Tabel L–P — Kode 1 karakter spesial per Sub Assembly (MF, SP/FP/RD, LO, SA, SR; kosongkan induk jika berlaku universal).',
            ],
        ];
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('code')->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->ordered();
    }

    public function scopeForGroup(Builder $query, string $groupKey): Builder
    {
        return $query->where('group_key', $groupKey);
    }
}
