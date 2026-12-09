<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-2.5 sm:gap-4 w-full">
            <div class="flex items-center space-x-2 sm:space-x-3 min-w-0">
                <a href="{{ route('dashboard') }}"
                   class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200/80 flex items-center justify-center text-slate-700 transition shrink-0 cursor-pointer"
                   title="Kembali ke Beranda">
                    <i class="fa-solid fa-arrow-left text-xs text-slate-600"></i>
                </a>
                <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-amber-50 border border-amber-200/80 flex items-center justify-center text-amber-700 shrink-0">
                    <i class="fa-solid fa-clipboard-check text-sm"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="font-semibold text-sm sm:text-lg text-[#0a2342] tracking-tight leading-tight truncate">
                        Cycle Count (Stok Opname)
                    </h2>
                    <p class="text-[11px] text-slate-500 hidden sm:block truncate">
                        Jadwal penghitungan fisik stok per zona dan rekonsiliasi saldo gudang
                    </p>
                </div>
            </div>

            <div class="flex items-center shrink-0 ml-auto">
                @can('cycle-count.create')
                <a href="{{ route('cycle-counts.create') }}"
                   class="px-3 py-1.5 bg-[#0a2342] hover:bg-slate-800 text-white font-medium text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer whitespace-nowrap">
                    <i class="fa-solid fa-plus text-amber-300 text-[11px]"></i>
                    <span>Jadwalkan Opname</span>
                </a>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 space-y-5">

        @php
            $baseQuery = array_filter([
                'search' => request('search'),
                'zone' => $zoneFilter !== 'all' ? $zoneFilter : null,
            ]);
        @endphp

        {{-- 4 Kartu Indikator KPI Interaktif (Gaya Cetak Label QR) --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            {{-- Kartu 1: Sedang Dihitung --}}
            <a href="{{ route('cycle-counts.index', ['status' => 'in_progress'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $statusFilter === 'in_progress' ? 'border-amber-400 ring-2 ring-amber-400/30 bg-amber-50/20' : 'border-slate-200 hover:border-amber-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-amber-700 truncate">Sedang Dihitung</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['in_progress_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Lembar hitung fisik berjalan</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $statusFilter === 'in_progress' ? 'bg-amber-500 text-slate-950 shadow-sm' : 'bg-amber-100 text-amber-700' }}">
                        <i class="fa-solid fa-list-check text-xl"></i>
                    </div>
                </div>
                @if ($statusFilter === 'in_progress')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-amber-500"></div>
                @endif
            </a>

            {{-- Kartu 2: Review Supervisor --}}
            <a href="{{ route('cycle-counts.index', ['status' => 'pending_review'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $statusFilter === 'pending_review' ? 'border-blue-400 ring-2 ring-blue-400/30 bg-blue-50/20' : 'border-slate-200 hover:border-blue-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-blue-700 truncate">Review Supervisor</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['pending_review_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Menunggu persetujuan rekonsiliasi</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $statusFilter === 'pending_review' ? 'bg-blue-600 text-white shadow-sm' : 'bg-blue-100 text-blue-700' }}">
                        <i class="fa-solid fa-clipboard-user text-xl"></i>
                    </div>
                </div>
                @if ($statusFilter === 'pending_review')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-blue-500"></div>
                @endif
            </a>

            {{-- Kartu 3: Selesai Rekonsiliasi --}}
            <a href="{{ route('cycle-counts.index', ['status' => 'reconciled'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $statusFilter === 'reconciled' ? 'border-emerald-400 ring-2 ring-emerald-400/30 bg-emerald-50/20' : 'border-slate-200 hover:border-emerald-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-emerald-700 truncate">Selesai Rekonsiliasi</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['reconciled_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Saldo sistem tersinkron fisik</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $statusFilter === 'reconciled' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-emerald-100 text-emerald-700' }}">
                        <i class="fa-solid fa-circle-check text-xl"></i>
                    </div>
                </div>
                @if ($statusFilter === 'reconciled')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-emerald-500"></div>
                @endif
            </a>

            {{-- Kartu 4: Total Opname --}}
            <a href="{{ route('cycle-counts.index', ['status' => 'all'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $statusFilter === 'all' ? 'border-cyan-500 ring-2 ring-cyan-500/30 bg-cyan-50/20' : 'border-slate-200 hover:border-cyan-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-cyan-800 truncate">Total Opname</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['total_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Semua riwayat jadwal cycle count</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $statusFilter === 'all' ? 'bg-cyan-700 text-white shadow-sm' : 'bg-cyan-100 text-cyan-800' }}">
                        <i class="fa-solid fa-clipboard-check text-xl"></i>
                    </div>
                </div>
                @if ($statusFilter === 'all')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-cyan-600"></div>
                @endif
            </a>
        </div>

        {{-- Centered Floating Control Dock (Gaya Cetak Label QR) --}}
        <div class="flex justify-center w-full my-1">
            <div class="inline-flex flex-col lg:flex-row items-center gap-2 p-1.5 lg:p-2 bg-white/95 backdrop-blur-md rounded-2xl lg:rounded-full border border-slate-200/90 shadow-xs hover:shadow-md transition-all duration-200 w-full lg:w-auto max-w-full">

                {{-- 1. Segmented Status Tabs --}}
                <div class="flex items-center gap-1 overflow-x-auto no-scrollbar w-full lg:w-auto p-0.5 justify-start sm:justify-center">
                    <a href="{{ route('cycle-counts.index', ['status' => 'in_progress'] + $baseQuery) }}"
                       class="px-3 py-1.5 rounded-xl lg:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'in_progress' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-list-check {{ $statusFilter === 'in_progress' ? 'text-amber-400' : 'text-amber-500' }} text-[11px]"></i>
                        <span>Sedang Dihitung</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'in_progress' ? 'bg-amber-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $summary['in_progress_count'] }}
                        </span>
                    </a>

                    <a href="{{ route('cycle-counts.index', ['status' => 'pending_review'] + $baseQuery) }}"
                       class="px-3 py-1.5 rounded-xl lg:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'pending_review' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-clipboard-user {{ $statusFilter === 'pending_review' ? 'text-blue-400' : 'text-blue-500' }} text-[11px]"></i>
                        <span>Review SPV</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'pending_review' ? 'bg-blue-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $summary['pending_review_count'] }}
                        </span>
                    </a>

                    <a href="{{ route('cycle-counts.index', ['status' => 'reconciled'] + $baseQuery) }}"
                       class="px-3 py-1.5 rounded-xl lg:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'reconciled' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-circle-check {{ $statusFilter === 'reconciled' ? 'text-emerald-400' : 'text-emerald-500' }} text-[11px]"></i>
                        <span>Selesai</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'reconciled' ? 'bg-emerald-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $summary['reconciled_count'] }}
                        </span>
                    </a>

                    <a href="{{ route('cycle-counts.index', ['status' => 'all'] + $baseQuery) }}"
                       class="px-3 py-1.5 rounded-xl lg:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'all' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-layer-group {{ $statusFilter === 'all' ? 'text-cyan-400' : 'text-slate-400' }} text-[11px]"></i>
                        <span>Semua Jadwal</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'all' ? 'bg-cyan-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $summary['total_count'] }}
                        </span>
                    </a>
                </div>

                {{-- 2. Subtle Divider (Desktop Only) --}}
                <div class="hidden lg:block w-px h-6 bg-slate-200/90 mx-0.5"></div>

                {{-- 3. Integrated Live Filter & Search Capsule --}}
                <form method="GET" action="{{ route('cycle-counts.index') }}" data-live-filter data-live-target="#cycle-counts-results" class="w-full lg:w-auto flex flex-col sm:flex-row items-center gap-1.5">
                    <input type="hidden" name="status" value="{{ $statusFilter }}" data-default-value="{{ $statusFilter }}">

                    <select name="zone"
                            class="w-full sm:w-40 py-1.5 px-3 text-xs rounded-xl lg:rounded-full border border-slate-200 bg-slate-50/80 hover:bg-slate-100/60 focus:bg-white focus:outline-hidden focus:border-[#0a2342] focus:ring-1 focus:ring-[#0a2342] text-slate-700 font-semibold transition cursor-pointer">
                        <option value="all" {{ $zoneFilter === 'all' ? 'selected' : '' }}>Semua Zona</option>
                        @foreach ($zones as $code => $label)
                            <option value="{{ $code }}" {{ (string) $zoneFilter === (string) $code ? 'selected' : '' }}>Zona {{ $code }}</option>
                        @endforeach
                    </select>

                    <div class="relative w-full sm:w-60">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <i class="fa-solid fa-magnifying-glass text-xs"></i>
                        </div>
                        <input type="text"
                               name="search"
                               value="{{ request('search') }}"
                               placeholder="Cari no. opname, zona, catatan..."
                               class="w-full pl-8 pr-8 py-1.5 text-xs rounded-xl lg:rounded-full border border-slate-200 bg-slate-50/80 hover:bg-slate-100/60 focus:bg-white focus:outline-hidden focus:border-[#0a2342] focus:ring-1 focus:ring-[#0a2342] transition">
                        <span data-live-spinner class="hidden absolute inset-y-0 right-7 flex items-center text-amber-600 pointer-events-none">
                            <i class="fa-solid fa-spinner fa-spin text-xs"></i>
                        </span>
                        <button type="button"
                                data-live-clear="input[name='search']"
                                class="{{ request('search') ? '' : 'hidden' }} absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-rose-600 cursor-pointer"
                                title="Hapus Pencarian">
                            <i class="fa-solid fa-xmark text-xs"></i>
                        </button>
                    </div>
                </form>

            </div>
        </div>

        {{-- List Data Cycle Count --}}
        <div id="cycle-counts-results">
        @fragment('results')
        <x-pagination-bar :paginator="$cycleCounts" position="top" />

        {{-- Desktop Table --}}
        <div class="hidden md:block bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">
                            <th class="py-2.5 px-3 w-36">No. Dokumen &amp; Tanggal</th>
                            <th class="py-2.5 px-3 w-36">Zona Sasaran</th>
                            <th class="py-2.5 px-3">Catatan Operasional</th>
                            <th class="py-2.5 px-3 text-center w-32">Item Dihitung</th>
                            <th class="py-2.5 px-3 w-48">Status &amp; Petugas</th>
                            <th class="py-2.5 px-3 text-right w-32">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse ($cycleCounts as $cc)
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    <span class="font-mono font-semibold text-slate-900 block">{{ $cc->count_number }}</span>
                                    <span class="text-[10px] text-slate-400">{{ $cc->count_date?->format('d M Y') ?? '-' }}</span>
                                </td>

                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    <span class="inline-flex items-center font-semibold text-[11px] px-2.5 py-0.5 rounded-md bg-amber-50 text-amber-900 border border-amber-200 font-mono">
                                        ZONA {{ $cc->zone_target }}
                                    </span>
                                </td>

                                <td class="py-2.5 px-3 max-w-xs">
                                    <p class="text-slate-700 line-clamp-1 leading-snug">{{ $cc->notes ?: 'Opname berkala rak gudang HPK' }}</p>
                                </td>

                                <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                    <span class="font-semibold text-slate-900">{{ $cc->items->count() }} Part</span>
                                </td>

                                <td class="py-2.5 px-3">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium border {{ $cc->status_badge['class'] }}">
                                        {{ $cc->status_badge['label'] }}
                                    </span>
                                    <span class="text-[10px] text-slate-400 block mt-0.5 truncate">Oleh: {{ $cc->conductedBy?->name ?? 'User Dihapus' }}</span>
                                </td>

                                <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                    <a href="{{ route('cycle-counts.show', $cc) }}"
                                       class="px-2.5 py-1 bg-slate-100 hover:bg-amber-50 hover:text-amber-800 text-slate-700 text-[11px] font-medium rounded-lg transition inline-flex items-center space-x-1">
                                        <span>Lembar Hitung</span>
                                        <i class="fa-solid fa-chevron-right text-[9px]"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-0">
                                    <x-empty-state
                                        icon="fa-solid fa-clipboard-check"
                                        title="Belum ada jadwal cycle count"
                                        description="Jadwalkan stok opname berkala per zona gudang untuk mencocokkan saldo sistem dengan kondisi fisik."
                                    />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Mobile Card List --}}
        <div class="block md:hidden space-y-2.5">
            @forelse ($cycleCounts as $cc)
                <div class="bg-white rounded-xl p-3 border border-slate-200/80 shadow-2xs space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <span class="font-mono font-semibold text-slate-900 text-xs block truncate">{{ $cc->count_number }}</span>
                            <span class="text-[10px] text-slate-400">{{ $cc->count_date?->format('d M Y') ?? '-' }}</span>
                        </div>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[9px] font-medium border shrink-0 {{ $cc->status_badge['class'] }}">
                            {{ $cc->status_badge['label'] }}
                        </span>
                    </div>

                    <div class="p-2.5 bg-slate-50 rounded-lg border border-slate-100 flex items-center justify-between gap-2">
                        <div>
                            <span class="text-[10px] text-slate-400 block uppercase font-semibold">Zona Sasaran</span>
                            <span class="inline-flex items-center font-semibold text-[11px] px-2 py-0.5 rounded-md bg-amber-50 text-amber-900 border border-amber-200 font-mono mt-0.5">
                                ZONA {{ $cc->zone_target }}
                            </span>
                        </div>
                        <div class="text-right">
                            <span class="text-[10px] text-slate-400 block uppercase font-semibold">Item Dihitung</span>
                            <span class="font-semibold text-slate-900 text-xs block mt-0.5">{{ $cc->items->count() }} Part</span>
                        </div>
                    </div>

                    <p class="text-xs text-slate-600 line-clamp-2">{{ $cc->notes ?: 'Opname berkala rak gudang HPK' }}</p>

                    <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                        <span class="text-[10px] text-slate-400 truncate pr-2">Oleh: {{ $cc->conductedBy?->name ?? 'User Dihapus' }}</span>
                        <a href="{{ route('cycle-counts.show', $cc) }}"
                           class="px-2.5 py-1 bg-slate-100 hover:bg-amber-50 hover:text-amber-800 text-slate-700 font-medium text-[11px] rounded-lg transition shrink-0">
                            Lembar Hitung &rarr;
                        </a>
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-xl border border-slate-200/80">
                    <x-empty-state
                        icon="fa-solid fa-clipboard-check"
                        title="Belum ada jadwal cycle count"
                        description="Jadwalkan stok opname berkala per zona gudang."
                        class="py-8"
                    />
                </div>
            @endforelse
        </div>

        <x-pagination-bar :paginator="$cycleCounts" position="bottom" />
        @endfragment
        </div>

    </div>
</x-app-layout>
