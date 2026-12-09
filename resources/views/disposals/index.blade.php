<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-2.5 sm:gap-4 w-full">
            <div class="flex items-center space-x-2 sm:space-x-3 min-w-0">
                <a href="{{ route('dashboard') }}"
                   class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200/80 flex items-center justify-center text-slate-700 transition shrink-0 cursor-pointer"
                   title="Kembali ke Beranda">
                    <i class="fa-solid fa-arrow-left text-xs text-slate-600"></i>
                </a>
                <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-rose-50 border border-rose-200/80 flex items-center justify-center text-rose-700 shrink-0">
                    <i class="fa-solid fa-trash-can text-sm"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="font-semibold text-sm sm:text-lg text-[#0a2342] tracking-tight leading-tight truncate">
                        Pengajuan Disposal
                    </h2>
                    <p class="text-[11px] text-slate-500 hidden sm:block truncate">
                        Pengajuan afkir material, scrap besi, komponen rusak, dan barang obsolete
                    </p>
                </div>
            </div>

            <div class="flex items-center shrink-0 ml-auto">
                @can('disposal.create')
                <a href="{{ route('disposals.create') }}"
                   class="px-3 py-1.5 bg-[#0a2342] hover:bg-slate-800 text-white font-medium text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer whitespace-nowrap">
                    <i class="fa-solid fa-plus text-rose-300 text-[11px]"></i>
                    <span>Ajukan Disposal</span>
                </a>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 space-y-5">

        @php
            $baseQuery = array_filter([
                'search' => request('search'),
                'type' => $typeFilter !== 'all' ? $typeFilter : null,
            ]);
            $isPendingActive = in_array($statusFilter, ['pending', 'submitted', 'approved_qc'], true);
        @endphp

        {{-- 4 Kartu Indikator KPI Interaktif (Gaya Cetak Label QR) --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            {{-- Kartu 1: Menunggu Persetujuan --}}
            <a href="{{ route('disposals.index', ['status' => 'pending'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $isPendingActive ? 'border-amber-400 ring-2 ring-amber-400/30 bg-amber-50/20' : 'border-slate-200 hover:border-amber-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-amber-700 truncate">Menunggu Persetujuan</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['pending_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Menunggu review &amp; approval</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $isPendingActive ? 'bg-amber-500 text-slate-950 shadow-sm' : 'bg-amber-100 text-amber-700' }}">
                        <i class="fa-solid fa-clock text-xl"></i>
                    </div>
                </div>
                @if ($isPendingActive)
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-amber-500"></div>
                @endif
            </a>

            {{-- Kartu 2: Telah Disetujui --}}
            <a href="{{ route('disposals.index', ['status' => 'approved_manager'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $statusFilter === 'approved_manager' ? 'border-blue-400 ring-2 ring-blue-400/30 bg-blue-50/20' : 'border-slate-200 hover:border-blue-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-blue-700 truncate">Telah Disetujui</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['approved_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Siap eksekusi pemotongan stok</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $statusFilter === 'approved_manager' ? 'bg-blue-600 text-white shadow-sm' : 'bg-blue-100 text-blue-700' }}">
                        <i class="fa-solid fa-thumbs-up text-xl"></i>
                    </div>
                </div>
                @if ($statusFilter === 'approved_manager')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-blue-500"></div>
                @endif
            </a>

            {{-- Kartu 3: Selesai --}}
            <a href="{{ route('disposals.index', ['status' => 'completed'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $statusFilter === 'completed' ? 'border-emerald-400 ring-2 ring-emerald-400/30 bg-emerald-50/20' : 'border-slate-200 hover:border-emerald-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-emerald-700 truncate">Selesai</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['completed_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Disposal tereksekusi &amp; stok terpotong</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $statusFilter === 'completed' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-emerald-100 text-emerald-700' }}">
                        <i class="fa-solid fa-check-double text-xl"></i>
                    </div>
                </div>
                @if ($statusFilter === 'completed')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-emerald-500"></div>
                @endif
            </a>

            {{-- Kartu 4: Total Disposal --}}
            <a href="{{ route('disposals.index', ['status' => 'all'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $statusFilter === 'all' ? 'border-rose-500 ring-2 ring-rose-500/30 bg-rose-50/20' : 'border-slate-200 hover:border-rose-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-rose-700 truncate">Total Disposal</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['total_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Semua riwayat pengajuan disposal</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $statusFilter === 'all' ? 'bg-rose-600 text-white shadow-sm' : 'bg-rose-100 text-rose-700' }}">
                        <i class="fa-solid fa-trash-can text-xl"></i>
                    </div>
                </div>
                @if ($statusFilter === 'all')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-rose-600"></div>
                @endif
            </a>
        </div>

        {{-- Centered Floating Control Dock (Gaya Cetak Label QR) --}}
        <div class="flex justify-center w-full my-1">
            <div class="inline-flex flex-col xl:flex-row items-center gap-2 p-1.5 xl:p-2 bg-white/95 backdrop-blur-md rounded-2xl xl:rounded-full border border-slate-200/90 shadow-xs hover:shadow-md transition-all duration-200 w-full xl:w-auto max-w-full">

                {{-- 1. Segmented Status Tabs --}}
                <div class="flex items-center gap-1 overflow-x-auto no-scrollbar w-full xl:w-auto p-0.5 justify-start sm:justify-center">
                    <a href="{{ route('disposals.index', ['status' => 'pending'] + $baseQuery) }}"
                       class="px-3 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $isPendingActive ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-clock {{ $isPendingActive ? 'text-amber-400' : 'text-amber-500' }} text-[11px]"></i>
                        <span>Menunggu</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $isPendingActive ? 'bg-amber-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $summary['pending_count'] }}
                        </span>
                    </a>

                    <a href="{{ route('disposals.index', ['status' => 'approved_manager'] + $baseQuery) }}"
                       class="px-3 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'approved_manager' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-thumbs-up {{ $statusFilter === 'approved_manager' ? 'text-blue-400' : 'text-blue-500' }} text-[11px]"></i>
                        <span>Disetujui</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'approved_manager' ? 'bg-blue-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $summary['approved_count'] }}
                        </span>
                    </a>

                    <a href="{{ route('disposals.index', ['status' => 'completed'] + $baseQuery) }}"
                       class="px-3 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'completed' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-check-double {{ $statusFilter === 'completed' ? 'text-emerald-400' : 'text-emerald-500' }} text-[11px]"></i>
                        <span>Selesai</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'completed' ? 'bg-emerald-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $summary['completed_count'] }}
                        </span>
                    </a>

                    <a href="{{ route('disposals.index', ['status' => 'rejected'] + $baseQuery) }}"
                       class="px-3 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'rejected' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-circle-xmark {{ $statusFilter === 'rejected' ? 'text-rose-400' : 'text-rose-500' }} text-[11px]"></i>
                        <span>Ditolak</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'rejected' ? 'bg-rose-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $summary['rejected_count'] }}
                        </span>
                    </a>

                    <a href="{{ route('disposals.index', ['status' => 'all'] + $baseQuery) }}"
                       class="px-3 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'all' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-layer-group {{ $statusFilter === 'all' ? 'text-rose-400' : 'text-slate-400' }} text-[11px]"></i>
                        <span>Semua</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'all' ? 'bg-rose-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $summary['total_count'] }}
                        </span>
                    </a>
                </div>

                {{-- 2. Subtle Divider (Desktop Only) --}}
                <div class="hidden xl:block w-px h-6 bg-slate-200/90 mx-0.5"></div>

                {{-- 3. Integrated Live Filter & Search Capsule --}}
                <form method="GET" action="{{ route('disposals.index') }}" data-live-filter data-live-target="#disposals-results" class="w-full xl:w-auto flex flex-col sm:flex-row items-center gap-1.5">
                    <input type="hidden" name="status" value="{{ $statusFilter }}" data-default-value="{{ $statusFilter }}">

                    <select name="type"
                            class="w-full sm:w-40 py-1.5 px-3 text-xs rounded-xl xl:rounded-full border border-slate-200 bg-slate-50/80 hover:bg-slate-100/60 focus:bg-white focus:outline-hidden focus:border-[#0a2342] focus:ring-1 focus:ring-[#0a2342] text-slate-700 font-semibold transition cursor-pointer">
                        <option value="all" {{ $typeFilter === 'all' ? 'selected' : '' }}>Semua Kategori</option>
                        <option value="scrap_iron" {{ $typeFilter === 'scrap_iron' ? 'selected' : '' }}>Scrap Besi</option>
                        <option value="damaged_part" {{ $typeFilter === 'damaged_part' ? 'selected' : '' }}>Komponen Rusak</option>
                        <option value="expired_chemical" {{ $typeFilter === 'expired_chemical' ? 'selected' : '' }}>Chemical Expired</option>
                        <option value="obsolete" {{ $typeFilter === 'obsolete' ? 'selected' : '' }}>Obsolete (ECR)</option>
                    </select>

                    <div class="relative w-full sm:w-56">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <i class="fa-solid fa-magnifying-glass text-xs"></i>
                        </div>
                        <input type="text"
                               name="search"
                               value="{{ request('search') }}"
                               placeholder="Cari no. disposal, alasan, part..."
                               class="w-full pl-8 pr-8 py-1.5 text-xs rounded-xl xl:rounded-full border border-slate-200 bg-slate-50/80 hover:bg-slate-100/60 focus:bg-white focus:outline-hidden focus:border-[#0a2342] focus:ring-1 focus:ring-[#0a2342] transition">
                        <span data-live-spinner class="hidden absolute inset-y-0 right-7 flex items-center text-rose-700 pointer-events-none">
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

        {{-- List Data Pengajuan Disposal --}}
        <div id="disposals-results">
        @fragment('results')
        <x-pagination-bar :paginator="$disposals" position="top" />

        {{-- Desktop Table --}}
        <div class="hidden md:block bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">
                            <th class="py-2.5 px-3 w-36">No. Disposal &amp; Tanggal</th>
                            <th class="py-2.5 px-3 w-52">Kategori Scrap</th>
                            <th class="py-2.5 px-3">Alasan Pemusnahan</th>
                            <th class="py-2.5 px-3 text-center w-36">Estimasi Berat</th>
                            <th class="py-2.5 px-3 w-48">Status &amp; Pengaju</th>
                            <th class="py-2.5 px-3 text-right w-28">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse ($disposals as $dsp)
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    <span class="font-mono font-semibold text-rose-900 block">{{ $dsp->disposal_number }}</span>
                                    <span class="text-[10px] text-slate-400">{{ $dsp->created_at?->format('d M Y') ?? '-' }}</span>
                                </td>

                                <td class="py-2.5 px-3">
                                    <span class="font-medium text-slate-800 block leading-snug">{{ $dsp->disposal_type_label }}</span>
                                    <span class="text-[10px] text-slate-400">{{ $dsp->items->count() }} Jenis Item</span>
                                </td>

                                <td class="py-2.5 px-3 max-w-xs">
                                    <p class="text-slate-700 line-clamp-1 leading-snug">{{ $dsp->reason }}</p>
                                </td>

                                <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                    <span class="font-semibold text-slate-900 block">{{ number_format((float) $dsp->estimated_weight_kg, 1) }} Kg</span>
                                    @if ((float) $dsp->estimated_salvage_value > 0)
                                        <span class="text-[10px] text-emerald-600 font-medium">Rp {{ number_format((float) $dsp->estimated_salvage_value, 0, ',', '.') }}</span>
                                    @endif
                                </td>

                                <td class="py-2.5 px-3">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium border {{ $dsp->status_badge['class'] }}">
                                        {{ $dsp->status_badge['label'] }}
                                    </span>
                                    <span class="text-[10px] text-slate-400 block mt-0.5 truncate">Oleh: {{ $dsp->requestedBy?->name ?? 'User Dihapus' }}</span>
                                </td>

                                <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                    <a href="{{ route('disposals.show', $dsp) }}"
                                       class="px-2.5 py-1 bg-slate-100 hover:bg-rose-50 hover:text-rose-700 text-slate-700 text-[11px] font-medium rounded-lg transition inline-flex items-center space-x-1">
                                        <span>Rincian</span>
                                        <i class="fa-solid fa-chevron-right text-[9px]"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-0">
                                    <x-empty-state
                                        icon="fa-solid fa-trash-can"
                                        title="Belum ada pengajuan disposal"
                                        description="Catat pengajuan afkir material, scrap besi, atau komponen obsolete secara terverifikasi."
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
            @forelse ($disposals as $dsp)
                <div class="bg-white rounded-xl p-3 border border-slate-200/80 shadow-2xs space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <span class="font-mono font-semibold text-rose-900 text-xs block truncate">{{ $dsp->disposal_number }}</span>
                            <span class="text-[10px] text-slate-400">{{ $dsp->created_at?->format('d M Y') ?? '-' }}</span>
                        </div>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[9px] font-medium border shrink-0 {{ $dsp->status_badge['class'] }}">
                            {{ $dsp->status_badge['label'] }}
                        </span>
                    </div>

                    <div class="p-2.5 bg-slate-50 rounded-lg border border-slate-100 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <span class="font-medium text-slate-900 text-xs block truncate">{{ $dsp->disposal_type_label }}</span>
                            <span class="text-[10px] text-slate-500">{{ $dsp->items->count() }} Jenis Item</span>
                        </div>
                        <div class="text-right shrink-0">
                            <span class="font-semibold text-slate-900 text-xs block">{{ number_format((float) $dsp->estimated_weight_kg, 1) }} Kg</span>
                            @if ((float) $dsp->estimated_salvage_value > 0)
                                <span class="text-[10px] text-emerald-600 font-medium block">Rp {{ number_format((float) $dsp->estimated_salvage_value, 0, ',', '.') }}</span>
                            @endif
                        </div>
                    </div>

                    <p class="text-xs text-slate-600 line-clamp-2">{{ $dsp->reason }}</p>

                    <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                        <span class="text-[10px] text-slate-400 truncate pr-2">Oleh: {{ $dsp->requestedBy?->name ?? 'User Dihapus' }}</span>
                        <a href="{{ route('disposals.show', $dsp) }}"
                           class="px-2.5 py-1 bg-slate-100 hover:bg-rose-50 hover:text-rose-700 text-slate-700 font-medium text-[11px] rounded-lg transition shrink-0">
                            Rincian &rarr;
                        </a>
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-xl border border-slate-200/80">
                    <x-empty-state
                        icon="fa-solid fa-trash-can"
                        title="Belum ada pengajuan disposal"
                        description="Catat pengajuan afkir material, scrap besi, atau komponen obsolete."
                        class="py-8"
                    />
                </div>
            @endforelse
        </div>

        <x-pagination-bar :paginator="$disposals" position="bottom" />
        @endfragment
        </div>

    </div>
</x-app-layout>
