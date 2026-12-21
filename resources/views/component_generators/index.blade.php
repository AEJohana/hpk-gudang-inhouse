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
                <button type="button"
                        onclick="window.dispatchEvent(new CustomEvent('cg-open-create'))"
                        class="px-3 py-1.5 bg-[#0a2342] hover:bg-slate-800 text-white font-medium text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer whitespace-nowrap">
                    <i class="fa-solid fa-plus text-indigo-300 text-[11px]"></i>
                    <span>Ajukan Komponen</span>
                </button>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 space-y-5"
         x-data="generatorWorkspace({
            summary: @js($summary),
            modalUrlTemplate: @js(route('component-generators.modal', ['batch' => '__BATCH__', 'mode' => '__MODE__'])),
            checkSimilarUrl: @js(route('component-generators.check-similar')),
            materialSuggestions: @js($materialSuggestions),
            canCreate: @js(auth()->user()?->can('generator-komponen.create') ?? false)
         })"
         @cg-open-create.window="openCreateModal()"
         @keydown.escape.window="handleEscapeKey()">

        {{-- Floating Feedback Toast (AJAX Success & Copy ERP) --}}
        <div x-show="toastMessage"
             x-cloak
             x-transition
             class="fixed bottom-5 right-5 z-[70] max-w-md px-4 py-2.5 rounded-2xl text-white text-xs font-semibold shadow-xl border flex items-center gap-2.5"
             :class="toastType === 'error' ? 'bg-rose-700 border-rose-400/50' : 'bg-[#0a2342] border-indigo-400/40'">
            <i class="fa-solid shrink-0" :class="toastType === 'error' ? 'fa-circle-exclamation text-rose-200' : 'fa-circle-check text-emerald-400'"></i>
            <span x-text="toastMessage" class="leading-snug"></span>
        </div>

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
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1" x-text="formatNumber(summary.submitted_count)">{{ number_format($summary['submitted_count']) }}</h3>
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
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1" x-text="formatNumber(summary.pending_head_count)">{{ number_format($summary['pending_head_count']) }}</h3>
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
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1" x-text="formatNumber(summary.approved_eng_count)">{{ number_format($summary['approved_eng_count']) }}</h3>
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
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-1" x-text="formatNumber(summary.completed_count)">{{ number_format($summary['completed_count']) }}</h3>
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
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'submitted' ? 'bg-amber-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}" x-text="summary.submitted_count">{{ $summary['submitted_count'] }}</span>
                    </a>

                    <a href="{{ route('component-generators.index', ['status' => 'pending_head_approval'] + $baseQuery) }}"
                       class="px-2.5 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'pending_head_approval' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-user-check {{ $statusFilter === 'pending_head_approval' ? 'text-purple-400' : 'text-purple-500' }} text-[11px]"></i>
                        <span>Approval Ka.Eng</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'pending_head_approval' ? 'bg-purple-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}" x-text="summary.pending_head_count">{{ $summary['pending_head_count'] }}</span>
                    </a>

                    <a href="{{ route('component-generators.index', ['status' => 'approved_engineering'] + $baseQuery) }}"
                       class="px-2.5 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'approved_engineering' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-boxes-packing {{ $statusFilter === 'approved_engineering' ? 'text-blue-400' : 'text-blue-500' }} text-[11px]"></i>
                        <span>Finalisasi</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'approved_engineering' ? 'bg-blue-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}" x-text="summary.approved_eng_count">{{ $summary['approved_eng_count'] }}</span>
                    </a>

                    <a href="{{ route('component-generators.index', ['status' => 'completed'] + $baseQuery) }}"
                       class="px-2.5 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'completed' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-circle-check {{ $statusFilter === 'completed' ? 'text-emerald-400' : 'text-emerald-500' }} text-[11px]"></i>
                        <span>Selesai</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'completed' ? 'bg-emerald-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}" x-text="summary.completed_count">{{ $summary['completed_count'] }}</span>
                    </a>

                    <a href="{{ route('component-generators.index', ['status' => 'closed_rejected'] + $baseQuery) }}"
                       class="px-2.5 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'closed_rejected' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-circle-xmark {{ $statusFilter === 'closed_rejected' ? 'text-rose-400' : 'text-rose-500' }} text-[11px]"></i>
                        <span>Ditutup</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'closed_rejected' ? 'bg-rose-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}" x-text="summary.closed_rejected_count">{{ $summary['closed_rejected_count'] }}</span>
                    </a>

                    <a href="{{ route('component-generators.index', ['status' => 'all'] + $baseQuery) }}"
                       class="px-2.5 py-1.5 rounded-xl xl:rounded-full text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap {{ $statusFilter === 'all' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i class="fa-solid fa-layer-group {{ $statusFilter === 'all' ? 'text-indigo-400' : 'text-slate-400' }} text-[11px]"></i>
                        <span>Semua</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusFilter === 'all' ? 'bg-indigo-400 text-slate-950' : 'bg-slate-100 text-slate-700' }}" x-text="summary.total_count">{{ $summary['total_count'] }}</span>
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

        {{-- List Data Batch Generator Komponen (Turn-Based Command Table ala WR) --}}
        <div id="generator-results">
        @fragment('results')
        <div data-cg-summary='@json($summary)' class="space-y-3">
        <x-pagination-bar :paginator="$batches" position="top" />

        {{-- Desktop Table --}}
        <div class="hidden md:block bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">
                            <th class="py-2.5 px-3 w-36">No. Batch &amp; Tanggal</th>
                            <th class="py-2.5 px-3">Daftar Komponen &amp; Ringkasan</th>
                            <th class="py-2.5 px-3 w-64">Progres 4 Tahap &amp; Item</th>
                            <th class="py-2.5 px-3 w-48">Status &amp; Pengaju</th>
                            <th class="py-2.5 px-3 text-right w-56">Aksi / Giliran</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse ($batches as $batch)
                            @php
                                $p = $batch->item_progress_summary;
                                $currentStep = $batch->current_step_number;
                                $userAction = $batch->getAvailableActionForUser(auth()->user());
                                $miniSteps = [
                                    1 => ['label' => 'Ajukan', 'tip' => 'Tahap 1: Pengajuan komponen baru oleh Gudang'],
                                    2 => ['label' => 'Cek Eng', 'tip' => 'Tahap 2: Verifikasi ERP, CAD & eliminasi duplikat oleh Staff Engineering'],
                                    3 => ['label' => 'Acc', 'tip' => 'Tahap 3: Approval persetujuan oleh Kepala Engineering'],
                                    4 => ['label' => 'Finalisasi', 'tip' => 'Tahap 4: Finalisasi Staff Gudang (Kategori, Satuan, Safety Stock, Rak) ke Master Komponen'],
                                ];
                                $actionBtnClass = $userAction ? match ($userAction['color']) {
                                    'amber' => 'bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold shadow-xs',
                                    'purple' => 'bg-purple-600 hover:bg-purple-700 text-white font-bold shadow-xs',
                                    'blue' => 'bg-blue-600 hover:bg-blue-700 text-white font-bold shadow-xs',
                                    default => 'bg-[#0a2342] hover:bg-slate-800 text-white font-bold shadow-xs',
                                } : '';
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    <button type="button"
                                            @click="openBatchModal({{ $batch->id }}, 'detail')"
                                            class="font-mono font-bold text-indigo-900 hover:text-indigo-600 hover:underline block text-left cursor-pointer"
                                            title="Klik untuk membuka Detail &amp; Pelacakan">
                                        {{ $batch->batch_number }}
                                    </button>
                                    <span class="text-[10px] text-slate-400">{{ $batch->created_at?->format('d M Y') ?? '-' }}</span>
                                </td>

                                <td class="py-2.5 px-3 max-w-md">
                                    <button type="button"
                                            @click="openBatchModal({{ $batch->id }}, 'detail')"
                                            class="font-semibold text-slate-900 hover:text-indigo-700 block truncate text-left max-w-full transition cursor-pointer">
                                        {{ $batch->title }}
                                    </button>
                                    <div class="flex flex-wrap gap-1 mt-1">
                                        @foreach ($batch->items->take(3) as $it)
                                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 border border-slate-200/80 font-mono truncate max-w-[180px]" title="{{ $it->effective_code }} - {{ $it->effective_name }}">
                                                {{ $it->effective_code }}
                                            </span>
                                        @endforeach
                                        @if ($p['total'] > 3)
                                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 font-semibold">+{{ $p['total'] - 3 }} lainnya</span>
                                        @endif
                                    </div>
                                </td>

                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    {{-- Visual Mini 4-Step Progress Tracker --}}
                                    <div class="flex items-center gap-1">
                                        @foreach ($miniSteps as $sNum => $sMeta)
                                            @php
                                                $isRejectedStep = $batch->status === 'closed_rejected' && $sNum === 3;
                                                $isSkippedStep = $batch->status === 'closed_rejected' && $sNum === 4;
                                                $isDoneStep = !$isRejectedStep && !$isSkippedStep && $currentStep > $sNum;
                                                $isActiveStep = !$isRejectedStep && !$isSkippedStep && $currentStep === $sNum;
                                                $pillClass = $isRejectedStep
                                                    ? 'bg-rose-100 text-rose-700 border-rose-300'
                                                    : ($isDoneStep
                                                        ? 'bg-emerald-100 text-emerald-800 border-emerald-300'
                                                        : ($isActiveStep
                                                            ? 'bg-indigo-600 text-white border-indigo-600 font-bold'
                                                            : 'bg-slate-100 text-slate-400 border-slate-200'));
                                            @endphp
                                            <span title="{{ $sMeta['tip'] }}" class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-md text-[9px] font-semibold border cursor-help {{ $pillClass }}">
                                                @if ($isDoneStep)
                                                    <i class="fa-solid fa-check text-[8px]"></i>
                                                @elseif ($isRejectedStep)
                                                    <i class="fa-solid fa-xmark text-[8px]"></i>
                                                @elseif ($isActiveStep)
                                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-300 animate-pulse"></span>
                                                @endif
                                                <span>{{ $sMeta['label'] }}</span>
                                            </span>
                                            @if ($sNum < 4)
                                                <i class="fa-solid fa-chevron-right text-[7px] text-slate-300"></i>
                                            @endif
                                        @endforeach
                                    </div>
                                    <div class="text-[10px] text-slate-500 mt-1">
                                        <strong class="text-slate-700">{{ $p['total'] }} Item</strong>
                                        @if ($batch->status === 'submitted')
                                            &bull; <span class="text-amber-700 font-medium">{{ $p['checked_eng'] }}/{{ $p['total'] }} dicek</span>
                                        @elseif ($batch->status === 'pending_head_approval')
                                            &bull; <span class="text-purple-700 font-medium">{{ $p['verified'] }} lolos</span>
                                        @elseif ($p['registered'] > 0)
                                            &bull; <span class="text-emerald-700 font-medium">{{ $p['registered'] }}/{{ $p['approved_total'] }} Master</span>
                                        @elseif ($p['approved_total'] > 0)
                                            &bull; <span class="text-blue-700 font-medium">{{ $p['approved_total'] }} disetujui</span>
                                        @endif
                                        @if ($p['discarded_total'] > 0)
                                            &bull; <span class="text-rose-600 font-medium">{{ $p['discarded_total'] }} ditolak/dup</span>
                                        @endif
                                    </div>
                                </td>

                                <td class="py-2.5 px-3">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium border {{ $batch->status_badge['class'] }}">
                                        {{ $batch->status_badge['label'] }}
                                    </span>
                                    <span class="text-[10px] text-slate-400 block mt-0.5 truncate">Oleh: {{ $batch->requestedBy?->name ?? 'User Dihapus' }}</span>
                                </td>

                                <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        @if ($userAction)
                                            <button type="button"
                                                    @click="openBatchModal({{ $batch->id }}, '{{ $userAction['mode'] }}')"
                                                    class="px-2.5 py-1.5 text-[11px] rounded-lg transition inline-flex items-center gap-1.5 cursor-pointer {{ $actionBtnClass }}">
                                                <i class="fa-solid {{ $userAction['icon'] }} text-[10px]"></i>
                                                <span>{{ $userAction['label'] }}</span>
                                            </button>
                                            <button type="button"
                                                    @click="openBatchModal({{ $batch->id }}, 'detail')"
                                                    class="px-2 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-600 hover:text-slate-900 text-[11px] font-semibold rounded-lg border border-slate-200 transition cursor-pointer"
                                                    title="Lihat Detail &amp; Timeline">
                                                <i class="fa-regular fa-eye"></i>
                                            </button>
                                        @else
                                            <button type="button"
                                                    @click="openBatchModal({{ $batch->id }}, 'detail')"
                                                    class="px-2.5 py-1.5 bg-slate-100 hover:bg-indigo-50 hover:text-indigo-700 text-slate-700 text-[11px] font-semibold rounded-lg border border-slate-200 transition inline-flex items-center gap-1.5 cursor-pointer">
                                                <i class="fa-regular fa-eye text-[10px]"></i>
                                                <span>Detail</span>
                                            </button>
                                        @endif
                                    </div>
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
                @php
                    $p = $batch->item_progress_summary;
                    $userAction = $batch->getAvailableActionForUser(auth()->user());
                    $mobileBtnClass = $userAction ? match ($userAction['color']) {
                        'amber' => 'bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold',
                        'purple' => 'bg-purple-600 hover:bg-purple-700 text-white font-bold',
                        'blue' => 'bg-blue-600 hover:bg-blue-700 text-white font-bold',
                        default => 'bg-[#0a2342] text-white font-bold',
                    } : '';
                @endphp
                <div class="bg-white rounded-xl p-3 border border-slate-200/80 shadow-2xs space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <button type="button" @click="openBatchModal({{ $batch->id }}, 'detail')" class="font-mono font-bold text-indigo-900 text-xs block hover:underline cursor-pointer">{{ $batch->batch_number }}</button>
                            <span class="text-[10px] text-slate-400">{{ $batch->created_at?->format('d M Y') ?? '-' }}</span>
                        </div>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[9px] font-medium border shrink-0 {{ $batch->status_badge['class'] }}">
                            {{ $batch->status_badge['label'] }}
                        </span>
                    </div>
                    <button type="button" @click="openBatchModal({{ $batch->id }}, 'detail')" class="font-semibold text-xs text-slate-900 block text-left hover:text-indigo-700 cursor-pointer">
                        {{ $batch->title }}
                    </button>
                    <p class="text-[11px] text-slate-500">
                        {{ $p['total'] }} Komponen &bull;
                        @if ($batch->status === 'submitted')
                            {{ $p['checked_eng'] }}/{{ $p['total'] }} selesai dicek
                        @elseif ($batch->status === 'pending_head_approval')
                            {{ $p['verified'] }} lolos verifikasi
                        @elseif ($p['registered'] > 0)
                            {{ $p['registered'] }}/{{ $p['approved_total'] }} terdaftar Master
                        @else
                            {{ $batch->waiting_stage_label }}
                        @endif
                    </p>
                    <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100">
                        <span class="text-[10px] text-slate-400 truncate pr-2">Oleh: {{ $batch->requestedBy?->name ?? 'User Dihapus' }}</span>
                        <div class="flex items-center gap-1.5 shrink-0">
                            @if ($userAction)
                                <button type="button"
                                        @click="openBatchModal({{ $batch->id }}, '{{ $userAction['mode'] }}')"
                                        class="px-2.5 py-1 text-[11px] rounded-lg inline-flex items-center gap-1 cursor-pointer {{ $mobileBtnClass }}">
                                    <i class="fa-solid {{ $userAction['icon'] }} text-[10px]"></i>
                                    <span>{{ $userAction['short_label'] }}</span>
                                </button>
                            @endif
                            <button type="button"
                                    @click="openBatchModal({{ $batch->id }}, 'detail')"
                                    class="px-2.5 py-1 bg-slate-100 hover:bg-indigo-50 hover:text-indigo-700 text-slate-700 font-semibold text-[11px] rounded-lg cursor-pointer">
                                Detail
                            </button>
                        </div>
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
        </div>
        @endfragment
        </div>

        {{-- Pop-up Modals (Modular Partials) --}}
        @include('component_generators.partials._create_modal')
        @include('component_generators.partials._batch_modal_shell')

    </div>

    <script>
        window.generatorWorkspace = function generatorWorkspace(config) {
            const makeEmptyRow = () => ({
                _key: 'r_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7),
                requested_name: '',
                category: '',
                sub_assembly_type: '',
                unit_type: '',
                material_type: '',
                materialOpen: false,
                materialHighlightIdx: 0,
                length_mm: '',
                width_or_diameter_mm: '',
                thickness_or_height_mm: '',
                requester_notes: '',
                similarLoading: false,
                similarChecked: false,
                similarMaster: [],
                similarPending: [],
                mobileRadarOpen: true,
            });

            const initialRow = makeEmptyRow();

            return {
                summary: Object.assign({
                    submitted_count: 0,
                    pending_head_count: 0,
                    approved_eng_count: 0,
                    completed_count: 0,
                    closed_rejected_count: 0,
                    total_count: 0,
                }, config.summary || {}),
                modalUrlTemplate: config.modalUrlTemplate || '',
                checkSimilarUrl: config.checkSimilarUrl || '',
                materialSuggestions: Array.isArray(config.materialSuggestions) ? config.materialSuggestions : [],
                canCreate: !!config.canCreate,

                // Create modal state (Split-View Live Radar)
                createModalOpen: false,
                createRows: [initialRow],
                activeRowKey: initialRow._key,
                radarFilter: 'all',
                createErrors: [],
                similarTimers: {},
                similarControllers: {},

                // Batch detail/action modal state
                batchModalOpen: false,
                batchModalLoading: false,
                batchModalMode: 'detail',
                activeBatchId: null,
                batchModalErrors: [],
                modalAbortController: null,

                // Lightbox preview state (z-60)
                previewModal: false,
                previewUrl: '',
                previewIsPdf: false,
                previewTitle: '',

                // Shared AJAX, compression & toast state
                submittingForm: false,
                compressingCount: 0,
                compressedInputFiles: new WeakMap(),
                toastMessage: '',
                toastType: 'success',
                toastTimer: null,

                init() {
                    const params = new URLSearchParams(window.location.search);
                    const openCreate = params.get('open_create');
                    const openBatch = params.get('open_batch');
                    const openMode = params.get('open_mode') || 'detail';

                    if (openCreate === '1' && this.canCreate) {
                        this.openCreateModal();
                        this.cleanQueryParams(['open_create']);
                    } else if (openBatch && /^\d+$/.test(openBatch)) {
                        const safeMode = ['detail', 'verify', 'approve', 'finalize'].includes(openMode) ? openMode : 'detail';
                        this.openBatchModal(Number(openBatch), safeMode);
                        this.cleanQueryParams(['open_batch', 'open_mode']);
                    }
                },

                cleanQueryParams(keys) {
                    const url = new URL(window.location.href);
                    let changed = false;
                    keys.forEach((k) => {
                        if (url.searchParams.has(k)) {
                            url.searchParams.delete(k);
                            changed = true;
                        }
                    });
                    if (changed) {
                        window.history.replaceState({}, '', url.toString());
                    }
                },

                formatNumber(val) {
                    return Number(val || 0).toLocaleString('id-ID');
                },

                formatFileSize(bytes) {
                    if (!bytes || bytes < 1024) return (bytes || 0) + ' B';
                    if (bytes < 1024 * 1024) return Math.round(bytes / 1024) + ' KB';
                    return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
                },

                showToast(message, type = 'success') {
                    this.toastMessage = message || '';
                    this.toastType = type;
                    clearTimeout(this.toastTimer);
                    this.toastTimer = setTimeout(() => {
                        this.toastMessage = '';
                    }, 3200);
                },

                handleEscapeKey() {
                    if (this.previewModal) {
                        this.closePreview();
                        return;
                    }
                    if (this.createModalOpen) {
                        this.closeCreateModal();
                        return;
                    }
                    if (this.batchModalOpen) {
                        this.closeBatchModal();
                    }
                },

                // --- CREATE MODAL ---
                get activeRow() {
                    return this.createRows.find((r) => r._key === this.activeRowKey) || this.createRows[0] || null;
                },

                get activeRowIndex() {
                    const row = this.activeRow;
                    if (!row) return 0;
                    const idx = this.createRows.findIndex((r) => r._key === row._key);
                    return idx >= 0 ? idx : 0;
                },

                setActiveRow(row) {
                    if (row && row._key) {
                        this.activeRowKey = row._key;
                    }
                },

                openCreateModal() {
                    if (!this.canCreate) return;
                    this.createErrors = [];
                    if (this.createRows.length > 0 && !this.createRows.some((r) => r._key === this.activeRowKey)) {
                        this.activeRowKey = this.createRows[0]._key;
                    }
                    this.createModalOpen = true;
                },

                closeCreateModal() {
                    this.createModalOpen = false;
                },

                addCreateRow() {
                    if (this.createRows.length >= 50) {
                        this.showToast('Maksimal 50 komponen dalam 1 batch pengajuan.', 'error');
                        return;
                    }
                    const newRow = makeEmptyRow();
                    this.createRows.push(newRow);
                    this.activeRowKey = newRow._key;
                    this.radarFilter = 'all';
                    this.$nextTick(() => {
                        const scrollEl = this.$refs.createFormScroll;
                        if (scrollEl) {
                            scrollEl.scrollTo({ top: scrollEl.scrollHeight, behavior: 'smooth' });
                        }
                    });
                },

                filteredMaterialSuggestions(query) {
                    const q = (query || '').trim().toLowerCase();
                    if (!q) return this.materialSuggestions;
                    return this.materialSuggestions.filter((m) => String(m).toLowerCase().includes(q));
                },

                selectMaterialSuggestion(row, value) {
                    if (!row) return;
                    row.material_type = value;
                    row.materialOpen = false;
                    this.setActiveRow(row);
                    this.scheduleSimilarityCheck(row);
                },

                moveMaterialHighlight(row, delta) {
                    if (!row) return;
                    const list = this.filteredMaterialSuggestions(row.material_type);
                    if (list.length === 0) return;
                    row.materialOpen = true;
                    const cur = Number.isInteger(row.materialHighlightIdx) ? row.materialHighlightIdx : 0;
                    row.materialHighlightIdx = (cur + delta + list.length) % list.length;
                },

                handleMaterialEnter(row, event) {
                    if (!row || !row.materialOpen) return;
                    const list = this.filteredMaterialSuggestions(row.material_type);
                    if (list.length > 0 && list[row.materialHighlightIdx] !== undefined) {
                        event.preventDefault();
                        this.selectMaterialSuggestion(row, list[row.materialHighlightIdx]);
                    } else {
                        row.materialOpen = false;
                    }
                },

                removeCreateRow(idx) {
                    if (this.createRows.length > 1) {
                        const removed = this.createRows[idx];
                        if (removed && removed._key) {
                            this.clearRowSimilarityState(removed._key);
                        }
                        this.createRows.splice(idx, 1);
                        if (removed && removed._key === this.activeRowKey) {
                            const nextRow = this.createRows[Math.max(0, idx - 1)] || this.createRows[0];
                            this.activeRowKey = nextRow ? nextRow._key : null;
                        }
                    }
                },

                normalizeDimClient(raw) {
                    let s = String(raw || '').trim().toLowerCase();
                    if (!s || s === '-') return '';
                    s = s.replace(/^(?:p|l\/d|l|d|t|dia|phi)\s*[:=]?\s*/i, '');
                    s = s.replace(/[⌀øØφ]/g, '').replace(/\s*mm\b/g, '').trim();
                    const numStr = s.replace(/\s+/g, '').replace(',', '.');
                    if (numStr !== '' && !Number.isNaN(Number(numStr))) {
                        const n = Number(numStr);
                        return Math.abs(n) < 0.00001 ? '' : String(Number(n.toFixed(4)));
                    }
                    return s;
                },

                getInFormDuplicates(row) {
                    if (!row || this.createRows.length <= 1) return [];
                    const nameA = String(row.requested_name || '').trim().toLowerCase().replace(/\s+/g, ' ');
                    const pA = this.normalizeDimClient(row.length_mm);
                    const lA = this.normalizeDimClient(row.width_or_diameter_mm);
                    const tA = this.normalizeDimClient(row.thickness_or_height_mm);
                    const filledA = [pA, lA, tA].filter(Boolean).length;

                    if (nameA.length < 2 && filledA < 2) return [];

                    const hits = [];
                    this.createRows.forEach((other, oIdx) => {
                        if (!other || other._key === row._key) return;
                        const nameB = String(other.requested_name || '').trim().toLowerCase().replace(/\s+/g, ' ');
                        const pB = this.normalizeDimClient(other.length_mm);
                        const lB = this.normalizeDimClient(other.width_or_diameter_mm);
                        const tB = this.normalizeDimClient(other.thickness_or_height_mm);

                        const sameName = nameA.length >= 3 && nameB.length >= 3 && (nameA === nameB || nameA.includes(nameB) || nameB.includes(nameA));
                        const directDims = (pA && pA === pB ? 1 : 0) + (lA && lA === lB ? 1 : 0) + (tA && tA === tB ? 1 : 0);
                        const swapDims = (pA && pA === lB ? 1 : 0) + (lA && lA === pB ? 1 : 0) + (tA && tA === tB ? 1 : 0);
                        const bestDims = Math.max(directDims, swapDims);

                        if (sameName || bestDims >= 2) {
                            const reasons = [];
                            if (sameName) reasons.push(nameA === nameB ? 'Nama Sama' : 'Nama Mirip');
                            if (bestDims >= 3) reasons.push('Dimensi P×L×T Sama');
                            else if (bestDims === 2) reasons.push('Dimensi 2/3 Sama');
                            hits.push({
                                rowNumber: oIdx + 1,
                                rowKey: other._key,
                                name: other.requested_name || '(Belum diisi)',
                                dims: [other.length_mm, other.width_or_diameter_mm, other.thickness_or_height_mm].filter((v) => String(v || '').trim() !== '').join(' × ') || '-',
                                reasons,
                            });
                        }
                    });
                    return hits;
                },

                getFilteredRadarMaster(row) {
                    if (!row || !Array.isArray(row.similarMaster)) return [];
                    if (this.radarFilter === 'dimension') {
                        return row.similarMaster.filter((m) => m.dimension_level && m.dimension_level !== 'none');
                    }
                    if (this.radarFilter === 'name') {
                        return row.similarMaster.filter((m) => !!m.name_matched);
                    }
                    return row.similarMaster;
                },

                getRowRadarStatus(row) {
                    if (!row) return { level: 'idle', count: 0, label: 'Siap Cek' };
                    if (row.similarLoading) return { level: 'loading', count: 0, label: 'Memeriksa...' };
                    const masterList = Array.isArray(row.similarMaster) ? row.similarMaster : [];
                    const pendingList = Array.isArray(row.similarPending) ? row.similarPending : [];
                    const inFormList = this.getInFormDuplicates(row);
                    const total = masterList.length + pendingList.length + inFormList.length;

                    if (total === 0) {
                        return row.similarChecked
                            ? { level: 'safe', count: 0, label: 'Aman' }
                            : { level: 'idle', count: 0, label: 'Siap Cek' };
                    }

                    const hasHigh = masterList.some((m) => m.severity === 'high')
                        || pendingList.some((p) => p.severity === 'high')
                        || inFormList.length > 0;

                    return {
                        level: hasHigh ? 'high' : 'medium',
                        count: total,
                        label: hasHigh ? `${total} Sangat Mirip` : `${total} Mirip`,
                    };
                },

                clearRowSimilarityState(rowKey) {
                    if (this.similarTimers[rowKey]) {
                        clearTimeout(this.similarTimers[rowKey]);
                        delete this.similarTimers[rowKey];
                    }
                    if (this.similarControllers[rowKey]) {
                        try {
                            this.similarControllers[rowKey].abort();
                        } catch (e) {}
                        delete this.similarControllers[rowKey];
                    }
                },

                scheduleSimilarityCheck(row) {
                    if (!row || !row._key || !this.checkSimilarUrl) return;
                    this.setActiveRow(row);
                    const key = row._key;

                    if (this.similarTimers[key]) {
                        clearTimeout(this.similarTimers[key]);
                        delete this.similarTimers[key];
                    }

                    const cleanName = (row.requested_name || '').trim();
                    const p = (row.length_mm || '').trim();
                    const l = (row.width_or_diameter_mm || '').trim();
                    const t = (row.thickness_or_height_mm || '').trim();
                    const filledDimCount = (p !== '' ? 1 : 0) + (l !== '' ? 1 : 0) + (t !== '' ? 1 : 0);
                    const hasName = cleanName.length >= 2;
                    const hasEnoughDims = filledDimCount >= 2;

                    if (!hasName && !hasEnoughDims) {
                        this.clearRowSimilarityState(key);
                        row.similarLoading = false;
                        row.similarChecked = false;
                        row.similarMaster = [];
                        row.similarPending = [];
                        return;
                    }

                    this.similarTimers[key] = setTimeout(() => {
                        this.runSimilarityCheck(row);
                    }, 350);
                },

                async runSimilarityCheck(row) {
                    if (!row || !row._key || !this.checkSimilarUrl) return;
                    const key = row._key;

                    if (this.similarControllers[key]) {
                        try {
                            this.similarControllers[key].abort();
                        } catch (e) {}
                    }

                    const controller = new AbortController();
                    this.similarControllers[key] = controller;
                    row.similarLoading = true;

                    try {
                        const params = new URLSearchParams();
                        if ((row.requested_name || '').trim() !== '') {
                            params.set('name', row.requested_name.trim());
                        }
                        if ((row.material_type || '').trim() !== '') {
                            params.set('material_type', row.material_type.trim());
                        }
                        if ((row.length_mm || '').trim() !== '') {
                            params.set('length_mm', row.length_mm.trim());
                        }
                        if ((row.width_or_diameter_mm || '').trim() !== '') {
                            params.set('width_or_diameter_mm', row.width_or_diameter_mm.trim());
                        }
                        if ((row.thickness_or_height_mm || '').trim() !== '') {
                            params.set('thickness_or_height_mm', row.thickness_or_height_mm.trim());
                        }

                        const response = await fetch(this.checkSimilarUrl + '?' + params.toString(), {
                            signal: controller.signal,
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                        });

                        if (!response.ok) {
                            throw new Error('HTTP ' + response.status);
                        }

                        const data = await response.json();
                        if (this.similarControllers[key] !== controller) return;

                        row.similarMaster = Array.isArray(data.master_matches) ? data.master_matches : [];
                        row.similarPending = Array.isArray(data.pending_matches) ? data.pending_matches : [];
                        row.similarChecked = true;
                    } catch (err) {
                        if (err && err.name === 'AbortError') return;
                    } finally {
                        if (this.similarControllers[key] === controller) {
                            row.similarLoading = false;
                            delete this.similarControllers[key];
                        }
                    }
                },

                resetCreateForm() {
                    Object.keys(this.similarTimers).forEach((k) => this.clearRowSimilarityState(k));
                    Object.keys(this.similarControllers).forEach((k) => this.clearRowSimilarityState(k));
                    const freshRow = makeEmptyRow();
                    this.createRows = [freshRow];
                    this.activeRowKey = freshRow._key;
                    this.radarFilter = 'all';
                    this.createErrors = [];
                    this.compressedInputFiles = new WeakMap();
                    if (this.$refs.createBatchForm) {
                        this.$refs.createBatchForm.reset();
                    }
                },

                // --- BATCH DETAIL / ACTION MODAL (ON-DEMAND AJAX) ---
                buildModalUrl(batchId, mode) {
                    return this.modalUrlTemplate
                        .replace('__BATCH__', String(batchId))
                        .replace('__MODE__', String(mode));
                },

                async openBatchModal(batchId, mode = 'detail') {
                    if (this.modalAbortController) {
                        this.modalAbortController.abort();
                    }
                    this.modalAbortController = new AbortController();

                    this.activeBatchId = batchId;
                    this.batchModalMode = mode;
                    this.batchModalErrors = [];
                    this.batchModalOpen = true;
                    this.batchModalLoading = true;

                    try {
                        const response = await fetch(this.buildModalUrl(batchId, mode), {
                            signal: this.modalAbortController.signal,
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                        });

                        if (response.status === 403) {
                            this.batchModalLoading = false;
                            this.batchModalErrors = ['Anda tidak memiliki izin untuk membuka tahap aksi tersebut.'];
                            if (mode !== 'detail') {
                                return this.openBatchModal(batchId, 'detail');
                            }
                            return;
                        }

                        if (!response.ok) {
                            throw new Error('HTTP ' + response.status);
                        }

                        const data = await response.json();
                        this.applyBatchModalPayload(data);
                    } catch (err) {
                        if (err.name === 'AbortError') return;
                        this.batchModalLoading = false;
                        this.batchModalErrors = ['Gagal memuat data modal. Periksa koneksi jaringan lalu coba lagi.'];
                    }
                },

                switchModalMode(batchId, mode) {
                    this.openBatchModal(batchId, mode);
                },

                applyBatchModalPayload(data) {
                    if (!data) return;
                    if (data.batch_id) this.activeBatchId = data.batch_id;
                    if (data.mode) this.batchModalMode = data.mode;
                    if (data.summary) this.summary = Object.assign({}, this.summary, data.summary);

                    const container = this.$refs.batchModalContent;
                    if (container && typeof data.html === 'string') {
                        if (window.Alpine && typeof window.Alpine.destroyTree === 'function') {
                            try {
                                window.Alpine.destroyTree(container);
                            } catch (e) {}
                        }
                        container.innerHTML = data.html;
                        if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                            window.Alpine.initTree(container);
                        }
                    }

                    this.batchModalLoading = false;
                    this.batchModalOpen = true;
                },

                closeBatchModal() {
                    if (this.modalAbortController) {
                        this.modalAbortController.abort();
                    }
                    this.batchModalOpen = false;
                    this.batchModalLoading = false;
                    this.batchModalErrors = [];
                },

                // --- PHOTO AUTO-COMPRESSION (> 1 MB) ---
                async compressImageIfNeeded(file) {
                    const compressibleMimes = ['image/jpeg', 'image/png', 'image/webp'];
                    if (!file || !compressibleMimes.includes((file.type || '').toLowerCase()) || file.size <= 1024 * 1024) {
                        return { file, compressed: false };
                    }

                    return new Promise((resolve) => {
                        const objectUrl = URL.createObjectURL(file);
                        const img = new Image();
                        img.onload = () => {
                            try {
                                const maxSide = 1920;
                                let width = img.naturalWidth || img.width;
                                let height = img.naturalHeight || img.height;
                                if (width > maxSide || height > maxSide) {
                                    const ratio = Math.min(maxSide / width, maxSide / height);
                                    width = Math.round(width * ratio);
                                    height = Math.round(height * ratio);
                                }

                                const canvas = document.createElement('canvas');
                                canvas.width = width;
                                canvas.height = height;
                                const ctx = canvas.getContext('2d');
                                ctx.fillStyle = '#ffffff';
                                ctx.fillRect(0, 0, width, height);
                                ctx.drawImage(img, 0, 0, width, height);

                                canvas.toBlob((blob) => {
                                    URL.revokeObjectURL(objectUrl);
                                    if (!blob || blob.size >= file.size) {
                                        resolve({ file, compressed: false });
                                        return;
                                    }
                                    const baseName = file.name.replace(/\.[^.]+$/, '') || 'komponen';
                                    const compressedFile = new File([blob], baseName + '.jpg', {
                                        type: 'image/jpeg',
                                        lastModified: Date.now(),
                                    });
                                    resolve({ file: compressedFile, compressed: true });
                                }, 'image/jpeg', 0.82);
                            } catch (e) {
                                URL.revokeObjectURL(objectUrl);
                                resolve({ file, compressed: false });
                            }
                        };
                        img.onerror = () => {
                            URL.revokeObjectURL(objectUrl);
                            resolve({ file, compressed: false });
                        };
                        img.src = objectUrl;
                    });
                },

                async handlePhotoInputChange(event) {
                    const input = event.target;
                    if (!input || !input.matches('input[type="file"][data-cg-photo-input]')) return;

                    const statusEl = input.parentElement ? input.parentElement.querySelector('[data-cg-file-status]') : null;
                    const file = input.files && input.files[0] ? input.files[0] : null;
                    this.compressedInputFiles.delete(input);

                    if (!file) {
                        if (statusEl) {
                            statusEl.textContent = 'Foto > 1 MB otomatis dikompresi sebelum dikirim.';
                            statusEl.className = 'text-[10px] text-slate-400 mt-0.5';
                        }
                        return;
                    }

                    const allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'svg', 'pdf'];
                    const ext = (file.name.split('.').pop() || '').toLowerCase();
                    if (!allowedExts.includes(ext)) {
                        input.value = '';
                        if (statusEl) {
                            statusEl.textContent = 'Format file tidak didukung. Gunakan JPG, PNG, WEBP, SVG, atau PDF.';
                            statusEl.className = 'text-[10px] text-rose-600 font-semibold mt-0.5';
                        }
                        return;
                    }

                    if (file.size > 15 * 1024 * 1024) {
                        input.value = '';
                        if (statusEl) {
                            statusEl.textContent = 'Ukuran file melebihi batas maksimal 15 MB (' + this.formatFileSize(file.size) + ').';
                            statusEl.className = 'text-[10px] text-rose-600 font-semibold mt-0.5';
                        }
                        return;
                    }

                    this.compressingCount++;
                    if (statusEl) {
                        statusEl.textContent = 'Memeriksa & mengompresi foto...';
                        statusEl.className = 'text-[10px] text-indigo-600 font-semibold mt-0.5';
                    }

                    try {
                        const originalSize = file.size;
                        const { file: finalFile, compressed } = await this.compressImageIfNeeded(file);
                        this.compressedInputFiles.set(input, finalFile);

                        if (compressed) {
                            try {
                                const dt = new DataTransfer();
                                dt.items.add(finalFile);
                                input.files = dt.files;
                            } catch (e) {}
                            if (statusEl) {
                                statusEl.textContent = 'Dikompresi otomatis: ' + this.formatFileSize(originalSize) + ' -> ' + this.formatFileSize(finalFile.size);
                                statusEl.className = 'text-[10px] text-emerald-700 font-semibold mt-0.5';
                            }
                        } else if (statusEl) {
                            statusEl.textContent = 'Siap diunggah (' + this.formatFileSize(finalFile.size) + ')';
                            statusEl.className = 'text-[10px] text-slate-600 font-medium mt-0.5';
                        }
                    } finally {
                        this.compressingCount = Math.max(0, this.compressingCount - 1);
                    }
                },

                // --- DELEGATED AJAX FORM SUBMIT ---
                async handleModalFormSubmit(event) {
                    const form = event.target && event.target.closest ? event.target.closest('form[data-cg-ajax-form]') : null;
                    if (!form) return;
                    if (this.submittingForm || this.compressingCount > 0) return;

                    const formKind = form.dataset.cgAjaxForm || 'action';
                    const isCreate = formKind === 'create';

                    this.submittingForm = true;
                    if (isCreate) {
                        this.createErrors = [];
                    } else {
                        this.batchModalErrors = [];
                    }

                    try {
                        const formData = new FormData(form);
                        form.querySelectorAll('input[type="file"][data-cg-photo-input]').forEach((inp) => {
                            if (inp.name && this.compressedInputFiles.has(inp)) {
                                formData.set(inp.name, this.compressedInputFiles.get(inp));
                            }
                        });

                        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                        const response = await fetch(form.getAttribute('action'), {
                            method: (form.getAttribute('method') || 'POST').toUpperCase(),
                            body: formData,
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                            },
                        });

                        if (response.status === 413) {
                            const msg = 'Total ukuran foto terlalu besar untuk server (HTTP 413). Kurangi ukuran atau jumlah lampiran foto.';
                            if (isCreate) this.createErrors = [msg];
                            else this.batchModalErrors = [msg];
                            return;
                        }

                        const data = await response.json().catch(() => null);

                        if (!response.ok || !data || data.ok === false) {
                            const errs = [];
                            if (data && data.errors && typeof data.errors === 'object') {
                                Object.values(data.errors).forEach((arr) => {
                                    if (Array.isArray(arr)) {
                                        arr.forEach((m) => errs.push(String(m)));
                                    }
                                });
                            }
                            if (errs.length === 0) {
                                errs.push((data && data.message) ? String(data.message) : ('Gagal memproses permintaan (HTTP ' + response.status + ').'));
                            }
                            if (isCreate) this.createErrors = errs;
                            else this.batchModalErrors = errs;
                            return;
                        }

                        if (isCreate) {
                            this.resetCreateForm();
                            this.closeCreateModal();
                        }

                        this.applyBatchModalPayload(data);
                        if (data.message) {
                            this.showToast(data.message, 'success');
                        }
                        this.refreshBoard();
                    } catch (err) {
                        const msg = 'Koneksi ke server terputus saat menyimpan data. Silakan coba lagi.';
                        if (isCreate) this.createErrors = [msg];
                        else this.batchModalErrors = [msg];
                    } finally {
                        this.submittingForm = false;
                    }
                },

                // --- LIVE BOARD REFRESH (KPI + TABLE WITHOUT RELOAD) ---
                async refreshBoard() {
                    const targetEl = document.getElementById('generator-results');
                    if (!targetEl) return;

                    try {
                        const fetchUrl = new URL(window.location.href);
                        fetchUrl.searchParams.set('_live', '1');

                        const response = await fetch(fetchUrl.toString(), {
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-Live-Filter': '1',
                                'Accept': 'text/html',
                            },
                        });

                        if (!response.ok) return;

                        const html = await response.text();
                        targetEl.innerHTML = html;

                        const summaryNode = targetEl.querySelector('[data-cg-summary]');
                        if (summaryNode && summaryNode.dataset.cgSummary) {
                            try {
                                const parsed = JSON.parse(summaryNode.dataset.cgSummary);
                                this.summary = Object.assign({}, this.summary, parsed);
                            } catch (e) {}
                        }

                        if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                            window.Alpine.initTree(targetEl);
                        }
                    } catch (e) {
                        console.error('Refresh board gagal:', e);
                    }
                },

                // --- LIGHTBOX PREVIEW & COPY ERP ---
                openPreview(url, isPdf, title = '') {
                    this.previewUrl = url || '';
                    this.previewIsPdf = !!isPdf;
                    this.previewTitle = title || 'Pratinjau Foto / Gambar CAD';
                    this.previewModal = true;
                },

                closePreview() {
                    this.previewModal = false;
                },

                async copyText(text, message) {
                    try {
                        if (navigator.clipboard && window.isSecureContext) {
                            await navigator.clipboard.writeText(text);
                        } else {
                            const ta = document.createElement('textarea');
                            ta.value = text;
                            ta.style.position = 'fixed';
                            ta.style.opacity = '0';
                            document.body.appendChild(ta);
                            ta.focus();
                            ta.select();
                            document.execCommand('copy');
                            document.body.removeChild(ta);
                        }
                        this.showToast(message || 'Disalin ke clipboard!', 'success');
                    } catch (e) {
                        this.showToast('Gagal menyalin teks ke clipboard.', 'error');
                    }
                },
            };
        };
    </script>
</x-app-layout>
