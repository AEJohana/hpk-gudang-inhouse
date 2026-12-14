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
     * Normalisasi satu token dimensi (P / L / T) agar format lapangan seragam:
     * "600", "600.0", "600mm", "⌀ 600" -> "600"
     * "8,50 mm" -> "8.5"
     * "Pejal" -> "pejal"
     */
    public function normalizeDimensionToken(?string $raw): string
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '' || $val === '-' || $val === '—') {
            return '';
        }

        $val = mb_strtolower($val);
        // Hapus awalan label atau simbol diameter umum
        $val = preg_replace('/^(?:p|l\/d|l|d|t|dia|phi)\s*[:=]?\s*/u', '', $val) ?? $val;
        $val = str_replace(['⌀', 'ø', 'Ø', 'φ'], '', $val);
        // Hapus akhiran satuan mm
        $val = preg_replace('/\s*mm\b/u', '', $val) ?? $val;
        $val = trim((string) preg_replace('/\s+/', ' ', $val));

        if ($val === '' || $val === '-') {
            return '';
        }

        $numericCandidate = str_replace(',', '.', str_replace(' ', '', $val));
        if (is_numeric($numericCandidate)) {
            $num = (float) $numericCandidate;
            if (abs($num) < 0.00001) {
                return '0';
            }
            $formatted = rtrim(rtrim(number_format($num, 4, '.', ''), '0'), '.');
            return $formatted === '-0' ? '0' : $formatted;
        }

        return $val;
    }

    /**
     * Susun signature dimensi gabungan P x L x T (termasuk varian P/L tertukar).
     *
     * @return array{
     *     p: string,
     *     l: string,
     *     t: string,
     *     filled_count: int,
     *     is_complete: bool,
     *     exact: ?string,
     *     swapped: ?string,
     *     display: string
     * }
     */
    public function buildDimensionSignature(?string $p, ?string $l, ?string $t): array
    {
        $np = $this->normalizeDimensionToken($p);
        $nl = $this->normalizeDimensionToken($l);
        $nt = $this->normalizeDimensionToken($t);

        $filledCount = (int) ($np !== '') + (int) ($nl !== '') + (int) ($nt !== '');
        $isComplete = $np !== '' && $nl !== '' && $nt !== '';

        return [
            'p' => $np,
            'l' => $nl,
            't' => $nt,
            'filled_count' => $filledCount,
            'is_complete' => $isComplete,
            'exact' => $isComplete ? "{$np}|{$nl}|{$nt}" : null,
            'swapped' => $isComplete ? "{$nl}|{$np}|{$nt}" : null,
            'display' => $this->formatCombinedDimensions($p, $l, $t),
        ];
    }

    /**
     * Format dimensi gabungan ringkas "P × L × T mm" untuk tampilan UI.
     */
    public function formatCombinedDimensions(?string $p, ?string $l, ?string $t): string
    {
        $tokens = [];
        foreach ([$p, $l, $t] as $val) {
            $trimmed = trim((string) ($val ?? ''));
            if ($trimmed !== '') {
                $tokens[] = $trimmed;
            }
        }

        return !empty($tokens) ? implode(' × ', $tokens) . ' mm' : '-';
    }

    /**
     * Cek apakah signature dimensi input cocok dengan kandidat (exact P×L×T, P/L tertukar,
     * atau 2 dimensi P×L sama persis ketika tebal/tinggi kandidat kosong & input non-numerik seperti "pejal").
     */
    public function isDimensionSignatureMatch(array $inputSig, array $candidateSig): bool
    {
        if (!$inputSig['is_complete']) {
            return false;
        }

        if ($candidateSig['is_complete']) {
            return $candidateSig['exact'] === $inputSig['exact']
                || $candidateSig['exact'] === $inputSig['swapped'];
        }

        // Kasus komponen poros/pejal lama di Master yang kolom T-nya kosong, sedangkan input menulis T="Pejal"
        if (
            $candidateSig['p'] !== ''
            && $candidateSig['l'] !== ''
            && $candidateSig['t'] === ''
            && !is_numeric($inputSig['t'])
        ) {
            $pairExact = $candidateSig['p'] === $inputSig['p'] && $candidateSig['l'] === $inputSig['l'];
            $pairSwapped = $candidateSig['p'] === $inputSig['l'] && $candidateSig['l'] === $inputSig['p'];
            return $pairExact || $pairSwapped;
        }

        return false;
    }

    /**
     * Deteksi kemiripan komponen real-time (Tahap 1 & Tahap 2) berdasarkan:
     * 1) Nama komponen
     * 2) Dimensi gabungan P × L × T
     * 3) Kode komponen (opsional, untuk Tahap 2)
     *
     * Memeriksa Master Komponen (strictly masterCatalog(), bebas wr_adhoc sesuai Guardrail #7)
     * serta antrean pengajuan aktif pada Generator Komponen lain.
     *
     * @return array{
     *     master_matches: array<int, array<string, mixed>>,
     *     pending_matches: array<int, array<string, mixed>>,
     *     dimension_query_display: string
     * }
     */
    public function findSimilarComponents(
        string $name,
        ?string $lengthMm = null,
        ?string $widthMm = null,
        ?string $thicknessMm = null,
        string $code = '',
        int $limit = 6,
        bool $includePending = true,
        ?int $excludeBatchId = null
    ): array {
        $cleanName = trim($name);
        $cleanCode = trim($code);
        $inputSig = $this->buildDimensionSignature($lengthMm, $widthMm, $thicknessMm);
        $hasNameQuery = mb_strlen($cleanName) >= 2;
        $hasCodeQuery = $cleanCode !== '';
        $hasDimQuery = $inputSig['is_complete'];

        if (!$hasNameQuery && !$hasDimQuery && !$hasCodeQuery) {
            return [
                'master_matches' => [],
                'pending_matches' => [],
                'dimension_query_display' => $inputSig['display'],
            ];
        }

        $nameKeywords = $this->extractMeaningfulKeywords($cleanName);

        // 1. Query Master Komponen Resmi (Strictly masterCatalog — isolasi 100% wr_adhoc)
        $masterCandidates = Component::masterCatalog()
            ->where(function ($q) use ($cleanCode, $cleanName, $nameKeywords, $inputSig, $hasCodeQuery, $hasNameQuery, $hasDimQuery) {
                if ($hasCodeQuery) {
                    $q->orWhere('part_number', $cleanCode)
                        ->orWhere('part_number', 'like', "%{$cleanCode}%");
                }
                if ($hasNameQuery) {
                    $q->orWhere('name', 'like', "%{$cleanName}%");
                    if ($nameKeywords->isNotEmpty()) {
                        if ($nameKeywords->count() >= 2) {
                            $q->orWhere(function ($kwQ) use ($nameKeywords) {
                                foreach ($nameKeywords->take(2) as $kw) {
                                    $kwQ->where('name', 'like', "%{$kw}%");
                                }
                            });
                        }
                        foreach ($nameKeywords->take(3) as $kw) {
                            if (mb_strlen($kw) >= 4) {
                                $q->orWhere('name', 'like', "%{$kw}%");
                            }
                        }
                    }
                }
                if ($hasDimQuery) {
                    $q->orWhere(function ($dimQ) use ($inputSig) {
                        $this->applyDimensionPreFilter($dimQ, $inputSig);
                    });
                }
            })
            ->with(['defaultLocation', 'componentCategory'])
            ->withSum('stockBalances as total_stock_sum', 'quantity')
            ->limit(80)
            ->get();

        $masterScored = [];
        foreach ($masterCandidates as $comp) {
            $eval = $this->evaluateSimilarity(
                $cleanName,
                $nameKeywords,
                $inputSig,
                $cleanCode,
                (string) $comp->name,
                $comp->length_mm,
                $comp->width_or_diameter_mm,
                $comp->thickness_or_height_mm,
                (string) $comp->part_number
            );

            if ($eval === null) {
                continue;
            }

            $masterScored[] = [
                'id' => $comp->id,
                'part_number' => $comp->part_number,
                'name' => $comp->name,
                'dimensions_combined' => $this->formatCombinedDimensions(
                    $comp->length_mm,
                    $comp->width_or_diameter_mm,
                    $comp->thickness_or_height_mm
                ),
                'dimension_formatted' => $comp->dimension_formatted,
                'category' => $comp->category,
                'category_label' => $comp->category_label,
                'sub_assembly_type' => $comp->sub_assembly_type,
                'location_code' => $comp->default_full_location_code,
                'total_stock' => $comp->total_stock,
                'uom' => $comp->uom ?: 'Pcs',
                'image_url' => $comp->image_url,
                'is_pdf' => (bool) ($comp->image_path && str_ends_with(strtolower((string) $comp->image_path), '.pdf')),
                'detail_url' => \Illuminate\Support\Facades\Route::has('components.show') ? route('components.show', $comp) : null,
                'match_type' => $eval['match_type'],
                'match_label' => $eval['match_label'],
                'score' => $eval['score'],
                '_model' => $comp,
            ];
        }

        usort($masterScored, function (array $a, array $b) {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }
            return strcmp((string) $a['name'], (string) $b['name']);
        });

        $masterMatches = array_map(function (array $row) {
            unset($row['_model']);
            return $row;
        }, array_slice($masterScored, 0, $limit));

        // 2. Query Batch Pengajuan Generator Aktif Lain (pencegahan double submit lintas staff)
        $pendingMatches = [];
        if ($includePending && \Illuminate\Support\Facades\Schema::hasTable('component_generator_items')) {
            $pendingQuery = ComponentGeneratorItem::query()
                ->whereIn('item_status', ['pending_engineering', 'verified_engineering', 'approved_head'])
                ->with('batch')
                ->where(function ($q) use ($cleanCode, $cleanName, $nameKeywords, $inputSig, $hasCodeQuery, $hasNameQuery, $hasDimQuery) {
                    if ($hasCodeQuery) {
                        $q->orWhere('generated_code', 'like', "%{$cleanCode}%")
                            ->orWhere('final_code', 'like', "%{$cleanCode}%");
                    }
                    if ($hasNameQuery) {
                        $q->orWhere('requested_name', 'like', "%{$cleanName}%")
                            ->orWhere('final_name', 'like', "%{$cleanName}%");
                        foreach ($nameKeywords->take(3) as $kw) {
                            if (mb_strlen($kw) >= 4) {
                                $q->orWhere('requested_name', 'like', "%{$kw}%")
                                    ->orWhere('final_name', 'like', "%{$kw}%");
                            }
                        }
                    }
                    if ($hasDimQuery) {
                        $q->orWhere(function ($dimQ) use ($inputSig) {
                            $this->applyDimensionPreFilter($dimQ, $inputSig);
                        });
                    }
                })
                ->limit(40);

            if ($excludeBatchId !== null) {
                $pendingQuery->where('batch_id', '!=', $excludeBatchId);
            }

            $pendingScored = [];
            foreach ($pendingQuery->get() as $pItem) {
                $eval = $this->evaluateSimilarity(
                    $cleanName,
                    $nameKeywords,
                    $inputSig,
                    $cleanCode,
                    $pItem->effective_name,
                    $pItem->length_mm,
                    $pItem->width_or_diameter_mm,
                    $pItem->thickness_or_height_mm,
                    $pItem->effective_code
                );

                if ($eval === null) {
                    continue;
                }

                $pendingScored[] = [
                    'item_id' => $pItem->id,
                    'batch_id' => $pItem->batch_id,
                    'batch_number' => $pItem->batch?->batch_number ?? ('#' . $pItem->batch_id),
                    'code' => $pItem->effective_code,
                    'name' => $pItem->effective_name,
                    'dimensions_combined' => $pItem->dimensions_combined,
                    'category_label' => $pItem->category_label,
                    'sub_assembly_type' => $pItem->sub_assembly_type,
                    'status_label' => $pItem->status_badge['label'] ?? $pItem->item_status,
                    'match_type' => $eval['match_type'],
                    'match_label' => $eval['match_label'],
                    'score' => $eval['score'],
                ];
            }

            usort($pendingScored, fn (array $a, array $b) => $b['score'] <=> $a['score']);
            $pendingMatches = array_slice($pendingScored, 0, 4);
        }

        return [
            'master_matches' => $masterMatches,
            'pending_matches' => $pendingMatches,
            'dimension_query_display' => $inputSig['display'],
        ];
    }

    /**
     * Deteksi otomatis kemiripan kode, nama, atau dimensi P×L×T komponen pada Master Komponen eksisting (Tahap 2 Engineering).
     */
    public function findPotentialDuplicates(
        string $code,
        string $name,
        int $limit = 5,
        ?string $lengthMm = null,
        ?string $widthMm = null,
        ?string $thicknessMm = null
    ): Collection {
        $result = $this->findSimilarComponents(
            name: $name,
            lengthMm: $lengthMm,
            widthMm: $widthMm,
            thicknessMm: $thicknessMm,
            code: $code,
            limit: $limit,
            includePending: false
        );

        $matches = $result['master_matches'];
        if (empty($matches)) {
            return collect();
        }

        $ids = array_column($matches, 'id');
        $metaById = [];
        foreach ($matches as $row) {
            $metaById[$row['id']] = $row;
        }

        $models = Component::masterCatalog()
            ->whereIn('id', $ids)
            ->with(['defaultLocation', 'componentCategory'])
            ->get()
            ->keyBy('id');

        $ordered = collect();
        foreach ($ids as $id) {
            if (!$models->has($id)) {
                continue;
            }
            /** @var Component $comp */
            $comp = $models->get($id);
            $comp->setAttribute('duplicate_match_type', $metaById[$id]['match_type']);
            $comp->setAttribute('duplicate_match_label', $metaById[$id]['match_label']);
            $comp->setAttribute('duplicate_dimensions_combined', $metaById[$id]['dimensions_combined']);
            $ordered->push($comp);
        }

        return $ordered;
    }

    protected function extractMeaningfulKeywords(string $name): Collection
    {
        $stopWords = ['dan', 'untuk', 'yang', 'dari', 'pada', 'dengan', 'the', 'for', 'and', 'part', 'komponen'];

        return collect(preg_split('/[\s\-\/_,().]+/', mb_strtolower(trim($name))) ?: [])
            ->map(fn ($w) => trim((string) $w))
            ->filter(fn ($w) => mb_strlen($w) >= 3 && !in_array($w, $stopWords, true))
            ->unique()
            ->values();
    }

    protected function normalizeNameForCompare(string $name): string
    {
        $clean = mb_strtolower(trim($name));
        $clean = preg_replace('/[^a-z0-9\s]+/u', ' ', $clean) ?? $clean;
        return trim((string) preg_replace('/\s+/', ' ', $clean));
    }

    protected function applyDimensionPreFilter($query, array $inputSig): void
    {
        $variants = static function (string $token): array {
            $list = [$token];
            if (str_contains($token, '.')) {
                $list[] = str_replace('.', ',', $token);
            }
            return array_unique($list);
        };

        $pVariants = $variants($inputSig['p']);
        $lVariants = $variants($inputSig['l']);
        $tVariants = $variants($inputSig['t']);

        $query->where(function ($pQ) use ($pVariants) {
            foreach ($pVariants as $v) {
                $pQ->orWhere('length_mm', 'like', "%{$v}%")
                    ->orWhere('width_or_diameter_mm', 'like', "%{$v}%");
            }
        })->where(function ($lQ) use ($lVariants) {
            foreach ($lVariants as $v) {
                $lQ->orWhere('width_or_diameter_mm', 'like', "%{$v}%")
                    ->orWhere('length_mm', 'like', "%{$v}%");
            }
        })->where(function ($tQ) use ($tVariants, $inputSig) {
            foreach ($tVariants as $v) {
                $tQ->orWhere('thickness_or_height_mm', 'like', "%{$v}%");
            }
            if (!is_numeric($inputSig['t'])) {
                $tQ->orWhereNull('thickness_or_height_mm')
                    ->orWhere('thickness_or_height_mm', '');
            }
        });
    }

    /**
     * Evaluasi dan beri skor kecocokan antara input pengajuan dan satu kandidat.
     *
     * @return array{match_type: string, match_label: string, score: int}|null
     */
    protected function evaluateSimilarity(
        string $inputName,
        Collection $inputKeywords,
        array $inputSig,
        string $inputCode,
        string $candidateName,
        ?string $candidateLength,
        ?string $candidateWidth,
        ?string $candidateThickness,
        string $candidateCode
    ): ?array {
        $codeExact = $inputCode !== '' && strcasecmp($inputCode, trim($candidateCode)) === 0;
        $codePartial = !$codeExact && $inputCode !== '' && mb_strlen($inputCode) >= 4
            && stripos($candidateCode, $inputCode) !== false;

        $candidateSig = $this->buildDimensionSignature($candidateLength, $candidateWidth, $candidateThickness);
        $dimMatch = $this->isDimensionSignatureMatch($inputSig, $candidateSig);

        $normInput = $this->normalizeNameForCompare($inputName);
        $normCand = $this->normalizeNameForCompare($candidateName);

        $nameMatch = false;
        $exactName = false;
        $nameScore = 0;

        if ($normInput !== '' && $normCand !== '') {
            if ($normInput === $normCand) {
                $nameMatch = true;
                $exactName = true;
                $nameScore = 76;
            } elseif (
                (mb_strlen($normInput) >= 4 && str_contains($normCand, $normInput))
                || (mb_strlen($normCand) >= 4 && str_contains($normInput, $normCand))
            ) {
                $nameMatch = true;
                $nameScore = 66;
            } elseif ($inputKeywords->isNotEmpty()) {
                $overlap = 0;
                foreach ($inputKeywords as $kw) {
                    if (str_contains($normCand, $kw)) {
                        $overlap++;
                    }
                }
                $ratio = $overlap / $inputKeywords->count();
                if (
                    ($inputKeywords->count() === 1 && $overlap === 1 && mb_strlen((string) $inputKeywords->first()) >= 4)
                    || ($inputKeywords->count() >= 2 && ($overlap >= 2 || $ratio >= 0.6))
                ) {
                    $nameMatch = true;
                    $nameScore = 50 + (int) round(20 * $ratio);
                }
            }

            if (!$nameMatch && mb_strlen($normInput) >= 5 && mb_strlen($normCand) >= 5) {
                similar_text($normInput, $normCand, $percent);
                if ($percent >= 72.0) {
                    $nameMatch = true;
                    $nameScore = 54;
                }
            }
        }

        if ($codeExact) {
            return [
                'match_type' => 'exact_both',
                'match_label' => 'Kode Part Sama Persis',
                'score' => 100,
            ];
        }

        if ($dimMatch && $nameMatch) {
            return [
                'match_type' => 'exact_both',
                'match_label' => 'Nama & Dimensi P×L×T Sama',
                'score' => 100,
            ];
        }

        if ($dimMatch) {
            return [
                'match_type' => 'exact_dimension',
                'match_label' => 'Dimensi P×L×T Sama',
                'score' => 85,
            ];
        }

        if ($nameMatch) {
            return [
                'match_type' => 'similar_name',
                'match_label' => $exactName ? 'Nama Sama Persis' : 'Nama Mirip',
                'score' => $nameScore,
            ];
        }

        if ($codePartial) {
            return [
                'match_type' => 'similar_name',
                'match_label' => 'Kode Part Mirip',
                'score' => 60,
            ];
        }

        return null;
    }
}
