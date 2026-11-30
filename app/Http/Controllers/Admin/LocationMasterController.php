<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Location;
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

        $warehouses = Warehouse::with(['zones' => function ($q) {
            $q->orderBy('code');
        }])->orderBy('id')->get();

        $allLocationsForCounts = Location::select('id', 'warehouse_id', 'zone_id', 'zone_code')->get();
        foreach ($warehouses as $wh) {
            foreach ($wh->zones as $zone) {
                $zone->computed_locations_count = $allLocationsForCounts->filter(function ($loc) use ($wh, $zone) {
                    if ((int) $loc->zone_id === (int) $zone->id) {
                        return true;
                    }
                    return $loc->zone_id === null
                        && (int) $loc->warehouse_id === (int) $wh->id
                        && (string) $loc->zone_code === (string) $zone->code;
                })->count();
            }
        }

        $query = Location::with(['warehouse', 'zone'])
            ->withCount(['components', 'stockBalances'])
            ->withSum('stockBalances as total_stored_qty', 'quantity');

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->warehouse_id);
        }

        if ($request->filled('zone_id')) {
            $selectedZone = Zone::find($request->zone_id);
            if ($selectedZone) {
                $query->where(function ($q) use ($selectedZone) {
                    $q->where('zone_id', $selectedZone->id)
                        ->orWhere(function ($sub) use ($selectedZone) {
                            $sub->whereNull('zone_id')
                                ->where('warehouse_id', $selectedZone->warehouse_id)
                                ->where('zone_code', $selectedZone->code);
                        });
                });
            }
        }

        if ($request->filled('storage_type')) {
            $type = $request->get('storage_type');
            if ($type === 'holding') {
                $query->where('rack_code', 'HOLDING');
            } elseif (in_array($type, ['rack', 'pallet'], true)) {
                $query->where('storage_type', $type)->where('rack_code', '!=', 'HOLDING');
            }
        }

        if ($request->filled('q')) {
            $term = '%' . trim((string) $request->q) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('rack_code', 'like', $term)
                    ->orWhere('rack_number', 'like', $term)
                    ->orWhere('zone_code', 'like', $term)
                    ->orWhere('zone_name', 'like', $term)
                    ->orWhere('aisle', 'like', $term)
                    ->orWhere('description', 'like', $term);
            });
        }

        $locations = $query
            ->orderByRaw("CASE WHEN rack_code = 'HOLDING' THEN 1 ELSE 0 END ASC")
            ->orderBy('warehouse_id')
            ->orderBy('zone_code')
            ->orderByRaw('LENGTH(rack_code) ASC, rack_code ASC')
            ->paginate($this->resolvePerPage($request, 50))
            ->withQueryString();

        $zonesFlat = Zone::with('warehouse')->orderBy('warehouse_id')->orderBy('code')->get()
            ->map(fn ($z) => [
                'id' => $z->id,
                'warehouse_id' => $z->warehouse_id,
                'code' => $z->code,
                'name' => $z->name,
            ])->values();

        $nextRackNumber = $this->resolveNextRackSequence();

        return view('admin.locations.index', compact(
            'warehouses',
            'locations',
            'zonesFlat',
            'nextRackNumber',
            'isAdminRoute',
            'routePrefix'
        ));
    }

    public function store(Request $request)
    {
        $validated = $this->validateLocationPayload($request);

        $warehouse = Warehouse::findOrFail((int) $validated['warehouse_id']);
        $zone = Zone::where('id', (int) $validated['zone_id'])
            ->where('warehouse_id', $warehouse->id)
            ->first();

        if (!$zone) {
            throw ValidationException::withMessages([
                'zone_id' => 'Zona/Area yang dipilih tidak termasuk dalam gedung tersebut.',
            ]);
        }

        [$rackCode, $rackNumber, $storageType] = $this->resolveRackIdentity($validated);

        $duplicateExists = Location::where('warehouse_id', $warehouse->id)
            ->where('zone_code', $zone->code)
            ->whereRaw('UPPER(rack_code) = ?', [strtoupper($rackCode)])
            ->exists();

        if ($duplicateExists) {
            throw ValidationException::withMessages([
                'rack_number_seq' => "Kode rak {$zone->code}-{$rackCode} sudah terdaftar di {$warehouse->name}.",
            ]);
        }

        $levels = (int) $validated['total_levels'];
        $slots = (int) $validated['slots_per_level'];

        $location = Location::create([
            'warehouse_id' => $warehouse->id,
            'zone_id' => $zone->id,
            'zone_code' => $zone->code,
            'zone_name' => $zone->name,
            'aisle' => !empty($validated['aisle']) ? trim($validated['aisle']) : null,
            'rack_number' => $rackNumber,
            'storage_type' => $storageType,
            'rack_code' => $rackCode,
            'bin_level' => $storageType === 'pallet'
                ? 'Floor Pallet'
                : ($levels > 1 ? "Lantai 1-{$levels}" : 'Lantai 1'),
            'total_levels' => $levels,
            'slots_per_level' => $slots,
            'description' => !empty($validated['description'])
                ? trim($validated['description'])
                : "{$rackNumber} Area {$zone->code} ({$warehouse->name})",
            'max_capacity' => max(20, $levels * $slots * 2),
            'grid_x' => 1,
            'grid_y' => 1,
            'grid_w' => 1,
            'grid_h' => 1,
            'color' => $storageType === 'pallet' ? 'amber' : 'blue',
        ]);

        Cache::forget('dashboard_kpi_metrics');

        ActivityLogger::system(
            'created',
            "Menambahkan lokasi penyimpanan baru: {$location->full_rack_code} ({$location->rack_number}) di {$warehouse->name} dengan {$levels} lantai × {$slots} slot.",
            $location,
            [
                'rack_code' => $location->rack_code,
                'zone_code' => $zone->code,
                'warehouse_id' => $warehouse->id,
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

        return view('locations.show', compact(
            'location',
            'assignedWithoutStockHere',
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
        $warehouse = Warehouse::findOrFail((int) $validated['warehouse_id']);
        $zone = Zone::where('id', (int) $validated['zone_id'])
            ->where('warehouse_id', $warehouse->id)
            ->first();

        if (!$zone) {
            throw ValidationException::withMessages([
                'zone_id' => 'Zona/Area yang dipilih tidak termasuk dalam gedung tersebut.',
            ]);
        }

        [$rackCode, $rackNumber, $storageType] = $this->resolveRackIdentity($validated);

        $duplicateExists = Location::where('id', '!=', $location->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('zone_code', $zone->code)
            ->whereRaw('UPPER(rack_code) = ?', [strtoupper($rackCode)])
            ->exists();

        if ($duplicateExists) {
            throw ValidationException::withMessages([
                'rack_number_seq' => "Kode rak {$zone->code}-{$rackCode} sudah terdaftar pada lokasi lain di {$warehouse->name}.",
            ]);
        }

        $levels = (int) $validated['total_levels'];
        $slots = (int) $validated['slots_per_level'];

        $location->update([
            'warehouse_id' => $warehouse->id,
            'zone_id' => $zone->id,
            'zone_code' => $zone->code,
            'zone_name' => $zone->name,
            'aisle' => !empty($validated['aisle']) ? trim($validated['aisle']) : null,
            'rack_number' => $rackNumber,
            'storage_type' => $storageType,
            'rack_code' => $rackCode,
            'bin_level' => $storageType === 'pallet'
                ? 'Floor Pallet'
                : ($levels > 1 ? "Lantai 1-{$levels}" : 'Lantai 1'),
            'total_levels' => $levels,
            'slots_per_level' => $slots,
            'description' => !empty($validated['description']) ? trim($validated['description']) : $location->description,
            'max_capacity' => max(20, $levels * $slots * 2),
        ]);

        Cache::forget('dashboard_kpi_metrics');

        ActivityLogger::system(
            'updated',
            "Memperbarui konfigurasi lokasi {$location->full_rack_code} ({$location->rack_number}) menjadi {$levels} lantai × {$slots} slot.",
            $location,
            [
                'rack_code' => $location->rack_code,
                'zone_code' => $zone->code,
                'warehouse_id' => $warehouse->id,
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
        $validated = $request->validate([
            'warehouse_id' => 'required|integer|exists:warehouses,id',
            'zone_id' => 'required|integer|exists:zones,id',
            'mode' => 'required|in:numbered,custom',
            'storage_type' => 'required|in:rack,pallet',
            'rack_number_seq' => 'nullable|integer|min:1',
            'custom_rack_code' => 'nullable|string|max:30',
            'custom_rack_name' => 'nullable|string|max:60',
            'total_levels' => 'required|integer|min:1',
            'slots_per_level' => 'required|integer|min:1',
            'aisle' => 'nullable|string|max:60',
            'description' => 'nullable|string|max:255',
        ], [
            'warehouse_id.required' => 'Gedung penyimpanan wajib dipilih.',
            'zone_id.required' => 'Area / Zona wajib dipilih.',
            'total_levels.min' => 'Jumlah lantai minimal 1.',
            'slots_per_level.min' => 'Jumlah slot per lantai minimal 1.',
        ]);

        if ($validated['mode'] === 'numbered' && empty($validated['rack_number_seq'])) {
            throw ValidationException::withMessages([
                'rack_number_seq' => 'Nomor urut rak/pallet wajib diisi.',
            ]);
        }

        if ($validated['mode'] === 'custom') {
            if (empty(trim((string) ($validated['custom_rack_code'] ?? '')))) {
                throw ValidationException::withMessages([
                    'custom_rack_code' => 'Kode khusus lokasi wajib diisi (misal: BOX-BIRU).',
                ]);
            }
            if (empty(trim((string) ($validated['custom_rack_name'] ?? '')))) {
                throw ValidationException::withMessages([
                    'custom_rack_name' => 'Nama lokasi wajib diisi.',
                ]);
            }
            if (strtoupper(trim((string) $validated['custom_rack_code'])) === 'HOLDING') {
                throw ValidationException::withMessages([
                    'custom_rack_code' => 'Kode HOLDING dicadangkan khusus untuk sistem.',
                ]);
            }
        }

        return $validated;
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function resolveRackIdentity(array $validated): array
    {
        $storageType = $validated['storage_type'];

        if ($validated['mode'] === 'custom') {
            $rackCode = strtoupper(trim((string) preg_replace('/\s+/', '-', (string) $validated['custom_rack_code'])));
            $rackNumber = trim((string) $validated['custom_rack_name']);

            return [$rackCode, $rackNumber, $storageType];
        }

        $seq = (int) $validated['rack_number_seq'];
        if ($storageType === 'pallet') {
            return ["PLT{$seq}", "Pallet {$seq}", 'pallet'];
        }

        return ["R{$seq}", "Rak {$seq}", 'rack'];
    }

    private function resolveNextRackSequence(): int
    {
        $maxNum = 0;
        $codes = Location::pluck('rack_code');
        foreach ($codes as $code) {
            if (preg_match('/^R(\d+)$/i', (string) $code, $m)) {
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

    private function resolveRouteName(Request $request, string $action): string
    {
        $prefix = $request->routeIs('admin.*') ? 'admin.locations-master' : 'locations-master';

        return "{$prefix}.{$action}";
    }
}
