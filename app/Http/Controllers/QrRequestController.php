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
    public const MAX_STORE_TICKETS = 2000;
    public const MAX_ALL_PER_PAGE = 2000;
    public const MAX_STICKERS_PER_PDF = 200; // 10 halaman A4 (20 stiker/halaman)

    public function index(Request $request)
    {
        $status = $request->get('status');
        $currentStatus = in_array($status, ['pending', 'printed', 'all'], true) ? $status : 'pending';

        $rawLocationFilter = trim((string) $request->get('location_filter', 'all'));
        $locationFilter = ($rawLocationFilter === 'unassigned' || ctype_digit($rawLocationFilter))
            ? $rawLocationFilter
            : 'all';

        $rawLabelTypeFilter = trim((string) $request->get('label_type_filter', 'all'));
        $labelTypeFilter = in_array($rawLabelTypeFilter, ['all', 'rack', 'card'], true)
            ? $rawLabelTypeFilter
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
        $this->applyIndexFilters($query, $request, $currentStatus, $locationFilter, $holdingLocationIds, 'all');

        $labelTypeCounts = (clone $query)
            ->selectRaw("
                COUNT(*) as all_count,
                COUNT(CASE WHEN qr_requests.label_type = 'rack' THEN 1 END) as rack_count,
                COUNT(CASE WHEN qr_requests.label_type != 'rack' THEN 1 END) as card_count
            ")
            ->first();
        $labelTypeSummary = [
            'all' => (int) ($labelTypeCounts->all_count ?? 0),
            'rack' => (int) ($labelTypeCounts->rack_count ?? 0),
            'card' => (int) ($labelTypeCounts->card_count ?? 0),
        ];

        if ($labelTypeFilter === 'rack') {
            $query->where('qr_requests.label_type', 'rack');
        } elseif ($labelTypeFilter === 'card') {
            $query->whereIn('qr_requests.label_type', ['card', 'item', 'box']);
        }

        $filteredTotal = (int) (clone $query)->count();
        $canShowAllPerPage = $filteredTotal > 0 && $filteredTotal <= self::MAX_ALL_PER_PAGE;
        $rawPerPage = strtolower(trim((string) $request->query('per_page', '')));
        $isAllPerPage = $rawPerPage === 'all' && $canShowAllPerPage;
        $perPage = $isAllPerPage ? max(1, $filteredTotal) : $this->resolvePerPage($request, 15);

        $qrRequests = $query->latest()->paginate($perPage)->withQueryString();
        $searchQuery = trim((string) $request->input('q', ''));
        $maxStickersPerPdf = self::MAX_STICKERS_PER_PDF;

        return view('qr_requests.index', compact(
            'qrRequests',
            'currentStatus',
            'counts',
            'locationFilter',
            'labelTypeFilter',
            'labelTypeSummary',
            'locationOptions',
            'unassignedTicketCount',
            'activeLocationLabel',
            'filteredTotal',
            'canShowAllPerPage',
            'isAllPerPage',
            'maxStickersPerPdf',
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
        $categoryCountsMap = [];
        $unassignedCount = 0;

        $componentsJson = $components->map(function (Component $comp) use (
            $holdingSet,
            $qrHistoryMap,
            $pendingQrMap,
            $recentRackMovedDaysMap,
            &$rackGroupsMap,
            &$categoryCountsMap,
            &$unassignedCount
        ) {
            $categoryLabel = trim((string) $comp->category_label);
            if ($categoryLabel === '') {
                $categoryLabel = 'Belum Dikategorikan';
            }
            $categoryCountsMap[$categoryLabel] = ($categoryCountsMap[$categoryLabel] ?? 0) + 1;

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
                'category' => $categoryLabel,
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

        $categoryGroups = collect($categoryCountsMap)
            ->map(fn ($cnt, $name) => ['name' => (string) $name, 'count' => (int) $cnt])
            ->sort(function (array $a, array $b) {
                $aUncat = strcasecmp($a['name'], 'Belum Dikategorikan') === 0 ? 1 : 0;
                $bUncat = strcasecmp($b['name'], 'Belum Dikategorikan') === 0 ? 1 : 0;
                if ($aUncat !== $bUncat) {
                    return $aUncat <=> $bUncat;
                }
                return strnatcasecmp($a['name'], $b['name']);
            })
            ->values();

        $maxStoreTickets = self::MAX_STORE_TICKETS;
        $maxStickersPerPdf = self::MAX_STICKERS_PER_PDF;

        return view('qr_requests.create', compact(
            'components',
            'selectedComponentId',
            'componentsJson',
            'rackGroups',
            'categoryGroups',
            'unassignedCount',
            'maxStoreTickets',
            'maxStickersPerPdf'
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
            'items' => 'required|array|min:1|max:' . self::MAX_STORE_TICKETS,
            'items.*.component_id' => 'required|exists:components,id',
            'items.*.label_type' => 'required|in:rack,card,item,box',
            'items.*.print_qty' => 'required|integer|min:1|max:5000',
            'items.*.notes' => 'nullable|string|max:255',
        ], [
            'items.max' => 'Maksimal ' . number_format(self::MAX_STORE_TICKETS) . ' tiket per sekali pengajuan agar sistem tetap optimal.',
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
        $createdCount = 0;
        $firstRequestNumber = null;

        DB::transaction(function () use ($validatedData, $componentsById, $monthPrefix, &$createdCount, &$firstRequestNumber) {
            $usedNumbers = array_flip(
                QrRequest::where('request_number', 'like', $monthPrefix . '%')
                    ->pluck('request_number')
                    ->all()
            );

            $userId = auth()->id();
            $totalItems = count($validatedData['items']);

            if ($totalItems <= 10) {
                $createdRequests = [];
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

                $createdCount = count($createdRequests);
                $firstRequestNumber = $createdRequests[0]->request_number ?? null;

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
                $now = now();
                $rowsToInsert = [];
                $sampleNumbers = [];
                $rackCount = 0;
                $cardCount = 0;

                foreach ($validatedData['items'] as $item) {
                    $requestNumber = $this->generateUniqueRequestNumber($monthPrefix, $usedNumbers);
                    $normalizedType = in_array($item['label_type'], ['card', 'item'], true) ? 'card' : $item['label_type'];

                    if ($firstRequestNumber === null) {
                        $firstRequestNumber = $requestNumber;
                    }
                    if (count($sampleNumbers) < 50) {
                        $sampleNumbers[] = $requestNumber;
                    }

                    if ($normalizedType === 'rack') {
                        $rackCount++;
                    } else {
                        $cardCount++;
                    }

                    $rowsToInsert[] = [
                        'request_number' => $requestNumber,
                        'component_id' => (int) $item['component_id'],
                        'label_type' => $normalizedType,
                        'print_qty' => (int) $item['print_qty'],
                        'notes' => $item['notes'] ?? null,
                        'status' => 'pending',
                        'requested_by' => $userId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                foreach (array_chunk($rowsToInsert, 200) as $chunk) {
                    QrRequest::insert($chunk);
                }

                $createdCount = count($rowsToInsert);

                ActivityLogger::qr(
                    'created',
                    "Mengajukan massal {$createdCount} tiket permintaan label QR (Rak: {$rackCount}, Kartu: {$cardCount}).",
                    null,
                    [
                        'count' => $createdCount,
                        'rack_count' => $rackCount,
                        'card_count' => $cardCount,
                        'request_numbers' => $sampleNumbers,
                    ]
                );
            }
        });

        $message = $createdCount > 1
            ? "Berhasil mengajukan {$createdCount} permintaan cetak label QR ke dalam antrean!"
            : "Permintaan label QR {$firstRequestNumber} berhasil dibuat!";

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

        $requests = collect([$qrRequest]);

        return view('qr_requests.print_sheet', [
            'qrRequests' => $requests,
            'qrRequest' => $qrRequest,
            'isBulk' => false,
            'sheetPackages' => $this->buildSeparatedSheetPackages($requests),
            'sortBy' => null,
        ]);
    }

    public function bulkPrint(Request $request)
    {
        $rawSortBy = trim((string) $request->input('sort_by', ''));
        $sortBy = in_array($rawSortBy, ['rack', 'part_number', 'name'], true) ? $rawSortBy : 'rack';

        // Mendukung input JSON tunggal (ids_json, kebal PHP max_input_vars=1000) maupun array ids[]
        $rawIds = $request->input('ids', []);
        if ($request->filled('ids_json')) {
            $decoded = json_decode((string) $request->input('ids_json'), true);
            if (is_array($decoded)) {
                $rawIds = $decoded;
            }
        }

        $validated = validator(['ids' => $rawIds], [
            'ids' => 'required|array|min:1|max:' . self::MAX_STORE_TICKETS,
            'ids.*' => 'integer|min:1',
        ], [
            'ids.required' => 'Silakan pilih minimal 1 tiket label QR untuk dicetak.',
            'ids.max' => 'Maksimal ' . number_format(self::MAX_STORE_TICKETS) . ' tiket per sekali cetak.',
        ])->validate();

        $uniqueIds = array_values(array_unique(array_map('intval', $validated['ids'])));

        $hasLocationsTable = Schema::hasTable('locations') && Schema::hasColumn('components', 'default_location_id');
        $withRelations = $hasLocationsTable ? ['component.defaultLocation', 'requestedBy'] : ['component', 'requestedBy'];

        $qrRequests = collect();
        foreach (array_chunk($uniqueIds, 500) as $idChunk) {
            $qrRequests = $qrRequests->concat(
                QrRequest::with($withRelations)->whereIn('id', $idChunk)->get()
            );
        }

        if ($qrRequests->isEmpty()) {
            return redirect()->back()->with('error', 'Tidak ada tiket label yang valid untuk dicetak.');
        }

        $qrRequests = $this->sortQrRequestModels($qrRequests, $sortBy);

        $now = now();
        foreach (array_chunk($qrRequests->pluck('id')->all(), 500) as $idChunk) {
            QrRequest::whereIn('id', $idChunk)
                ->where('status', 'pending')
                ->update([
                    'status' => 'printed',
                    'printed_at' => $now,
                ]);
        }

        foreach ($qrRequests as $qr) {
            if ($qr->status === 'pending') {
                $qr->status = 'printed';
                $qr->printed_at = $now;
            }
        }

        $sheetPackages = $this->buildSeparatedSheetPackages($qrRequests);
        $rackPackagesCount = count(array_filter($sheetPackages, fn (array $p) => $p['group'] === 'rack'));
        $cardPackagesCount = count(array_filter($sheetPackages, fn (array $p) => $p['group'] === 'card'));

        ActivityLogger::qr(
            'printed',
            "Mencetak massal " . $qrRequests->count() . " dokumen label QR terpilih (" . count($sheetPackages) . " file paket A4).",
            null,
            [
                'count' => $qrRequests->count(),
                'sort_by' => $sortBy,
                'packages_total' => count($sheetPackages),
                'rack_packages' => $rackPackagesCount,
                'card_packages' => $cardPackagesCount,
                'request_numbers' => $qrRequests->pluck('request_number')->take(50)->all(),
            ]
        );

        return view('qr_requests.print_sheet', [
            'qrRequests' => $qrRequests,
            'isBulk' => true,
            'sheetPackages' => $sheetPackages,
            'sortBy' => $sortBy,
        ]);
    }

    /**
     * Pisahkan mutlak tiket Label QR Rak vs Label QR Kartu dan pecah otomatis per 200 stiker (= 10 halaman A4).
     */
    protected function buildSeparatedSheetPackages($qrRequests): array
    {
        $maxPerPdf = self::MAX_STICKERS_PER_PDF;
        $stickersPerPage = 20;
        $packages = [];

        $groups = [
            [
                'key' => 'rack',
                'label' => 'Label QR Rak',
                'prefix' => 'QR_Rak',
                'multiplier' => 10,
                'tickets' => $qrRequests->filter(fn (QrRequest $q) => $q->label_type === 'rack'),
            ],
            [
                'key' => 'card',
                'label' => 'Label QR Kartu',
                'prefix' => 'QR_Kartu',
                'multiplier' => 1,
                'tickets' => $qrRequests->filter(fn (QrRequest $q) => in_array($q->label_type, ['card', 'item', 'box'], true)),
            ],
        ];

        foreach ($groups as $group) {
            $groupParts = [];
            $currentItems = [];
            $currentCount = 0;

            foreach ($group['tickets'] as $ticket) {
                $comp = $ticket->component;
                if (!$comp) {
                    continue;
                }

                $remaining = max(1, (int) $ticket->print_qty) * $group['multiplier'];
                $partNumber = (string) ($comp->part_number ?? '-');
                $compName = (string) ($comp->name ?? 'Komponen');

                while ($remaining > 0) {
                    $spaceLeft = $maxPerPdf - $currentCount;
                    $take = min($remaining, $spaceLeft);

                    $currentItems[] = [
                        'part_number' => $partNumber,
                        'name' => $compName,
                        'count' => $take,
                    ];
                    $currentCount += $take;
                    $remaining -= $take;

                    if ($currentCount >= $maxPerPdf) {
                        $groupParts[] = [
                            'items' => $currentItems,
                            'sticker_count' => $currentCount,
                        ];
                        $currentItems = [];
                        $currentCount = 0;
                    }
                }
            }

            if ($currentCount > 0) {
                $groupParts[] = [
                    'items' => $currentItems,
                    'sticker_count' => $currentCount,
                ];
            }

            $totalPartsInGroup = count($groupParts);
            $runningPageStart = 1;

            foreach ($groupParts as $idx => $part) {
                $partIndex = $idx + 1;
                $pageCount = (int) ceil($part['sticker_count'] / $stickersPerPage);
                $pageStart = $runningPageStart;
                $pageEnd = $runningPageStart + $pageCount - 1;
                $runningPageStart = $pageEnd + 1;

                $pageRangeTag = $pageStart === $pageEnd
                    ? "Hal-{$pageStart}"
                    : "Hal-{$pageStart}-{$pageEnd}";

                $filename = $totalPartsInGroup > 1
                    ? "{$group['prefix']}_Bagian-{$partIndex}_{$pageRangeTag}.pdf"
                    : "{$group['prefix']}_{$pageRangeTag}.pdf";

                $packages[] = [
                    'id' => "{$group['key']}-{$partIndex}",
                    'group' => $group['key'],
                    'group_label' => $group['label'],
                    'part_index' => $partIndex,
                    'total_parts_in_group' => $totalPartsInGroup,
                    'page_start' => $pageStart,
                    'page_end' => $pageEnd,
                    'page_count' => $pageCount,
                    'sticker_count' => $part['sticker_count'],
                    'filename' => $filename,
                    'items' => $part['items'],
                ];
            }
        }

        return $packages;
    }

    /**
     * Urutkan koleksi model QrRequest sesuai preferensi urutan cetak.
     */
    protected function sortQrRequestModels($qrRequests, string $sortBy)
    {
        return $qrRequests->sort(function (QrRequest $a, QrRequest $b) use ($sortBy) {
            $compA = $a->component;
            $compB = $b->component;

            if ($sortBy === 'part_number') {
                $partCmp = strnatcasecmp((string) ($compA?->part_number ?? ''), (string) ($compB?->part_number ?? ''));
                return $partCmp !== 0 ? $partCmp : ($a->id <=> $b->id);
            }

            if ($sortBy === 'name') {
                $nameCmp = strnatcasecmp((string) ($compA?->name ?? ''), (string) ($compB?->name ?? ''));
                if ($nameCmp !== 0) {
                    return $nameCmp;
                }
                $partCmp = strnatcasecmp((string) ($compA?->part_number ?? ''), (string) ($compB?->part_number ?? ''));
                return $partCmp !== 0 ? $partCmp : ($a->id <=> $b->id);
            }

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

            $partCmp = strnatcasecmp((string) ($compA?->part_number ?? ''), (string) ($compB?->part_number ?? ''));
            return $partCmp !== 0 ? $partCmp : ($a->id <=> $b->id);
        })->values();
    }

    /**
     * Ambil daftar ID lokasi HOLDING ("Belum Ditempatkan ke Rak").
     */
    protected function resolveHoldingLocationIds(): array
    {
        if (!Schema::hasTable('locations')) {
            return [];
        }

        $hasRackCode = Schema::hasColumn('locations', 'rack_code');
        $hasRackNumber = Schema::hasColumn('locations', 'rack_number');

        if (!$hasRackCode && !$hasRackNumber) {
            return [];
        }

        return Location::where(function ($q) use ($hasRackCode, $hasRackNumber) {
            if ($hasRackCode) {
                $q->whereRaw("UPPER(COALESCE(rack_code, '')) = 'HOLDING'");
            }
            if ($hasRackNumber) {
                if ($hasRackCode) {
                    $q->orWhere('rack_number', 'Belum Ditempatkan ke Rak');
                } else {
                    $q->where('rack_number', 'Belum Ditempatkan ke Rak');
                }
            }
        })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Terapkan filter antrean (status, lokasi rak/tanpa rak, jenis label, dan pencarian q).
     */
    protected function applyIndexFilters($query, Request $request, string $currentStatus, string $locationFilter, array $holdingLocationIds, string $labelTypeFilter = 'all'): void
    {
        if ($currentStatus !== 'all') {
            $query->where('qr_requests.status', $currentStatus);
        }

        if ($labelTypeFilter === 'rack') {
            $query->where('qr_requests.label_type', 'rack');
        } elseif ($labelTypeFilter === 'card') {
            $query->whereIn('qr_requests.label_type', ['card', 'item', 'box']);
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
