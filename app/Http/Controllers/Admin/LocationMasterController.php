<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Models\Zone;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class LocationMasterController extends Controller
{
    public function index(Request $request)
    {
        $isAdminRoute = $request->routeIs('admin.*');
        $routePrefix = $isAdminRoute ? 'admin.locations-master' : 'locations-master';

        [$kpiSummary, $slotMetricsMap, $availableRackIds] = $this->buildLocationMetrics();

        $query = Location::withCount(['components', 'stockBalances'])
            ->withSum('stockBalances as total_stored_qty', 'quantity');

        if ($request->filled('storage_type')) {
            $type = $request->get('storage_type');
            if ($type === 'holding') {
                $query->where('rack_code', 'HOLDING');
            } elseif ($type === 'floor') {
                $query->whereIn('storage_type', ['floor', 'pallet'])->where('rack_code', '!=', 'HOLDING');
            } elseif ($type === 'rack') {
                $query->where('storage_type', 'rack')->where('rack_code', '!=', 'HOLDING');
            } elseif ($type === 'empty') {
                $query->where('storage_type', 'rack')
                    ->where('rack_code', '!=', 'HOLDING')
                    ->whereDoesntHave('stockBalances', fn ($q) => $q->where('quantity', '>', 0));
            } elseif ($type === 'available') {
                $query->whereIn('id', !empty($availableRackIds) ? $availableRackIds : [0]);
            }
        }

        if ($request->filled('q')) {
            $term = '%' . trim((string) $request->q) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('rack_code', 'like', $term)
                    ->orWhere('rack_number', 'like', $term)
                    ->orWhere('description', 'like', $term);
            });
        }

        $locations = $query
            ->orderByRaw("CASE WHEN rack_code = 'HOLDING' THEN 1 ELSE 0 END ASC")
            ->orderByRaw("CASE WHEN storage_type IN ('floor', 'pallet') THEN 1 ELSE 0 END ASC")
            ->orderByRaw('LENGTH(rack_code) ASC, rack_code ASC')
            ->paginate($this->resolvePerPage($request, 50))
            ->withQueryString();

        $locations->getCollection()->transform(function (Location $loc) use ($slotMetricsMap) {
            $m = $slotMetricsMap[$loc->id] ?? ['total_slots' => 0, 'occupied_slots' => 0, 'occupancy_pct' => 0];
            $loc->setAttribute('total_slots_metric', $m['total_slots']);
            $loc->setAttribute('occupied_slots_metric', $m['occupied_slots']);
            $loc->setAttribute('occupancy_pct_metric', $m['occupancy_pct']);
            return $loc;
        });

        $nextRackNumber = $this->resolveNextRackSequence('rack');
        $nextFloorNumber = $this->resolveNextRackSequence('floor');
        $existingRackCodes = Location::where('storage_type', 'rack')
            ->where('rack_code', '!=', 'HOLDING')
            ->pluck('rack_code')
            ->filter()
            ->unique()
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();

        return view('admin.locations.index', compact(
            'locations',
            'kpiSummary',
            'nextRackNumber',
            'nextFloorNumber',
            'existingRackCodes',
            'isAdminRoute',
            'routePrefix'
        ));
    }

    public function store(Request $request)
    {
        $validated = $this->validateLocationPayload($request);
        $warehouse = Warehouse::ensureDefaultWarehouseExists();
        $zone = Zone::where('warehouse_id', $warehouse->id)->first();

        [$rackCode, $rackNumber, $storageType] = $this->resolveRackIdentity($validated);

        $duplicateExists = Location::whereRaw('UPPER(rack_code) = ?', [strtoupper($rackCode)])->exists();
        if ($duplicateExists) {
            $errField = $storageType === 'floor' ? 'floor_name' : 'rack_number_seq';
            throw ValidationException::withMessages([
                $errField => "Kode lokasi {$rackCode} sudah terdaftar.",
            ]);
        }

        $levels = $storageType === 'floor' ? 1 : (int) $validated['total_levels'];
        $defaultSlots = $storageType === 'floor' ? 1 : (int) $validated['slots_per_level'];
        [$levelSlotsConfig, $slots, $totalSlotsCount, $description] = $this->resolveLevelSlotsPayload(
            $validated,
            $storageType,
            $rackNumber,
            $levels,
            $defaultSlots
        );

        $location = Location::create([
            'warehouse_id' => $warehouse->id,
            'zone_id' => $zone?->id,
            'zone_code' => $zone?->code ?: '1',
            'zone_name' => $zone?->name ?: 'Area 1',
            'aisle' => null,
            'rack_number' => $rackNumber,
            'storage_type' => $storageType,
            'rack_code' => $rackCode,
            'bin_level' => $storageType === 'floor'
                ? 'Floor'
                : ($levels > 1 ? "Lantai 1-{$levels}" : 'Lantai 1'),
            'total_levels' => $levels,
            'slots_per_level' => $slots,
            'level_slots_config' => $levelSlotsConfig,
            'description' => $description,
            'max_capacity' => max(20, $totalSlotsCount * 2),
            'grid_x' => 1,
            'grid_y' => 1,
            'grid_w' => 1,
            'grid_h' => 1,
            'color' => $storageType === 'floor' ? 'amber' : 'blue',
        ]);

        Cache::forget('dashboard_kpi_metrics');

        ActivityLogger::system(
            'created',
            "Menambahkan lokasi penyimpanan baru: {$location->full_rack_code} ({$location->rack_number}).",
            $location,
            [
                'rack_code' => $location->rack_code,
                'storage_type' => $storageType,
                'total_levels' => $levels,
                'slots_per_level' => $slots,
            ]
        );

        return redirect()->route($this->resolveRouteName($request, 'index'))
            ->with('success', "Lokasi {$location->full_rack_code} ({$location->rack_number}) berhasil ditambahkan dan siap dipilih di dropdown komponen.");
    }

    public function show(Request $request, Location $location)
    {
        $isAdminRoute = $request->routeIs('admin.*');
        $routePrefix = $isAdminRoute ? 'admin.locations-master' : 'locations-master';

        $location->load([
            'warehouse',
            'zone',
            'stockBalances' => function ($q) {
                $q->with('component')
                    ->orderBy('shelf_level')
                    ->orderBy('slot_number');
            },
            'components' => function ($q) {
                $q->withSum('stockBalances as total_stock_sum', 'quantity')
                    ->orderBy('name');
            },
        ]);

        $assignedWithoutStockHere = $location->components->filter(function ($comp) use ($location) {
            return !$location->stockBalances->contains('component_id', $comp->id);
        })->values();

        $allRackSlots = $this->buildOrderedRackSlots($location);

        return view('locations.show', compact(
            'location',
            'assignedWithoutStockHere',
            'allRackSlots',
            'isAdminRoute',
            'routePrefix'
        ));
    }

    public function previewRackCodes(Request $request, Location $location)
    {
        $validated = $request->validate([
            'codes' => 'required|array|min:1|max:500',
            'codes.*' => 'required|string|max:80',
        ], [
            'codes.required' => 'Pilih minimal satu kode rak untuk dicetak.',
            'codes.min' => 'Pilih minimal satu kode rak untuk dicetak.',
        ]);

        $formattedCodes = collect($validated['codes'])
            ->map(fn ($code) => $this->formatDisplayRackCode((string) $code))
            ->filter(fn ($code) => $code !== '')
            ->values()
            ->all();

        if (empty($formattedCodes)) {
            return back()->with('error', 'Tidak ada kode rak valid yang dipilih.');
        }

        $isAdminRoute = $request->routeIs('admin.*');
        $routePrefix = $isAdminRoute ? 'admin.locations-master' : 'locations-master';

        return view('locations.print_rack_codes', compact(
            'location',
            'formattedCodes',
            'isAdminRoute',
            'routePrefix'
        ));
    }

    public function update(Request $request, Location $location)
    {
        if (strtoupper((string) $location->rack_code) === 'HOLDING') {
            $request->validate([
                'description' => 'nullable|string|max:255',
            ]);

            $location->update([
                'description' => !empty($request->description) ? trim($request->description) : $location->description,
            ]);

            return redirect()->route($this->resolveRouteName($request, 'index'))
                ->with('success', 'Catatan area penampungan HOLDING berhasil diperbarui.');
        }

        $validated = $this->validateLocationPayload($request);
        [$rackCode, $rackNumber, $storageType] = $this->resolveRackIdentity($validated);

        $duplicateExists = Location::where('id', '!=', $location->id)
            ->whereRaw('UPPER(rack_code) = ?', [strtoupper($rackCode)])
            ->exists();

        if ($duplicateExists) {
            $errField = $storageType === 'floor' ? 'floor_name' : 'rack_number_seq';
            throw ValidationException::withMessages([
                $errField => "Kode lokasi {$rackCode} sudah terdaftar pada lokasi lain.",
            ]);
        }

        $levels = $storageType === 'floor' ? 1 : (int) $validated['total_levels'];
        $defaultSlots = $storageType === 'floor' ? 1 : (int) $validated['slots_per_level'];
        [$levelSlotsConfig, $slots, $totalSlotsCount, $description] = $this->resolveLevelSlotsPayload(
            $validated,
            $storageType,
            $rackNumber,
            $levels,
            $defaultSlots
        );

        $location->update([
            'aisle' => null,
            'rack_number' => $rackNumber,
            'storage_type' => $storageType,
            'rack_code' => $rackCode,
            'bin_level' => $storageType === 'floor'
                ? 'Floor'
                : ($levels > 1 ? "Lantai 1-{$levels}" : 'Lantai 1'),
            'total_levels' => $levels,
            'slots_per_level' => $slots,
            'level_slots_config' => $levelSlotsConfig,
            'description' => $description,
            'max_capacity' => max(20, $totalSlotsCount * 2),
        ]);

        Cache::forget('dashboard_kpi_metrics');

        ActivityLogger::system(
            'updated',
            "Memperbarui konfigurasi lokasi {$location->full_rack_code} ({$location->rack_number}).",
            $location,
            [
                'rack_code' => $location->rack_code,
                'storage_type' => $storageType,
                'total_levels' => $levels,
                'slots_per_level' => $slots,
            ]
        );

        return redirect()->route($this->resolveRouteName($request, 'index'))
            ->with('success', "Konfigurasi {$location->full_rack_code} ({$location->rack_number}) berhasil diperbarui.");
    }

    public function destroy(Request $request, Location $location)
    {
        if (strtoupper((string) $location->rack_code) === 'HOLDING') {
            return redirect()->route($this->resolveRouteName($request, 'index'))
                ->with('error', 'Lokasi penampungan sistem (HOLDING) tidak dapat dihapus.');
        }

        $blockReasons = $this->collectDeletionBlockers($location);
        if (!empty($blockReasons)) {
            return redirect()->route($this->resolveRouteName($request, 'index'))
                ->with('error', "Lokasi {$location->full_rack_code} ({$location->rack_number}) tidak dapat dihapus karena masih " . implode(', ', $blockReasons) . '.');
        }

        $label = "{$location->full_rack_code} ({$location->rack_number})";

        DB::transaction(function () use ($location) {
            if (Schema::hasTable('stock_balances')) {
                DB::table('stock_balances')
                    ->where('location_id', $location->id)
                    ->where('quantity', '<=', 0)
                    ->delete();
            }

            $location->delete();
        });

        Cache::forget('dashboard_kpi_metrics');

        ActivityLogger::system(
            'deleted',
            "Menghapus lokasi penyimpanan kosong {$label}.",
            null,
            ['rack_label' => $label]
        );

        return redirect()->route($this->resolveRouteName($request, 'index'))
            ->with('success', "Lokasi {$label} berhasil dihapus.");
    }

    private function validateLocationPayload(Request $request): array
    {
        return $request->validate([
            'storage_type' => 'required|in:rack,floor',
            'rack_number_seq' => 'required_if:storage_type,rack|nullable|integer|min:1',
            'floor_name' => 'nullable|string|max:50',
            'total_levels' => 'required_if:storage_type,rack|nullable|integer|min:1',
            'slots_per_level' => 'required_if:storage_type,rack|nullable|integer|min:1',
            'use_custom_level_slots' => 'nullable|boolean',
            'level_slots' => 'nullable|array',
            'level_slots.*' => 'nullable|integer|min:1',
        ], [
            'storage_type.required' => 'Jenis penyimpanan wajib dipilih.',
            'rack_number_seq.required_if' => 'Nomor urut Rak wajib diisi.',
            'rack_number_seq.min' => 'Nomor urut Rak minimal 1.',
            'floor_name.max' => 'Nama / kode Floor maksimal 50 karakter.',
            'total_levels.min' => 'Jumlah lantai minimal 1.',
            'slots_per_level.min' => 'Jumlah slot per lantai minimal 1.',
            'level_slots.*.min' => 'Jumlah slot pada setiap lantai minimal 1.',
        ]);
    }

    /**
     * Resolve uniform or per-level slot configuration and capacity summary.
     *
     * @return array{0: array<string, int>|null, 1: int, 2: int, 3: string}
     */
    private function resolveLevelSlotsPayload(
        array $validated,
        string $storageType,
        string $rackNumber,
        int $levels,
        int $defaultSlots
    ): array {
        if ($storageType === 'floor') {
            return [null, 1, 1, $rackNumber];
        }

        $useCustom = !empty($validated['use_custom_level_slots']);
        if (!$useCustom) {
            return [
                null,
                $defaultSlots,
                $levels * $defaultSlots,
                "{$rackNumber} ({$levels} Lantai × {$defaultSlots} Slot)",
            ];
        }

        $rawLevelSlots = $validated['level_slots'] ?? [];
        $config = [];
        $summaryParts = [];

        for ($lvl = 1; $lvl <= $levels; $lvl++) {
            $val = isset($rawLevelSlots[$lvl])
                ? (int) $rawLevelSlots[$lvl]
                : (isset($rawLevelSlots[(string) $lvl]) ? (int) $rawLevelSlots[(string) $lvl] : $defaultSlots);
            $val = max(1, $val);
            $config[(string) $lvl] = $val;
            $summaryParts[] = "L{$lvl}:{$val}";
        }

        $maxSlots = max($config);
        $totalSlots = array_sum($config);
        $description = "{$rackNumber} ({$levels} Lantai • " . implode(', ', $summaryParts) . ')';

        return [$config, $maxSlots, $totalSlots, $description];
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function resolveRackIdentity(array $validated): array
    {
        $storageType = $validated['storage_type'];

        if ($storageType === 'floor') {
            $customFloor = trim((string) ($validated['floor_name'] ?? ''));
            if ($customFloor === '') {
                if (!empty($validated['rack_number_seq'])) {
                    $seq = (int) $validated['rack_number_seq'];
                    return ["Floor {$seq}", "Floor {$seq}", 'floor'];
                }

                throw ValidationException::withMessages([
                    'floor_name' => 'Nama / kode Floor wajib diisi.',
                ]);
            }

            if (strtoupper($customFloor) === 'HOLDING') {
                throw ValidationException::withMessages([
                    'floor_name' => 'Nama HOLDING dicadangkan untuk sistem dan tidak dapat digunakan.',
                ]);
            }

            return [$customFloor, $customFloor, 'floor'];
        }

        $seq = (int) $validated['rack_number_seq'];
        return ["R{$seq}", "Rak {$seq}", 'rack'];
    }

    private function resolveNextRackSequence(string $type = 'rack'): int
    {
        $maxNum = 0;
        $pattern = $type === 'floor' ? '/^(?:Floor\s*|PLT)(\d+)$/i' : '/^R(\d+)$/i';
        $codes = Location::pluck('rack_code');
        foreach ($codes as $code) {
            if (preg_match($pattern, (string) $code, $m)) {
                $maxNum = max($maxNum, (int) $m[1]);
            }
        }

        return $maxNum + 1;
    }

    private function collectDeletionBlockers(Location $location): array
    {
        $reasons = [];

        if (Schema::hasTable('components')) {
            $compCount = DB::table('components')->where('default_location_id', $location->id)->count();
            if ($compCount > 0) {
                $reasons[] = "terdaftar sebagai rak default pada {$compCount} komponen";
            }
        }

        if (Schema::hasTable('stock_balances')) {
            $stockCount = DB::table('stock_balances')
                ->where('location_id', $location->id)
                ->where('quantity', '>', 0)
                ->count();
            if ($stockCount > 0) {
                $reasons[] = "memiliki {$stockCount} baris stok aktif (> 0 pcs)";
            }
        }

        if (Schema::hasTable('work_requests')) {
            $wrCount = DB::table('work_requests')->where('target_location_id', $location->id)->count();
            if ($wrCount > 0) {
                $reasons[] = "menjadi tujuan pada {$wrCount} tiket Work Request";
            }
        }

        if (Schema::hasTable('transaction_items')) {
            $trxCount = DB::table('transaction_items')
                ->where('from_location_id', $location->id)
                ->orWhere('to_location_id', $location->id)
                ->count();
            if ($trxCount > 0) {
                $reasons[] = "tercatat dalam {$trxCount} item riwayat transaksi barang";
            }
        }

        if (Schema::hasTable('disposal_items')) {
            $dispCount = DB::table('disposal_items')->where('from_location_id', $location->id)->count();
            if ($dispCount > 0) {
                $reasons[] = "tercatat pada {$dispCount} item disposal";
            }
        }

        if (Schema::hasTable('cycle_count_items')) {
            $ccCount = DB::table('cycle_count_items')->where('location_id', $location->id)->count();
            if ($ccCount > 0) {
                $reasons[] = "tercatat pada {$ccCount} item Stok Opname";
            }
        }

        return $reasons;
    }

    private function buildOrderedRackSlots(Location $location): array
    {
        if (strtoupper((string) $location->rack_code) === 'HOLDING') {
            $code = 'HOLDING-TRANSIT';
            return [[
                'raw_code' => $code,
                'display_code' => $this->formatDisplayRackCode($code),
                'level_code' => 'HOLDING',
                'slot_code' => '01',
                'is_occupied' => $location->stockBalances->isNotEmpty(),
                'component_name' => $location->stockBalances->first()?->component?->name,
            ]];
        }

        if ($location->is_pallet) {
            $code = $location->clean_rack_code;
            return [[
                'raw_code' => $code,
                'display_code' => $this->formatDisplayRackCode($code),
                'level_code' => 'Floor',
                'slot_code' => '01',
                'is_occupied' => $location->stockBalances->isNotEmpty(),
                'component_name' => $location->stockBalances->first()?->component?->name,
            ]];
        }

        $totalLevels = max(1, (int) ($location->total_levels ?? 1));
        $slots = [];
        $balances = $location->stockBalances;

        for ($lvl = 1; $lvl <= $totalLevels; $lvl++) {
            $levelCode = "L{$lvl}";
            $slotsCount = $location->getSlotsForLevel($lvl);

            for ($s = 1; $s <= $slotsCount; $s++) {
                $slotCode = str_pad((string) $s, 2, '0', STR_PAD_LEFT);
                $rawCode = $location->formatSpecificCode($levelCode, $slotCode);

                $matching = $balances->first(function ($sb) use ($lvl, $slotCode, $rawCode) {
                    if ($sb->specific_location_code && strcasecmp($sb->specific_location_code, $rawCode) === 0) {
                        return true;
                    }
                    $sbLvlNum = (int) preg_replace('/[^0-9]/', '', (string) ($sb->shelf_level ?? ''));
                    $sbSlotNum = str_pad((string) preg_replace('/[^0-9]/', '', (string) ($sb->slot_number ?? '')), 2, '0', STR_PAD_LEFT);
                    return $sbLvlNum === $lvl && $sbSlotNum === $slotCode;
                });

                $slots[] = [
                    'raw_code' => $rawCode,
                    'display_code' => $this->formatDisplayRackCode($rawCode),
                    'level_code' => $levelCode,
                    'slot_code' => $slotCode,
                    'is_occupied' => $matching !== null,
                    'component_name' => $matching?->component?->name,
                ];
            }
        }

        return $slots;
    }

    private function formatDisplayRackCode(string $code): string
    {
        $trimmed = trim($code);
        if ($trimmed === '') {
            return '';
        }

        return (string) preg_replace('/\s*-\s*/', ' - ', $trimmed);
    }

    /**
     * Build global KPI summary and accurate per-location unique slot occupancy metrics.
     *
     * @return array{0: array<string, int|float|null>, 1: array<int, array<string, int>>, 2: int[]}
     */
    private function buildLocationMetrics(): array
    {
        $uniqueSlotsByLocation = [];
        $activeBalances = StockBalance::where('quantity', '>', 0)
            ->get(['location_id', 'shelf_level', 'slot_number', 'specific_location_code']);

        foreach ($activeBalances as $sb) {
            $locId = (int) $sb->location_id;
            $slotKey = $sb->specific_location_code
                ? strtoupper(trim((string) $sb->specific_location_code))
                : strtoupper(trim(($sb->shelf_level ?: 'L1') . '-' . str_pad((string) preg_replace('/\D+/', '', (string) ($sb->slot_number ?: '01')), 2, '0', STR_PAD_LEFT)));
            $uniqueSlotsByLocation[$locId][$slotKey] = true;
        }

        $allLocations = Location::withCount(['stockBalances' => fn ($q) => $q->where('quantity', '>', 0)])
            ->withSum('stockBalances as total_stored_qty', 'quantity')
            ->get();

        $rackCount = 0;
        $floorCount = 0;
        $holdingCount = 0;
        $totalRackSlots = 0;
        $occupiedRackSlots = 0;
        $emptyRacksCount = 0;
        $availableRackIds = [];
        $holdingItemsCount = 0;
        $holdingQty = 0.0;
        $holdingLocationId = null;

        $slotMetricsMap = [];

        foreach ($allLocations as $loc) {
            $isHolding = strtoupper((string) $loc->rack_code) === 'HOLDING';
            $isFloor = !$isHolding && $loc->is_pallet;

            if ($isHolding) {
                $holdingCount++;
                $holdingItemsCount += (int) ($loc->stock_balances_count ?? 0);
                $holdingQty += (float) ($loc->total_stored_qty ?? 0);
                $holdingLocationId = $loc->id;
                $slotMetricsMap[$loc->id] = ['total_slots' => 0, 'occupied_slots' => 0, 'occupancy_pct' => 0];
                continue;
            }

            if ($isFloor) {
                $floorCount++;
                $slotMetricsMap[$loc->id] = ['total_slots' => 0, 'occupied_slots' => 0, 'occupancy_pct' => 0];
                continue;
            }

            $rackCount++;
            $levels = max(1, (int) ($loc->total_levels ?? 1));
            $totalSlots = 0;
            for ($lvl = 1; $lvl <= $levels; $lvl++) {
                $totalSlots += $loc->getSlotsForLevel($lvl);
            }

            $occupiedSlots = min($totalSlots, count($uniqueSlotsByLocation[$loc->id] ?? []));
            $pct = $totalSlots > 0 ? (int) min(100, round(($occupiedSlots / $totalSlots) * 100)) : 0;

            $totalRackSlots += $totalSlots;
            $occupiedRackSlots += $occupiedSlots;

            if ($occupiedSlots === 0 && (float) ($loc->total_stored_qty ?? 0) <= 0) {
                $emptyRacksCount++;
            }
            if ($occupiedSlots < $totalSlots) {
                $availableRackIds[] = $loc->id;
            }

            $slotMetricsMap[$loc->id] = [
                'total_slots' => $totalSlots,
                'occupied_slots' => $occupiedSlots,
                'occupancy_pct' => $pct,
            ];
        }

        $kpiSummary = [
            'total_locations' => $allLocations->count(),
            'rack_count' => $rackCount,
            'floor_count' => $floorCount,
            'holding_count' => $holdingCount,
            'total_rack_slots' => $totalRackSlots,
            'occupied_rack_slots' => $occupiedRackSlots,
            'available_rack_slots' => max(0, $totalRackSlots - $occupiedRackSlots),
            'global_occupancy_pct' => $totalRackSlots > 0 ? (int) min(100, round(($occupiedRackSlots / $totalRackSlots) * 100)) : 0,
            'empty_racks_count' => $emptyRacksCount,
            'available_racks_count' => count($availableRackIds),
            'holding_items_count' => $holdingItemsCount,
            'holding_qty' => $holdingQty,
            'holding_location_id' => $holdingLocationId,
        ];

        return [$kpiSummary, $slotMetricsMap, $availableRackIds];
    }

    private function resolveRouteName(Request $request, string $action): string
    {
        $prefix = $request->routeIs('admin.*') ? 'admin.locations-master' : 'locations-master';

        return "{$prefix}.{$action}";
    }
}
