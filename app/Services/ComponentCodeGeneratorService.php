<?php

namespace App\Services;

use App\Models\Component;
use App\Models\ComponentGeneratorItem;
use Illuminate\Support\Collection;

class ComponentCodeGeneratorService
{
    /**
     * Daftar saran bahan umum untuk form pengajuan demo.
     */
    public static function materialSuggestions(): array
    {
        return [
            'Plat Baja SS400',
            'Plat Baja ST37',
            'Plat Bordes',
            'Besi UNP',
            'Besi Siku (Angle Bar)',
            'Pipa Seamless',
            'Pipa Hollow',
            'As Bulat S45C',
            'Stainless Steel SUS 304',
            'Aluminium',
            'Karet / Seal',
            'Baut / Fastener',
            'Komponen Hidrolik',
            'Komponen Elektrikal',
        ];
    }

    /**
     * Hasilkan kode default sementara yang unik dan anti-bentrok.
     *
     * Catatan arsitektur:
     * Logika penomoran sengaja dipusatkan di method ini agar saat aturan kode resmi perusahaan
     * ditetapkan nanti, cukup memodifikasi method ini tanpa mengubah controller maupun UI.
     */
    public function generateDefaultCode(string $materialType = '', array $reservedCodes = []): string
    {
        $prefix = 'GEN-' . date('Ym') . '-';

        $existingItemCodes = ComponentGeneratorItem::where('generated_code', 'like', $prefix . '%')
            ->lockForUpdate()
            ->pluck('generated_code')
            ->all();

        $existingFinalCodes = ComponentGeneratorItem::where('final_code', 'like', $prefix . '%')
            ->lockForUpdate()
            ->pluck('final_code')
            ->all();

        $existingMasterCodes = Component::where('part_number', 'like', $prefix . '%')
            ->pluck('part_number')
            ->all();

        $taken = array_flip(array_unique(array_merge(
            $existingItemCodes,
            $existingFinalCodes,
            $existingMasterCodes,
            $reservedCodes
        )));

        $maxSeq = 0;
        foreach (array_keys($taken) as $code) {
            if (preg_match('/^' . preg_quote($prefix, '/') . '(\d+)$/', (string) $code, $m)) {
                $maxSeq = max($maxSeq, (int) $m[1]);
            }
        }

        $seq = $maxSeq + 1;
        do {
            $candidate = $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (isset($taken[$candidate]));

        return $candidate;
    }

    /**
     * Deteksi otomatis kemiripan kode atau nama komponen pada Master Komponen eksisting.
     */
    public function findPotentialDuplicates(string $code, string $name, int $limit = 5): Collection
    {
        $cleanCode = trim($code);
        $cleanName = trim($name);

        if ($cleanCode === '' && $cleanName === '') {
            return collect();
        }

        $keywords = collect(preg_split('/[\s\-\/_,]+/', $cleanName) ?: [])
            ->map(fn ($w) => trim((string) $w))
            ->filter(fn ($w) => mb_strlen($w) >= 3)
            ->take(3)
            ->values();

        return Component::masterCatalog()
            ->where(function ($q) use ($cleanCode, $cleanName, $keywords) {
                if ($cleanCode !== '') {
                    $q->where('part_number', $cleanCode)
                      ->orWhere('part_number', 'like', "%{$cleanCode}%");
                }
                if ($cleanName !== '') {
                    $q->orWhere('name', 'like', "%{$cleanName}%");
                }
                if ($keywords->count() >= 2) {
                    $q->orWhere(function ($kwQ) use ($keywords) {
                        foreach ($keywords as $kw) {
                            $kwQ->where('name', 'like', "%{$kw}%");
                        }
                    });
                }
            })
            ->with('defaultLocation')
            ->limit($limit)
            ->get();
    }
}
