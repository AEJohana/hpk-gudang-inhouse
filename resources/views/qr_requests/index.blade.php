<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-2.5 sm:gap-4 w-full">
            <!-- Left: Back Button + Icon Badge + Title (Judul Saja Tanpa Deskripsi) -->
            <div class="flex items-center space-x-3 sm:space-x-3.5 min-w-0">
                <a href="{{ route('dashboard') }}" 
                   class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200/80 flex items-center justify-center text-slate-700 transition shadow-2xs shrink-0 cursor-pointer" 
                   title="Kembali ke Beranda">
                    <i class="fa-solid fa-arrow-left text-sm text-slate-600"></i>
                </a>
                <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-sky-50 border border-sky-200/80 flex items-center justify-center text-sky-700 shadow-2xs shrink-0">
                    <i class="fa-solid fa-qrcode text-base sm:text-lg"></i>
                </div>
                <h2 class="font-extrabold text-base sm:text-xl text-[#0a2342] tracking-tight leading-tight truncate">
                    Cetak Label QR Mesin
                </h2>
            </div>

            <!-- Right: Action Buttons (Anchored to Far Right) -->
            <div class="flex items-center space-x-1.5 sm:space-x-2 shrink-0 ml-auto">
                @can('label-qr.create')
                <a href="{{ route('qr-requests.create') }}" class="px-3.5 py-2 bg-cyan-700 hover:bg-cyan-800 text-white font-bold text-xs rounded-xl shadow-xs transition flex items-center justify-center whitespace-nowrap space-x-1.5">
                    <i class="fa-solid fa-plus text-xs"></i>
                    <span>Buat Permintaan Label</span>
                </a>
                @endcan
            </div>
        </div>
    </x-slot>

    @php
        $locationFilter = $locationFilter ?? 'all';
        $labelTypeFilter = $labelTypeFilter ?? 'all';
        $labelTypeSummary = $labelTypeSummary ?? ['all' => $filteredTotal ?? $qrRequests->total(), 'rack' => 0, 'card' => 0];
        $locationOptions = $locationOptions ?? collect();
        $unassignedTicketCount = $unassignedTicketCount ?? 0;
        $activeLocationLabel = $activeLocationLabel ?? null;
        $filteredTotal = $filteredTotal ?? $qrRequests->total();
        $canShowAllPerPage = $canShowAllPerPage ?? false;
        $isAllPerPage = $isAllPerPage ?? false;
        $defaultBulkSortBy = ctype_digit((string) $locationFilter) ? 'rack' : 'part_number';
        $baseQuery = array_filter([
            'q' => request('q'),
            'location_filter' => $locationFilter !== 'all' ? $locationFilter : null,
            'label_type_filter' => $labelTypeFilter !== 'all' ? $labelTypeFilter : null,
            'per_page' => request('per_page'),
        ], fn ($v) => $v !== null && $v !== '');
    @endphp

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6"
         @live-filter-updated="if ($event.detail.ids) { allIds = $event.detail.ids; const allowed = new Set(allIds); selectedIds = selectedIds.filter(id => allowed.has(id)); }"
         x-data="{
            selectedIds: [],
            allIds: {{ json_encode($qrRequests->pluck('id')->values()->all()) }},
            sortBy: '{{ $defaultBulkSortBy }}',
            justPrinted: false,
            get selectedSet() {
                return new Set(this.selectedIds);
            },
            isSelected(id) {
                return this.selectedSet.has(id);
            },
            toggleOne(id) {
                const idx = this.selectedIds.indexOf(id);
                if (idx >= 0) {
                    this.selectedIds.splice(idx, 1);
                } else {
                    this.selectedIds.push(id);
                }
            },
            toggleAll() {
                if (this.isAllSelected) {
                    this.selectedIds = [];
                } else {
                    this.selectedIds = [...this.allIds];
                }
            },
            get isAllSelected() {
                return this.allIds.length > 0 && this.selectedIds.length === this.allIds.length;
            },
            get isSomeSelected() {
                return this.selectedIds.length > 0 && !this.isAllSelected;
            }
         }">

        <!-- 3 Kartu Indikator KPI Interaktif -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <!-- Kartu 1: Menunggu Dicetak -->
            <a href="{{ route('qr-requests.index', ['status' => 'pending'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $currentStatus === 'pending' ? 'border-amber-400 ring-2 ring-amber-400/30 bg-amber-50/20' : 'border-slate-200 hover:border-amber-300' }}">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-amber-700">Menunggu Dicetak</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($counts->pending ?? 0) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Antrean stiker yang perlu segera dicetak</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center transition-transform group-hover:scale-110 {{ $currentStatus === 'pending' ? 'bg-amber-500 text-slate-950 shadow-sm' : 'bg-amber-100 text-amber-700' }}">
                        <i class="fa-solid fa-clock text-xl"></i>
                    </div>
                </div>
                @if ($currentStatus === 'pending')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-amber-500"></div>
                @endif
            </a>

            <!-- Kartu 2: Selesai Dicetak -->
            <a href="{{ route('qr-requests.index', ['status' => 'printed'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $currentStatus === 'printed' ? 'border-emerald-400 ring-2 ring-emerald-400/30 bg-emerald-50/20' : 'border-slate-200 hover:border-emerald-300' }}">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-emerald-700">Selesai Dicetak</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($counts->printed ?? 0) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Label yang sudah dicetak thermal / A4</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center transition-transform group-hover:scale-110 {{ $currentStatus === 'printed' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-emerald-100 text-emerald-700' }}">
                        <i class="fa-solid fa-circle-check text-xl"></i>
                    </div>
                </div>
                @if ($currentStatus === 'printed')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-emerald-500"></div>
                @endif
            </a>

            <!-- Kartu 3: Total Permintaan -->
            <a href="{{ route('qr-requests.index', ['status' => 'all'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $currentStatus === 'all' ? 'border-cyan-500 ring-2 ring-cyan-500/30 bg-cyan-50/20' : 'border-slate-200 hover:border-cyan-300' }}">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-cyan-800">Total Permintaan</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($counts->total ?? 0) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Semua riwayat pengajuan label QR</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center transition-transform group-hover:scale-110 {{ $currentStatus === 'all' ? 'bg-cyan-700 text-white shadow-sm' : 'bg-cyan-100 text-cyan-800' }}">
                        <i class="fa-solid fa-tags text-xl"></i>
                    </div>
                </div>
                @if ($currentStatus === 'all')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-cyan-600"></div>
                @endif
            </a>
        </div>

        <!-- Centered Floating Control Dock (Windows 11 Taskbar Style) -->
        <div class="flex justify-center w-full my-2">
            <div class="inline-flex flex-col lg:flex-row items-center gap-2 p-1.5 md:p-2 bg-white/95 backdrop-blur-md rounded-2xl md:rounded-full border border-slate-200/90 shadow-xs hover:shadow-md transition-all duration-200 w-full lg:w-auto max-w-full">
                
                <!-- 1. Segmented Status Tabs -->
                <div class="flex items-center gap-1 overflow-x-auto no-scrollbar w-full lg:w-auto p-0.5 justify-center">
                    <!-- Tab Menunggu -->
                    <a href="{{ route('qr-requests.index', ['status' => 'pending'] + $baseQuery) }}" 
                       class="px-3.5 py-2 rounded-xl md:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $currentStatus === 'pending' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-clock {{ $currentStatus === 'pending' ? 'text-amber-400' : 'text-amber-500' }} text-[11px]"></i>
                        <span>Menunggu Dicetak</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $currentStatus === 'pending' ? 'bg-amber-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $counts->pending ?? 0 }}
                        </span>
                    </a>

                    <!-- Tab Selesai -->
                    <a href="{{ route('qr-requests.index', ['status' => 'printed'] + $baseQuery) }}" 
                       class="px-3.5 py-2 rounded-xl md:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $currentStatus === 'printed' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-circle-check {{ $currentStatus === 'printed' ? 'text-emerald-400' : 'text-emerald-500' }} text-[11px]"></i>
                        <span>Selesai Dicetak</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $currentStatus === 'printed' ? 'bg-emerald-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $counts->printed ?? 0 }}
                        </span>
                    </a>

                    <!-- Tab Semua Antrian -->
                    <a href="{{ route('qr-requests.index', ['status' => 'all'] + $baseQuery) }}" 
                       class="px-3.5 py-2 rounded-xl md:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $currentStatus === 'all' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-layer-group {{ $currentStatus === 'all' ? 'text-cyan-400' : 'text-slate-400' }} text-[11px]"></i>
                        <span>Semua Antrian</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $currentStatus === 'all' ? 'bg-cyan-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $counts->total ?? 0 }}
                        </span>
                    </a>
                </div>

                <!-- 2. Subtle Divider (Desktop Only) -->
                <div class="hidden md:block w-px h-6 bg-slate-200/90 mx-1"></div>

                <!-- 3. Integrated Live Location Filter, Label Type Filter & Search Capsule -->
                <form method="GET" action="{{ route('qr-requests.index') }}" data-live-filter data-live-target="#qr-requests-results" class="w-full lg:w-auto flex flex-col sm:flex-row items-center gap-1.5">
                    <input type="hidden" name="status" value="{{ $currentStatus }}" data-default-value="{{ $currentStatus }}">

                    <select name="location_filter"
                            data-default-value="all"
                            data-smart-placeholder="Cari rak / lokasi..."
                            class="w-full sm:w-44 py-1.5 px-3 text-xs rounded-xl md:rounded-full border border-slate-200 bg-slate-50/80 hover:bg-slate-100/60 focus:bg-white focus:outline-hidden focus:border-[#0a2342] focus:ring-1 focus:ring-[#0a2342] text-slate-700 font-semibold transition cursor-pointer">
                        <option value="all" {{ $locationFilter === 'all' ? 'selected' : '' }}>Semua Lokasi Rak</option>
                        <option value="unassigned" {{ $locationFilter === 'unassigned' ? 'selected' : '' }}>Belum Punya Rak ({{ $unassignedTicketCount }})</option>
                        @foreach ($locationOptions as $locOpt)
                            <option value="{{ $locOpt['id'] }}" {{ $locationFilter === $locOpt['id'] ? 'selected' : '' }}>
                                {{ $locOpt['label'] }} ({{ $locOpt['count'] }})
                            </option>
                        @endforeach
                    </select>

                    <select name="label_type_filter"
                            data-default-value="all"
                            data-smart-search="false"
                            title="Filter Jenis Label QR"
                            class="w-full sm:w-40 py-1.5 px-3 text-xs rounded-xl md:rounded-full border border-slate-200 bg-slate-50/80 hover:bg-slate-100/60 focus:bg-white focus:outline-hidden focus:border-[#0a2342] focus:ring-1 focus:ring-[#0a2342] text-slate-700 font-semibold transition cursor-pointer">
                        <option value="all" {{ $labelTypeFilter === 'all' ? 'selected' : '' }}>Semua Jenis ({{ number_format($labelTypeSummary['all'] ?? 0) }})</option>
                        <option value="rack" {{ $labelTypeFilter === 'rack' ? 'selected' : '' }}>Label QR Rak ({{ number_format($labelTypeSummary['rack'] ?? 0) }})</option>
                        <option value="card" {{ $labelTypeFilter === 'card' ? 'selected' : '' }}>Label QR Kartu ({{ number_format($labelTypeSummary['card'] ?? 0) }})</option>
                    </select>

                    <div class="relative w-full sm:w-56">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <i class="fa-solid fa-magnifying-glass text-xs"></i>
                        </div>
                        <input type="text" 
                               name="q" 
                               value="{{ request('q') }}" 
                               placeholder="Cari no. request, part, nama, rak..." 
                               class="w-full pl-8 pr-8 py-1.5 text-xs rounded-xl md:rounded-full border border-slate-200 bg-slate-50/80 hover:bg-slate-100/60 focus:bg-white focus:outline-hidden focus:border-[#0a2342] focus:ring-1 focus:ring-[#0a2342] transition">
                        <span data-live-spinner class="hidden absolute inset-y-0 right-7 flex items-center text-cyan-700 pointer-events-none">
                            <i class="fa-solid fa-spinner fa-spin text-xs"></i>
                        </span>
                        <button type="button" 
                                data-live-clear="input[name='q']"
                                class="{{ request('q') ? '' : 'hidden' }} absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-rose-600 cursor-pointer"
                                title="Hapus Pencarian">
                            <i class="fa-solid fa-xmark text-xs"></i>
                        </button>
                    </div>
                </form>

            </div>
        </div>

        <div id="qr-requests-results">
        @fragment('results')
        @php
            $locationFilter = $locationFilter ?? 'all';
            $labelTypeFilter = $labelTypeFilter ?? 'all';
            $filteredTotal = $filteredTotal ?? $qrRequests->total();
            $canShowAllPerPage = $canShowAllPerPage ?? ($filteredTotal > 0 && $filteredTotal <= 2000);
            $isAllPerPage = $isAllPerPage ?? false;
            $isCompactAllView = $qrRequests->count() > 100;
        @endphp
        <div data-live-meta data-page-ids='@json($qrRequests->pluck("id")->values())'>

        <x-pagination-bar :paginator="$qrRequests" position="top" :allowAll="$canShowAllPerPage" :isAllSelected="$isAllPerPage" />

        @php
            $activeSearchQuery = $searchQuery ?? trim((string) request('q', ''));
            $hasActiveFilter = $activeSearchQuery !== '' || $locationFilter !== 'all' || $labelTypeFilter !== 'all';
            if ($hasActiveFilter) {
                $emptyTitle = 'Tidak ada antrean yang cocok';
                $emptyDescription = 'Tidak ditemukan permintaan label QR yang sesuai dengan filter lokasi, jenis label, atau kata kunci pencarian saat ini.';
            } elseif ($currentStatus === 'pending') {
                $emptyTitle = 'Tidak ada antrean label menunggu dicetak';
                $emptyDescription = 'Semua permintaan label QR sudah diproses. Ajukan permintaan baru untuk mencetak Label QR Rak maupun Kartu.';
            } elseif ($currentStatus === 'printed') {
                $emptyTitle = 'Belum ada riwayat label tercetak';
                $emptyDescription = 'Tiket permintaan label QR yang sudah dicetak melalui printer thermal maupun lembar A4 akan tercatat di sini.';
            } else {
                $emptyTitle = 'Belum ada permintaan label QR';
                $emptyDescription = 'Ajukan permintaan cetak Label QR Rak maupun Label QR Kartu untuk komponen Master Gudang.';
            }
            $desktopColspan = auth()->user()?->can('label-qr.print') ? 7 : 6;
        @endphp

        <!-- Mobile Card View (< md) -->
        <div class="block md:hidden space-y-3">
            @forelse ($qrRequests as $qr)
                <div class="mobile-data-card" :class="isSelected({{ $qr->id }}) ? 'ring-2 ring-cyan-500 bg-cyan-50/30' : ''">
                    <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
                        <div class="flex items-center space-x-2.5">
                            @can('label-qr.print')
                            <input type="checkbox" 
                                   :checked="isSelected({{ $qr->id }})"
                                   @change="toggleOne({{ $qr->id }})"
                                   class="rounded text-cyan-600 focus:ring-cyan-500 h-4 w-4 border-slate-300 cursor-pointer">
                            @endcan
                            <div>
                                <span class="font-mono font-bold text-cyan-900 text-xs block">{{ $qr->request_number }}</span>
                                <span class="text-[10px] text-slate-400 font-medium">{{ $qr->created_at?->format('d M Y') ?? '-' }}</span>
                            </div>
                        </div>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[10px] font-bold border {{ $qr->status_badge['class'] }}">
                            {{ $qr->status_badge['label'] }}
                        </span>
                    </div>

                    @php
                        $mobileLocCode = ($qr->component?->default_full_location_code && $qr->component->default_full_location_code !== '-')
                            ? $qr->component->default_full_location_code
                            : null;
                    @endphp
                    <div class="flex items-center space-x-3 py-1">
                        @if ($isCompactAllView)
                            <div class="w-10 h-10 rounded-xl border border-slate-200 bg-slate-50 text-cyan-700 flex items-center justify-center shrink-0">
                                <i class="fa-solid fa-qrcode text-sm"></i>
                            </div>
                        @else
                            <img src="{{ $qr->component?->image_url ?? asset('images/logo_hpk.webp') }}" loading="lazy" class="w-12 h-12 rounded-xl object-cover border border-slate-200 bg-white shadow-xs flex-shrink-0">
                        @endif
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="font-mono font-bold text-slate-900 text-xs truncate">{{ $qr->component?->part_number ?? '-' }}</span>
                                <span class="inline-flex items-center px-1.5 py-0.2 rounded font-mono text-[9.5px] font-bold border {{ $mobileLocCode && strtoupper($mobileLocCode) !== 'HOLDING' ? 'bg-slate-50 text-cyan-900 border-slate-200' : 'bg-amber-50 text-amber-800 border-amber-200' }}">
                                    {{ $mobileLocCode && strtoupper($mobileLocCode) !== 'HOLDING' ? $mobileLocCode : 'Tanpa Rak' }}
                                </span>
                            </div>
                            <span class="text-xs text-slate-600 block line-clamp-1 mt-0.5">{{ $qr->component?->name ?? 'Komponen' }}</span>
                            <div class="flex items-center gap-2 mt-1">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold whitespace-nowrap {{ $qr->label_type === 'rack' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-cyan-50 text-cyan-800 border border-cyan-200' }}">
                                    <i class="fa-solid {{ $qr->label_type === 'rack' ? 'fa-warehouse' : 'fa-id-card' }} me-1 text-[8.5px] opacity-80"></i>
                                    <span>
                                        {{ match($qr->label_type) {
                                            'rack' => 'Label QR Rak',
                                            'card', 'item' => 'Label QR Kartu',
                                            'box' => 'Master Box',
                                            default => ucfirst($qr->label_type)
                                        } }}
                                    </span>
                                </span>
                                @if ($qr->label_type === 'rack')
                                    <span class="font-extrabold text-slate-900 text-xs">{{ $qr->print_qty }} Set <span class="text-[10px] font-semibold text-slate-400">({{ $qr->print_qty * 10 }} stiker)</span></span>
                                @else
                                    <span class="font-extrabold text-slate-900 text-xs">{{ $qr->print_qty }} Label</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-2 border-t border-slate-100 text-xs gap-2">
                        <span class="text-[10px] text-slate-400 truncate">Oleh: {{ $qr->requestedBy?->name ?? 'User Dihapus' }}</span>
                        @can('label-qr.print')
                        <div class="flex items-center space-x-1.5 flex-shrink-0">
                            <a href="{{ route('qr-requests.print-thermal', $qr) }}" target="_blank" class="px-2.5 py-1.5 bg-[#0a2342] hover:bg-slate-800 text-white font-semibold text-xs rounded-xl shadow-xs transition inline-flex items-center">
                                <i class="fa-solid fa-receipt me-1 text-amber-400 text-[10px]"></i> Thermal
                            </a>
                            <a href="{{ route('qr-requests.print-sheet', $qr) }}" target="_blank" class="px-2.5 py-1.5 bg-cyan-50 hover:bg-cyan-100 text-cyan-800 border border-cyan-200 font-semibold text-xs rounded-xl transition inline-flex items-center">
                                <i class="fa-solid fa-file-pdf me-1 text-[10px]"></i> A4
                            </a>
                        </div>
                        @endcan
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs">
                    <x-empty-state
                        icon="fa-solid fa-qrcode"
                        :title="$emptyTitle"
                        :description="$emptyDescription"
                        class="py-8"
                    />
                </div>
            @endforelse
        </div>

        <!-- Clean Framed White Card Table (Desktop >= md, selaras Disposal / ECR / Cycle Count) -->
        <div class="hidden md:block bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">
                            @can('label-qr.print')
                            <th class="py-2.5 px-3 w-10 text-center">
                                <input type="checkbox" 
                                       @change="toggleAll()" 
                                       :checked="isAllSelected" 
                                       x-effect="$el.indeterminate = isSomeSelected"
                                       class="rounded text-cyan-600 focus:ring-cyan-500 h-4 w-4 border-slate-300 cursor-pointer"
                                       title="Pilih Semua Tiket yang Ditampilkan">
                            </th>
                            @endcan
                            <th class="py-2.5 px-3 whitespace-nowrap">No. Request &amp; Tanggal</th>
                            <th class="py-2.5 px-3">Komponen &amp; Part Number</th>
                            <th class="py-2.5 px-3 whitespace-nowrap">Jenis Label</th>
                            <th class="py-2.5 px-3 text-center whitespace-nowrap">Jumlah Cetak (Qty)</th>
                            <th class="py-2.5 px-3 whitespace-nowrap">Status &amp; Pemohon</th>
                            <th class="py-2.5 px-3 text-right whitespace-nowrap">Opsi Cetak</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse ($qrRequests as $qr)
                            <tr class="hover:bg-slate-50/70 transition" :class="isSelected({{ $qr->id }}) ? 'bg-cyan-50/50' : ''">
                                @can('label-qr.print')
                                <td class="py-3 px-3 text-center">
                                    <input type="checkbox" 
                                           :checked="isSelected({{ $qr->id }})"
                                           @change="toggleOne({{ $qr->id }})"
                                           class="rounded text-cyan-600 focus:ring-cyan-500 h-4 w-4 border-slate-300 cursor-pointer">
                                </td>
                                @endcan

                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span class="font-mono font-bold text-cyan-900 block text-xs">{{ $qr->request_number }}</span>
                                    <span class="text-[10px] text-slate-400 font-medium">{{ $qr->created_at?->format('d M Y') ?? '-' }}</span>
                                </td>

                                @php
                                    $desktopLocCode = ($qr->component?->default_full_location_code && $qr->component->default_full_location_code !== '-')
                                        ? $qr->component->default_full_location_code
                                        : null;
                                @endphp
                                <td class="py-3 px-3">
                                    <div class="flex items-center space-x-2.5">
                                        @if ($isCompactAllView)
                                            <div class="w-8 h-8 rounded-lg border border-slate-200 bg-slate-50 text-cyan-700 flex items-center justify-center shrink-0">
                                                <i class="fa-solid fa-qrcode text-xs"></i>
                                            </div>
                                        @else
                                            <img src="{{ $qr->component?->image_url ?? asset('images/logo_hpk.webp') }}" loading="lazy" class="w-9 h-9 rounded-xl object-cover border border-slate-200 bg-white shadow-xs shrink-0">
                                        @endif
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5">
                                                <span class="font-mono font-bold text-slate-900 text-xs truncate max-w-[190px]">{{ $qr->component?->part_number ?? '-' }}</span>
                                                <span class="inline-flex items-center px-1.5 py-0.2 rounded font-mono text-[9.5px] font-bold border shrink-0 {{ $desktopLocCode && strtoupper($desktopLocCode) !== 'HOLDING' ? 'bg-slate-50 text-cyan-900 border-slate-200' : 'bg-amber-50 text-amber-800 border-amber-200' }}">
                                                    {{ $desktopLocCode && strtoupper($desktopLocCode) !== 'HOLDING' ? $desktopLocCode : 'Tanpa Rak' }}
                                                </span>
                                            </div>
                                            <span class="text-[11px] text-slate-500 truncate max-w-[230px] block">{{ $qr->component?->name ?? 'Komponen' }}</span>
                                        </div>
                                    </div>
                                </td>

                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-[10px] font-bold whitespace-nowrap shadow-2xs {{ $qr->label_type === 'rack' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-cyan-50 text-cyan-800 border border-cyan-200' }}">
                                        <i class="fa-solid {{ $qr->label_type === 'rack' ? 'fa-warehouse' : 'fa-id-card' }} me-1.5 text-[9px] opacity-80"></i>
                                        <span>
                                            {{ match($qr->label_type) {
                                                'rack' => 'Label QR Rak',
                                                'card', 'item' => 'Label QR Kartu',
                                                'box' => 'Label Master Box',
                                                default => ucfirst($qr->label_type)
                                            } }}
                                        </span>
                                    </span>
                                </td>

                                <td class="py-3 px-3 text-center whitespace-nowrap">
                                    @if ($qr->label_type === 'rack')
                                        <span class="font-bold text-slate-900 text-sm block">{{ $qr->print_qty }} Set</span>
                                        <span class="text-[10px] text-slate-400">({{ $qr->print_qty * 10 }} stiker)</span>
                                    @else
                                        <span class="font-bold text-slate-900 text-sm">{{ $qr->print_qty }} Label</span>
                                    @endif
                                </td>

                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg text-[10px] font-bold border {{ $qr->status_badge['class'] }}">
                                        {{ $qr->status_badge['label'] }}
                                    </span>
                                    <span class="text-[10px] text-slate-400 block mt-0.5">Oleh: {{ $qr->requestedBy?->name ?? 'User Dihapus' }}</span>
                                </td>

                                <td class="py-3 px-3 text-right whitespace-nowrap">
                                    @can('label-qr.print')
                                    <div class="flex flex-col items-end gap-1.5">
                                        <a href="{{ route('qr-requests.print-thermal', $qr) }}" target="_blank" class="w-[100px] justify-center px-2.5 py-1 bg-[#0a2342] hover:bg-slate-800 text-white font-semibold text-[11px] rounded-lg shadow-2xs transition inline-flex items-center">
                                            <i class="fa-solid fa-receipt me-1.5 text-amber-400 text-[10px]"></i> Thermal
                                        </a>
                                        <a href="{{ route('qr-requests.print-sheet', $qr) }}" target="_blank" class="w-[100px] justify-center px-2.5 py-1 bg-cyan-50 hover:bg-cyan-100 text-cyan-800 border border-cyan-200 font-semibold text-[11px] rounded-lg transition inline-flex items-center shadow-2xs">
                                            <i class="fa-solid fa-file-pdf me-1.5 text-cyan-600 text-[10px]"></i> Lembar A4
                                        </a>
                                    </div>
                                    @else
                                    <span class="text-[11px] text-slate-400 italic">Tanpa izin cetak</span>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $desktopColspan }}" class="p-0">
                                    <x-empty-state
                                        icon="fa-solid fa-qrcode"
                                        :title="$emptyTitle"
                                        :description="$emptyDescription"
                                    />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <x-pagination-bar :paginator="$qrRequests" position="bottom" />
        </div>
        @endfragment
        </div>

        @can('label-qr.print')
        <!-- Floating Action Bar Cetak & Download PDF Massal -->
        <div x-show="selectedIds.length > 0"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0 translate-y-8"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100 translate-y-0"
             x-transition:leave-end="opacity-0 translate-y-8"
             class="fixed bottom-6 left-1/2 -translate-x-1/2 z-50 bg-slate-900 text-white px-4 sm:px-5 py-3 rounded-2xl shadow-2xl border border-slate-700/80 flex flex-wrap items-center justify-center sm:justify-between gap-2.5 sm:gap-3.5 max-w-3xl w-[94%] sm:w-auto"
             style="display: none;">
            <div class="flex items-center space-x-2">
                <span class="min-w-[28px] h-7 px-2 rounded-lg bg-cyan-400 text-slate-950 font-black text-xs flex items-center justify-center shadow-xs"
                      x-text="selectedIds.length.toLocaleString('id-ID')"></span>
                <div class="leading-tight">
                    <span class="text-xs font-bold text-white block">Tiket Terpilih</span>
                    <span class="text-[10px] text-slate-400 block">Otomatis pisah Rak/Kartu &amp; @10 hal PDF</span>
                </div>
            </div>

            <form method="POST"
                  action="{{ route('qr-requests.bulk-print') }}"
                  target="_blank"
                  @submit="justPrinted = true"
                  class="flex flex-wrap items-center justify-center gap-2">
                @csrf
                <input type="hidden" name="ids_json" :value="JSON.stringify(selectedIds)">

                <select name="sort_by"
                        x-model="sortBy"
                        data-smart-search="false"
                        title="Urutan Stiker di Lembar A4"
                        class="px-2.5 py-2 bg-slate-800 border border-slate-600 text-slate-100 text-[11px] font-bold rounded-xl focus:outline-none focus:border-cyan-400 cursor-pointer">
                    <option value="part_number">Urut: Kode Part (A–Z)</option>
                    <option value="name">Urut: Nama Komponen (A–Z)</option>
                    <option value="rack">Urut: Alamat Rak Fisik</option>
                </select>

                <button type="submit" 
                        class="px-4 py-2 bg-cyan-600 hover:bg-cyan-500 text-white font-extrabold text-xs rounded-xl shadow-md transition flex items-center gap-1.5 cursor-pointer whitespace-nowrap">
                    <i class="fa-solid fa-file-pdf text-amber-300"></i>
                    <span>Cetak / Download PDF (A4)</span>
                </button>
            </form>

            <div class="flex items-center gap-1.5">
                <button type="button"
                        x-show="justPrinted"
                        @click="window.location.reload()"
                        class="px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-500 text-white text-[11px] font-bold rounded-lg transition flex items-center gap-1 cursor-pointer whitespace-nowrap"
                        title="Muat ulang daftar antrean untuk melihat status terbaru">
                    <i class="fa-solid fa-rotate-right text-[10px]"></i>
                    <span>Muat Ulang</span>
                </button>

                <button type="button" 
                        @click="selectedIds = []; justPrinted = false;" 
                        class="text-xs text-slate-400 hover:text-white transition px-2 py-1 font-semibold cursor-pointer">
                    Batal
                </button>
            </div>
        </div>
        @endcan

    </div>
</x-app-layout>
