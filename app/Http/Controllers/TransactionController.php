<?php

namespace App\Http\Controllers;

use App\Models\Component;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    public function index(Request $request)
    {
        $query = Transaction::with(['user', 'items.component', 'items.fromLocation', 'items.toLocation', 'workRequest']);

        if ($request->filled('type')) {
            $this->applyTypeFilter($query, $request->type);
        }

        if ($request->filled('search')) {
            $this->applySearchFilter($query, $request->search);
        }

        $transactions = $query->latest('transaction_date')->latest('id')->paginate($this->resolvePerPage($request, 15))->withQueryString();

        return view('transactions.index', compact('transactions'))
            ->fragmentIf($request->boolean('_live'), 'results');
    }

    public function create(Request $request)
    {
        $defaultType = $request->get('type', 'inbound');
        $locations = Location::orderBy('zone_code')->orderBy('rack_number')->get();
        if ($locations->isEmpty()) {
            Location::ensureDefaultLocationExists();
            $locations = Location::orderBy('zone_code')->orderBy('rack_number')->get();
        }
        $locationsById = $locations->keyBy('id');

        $hasCompSlotCols = Schema::hasColumn('components', 'default_shelf_level')
            && Schema::hasColumn('components', 'default_slot_number');
        $hasCompSourceCol = Schema::hasColumn('components', 'source');
        $hasSbSlotCols = Schema::hasColumn('stock_balances', 'shelf_level')
            && Schema::hasColumn('stock_balances', 'slot_number')
            && Schema::hasColumn('stock_balances', 'specific_location_code');

        $groupCols = [
            'components.id',
            'components.part_number',
            'components.name',
            'components.uom',
            'components.minimum_stock',
            'components.default_location_id',
        ];
        if ($hasCompSlotCols) {
            $groupCols[] = 'components.default_shelf_level';
            $groupCols[] = 'components.default_slot_number';
        }
        if ($hasCompSourceCol) {
            $groupCols[] = 'components.source';
        }

        // Ultra-fast query builder aggregation (eliminates disk I/O and N+1 queries)
        $components = DB::table('components')
            ->leftJoin('stock_balances', 'components.id', '=', 'stock_balances.component_id')
            ->where('components.is_active', true)
            ->groupBy($groupCols)
            ->select(array_merge($groupCols, [
                DB::raw('COALESCE(SUM(stock_balances.quantity), 0) as total_stock'),
            ]))
            ->orderBy('components.name')
            ->get();

        $stockSelect = ['component_id', 'location_id', 'quantity'];
        if ($hasSbSlotCols) {
            $stockSelect = ['component_id', 'location_id', 'shelf_level', 'slot_number', 'specific_location_code', 'quantity'];
        }

        $stockRows = StockBalance::where('quantity', '>', 0)
            ->orderByDesc('quantity')
            ->orderBy('id')
            ->get($stockSelect);

        $primaryStockLocations = $stockRows
            ->unique('component_id')
            ->pluck('location_id', 'component_id');

        $locationStocksByComponent = [];
        $slotStocksByComponent = [];
        $primarySlotByComponent = [];

        $componentsById = $components->keyBy('id');
        $slotOccupantsMap = [];
        $stockedLocationsByComponent = [];

        foreach ($stockRows as $row) {
            $cid = (int) $row->component_id;
            $lid = (string) $row->location_id;
            $qty = (float) $row->quantity;
            $locationStocksByComponent[$cid][$lid] = (float) (($locationStocksByComponent[$cid][$lid] ?? 0) + $qty);
            $stockedLocationsByComponent[$cid][$lid] = true;

            $loc = $locationsById->get($row->location_id);
            $slotCode = $this->formatStockBalanceSlotCode($row, $loc);
            if ($slotCode !== null) {
                $slotStocksByComponent[$cid][$slotCode] = (float) (($slotStocksByComponent[$cid][$slotCode] ?? 0) + $qty);
                if (!isset($primarySlotByComponent[$cid])) {
                    $primarySlotByComponent[$cid] = $slotCode;
                }

                $compObj = $componentsById->get($cid);
                $isAdhocObj = $hasCompSourceCol && $compObj && (($compObj->source ?? 'master') === 'wr_adhoc');
                if ($compObj && !$isAdhocObj && $loc && strtoupper((string) $loc->rack_code) !== 'HOLDING') {
                    if (!isset($slotOccupantsMap[$slotCode][$cid])) {
                        $slotOccupantsMap[$slotCode][$cid] = [
                            'component_id' => $cid,
                            'part_number' => $compObj->part_number,
                            'name' => $compObj->name,
                            'uom' => $compObj->uom ?: 'PCS',
                            'quantity' => 0.0,
                        ];
                    }
                    $slotOccupantsMap[$slotCode][$cid]['quantity'] += $qty;
                }
            }
        }

        foreach ($components as $comp) {
            $cid = (int) $comp->id;
            $isAdhocComp = $hasCompSourceCol && (($comp->source ?? 'master') === 'wr_adhoc');
            $comp->is_wr_adhoc = $isAdhocComp;
            $comp->primary_stock_location_id = $primaryStockLocations->get($comp->id);
            $comp->primary_stock_slot_code = $primarySlotByComponent[$cid] ?? null;
            $comp->location_stocks = $locationStocksByComponent[$cid] ?? new \stdClass();
            $comp->slot_stocks = $slotStocksByComponent[$cid] ?? new \stdClass();

            $defaultSlotCode = null;
            if (!empty($comp->default_location_id)) {
                $defLoc = $locationsById->get($comp->default_location_id);
                if ($defLoc) {
                    $defLvl = $hasCompSlotCols ? ($comp->default_shelf_level ?? null) : null;
                    $defSlot = $hasCompSlotCols ? ($comp->default_slot_number ?? null) : null;
                    $defaultSlotCode = $this->formatLocationDefaultSlotCode($defLoc, $defLvl, $defSlot);

                    // Catat juga penghuni beralamat resmi (termasuk komponen stok 0 — Opsi A) agar slot terdeteksi 'Terisi'
                    // Komponen ad-hoc WR (NEW-...) dikecualikan agar tidak mengunci slot rak pada Transfer Rak
                    $isHoldingDef = strtoupper((string) $defLoc->rack_code) === 'HOLDING';
                    $hasExplicitSlotOrFloor = $defLoc->is_pallet || !empty($defLvl);
                    $hasStockOnSameRack = !empty($stockedLocationsByComponent[$cid][(string) $defLoc->id]);
                    if (!$isAdhocComp && !$isHoldingDef && ($hasExplicitSlotOrFloor || !$hasStockOnSameRack)) {
                        if (!isset($slotOccupantsMap[$defaultSlotCode][$cid])) {
                            $slotOccupantsMap[$defaultSlotCode][$cid] = [
                                'component_id' => $cid,
                                'part_number' => $comp->part_number,
                                'name' => $comp->name,
                                'uom' => $comp->uom ?: 'PCS',
                                'quantity' => 0.0,
                            ];
                        }
                    }
                }
            }
            $comp->default_slot_code = $defaultSlotCode;
        }

        $slotCatalog = $this->buildSlotCatalog($locations, $stockRows, $locationsById, $slotOccupantsMap);

        return view('transactions.create', compact('defaultType', 'locations', 'components', 'slotCatalog'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:inbound,outbound,transfer,return',
            'spk_number' => 'nullable|string|max:100',
            'reference_document' => 'nullable|string|max:100',
            'transaction_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.component_id' => 'required|exists:components,id',
            'items.*.from_location_id' => 'nullable|exists:locations,id',
            'items.*.from_shelf_level' => 'nullable|string|max:15',
            'items.*.from_slot_number' => 'nullable|string|max:15',
            'items.*.from_specific_code' => 'nullable|string|max:60',
            'items.*.to_location_id' => 'nullable|exists:locations,id',
            'items.*.to_shelf_level' => 'nullable|string|max:15',
            'items.*.to_slot_number' => 'nullable|string|max:15',
            'items.*.to_specific_code' => 'nullable|string|max:60',
            'items.*.quantity' => 'required|numeric|min:0',
            'items.*.full_relocation' => 'nullable|boolean',
            'items.*.allow_merge_slot' => 'nullable|boolean',
            'items.*.notes' => 'nullable|string',
        ]);

        $hasTxItemSlotCols = Schema::hasColumn('transaction_items', 'from_specific_code')
            && Schema::hasColumn('transaction_items', 'to_specific_code');
        $hasCompSlotCols = Schema::hasColumn('components', 'default_shelf_level')
            && Schema::hasColumn('components', 'default_slot_number');
        $hasCompSourceCol = Schema::hasColumn('components', 'source');
        $hasSbSlotCols = Schema::hasColumn('stock_balances', 'shelf_level')
            && Schema::hasColumn('stock_balances', 'slot_number')
            && Schema::hasColumn('stock_balances', 'specific_location_code');

        // Blokir komponen ad-hoc WR (NEW-... / source = 'wr_adhoc') khusus pada Barang Masuk & Transfer Rak
        if ($hasCompSourceCol && in_array($validated['type'], ['inbound', 'transfer'], true)) {
            $requestedIds = collect($validated['items'])->pluck('component_id')->unique()->values();
            $blockedAdhoc = Component::whereIn('id', $requestedIds)
                ->where('source', 'wr_adhoc')
                ->first(['id', 'part_number', 'name']);

            if ($blockedAdhoc) {
                $txLabel = $validated['type'] === 'inbound' ? 'Barang Masuk' : 'Transfer Rak';
                throw ValidationException::withMessages([
                    'items' => "Komponen \"{$blockedAdhoc->part_number} - {$blockedAdhoc->name}\" adalah komponen sementara dari Work Request (Non-Master) dan tidak dapat diproses pada transaksi {$txLabel}.",
                ]);
            }
        }

        return DB::transaction(function () use ($validated, $hasTxItemSlotCols, $hasCompSlotCols, $hasCompSourceCol, $hasSbSlotCols) {
            $type = $validated['type'];
            $prefix = match ($type) {
                'inbound' => 'TRX-IN',
                'outbound' => 'TRX-OUT',
                'transfer' => 'TRX-TRF',
                'return' => 'TRX-RET',
                default => 'TRX',
            };

            $createdTransactions = [];
            $pendingTransferChecks = [];
            $pendingActivityLogs = [];
            $transferOrderSeq = 0;
            $fullRelocatedOrigins = [];

            // Kelompokkan baris berdasarkan component_id agar 1 komponen = 1 kode transaksi
            // (termasuk saat 1 komponen diambil lintas rak atau dibagi masuk ke beberapa rak)
            $groupedByComponent = [];
            foreach ($validated['items'] as $itemData) {
                $cid = (int) $itemData['component_id'];
                $groupedByComponent[$cid][] = $itemData;
            }

            foreach ($groupedByComponent as $componentId => $componentItems) {
                do {
                    $txNumber = $prefix . '-' . date('Ym') . '-' . strtoupper(Str::random(4));
                } while (Transaction::where('transaction_number', $txNumber)->exists());

                $transaction = Transaction::create([
                    'transaction_number' => $txNumber,
                    'type' => $type,
                    'spk_number' => $validated['spk_number'] ?? null,
                    'reference_document' => $validated['reference_document'] ?? null,
                    'transaction_date' => now()->toDateString(),
                    'notes' => $validated['notes'] ?? null,
                    'user_id' => auth()->id(),
                    'status' => 'completed',
                ]);

                $slotSummaries = [];
                $totalComponentQty = 0.0;
                $anyFullRelocation = false;
                $anyZeroStockRelocation = false;
                $anyAllowMergeSlot = false;

                foreach ($componentItems as $itemData) {
                    $qty = (float) $itemData['quantity'];

                    $requestedFromId = !empty($itemData['from_location_id']) ? (int) $itemData['from_location_id'] : null;
                    $requestedToId = !empty($itemData['to_location_id']) ? (int) $itemData['to_location_id'] : null;

                    $fromLocId = in_array($type, ['inbound', 'return'], true)
                        ? null
                        : $this->resolveOriginLocationId($componentId, $requestedFromId);

                    $toLocId = $type === 'outbound'
                        ? null
                        : $this->resolveDestinationLocationId($componentId, $requestedToId);

                    $fromSlot = $this->normalizeSlotPayload(
                        $fromLocId,
                        $itemData['from_shelf_level'] ?? null,
                        $itemData['from_slot_number'] ?? null,
                        $itemData['from_specific_code'] ?? null
                    );

                    // Jika lokasi asal auto-resolved tanpa slot eksplisit, ambil slot berstok terbesar di lokasi tsb
                    if ($fromLocId !== null && !$fromSlot['has_slot'] && $requestedFromId === null && $hasSbSlotCols) {
                        $originRow = StockBalance::where('component_id', $componentId)
                            ->where('location_id', $fromLocId)
                            ->where('quantity', '>', 0)
                            ->orderByDesc('quantity')
                            ->first(['shelf_level', 'slot_number', 'specific_location_code']);
                        if ($originRow && (!empty($originRow->shelf_level) || !empty($originRow->specific_location_code))) {
                            $fromSlot = $this->normalizeSlotPayload(
                                $fromLocId,
                                $originRow->shelf_level,
                                $originRow->slot_number,
                                $originRow->specific_location_code
                            );
                        }
                    }

                    $toSlot = $this->normalizeSlotPayload(
                        $toLocId,
                        $itemData['to_shelf_level'] ?? null,
                        $itemData['to_slot_number'] ?? null,
                        $itemData['to_specific_code'] ?? null
                    );

                    // Jika inbound/return auto-resolved ke rak utama komponen tanpa slot eksplisit, ikuti default level/slot master
                    if ($toLocId !== null && !$toSlot['has_slot'] && $requestedToId === null && $hasCompSlotCols) {
                        $compDef = Component::whereKey($componentId)->first(['default_location_id', 'default_shelf_level', 'default_slot_number']);
                        if ($compDef && (int) $compDef->default_location_id === $toLocId && !empty($compDef->default_shelf_level)) {
                            $toSlot = $this->normalizeSlotPayload(
                                $toLocId,
                                $compDef->default_shelf_level,
                                $compDef->default_slot_number,
                                null
                            );
                        }
                    }

                    $isFullRelocation = $type === 'transfer' && !empty($itemData['full_relocation']);
                    $allowMergeSlot = !empty($itemData['allow_merge_slot']);
                    $availableAtOrigin = 0.0;
                    $originSlotKey = $fromLocId !== null ? $this->buildTransferSlotKey($fromLocId, $fromSlot) : 'NONE';

                    if ($isFullRelocation && isset($fullRelocatedOrigins[$componentId][$originSlotKey])) {
                        $compName = Component::whereKey($componentId)->value('name') ?? 'Komponen';
                        $locCode = $fromSlot['specific_code'] ?: ($fromLocId ? (Location::whereKey($fromLocId)->value('rack_code') ?? "ID {$fromLocId}") : '-');
                        throw ValidationException::withMessages([
                            'items' => "Komponen {$compName} dari rak {$locCode} terduplikasi dengan mode Pindah Rak Sepenuhnya dalam satu antrean. Hapus baris duplikat sebelum memproses.",
                        ]);
                    }

                    if (in_array($type, ['outbound', 'transfer'], true) && $fromLocId !== null) {
                        if ($type === 'transfer' && $toLocId !== null && $fromLocId === $toLocId) {
                            $isSameSpot = false;
                            if ($fromSlot['has_slot'] && $toSlot['has_slot']) {
                                $isSameSpot = strcasecmp((string) $fromSlot['specific_code'], (string) $toSlot['specific_code']) === 0;
                            } elseif (!$fromSlot['has_slot'] && !$toSlot['has_slot']) {
                                $isSameSpot = true;
                            }

                            if ($isSameSpot) {
                                throw ValidationException::withMessages([
                                    'items' => 'Rak/slot asal dan rak/slot tujuan tidak boleh sama pada transaksi Transfer Rak.',
                                ]);
                            }
                        }

                        $availQuery = StockBalance::where('component_id', $componentId)
                            ->where('location_id', $fromLocId);
                        $this->applySlotFilter($availQuery, $fromSlot, $hasSbSlotCols);
                        $availableAtOrigin = (float) $availQuery->lockForUpdate()->sum('quantity');
                    }

                    // Penguncian ketat: Qty 0 HANYA diizinkan untuk Transfer + Pindah Rak Sepenuhnya pada komponen berstok 0 (Opsi A)
                    $isZeroStockRelocation = $type === 'transfer'
                        && $isFullRelocation
                        && $qty <= 0.0001
                        && $availableAtOrigin <= 0.0001
                        && empty($fullRelocatedOrigins[$componentId]);

                    if ($qty < 0.01) {
                        if ($type === 'transfer' && $isFullRelocation && $availableAtOrigin > 0.0001) {
                            $availFormatted = rtrim(rtrim(number_format($availableAtOrigin, 2, '.', ''), '0'), '.');
                            throw ValidationException::withMessages([
                                'items' => "Slot asal masih memiliki stok fisik ({$availFormatted}). Pindahkan seluruh stok tersebut, jumlah tidak boleh 0.",
                            ]);
                        }
                        if (!$isZeroStockRelocation) {
                            throw ValidationException::withMessages([
                                'items' => 'Jumlah barang (Qty) harus lebih besar dari 0 (Qty 0 hanya diizinkan untuk Pindah Rak Sepenuhnya pada komponen stok 0).',
                            ]);
                        }
                    } elseif (in_array($type, ['outbound', 'transfer'], true) && $fromLocId !== null && $qty > $availableAtOrigin + 0.0001) {
                        $compName = Component::whereKey($componentId)->value('name') ?? 'Komponen';
                        $locCode = $fromSlot['specific_code'] ?: (Location::whereKey($fromLocId)->value('rack_code') ?? "ID {$fromLocId}");
                        $availFormatted = rtrim(rtrim(number_format($availableAtOrigin, 2, '.', ''), '0'), '.');
                        $reqFormatted = rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.');

                        throw ValidationException::withMessages([
                            'items' => "Stok {$compName} di rak {$locCode} tidak mencukupi (tersedia: {$availFormatted}, diminta: {$reqFormatted}).",
                        ]);
                    }

                    // Catat transfer untuk validasi okupansi slot tujuan Fase-2 (pasca-mutasi batch, tetap atomik dalam DB::transaction)
                    if ($type === 'transfer' && $toLocId !== null) {
                        $pendingTransferChecks[] = [
                            'order' => $transferOrderSeq++,
                            'component_id' => $componentId,
                            'to_location_id' => $toLocId,
                            'to_slot' => $toSlot,
                            'allow_merge_slot' => $allowMergeSlot,
                            'slot_key' => $this->buildTransferSlotKey($toLocId, $toSlot),
                        ];
                    }

                    if ($isFullRelocation) {
                        $fullRelocatedOrigins[$componentId][$originSlotKey] = true;
                    }

                    $itemNote = $itemData['notes'] ?? null;
                    if ($isZeroStockRelocation) {
                        $itemNote = trim(($itemNote ?? '') . ' [Pindah Rak Sepenuhnya - Relokasi Stok 0]');
                    } elseif ($isFullRelocation) {
                        $itemNote = trim(($itemNote ?? '') . ' [Pindah Rak Sepenuhnya]');
                    }

                    $effectiveQty = $isZeroStockRelocation ? 0.0 : $qty;
                    $txItemPayload = [
                        'transaction_id' => $transaction->id,
                        'component_id' => $componentId,
                        'from_location_id' => $fromLocId,
                        'to_location_id' => $toLocId,
                        'quantity' => $effectiveQty,
                        'notes' => $itemNote,
                    ];
                    if ($hasTxItemSlotCols) {
                        $txItemPayload['from_specific_code'] = $fromSlot['specific_code'];
                        $txItemPayload['to_specific_code'] = $toSlot['specific_code'];
                    }

                    TransactionItem::create($txItemPayload);

                    if (!$isZeroStockRelocation) {
                        if ($fromLocId !== null) {
                            $this->deductStockFromLocation($componentId, $fromLocId, $qty, $fromSlot, $hasSbSlotCols);
                        }

                        if ($toLocId !== null) {
                            $this->addStockToLocation($componentId, $toLocId, $qty, $toSlot, $hasSbSlotCols);
                        }
                    }

                    if ($isFullRelocation && $toLocId !== null) {
                        if ($fromLocId !== null) {
                            $cleanupQuery = StockBalance::where('component_id', $componentId)
                                ->where('location_id', $fromLocId)
                                ->where('quantity', '<=', 0);
                            $this->applySlotFilter($cleanupQuery, $fromSlot, $hasSbSlotCols);
                            $cleanupQuery->delete();
                        }

                        $compUpdate = ['default_location_id' => $toLocId];
                        if ($hasCompSlotCols) {
                            $compUpdate['default_shelf_level'] = $toSlot['shelf_level'];
                            $compUpdate['default_slot_number'] = $toSlot['slot_number'];
                        }
                        Component::whereKey($componentId)->update($compUpdate);
                    }

                    $totalComponentQty += $effectiveQty;
                    $anyFullRelocation = $anyFullRelocation || $isFullRelocation;
                    $anyZeroStockRelocation = $anyZeroStockRelocation || $isZeroStockRelocation;
                    $anyAllowMergeSlot = $anyAllowMergeSlot || $allowMergeSlot;
                    $slotSummaries[] = [
                        'from_specific_code' => $fromSlot['specific_code'],
                        'to_specific_code' => $toSlot['specific_code'],
                        'quantity' => $effectiveQty,
                    ];
                }

                $slotCount = count($slotSummaries);
                $totalFormatted = rtrim(rtrim(number_format($totalComponentQty, 2, '.', ''), '0'), '.');
                $slotDesc = $slotCount > 1
                    ? " untuk 1 komponen ({$slotCount} slot, total {$totalFormatted})."
                    : ' untuk 1 komponen.';
                $firstSummary = $slotSummaries[0] ?? ['from_specific_code' => null, 'to_specific_code' => null];

                $pendingActivityLogs[] = [
                    'type' => $type,
                    'description' => "Mencatat transaksi {$type} {$transaction->transaction_number} (SPK: " . ($transaction->spk_number ?: '-') . "){$slotDesc}",
                    'transaction' => $transaction,
                    'properties' => [
                        'type' => $type,
                        'spk_number' => $transaction->spk_number,
                        'component_id' => $componentId,
                        'quantity' => $totalComponentQty,
                        'slot_count' => $slotCount,
                        'from_specific_code' => $firstSummary['from_specific_code'],
                        'to_specific_code' => $firstSummary['to_specific_code'],
                        'slots' => $slotSummaries,
                        'full_relocation' => $anyFullRelocation,
                        'zero_stock_relocation' => $anyZeroStockRelocation,
                        'allow_merge_slot' => $anyAllowMergeSlot,
                    ],
                ];

                $createdTransactions[] = $transaction;
            }

            // Fase 2: Validasi okupansi slot tujuan pasca-mutasi batch (mendukung relokasi berantai & merge eksplisit intra-batch secara atomik)
            if ($type === 'transfer' && !empty($pendingTransferChecks)) {
                $laterMergedBySlot = [];
                foreach ($pendingTransferChecks as $entry) {
                    if ($entry['allow_merge_slot']) {
                        $sk = $entry['slot_key'];
                        $cid = $entry['component_id'];
                        $laterMergedBySlot[$sk][$cid] = max($laterMergedBySlot[$sk][$cid] ?? -1, $entry['order']);
                    }
                }

                foreach ($pendingTransferChecks as $entry) {
                    if ($entry['allow_merge_slot'] || $entry['to_location_id'] === null) {
                        continue;
                    }

                    $otherOccupants = $this->findDestinationSlotOccupants(
                        $entry['to_location_id'],
                        $entry['to_slot'],
                        $entry['component_id'],
                        $hasCompSlotCols,
                        $hasSbSlotCols,
                        $hasCompSourceCol
                    );

                    // Kecualikan penghuni yang baru masuk pada urutan lebih akhir di batch ini DENGAN persetujuan eksplisit 'Gabungkan ke slot yang sama'
                    $sk = $entry['slot_key'];
                    $otherOccupants = array_values(array_filter($otherOccupants, function (array $occ) use ($laterMergedBySlot, $sk, $entry) {
                        $occCid = (int) $occ['component_id'];
                        $mergedOrder = $laterMergedBySlot[$sk][$occCid] ?? null;
                        return $mergedOrder === null || $mergedOrder <= $entry['order'];
                    }));

                    if (!empty($otherOccupants)) {
                        $destCode = $entry['to_slot']['specific_code']
                            ?: (Location::whereKey($entry['to_location_id'])->value('rack_code') ?? "ID {$entry['to_location_id']}");
                        $namesPreview = collect($otherOccupants)
                            ->take(2)
                            ->map(fn ($o) => "[{$o['part_number']}] {$o['name']}")
                            ->implode(', ');
                        if (count($otherOccupants) > 2) {
                            $namesPreview .= ' (+' . (count($otherOccupants) - 2) . ' lainnya)';
                        }

                        throw ValidationException::withMessages([
                            'items' => "Slot tujuan {$destCode} sudah ditempati oleh {$namesPreview}. Centang 'Gabungkan ke slot yang sama' jika ingin berbagi slot, atau pindahkan dulu komponen tersebut ke HOLDING.",
                        ]);
                    }
                }
            }

            foreach ($pendingActivityLogs as $logEntry) {
                ActivityLogger::transaction(
                    $logEntry['type'],
                    $logEntry['description'],
                    $logEntry['transaction'],
                    $logEntry['properties']
                );
            }

            if (count($createdTransactions) === 1) {
                $single = $createdTransactions[0];
                return redirect()->route('transactions.show', $single)
                    ->with('success', "Transaksi {$single->transaction_number} berhasil diproses!");
            }

            $numbers = collect($createdTransactions)->pluck('transaction_number')->implode(', ');
            return redirect()->route('transactions.index')
                ->with('success', count($createdTransactions) . " transaksi berhasil diproses (1 komponen per kode transaksi): {$numbers}");
        });
    }

    /**
     * Resolve a non-null origin location ID for outbound / transfer stock deduction.
     */
    protected function resolveOriginLocationId(int $componentId, ?int $requestedLocationId): int
    {
        if ($requestedLocationId) {
            return $requestedLocationId;
        }

        $stockedLocationId = StockBalance::where('component_id', $componentId)
            ->where('quantity', '>', 0)
            ->orderByDesc('quantity')
            ->value('location_id');

        if ($stockedLocationId) {
            return (int) $stockedLocationId;
        }

        $defaultLocationId = Component::whereKey($componentId)->value('default_location_id');
        if ($defaultLocationId) {
            return (int) $defaultLocationId;
        }

        return Location::ensureUnassignedLocationExists()->id;
    }

    /**
     * Resolve a non-null destination location ID for inbound / return / transfer addition.
     */
    protected function resolveDestinationLocationId(int $componentId, ?int $requestedLocationId): int
    {
        if ($requestedLocationId) {
            return $requestedLocationId;
        }

        $defaultLocationId = Component::whereKey($componentId)->value('default_location_id');
        if ($defaultLocationId) {
            return (int) $defaultLocationId;
        }

        return Location::ensureUnassignedLocationExists()->id;
    }

    /**
     * Add positive stock quantity to the specified non-null location (and specific slot when provided).
     */
    protected function addStockToLocation(int $componentId, int $locationId, float $qty, array $toSlot = [], bool $hasSbSlotCols = false): void
    {
        $query = StockBalance::where('component_id', $componentId)
            ->where('location_id', $locationId);
        $this->applySlotFilter($query, $toSlot, $hasSbSlotCols);

        $balance = $query->orderByDesc('quantity')->first();

        if (!$balance) {
            $attrs = [
                'component_id' => $componentId,
                'location_id' => $locationId,
                'quantity' => 0,
            ];
            if ($hasSbSlotCols) {
                $attrs['shelf_level'] = $toSlot['shelf_level'] ?? null;
                $attrs['slot_number'] = $toSlot['slot_number'] ?? null;
                $attrs['specific_location_code'] = $toSlot['specific_code'] ?? null;
            }
            $balance = new StockBalance($attrs);
        } elseif ($hasSbSlotCols && !empty($toSlot['specific_code']) && empty($balance->specific_location_code)) {
            $balance->shelf_level = $toSlot['shelf_level'] ?? $balance->shelf_level;
            $balance->slot_number = $toSlot['slot_number'] ?? $balance->slot_number;
            $balance->specific_location_code = $toSlot['specific_code'];
        }

        $balance->quantity = (float) $balance->quantity + $qty;
        $balance->save();
    }

    /**
     * Deduct stock quantity cleanly from existing balance rows at the origin location (and slot when provided).
     */
    protected function deductStockFromLocation(int $componentId, int $locationId, float $qty, array $fromSlot = [], bool $hasSbSlotCols = false): void
    {
        $query = StockBalance::where('component_id', $componentId)
            ->where('location_id', $locationId);
        $this->applySlotFilter($query, $fromSlot, $hasSbSlotCols);

        $balances = $query->orderByDesc('quantity')->get();

        $remaining = $qty;
        foreach ($balances as $balance) {
            if ($remaining <= 0) {
                break;
            }
            $available = (float) $balance->quantity;
            $take = min($available, $remaining);
            $balance->quantity = max(0, $available - $take);
            $balance->save();
            $remaining -= $take;
        }
    }

    /**
     * Build flat naturally-sorted catalog of pure slot codes (e.g. R1-L1-01, Floor 1B, HOLDING)
     * with live occupant lists (stocked components + zero-stock default-assigned components).
     */
    protected function buildSlotCatalog($locations, $stockRows, $locationsById, array $slotOccupantsMap = []): array
    {
        $catalogMap = [];

        foreach ($locations as $loc) {
            $isHolding = strtoupper((string) $loc->rack_code) === 'HOLDING';
            if ($isHolding || $loc->is_pallet) {
                $code = $isHolding ? 'HOLDING' : $loc->clean_rack_code;
                $catalogMap[$code] = [
                    'code' => $code,
                    'location_id' => (int) $loc->id,
                    'shelf_level' => null,
                    'slot_number' => null,
                    'is_floor' => true,
                    'is_holding' => $isHolding,
                    'occupants' => $isHolding ? [] : array_values($slotOccupantsMap[$code] ?? []),
                    'sort_group' => $isHolding ? 3 : 2,
                ];
                continue;
            }

            $totalLevels = max(1, (int) ($loc->total_levels ?: 1));
            $cleanRack = $loc->clean_rack_code ?: 'R1';
            $sortGroup = preg_match('/^R\d+$/i', $cleanRack) ? 0 : 1;

            for ($lvl = 1; $lvl <= $totalLevels; $lvl++) {
                $slotsCount = $loc->getSlotsForLevel($lvl);
                $levelCode = "L{$lvl}";
                for ($s = 1; $s <= $slotsCount; $s++) {
                    $slotCode = str_pad((string) $s, 2, '0', STR_PAD_LEFT);
                    $fullCode = "{$cleanRack}-{$levelCode}-{$slotCode}";
                    $catalogMap[$fullCode] = [
                        'code' => $fullCode,
                        'location_id' => (int) $loc->id,
                        'shelf_level' => $levelCode,
                        'slot_number' => $slotCode,
                        'is_floor' => false,
                        'is_holding' => false,
                        'occupants' => array_values($slotOccupantsMap[$fullCode] ?? []),
                        'sort_group' => $sortGroup,
                    ];
                }
            }
        }

        // Safety net: pastikan setiap slot aktif di stock_balances (>0) selalu tersedia dalam katalog
        foreach ($stockRows as $row) {
            $loc = $locationsById->get($row->location_id);
            if (!$loc) {
                continue;
            }
            $code = $this->formatStockBalanceSlotCode($row, $loc);
            if ($code === null || isset($catalogMap[$code])) {
                continue;
            }
            $isHolding = strtoupper((string) $loc->rack_code) === 'HOLDING';
            $parsed = $this->parseLevelSlotFromCode($code);
            $catalogMap[$code] = [
                'code' => $code,
                'location_id' => (int) $loc->id,
                'shelf_level' => $isHolding || $loc->is_pallet ? null : ($row->shelf_level ?: $parsed['shelf_level']),
                'slot_number' => $isHolding || $loc->is_pallet ? null : ($row->slot_number ?: $parsed['slot_number']),
                'is_floor' => $isHolding || $loc->is_pallet,
                'is_holding' => $isHolding,
                'occupants' => $isHolding ? [] : array_values($slotOccupantsMap[$code] ?? []),
                'sort_group' => $isHolding ? 3 : ($loc->is_pallet ? 2 : (preg_match('/^R\d+-/i', $code) ? 0 : 1)),
            ];
        }

        $items = array_values($catalogMap);
        usort($items, function (array $a, array $b) {
            if ($a['sort_group'] !== $b['sort_group']) {
                return $a['sort_group'] <=> $b['sort_group'];
            }
            return strnatcasecmp($a['code'], $b['code']);
        });

        return array_map(function (array $entry) {
            unset($entry['sort_group']);
            return $entry;
        }, $items);
    }

    /**
     * Find other active components currently occupying the destination slot
     * (either via stock_balances > 0 OR default address assignment).
     * HOLDING is always exempt as a shared transit area.
     */
    protected function findDestinationSlotOccupants(
        int $locationId,
        array $toSlot,
        int $excludeComponentId,
        bool $hasCompSlotCols,
        bool $hasSbSlotCols,
        bool $hasCompSourceCol = false
    ): array {
        $destLoc = Location::find($locationId);
        if (!$destLoc || strtoupper((string) $destLoc->rack_code) === 'HOLDING') {
            return [];
        }

        $occupants = [];

        // 1. Komponen lain yang punya stok fisik > 0 di slot tujuan (kecualikan ad-hoc WR)
        $stockQuery = StockBalance::where('location_id', $locationId)
            ->where('component_id', '!=', $excludeComponentId)
            ->where('quantity', '>', 0);
        $this->applySlotFilter($stockQuery, $toSlot, $hasSbSlotCols);

        $compRelationCols = $hasCompSourceCol
            ? 'component:id,part_number,name,uom,is_active,source'
            : 'component:id,part_number,name,uom,is_active';
        $stockBalances = $stockQuery->with($compRelationCols)->get();
        foreach ($stockBalances as $sb) {
            if (!$sb->component || !$sb->component->is_active) {
                continue;
            }
            if ($hasCompSourceCol && ($sb->component->source ?? 'master') === 'wr_adhoc') {
                continue;
            }
            $cid = (int) $sb->component_id;
            if (!isset($occupants[$cid])) {
                $occupants[$cid] = [
                    'component_id' => $cid,
                    'part_number' => $sb->component->part_number,
                    'name' => $sb->component->name,
                    'quantity' => 0.0,
                ];
            }
            $occupants[$cid]['quantity'] += (float) $sb->quantity;
        }

        // 2. Komponen lain yang beralamat resmi (default) di slot tujuan (termasuk yang stoknya 0 — Opsi A, kecualikan ad-hoc WR)
        $selectCols = ['id', 'part_number', 'name', 'is_active'];
        if ($hasCompSlotCols) {
            $selectCols[] = 'default_shelf_level';
            $selectCols[] = 'default_slot_number';
        }
        $defaultCompsQuery = Component::where('is_active', true)
            ->where('id', '!=', $excludeComponentId)
            ->where('default_location_id', $locationId);
        if ($hasCompSourceCol) {
            $defaultCompsQuery->masterCatalog();
        }
        $defaultComps = $defaultCompsQuery->get($selectCols);

        foreach ($defaultComps as $comp) {
            $cid = (int) $comp->id;
            if (isset($occupants[$cid])) {
                continue;
            }

            if ($destLoc->is_pallet || !$toSlot['has_slot'] || !$hasCompSlotCols) {
                $occupants[$cid] = [
                    'component_id' => $cid,
                    'part_number' => $comp->part_number,
                    'name' => $comp->name,
                    'quantity' => 0.0,
                ];
                continue;
            }

            if (empty($comp->default_shelf_level)) {
                // Jangan klaim slot spesifik jika komponen lama belum punya default_shelf_level dan sudah punya stok di slot lain
                $hasStockElsewhereOnRack = StockBalance::where('component_id', $cid)
                    ->where('location_id', $locationId)
                    ->where('quantity', '>', 0)
                    ->exists();
                if ($hasStockElsewhereOnRack) {
                    continue;
                }
                $compCode = $destLoc->formatSpecificCode('L1', '01');
            } else {
                $compCode = $destLoc->formatSpecificCode($comp->default_shelf_level, $comp->default_slot_number ?: '01');
            }

            if (strcasecmp($compCode, (string) $toSlot['specific_code']) === 0) {
                $occupants[$cid] = [
                    'component_id' => $cid,
                    'part_number' => $comp->part_number,
                    'name' => $comp->name,
                    'quantity' => 0.0,
                ];
            }
        }

        return array_values($occupants);
    }

    protected function formatStockBalanceSlotCode($row, ?Location $loc): ?string
    {
        if (!$loc) {
            return null;
        }

        if (strtoupper((string) $loc->rack_code) === 'HOLDING') {
            return 'HOLDING';
        }

        if ($loc->is_pallet) {
            return $loc->clean_rack_code;
        }

        $rawSpecific = trim((string) ($row->specific_location_code ?? ''));
        if ($rawSpecific !== '') {
            if (strcasecmp($rawSpecific, 'HOLDING-TRANSIT') === 0) {
                return 'HOLDING';
            }
            // Normalisasi kode lama berawalan zona (mis. 1-R3-L3-05 -> R3-L3-05)
            $cleanRack = $loc->clean_rack_code;
            if (preg_match('/^[^-]+-(' . preg_quote($cleanRack, '/') . '-L\d+-\d+)$/i', $rawSpecific, $m)) {
                return strtoupper($m[1]);
            }
            return $rawSpecific;
        }

        $lvl = $row->shelf_level ?? null;
        $slot = $row->slot_number ?? null;
        if (!empty($lvl) || !empty($slot)) {
            return $loc->formatSpecificCode($lvl ?: 'L1', $slot ?: '01');
        }

        return $loc->clean_rack_code;
    }

    protected function formatLocationDefaultSlotCode(Location $loc, ?string $shelfLevel, ?string $slotNumber): string
    {
        if (strtoupper((string) $loc->rack_code) === 'HOLDING') {
            return 'HOLDING';
        }
        if ($loc->is_pallet) {
            return $loc->clean_rack_code;
        }
        if (!empty($shelfLevel) || !empty($slotNumber)) {
            return $loc->formatSpecificCode($shelfLevel ?: 'L1', $slotNumber ?: '01');
        }
        return $loc->formatSpecificCode('L1', '01');
    }

    protected function parseLevelSlotFromCode(?string $code): array
    {
        $raw = trim((string) $code);
        if ($raw !== '' && preg_match('/-L(\d+)-(\d+)$/i', $raw, $m)) {
            return [
                'shelf_level' => 'L' . (int) $m[1],
                'slot_number' => str_pad((string) ((int) $m[2]), 2, '0', STR_PAD_LEFT),
            ];
        }

        return ['shelf_level' => null, 'slot_number' => null];
    }

    protected function normalizeSlotPayload(?int $locationId, ?string $shelfLevel, ?string $slotNumber, ?string $specificCode): array
    {
        if ($locationId === null) {
            return [
                'location_id' => null,
                'shelf_level' => null,
                'slot_number' => null,
                'specific_code' => null,
                'has_slot' => false,
            ];
        }

        $loc = Location::find($locationId);
        if (!$loc) {
            return [
                'location_id' => $locationId,
                'shelf_level' => null,
                'slot_number' => null,
                'specific_code' => $specificCode ? trim($specificCode) : null,
                'has_slot' => false,
            ];
        }

        if (strtoupper((string) $loc->rack_code) === 'HOLDING') {
            return [
                'location_id' => $locationId,
                'shelf_level' => null,
                'slot_number' => null,
                'specific_code' => 'HOLDING',
                'has_slot' => false,
            ];
        }

        if ($loc->is_pallet) {
            return [
                'location_id' => $locationId,
                'shelf_level' => null,
                'slot_number' => null,
                'specific_code' => $loc->clean_rack_code,
                'has_slot' => false,
            ];
        }

        $lvl = trim((string) $shelfLevel);
        $slot = trim((string) $slotNumber);
        if ($lvl === '' || $slot === '') {
            $parsed = $this->parseLevelSlotFromCode($specificCode);
            if ($lvl === '' && $parsed['shelf_level']) {
                $lvl = $parsed['shelf_level'];
            }
            if ($slot === '' && $parsed['slot_number']) {
                $slot = $parsed['slot_number'];
            }
        }

        if ($lvl !== '' && $slot !== '') {
            $lvlDigits = preg_replace('/[^0-9]/', '', $lvl) ?: '1';
            $slotDigits = preg_replace('/[^0-9]/', '', $slot) ?: '01';
            $normLvl = 'L' . (int) $lvlDigits;
            $normSlot = str_pad((string) ((int) $slotDigits), 2, '0', STR_PAD_LEFT);

            return [
                'location_id' => $locationId,
                'shelf_level' => $normLvl,
                'slot_number' => $normSlot,
                'specific_code' => $loc->formatSpecificCode($normLvl, $normSlot),
                'has_slot' => true,
            ];
        }

        return [
            'location_id' => $locationId,
            'shelf_level' => null,
            'slot_number' => null,
            'specific_code' => $loc->clean_rack_code,
            'has_slot' => false,
        ];
    }

    protected function buildTransferSlotKey(int $locationId, array $slot): string
    {
        if (!empty($slot['has_slot']) && !empty($slot['specific_code'])) {
            return $locationId . ':' . strtoupper((string) $slot['specific_code']);
        }

        return $locationId . ':LOC';
    }

    protected function applySlotFilter($query, array $slot, bool $hasSbSlotCols): void
    {
        if (!$hasSbSlotCols || empty($slot['has_slot']) || empty($slot['specific_code'])) {
            return;
        }

        $code = $slot['specific_code'];
        $lvl = $slot['shelf_level'];
        $slotNum = $slot['slot_number'];
        $slotVariants = array_values(array_unique(array_filter([
            $slotNum,
            $slotNum !== null ? ltrim((string) $slotNum, '0') : null,
        ], fn ($v) => $v !== null && $v !== '')));

        $query->where(function ($q) use ($code, $lvl, $slotVariants) {
            $q->where('specific_location_code', $code)
              ->orWhere('specific_location_code', 'like', "%-{$code}");
            if ($lvl && !empty($slotVariants)) {
                $q->orWhere(function ($q2) use ($lvl, $slotVariants) {
                    $q2->where('shelf_level', $lvl)->whereIn('slot_number', $slotVariants);
                });
            }
        });
    }

    public function show(Transaction $transaction)
    {
        $transaction->load(['user', 'items.component', 'items.fromLocation', 'items.toLocation', 'workRequest']);
        return view('transactions.show', compact('transaction'));
    }

    /**
     * Cetak massal slip mutasi gudang (Hemat Kertas: 2 slip per lembar HVS/A4)
     */
    public function bulkPrint(Request $request)
    {
        $rawIds = $request->input('ids');
        if (is_string($rawIds)) {
            $ids = array_filter(explode(',', $rawIds));
        } elseif (is_array($rawIds)) {
            $ids = array_filter($rawIds);
        } else {
            $ids = [];
        }

        if (empty($ids)) {
            return redirect()->route('transactions.index')->with('error', 'Silakan pilih minimal 1 transaksi untuk dicetak.');
        }

        $transactions = Transaction::with(['user', 'items.component', 'items.fromLocation', 'items.toLocation', 'workRequest'])
            ->whereIn('id', $ids)
            ->latest('transaction_date')
            ->latest('id')
            ->get();

        if ($transactions->isEmpty()) {
            return redirect()->route('transactions.index')->with('error', 'Tidak ditemukan transaksi yang valid untuk dicetak.');
        }

        ActivityLogger::transaction(
            'printed',
            "Mencetak massal slip mutasi gudang: " . count($transactions) . " dokumen.",
            null,
            ['count' => count($transactions), 'transaction_numbers' => $transactions->pluck('transaction_number')->all()]
        );

        return view('transactions.print_sheet', compact('transactions'));
    }

    /**
     * Export Riwayat Transaksi Komponen ke file Excel (.xlsx) dengan breakdown per item komponen.
     */
    public function exportExcel(Request $request)
    {
        $scope = $request->get('scope', 'all');
        $query = Transaction::with(['user', 'items.component', 'items.fromLocation', 'items.toLocation', 'workRequest']);

        if ($scope === 'current_filter') {
            if ($request->filled('type')) {
                $this->applyTypeFilter($query, $request->type);
            }
            if ($request->filled('search')) {
                $this->applySearchFilter($query, $request->search);
            }
        } elseif ($scope === 'custom') {
            if ($request->filled('type') && $request->type !== 'all') {
                $this->applyTypeFilter($query, $request->type);
            }
            if ($request->filled('start_date')) {
                $query->whereDate('transaction_date', '>=', $request->start_date);
            }
            if ($request->filled('end_date')) {
                $query->whereDate('transaction_date', '<=', $request->end_date);
            }
        }

        $transactions = $query->latest('transaction_date')->latest('id')->get();

        $fileName = 'Transaksi_Komponen_' . date('Ymd_His') . '.xlsx';
        $tempPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'export_trx_' . uniqid() . '.xlsx';

        $writer = new \OpenSpout\Writer\XLSX\Writer();
        $writer->openToFile($tempPath);

        $headerStyle = (new \OpenSpout\Common\Entity\Style\Style())->setFontBold();
        $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues([
            'No. Transaksi & Tgl',
            'Tipe Mutasi',
            'No. SPK / Referensi',
            'Item Komponen',
            'Petugas / Operator',
        ], $headerStyle));

        $rowCount = 0;
        foreach ($transactions as $tx) {
            $dateFormatted = $tx->transaction_date ? \Carbon\Carbon::parse($tx->transaction_date)->format('d/m/Y') : '-';
            $txAndDate = "{$tx->transaction_number} ({$dateFormatted})";
            $typeLabel = $this->formatMutationTypeLabel($tx);
            $refParts = array_filter([$tx->spk_number, $tx->reference_document]);
            $refText = !empty($refParts) ? implode(' / ', $refParts) : '-';
            $operator = $tx->user?->name ?? '-';

            if ($tx->items->isEmpty()) {
                $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues([
                    $txAndDate,
                    $typeLabel,
                    $refText,
                    '-',
                    $operator,
                ]));
                $rowCount++;
                continue;
            }

            foreach ($tx->items as $item) {
                $pn = $item->component?->part_number ?: '-';
                $compName = $item->component?->name ?: 'Komponen Terhapus';
                $uom = $item->component?->uom ?: 'PCS';
                $qty = (float) $item->quantity;

                $fromCode = ($item->from_specific_code || $item->fromLocation) ? $item->from_display_code : null;
                $toCode = ($item->to_specific_code || $item->toLocation) ? $item->to_display_code : null;
                if ($fromCode && $toCode) {
                    $rackInfo = "Rak: {$fromCode} -> {$toCode}";
                } elseif ($toCode) {
                    $rackInfo = "Rak Tujuan: {$toCode}";
                } elseif ($fromCode) {
                    $rackInfo = "Rak Asal: {$fromCode}";
                } else {
                    $rackInfo = 'Rak: -';
                }

                $itemText = "[{$pn}] {$compName} - {$qty} {$uom} ({$rackInfo})";

                $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues([
                    $txAndDate,
                    $typeLabel,
                    $refText,
                    $itemText,
                    $operator,
                ]));
                $rowCount++;
            }
        }

        $writer->close();

        ActivityLogger::transaction(
            'exported',
            "Mengekspor {$rowCount} baris data Transaksi Komponen ke Excel (scope: {$scope}).",
            null,
            ['scope' => $scope, 'transaction_count' => $transactions->count(), 'row_count' => $rowCount]
        );

        return response()->download($tempPath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Apply mutation type filter consistently across index and export.
     */
    protected function applyTypeFilter($query, string $type): void
    {
        if ($type === 'inbound_wr') {
            $query->where('type', 'inbound')
                  ->where(function ($q) {
                      $q->whereNotNull('work_request_id')
                        ->orWhere('reference_document', 'like', 'WRI%')
                        ->orWhere('transaction_number', 'like', '%IN-WRI%');
                  });
        } elseif ($type === 'inbound_manual') {
            $query->where('type', 'inbound')
                  ->whereNull('work_request_id')
                  ->where(function ($q) {
                      $q->where('reference_document', 'not like', 'WRI%')
                        ->orWhereNull('reference_document');
                  })
                  ->where('transaction_number', 'not like', '%IN-WRI%');
        } else {
            $query->where('type', $type);
        }
    }

    /**
     * Apply keyword search filter consistently across index and export.
     */
    protected function applySearchFilter($query, string $search): void
    {
        $query->where(function ($q) use ($search) {
            $q->where('transaction_number', 'like', "%{$search}%")
              ->orWhere('spk_number', 'like', "%{$search}%")
              ->orWhere('reference_document', 'like', "%{$search}%")
              ->orWhere('notes', 'like', "%{$search}%");
        });
    }

    /**
     * Format human-readable mutation type label for Excel export.
     */
    protected function formatMutationTypeLabel(Transaction $tx): string
    {
        if ($tx->type === 'inbound') {
            $isWri = $tx->work_request_id !== null
                || str_starts_with((string) $tx->reference_document, 'WRI')
                || str_contains((string) $tx->transaction_number, 'IN-WRI');
            return $isWri ? 'Penerimaan WRI (Inbound)' : 'Penerimaan (Inbound)';
        }

        return match ($tx->type) {
            'outbound' => 'Pengeluaran (Outbound)',
            'transfer' => 'Transfer Antar Rak',
            'return' => 'Retur Material',
            default => strtoupper((string) $tx->type),
        };
    }
}
