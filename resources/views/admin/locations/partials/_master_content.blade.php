@php
    $kpi = $kpiSummary ?? [
        'total_locations' => $locations->total(),
        'rack_count' => 0,
        'floor_count' => 0,
        'holding_count' => 0,
        'total_rack_slots' => 0,
        'occupied_rack_slots' => 0,
        'available_rack_slots' => 0,
        'global_occupancy_pct' => 0,
        'empty_racks_count' => 0,
        'available_racks_count' => 0,
        'holding_items_count' => 0,
        'holding_qty' => 0,
    ];
    $activeType = (string) request('storage_type', '');
    $bulkPreviewUrl = route($routePrefix . '.rack-codes.bulk-preview');
    $customPreviewUrl = route($routePrefix . '.rack-codes.custom-preview');
    $rackCatalogData = $printableRackCatalog ?? [];
    $pagePrintableLocations = $locations->getCollection()
        ->filter(fn ($loc) => strtoupper((string) $loc->rack_code) !== 'HOLDING')
        ->map(fn ($loc) => [
            'id' => (int) $loc->id,
            'all_count' => (int) ($loc->print_all_count ?? 0),
            'occupied_count' => (int) ($loc->print_occupied_count ?? 0),
        ])
        ->values()
        ->all();
    $filteredPrintable = $filteredPrintableSummary ?? [
        'count' => count($pagePrintableLocations),
        'all_labels' => collect($pagePrintableLocations)->sum('all_count'),
        'occupied_labels' => collect($pagePrintableLocations)->sum('occupied_count'),
    ];
@endphp

<div class="pb-24" x-data="locationMasterManager({
    nextRackNumber: {{ (int) ($nextRackNumber ?? 1) }},
    nextFloorNumber: {{ (int) ($nextFloorNumber ?? 1) }},
    existingRackCodes: {{ Js::from($existingRackCodes ?? []) }},
    storeUrl: '{{ route($routePrefix . '.store') }}',
    baseUrl: '{{ url($isAdminRoute ? '/admin/locations-master' : '/locations-master') }}',
    bulkPreviewUrl: '{{ $bulkPreviewUrl }}',
    customPreviewUrl: '{{ $customPreviewUrl }}',
    rackCatalog: {{ Js::from($rackCatalogData) }},
    pagePrintableLocations: {{ Js::from($pagePrintableLocations) }},
    filteredPrintable: {{ Js::from($filteredPrintable) }}
})">

    @if ($errors->any())
        <div class="mb-5 p-4 bg-rose-50 border border-rose-200 rounded-2xl text-xs text-rose-800 space-y-1">
            <div class="font-extrabold flex items-center gap-1.5">
                <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
                <span>Periksa kembali isian lokasi rak:</span>
            </div>
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="w-full">
        <!-- Locations Table & Management Controls -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5 sm:p-6 space-y-4">

            <!-- Header Bar + Tambah Rak CTA -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-slate-900 text-base">Daftar Master Rak &amp; Floor Penyimpanan</h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Semua perubahan rak &amp; floor di sini otomatis menjadi pilihan di Master Komponen &amp; Transaksi. Centang rak/floor pada tabel untuk cetak label kode rak (A4 4&times;17) secara massal.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <span class="text-xs font-bold text-slate-600 bg-slate-100 px-3 py-1.5 rounded-xl">
                        {{ $locations->total() }} Lokasi
                    </span>
                    <button type="button"
                            @click="openCustomPrintModal()"
                            class="px-3.5 py-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-900 border border-indigo-200 text-xs font-bold rounded-xl shadow-2xs transition inline-flex items-center gap-1.5 cursor-pointer"
                            title="Cetak beberapa slot spesifik lintas rak (misal label rusak) dalam 1 lembar A4">
                        <i class="fa-solid fa-tags text-[11px] text-indigo-600"></i>
                        <span>Cetak Slot Pilihan</span>
                        <span x-show="customQueueTotalLabels() > 0"
                              x-cloak
                              class="px-1.5 py-0.5 rounded-full bg-indigo-600 text-white text-[10px] font-black leading-none"
                              x-text="customQueueTotalLabels()"></span>
                    </button>
                    @can('lokasi-rak.create')
                        <button type="button"
                                @click="openCreateModal()"
                                class="px-4 py-2 bg-[#0a2342] hover:bg-slate-800 text-white text-xs font-bold rounded-xl shadow-xs transition inline-flex items-center gap-1.5 cursor-pointer">
                            <i class="fa-solid fa-plus text-[11px] text-amber-400"></i>
                            <span>Tambah Lokasi / Rak</span>
                        </button>
                    @endcan
                </div>
            </div>

            <!-- 3 Kartu KPI Interaktif (Klik = Langsung Filter) -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <a href="{{ route($routePrefix . '.index') }}"
                   class="p-4 rounded-2xl border transition block {{ $activeType === '' ? 'bg-slate-50/90 border-slate-300 ring-1 ring-slate-300/60' : 'bg-white border-slate-200 hover:border-slate-300' }}">
                    <span class="text-[11px] font-bold text-slate-500 block">Total Lokasi</span>
                    <div class="text-2xl font-black text-slate-900 mt-1">{{ $kpi['total_locations'] }}</div>
                    <span class="text-[11px] text-slate-500 font-medium mt-1 block">
                        {{ $kpi['rack_count'] }} Rak &bull; {{ $kpi['floor_count'] }} Floor &bull; {{ $kpi['holding_count'] }} Holding
                    </span>
                </a>

                <a href="{{ route($routePrefix . '.index', ['storage_type' => 'available']) }}"
                   class="p-4 rounded-2xl border transition block {{ $activeType === 'available' ? 'bg-blue-50/70 border-blue-300 ring-1 ring-blue-300' : 'bg-white border-slate-200 hover:border-blue-300' }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold text-slate-500">Okupansi Slot Rak</span>
                        <span class="text-[11px] font-black text-blue-700">{{ $kpi['global_occupancy_pct'] }}%</span>
                    </div>
                    <div class="text-2xl font-black text-slate-900 mt-1">
                        {{ number_format($kpi['occupied_rack_slots']) }} <span class="text-sm font-bold text-slate-400">/ {{ number_format($kpi['total_rack_slots']) }}</span>
                    </div>
                    <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden mt-2">
                        <div class="h-full rounded-full bg-blue-600 transition-all" style="width: {{ $kpi['global_occupancy_pct'] }}%"></div>
                    </div>
                    <span class="text-[11px] text-slate-500 font-medium mt-1 block">
                        {{ number_format($kpi['available_rack_slots']) }} Slot Tersedia
                    </span>
                </a>

                <a href="{{ route($routePrefix . '.index', ['storage_type' => 'holding']) }}"
                   class="p-4 rounded-2xl border transition block {{ $activeType === 'holding' ? 'bg-amber-50 border-amber-400 ring-1 ring-amber-400' : 'bg-amber-50/40 border-amber-200 hover:border-amber-300' }}">
                    <span class="text-[11px] font-bold text-amber-900 inline-flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                        <span>Area HOLDING (Transit)</span>
                    </span>
                    <div class="text-2xl font-black text-amber-800 mt-1">
                        {{ $kpi['holding_items_count'] }} Item <span class="text-sm font-bold">/ {{ number_format((float) $kpi['holding_qty'], 0) }} pcs</span>
                    </div>
                    <span class="text-[11px] text-amber-800/80 font-medium mt-1 block">Perlu ditempatkan ke rak fisik</span>
                </a>
            </div>

            <!-- Dropdown Filter Status + Search -->
            @php
                $qParam = request()->filled('q') ? ['q' => request('q')] : [];
                $filterOptions = [
                    [
                        'key' => '',
                        'label' => 'Semua Lokasi',
                        'count' => $kpi['total_locations'],
                        'icon' => 'fa-solid fa-list',
                        'iconColor' => 'text-slate-700',
                        'badgeClass' => 'bg-slate-200 text-slate-800',
                        'activeRowClass' => 'bg-[#0a2342] text-amber-400',
                        'activeBadgeClass' => 'bg-amber-400 text-slate-950',
                    ],
                    [
                        'key' => 'rack',
                        'label' => 'Rak',
                        'count' => $kpi['rack_count'],
                        'icon' => 'fa-solid fa-layer-group',
                        'iconColor' => 'text-blue-600',
                        'badgeClass' => 'bg-blue-100 text-blue-800',
                        'activeRowClass' => 'bg-blue-600 text-white',
                        'activeBadgeClass' => 'bg-blue-800 text-white',
                    ],
                    [
                        'key' => 'floor',
                        'label' => 'Floor',
                        'count' => $kpi['floor_count'],
                        'icon' => 'fa-solid fa-border-all',
                        'iconColor' => 'text-teal-600',
                        'badgeClass' => 'bg-teal-100 text-teal-800',
                        'activeRowClass' => 'bg-teal-600 text-white',
                        'activeBadgeClass' => 'bg-teal-800 text-white',
                    ],
                    [
                        'key' => 'holding',
                        'label' => 'Holding',
                        'count' => $kpi['holding_count'],
                        'icon' => 'fa-solid fa-clock-rotate-left',
                        'iconColor' => 'text-amber-600',
                        'badgeClass' => $kpi['holding_items_count'] > 0 ? 'bg-amber-500 text-white' : 'bg-amber-100 text-amber-800',
                        'activeRowClass' => 'bg-amber-500 text-slate-950 font-black',
                        'activeBadgeClass' => 'bg-slate-950 text-white',
                    ],
                    [
                        'key' => 'available',
                        'label' => 'Ada Slot Kosong',
                        'count' => $kpi['available_racks_count'],
                        'icon' => 'fa-solid fa-square-check',
                        'iconColor' => 'text-emerald-600',
                        'badgeClass' => 'bg-emerald-100 text-emerald-800',
                        'activeRowClass' => 'bg-emerald-600 text-white',
                        'activeBadgeClass' => 'bg-emerald-800 text-white',
                    ],
                    [
                        'key' => 'empty',
                        'label' => 'Kosong 100%',
                        'count' => $kpi['empty_racks_count'],
                        'icon' => 'fa-solid fa-box-open',
                        'iconColor' => 'text-indigo-600',
                        'badgeClass' => 'bg-indigo-100 text-indigo-800',
                        'activeRowClass' => 'bg-indigo-600 text-white',
                        'activeBadgeClass' => 'bg-indigo-800 text-white',
                    ],
                ];
                $currentFilter = collect($filterOptions)->firstWhere('key', $activeType) ?? $filterOptions[0];
            @endphp

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 pt-1">
                <!-- Dropdown Filter Kaya (Icon + Label + Badge Total + Chevron) -->
                <div class="relative w-full sm:w-64 shrink-0"
                     x-data="{ open: false }"
                     @click.outside="open = false"
                     @keydown.escape.window="open = false">
                    <button type="button"
                            @click="open = !open"
                            class="w-full py-2 px-3 bg-slate-50 hover:bg-slate-100 border border-slate-300 rounded-xl text-xs font-bold transition flex items-center justify-between shadow-2xs cursor-pointer"
                            title="Filter Jenis & Status Lokasi">
                        <div class="flex items-center gap-2 min-w-0">
                            <i class="{{ $currentFilter['icon'] }} {{ $currentFilter['iconColor'] }} text-xs shrink-0"></i>
                            <span class="truncate text-slate-900">{{ $currentFilter['label'] }}</span>
                            <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black shrink-0 {{ $currentFilter['badgeClass'] }}">
                                {{ $currentFilter['count'] }}
                            </span>
                        </div>
                        <i class="fa-solid fa-chevron-down text-[10px] text-slate-400 shrink-0 ml-2 transition-transform duration-200"
                           :class="{ 'rotate-180': open }"></i>
                    </button>

                    <div x-show="open"
                         x-cloak
                         x-transition:enter="transition ease-out duration-150"
                         x-transition:enter-start="opacity-0 scale-95 translate-y-1"
                         x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                         x-transition:leave="transition ease-in duration-100"
                         x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                         x-transition:leave-end="opacity-0 scale-95 translate-y-1"
                         class="absolute left-0 top-full mt-1.5 w-full sm:w-64 bg-white rounded-2xl shadow-xl border border-slate-200 p-1.5 z-50 space-y-1">
                        @foreach($filterOptions as $opt)
                            @php
                                $isOptActive = $activeType === $opt['key'];
                                $optParams = $opt['key'] === '' ? $qParam : array_merge($qParam, ['storage_type' => $opt['key']]);
                            @endphp
                            <a href="{{ route($routePrefix . '.index', $optParams) }}"
                               class="w-full px-3 py-2 rounded-xl text-xs font-bold transition flex items-center justify-between {{ $isOptActive ? $opt['activeRowClass'] : 'text-slate-700 hover:bg-slate-100' }}">
                                <div class="flex items-center gap-2">
                                    <i class="{{ $opt['icon'] }} text-xs {{ $isOptActive ? '' : $opt['iconColor'] }}"></i>
                                    <span>{{ $opt['label'] }}</span>
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $isOptActive ? $opt['activeBadgeClass'] : 'bg-slate-200 text-slate-700' }}">
                                    {{ $opt['count'] }}
                                </span>
                            </a>
                        @endforeach
                    </div>
                </div>

                <form method="GET" action="{{ route($routePrefix . '.index') }}" class="flex items-center gap-1.5 flex-1 sm:max-w-md sm:justify-end">
                    @if($activeType !== '')
                        <input type="hidden" name="storage_type" value="{{ $activeType }}">
                    @endif
                    <div class="relative flex-1">
                        <i class="fa-solid fa-magnifying-glass text-xs text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                        <input type="text"
                               name="q"
                               value="{{ request('q') }}"
                               placeholder="Cari kode lokasi (R1, Floor 1)..."
                               class="w-full pl-8 pr-3 py-2 text-xs border border-slate-300 rounded-xl bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
                    </div>
                    <button type="submit" class="px-3.5 py-2 bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl transition cursor-pointer shrink-0">
                        Cari
                    </button>
                    @if(request()->hasAny(['q', 'storage_type']))
                        <a href="{{ route($routePrefix . '.index') }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition shrink-0">
                            Reset
                        </a>
                    @endif
                </form>
            </div>

            @if($locations->hasPages())
                <x-pagination-bar :paginator="$locations" position="top" wrapper-class="p-3 sm:px-4 sm:py-3 bg-slate-50/80 rounded-xl border border-slate-200/80" />
            @endif

            <!-- Banner Pilih Semua Lintas Halaman (Hanya Tampil Jika Data > 1 Halaman & Halaman Aktif Terpilih Semua) -->
            <div x-show="canOfferSelectAllFiltered()"
                 x-cloak
                 class="px-4 py-2.5 rounded-xl bg-indigo-50 border border-indigo-200 flex flex-wrap items-center justify-between gap-2 text-xs text-indigo-950">
                <template x-if="!selectAllFiltered">
                    <div class="flex flex-wrap items-center gap-2">
                        <i class="fa-solid fa-circle-info text-indigo-600"></i>
                        <span>
                            Seluruh <strong x-text="pagePrintableLocations.length"></strong> lokasi rak/floor di halaman ini terpilih.
                        </span>
                        <button type="button"
                                @click="enableSelectAllFiltered()"
                                class="font-extrabold text-indigo-700 hover:text-indigo-900 underline underline-offset-2 cursor-pointer">
                            Pilih semua <span x-text="filteredPrintable.count"></span> lokasi sesuai filter (lintas halaman)
                        </button>
                    </div>
                </template>
                <template x-if="selectAllFiltered">
                    <div class="flex flex-wrap items-center gap-2">
                        <i class="fa-solid fa-circle-check text-emerald-600"></i>
                        <span>
                            Seluruh <strong x-text="filteredPrintable.count"></strong> lokasi rak/floor sesuai filter (lintas halaman) terpilih untuk dicetak.
                        </span>
                        <button type="button"
                                @click="clearSelection()"
                                class="font-extrabold text-rose-700 hover:text-rose-900 underline underline-offset-2 cursor-pointer">
                            Batal pilih semua
                        </button>
                    </div>
                </template>
            </div>

            <!-- MODE TABEL -->
            <div class="overflow-x-auto rounded-xl border border-slate-200/80 shadow-xs">
                <table class="w-full text-left text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 uppercase tracking-wider text-slate-600 font-extrabold border-b border-slate-200">
                        <tr>
                            <th class="px-3 py-3.5 w-10 text-center">
                                <input type="checkbox"
                                       class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                                       title="Pilih Semua Rak &amp; Floor di Halaman Ini (HOLDING dilewati)"
                                       aria-label="Pilih Semua Rak dan Floor"
                                       :disabled="pagePrintableLocations.length === 0"
                                       :checked="isAllPageSelected()"
                                       x-effect="$el.indeterminate = isSomePageSelected()"
                                       @change="toggleAllPage($event.target.checked)">
                            </th>
                            <th class="px-4 py-3.5">Kode &amp; Nama Lokasi</th>
                            <th class="px-4 py-3.5">Jenis</th>
                            <th class="px-4 py-3.5">Lantai &amp; Slot</th>
                            <th class="px-4 py-3.5 min-w-[210px]">Kepenuhan &amp; Isi</th>
                            <th class="px-4 py-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                        @forelse($locations as $loc)
                            @php
                                $isHolding = strtoupper((string) $loc->rack_code) === 'HOLDING';
                                $isFloor = !$isHolding && $loc->is_pallet;
                                $rawRackCode = (string) $loc->clean_rack_code;
                                $isSeq = (bool) preg_match('/^(?:R|Floor\s*|PLT)(\d+)$/i', $rawRackCode, $numMatch);
                                $editPayload = [
                                    'id' => $loc->id,
                                    'storage_type' => $isFloor ? 'floor' : 'rack',
                                    'rack_number_seq' => $isSeq ? (int) $numMatch[1] : 1,
                                    'floor_name' => $isFloor ? ($loc->rack_number ?: $loc->clean_rack_code) : '',
                                    'total_levels' => max(1, (int) ($loc->total_levels ?: 1)),
                                    'slots_per_level' => max(1, (int) ($loc->slots_per_level ?: 1)),
                                    'level_slots_config' => is_array($loc->level_slots_config) ? $loc->level_slots_config : null,
                                    'description' => (string) ($loc->description ?? ''),
                                    'is_holding' => $isHolding,
                                ];
                                $totSlots = (int) ($loc->total_slots_metric ?? 0);
                                $occSlots = (int) ($loc->occupied_slots_metric ?? 0);
                                $occPct = (int) ($loc->occupancy_pct_metric ?? 0);
                                $barColor = $occPct >= 90 ? 'bg-rose-500' : ($occPct >= 70 ? 'bg-amber-500' : ($occPct > 0 ? 'bg-emerald-500' : 'bg-slate-300'));
                                $hasProtectedData = ((int) ($loc->stock_balances_count ?? 0) > 0 || (int) ($loc->components_count ?? 0) > 0);
                            @endphp
                            <tr class="hover:bg-slate-50/80 transition {{ $isHolding ? 'bg-amber-50/50' : '' }}"
                                @if(!$isHolding) :class="isLocationSelected({{ (int) $loc->id }}) ? 'bg-indigo-50/50' : ''" @endif>
                                <!-- Checkbox Pilih Cetak Massal -->
                                <td class="px-3 py-3.5 text-center">
                                    @if($isHolding)
                                        <span class="inline-flex items-center justify-center w-4 h-4 text-amber-500/70"
                                              title="Area HOLDING bukan rak fisik (otomatis dilewati saat cetak massal)">
                                            <i class="fa-solid fa-minus text-[10px]"></i>
                                        </span>
                                    @else
                                        <input type="checkbox"
                                               class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                               aria-label="Pilih lokasi {{ $loc->full_rack_code }} untuk cetak label"
                                               :checked="isLocationSelected({{ (int) $loc->id }})"
                                               @change="toggleLocation({{ (int) $loc->id }})">
                                    @endif
                                </td>
                                <!-- Kode & Nama Lokasi -->
                                <td class="px-4 py-3.5">
                                    <div class="flex items-center gap-2.5">
                                        <a href="{{ route($routePrefix . '.show', $loc) }}"
                                           class="font-mono font-black px-2.5 py-1 rounded-lg border text-xs transition {{ $isHolding ? 'bg-amber-100 text-amber-900 border-amber-300' : ($isFloor ? 'bg-teal-50 text-teal-900 border-teal-200 hover:bg-teal-100' : 'bg-slate-100 text-slate-900 border-slate-300 hover:bg-slate-200') }}">
                                            {{ $isHolding ? 'HOLDING' : $loc->full_rack_code }}
                                        </a>
                                        <a href="{{ route($routePrefix . '.show', $loc) }}" class="font-bold text-slate-900 hover:text-blue-700">
                                            {{ $loc->rack_number ?: $loc->display_rack_name }}
                                        </a>
                                    </div>
                                </td>

                                <!-- Jenis -->
                                <td class="px-4 py-3.5">
                                    @if($isHolding)
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border bg-amber-100 text-amber-900 border-amber-200">
                                            Holding Sistem
                                        </span>
                                    @elseif($isFloor)
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border bg-teal-50 text-teal-800 border-teal-200">
                                            Floor
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border bg-blue-50 text-blue-800 border-blue-200">
                                            Rak
                                        </span>
                                    @endif
                                </td>

                                <!-- Lantai & Slot -->
                                <td class="px-4 py-3.5">
                                    @if($isHolding)
                                        <span class="text-[11px] font-semibold text-amber-900">Transit Sementara</span>
                                        <div class="text-[10px] text-amber-700">Area sistem</div>
                                    @elseif($isFloor)
                                        <span class="text-[11px] text-slate-700 font-semibold">Area Lantai</span>
                                        <div class="text-[10px] text-slate-400">Tanpa pembagian slot</div>
                                    @else
                                        @php
                                            $totalLvl = max(1, (int) ($loc->total_levels ?? 1));
                                            $hasCustomSlots = is_array($loc->level_slots_config) && count($loc->level_slots_config) > 0;
                                        @endphp
                                        <div class="font-bold text-slate-800">{{ $totalLvl }} Lantai (L1–L{{ $totalLvl }})</div>
                                        @if($hasCustomSlots)
                                            <div class="flex flex-wrap items-center gap-1 mt-1">
                                                @for($lvlIdx = 1; $lvlIdx <= $totalLvl; $lvlIdx++)
                                                    <span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-800 border border-indigo-200 font-mono text-[10px] font-bold">
                                                        L{{ $lvlIdx }}:{{ $loc->getSlotsForLevel($lvlIdx) }}
                                                    </span>
                                                @endfor
                                            </div>
                                        @else
                                            <div class="text-[11px] text-slate-500">{{ max(1, (int) ($loc->slots_per_level ?? 1)) }} Slot / Lantai</div>
                                        @endif
                                    @endif
                                </td>

                                <!-- Kepenuhan & Isi -->
                                <td class="px-4 py-3.5">
                                    @if(!$isHolding && !$isFloor && $totSlots > 0)
                                        <div class="flex items-center justify-between gap-2 text-[11px] font-bold text-slate-900">
                                            <span>{{ $occSlots }} / {{ $totSlots }} Slot Terisi</span>
                                            <span class="{{ $occPct >= 90 ? 'text-rose-600' : ($occPct >= 70 ? 'text-amber-700' : 'text-slate-600') }}">{{ $occPct }}%</span>
                                        </div>
                                        <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden my-1">
                                            <div class="h-full rounded-full {{ $barColor }} transition-all" style="width: {{ $occPct }}%"></div>
                                        </div>
                                        <div class="text-[11px] text-slate-500">
                                            {{ number_format((float) ($loc->total_stored_qty ?? 0), 0) }} pcs &bull; {{ (int) ($loc->components_count ?? 0) }} Part Terdaftar
                                        </div>
                                    @else
                                        <div class="font-bold text-slate-900">{{ (int) ($loc->stock_balances_count ?? 0) }} Item &bull; {{ number_format((float) ($loc->total_stored_qty ?? 0), 0) }} pcs</div>
                                        <div class="text-[11px] text-slate-500">{{ (int) ($loc->components_count ?? 0) }} Part Terdaftar</div>
                                    @endif
                                </td>

                                <!-- Aksi -->
                                <td class="px-4 py-3.5 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <a href="{{ route($routePrefix . '.show', $loc) }}"
                                           class="px-3 py-1.5 bg-[#0a2342] hover:bg-slate-800 text-white font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1"
                                           title="Lihat daftar semua komponen dan stok di rak ini">
                                            <i class="fa-solid fa-eye text-[10px] text-amber-300"></i>
                                            <span>Lihat Isi</span>
                                        </a>

                                        @can('lokasi-rak.edit')
                                            <button type="button"
                                                    @click="openEditModal({{ Js::from($editPayload) }})"
                                                    class="px-2.5 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1 cursor-pointer"
                                                    title="Ubah konfigurasi rak, lantai & slot">
                                                <i class="fa-solid fa-pen text-[10px]"></i>
                                                <span>Edit</span>
                                            </button>
                                        @endcan

                                        @can('lokasi-rak.delete')
                                            @if(!$isHolding)
                                                @if($hasProtectedData)
                                                    <button type="button"
                                                            disabled
                                                            class="px-2.5 py-1.5 bg-slate-100 text-slate-400 border border-slate-200 font-bold text-[11px] rounded-lg cursor-not-allowed opacity-60"
                                                            title="Tidak dapat dihapus: masih memiliki stok atau komponen terdaftar">
                                                        <i class="fa-solid fa-trash-can text-[10px]"></i>
                                                    </button>
                                                @else
                                                    @php
                                                        $deleteConfirmPayload = [
                                                            'title' => 'Hapus Lokasi Rak?',
                                                            'message' => 'Anda yakin ingin menghapus ' . $loc->full_rack_code . ' (' . ($loc->rack_number ?: $loc->display_rack_name) . ')? Sistem otomatis menolak bila rak masih dipakai oleh komponen, stok, atau histori transaksi.',
                                                            'confirmText' => 'Ya, Hapus Rak',
                                                            'cancelText' => 'Batal',
                                                            'type' => 'danger',
                                                            'icon' => 'fa-solid fa-trash-can',
                                                            'actionUrl' => route($routePrefix . '.destroy', $loc),
                                                            'method' => 'DELETE',
                                                        ];
                                                    @endphp
                                                    <button type="button"
                                                            @click="$dispatch('open-confirm-modal', {{ Js::from($deleteConfirmPayload) }})"
                                                            class="px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1 cursor-pointer"
                                                            title="Hapus rak kosong">
                                                        <i class="fa-solid fa-trash-can text-[10px]"></i>
                                                    </button>
                                                @endif
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center text-slate-500">
                                    <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3 text-lg">
                                        <i class="fa-solid fa-boxes-stacked"></i>
                                    </div>
                                    <p class="font-bold text-sm text-slate-700">Tidak ada lokasi yang cocok dengan filter</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($locations->hasPages())
                <x-pagination-bar :paginator="$locations" position="bottom" wrapper-class="p-3 sm:px-4 sm:py-3 bg-slate-50/80 rounded-xl border border-slate-200/80" />
            @endif
            </div>
    </div>

    <!-- Floating Bottom Bar Cetak Label Kode Rak Massal -->
    <div x-show="selectedLocationCount() > 0"
         x-cloak
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 translate-y-8"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 translate-y-8"
         class="fixed bottom-6 left-1/2 -translate-x-1/2 z-40 bg-slate-900 text-white px-4 sm:px-5 py-3.5 rounded-2xl shadow-2xl border border-slate-700/80 flex flex-col lg:flex-row lg:items-center gap-3 w-[94%] sm:w-auto max-w-4xl">
        <div class="flex items-center gap-2.5 shrink-0">
            <span class="min-w-7 h-7 px-2 rounded-lg bg-emerald-400 text-slate-950 font-black text-xs flex items-center justify-center shadow-xs"
                  x-text="selectedLocationCount()"></span>
            <div class="leading-tight">
                <div class="text-xs font-extrabold text-white whitespace-nowrap">
                    Lokasi Terpilih
                    <span x-show="selectAllFiltered" class="text-[10px] font-bold text-amber-300">(Lintas Halaman)</span>
                </div>
                <div class="text-[11px] font-semibold whitespace-nowrap"
                     :class="estimatedLabelCount() > 0 ? 'text-slate-300' : 'text-amber-300'">
                    <span x-text="estimatedLabelCount().toLocaleString('id-ID')"></span> Label
                    <template x-if="estimatedLabelCount() > 0">
                        <span>&bull; &plusmn;<span x-text="estimatedPageCount()"></span> Hal A4</span>
                    </template>
                    <template x-if="estimatedLabelCount() === 0">
                        <span>(Belum ada slot terisi)</span>
                    </template>
                </div>
            </div>
        </div>

        <!-- Pilihan Mode Cetak: Semua Slot + Kosong (Default) vs Hanya Terisi -->
        <div class="flex items-center bg-slate-800/90 p-1 rounded-xl border border-slate-700 text-[11px] font-bold shrink-0">
            <button type="button"
                    @click="printScope = 'all'"
                    class="px-3 py-1.5 rounded-lg transition cursor-pointer whitespace-nowrap flex items-center gap-1.5"
                    :class="printScope === 'all' ? 'bg-indigo-500 text-white shadow-xs' : 'text-slate-300 hover:text-white'">
                <i class="fa-solid fa-table-cells text-[10px]"></i>
                <span>Semua + Kosong (<span x-text="estimatedAllCount().toLocaleString('id-ID')"></span>)</span>
            </button>
            <button type="button"
                    @click="printScope = 'occupied'"
                    class="px-3 py-1.5 rounded-lg transition cursor-pointer whitespace-nowrap flex items-center gap-1.5"
                    :class="printScope === 'occupied' ? 'bg-amber-400 text-slate-950 shadow-xs' : 'text-slate-300 hover:text-white'">
                <i class="fa-solid fa-box text-[10px]"></i>
                <span>Hanya Terisi (<span x-text="estimatedOccupiedCount().toLocaleString('id-ID')"></span>)</span>
            </button>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <form method="POST" action="{{ $bulkPreviewUrl }}" target="_blank" class="flex items-center">
                @csrf
                <input type="hidden" name="print_scope" :value="printScope">
                <template x-if="selectAllFiltered">
                    <input type="hidden" name="select_all_filtered" value="1">
                </template>
                @if($activeType !== '')
                    <template x-if="selectAllFiltered">
                        <input type="hidden" name="storage_type" value="{{ $activeType }}">
                    </template>
                @endif
                @if(request()->filled('q'))
                    <template x-if="selectAllFiltered">
                        <input type="hidden" name="q" value="{{ request('q') }}">
                    </template>
                @endif
                <template x-for="locId in (selectAllFiltered ? [] : selectedLocationIds)" :key="'bulk-loc-' + locId">
                    <input type="hidden" name="location_ids[]" :value="locId">
                </template>
                <button type="submit"
                        :disabled="estimatedLabelCount() === 0"
                        :title="estimatedLabelCount() === 0 ? 'Tidak ada slot terisi pada lokasi terpilih. Ubah mode ke Semua + Kosong.' : 'Buka pratinjau cetak A4 (4x17) & Download PDF'"
                        class="px-4 py-2 font-extrabold text-xs rounded-xl shadow-md transition flex items-center gap-1.5 whitespace-nowrap"
                        :class="estimatedLabelCount() === 0 ? 'bg-slate-700 text-slate-400 cursor-not-allowed' : 'bg-emerald-600 hover:bg-emerald-500 text-white cursor-pointer'">
                    <i class="fa-solid fa-print text-amber-300"></i>
                    <span>Preview &amp; Cetak Kode Rak</span>
                </button>
            </form>

            <button type="button"
                    @click="clearSelection()"
                    class="text-xs text-slate-400 hover:text-white transition px-2 py-1.5 font-semibold cursor-pointer">
                Batal
            </button>
        </div>
    </div>

    <!-- MODAL TAMBAH / EDIT LOKASI RAK (SIMPLE & NETRAL) -->
    <div x-show="modalOpen"
         style="display: none;"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs"
         :class="{ 'pointer-events-none': !modalOpen }">
        <div @click.away="closeModal()"
             class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between sticky top-0 z-10">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-[#0a2342] text-amber-400 flex items-center justify-center">
                        <i class="fa-solid fa-boxes-stacked"></i>
                    </div>
                    <div>
                        <h4 class="font-extrabold text-sm text-slate-900" x-text="isEditing ? 'Edit Konfigurasi Lokasi' : 'Tambah Lokasi / Rak Baru'"></h4>
                        <p class="text-[11px] text-slate-500">Atur jenis penyimpanan dan nomor urut lokasi.</p>
                    </div>
                </div>
                <button type="button" @click="closeModal()" class="text-slate-400 hover:text-slate-700 p-1.5 rounded-lg cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form method="POST" :action="formAction" class="p-6 space-y-4">
                @csrf
                <template x-if="isEditing">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <template x-if="form.is_holding">
                    <div class="space-y-3">
                        <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-900 font-medium">
                            Area <b>HOLDING</b> adalah lokasi sistem otomatis untuk barang yang belum ditempatkan ke rak fisik. Hanya catatan deskripsinya yang dapat diubah.
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">Catatan Sistem HOLDING</label>
                            <input type="text" name="description" x-model="form.description"
                                   class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl">
                        </div>
                    </div>
                </template>

                <div class="space-y-4" x-show="!form.is_holding">
                    <!-- Jenis Penyimpanan: hanya Rak dan Floor -->
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">Jenis Penyimpanan</label>
                        <select name="storage_type" x-model="form.storage_type" @change="onStorageTypeChange()"
                                class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-slate-400 focus:outline-none">
                            <option value="rack">Rak</option>
                            <option value="floor">Floor</option>
                        </select>
                    </div>

                    <!-- Identitas Rak (Running Number) -->
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200" x-show="form.storage_type === 'rack'">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wider">Nomor Rak</span>
                            <span class="text-[11px] font-mono font-bold text-slate-600" x-text="'Kode: ' + computedRackCode()"></span>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="stepValue('rack_number_seq', -1)"
                                    class="w-10 h-9 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold text-base cursor-pointer">-</button>
                            <div class="flex-1 relative">
                                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-mono font-bold text-slate-500">R</span>
                                <input type="number" name="rack_number_seq" x-model.number="form.rack_number_seq" min="1" step="1"
                                       :required="form.storage_type === 'rack'"
                                       :disabled="form.storage_type !== 'rack'"
                                       class="w-full pl-10 pr-3 py-2 text-center font-mono font-bold text-sm border border-slate-300 rounded-xl bg-white text-slate-900 focus:ring-2 focus:ring-slate-400 focus:outline-none">
                            </div>
                            <button type="button" @click="stepValue('rack_number_seq', 1)"
                                    class="w-10 h-9 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold text-base cursor-pointer">+</button>
                        </div>
                    </div>

                    <!-- Identitas Floor (Ketik Manual Custom + Shortcut Bantuan) -->
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2.5" x-show="form.storage_type === 'floor'">
                        <div class="flex items-center justify-between">
                            <label class="text-[11px] font-bold text-slate-700 uppercase tracking-wider">Nama / Kode Floor (Custom)</label>
                            <span class="text-[10px] font-medium text-slate-500">Ketik bebas atau pilih shortcut</span>
                        </div>
                        <input type="text"
                               name="floor_name"
                               x-model="form.floor_name"
                               :required="form.storage_type === 'floor'"
                               :disabled="form.storage_type !== 'floor'"
                               maxlength="50"
                               placeholder="Contoh: Floor R7, Floor 1A, Area Welding"
                               class="w-full px-3 py-2 font-mono font-bold text-sm border border-slate-300 rounded-xl bg-white text-slate-900 focus:ring-2 focus:ring-teal-500 focus:outline-none">

                        <!-- Shortcut Bantuan 1-Klik -->
                        <div class="pt-1 flex flex-wrap items-center gap-1.5 text-[11px]">
                            <button type="button"
                                    @click="applyFloorStandalone()"
                                    class="px-2.5 py-1 rounded-lg bg-white hover:bg-teal-50 text-teal-800 border border-teal-200 font-bold transition cursor-pointer"
                                    title="Isi otomatis nomor urut Floor mandiri berikutnya">
                                <i class="fa-solid fa-wand-magic-sparkles text-[10px] mr-1"></i>
                                <span x-text="'Floor ' + nextFloorNumber"></span>
                            </button>

                            <template x-if="existingRackCodes.length > 0">
                                <select @change="if ($event.target.value) { applyFloorAlignedRack($event.target.value); $event.target.value = ''; }"
                                        class="px-2 py-1 rounded-lg bg-white hover:bg-blue-50 text-blue-800 border border-blue-200 font-bold text-[11px] focus:outline-none cursor-pointer"
                                        title="Pilih rak sejajar untuk mengisi format Floor R...">
                                    <option value="">Sejajar Rak (Floor R...)</option>
                                    <template x-for="rc in existingRackCodes" :key="rc">
                                        <option :value="rc" x-text="'Floor ' + rc"></option>
                                    </template>
                                </select>
                            </template>

                            <div class="inline-flex items-center gap-1 ml-auto">
                                <span class="text-[10px] font-semibold text-slate-500">Sekat:</span>
                                <template x-for="sfx in ['A', 'B', 'C']" :key="sfx">
                                    <button type="button"
                                            @click="applyFloorSuffix(sfx)"
                                            class="px-2 py-0.5 rounded-md bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-mono font-bold text-[10px] transition cursor-pointer"
                                            x-text="'+' + sfx"
                                            :title="'Tambahkan sekat ' + sfx"></button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Jumlah Lantai & Slot per Lantai (Hanya tampil jika Jenis = Rak) -->
                    <div class="space-y-3" x-show="form.storage_type === 'rack'">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                <span class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-2">Jumlah Lantai (L)</span>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="stepValue('total_levels', -1)"
                                            class="w-9 h-9 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold cursor-pointer">-</button>
                                    <input type="number" name="total_levels" x-model.number="form.total_levels" @input="syncLevelSlots()" min="1" step="1" :required="form.storage_type === 'rack'"
                                           class="w-full py-2 text-center font-mono font-bold text-sm border border-slate-300 rounded-xl bg-white text-slate-900 focus:ring-2 focus:ring-slate-400 focus:outline-none">
                                    <button type="button" @click="stepValue('total_levels', 1)"
                                            class="w-9 h-9 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold cursor-pointer">+</button>
                                </div>
                                <p class="text-[10px] text-slate-500 mt-1.5 font-medium" x-text="'Rentang: L1 s/d L' + (form.total_levels || 1)"></p>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                <span class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-2"
                                      x-text="form.use_custom_level_slots ? 'Slot Default Lantai Baru' : 'Slot per Lantai'"></span>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="stepValue('slots_per_level', -1)"
                                            class="w-9 h-9 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold cursor-pointer">-</button>
                                    <input type="number" name="slots_per_level" x-model.number="form.slots_per_level" min="1" step="1" :required="form.storage_type === 'rack'"
                                           class="w-full py-2 text-center font-mono font-bold text-sm border border-slate-300 rounded-xl bg-white text-slate-900 focus:ring-2 focus:ring-slate-400 focus:outline-none">
                                    <button type="button" @click="stepValue('slots_per_level', 1)"
                                            class="w-9 h-9 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold cursor-pointer">+</button>
                                </div>
                                <p class="text-[10px] text-slate-500 mt-1.5 font-medium" x-text="'Slot: 01 s/d ' + String(form.slots_per_level || 1).padStart(2, '0')"></p>
                            </div>
                        </div>

                        <!-- Toggle Pengaturan Slot Berbeda per Lantai -->
                        <div class="p-3.5 rounded-xl border transition"
                             :class="form.use_custom_level_slots ? 'bg-indigo-50/70 border-indigo-200' : 'bg-slate-50 border-slate-200'">
                            <label class="flex items-center justify-between gap-3 cursor-pointer">
                                <div>
                                    <span class="block text-xs font-bold text-slate-800">Atur Slot Berbeda per Lantai</span>
                                    <span class="block text-[11px] text-slate-500">Aktifkan bila setiap lantai (L1, L2, dst.) memiliki jumlah kolom/slot yang tidak sama rata.</span>
                                </div>
                                <input type="checkbox"
                                       name="use_custom_level_slots"
                                       value="1"
                                       x-model="form.use_custom_level_slots"
                                       @change="if (form.use_custom_level_slots) syncLevelSlots()"
                                       class="w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer shrink-0">
                            </label>

                            <div x-show="form.use_custom_level_slots" class="mt-3 pt-3 border-t border-indigo-200/80 space-y-2 max-h-52 overflow-y-auto pr-1">
                                <template x-for="lvl in levelRange()" :key="'lvl-slot-' + lvl">
                                    <div class="flex items-center justify-between gap-3 bg-white px-3 py-2 rounded-xl border border-indigo-200">
                                        <div class="flex items-center gap-2">
                                            <span class="px-2 py-0.5 rounded-md bg-indigo-100 text-indigo-900 font-mono font-bold text-xs" x-text="'L' + lvl"></span>
                                            <span class="text-xs font-semibold text-slate-700" x-text="'Lantai ' + lvl"></span>
                                        </div>
                                        <div class="flex items-center gap-1.5">
                                            <button type="button" @click="stepLevelSlot(lvl, -1)"
                                                    class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-sm cursor-pointer">-</button>
                                            <input type="number"
                                                   :name="'level_slots[' + lvl + ']'"
                                                   x-model.number="form.level_slots[lvl]"
                                                   min="1"
                                                   step="1"
                                                   :required="form.storage_type === 'rack' && form.use_custom_level_slots"
                                                   class="w-16 py-1 text-center font-mono font-bold text-xs border border-slate-300 rounded-lg bg-white text-slate-900 focus:ring-2 focus:ring-indigo-400 focus:outline-none">
                                            <button type="button" @click="stepLevelSlot(lvl, 1)"
                                                    class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-sm cursor-pointer">+</button>
                                            <span class="text-[11px] font-mono text-slate-500 w-16 text-right"
                                                  x-text="'01–' + String(Math.max(1, Number(form.level_slots[lvl] || 1))).padStart(2, '0')"></span>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Live Preview Kode Lokasi -->
                    <div class="p-3 rounded-xl bg-slate-100 border border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span class="text-slate-600 font-semibold">Format Lokasi Terbentuk:</span>
                        <span class="font-mono font-black text-slate-900" x-text="previewFormat()"></span>
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" @click="closeModal()" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 bg-[#0a2342] hover:bg-slate-800 text-white text-xs font-bold rounded-xl shadow-xs cursor-pointer">
                        <span x-text="isEditing ? 'Simpan Perubahan' : 'Tambahkan Lokasi'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL CETAK SLOT PILIHAN / PENGGANTI RUSAK LINTAS RAK (HEMAT KERTAS A4) -->
    <div x-show="customPrintModalOpen"
         x-cloak
         @keydown.escape.window="if (customPrintModalOpen) closeCustomPrintModal()"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
        <div @click.away="closeCustomPrintModal()"
             class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
            <!-- Header Modal -->
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between shrink-0">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-indigo-600 text-white flex items-center justify-center shadow-xs">
                        <i class="fa-solid fa-tags"></i>
                    </div>
                    <div>
                        <h4 class="font-extrabold text-sm text-slate-900">Cetak Slot Pilihan / Pengganti Label Rusak</h4>
                        <p class="text-[11px] text-slate-500">Gabungkan beberapa slot dari rak berbeda untuk dicetak rapat dalam 1 lembar A4 (4&times;17).</p>
                    </div>
                </div>
                <button type="button" @click="closeCustomPrintModal()" class="text-slate-400 hover:text-slate-700 p-1.5 rounded-lg cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <!-- Body Modal -->
            <div class="p-6 space-y-4 overflow-y-auto flex-1">
                <!-- Bagian A: Ketik / Paste Cepat -->
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <label class="text-[11px] font-bold text-slate-700 uppercase tracking-wider">
                            <i class="fa-solid fa-bolt text-amber-500 mr-1"></i>
                            Ketik / Paste Cepat Kode Slot
                        </label>
                        <span class="text-[10px] font-medium text-slate-500">Pisahkan dengan koma atau baris baru</span>
                    </div>
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                        <input type="text"
                               x-model="quickCodeInput"
                               @keydown.enter.prevent="addFromQuickInput()"
                               placeholder="Contoh: R15-L4-01, R1-L1-09, R7-L2-06"
                               class="flex-1 px-3 py-2 text-xs font-mono font-bold border border-slate-300 rounded-xl bg-white text-slate-900 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                        <button type="button"
                                @click="addFromQuickInput()"
                                class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl transition cursor-pointer shrink-0 inline-flex items-center justify-center gap-1.5">
                            <i class="fa-solid fa-plus text-[10px]"></i>
                            <span>Tambah</span>
                        </button>
                    </div>
                    <div x-show="quickCodeFeedback.text !== ''"
                         x-cloak
                         class="text-[11px] font-semibold px-3 py-1.5 rounded-lg border"
                         :class="quickCodeFeedback.type === 'error' ? 'bg-rose-50 text-rose-700 border-rose-200' : (quickCodeFeedback.type === 'warning' ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200')"
                         x-text="quickCodeFeedback.text"></div>
                </div>

                <!-- Bagian B: Pilih Berjenjang Rak / Floor -> Lantai -> Slot -->
                <div class="p-4 rounded-xl bg-indigo-50/50 border border-indigo-200/80 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold text-indigo-950 uppercase tracking-wider">
                            <i class="fa-solid fa-layer-group text-indigo-600 mr-1"></i>
                            Atau Pilih dari Daftar Master Rak &amp; Floor
                        </span>
                        <span class="text-[11px] font-mono font-black text-indigo-800 bg-white px-2 py-0.5 rounded-md border border-indigo-200"
                              x-text="pickerPreviewCode()"></span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end">
                        <div class="sm:col-span-4">
                            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Rak / Floor</label>
                            <select x-model="pickerRackCode"
                                    @change="onPickerRackChange()"
                                    class="w-full px-2.5 py-2 text-xs font-bold border border-slate-300 rounded-xl bg-white text-slate-900 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                <template x-for="r in rackCatalog" :key="'cat-' + r.id">
                                    <option :value="r.code" x-text="r.code + (r.name && r.name !== r.code ? ' (' + r.name + ')' : '')"></option>
                                </template>
                            </select>
                        </div>

                        <div class="sm:col-span-3" x-show="selectedCatalogRack() && !selectedCatalogRack().is_floor">
                            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Lantai</label>
                            <select x-model.number="pickerLevel"
                                    @change="onPickerLevelChange()"
                                    class="w-full px-2.5 py-2 text-xs font-mono font-bold border border-slate-300 rounded-xl bg-white text-slate-900 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                <template x-for="lvl in pickerLevelOptions()" :key="'pick-lvl-' + lvl">
                                    <option :value="lvl" x-text="'L' + lvl"></option>
                                </template>
                            </select>
                        </div>

                        <div class="sm:col-span-3" x-show="selectedCatalogRack() && !selectedCatalogRack().is_floor">
                            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Slot</label>
                            <select x-model.number="pickerSlot"
                                    class="w-full px-2.5 py-2 text-xs font-mono font-bold border border-slate-300 rounded-xl bg-white text-slate-900 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                <template x-for="s in pickerSlotOptions()" :key="'pick-slot-' + s">
                                    <option :value="s" x-text="String(s).padStart(2, '0')"></option>
                                </template>
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Copy</label>
                            <input type="number"
                                   x-model.number="pickerCopies"
                                   min="1"
                                   max="68"
                                   step="1"
                                   class="w-full px-2 py-2 text-center text-xs font-mono font-bold border border-slate-300 rounded-xl bg-white text-slate-900 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button type="button"
                                @click="addFromPicker()"
                                :disabled="!selectedCatalogRack()"
                                class="px-4 py-2 bg-[#0a2342] hover:bg-slate-800 disabled:bg-slate-300 text-white text-xs font-bold rounded-xl transition cursor-pointer inline-flex items-center gap-1.5">
                            <i class="fa-solid fa-plus text-[10px] text-amber-400"></i>
                            <span>Tambah ke Daftar Cetak</span>
                        </button>
                    </div>
                </div>

                <!-- Bagian C: Daftar Antrean Label Siap Cetak -->
                <div class="rounded-xl border border-slate-200 overflow-hidden">
                    <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                        <div class="text-xs font-extrabold text-slate-800 flex items-center gap-2">
                            <span>Daftar Label Siap Cetak</span>
                            <span class="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 text-[10px] font-black"
                                  x-text="customQueueTotalLabels() + ' Label'"></span>
                        </div>
                        <div class="flex items-center gap-2 text-[11px]" x-show="customQueue.length > 0">
                            <button type="button"
                                    @click="sortCustomQueueNatural()"
                                    class="px-2.5 py-1 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold transition cursor-pointer inline-flex items-center gap-1"
                                    title="Urutkan daftar secara alami (R1 -> R15 -> Floor)">
                                <i class="fa-solid fa-arrow-down-short-wide text-[10px]"></i>
                                <span>Urutkan Alami</span>
                            </button>
                            <button type="button"
                                    @click="clearCustomQueue()"
                                    class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold transition cursor-pointer">
                                Kosongkan
                            </button>
                        </div>
                    </div>

                    <div class="p-3.5 max-h-56 overflow-y-auto bg-white">
                        <template x-if="customQueue.length === 0">
                            <div class="py-6 text-center text-xs text-slate-400">
                                <i class="fa-solid fa-tags text-lg mb-1.5 block text-slate-300"></i>
                                Belum ada kode slot ditambahkan. Pilih dari dropdown di atas atau ketik cepat mis. <span class="font-mono font-bold text-slate-500">R15-L4-01</span>.
                            </div>
                        </template>

                        <div x-show="customQueue.length > 0" class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <template x-for="(item, idx) in customQueue" :key="'cq-' + item.raw_code">
                                <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/70">
                                    <span class="font-mono font-black text-xs text-slate-900 truncate" x-text="item.display_code"></span>
                                    <div class="flex items-center gap-1 shrink-0">
                                        <button type="button"
                                                @click="updateCustomQueueCopies(idx, -1)"
                                                class="w-6 h-6 rounded-md bg-white hover:bg-slate-200 border border-slate-300 text-slate-700 font-bold text-xs cursor-pointer"
                                                title="Kurangi jumlah copy">-</button>
                                        <span class="min-w-7 text-center font-mono text-[11px] font-extrabold text-indigo-800"
                                              x-text="'×' + item.copies"></span>
                                        <button type="button"
                                                @click="updateCustomQueueCopies(idx, 1)"
                                                class="w-6 h-6 rounded-md bg-white hover:bg-slate-200 border border-slate-300 text-slate-700 font-bold text-xs cursor-pointer"
                                                title="Tambah jumlah copy">+</button>
                                        <button type="button"
                                                @click="removeCustomQueueItem(idx)"
                                                class="ml-1 w-6 h-6 rounded-md bg-rose-50 hover:bg-rose-100 text-rose-600 border border-rose-200 text-[10px] cursor-pointer"
                                                title="Hapus dari daftar">
                                            <i class="fa-solid fa-xmark"></i>
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Info Efisiensi Kertas A4 -->
                    <div class="px-4 py-2 bg-emerald-50/70 border-t border-emerald-200/80 text-[11px] text-emerald-900 font-semibold flex flex-wrap items-center justify-between gap-2"
                         x-show="customQueueTotalLabels() > 0">
                        <span>
                            <i class="fa-solid fa-leaf text-emerald-600 mr-1"></i>
                            Total: <strong x-text="customQueueTotalLabels()"></strong> Label &bull;
                            <strong x-text="customQueuePageCount()"></strong> Halaman A4 (Grid 4&times;17)
                        </span>
                        <span class="text-emerald-700" x-show="customQueueRemainingOnLastPage() > 0">
                            Masih muat <strong x-text="customQueueRemainingOnLastPage()"></strong> label lagi di halaman terakhir
                        </span>
                    </div>
                </div>
            </div>

            <!-- Footer Modal + Submit Form -->
            <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 shrink-0">
                <button type="button"
                        @click="closeCustomPrintModal()"
                        class="px-4 py-2 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 text-xs font-semibold rounded-xl cursor-pointer">
                    Tutup
                </button>

                <form method="POST" action="{{ $customPreviewUrl }}" target="_blank" class="flex items-center">
                    @csrf
                    <template x-for="(code, cIdx) in expandedCustomCodes()" :key="'custom-code-' + cIdx">
                        <input type="hidden" name="codes[]" :value="code">
                    </template>
                    <button type="submit"
                            :disabled="customQueueTotalLabels() === 0"
                            class="px-5 py-2 font-extrabold text-xs rounded-xl shadow-xs transition inline-flex items-center gap-1.5"
                            :class="customQueueTotalLabels() === 0 ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'bg-emerald-600 hover:bg-emerald-500 text-white cursor-pointer'">
                        <i class="fa-solid fa-print text-amber-300"></i>
                        <span>Preview &amp; Cetak Kode Rak (<span x-text="customQueueTotalLabels()"></span>)</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    function locationMasterManager(config) {
        return {
            nextRackNumber: config.nextRackNumber || 1,
            nextFloorNumber: config.nextFloorNumber || 1,
            existingRackCodes: Array.isArray(config.existingRackCodes) ? config.existingRackCodes : [],
            storeUrl: config.storeUrl,
            baseUrl: config.baseUrl,
            bulkPreviewUrl: config.bulkPreviewUrl || '',
            customPreviewUrl: config.customPreviewUrl || '',
            rackCatalog: Array.isArray(config.rackCatalog) ? config.rackCatalog : [],
            pagePrintableLocations: Array.isArray(config.pagePrintableLocations) ? config.pagePrintableLocations : [],
            filteredPrintable: config.filteredPrintable || { count: 0, all_labels: 0, occupied_labels: 0 },
            selectedLocationIds: [],
            selectAllFiltered: false,
            printScope: 'all',
            customPrintModalOpen: false,
            customQueueStorageKey: 'hpk_custom_rack_label_queue_v1',
            customQueue: [],
            quickCodeInput: '',
            quickCodeFeedback: { type: 'info', text: '' },
            pickerRackCode: '',
            pickerLevel: 1,
            pickerSlot: 1,
            pickerCopies: 1,
            modalOpen: false,
            isEditing: false,
            formAction: config.storeUrl,
            form: {
                id: null,
                storage_type: 'rack',
                rack_number_seq: 1,
                floor_name: '',
                total_levels: 4,
                slots_per_level: 10,
                use_custom_level_slots: false,
                level_slots: {},
                description: '',
                is_holding: false,
            },

            openCreateModal() {
                this.isEditing = false;
                this.formAction = this.storeUrl;
                this.form = {
                    id: null,
                    storage_type: 'rack',
                    rack_number_seq: this.nextRackNumber,
                    floor_name: 'Floor ' + this.nextFloorNumber,
                    total_levels: 4,
                    slots_per_level: 10,
                    use_custom_level_slots: false,
                    level_slots: {},
                    description: '',
                    is_holding: false,
                };
                this.syncLevelSlots();
                this.modalOpen = true;
            },

            openEditModal(payload) {
                this.isEditing = true;
                this.formAction = `${this.baseUrl}/${payload.id}`;
                const totalLevels = Math.max(1, Number(payload.total_levels || 1));
                const defaultSlots = Math.max(1, Number(payload.slots_per_level || 1));
                const cfg = payload.level_slots_config && typeof payload.level_slots_config === 'object'
                    ? payload.level_slots_config
                    : null;
                const hasCustom = Boolean(cfg && Object.keys(cfg).length > 0);
                const levelSlots = {};

                for (let lvl = 1; lvl <= totalLevels; lvl++) {
                    const raw = cfg ? (cfg[lvl] ?? cfg[String(lvl)] ?? cfg['L' + lvl]) : null;
                    levelSlots[lvl] = Math.max(1, Number(raw || defaultSlots));
                }

                this.form = {
                    id: payload.id,
                    storage_type: payload.storage_type || 'rack',
                    rack_number_seq: Number(payload.rack_number_seq || 1),
                    floor_name: payload.floor_name || '',
                    total_levels: totalLevels,
                    slots_per_level: defaultSlots,
                    use_custom_level_slots: hasCustom,
                    level_slots: levelSlots,
                    description: payload.description || '',
                    is_holding: Boolean(payload.is_holding),
                };
                this.modalOpen = true;
            },

            closeModal() {
                this.modalOpen = false;
            },

            onStorageTypeChange() {
                if (!this.isEditing) {
                    if (this.form.storage_type === 'floor') {
                        if (!this.form.floor_name) {
                            this.form.floor_name = 'Floor ' + this.nextFloorNumber;
                        }
                    } else {
                        this.form.rack_number_seq = this.nextRackNumber;
                    }
                }
            },

            applyFloorStandalone() {
                this.form.floor_name = 'Floor ' + this.nextFloorNumber;
            },

            applyFloorAlignedRack(rackCode) {
                this.form.floor_name = 'Floor ' + String(rackCode || '').trim();
            },

            applyFloorSuffix(suffix) {
                const base = (this.form.floor_name || ('Floor ' + this.nextFloorNumber)).trim();
                const cleaned = base.replace(/[A-C]$/i, '');
                this.form.floor_name = cleaned + suffix;
            },

            computedRackCode() {
                if (this.form.storage_type === 'floor') {
                    return (this.form.floor_name || '').trim() || ('Floor ' + this.nextFloorNumber);
                }
                const seq = Math.max(1, Number(this.form.rack_number_seq || 1));
                return 'R' + seq;
            },

            previewFormat() {
                const code = this.computedRackCode();
                if (this.form.storage_type === 'floor') {
                    return code;
                }
                const maxL = Math.max(1, Number(this.form.total_levels || 1));
                if (this.form.use_custom_level_slots) {
                    const parts = [];
                    for (let lvl = 1; lvl <= maxL; lvl++) {
                        const s = String(Math.max(1, Number(this.form.level_slots[lvl] || this.form.slots_per_level || 1))).padStart(2, '0');
                        parts.push(`L${lvl}:01–${s}`);
                    }
                    return `${code} (${parts.join(' | ')})`;
                }
                const maxS = String(Math.max(1, Number(this.form.slots_per_level || 1))).padStart(2, '0');
                return `${code}-L1-01 s/d ${code}-L${maxL}-${maxS}`;
            },

            levelRange() {
                const maxL = Math.max(1, Number(this.form.total_levels || 1));
                return Array.from({ length: maxL }, (_, idx) => idx + 1);
            },

            syncLevelSlots() {
                const maxL = Math.max(1, Number(this.form.total_levels || 1));
                const defaultSlots = Math.max(1, Number(this.form.slots_per_level || 1));
                const next = { ...(this.form.level_slots || {}) };
                for (let lvl = 1; lvl <= maxL; lvl++) {
                    if (!next[lvl] || Number(next[lvl]) < 1) {
                        next[lvl] = defaultSlots;
                    }
                }
                this.form.level_slots = next;
            },

            stepLevelSlot(lvl, delta) {
                const current = Number((this.form.level_slots && this.form.level_slots[lvl]) || this.form.slots_per_level || 1);
                this.form.level_slots[lvl] = Math.max(1, current + delta);
            },

            stepValue(field, delta) {
                const current = Number(this.form[field] || 1);
                this.form[field] = Math.max(1, current + delta);
                if (field === 'total_levels') {
                    this.syncLevelSlots();
                }
            },

            isLocationSelected(id) {
                const numId = Number(id);
                return this.selectAllFiltered || this.selectedLocationIds.includes(numId);
            },

            toggleLocation(id) {
                const numId = Number(id);
                if (this.selectAllFiltered) {
                    this.selectAllFiltered = false;
                    this.selectedLocationIds = this.pagePrintableLocations
                        .map(item => Number(item.id))
                        .filter(itemId => itemId !== numId);
                    return;
                }

                if (this.selectedLocationIds.includes(numId)) {
                    this.selectedLocationIds = this.selectedLocationIds.filter(itemId => itemId !== numId);
                } else {
                    this.selectedLocationIds.push(numId);
                }
            },

            isAllPageSelected() {
                if (this.pagePrintableLocations.length === 0) {
                    return false;
                }
                return this.selectAllFiltered || this.pagePrintableLocations.every(item => this.selectedLocationIds.includes(Number(item.id)));
            },

            isSomePageSelected() {
                if (this.selectAllFiltered || this.selectedLocationIds.length === 0) {
                    return false;
                }
                return !this.isAllPageSelected();
            },

            toggleAllPage(checked) {
                if (checked) {
                    this.selectedLocationIds = this.pagePrintableLocations.map(item => Number(item.id));
                    this.selectAllFiltered = false;
                } else {
                    this.selectedLocationIds = [];
                    this.selectAllFiltered = false;
                }
            },

            canOfferSelectAllFiltered() {
                const totalFiltered = Number(this.filteredPrintable.count || 0);
                return totalFiltered > this.pagePrintableLocations.length && (this.isAllPageSelected() || this.selectAllFiltered);
            },

            enableSelectAllFiltered() {
                this.selectAllFiltered = true;
                this.selectedLocationIds = this.pagePrintableLocations.map(item => Number(item.id));
            },

            selectedLocationCount() {
                return this.selectAllFiltered
                    ? Number(this.filteredPrintable.count || 0)
                    : this.selectedLocationIds.length;
            },

            estimatedAllCount() {
                if (this.selectAllFiltered) {
                    return Number(this.filteredPrintable.all_labels || 0);
                }
                return this.pagePrintableLocations.reduce((sum, item) => {
                    return this.selectedLocationIds.includes(Number(item.id))
                        ? sum + Number(item.all_count || 0)
                        : sum;
                }, 0);
            },

            estimatedOccupiedCount() {
                if (this.selectAllFiltered) {
                    return Number(this.filteredPrintable.occupied_labels || 0);
                }
                return this.pagePrintableLocations.reduce((sum, item) => {
                    return this.selectedLocationIds.includes(Number(item.id))
                        ? sum + Number(item.occupied_count || 0)
                        : sum;
                }, 0);
            },

            estimatedLabelCount() {
                return this.printScope === 'occupied'
                    ? this.estimatedOccupiedCount()
                    : this.estimatedAllCount();
            },

            estimatedPageCount() {
                const total = this.estimatedLabelCount();
                return total > 0 ? Math.ceil(total / 68) : 0;
            },

            clearSelection() {
                this.selectedLocationIds = [];
                this.selectAllFiltered = false;
            },

            init() {
                if (this.rackCatalog.length > 0 && !this.pickerRackCode) {
                    this.pickerRackCode = this.rackCatalog[0].code;
                }
                this.loadCustomQueue();
            },

            openCustomPrintModal() {
                this.quickCodeFeedback = { type: 'info', text: '' };
                if (this.rackCatalog.length > 0 && !this.selectedCatalogRack()) {
                    this.pickerRackCode = this.rackCatalog[0].code;
                    this.pickerLevel = 1;
                    this.pickerSlot = 1;
                }
                this.customPrintModalOpen = true;
            },

            closeCustomPrintModal() {
                this.customPrintModalOpen = false;
            },

            loadCustomQueue() {
                try {
                    const raw = window.localStorage.getItem(this.customQueueStorageKey);
                    if (!raw) return;
                    const parsed = JSON.parse(raw);
                    if (!Array.isArray(parsed)) return;
                    this.customQueue = parsed
                        .filter(item => item && typeof item.raw_code === 'string' && item.raw_code.trim() !== '')
                        .map(item => ({
                            raw_code: item.raw_code.trim(),
                            display_code: this.formatDisplaySlotCode(item.raw_code.trim()),
                            copies: Math.max(1, Math.min(68, Number(item.copies || 1))),
                        }));
                } catch (e) {
                    this.customQueue = [];
                }
            },

            saveCustomQueue() {
                try {
                    if (this.customQueue.length === 0) {
                        window.localStorage.removeItem(this.customQueueStorageKey);
                    } else {
                        window.localStorage.setItem(this.customQueueStorageKey, JSON.stringify(this.customQueue));
                    }
                } catch (e) {
                    // Abaikan jika storage browser dibatasi
                }
            },

            formatDisplaySlotCode(code) {
                return String(code || '').trim().replace(/\s*-\s*/g, ' - ');
            },

            selectedCatalogRack() {
                return this.rackCatalog.find(r => r.code === this.pickerRackCode) || null;
            },

            onPickerRackChange() {
                this.pickerLevel = 1;
                this.pickerSlot = 1;
            },

            pickerLevelOptions() {
                const rack = this.selectedCatalogRack();
                if (!rack || rack.is_floor) return [1];
                const total = Math.max(1, Number(rack.levels || 1));
                return Array.from({ length: total }, (_, idx) => idx + 1);
            },

            pickerSlotOptions() {
                const rack = this.selectedCatalogRack();
                if (!rack || rack.is_floor) return [1];
                const lvlKey = String(this.pickerLevel || 1);
                const maxSlot = Math.max(1, Number((rack.level_slots && rack.level_slots[lvlKey]) || 1));
                return Array.from({ length: maxSlot }, (_, idx) => idx + 1);
            },

            onPickerLevelChange() {
                const slots = this.pickerSlotOptions();
                if (!slots.includes(Number(this.pickerSlot))) {
                    this.pickerSlot = 1;
                }
            },

            pickerPreviewCode() {
                const rack = this.selectedCatalogRack();
                if (!rack) return '-';
                if (rack.is_floor) return rack.code;
                const lvl = Math.max(1, Number(this.pickerLevel || 1));
                const slot = String(Math.max(1, Number(this.pickerSlot || 1))).padStart(2, '0');
                return `${rack.code} - L${lvl} - ${slot}`;
            },

            addFromPicker() {
                const rack = this.selectedCatalogRack();
                if (!rack) return;
                const copies = Math.max(1, Math.min(68, Number(this.pickerCopies || 1)));
                let rawCode = rack.code;
                if (!rack.is_floor) {
                    const lvl = Math.max(1, Number(this.pickerLevel || 1));
                    const slot = String(Math.max(1, Number(this.pickerSlot || 1))).padStart(2, '0');
                    rawCode = `${rack.code}-L${lvl}-${slot}`;
                }
                const added = this.addToCustomQueue(rawCode, copies);
                if (added) {
                    this.quickCodeFeedback = {
                        type: 'success',
                        text: `Berhasil menambahkan ${this.formatDisplaySlotCode(rawCode)} (×${copies}).`,
                    };
                }
            },

            parseAndValidateSlotToken(token) {
                const cleaned = String(token || '').trim().replace(/\s+/g, ' ');
                if (!cleaned) return null;

                // 1. Cek kecocokan Floor (case-insensitive)
                const floorMatch = this.rackCatalog.find(r => r.is_floor && r.code.toLowerCase() === cleaned.toLowerCase());
                if (floorMatch) {
                    return { ok: true, rawCode: floorMatch.code };
                }

                // 2. Cek pola kode Rak: R15-L4-01 / R15 - L4 - 1 / R15-4-1
                const m = cleaned.match(/^([A-Za-z0-9]+)\s*-\s*L?(\d+)\s*-\s*(\d+)$/i);
                if (!m) {
                    return { ok: false, reason: `"${cleaned}" format tidak valid (gunakan contoh R15-L4-01 atau nama Floor).` };
                }

                const rackCodePart = m[1].toUpperCase();
                const lvlNum = parseInt(m[2], 10);
                const slotNum = parseInt(m[3], 10);

                const rackMatch = this.rackCatalog.find(r => !r.is_floor && r.code.toUpperCase() === rackCodePart);
                if (!rackMatch) {
                    return { ok: false, reason: `"${cleaned}" tidak ditemukan (kode rak ${rackCodePart} belum terdaftar).` };
                }

                if (lvlNum < 1 || lvlNum > Number(rackMatch.levels || 1)) {
                    return { ok: false, reason: `"${cleaned}" di luar rentang (${rackMatch.code} hanya punya L1–L${rackMatch.levels}).` };
                }

                const maxSlot = Number((rackMatch.level_slots && rackMatch.level_slots[String(lvlNum)]) || 0);
                if (slotNum < 1 || slotNum > maxSlot) {
                    return { ok: false, reason: `"${cleaned}" di luar kapasitas (${rackMatch.code} L${lvlNum} hanya punya slot 01–${String(maxSlot).padStart(2, '0')}).` };
                }

                const normalized = `${rackMatch.code}-L${lvlNum}-${String(slotNum).padStart(2, '0')}`;
                return { ok: true, rawCode: normalized };
            },

            addFromQuickInput() {
                const rawInput = String(this.quickCodeInput || '').trim();
                if (!rawInput) {
                    this.quickCodeFeedback = { type: 'error', text: 'Ketik minimal satu kode slot (contoh: R15-L4-01).' };
                    return;
                }

                const tokens = rawInput
                    .split(/[\n,;]+/)
                    .map(t => t.trim())
                    .filter(Boolean);

                let addedCount = 0;
                const invalidTokens = [];
                const reasons = [];

                for (const token of tokens) {
                    const res = this.parseAndValidateSlotToken(token);
                    if (!res) continue;
                    if (res.ok) {
                        if (this.addToCustomQueue(res.rawCode, 1)) {
                            addedCount++;
                        }
                    } else {
                        invalidTokens.push(token);
                        reasons.push(res.reason);
                    }
                }

                if (invalidTokens.length === 0) {
                    this.quickCodeInput = '';
                    this.quickCodeFeedback = {
                        type: 'success',
                        text: `Berhasil menambahkan ${addedCount} kode slot ke daftar cetak.`,
                    };
                } else if (addedCount > 0) {
                    this.quickCodeInput = invalidTokens.join(', ');
                    this.quickCodeFeedback = {
                        type: 'warning',
                        text: `${addedCount} kode ditambahkan, namun sebagian gagal: ${reasons[0]}`,
                    };
                } else {
                    this.quickCodeFeedback = {
                        type: 'error',
                        text: reasons[0] || 'Kode slot tidak ditemukan di Master Rak.',
                    };
                }
            },

            addToCustomQueue(rawCode, copies = 1) {
                const maxTotal = 500;
                const currentTotal = this.customQueueTotalLabels();
                const qty = Math.max(1, Math.min(68, Number(copies || 1)));
                if (currentTotal + qty > maxTotal) {
                    this.quickCodeFeedback = {
                        type: 'error',
                        text: `Maksimal ${maxTotal} label dalam satu batch cetak slot pilihan.`,
                    };
                    return false;
                }

                const existing = this.customQueue.find(item => item.raw_code.toUpperCase() === rawCode.toUpperCase());
                if (existing) {
                    existing.copies = Math.min(68, Number(existing.copies || 1) + qty);
                } else {
                    this.customQueue.push({
                        raw_code: rawCode,
                        display_code: this.formatDisplaySlotCode(rawCode),
                        copies: qty,
                    });
                }
                this.saveCustomQueue();
                return true;
            },

            updateCustomQueueCopies(index, delta) {
                const item = this.customQueue[index];
                if (!item) return;
                const next = Number(item.copies || 1) + Number(delta || 0);
                if (next < 1) {
                    this.customQueue.splice(index, 1);
                } else {
                    if (delta > 0 && this.customQueueTotalLabels() + delta > 500) {
                        this.quickCodeFeedback = { type: 'error', text: 'Maksimal 500 label dalam satu batch cetak.' };
                        return;
                    }
                    item.copies = Math.min(68, next);
                }
                this.saveCustomQueue();
            },

            removeCustomQueueItem(index) {
                this.customQueue.splice(index, 1);
                this.saveCustomQueue();
            },

            sortCustomQueueNatural() {
                const parseKey = (code) => {
                    const m = String(code || '').match(/^R(\d+)-L(\d+)-(\d+)$/i);
                    if (m) {
                        return [0, parseInt(m[1], 10), parseInt(m[2], 10), parseInt(m[3], 10), code];
                    }
                    return [1, 0, 0, 0, String(code || '').toUpperCase()];
                };

                this.customQueue.sort((a, b) => {
                    const ka = parseKey(a.raw_code);
                    const kb = parseKey(b.raw_code);
                    for (let i = 0; i < 4; i++) {
                        if (ka[i] !== kb[i]) return ka[i] - kb[i];
                    }
                    return String(ka[4]).localeCompare(String(kb[4]), 'id', { numeric: true });
                });
                this.saveCustomQueue();
            },

            clearCustomQueue() {
                this.customQueue = [];
                this.quickCodeFeedback = { type: 'info', text: '' };
                this.saveCustomQueue();
            },

            customQueueTotalLabels() {
                return this.customQueue.reduce((sum, item) => sum + Math.max(1, Number(item.copies || 1)), 0);
            },

            customQueuePageCount() {
                const total = this.customQueueTotalLabels();
                return total > 0 ? Math.ceil(total / 68) : 0;
            },

            customQueueRemainingOnLastPage() {
                const total = this.customQueueTotalLabels();
                if (total === 0) return 68;
                const rem = total % 68;
                return rem === 0 ? 0 : 68 - rem;
            },

            expandedCustomCodes() {
                const out = [];
                for (const item of this.customQueue) {
                    const qty = Math.max(1, Math.min(68, Number(item.copies || 1)));
                    for (let i = 0; i < qty; i++) {
                        if (out.length >= 500) break;
                        out.push(item.raw_code);
                    }
                }
                return out;
            },
        };
    }
</script>
