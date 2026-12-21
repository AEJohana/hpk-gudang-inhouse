<?php

namespace App\Http\Controllers;

use App\Models\Component;
use App\Models\Location;
use App\Models\QrRequest;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

class QrRequestController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->get('status');
        $currentStatus = in_array($status, ['pending', 'printed', 'all'], true) ? $status : 'pending';

        $rawLocationFilter = trim((string) $request->get('location_filter', 'all'));
        $locationFilter = ($rawLocationFilter === 'unassigned' || ctype_digit($rawLocationFilter))
            ? $rawLocationFilter
            : 'all';

        $holdingLocationIds = $this->resolveHoldingLocationIds();

        $counts = QrRequest::selectRaw("
            COUNT(*) as total,
            COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending,
            COUNT(CASE WHEN status = 'printed' THEN 1 END) as printed
        ")->first() ?? (object) ['total' => 0, 'pending' => 0, 'printed' => 0];

        [$locationOptions, $unassignedTicketCount, $activeLocationLabel] = $this->buildIndexLocationOptions(
            $currentStatus,
            $locationFilter,
            $holdingLocationIds
        );

        $query = QrRequest::with(['component.defaultLocation', 'requestedBy']);
        $this->applyIndexFilters($query, $request, $currentStatus, $locationFilter, $holdingLocationIds);

        $qrRequests = $query->latest()->paginate($this->resolvePerPage($request, 15))->withQueryString();
        $filteredTotal = (int) $qrRequests->total();
        $searchQuery = trim((string) $request->input('q', ''));

        return view('qr_requests.index', compact(
            'qrRequests',
            'currentStatus',
            'counts',
            'locationFilter',
            'locationOptions',
            'unassignedTicketCount',
            'activeLocationLabel',
            'filteredTotal',
            'searchQuery'
        ))->fragmentIf($request->boolean('_live'), 'results');
    }

    public function create(Request $request)
    {
        $holdingLocationIds = $this->resolveHoldingLocationIds();
        $holdingSet = array_flip($holdingLocationIds);

        $hasSourceCol = Schema::hasColumn('components', 'source');
        $hasLocationsTable = Schema::hasTable('locations') && Schema::hasColumn('components', 'default_location_id');
        $hasCategoryRel = Schema::hasTable('component_categories') && Schema::hasColumn('components', 'component_category_id');
        $hasUomRel = Schema::hasTable('uoms') && Schema::hasColumn('components', 'uom_id');
        $hasStockBalances = Schema::hasTable('stock_balances');

        $withRelations = [];
        if ($hasLocationsTable) {
            $withRelations[] = 'defaultLocation';
        }
        if ($hasCategoryRel) {
            $withRelations[] = 'componentCategory';
        }
        if ($hasUomRel) {
            $withRelations[] = 'uomRelation';
        }

        $componentQuery = Component::where('is_active', true);
        if ($hasSourceCol) {
            $componentQuery->masterCatalog();
        }
        if (!empty($withRelations)) {
            $componentQuery->with($withRelations);
        }
        if ($hasStockBalances) {
            $componentQuery->withSum('stockBalances as total_stock_sum', 'quantity');
        }

        $components = $componentQuery->orderBy('name')->get();
        $selectedComponentId = (string) $request->get('component_id', '');

        $qrHistoryMap = [];
        $pendingQrMap = [];
        if (Schema::hasTable('qr_requests')) {
            $qrStats = QrRequest::select('component_id', 'status')
                ->distinct()
                ->get();
            foreach ($qrStats as $row) {
                $cid = (int) $row->component_id;
                $qrHistoryMap[$cid] = true;
                if ($row->status === 'pending') {
                    $pendingQrMap[$cid] = true;
                }
            }
        }

        $recentRackMovedDaysMap = [];
        if (Schema::hasTable('activity_log')) {
            $movedLogs = Activity::where('subject_type', Component::class)
                ->where('event', 'rack_moved')
                ->where('created_at', '>=', now()->subDays(30))
                ->selectRaw('subject_id, MAX(created_at) as last_moved_at')
                ->groupBy('subject_id')
                ->get();
            foreach ($movedLogs as $log) {
                $movedAt = Carbon::parse($log->last_moved_at);
                $recentRackMovedDaysMap[(int) $log->subject_id] = (int) $movedAt->diffInDays(now());
            }
        }

        $rackGroupsMap = [];
        $unassignedCount = 0;

        $componentsJson = $components->map(function (Component $comp) use (
            $holdingSet,
            $qrHistoryMap,
            $pendingQrMap,
            $recentRackMovedDaysMap,
            &$rackGroupsMap,
            &$unassignedCount
        ) {
            $loc = $comp->relationLoaded('defaultLocation') ? $comp->defaultLocation : null;
            $locId = $comp->default_location_id ? (int) $comp->default_location_id : null;
            $isUnassigned = !$locId
                || isset($holdingSet[$locId])
                || ($loc && strtoupper((string) $loc->rack_code) === 'HOLDING');

            $rackCode = null;
            $rackLabel = 'Belum Punya Rak';
            $shelfLevel = null;

            if ($isUnassigned) {
                $unassignedCount++;
            } elseif ($loc) {
                $rackCode = $loc->clean_rack_code;
                $rackLabel = $loc->is_pallet
                    ? $loc->clean_rack_code
                    : ($loc->clean_rack_code . ' — ' . $loc->display_rack_name);

                if (!$loc->is_pallet) {
                    $rawLevel = strtoupper(trim((string) ($comp->default_shelf_level ?: 'L1')));
                    $shelfLevel = $rawLevel !== '' ? $rawLevel : 'L1';
                }

                if (!isset($rackGroupsMap[$locId])) {
                    $rackGroupsMap[$locId] = [
                        'id' => (string) $locId,
                        'rack_code' => $rackCode,
                        'label' => $rackLabel,
                        'display_name' => $loc->display_rack_name,
                        'storage_type' => $loc->is_pallet ? 'floor' : 'rack',
                        'is_floor' => (bool) $loc->is_pallet,
                        'count' => 0,
                        'levels_map' => [],
                    ];
                }

                $rackGroupsMap[$locId]['count']++;
                if ($shelfLevel !== null) {
                    $rackGroupsMap[$locId]['levels_map'][$shelfLevel] = ($rackGroupsMap[$locId]['levels_map'][$shelfLevel] ?? 0) + 1;
                }
            }

            $fullLocation = $isUnassigned
                ? ($loc && strtoupper((string) $loc->rack_code) === 'HOLDING' ? 'HOLDING (Belum Punya Rak)' : 'Belum diatur')
                : ($comp->default_full_location_code !== '-'
                    ? $comp->default_full_location_code
                    : ($loc ? $loc->full_location_code : 'Belum diatur'));

            $movedDaysAgo = $recentRackMovedDaysMap[$comp->id] ?? null;
            $createdDaysAgo = $comp->created_at ? (int) $comp->created_at->diffInDays(now()) : 999;

            return [
                'id' => (string) $comp->id,
                'part_number' => $comp->part_number,
                'name' => $comp->name,
                'category' => $comp->category_label,
                'uom' => $comp->uom ?: 'Pcs',
                'location_id' => $isUnassigned ? null : ($locId ? (string) $locId : null),
                'rack_code' => $rackCode,
                'rack_label' => $rackLabel,
                'shelf_level' => $shelfLevel,
                'location' => $fullLocation,
                'is_unassigned' => $isUnassigned,
                'has_qr_history' => isset($qrHistoryMap[$comp->id]),
                'has_pending_qr' => isset($pendingQrMap[$comp->id]),
                'created_days_ago' => $createdDaysAgo,
                'moved_days_ago' => $movedDaysAgo,
                'recently_moved_rack' => $movedDaysAgo !== null,
                'dimension' => $comp->dimension_formatted,
                'total_stock' => (float) $comp->total_stock,
                'image_url' => $comp->image_url,
                'is_pdf' => $comp->image_path ? str_ends_with(strtolower($comp->image_path), '.pdf') : false,
                'specs' => $comp->specification ?: '',
            ];
        })->values();

        $rackGroups = collect($rackGroupsMap)
            ->sort(function (array $a, array $b) {
                $typeCmp = ($a['is_floor'] ? 1 : 0) <=> ($b['is_floor'] ? 1 : 0);
                if ($typeCmp !== 0) {
                    return $typeCmp;
                }
                return strnatcasecmp($a['rack_code'], $b['rack_code']);
            })
            ->map(function (array $group) {
                $levels = collect($group['levels_map'])
                    ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE)
                    ->map(fn ($cnt, $lvl) => ['code' => (string) $lvl, 'count' => (int) $cnt])
                    ->values()
                    ->all();

                unset($group['levels_map']);
                $group['levels'] = $levels;

                return $group;
            })
            ->values();

        return view('qr_requests.create', compact(
            'components',
            'selectedComponentId',
            'componentsJson',
            'rackGroups',
            'unassignedCount'
        ));
    }

    public function store(Request $request)
    {
        // Mendukung input multi-item keranjang (cart_data JSON string atau array items)
        $items = [];
        if ($request->filled('cart_data')) {
            $decoded = json_decode($request->cart_data, true);
            if (is_array($decoded)) {
                $items = $decoded;
            }
        } elseif ($request->has('items') && is_array($request->items)) {
            $items = $request->items;
        } elseif ($request->filled('component_id')) {
            // Fallback untuk single-item legacy
            $items = [[
                'component_id' => $request->component_id,
                'label_type' => $request->label_type,
                'print_qty' => $request->print_qty,
                'notes' => $request->notes,
            ]];
        }

        if (empty($items)) {
            return back()->withErrors(['cart' => 'Keranjang permintaan cetak masih kosong.'])->withInput();
        }

        $validatedData = validator(['items' => $items], [
            'items' => 'required|array|min:1|max:500',
            'items.*.component_id' => 'required|exists:components,id',
            'items.*.label_type' => 'required|in:rack,card,item,box',
            'items.*.print_qty' => 'required|integer|min:1|max:5000',
            'items.*.notes' => 'nullable|string|max:255',
        ], [
            'items.max' => 'Maksimal 500 tiket per sekali pengajuan agar sistem tetap optimal.',
        ])->validate();

        $componentIds = collect($validatedData['items'])
            ->pluck('component_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $componentsById = Component::whereIn('id', $componentIds)->get()->keyBy('id');

        // Guardrail #7: Isolasi wr_adhoc dari modul Label QR
        if (Schema::hasColumn('components', 'source')) {
            $hasAdhoc = $componentsById->contains(fn (Component $comp) => ($comp->source ?? 'master') === 'wr_adhoc');
            if ($hasAdhoc) {
                return back()
                    ->withErrors(['cart' => 'Komponen non-master (WR Ad-hoc) tidak diperbolehkan masuk ke pengajuan Label QR.'])
                    ->withInput();
            }
        }

        $monthPrefix = 'QR-REQ-' . date('Ym') . '-';
        $createdRequests = [];

        DB::transaction(function () use ($validatedData, $componentsById, $monthPrefix, &$createdRequests) {
            $usedNumbers = array_flip(
                QrRequest::where('request_number', 'like', $monthPrefix . '%')
                    ->pluck('request_number')
                    ->all()
            );

            $userId = auth()->id();

            foreach ($validatedData['items'] as $item) {
                $requestNumber = $this->generateUniqueRequestNumber($monthPrefix, $usedNumbers);
                $normalizedType = in_array($item['label_type'], ['card', 'item'], true) ? 'card' : $item['label_type'];

                $qrRequest = QrRequest::create([
                    'request_number' => $requestNumber,
                    'component_id' => $item['component_id'],
                    'label_type' => $normalizedType,
                    'print_qty' => $item['print_qty'],
                    'notes' => $item['notes'] ?? null,
                    'status' => 'pending',
                    'requested_by' => $userId,
                ]);

                $createdRequests[] = $qrRequest;
            }

            $totalCreated = count($createdRequests);
            if ($totalCreated <= 10) {
                foreach ($createdRequests as $qrRequest) {
                    $partNumber = $componentsById->get((int) $qrRequest->component_id)?->part_number ?? '-';
                    ActivityLogger::qr(
                        'created',
                        "Membuat permintaan label QR {$qrRequest->request_number} untuk part [{$partNumber}] ({$qrRequest->print_qty} label {$qrRequest->label_type}).",
                        $qrRequest,
                        ['label_type' => $qrRequest->label_type, 'print_qty' => $qrRequest->print_qty]
                    );
                }
            } else {
                $rackCount = collect($createdRequests)->where('label_type', 'rack')->count();
                $cardCount = $totalCreated - $rackCount;
                ActivityLogger::qr(
                    'created',
                    "Mengajukan massal {$totalCreated} tiket permintaan label QR (Rak: {$rackCount}, Kartu: {$cardCount}).",
                    null,
                    [
                        'count' => $totalCreated,
                        'rack_count' => $rackCount,
                        'card_count' => $cardCount,
                        'request_numbers' => collect($createdRequests)->pluck('request_number')->take(50)->all(),
                    ]
                );
            }
        });

        $count = count($createdRequests);
        $message = $count > 1
            ? "Berhasil mengajukan {$count} permintaan cetak label QR ke dalam antrean!"
            : "Permintaan label QR {$createdRequests[0]->request_number} berhasil dibuat!";

        return redirect()->route('qr-requests.index')->with('success', $message);
    }

    public function printThermal(QrRequest $qrRequest)
    {
        $qrRequest->load(['component']);
        if (!$qrRequest->component) {
            return redirect()->route('qr-requests.index')
                ->with('error', "Data komponen untuk tiket {$qrRequest->request_number} tidak ditemukan.");
        }

        $qrRequest->update([
            'status' => 'printed',
            'printed_at' => now(),
        ]);

        ActivityLogger::qr(
            'printed',
            "Mencetak label thermal 70x45mm untuk request {$qrRequest->request_number} [{$qrRequest->component?->part_number}].",
            $qrRequest
        );

        return view('qr_requests.print_thermal', compact('qrRequest'));
    }

    public function printSheet(QrRequest $qrRequest)
    {
        $qrRequest->load(['component']);
        $qrRequest->update([
            'status' => 'printed',
            'printed_at' => now(),
        ]);

        ActivityLogger::qr(
            'printed',
            "Mencetak label lembar A4 untuk request {$qrRequest->request_number} [{$qrRequest->component?->part_number}].",
            $qrRequest
        );

        return view('qr_requests.print_sheet', [
            'qrRequests' => collect([$qrRequest]),
            'qrRequest' => $qrRequest,
            'isBulk' => false,
        ]);
    }

    public function bulkPrint(Request $request)
    {
        $isFilteredMode = $request->boolean('print_filtered');

        if ($isFilteredMode) {
            $status = $request->input('status');
            $currentStatus = in_array($status, ['pending', 'printed', 'all'], true) ? $status : 'pending';
            $rawLocationFilter = trim((string) $request->input('location_filter', 'all'));
            $locationFilter = ($rawLocationFilter === 'unassigned' || ctype_digit($rawLocationFilter))
                ? $rawLocationFilter
                : 'all';
            $holdingLocationIds = $this->resolveHoldingLocationIds();

            $query = QrRequest::with(['component.defaultLocation', 'requestedBy']);
            $this->applyIndexFilters($query, $request, $currentStatus, $locationFilter, $holdingLocationIds);

            $qrRequests = $query->latest()->limit(300)->get();
        } else {
            $validated = $request->validate([
                'ids' => 'required|array|min:1',
                'ids.*' => 'integer|exists:qr_requests,id',
            ]);

            $qrRequests = QrRequest::with(['component.defaultLocation', 'requestedBy'])
                ->whereIn('id', $validated['ids'])
                ->get();
        }

        if ($qrRequests->isEmpty()) {
            return redirect()->back()->with('error', 'Tidak ada tiket label yang valid untuk dicetak.');
        }

        // Urutkan hasil cetak A4 sesuai alamat fisik rak (Rak -> Lantai -> Slot -> Part Number; tanpa rak di akhir)
        $qrRequests = $qrRequests->sort(function (QrRequest $a, QrRequest $b) {
            $compA = $a->component;
            $compB = $b->component;
            $locA = $compA?->default_full_location_code ?? '-';
            $locB = $compB?->default_full_location_code ?? '-';
            $unassignedA = ($locA === '-' || strtoupper($locA) === 'HOLDING') ? 1 : 0;
            $unassignedB = ($locB === '-' || strtoupper($locB) === 'HOLDING') ? 1 : 0;

            if ($unassignedA !== $unassignedB) {
                return $unassignedA <=> $unassignedB;
            }

            $locCmp = strnatcasecmp($locA, $locB);
            if ($locCmp !== 0) {
                return $locCmp;
            }

            return strnatcasecmp((string) ($compA?->part_number ?? ''), (string) ($compB?->part_number ?? ''));
        })->values();

        $now = now();
        QrRequest::whereIn('id', $qrRequests->pluck('id'))
            ->where('status', 'pending')
            ->update([
                'status' => 'printed',
                'printed_at' => $now,
            ]);

        foreach ($qrRequests as $qr) {
            if ($qr->status === 'pending') {
                $qr->status = 'printed';
                $qr->printed_at = $now;
            }
        }

        ActivityLogger::qr(
            'printed',
            "Mencetak massal (bulk print" . ($isFilteredMode ? ' hasil filter' : '') . ") " . $qrRequests->count() . " dokumen label QR terpilih.",
            null,
            [
                'count' => $qrRequests->count(),
                'mode' => $isFilteredMode ? 'filtered' : 'selected',
                'request_numbers' => $qrRequests->pluck('request_number')->take(50)->all(),
            ]
        );

        return view('qr_requests.print_sheet', [
            'qrRequests' => $qrRequests,
            'isBulk' => true,
        ]);
    }

    /**
     * Ambil daftar ID lokasi HOLDING ("Belum Ditempatkan ke Rak").
     */
    protected function resolveHoldingLocationIds(): array
    {
        if (!Schema::hasTable('locations')) {
            return [];
        }

        return Location::whereRaw("UPPER(COALESCE(rack_code, '')) = 'HOLDING'")
            ->orWhere('rack_number', 'Belum Ditempatkan ke Rak')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Terapkan filter antrean (status, lokasi rak/tanpa rak, dan pencarian q) secara konsisten untuk index & bulk print.
     */
    protected function applyIndexFilters($query, Request $request, string $currentStatus, string $locationFilter, array $holdingLocationIds): void
    {
        if ($currentStatus !== 'all') {
            $query->where('status', $currentStatus);
        }

        $hasLocationCol = Schema::hasColumn('components', 'default_location_id');
        if ($hasLocationCol) {
            if ($locationFilter === 'unassigned') {
                $query->whereHas('component', function ($cq) use ($holdingLocationIds) {
                    $cq->where(function ($locQ) use ($holdingLocationIds) {
                        $locQ->whereNull('default_location_id');
                        if (!empty($holdingLocationIds)) {
                            $locQ->orWhereIn('default_location_id', $holdingLocationIds);
                        }
                    });
                });
            } elseif ($locationFilter !== 'all' && ctype_digit($locationFilter)) {
                $targetLocId = (int) $locationFilter;
                $query->whereHas('component', function ($cq) use ($targetLocId) {
                    $cq->where('default_location_id', $targetLocId);
                });
            }
        }

        if ($request->filled('q')) {
            $searchTerm = '%' . trim((string) $request->input('q')) . '%';
            $hasLocationsTable = Schema::hasTable('locations') && $hasLocationCol;

            $query->where(function ($q) use ($searchTerm, $hasLocationsTable) {
                $q->where('request_number', 'like', $searchTerm)
                    ->orWhereHas('component', function ($cq) use ($searchTerm, $hasLocationsTable) {
                        $cq->where('part_number', 'like', $searchTerm)
                            ->orWhere('name', 'like', $searchTerm);
                        if ($hasLocationsTable) {
                            $cq->orWhereHas('defaultLocation', function ($lq) use ($searchTerm) {
                                $lq->where('rack_code', 'like', $searchTerm)
                                    ->orWhere('rack_number', 'like', $searchTerm);
                            });
                        }
                    });
            });
        }
    }

    /**
     * Bangun opsi dropdown filter lokasi rak pada antrean cetak QR.
     */
    protected function buildIndexLocationOptions(string $currentStatus, string $locationFilter, array $holdingLocationIds): array
    {
        $locationOptions = collect();
        $unassignedTicketCount = 0;
        $activeLocationLabel = $locationFilter === 'unassigned' ? 'Belum Punya Rak / Holding' : null;

        if (!Schema::hasTable('locations') || !Schema::hasColumn('components', 'default_location_id')) {
            return [$locationOptions, $unassignedTicketCount, $activeLocationLabel];
        }

        $locStatsQuery = QrRequest::query()
            ->join('components', 'components.id', '=', 'qr_requests.component_id')
            ->selectRaw('components.default_location_id as loc_id, COUNT(qr_requests.id) as ticket_count')
            ->groupBy('components.default_location_id');

        if ($currentStatus !== 'all') {
            $locStatsQuery->where('qr_requests.status', $currentStatus);
        }

        $locCountsMap = $locStatsQuery->pluck('ticket_count', 'loc_id');
        $holdingSet = array_flip($holdingLocationIds);

        $activeLocIds = [];
        foreach ($locCountsMap as $locId => $cnt) {
            if (empty($locId) || isset($holdingSet[(int) $locId])) {
                $unassignedTicketCount += (int) $cnt;
            } else {
                $activeLocIds[(int) $locId] = (int) $cnt;
            }
        }

        if (ctype_digit($locationFilter) && !isset($activeLocIds[(int) $locationFilter])) {
            $activeLocIds[(int) $locationFilter] = 0;
        }

        if (!empty($activeLocIds)) {
            $locations = Location::whereIn('id', array_keys($activeLocIds))->get();
            $locationOptions = $locations
                ->sort(function (Location $a, Location $b) {
                    $typeCmp = ($a->is_pallet ? 1 : 0) <=> ($b->is_pallet ? 1 : 0);
                    if ($typeCmp !== 0) {
                        return $typeCmp;
                    }
                    return strnatcasecmp($a->clean_rack_code, $b->clean_rack_code);
                })
                ->map(function (Location $loc) use ($activeLocIds) {
                    return [
                        'id' => (string) $loc->id,
                        'rack_code' => $loc->clean_rack_code,
                        'label' => $loc->is_pallet
                            ? $loc->clean_rack_code
                            : ($loc->clean_rack_code . ' — ' . $loc->display_rack_name),
                        'count' => (int) ($activeLocIds[$loc->id] ?? 0),
                    ];
                })
                ->values();

            if (ctype_digit($locationFilter)) {
                $matched = $locationOptions->firstWhere('id', $locationFilter);
                if ($matched) {
                    $activeLocationLabel = $matched['label'];
                }
            }
        }

        return [$locationOptions, $unassignedTicketCount, $activeLocationLabel];
    }

    /**
     * Generate nomor tiket QR unik anti-bentrok untuk penyimpanan massal.
     */
    protected function generateUniqueRequestNumber(string $monthPrefix, array &$usedNumbers): string
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $candidate = $monthPrefix . random_int(100, 999) . strtoupper(Str::random(2));
            if (!isset($usedNumbers[$candidate])) {
                $usedNumbers[$candidate] = true;
                return $candidate;
            }
        }

        // Fallback super-unik jika traffic dalam 1 bulan sangat tinggi
        do {
            $candidate = $monthPrefix . strtoupper(Str::random(7));
        } while (isset($usedNumbers[$candidate]));

        $usedNumbers[$candidate] = true;

        return $candidate;
    }
}
