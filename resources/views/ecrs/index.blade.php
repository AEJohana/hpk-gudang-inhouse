<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-2.5 sm:gap-4 w-full">
            <div class="flex items-center space-x-2 sm:space-x-3 min-w-0">
                <a href="{{ route('dashboard') }}"
                   class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200/80 flex items-center justify-center text-slate-700 transition shrink-0 cursor-pointer"
                   title="Kembali ke Beranda">
                    <i class="fa-solid fa-arrow-left text-xs text-slate-600"></i>
                </a>
                <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-purple-50 border border-purple-200/80 flex items-center justify-center text-purple-700 shrink-0">
                    <i class="fa-solid fa-file-pen text-sm"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="font-semibold text-sm sm:text-lg text-[#0a2342] tracking-tight leading-tight truncate">
                        ECR Revisi Part
                    </h2>
                    <p class="text-[11px] text-slate-500 hidden sm:block truncate">
                        Pengajuan &amp; persetujuan perubahan spesifikasi komponen karoseri
                    </p>
                </div>
            </div>

            <div class="flex items-center shrink-0 ml-auto">
                @can('ecr.create')
                <a href="{{ route('ecrs.create') }}"
                   class="px-3 py-1.5 bg-[#0a2342] hover:bg-slate-800 text-white font-medium text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer whitespace-nowrap">
                    <i class="fa-solid fa-plus text-purple-300 text-[11px]"></i>
                    <span>Ajukan ECR</span>
                </a>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 space-y-5">

        @php
            $baseQuery = array_filter([
                'search' => request('search'),
                'revision_type' => $revisionTypeFilter !== 'all' ? $revisionTypeFilter : null,
            ]);
            $isPendingActive = in_array($statusFilter, ['pending', 'submitted'], true);
        @endphp

        {{-- 4 Kartu Indikator KPI Interaktif (Gaya Cetak Label QR) --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            {{-- Kartu 1: Menunggu Persetujuan --}}
            <a href="{{ route('ecrs.index', ['status' => 'pending'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $isPendingActive ? 'border-amber-400 ring-2 ring-amber-400/30 bg-amber-50/20' : 'border-slate-200 hover:border-amber-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-amber-700 truncate">Menunggu Review</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['pending_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Menunggu persetujuan revisi part</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $isPendingActive ? 'bg-amber-500 text-slate-950 shadow-sm' : 'bg-amber-100 text-amber-700' }}">
                        <i class="fa-solid fa-clock text-xl"></i>
                    </div>
                </div>
                @if ($isPendingActive)
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-amber-500"></div>
                @endif
            </a>

            {{-- Kartu 2: Disetujui --}}
            <a href="{{ route('ecrs.index', ['status' => 'approved'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $statusFilter === 'approved' ? 'border-emerald-400 ring-2 ring-emerald-400/30 bg-emerald-50/20' : 'border-slate-200 hover:border-emerald-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-emerald-700 truncate">Disetujui</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['approved_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Revisi part resmi disetujui</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $statusFilter === 'approved' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-emerald-100 text-emerald-700' }}">
                        <i class="fa-solid fa-circle-check text-xl"></i>
                    </div>
                </div>
                @if ($statusFilter === 'approved')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-emerald-500"></div>
                @endif
            </a>

            {{-- Kartu 3: Ditolak --}}
            <a href="{{ route('ecrs.index', ['status' => 'rejected'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $statusFilter === 'rejected' ? 'border-rose-400 ring-2 ring-rose-400/30 bg-rose-50/20' : 'border-slate-200 hover:border-rose-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-rose-700 truncate">Ditolak</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['rejected_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Pengajuan revisi tidak disetujui</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $statusFilter === 'rejected' ? 'bg-rose-600 text-white shadow-sm' : 'bg-rose-100 text-rose-700' }}">
                        <i class="fa-solid fa-circle-xmark text-xl"></i>
                    </div>
                </div>
                @if ($statusFilter === 'rejected')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-rose-500"></div>
                @endif
            </a>

            {{-- Kartu 4: Total ECR --}}
            <a href="{{ route('ecrs.index', ['status' => 'all'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $statusFilter === 'all' ? 'border-purple-500 ring-2 ring-purple-500/30 bg-purple-50/20' : 'border-slate-200 hover:border-purple-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-purple-800 truncate">Total ECR</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['total_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Semua riwayat dokumen ECR</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $statusFilter === 'all' ? 'bg-purple-700 text-white shadow-sm' : 'bg-purple-100 text-purple-800' }}">
                        <i class="fa-solid fa-file-pen text-xl"></i>
                    </div>
                </div>
                @if ($statusFilter === 'all')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-purple-600"></div>
                @endif
            </a>
        </div>

        {{-- Centered Floating Control Dock (Gaya Cetak Label QR) --}}
        <div class="flex justify-center w-full my-1">
            <div class="inline-flex flex-col lg:flex-row items-center gap-2 p-1.5 lg:p-2 bg-white/95 backdrop-blur-md rounded-2xl lg:rounded-full border border-slate-200/90 shadow-xs hover:shadow-md transition-all duration-200 w-full lg:w-auto max-w-full">

                {{-- 1. Segmented Status Tabs --}}
                <div class="flex items-center gap-1 overflow-x-auto no-scrollbar w-full lg:w-auto p-0.5 justify-start sm:justify-center">
                    <a href="{{ route('ecrs.index', ['status' => 'pending'] + $baseQuery) }}"
                       class="px-3 py-1.5 rounded-xl lg:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $isPendingActive ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-clock {{ $isPendingActive ? 'text-amber-400' : 'text-amber-500' }} text-[11px]"></i>
                        <span>Menunggu Review</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $isPendingActive ? 'bg-amber-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $summary['pending_count'] }}
                        </span>
                    </a>

                    <a href="{{ route('ecrs.index', ['status' => 'approved'] + $baseQuery) }}"
                       class="px-3 py-1.5 rounded-xl lg:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'approved' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-circle-check {{ $statusFilter === 'approved' ? 'text-emerald-400' : 'text-emerald-500' }} text-[11px]"></i>
                        <span>Disetujui</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'approved' ? 'bg-emerald-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $summary['approved_count'] }}
                        </span>
                    </a>

                    <a href="{{ route('ecrs.index', ['status' => 'rejected'] + $baseQuery) }}"
                       class="px-3 py-1.5 rounded-xl lg:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'rejected' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-circle-xmark {{ $statusFilter === 'rejected' ? 'text-rose-400' : 'text-rose-500' }} text-[11px]"></i>
                        <span>Ditolak</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'rejected' ? 'bg-rose-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $summary['rejected_count'] }}
                        </span>
                    </a>

                    <a href="{{ route('ecrs.index', ['status' => 'all'] + $baseQuery) }}"
                       class="px-3 py-1.5 rounded-xl lg:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'all' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-layer-group {{ $statusFilter === 'all' ? 'text-purple-400' : 'text-slate-400' }} text-[11px]"></i>
                        <span>Semua ECR</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'all' ? 'bg-purple-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">
                            {{ $summary['total_count'] }}
                        </span>
                    </a>
                </div>

                {{-- 2. Subtle Divider (Desktop Only) --}}
                <div class="hidden lg:block w-px h-6 bg-slate-200/90 mx-0.5"></div>

                {{-- 3. Integrated Live Filter & Search Capsule --}}
                <form method="GET" action="{{ route('ecrs.index') }}" data-live-filter data-live-target="#ecr-results" class="w-full lg:w-auto flex flex-col sm:flex-row items-center gap-1.5">
                    <input type="hidden" name="status" value="{{ $statusFilter }}" data-default-value="{{ $statusFilter }}">

                    <select name="revision_type"
                            class="w-full sm:w-44 py-1.5 px-3 text-xs rounded-xl lg:rounded-full border border-slate-200 bg-slate-50/80 hover:bg-slate-100/60 focus:bg-white focus:outline-hidden focus:border-[#0a2342] focus:ring-1 focus:ring-[#0a2342] text-slate-700 font-semibold transition cursor-pointer">
                        <option value="all" {{ $revisionTypeFilter === 'all' ? 'selected' : '' }}>Semua Jenis</option>
                        <option value="spec_change" {{ $revisionTypeFilter === 'spec_change' ? 'selected' : '' }}>Nama / Dimensi / CAD</option>
                        <option value="part_replacement" {{ $revisionTypeFilter === 'part_replacement' ? 'selected' : '' }}>Ganti Part</option>
                        <option value="discontinue" {{ $revisionTypeFilter === 'discontinue' ? 'selected' : '' }}>Discontinue</option>
                    </select>

                    <div class="relative w-full sm:w-64">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <i class="fa-solid fa-magnifying-glass text-xs"></i>
                        </div>
                        <input type="text"
                               name="search"
                               value="{{ request('search') }}"
                               placeholder="Cari no. ECR, judul, part..."
                               class="w-full pl-8 pr-8 py-1.5 text-xs rounded-xl lg:rounded-full border border-slate-200 bg-slate-50/80 hover:bg-slate-100/60 focus:bg-white focus:outline-hidden focus:border-[#0a2342] focus:ring-1 focus:ring-[#0a2342] transition">
                        <span data-live-spinner class="hidden absolute inset-y-0 right-7 flex items-center text-purple-700 pointer-events-none">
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

        {{-- List Data ECR --}}
        <div id="ecr-results">
        @fragment('results')
        <x-pagination-bar :paginator="$ecrs" position="top" />

        {{-- Desktop Table --}}
        <div class="hidden md:block bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">
                            <th class="py-2.5 px-3 w-36">No. ECR &amp; Tanggal</th>
                            <th class="py-2.5 px-3">Komponen Terkait</th>
                            <th class="py-2.5 px-3">Judul &amp; Jenis Revisi</th>
                            <th class="py-2.5 px-3 w-40">Kebijakan Stok Lama</th>
                            <th class="py-2.5 px-3 w-48">Status &amp; Pengaju</th>
                            <th class="py-2.5 px-3 text-right w-28">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse ($ecrs as $ecr)
                            @php
                                $stockPolicyLabel = match($ecr->stock_policy) {
                                    'run_out' => 'Habiskan Stok Lama',
                                    'immediate_scrap' => 'Langsung Scrap',
                                    'rework' => 'Rework Workshop',
                                    default => ucfirst((string) $ecr->stock_policy),
                                };
                                $stockPolicyClass = match($ecr->stock_policy) {
                                    'run_out' => 'bg-slate-100 text-slate-700 border-slate-200',
                                    'immediate_scrap' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    'rework' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                    default => 'bg-slate-100 text-slate-700 border-slate-200',
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-mono font-semibold text-purple-900">{{ $ecr->ecr_number }}</span>
                                        @if ($ecr->revision_code)
                                            <span class="font-mono text-[9px] font-bold px-1.5 py-0.5 rounded bg-purple-100 text-purple-800">{{ $ecr->revision_code }}</span>
                                        @endif
                                    </div>
                                    <span class="text-[10px] text-slate-400 block">{{ $ecr->created_at?->format('d M Y') ?? '-' }}</span>
                                </td>

                                <td class="py-2.5 px-3">
                                    <div class="flex items-center space-x-2.5 min-w-0">
                                        <img src="{{ $ecr->component?->image_url ?? asset('images/logo_hpk.webp') }}"
                                             alt="{{ $ecr->component?->name ?? 'Komponen' }}"
                                             class="w-9 h-9 rounded-lg object-cover border border-slate-200 bg-white shrink-0">
                                        <div class="min-w-0">
                                            <span class="font-mono font-semibold text-slate-800 block text-[11px] truncate">{{ $ecr->component?->part_number ?? '-' }}</span>
                                            <span class="text-[11px] text-slate-500 truncate max-w-[200px] block">{{ $ecr->component?->name ?? 'Komponen Dihapus' }}</span>
                                        </div>
                                    </div>
                                </td>

                                <td class="py-2.5 px-3 max-w-sm">
                                    <a href="{{ route('ecrs.show', $ecr) }}" class="font-medium text-slate-900 hover:text-purple-700 block line-clamp-1 transition leading-snug">
                                        {{ $ecr->title }}
                                    </a>
                                    <span class="text-[10px] text-purple-700 font-medium block mt-0.5">
                                        {{ $ecr->revision_type_label }}
                                    </span>
                                </td>

                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-medium border {{ $stockPolicyClass }}">
                                        {{ $stockPolicyLabel }}
                                    </span>
                                </td>

                                <td class="py-2.5 px-3">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium border {{ $ecr->status_badge['class'] }}">
                                        {{ $ecr->status_badge['label'] }}
                                    </span>
                                    <span class="text-[10px] text-slate-400 block mt-0.5 truncate">Oleh: {{ $ecr->requestedBy?->name ?? 'User Dihapus' }}</span>
                                </td>

                                <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                    <a href="{{ route('ecrs.show', $ecr) }}"
                                       class="px-2.5 py-1 bg-slate-100 hover:bg-purple-50 hover:text-purple-700 text-slate-700 text-[11px] font-medium rounded-lg transition inline-flex items-center space-x-1">
                                        <span>{{ $ecr->status === 'submitted' ? 'Review' : 'Detail' }}</span>
                                        <i class="fa-solid fa-chevron-right text-[9px]"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-0">
                                    <x-empty-state
                                        icon="fa-solid fa-file-pen"
                                        title="Belum ada dokumen ECR"
                                        description="Ajukan Engineering Change Request untuk mencatat revisi spesifikasi, pergantian part, atau penghentian komponen."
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
            @forelse ($ecrs as $ecr)
                @php
                    $stockPolicyShort = match($ecr->stock_policy) {
                        'run_out' => 'Habiskan Stok',
                        'immediate_scrap' => 'Scrap',
                        'rework' => 'Rework',
                        default => $ecr->stock_policy,
                    };
                @endphp
                <div class="bg-white rounded-xl p-3 border border-slate-200/80 shadow-2xs space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <span class="font-mono font-semibold text-purple-900 text-xs block truncate">{{ $ecr->ecr_number }}</span>
                            <span class="text-[10px] text-slate-400">{{ $ecr->created_at?->format('d M Y') ?? '-' }}</span>
                        </div>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[9px] font-medium border shrink-0 {{ $ecr->status_badge['class'] }}">
                            {{ $ecr->status_badge['label'] }}
                        </span>
                    </div>

                    <div class="flex items-center space-x-2.5 p-2 bg-slate-50 rounded-lg border border-slate-100">
                        <img src="{{ $ecr->component?->image_url ?? asset('images/logo_hpk.webp') }}"
                             alt="{{ $ecr->component?->name ?? 'Komponen' }}"
                             class="w-9 h-9 rounded-lg object-cover border border-slate-200 bg-white shrink-0">
                        <div class="min-w-0 flex-1">
                            <span class="font-mono font-semibold text-slate-800 text-[11px] block truncate">{{ $ecr->component?->part_number ?? '-' }}</span>
                            <span class="text-xs text-slate-600 line-clamp-1">{{ $ecr->component?->name ?? 'Komponen Dihapus' }}</span>
                        </div>
                    </div>

                    <div>
                        <a href="{{ route('ecrs.show', $ecr) }}" class="font-medium text-slate-900 text-xs block hover:text-purple-700 leading-snug">
                            {{ $ecr->title }}
                        </a>
                        <p class="text-[10px] text-slate-500 mt-0.5">
                            <span class="text-purple-700 font-medium">{{ $ecr->revision_type_label }}</span>
                            &bull; Kebijakan: {{ $stockPolicyShort }}
                        </p>
                    </div>

                    <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                        <span class="text-[10px] text-slate-400 truncate pr-2">Oleh: {{ $ecr->requestedBy?->name ?? 'User Dihapus' }}</span>
                        <a href="{{ route('ecrs.show', $ecr) }}"
                           class="px-2.5 py-1 bg-slate-100 hover:bg-purple-50 hover:text-purple-700 text-slate-700 font-medium text-[11px] rounded-lg transition shrink-0">
                            {{ $ecr->status === 'submitted' ? 'Review' : 'Detail' }} &rarr;
                        </a>
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-xl border border-slate-200/80">
                    <x-empty-state
                        icon="fa-solid fa-file-pen"
                        title="Belum ada dokumen ECR"
                        description="Ajukan revisi spesifikasi, pergantian part, atau penghentian komponen."
                        class="py-8"
                    />
                </div>
            @endforelse
        </div>

        <x-pagination-bar :paginator="$ecrs" position="bottom" />
        @endfragment
        </div>

    </div>
</x-app-layout>
