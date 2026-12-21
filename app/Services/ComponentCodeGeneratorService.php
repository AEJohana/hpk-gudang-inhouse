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
     * Cek kecocokan dimensi secara bertingkat:
     * - 'exact'   : 3/3 dimensi sama persis (termasuk P/L tertukar atau T='Pejal' saat T kandidat kosong)
     * - 'near'    : 3/3 dimensi numerik terisi & semua sisi mendekati dalam toleransi +-10% (min 1 sisi <= 5%)
     * - 'partial' : minimal 2 dari 3 dimensi sama persis (termasuk saat baru 2 dimensi diisi)
     * - 'none'    : tidak cocok
     *
     * @return array{level: string, label: string, score: int, matched_count: int}
     */
    public function evaluateDimensionMatch(array $inputSig, array $candidateSig): array
    {
        if (($inputSig['filled_count'] ?? 0) < 2 || ($candidateSig['filled_count'] ?? 0) < 2) {
            return ['level' => 'none', 'label' => '', 'score' => 0, 'matched_count' => 0];
        }

        // 1. Exact 3/3 (atau P×L sama saat input T non-numerik seperti PEJAL & kandidat T kosong)
        if ($this->isDimensionSignatureMatch($inputSig, $candidateSig)) {
            return [
                'level' => 'exact',
                'label' => 'Dimensi P×L×T Sama',
                'score' => 90,
                'matched_count' => 3,
            ];
        }

        // 2. Near tolerance (+-10% pada semua sisi ketika ke-3 dimensi numerik terisi, minimal 1 sisi <= 5%)
        if (
            $inputSig['is_complete']
            && $candidateSig['is_complete']
            && is_numeric($inputSig['p']) && is_numeric($inputSig['l']) && is_numeric($inputSig['t'])
            && is_numeric($candidateSig['p']) && is_numeric($candidateSig['l']) && is_numeric($candidateSig['t'])
        ) {
            $ip = (float) $inputSig['p'];
            $il = (float) $inputSig['l'];
            $it = (float) $inputSig['t'];
            $cp = (float) $candidateSig['p'];
            $cl = (float) $candidateSig['l'];
            $ct = (float) $candidateSig['t'];

            $checkTriple = static function (float $a1, float $b1, float $a2, float $b2, float $a3, float $b3): ?float {
                $diffs = [];
                foreach ([[$a1, $b1], [$a2, $b2], [$a3, $b3]] as [$x, $y]) {
                    $denom = max(abs($x), abs($y));
                    if ($denom <= 0.00001) {
                        return null;
                    }
                    $rel = abs($x - $y) / $denom;
                    if ($rel > 0.10001) {
                        return null;
                    }
                    $diffs[] = $rel;
                }
                if (min($diffs) > 0.05001) {
                    return null;
                }
                return array_sum($diffs) / 3.0;
            };

            $avgDirect = $checkTriple($ip, $cp, $il, $cl, $it, $ct);
            $avgSwapped = $checkTriple($ip, $cl, $il, $cp, $it, $ct);
            $bestAvg = null;
            if ($avgDirect !== null && $avgSwapped !== null) {
                $bestAvg = min($avgDirect, $avgSwapped);
            } elseif ($avgDirect !== null) {
                $bestAvg = $avgDirect;
            } elseif ($avgSwapped !== null) {
                $bestAvg = $avgSwapped;
            }

            if ($bestAvg !== null) {
                return [
                    'level' => 'near',
                    'label' => 'Dimensi Mendekati (±10%)',
                    'score' => 74 - (int) round($bestAvg * 60),
                    'matched_count' => 3,
                ];
            }
        }

        // 3. Partial: minimal 2 dari 3 dimensi sama persis (cek orientasi langsung & P/L tertukar)
        $countMatches = static function (string $ap, string $al, string $at, string $bp, string $bl, string $bt): int {
            $m = 0;
            if ($ap !== '' && $bp !== '' && $ap === $bp) {
                $m++;
            }
            if ($al !== '' && $bl !== '' && $al === $bl) {
                $m++;
            }
            if ($at !== '' && $bt !== '' && $at === $bt) {
                $m++;
            }
            return $m;
        };

        $directMatched = $countMatches(
            $inputSig['p'],
            $inputSig['l'],
            $inputSig['t'],
            $candidateSig['p'],
            $candidateSig['l'],
            $candidateSig['t']
        );
        $swappedMatched = $countMatches(
            $inputSig['p'],
            $inputSig['l'],
            $inputSig['t'],
            $candidateSig['l'],
            $candidateSig['p'],
            $candidateSig['t']
        );
        $bestMatched = max($directMatched, $swappedMatched);

        if ($bestMatched >= 2) {
            return [
                'level' => 'partial',
                'label' => 'Dimensi 2/3 Sama',
                'score' => 64,
                'matched_count' => $bestMatched,
            ];
        }

        return ['level' => 'none', 'label' => '', 'score' => 0, 'matched_count' => 0];
    }

    /**
     * Cek apakah signature dimensi input cocok persis dengan kandidat (exact P×L×T, P/L tertukar,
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
     * 1) Nama komponen (sama persis, substring, tumpang tindih kata kunci, & fuzzy typo)
     * 2) Dimensi P × L × T (3/3 sama persis, 2/3 sama, & mendekati toleransi +-10%)
     * 3) Jenis bahan (pencocokan grade/profil bahan pada nama/spesifikasi Master & material_type antrean aktif)
     * 4) Kode komponen (opsional, untuk Tahap 2)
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
        int $limit = 8,
        bool $includePending = true,
        ?int $excludeBatchId = null,
        ?string $materialType = null
    ): array {
        $cleanName = trim($name);
        $cleanCode = trim($code);
        $cleanMaterial = trim((string) ($materialType ?? ''));
        $inputSig = $this->buildDimensionSignature($lengthMm, $widthMm, $thicknessMm);
        $hasNameQuery = mb_strlen($cleanName) >= 2;
        $hasCodeQuery = $cleanCode !== '';
        $hasDimQuery = $inputSig['filled_count'] >= 2;

        // Guard anti-noise: jika belum ada nama (>=2 char), kode, atau minimal 2 dimensi, jangan spam hasil hanya dari pilihan bahan
        if (!$hasNameQuery && !$hasDimQuery && !$hasCodeQuery) {
            return [
                'master_matches' => [],
                'pending_matches' => [],
                'dimension_query_display' => $inputSig['display'],
            ];
        }

        $nameKeywords = $this->extractMeaningfulKeywords($cleanName);
        $materialKeywords = $this->extractMaterialKeywords($cleanMaterial);

        // Pre-scan dimensi ringan di PHP (4 kolom singkat) agar akurat 100% menangkap exact, 2/3 partial,
        // & toleransi +-10% lintas format ("⌀ 32", "600mm", "600,5") di MySQL maupun SQLite.
        $dimMatchedMasterIds = [];
        if ($hasDimQuery) {
            $dimRows = Component::masterCatalog()
                ->where(function ($q) {
                    $q->whereNotNull('length_mm')
                        ->orWhereNotNull('width_or_diameter_mm')
                        ->orWhereNotNull('thickness_or_height_mm');
                })
                ->get(['id', 'length_mm', 'width_or_diameter_mm', 'thickness_or_height_mm']);

            foreach ($dimRows as $dRow) {
                $candSig = $this->buildDimensionSignature(
                    $dRow->length_mm,
                    $dRow->width_or_diameter_mm,
                    $dRow->thickness_or_height_mm
                );
                $dimEval = $this->evaluateDimensionMatch($inputSig, $candSig);
                if ($dimEval['level'] !== 'none') {
                    $dimMatchedMasterIds[] = (int) $dRow->id;
                    if (count($dimMatchedMasterIds) >= 80) {
                        break;
                    }
                }
            }
        }

        // 1. Query Master Komponen Resmi (Strictly masterCatalog — isolasi 100% wr_adhoc)
        $masterCandidates = Component::masterCatalog()
            ->where(function ($q) use ($cleanCode, $cleanName, $nameKeywords, $dimMatchedMasterIds, $hasCodeQuery, $hasNameQuery) {
                $hasClause = false;
                if ($hasCodeQuery) {
                    $hasClause = true;
                    $q->orWhere('part_number', $cleanCode)
                        ->orWhere('part_number', 'like', "%{$cleanCode}%");
                }
                if ($hasNameQuery) {
                    $hasClause = true;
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
                            if (mb_strlen($kw) >= 3) {
                                $q->orWhere('name', 'like', "%{$kw}%");
                            }
                        }
                        // Fallback typo ringan: cari awalan 3 huruf dari kata kunci utama (>=5 huruf)
                        $firstLong = $nameKeywords->first(fn ($kw) => mb_strlen($kw) >= 5);
                        if ($firstLong) {
                            $prefix3 = mb_substr($firstLong, 0, 3);
                            $q->orWhere('name', 'like', "%{$prefix3}%");
                        }
                    }
                }
                if (!empty($dimMatchedMasterIds)) {
                    $hasClause = true;
                    $q->orWhereIn('id', $dimMatchedMasterIds);
                }
                if (!$hasClause) {
                    $q->whereRaw('1 = 0');
                }
            })
            ->with(['defaultLocation', 'componentCategory'])
            ->withSum('stockBalances as total_stock_sum', 'quantity')
            ->limit(140)
            ->get();

        $masterScored = [];
        foreach ($masterCandidates as $comp) {
            $eval = $this->evaluateSimilarity(
                $cleanName,
                $nameKeywords,
                $inputSig,
                $cleanCode,
                $materialKeywords,
                (string) $comp->name,
                $comp->length_mm,
                $comp->width_or_diameter_mm,
                $comp->thickness_or_height_mm,
                (string) $comp->part_number,
                trim(((string) $comp->name) . ' ' . ((string) ($comp->specification ?? '')))
            );

            if ($eval === null) {
                continue;
            }

            $specText = trim((string) ($comp->specification ?? ''));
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
                'unit_type' => $comp->unit_type ?? null,
                'specification' => $specText !== '' ? mb_substr($specText, 0, 120) : null,
                'location_code' => $comp->default_full_location_code,
                'total_stock' => $comp->total_stock,
                'uom' => $comp->uom ?: 'Pcs',
                'image_url' => $comp->image_url,
                'is_pdf' => (bool) ($comp->image_path && str_ends_with(strtolower((string) $comp->image_path), '.pdf')),
                'detail_url' => \Illuminate\Support\Facades\Route::has('components.show') ? route('components.show', $comp) : null,
                'severity' => $eval['severity'],
                'match_type' => $eval['match_type'],
                'match_label' => $eval['match_label'],
                'match_reasons' => $eval['match_reasons'],
                'dimension_level' => $eval['dimension_level'],
                'name_matched' => $eval['name_matched'],
                'material_matched' => $eval['material_matched'],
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
                ->limit(80);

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
                    $materialKeywords,
                    $pItem->effective_name,
                    $pItem->length_mm,
                    $pItem->width_or_diameter_mm,
                    $pItem->thickness_or_height_mm,
                    $pItem->effective_code,
                    trim(((string) $pItem->material_type) . ' ' . $pItem->effective_name)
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
                    'material_type' => $pItem->material_type,
                    'dimensions_combined' => $pItem->dimensions_combined,
                    'category_label' => $pItem->category_label,
                    'sub_assembly_type' => $pItem->sub_assembly_type,
                    'unit_type' => $pItem->unit_type ?? null,
                    'status_label' => $pItem->status_badge['label'] ?? $pItem->item_status,
                    'severity' => $eval['severity'],
                    'match_type' => $eval['match_type'],
                    'match_label' => $eval['match_label'],
                    'match_reasons' => $eval['match_reasons'],
                    'dimension_level' => $eval['dimension_level'],
                    'name_matched' => $eval['name_matched'],
                    'material_matched' => $eval['material_matched'],
                    'score' => $eval['score'],
                ];
            }

            usort($pendingScored, fn (array $a, array $b) => $b['score'] <=> $a['score']);
            $pendingMatches = array_slice($pendingScored, 0, 5);
        }

        return [
            'master_matches' => $masterMatches,
            'pending_matches' => $pendingMatches,
            'dimension_query_display' => $inputSig['display'],
        ];
    }

    /**
     * Deteksi otomatis kemiripan kode, nama, dimensi P×L×T, & bahan komponen pada Master Komponen eksisting (Tahap 2 Engineering).
     */
    public function findPotentialDuplicates(
        string $code,
        string $name,
        int $limit = 5,
        ?string $lengthMm = null,
        ?string $widthMm = null,
        ?string $thicknessMm = null,
        ?string $materialType = null
    ): Collection {
        $result = $this->findSimilarComponents(
            name: $name,
            lengthMm: $lengthMm,
            widthMm: $widthMm,
            thicknessMm: $thicknessMm,
            code: $code,
            limit: $limit,
            includePending: false,
            excludeBatchId: null,
            materialType: $materialType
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
            $comp->setAttribute('duplicate_match_reasons', $metaById[$id]['match_reasons']);
            $comp->setAttribute('duplicate_severity', $metaById[$id]['severity']);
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

    /**
     * Ekstrak kata kunci bahan yang bermakna (grade baja, profil pipa/besi, tipe material).
     * Mengabaikan kata terlalu umum seperti "besi", "baja", "komponen" agar tidak false-positive.
     */
    protected function extractMaterialKeywords(?string $materialType): Collection
    {
        $raw = mb_strtolower(trim((string) ($materialType ?? '')));
        if ($raw === '') {
            return collect();
        }

        $genericStopWords = ['besi', 'baja', 'komponen', 'material', 'bahan', 'bar', 'steel', 'dan', 'atau'];

        return collect(preg_split('/[\s\-\/_,().]+/', $raw) ?: [])
            ->map(fn ($w) => trim((string) $w))
            ->filter(fn ($w) => mb_strlen($w) >= 3 && !in_array($w, $genericStopWords, true))
            ->unique()
            ->values();
    }

    protected function normalizeNameForCompare(string $name): string
    {
        $clean = mb_strtolower(trim($name));
        $clean = preg_replace('/[^a-z0-9\s]+/u', ' ', $clean) ?? $clean;
        return trim((string) preg_replace('/\s+/', ' ', $clean));
    }

    /**
     * Evaluasi dan beri skor kecocokan antara input pengajuan dan satu kandidat.
     *
     * @return array{
     *     severity: string,
     *     match_type: string,
     *     match_label: string,
     *     match_reasons: array<int, string>,
     *     dimension_level: string,
     *     name_matched: bool,
     *     material_matched: bool,
     *     score: int
     * }|null
     */
    protected function evaluateSimilarity(
        string $inputName,
        Collection $inputKeywords,
        array $inputSig,
        string $inputCode,
        Collection $materialKeywords,
        string $candidateName,
        ?string $candidateLength,
        ?string $candidateWidth,
        ?string $candidateThickness,
        string $candidateCode,
        string $candidateMaterialHaystack = ''
    ): ?array {
        $codeExact = $inputCode !== '' && strcasecmp($inputCode, trim($candidateCode)) === 0;
        $codePartial = !$codeExact && $inputCode !== '' && mb_strlen($inputCode) >= 4
            && stripos($candidateCode, $inputCode) !== false;

        $candidateSig = $this->buildDimensionSignature($candidateLength, $candidateWidth, $candidateThickness);
        $dimEval = $this->evaluateDimensionMatch($inputSig, $candidateSig);
        $dimLevel = $dimEval['level']; // exact | near | partial | none
        $dimMatched = $dimLevel !== 'none';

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
                    || ($inputKeywords->count() >= 2 && ($overlap >= 2 || $ratio >= 0.5))
                ) {
                    $nameMatch = true;
                    $nameScore = 50 + (int) round(20 * $ratio);
                }
            }

            if (!$nameMatch && mb_strlen($normInput) >= 5 && mb_strlen($normCand) >= 5) {
                similar_text($normInput, $normCand, $percent);
                if ($percent >= 68.0) {
                    $nameMatch = true;
                    $nameScore = (int) min(62, max(48, round($percent * 0.78)));
                }
            }
        }

        // Pencocokan Jenis Bahan pada haystack kandidat (nama + spesifikasi Master / material_type antrean aktif)
        $materialMatched = false;
        if ($materialKeywords->isNotEmpty() && trim($candidateMaterialHaystack) !== '') {
            $normHaystack = $this->normalizeNameForCompare($candidateMaterialHaystack);
            foreach ($materialKeywords as $mkw) {
                if (str_contains($normHaystack, $mkw)) {
                    $materialMatched = true;
                    break;
                }
            }
        }

        // Susun alasan kecocokan yang transparan untuk UI Live Radar
        $reasons = [];
        if ($codeExact) {
            $reasons[] = 'Kode Part Sama Persis';
        } elseif ($codePartial) {
            $reasons[] = 'Kode Part Mirip';
        }
        if ($nameMatch) {
            $reasons[] = $exactName ? 'Nama Sama Persis' : 'Nama Mirip';
        }
        if ($dimMatched) {
            $reasons[] = $dimEval['label'];
        }
        if ($materialMatched && ($nameMatch || $dimMatched || $codeExact || $codePartial)) {
            $reasons[] = 'Bahan Cocok';
        }

        if ($codeExact) {
            return [
                'severity' => 'high',
                'match_type' => 'exact_both',
                'match_label' => 'Kode Part Sama Persis',
                'match_reasons' => $reasons,
                'dimension_level' => $dimLevel,
                'name_matched' => $nameMatch,
                'material_matched' => $materialMatched,
                'score' => 100,
            ];
        }

        if ($dimLevel === 'exact' && $nameMatch) {
            return [
                'severity' => 'high',
                'match_type' => 'exact_both',
                'match_label' => $materialMatched ? 'Nama, Dimensi & Bahan Sama' : 'Nama & Dimensi P×L×T Sama',
                'match_reasons' => $reasons,
                'dimension_level' => $dimLevel,
                'name_matched' => true,
                'material_matched' => $materialMatched,
                'score' => 100,
            ];
        }

        if ($dimLevel === 'exact') {
            return [
                'severity' => 'high',
                'match_type' => 'exact_dimension',
                'match_label' => $materialMatched ? 'Dimensi & Bahan Sama' : 'Dimensi P×L×T Sama',
                'match_reasons' => $reasons,
                'dimension_level' => $dimLevel,
                'name_matched' => false,
                'material_matched' => $materialMatched,
                'score' => min(96, 86 + ($materialMatched ? 6 : 0)),
            ];
        }

        if ($dimMatched && $nameMatch) {
            $combinedScore = min(94, max($dimEval['score'], $nameScore) + 14 + ($materialMatched ? 5 : 0));
            return [
                'severity' => $combinedScore >= 84 ? 'high' : 'medium',
                'match_type' => 'similar_both',
                'match_label' => $materialMatched ? 'Nama, Dimensi & Bahan Mirip' : 'Nama & Dimensi Mirip',
                'match_reasons' => $reasons,
                'dimension_level' => $dimLevel,
                'name_matched' => true,
                'material_matched' => $materialMatched,
                'score' => $combinedScore,
            ];
        }

        if ($dimMatched) {
            return [
                'severity' => 'medium',
                'match_type' => 'similar_dimension',
                'match_label' => $materialMatched ? ($dimEval['label'] . ' + Bahan Cocok') : $dimEval['label'],
                'match_reasons' => $reasons,
                'dimension_level' => $dimLevel,
                'name_matched' => false,
                'material_matched' => $materialMatched,
                'score' => min(82, $dimEval['score'] + ($materialMatched ? 6 : 0)),
            ];
        }

        if ($nameMatch) {
            $score = min(84, $nameScore + ($materialMatched ? 6 : 0));
            return [
                'severity' => $exactName && $materialMatched ? 'high' : 'medium',
                'match_type' => 'similar_name',
                'match_label' => $exactName
                    ? ($materialMatched ? 'Nama & Bahan Sama' : 'Nama Sama Persis')
                    : ($materialMatched ? 'Nama Mirip + Bahan Cocok' : 'Nama Mirip'),
                'match_reasons' => $reasons,
                'dimension_level' => 'none',
                'name_matched' => true,
                'material_matched' => $materialMatched,
                'score' => $score,
            ];
        }

        if ($codePartial) {
            return [
                'severity' => 'medium',
                'match_type' => 'similar_name',
                'match_label' => 'Kode Part Mirip',
                'match_reasons' => $reasons,
                'dimension_level' => 'none',
                'name_matched' => false,
                'material_matched' => $materialMatched,
                'score' => 60,
            ];
        }

        return null;
    }
}
