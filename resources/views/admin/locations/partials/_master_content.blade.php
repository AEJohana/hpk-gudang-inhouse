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
@endphp

<div x-data="locationMasterManager({
    nextRackNumber: {{ (int) ($nextRackNumber ?? 1) }},
    nextFloorNumber: {{ (int) ($nextFloorNumber ?? 1) }},
    storeUrl: '{{ route($routePrefix . '.store') }}',
    baseUrl: '{{ url($isAdminRoute ? '/admin/locations-master' : '/locations-master') }}'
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
                        Semua perubahan rak &amp; floor di sini otomatis menjadi pilihan di Master Komponen &amp; Transaksi.
                    </p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <span class="text-xs font-bold text-slate-600 bg-slate-100 px-3 py-1.5 rounded-xl">
                        {{ $locations->total() }} Lokasi
                    </span>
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

            <!-- Pill Filter 1-Klik + Search + Dual View Mode Toggle -->
            <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-3 pt-1">
                <div class="flex flex-wrap items-center gap-1.5 text-xs">
                    @php
                        $qParam = request()->filled('q') ? ['q' => request('q')] : [];
                        $pillTabs = [
                            ['key' => '', 'label' => 'Semua', 'count' => $kpi['total_locations']],
                            ['key' => 'rack', 'label' => 'Rak', 'count' => $kpi['rack_count']],
                            ['key' => 'floor', 'label' => 'Floor', 'count' => $kpi['floor_count']],
                            ['key' => 'holding', 'label' => 'Holding', 'count' => $kpi['holding_count']],
                            ['key' => 'available', 'label' => 'Ada Slot Kosong', 'count' => $kpi['available_racks_count']],
                            ['key' => 'empty', 'label' => 'Kosong 100%', 'count' => $kpi['empty_racks_count']],
                        ];
                    @endphp
                    @foreach($pillTabs as $tab)
                        @php
                            $isTabActive = $activeType === $tab['key'];
                            $tabParams = $tab['key'] === '' ? $qParam : array_merge($qParam, ['storage_type' => $tab['key']]);
                        @endphp
                        <a href="{{ route($routePrefix . '.index', $tabParams) }}"
                           class="px-3 py-1.5 rounded-full font-bold border transition inline-flex items-center gap-1.5 {{ $isTabActive ? 'bg-[#0a2342] text-white border-[#0a2342] shadow-xs' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">
                            <span>{{ $tab['label'] }}</span>
                            <span class="text-[10px] px-1.5 py-0.2 rounded-full {{ $isTabActive ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">
                                {{ $tab['count'] }}
                            </span>
                        </a>
                    @endforeach
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <form method="GET" action="{{ route($routePrefix . '.index') }}" class="flex items-center gap-1.5 flex-1 sm:flex-initial">
                        @if($activeType !== '')
                            <input type="hidden" name="storage_type" value="{{ $activeType }}">
                        @endif
                        <div class="relative flex-1 sm:w-56">
                            <i class="fa-solid fa-magnifying-glass text-xs text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                            <input type="text"
                                   name="q"
                                   value="{{ request('q') }}"
                                   placeholder="Cari kode lokasi (R1, Floor 1)..."
                                   class="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-xl bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
                        </div>
                        <button type="submit" class="px-3 py-1.5 bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl transition cursor-pointer">
                            Cari
                        </button>
                        @if(request()->hasAny(['q', 'storage_type']))
                            <a href="{{ route($routePrefix . '.index') }}" class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition">
                                Reset
                            </a>
                        @endif
                    </form>

                    <!-- Segmented Toggle: Tabel | Kartu -->
                    <div class="inline-flex p-0.5 bg-slate-100 border border-slate-200 rounded-xl text-xs">
                        <button type="button"
                                @click="setViewMode('table')"
                                :class="viewMode === 'table' ? 'bg-[#0a2342] text-white shadow-xs font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                                class="px-3 py-1 rounded-lg transition inline-flex items-center gap-1.5 cursor-pointer">
                            <i class="fa-solid fa-table-list text-[11px]"></i>
                            <span>Tabel</span>
                        </button>
                        <button type="button"
                                @click="setViewMode('card')"
                                :class="viewMode === 'card' ? 'bg-[#0a2342] text-white shadow-xs font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                                class="px-3 py-1 rounded-lg transition inline-flex items-center gap-1.5 cursor-pointer">
                            <i class="fa-solid fa-grip text-[11px]"></i>
                            <span>Kartu</span>
                        </button>
                    </div>
                </div>
            </div>

            @if($locations->hasPages())
                <x-pagination-bar :paginator="$locations" position="top" wrapper-class="p-3 sm:px-4 sm:py-3 bg-slate-50/80 rounded-xl border border-slate-200/80" />
            @endif

            <!-- MODE TABEL -->
            <div x-show="viewMode === 'table'" class="overflow-x-auto rounded-xl border border-slate-200/80 shadow-xs">
                <table class="w-full text-left text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 uppercase tracking-wider text-slate-600 font-extrabold border-b border-slate-200">
                        <tr>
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
                            <tr class="hover:bg-slate-50/80 transition {{ $isHolding ? 'bg-amber-50/50' : '' }}">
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
                                <td colspan="5" class="px-6 py-12 text-center text-slate-500">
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

            <!-- MODE GRID KARTU -->
            <div x-show="viewMode === 'card'" x-cloak class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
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
                    @endphp
                    <div class="rounded-2xl border p-4 flex flex-col justify-between gap-3 transition shadow-2xs hover:shadow-md {{ $isHolding ? 'bg-amber-50/60 border-amber-200' : ($isFloor ? 'bg-teal-50/30 border-teal-200' : ($occSlots === 0 ? 'bg-emerald-50/20 border-emerald-200' : 'bg-white border-slate-200')) }}">
                        <div class="space-y-2.5">
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="font-mono font-black px-2.5 py-1 rounded-lg border text-xs shrink-0 {{ $isHolding ? 'bg-amber-100 text-amber-900 border-amber-300' : ($isFloor ? 'bg-teal-100 text-teal-900 border-teal-200' : 'bg-[#0a2342] text-white border-[#0a2342]') }}">
                                        {{ $isHolding ? 'HOLDING' : $loc->full_rack_code }}
                                    </span>
                                    <span class="font-bold text-slate-900 text-sm truncate">{{ $loc->rack_number ?: $loc->display_rack_name }}</span>
                                </div>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full border shrink-0 {{ $isHolding ? 'bg-amber-100 text-amber-900 border-amber-200' : ($isFloor ? 'bg-teal-50 text-teal-800 border-teal-200' : 'bg-blue-50 text-blue-800 border-blue-200') }}">
                                    {{ $isHolding ? 'Holding' : ($isFloor ? 'Floor' : 'Rak') }}
                                </span>
                            </div>

                            @if(!$isHolding && !$isFloor && $totSlots > 0)
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between text-[11px] font-bold">
                                        <span class="text-slate-700">{{ $occSlots }} / {{ $totSlots }} Slot</span>
                                        <span class="{{ $occPct >= 90 ? 'text-rose-600' : ($occPct >= 70 ? 'text-amber-700' : 'text-slate-600') }}">{{ $occPct }}%</span>
                                    </div>
                                    <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                                        <div class="h-full rounded-full {{ $barColor }}" style="width: {{ $occPct }}%"></div>
                                    </div>
                                </div>
                            @endif

                            <div class="flex flex-wrap items-center justify-between gap-1 text-[11px] text-slate-600 pt-1">
                                <span class="font-bold text-slate-900">{{ number_format((float) ($loc->total_stored_qty ?? 0), 0) }} pcs</span>
                                <span>{{ (int) ($loc->components_count ?? 0) }} Part Terdaftar</span>
                            </div>
                        </div>

                        <div class="pt-2.5 border-t border-slate-200/70 flex items-center justify-between gap-2">
                            <a href="{{ route($routePrefix . '.show', $loc) }}"
                               class="flex-1 text-center px-3 py-1.5 bg-[#0a2342] hover:bg-slate-800 text-white font-bold text-[11px] rounded-xl transition">
                                Lihat Isi
                            </a>
                            @can('lokasi-rak.edit')
                                <button type="button"
                                        @click="openEditModal({{ Js::from($editPayload) }})"
                                        class="px-3 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold text-[11px] rounded-xl transition cursor-pointer"
                                        title="Edit Rak">
                                    <i class="fa-solid fa-pen text-[10px]"></i>
                                </button>
                            @endcan
                        </div>
                    </div>
                @empty
                    <div class="col-span-full py-12 text-center text-slate-500">
                        <p class="font-bold text-sm text-slate-700">Tidak ada lokasi yang cocok dengan filter</p>
                    </div>
                @endforelse
            </div>

            @if($locations->hasPages())
                <x-pagination-bar :paginator="$locations" position="bottom" wrapper-class="p-3 sm:px-4 sm:py-3 bg-slate-50/80 rounded-xl border border-slate-200/80" />
            @endif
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

                    <!-- Identitas Rak / Floor (Netral tanpa warna-warni) -->
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wider"
                                  x-text="form.storage_type === 'floor' ? 'Nomor Floor' : 'Nomor Rak'"></span>
                            <span class="text-[11px] font-mono font-bold text-slate-600" x-text="'Kode: ' + computedRackCode()"></span>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="stepValue('rack_number_seq', -1)"
                                    class="w-10 h-9 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold text-base cursor-pointer">-</button>
                            <div class="flex-1 relative">
                                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-mono font-bold text-slate-500"
                                      x-text="form.storage_type === 'floor' ? 'Floor' : 'R'"></span>
                                <input type="number" name="rack_number_seq" x-model.number="form.rack_number_seq" min="1" step="1" required
                                       class="w-full pl-14 pr-3 py-2 text-center font-mono font-bold text-sm border border-slate-300 rounded-xl bg-white text-slate-900 focus:ring-2 focus:ring-slate-400 focus:outline-none">
                            </div>
                            <button type="button" @click="stepValue('rack_number_seq', 1)"
                                    class="w-10 h-9 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold text-base cursor-pointer">+</button>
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
</div>

<script>
    function locationMasterManager(config) {
        return {
            nextRackNumber: config.nextRackNumber || 1,
            nextFloorNumber: config.nextFloorNumber || 1,
            storeUrl: config.storeUrl,
            baseUrl: config.baseUrl,
            viewMode: localStorage.getItem('hpk_locations_view_mode') || 'table',
            modalOpen: false,
            setViewMode(mode) {
                this.viewMode = mode === 'card' ? 'card' : 'table';
                try {
                    localStorage.setItem('hpk_locations_view_mode', this.viewMode);
                } catch (e) {}
            },
            isEditing: false,
            formAction: config.storeUrl,
            form: {
                id: null,
                storage_type: 'rack',
                rack_number_seq: 1,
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
                    this.form.rack_number_seq = this.form.storage_type === 'floor'
                        ? this.nextFloorNumber
                        : this.nextRackNumber;
                }
            },

            computedRackCode() {
                const seq = Math.max(1, Number(this.form.rack_number_seq || 1));
                return this.form.storage_type === 'floor' ? ('Floor ' + seq) : ('R' + seq);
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
        };
    }
</script>
