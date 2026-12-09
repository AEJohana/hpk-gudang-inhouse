<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-2.5 sm:gap-4 w-full">
            <div class="flex items-center space-x-2 sm:space-x-3 min-w-0">
                <a href="{{ route('dashboard') }}"
                   class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200/80 flex items-center justify-center text-slate-700 transition shrink-0 cursor-pointer"
                   title="Kembali ke Beranda">
                    <i class="fa-solid fa-arrow-left text-xs text-slate-600"></i>
                </a>
                <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-indigo-50 border border-indigo-200/80 flex items-center justify-center text-indigo-700 shrink-0">
                    <i class="fa-solid fa-wand-magic-sparkles text-sm"></i>
                </div>
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <h2 class="font-semibold text-sm sm:text-lg text-[#0a2342] tracking-tight leading-tight truncate">
                            Generator Komponen
                        </h2>
                        <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 border border-indigo-200 shrink-0">Demo</span>
                    </div>
                    <p class="text-[11px] text-slate-500 hidden sm:block truncate">
                        Pengajuan kode komponen baru, verifikasi &amp; eliminasi Engineering, approval Ka. Engineering, hingga registrasi Master
                    </p>
                </div>
            </div>

            <div class="flex items-center shrink-0 ml-auto">
                @can('generator-komponen.create')
                <a href="{{ route('component-generators.create') }}"
                   class="px-3 py-1.5 bg-[#0a2342] hover:bg-slate-800 text-white font-medium text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer whitespace-nowrap">
                    <i class="fa-solid fa-plus text-indigo-300 text-[11px]"></i>
                    <span>Ajukan Komponen</span>
                </a>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 space-y-5">

        @php
            $baseQuery = array_filter([
                'search' => request('search'),
            ]);
        @endphp

        {{-- 4 Kartu Indikator KPI Interaktif (Gaya Cetak Label QR) --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            {{-- Kartu 1: Cek Engineering --}}
            <a href="{{ route('component-generators.index', ['status' => 'submitted'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $statusFilter === 'submitted' ? 'border-amber-400 ring-2 ring-amber-400/30 bg-amber-50/20' : 'border-slate-200 hover:border-amber-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-amber-700 truncate">Cek Engineering</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['submitted_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Menunggu cek kode &amp; duplikat</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $statusFilter === 'submitted' ? 'bg-amber-500 text-slate-950 shadow-sm' : 'bg-amber-100 text-amber-700' }}">
                        <i class="fa-solid fa-magnifying-glass-chart text-xl"></i>
                    </div>
                </div>
                @if ($statusFilter === 'submitted')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-amber-500"></div>
                @endif
            </a>

            {{-- Kartu 2: Approval Ka. Engineering --}}
            <a href="{{ route('component-generators.index', ['status' => 'pending_head_approval'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $statusFilter === 'pending_head_approval' ? 'border-purple-400 ring-2 ring-purple-400/30 bg-purple-50/20' : 'border-slate-200 hover:border-purple-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-purple-700 truncate">Approval Ka. Eng</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['pending_head_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Menunggu persetujuan Kepala Eng</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $statusFilter === 'pending_head_approval' ? 'bg-purple-600 text-white shadow-sm' : 'bg-purple-100 text-purple-700' }}">
                        <i class="fa-solid fa-user-check text-xl"></i>
                    </div>
                </div>
                @if ($statusFilter === 'pending_head_approval')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-purple-500"></div>
                @endif
            </a>

            {{-- Kartu 3: Finalisasi Gudang --}}
            <a href="{{ route('component-generators.index', ['status' => 'approved_engineering'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $statusFilter === 'approved_engineering' ? 'border-blue-400 ring-2 ring-blue-400/30 bg-blue-50/20' : 'border-slate-200 hover:border-blue-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-blue-700 truncate">Finalisasi Gudang</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['approved_eng_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Input rak, safety stock, &amp; sahkan</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $statusFilter === 'approved_engineering' ? 'bg-blue-600 text-white shadow-sm' : 'bg-blue-100 text-blue-700' }}">
                        <i class="fa-solid fa-boxes-packing text-xl"></i>
                    </div>
                </div>
                @if ($statusFilter === 'approved_engineering')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-blue-500"></div>
                @endif
            </a>

            {{-- Kartu 4: Terdaftar Master --}}
            <a href="{{ route('component-generators.index', ['status' => 'completed'] + $baseQuery) }}"
               class="group relative overflow-hidden rounded-2xl p-5 bg-white border transition-all duration-200 shadow-xs hover:shadow-md {{ $statusFilter === 'completed' ? 'border-emerald-400 ring-2 ring-emerald-400/30 bg-emerald-50/20' : 'border-slate-200 hover:border-emerald-300' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-emerald-700 truncate">Terdaftar Master</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($summary['completed_count']) }}</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5 truncate">Batch selesai masuk katalog resmi</p>
                    </div>
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-110 {{ $statusFilter === 'completed' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-emerald-100 text-emerald-700' }}">
                        <i class="fa-solid fa-circle-check text-xl"></i>
                    </div>
                </div>
                @if ($statusFilter === 'completed')
                    <div class="absolute bottom-0 left-0 right-0 h-1 bg-emerald-500"></div>
                @endif
            </a>
        </div>

        {{-- Centered Floating Control Dock --}}
        <div class="flex justify-center w-full my-1">
            <div class="inline-flex flex-col xl:flex-row items-center gap-2 p-1.5 xl:p-2 bg-white/95 backdrop-blur-md rounded-2xl xl:rounded-full border border-slate-200/90 shadow-xs hover:shadow-md transition-all duration-200 w-full xl:w-auto max-w-full">

                <div class="flex items-center gap-1 overflow-x-auto no-scrollbar w-full xl:w-auto p-0.5 justify-start sm:justify-center">
                    <a href="{{ route('component-generators.index', ['status' => 'submitted'] + $baseQuery) }}"
                       class="px-2.5 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'submitted' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-magnifying-glass-chart {{ $statusFilter === 'submitted' ? 'text-amber-400' : 'text-amber-500' }} text-[11px]"></i>
                        <span>Cek Eng</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'submitted' ? 'bg-amber-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">{{ $summary['submitted_count'] }}</span>
                    </a>

                    <a href="{{ route('component-generators.index', ['status' => 'pending_head_approval'] + $baseQuery) }}"
                       class="px-2.5 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'pending_head_approval' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-user-check {{ $statusFilter === 'pending_head_approval' ? 'text-purple-400' : 'text-purple-500' }} text-[11px]"></i>
                        <span>Approval Ka.Eng</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'pending_head_approval' ? 'bg-purple-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">{{ $summary['pending_head_count'] }}</span>
                    </a>

                    <a href="{{ route('component-generators.index', ['status' => 'approved_engineering'] + $baseQuery) }}"
                       class="px-2.5 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'approved_engineering' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-boxes-packing {{ $statusFilter === 'approved_engineering' ? 'text-blue-400' : 'text-blue-500' }} text-[11px]"></i>
                        <span>Finalisasi</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'approved_engineering' ? 'bg-blue-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">{{ $summary['approved_eng_count'] }}</span>
                    </a>

                    <a href="{{ route('component-generators.index', ['status' => 'completed'] + $baseQuery) }}"
                       class="px-2.5 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'completed' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-circle-check {{ $statusFilter === 'completed' ? 'text-emerald-400' : 'text-emerald-500' }} text-[11px]"></i>
                        <span>Selesai</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'completed' ? 'bg-emerald-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">{{ $summary['completed_count'] }}</span>
                    </a>

                    <a href="{{ route('component-generators.index', ['status' => 'closed_rejected'] + $baseQuery) }}"
                       class="px-2.5 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'closed_rejected' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-circle-xmark {{ $statusFilter === 'closed_rejected' ? 'text-rose-400' : 'text-rose-500' }} text-[11px]"></i>
                        <span>Ditutup</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'closed_rejected' ? 'bg-rose-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">{{ $summary['closed_rejected_count'] }}</span>
                    </a>

                    <a href="{{ route('component-generators.index', ['status' => 'all'] + $baseQuery) }}"
                       class="px-2.5 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'all' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-layer-group {{ $statusFilter === 'all' ? 'text-indigo-400' : 'text-slate-400' }} text-[11px]"></i>
                        <span>Semua</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'all' ? 'bg-indigo-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}">{{ $summary['total_count'] }}</span>
                    </a>
                </div>

                <div class="hidden xl:block w-px h-6 bg-slate-200/90 mx-0.5"></div>

                <form method="GET" action="{{ route('component-generators.index') }}" data-live-filter data-live-target="#generator-results" class="w-full xl:w-auto flex items-center gap-1.5">
                    <input type="hidden" name="status" value="{{ $statusFilter }}" data-default-value="{{ $statusFilter }}">
                    <div class="relative w-full xl:w-64">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <i class="fa-solid fa-magnifying-glass text-xs"></i>
                        </div>
                        <input type="text"
                               name="search"
                               value="{{ request('search') }}"
                               placeholder="Cari no. batch, kode, nama, bahan..."
                               class="w-full pl-8 pr-8 py-1.5 text-xs rounded-xl xl:rounded-full border border-slate-200 bg-slate-50/80 hover:bg-slate-100/60 focus:bg-white focus:outline-hidden focus:border-[#0a2342] focus:ring-1 focus:ring-[#0a2342] transition">
                        <span data-live-spinner class="hidden absolute inset-y-0 right-7 flex items-center text-indigo-700 pointer-events-none">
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

        {{-- List Data Batch Generator Komponen --}}
        <div id="generator-results">
        @fragment('results')
        <x-pagination-bar :paginator="$batches" position="top" />

        {{-- Desktop Table --}}
        <div class="hidden md:block bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">
                            <th class="py-2.5 px-3 w-36">No. Batch &amp; Tanggal</th>
                            <th class="py-2.5 px-3">Judul Pengajuan &amp; Daftar Komponen</th>
                            <th class="py-2.5 px-3 text-center w-44">Ringkasan Item</th>
                            <th class="py-2.5 px-3 w-48">Status &amp; Pengaju</th>
                            <th class="py-2.5 px-3 text-right w-32">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse ($batches as $batch)
                            @php
                                $totalItems = $batch->items->count();
                                $registeredItems = $batch->items->where('item_status', 'registered')->count();
                                $approvedItems = $batch->items->whereIn('item_status', ['approved_head', 'registered'])->count();
                                $rejectedItems = $batch->items->whereIn('item_status', ['eliminated_duplicate', 'rejected_head'])->count();
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    <span class="font-mono font-semibold text-indigo-900 block">{{ $batch->batch_number }}</span>
                                    <span class="text-[10px] text-slate-400">{{ $batch->created_at?->format('d M Y') ?? '-' }}</span>
                                </td>

                                <td class="py-2.5 px-3 max-w-md">
                                    <a href="{{ route('component-generators.show', $batch) }}" class="font-semibold text-slate-900 hover:text-indigo-700 block truncate transition">
                                        {{ $batch->title }}
                                    </a>
                                    <div class="flex flex-wrap gap-1 mt-1">
                                        @foreach ($batch->items->take(3) as $it)
                                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 border border-slate-200/80 font-mono truncate max-w-[180px]" title="{{ $it->effective_code }} - {{ $it->effective_name }}">
                                                {{ $it->effective_code }}
                                            </span>
                                        @endforeach
                                        @if ($totalItems > 3)
                                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 font-semibold">+{{ $totalItems - 3 }} lainnya</span>
                                        @endif
                                    </div>
                                </td>

                                <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                    <span class="font-semibold text-slate-900 block">{{ $totalItems }} Komponen</span>
                                    <span class="text-[10px] text-slate-500">
                                        @if ($registeredItems > 0)
                                            <span class="text-emerald-700 font-medium">{{ $registeredItems }} Master</span>
                                        @elseif ($approvedItems > 0)
                                            <span class="text-blue-700 font-medium">{{ $approvedItems }} Disetujui</span>
                                        @endif
                                        @if ($rejectedItems > 0)
                                            @if ($registeredItems > 0 || $approvedItems > 0) &bull; @endif
                                            <span class="text-rose-600 font-medium">{{ $rejectedItems }} Ditolak/Duplikat</span>
                                        @endif
                                    </span>
                                </td>

                                <td class="py-2.5 px-3">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium border {{ $batch->status_badge['class'] }}">
                                        {{ $batch->status_badge['label'] }}
                                    </span>
                                    <span class="text-[10px] text-slate-400 block mt-0.5 truncate">Oleh: {{ $batch->requestedBy?->name ?? 'User Dihapus' }}</span>
                                </td>

                                <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                    <a href="{{ route('component-generators.show', $batch) }}"
                                       class="px-2.5 py-1 bg-slate-100 hover:bg-indigo-50 hover:text-indigo-700 text-slate-700 text-[11px] font-medium rounded-lg transition inline-flex items-center space-x-1">
                                        <span>{{ in_array($batch->status, ['completed', 'closed_rejected'], true) ? 'Detail' : 'Proses' }}</span>
                                        <i class="fa-solid fa-chevron-right text-[9px]"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-0">
                                    <x-empty-state
                                        icon="fa-solid fa-wand-magic-sparkles"
                                        title="Belum ada pengajuan generator komponen"
                                        description="Ajukan 1 atau beberapa komponen baru sekaligus untuk diverifikasi Engineering dan didaftarkan ke Master Komponen."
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
            @forelse ($batches as $batch)
                <div class="bg-white rounded-xl p-3 border border-slate-200/80 shadow-2xs space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <span class="font-mono font-semibold text-indigo-900 text-xs block">{{ $batch->batch_number }}</span>
                            <span class="text-[10px] text-slate-400">{{ $batch->created_at?->format('d M Y') ?? '-' }}</span>
                        </div>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[9px] font-medium border shrink-0 {{ $batch->status_badge['class'] }}">
                            {{ $batch->status_badge['label'] }}
                        </span>
                    </div>
                    <a href="{{ route('component-generators.show', $batch) }}" class="font-semibold text-xs text-slate-900 block hover:text-indigo-700">
                        {{ $batch->title }}
                    </a>
                    <p class="text-[11px] text-slate-500">{{ $batch->items->count() }} Komponen diajukan</p>
                    <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                        <span class="text-[10px] text-slate-400 truncate pr-2">Oleh: {{ $batch->requestedBy?->name ?? 'User Dihapus' }}</span>
                        <a href="{{ route('component-generators.show', $batch) }}" class="px-2.5 py-1 bg-slate-100 hover:bg-indigo-50 hover:text-indigo-700 text-slate-700 font-medium text-[11px] rounded-lg">
                            Buka &rarr;
                        </a>
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-xl border border-slate-200/80">
                    <x-empty-state
                        icon="fa-solid fa-wand-magic-sparkles"
                        title="Belum ada pengajuan generator komponen"
                        description="Ajukan komponen baru untuk diverifikasi Engineering."
                        class="py-8"
                    />
                </div>
            @endforelse
        </div>

        <x-pagination-bar :paginator="$batches" position="bottom" />
        @endfragment
        </div>

    </div>
</x-app-layout>
