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
                    <i class="fa-solid fa-box-archive text-sm"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="font-semibold text-sm sm:text-lg text-[#0a2342] tracking-tight leading-tight truncate">
                        Komponen Titipan
                    </h2>
                    <p class="text-[11px] text-slate-500 hidden sm:block truncate">
                        Barang titipan sementara di gudang (terpisah dari Master Komponen)
                    </p>
                </div>
            </div>

            <div class="flex items-center shrink-0 ml-auto">
                @can('transaksi-komponen.create')
                <button type="button"
                        @click="$dispatch('open-consigned-create-modal')"
                        class="px-3 py-1.5 bg-[#0a2342] hover:bg-slate-800 text-white font-medium text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer whitespace-nowrap">
                    <i class="fa-solid fa-plus text-teal-400 text-[11px]"></i>
                    <span>Titip Komponen</span>
                </button>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 space-y-4"
         x-data="consignedComponentPage()">

        {{-- Alert Messages --}}
        @if(session('success'))
            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center space-x-2">
                <i class="fa-solid fa-circle-check text-emerald-600 shrink-0"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif
        @if(session('error'))
            <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold flex items-center space-x-2">
                <i class="fa-solid fa-circle-exclamation text-rose-600 shrink-0"></i>
                <span>{{ session('error') }}</span>
            </div>
        @endif
        @if($errors->any())
            <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
                <p class="font-medium"><i class="fa-solid fa-triangle-exclamation mr-1"></i>Mohon periksa kembali input Anda:</p>
                <ul class="list-disc list-inside ps-3">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Compact KPI Summary Bar --}}
        <div class="grid grid-cols-3 gap-2.5">
            <div class="bg-white rounded-xl py-2.5 px-3.5 border border-slate-200/80 shadow-2xs flex items-center justify-between">
                <span class="text-[11px] font-medium text-slate-500">Dititipkan</span>
                <span class="text-base font-semibold text-blue-700">{{ $summary['active_count'] }}</span>
            </div>
            <div class="bg-white rounded-xl py-2.5 px-3.5 border border-slate-200/80 shadow-2xs flex items-center justify-between">
                <span class="text-[11px] font-medium text-slate-500">Parsial</span>
                <span class="text-base font-semibold text-amber-600">{{ $summary['partial_count'] }}</span>
            </div>
            <div class="bg-white rounded-xl py-2.5 px-3.5 border border-slate-200/80 shadow-2xs flex items-center justify-between">
                <span class="text-[11px] font-medium text-slate-500">Diambil</span>
                <span class="text-base font-semibold text-emerald-600">{{ $summary['picked_up_count'] }}</span>
            </div>
        </div>

        {{-- Search & Filter Bar --}}
        <div class="bg-white rounded-xl p-2.5 sm:p-3 border border-slate-200/80 shadow-2xs">
            <form method="GET" action="{{ route('consigned-components.index') }}" data-live-filter data-live-target="#consigned-results" class="flex items-center gap-2 w-full">
                <div class="relative flex-1 min-w-[130px]">
                    <input type="text"
                           name="search"
                           value="{{ request('search') }}"
                           placeholder="Cari nama komponen, PIC penitip, atau lokasi..."
                           class="w-full pl-8 pr-7 py-1.5 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:outline-none bg-slate-50/50 focus:bg-white transition">
                    <i class="fa-solid fa-magnifying-glass text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 text-[11px] pointer-events-none"></i>
                    <span data-live-spinner class="hidden absolute right-2.5 top-1/2 -translate-y-1/2 text-teal-600 text-xs pointer-events-none">
                        <i class="fa-solid fa-spinner fa-spin"></i>
                    </span>
                </div>

                <div class="w-36 sm:w-48 shrink-0">
                    <select name="status"
                            class="w-full py-1.5 px-2.5 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:outline-none text-slate-700 font-semibold bg-white cursor-pointer">
                        <option value="all" {{ $statusFilter === 'all' ? 'selected' : '' }}>Semua Status</option>
                        <option value="active" {{ $statusFilter === 'active' ? 'selected' : '' }}>Masih di Gudang</option>
                        <option value="stored" {{ $statusFilter === 'stored' ? 'selected' : '' }}>Dititipkan (Utuh)</option>
                        <option value="partial" {{ $statusFilter === 'partial' ? 'selected' : '' }}>Diambil Sebagian</option>
                        <option value="picked_up" {{ $statusFilter === 'picked_up' ? 'selected' : '' }}>Sudah Diambil</option>
                    </select>
                </div>

                @if(request()->hasAny(['search', 'status']))
                    <a href="{{ route('consigned-components.index') }}"
                       data-live-reset
                       class="py-1.5 px-2.5 bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs rounded-lg font-medium transition shrink-0">
                        Reset
                    </a>
                @endif
            </form>
        </div>

        {{-- List Data Komponen Titipan --}}
        <div id="consigned-results">
        @fragment('results')
        <x-pagination-bar :paginator="$items" position="top" />

        {{-- Desktop Table --}}
        <div class="hidden md:block bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-semibold text-slate-500 uppercase tracking-wider">
                        <th class="py-2.5 px-3 w-14">Foto</th>
                        <th class="py-2.5 px-3 w-28">Tanggal</th>
                        <th class="py-2.5 px-3">Nama Komponen</th>
                        <th class="py-2.5 px-3 w-32">Qty (Sisa/Awal)</th>
                        <th class="py-2.5 px-3">Penitip (PIC) &amp; TTD</th>
                        <th class="py-2.5 px-3 w-32">Status</th>
                        <th class="py-2.5 px-3 text-right w-36">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    @forelse($items as $item)
                        @php
                            $badge = $item->status_badge;
                            $detailPayload = [
                                'id' => $item->id,
                                'component_name' => $item->component_name,
                                'initial_quantity' => (float) $item->initial_quantity,
                                'remaining_quantity' => (float) $item->remaining_quantity,
                                'uom' => $item->uom,
                                'storage_note' => $item->storage_note,
                                'photo_url' => $item->photo_url,
                                'is_pdf' => $item->is_pdf_photo,
                                'depositor_name' => $item->depositor_name,
                                'signature_url' => $item->signature_url,
                                'deposited_at' => $item->deposited_at?->format('d M Y'),
                                'creator_name' => $item->creator?->name ?? '-',
                                'status_label' => $badge['label'],
                                'status_class' => $badge['class'],
                                'pickups' => $item->pickups->map(fn ($p) => [
                                    'id' => $p->id,
                                    'quantity_taken' => (float) $p->quantity_taken,
                                    'picker_name' => $p->picker_name,
                                    'signature_url' => $p->signature_url,
                                    'picked_up_at' => $p->picked_up_at?->format('d M Y H:i'),
                                    'notes' => $p->notes,
                                    'recorder_name' => $p->recorder?->name ?? '-',
                                ])->values(),
                            ];
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="py-2 px-3">
                                @if($item->photo_url)
                                    @if($item->is_pdf_photo)
                                        <button type="button" @click="openPhotoModal(@js($item->photo_url), @js($item->component_name), true)" class="w-9 h-9 rounded-lg border border-rose-200 bg-rose-50 text-rose-600 flex flex-col items-center justify-center cursor-pointer hover:ring-2 hover:ring-rose-400 transition" title="Lihat Lampiran PDF">
                                            <i class="fa-solid fa-file-pdf text-sm"></i>
                                        </button>
                                    @else
                                        <button type="button" @click="openPhotoModal(@js($item->photo_url), @js($item->component_name), false)" class="w-9 h-9 rounded-lg overflow-hidden border border-slate-200 bg-slate-100 block cursor-pointer hover:ring-2 hover:ring-teal-500 transition">
                                            <img src="{{ $item->photo_url }}" alt="{{ $item->component_name }}" class="w-full h-full object-cover">
                                        </button>
                                    @endif
                                @else
                                    <div class="w-9 h-9 rounded-lg border border-dashed border-slate-300 bg-slate-50 flex items-center justify-center text-slate-400">
                                        <i class="fa-regular fa-image text-xs"></i>
                                    </div>
                                @endif
                            </td>
                            <td class="py-2 px-3 whitespace-nowrap text-slate-600 font-semibold">
                                {{ $item->deposited_at?->format('d M Y') }}
                            </td>
                            <td class="py-2 px-3">
                                <p class="font-medium text-slate-900 leading-snug">{{ $item->component_name }}</p>
                                @if($item->storage_note)
                                    <p class="text-[10px] text-slate-500"><i class="fa-solid fa-location-dot text-slate-400 mr-1"></i>{{ $item->storage_note }}</p>
                                @endif
                            </td>
                            <td class="py-2 px-3 whitespace-nowrap">
                                <span class="font-semibold text-slate-900">{{ rtrim(rtrim(number_format((float) $item->remaining_quantity, 2, '.', ''), '0'), '.') }}</span>
                                <span class="text-slate-400">/ {{ rtrim(rtrim(number_format((float) $item->initial_quantity, 2, '.', ''), '0'), '.') }} {{ $item->uom }}</span>
                            </td>
                            <td class="py-2 px-3">
                                <div class="flex items-center space-x-2">
                                    @if($item->signature_url)
                                        <img src="{{ $item->signature_url }}" alt="TTD {{ $item->depositor_name }}" class="h-7 w-14 object-contain bg-white border border-slate-200 rounded-md p-0.5 shrink-0">
                                    @endif
                                    <div class="min-w-0">
                                        <p class="font-medium text-slate-800 truncate leading-tight">{{ $item->depositor_name }}</p>
                                        <p class="text-[10px] text-slate-400 truncate">Gudang: {{ $item->creator?->name ?? '-' }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="py-2 px-3">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium border {{ $badge['class'] }}">
                                    {{ $badge['label'] }}
                                </span>
                            </td>
                            <td class="py-2 px-3 text-right space-x-1 whitespace-nowrap">
                                @if((float) $item->remaining_quantity > 0)
                                    @can('transaksi-komponen.create')
                                    <button type="button"
                                            @click="openPickupModal(@js($detailPayload))"
                                            class="px-2.5 py-1 bg-teal-600 hover:bg-teal-700 text-white text-[11px] font-medium rounded-lg transition cursor-pointer">
                                        Ambil
                                    </button>
                                    @endcan
                                @endif
                                <button type="button"
                                        @click="openDetailModal(@js($detailPayload))"
                                        class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-medium rounded-lg transition cursor-pointer">
                                    Detail
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-0">
                                <x-empty-state
                                    icon="fa-solid fa-box-archive"
                                    title="Belum ada komponen titipan"
                                    description="Catat barang titipan sementara yang dititipkan di gudang lengkap dengan foto dan tanda tangan digital."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Mobile Card List --}}
        <div class="block md:hidden space-y-2.5">
            @forelse($items as $item)
                @php
                    $badge = $item->status_badge;
                    $detailPayload = [
                        'id' => $item->id,
                        'component_name' => $item->component_name,
                        'initial_quantity' => (float) $item->initial_quantity,
                        'remaining_quantity' => (float) $item->remaining_quantity,
                        'uom' => $item->uom,
                        'storage_note' => $item->storage_note,
                        'photo_url' => $item->photo_url,
                        'is_pdf' => $item->is_pdf_photo,
                        'depositor_name' => $item->depositor_name,
                        'signature_url' => $item->signature_url,
                        'deposited_at' => $item->deposited_at?->format('d M Y'),
                        'creator_name' => $item->creator?->name ?? '-',
                        'status_label' => $badge['label'],
                        'status_class' => $badge['class'],
                        'pickups' => $item->pickups->map(fn ($p) => [
                            'id' => $p->id,
                            'quantity_taken' => (float) $p->quantity_taken,
                            'picker_name' => $p->picker_name,
                            'signature_url' => $p->signature_url,
                            'picked_up_at' => $p->picked_up_at?->format('d M Y H:i'),
                            'notes' => $p->notes,
                            'recorder_name' => $p->recorder?->name ?? '-',
                        ])->values(),
                    ];
                @endphp
                <div class="bg-white rounded-xl p-3 border border-slate-200/80 shadow-2xs space-y-2">
                    <div class="flex items-start space-x-2.5">
                        @if($item->photo_url)
                            @if($item->is_pdf_photo)
                                <button type="button" @click="openPhotoModal(@js($item->photo_url), @js($item->component_name), true)" class="w-11 h-11 rounded-lg border border-rose-200 bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                                    <i class="fa-solid fa-file-pdf text-base"></i>
                                </button>
                            @else
                                <button type="button" @click="openPhotoModal(@js($item->photo_url), @js($item->component_name), false)" class="w-11 h-11 rounded-lg overflow-hidden border border-slate-200 shrink-0">
                                    <img src="{{ $item->photo_url }}" alt="{{ $item->component_name }}" class="w-full h-full object-cover">
                                </button>
                            @endif
                        @else
                            <div class="w-11 h-11 rounded-lg border border-dashed border-slate-300 bg-slate-50 flex items-center justify-center text-slate-400 shrink-0">
                                <i class="fa-regular fa-image text-xs"></i>
                            </div>
                        @endif
                        <div class="flex-1 min-w-0">
                            <div class="flex items-start justify-between gap-1.5">
                                <h4 class="font-medium text-xs text-slate-900 truncate">{{ $item->component_name }}</h4>
                                <span class="px-2 py-0.5 rounded-full text-[9px] font-medium border shrink-0 {{ $badge['class'] }}">{{ $badge['label'] }}</span>
                            </div>
                            <p class="text-[11px] text-slate-500">{{ $item->deposited_at?->format('d M Y') }} &bull; Sisa: <strong class="text-slate-800">{{ (float) $item->remaining_quantity }}/{{ (float) $item->initial_quantity }} {{ $item->uom }}</strong></p>
                            <p class="text-[11px] text-slate-600">PIC: <strong>{{ $item->depositor_name }}</strong></p>
                        </div>
                    </div>
                    <div class="flex items-center justify-end space-x-1.5 pt-2 border-t border-slate-100">
                        @if((float) $item->remaining_quantity > 0)
                            @can('transaksi-komponen.create')
                            <button type="button" @click="openPickupModal(@js($detailPayload))" class="px-2.5 py-1 bg-teal-600 text-white text-[11px] font-medium rounded-lg">Ambil</button>
                            @endcan
                        @endif
                        <button type="button" @click="openDetailModal(@js($detailPayload))" class="px-2.5 py-1 bg-slate-100 text-slate-700 text-[11px] font-medium rounded-lg">Detail</button>
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-xl border border-slate-200/80">
                    <x-empty-state
                        icon="fa-solid fa-box-archive"
                        title="Belum ada komponen titipan"
                        description="Catat barang titipan sementara yang dititipkan di gudang."
                        class="py-8"
                    />
                </div>
            @endforelse
        </div>

        <x-pagination-bar :paginator="$items" position="bottom" />
        @endfragment
        </div>

        {{-- ===================================================================== --}}
        {{-- MODAL 1: TAMBAH KOMPONEN TITIPAN (COMPACT & CLEAN + KAMERA)           --}}
        {{-- ===================================================================== --}}
        <div x-show="createOpen"
             x-cloak
             @open-consigned-create-modal.window="openCreateModal()"
             @keydown.escape.window="closeCreateModal()"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-3">
            <div class="bg-white rounded-2xl max-w-lg w-full p-5 shadow-xl border border-slate-200 space-y-3 my-4" @click.stop>
                <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900">Titip Komponen Baru</h3>
                        <p class="text-[10px] text-slate-500">Barang titipan sementara (tidak masuk Master Komponen).</p>
                    </div>
                    <button type="button" @click="closeCreateModal()" class="text-slate-400 hover:text-slate-600 p-1 cursor-pointer">
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>
                </div>

                @if($errors->any() && old('_form_type') === 'create')
                    <div class="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-[11px] space-y-0.5">
                        @foreach($errors->all() as $err)
                            <p><i class="fa-solid fa-circle-exclamation mr-1"></i>{{ $err }}</p>
                        @endforeach
                    </div>
                @endif

                <div x-show="createFormError" x-cloak class="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-[11px] font-medium flex items-center gap-1.5">
                    <i class="fa-solid fa-circle-exclamation text-rose-600 shrink-0"></i>
                    <span x-text="createFormError"></span>
                </div>

                <form x-ref="createForm" method="POST" action="{{ route('consigned-components.store') }}" enctype="multipart/form-data" novalidate @submit.prevent="submitCreateForm($event)" class="space-y-3 text-xs">
                    @csrf
                    <input type="hidden" name="_form_type" value="create">
                    <div>
                        <label class="block text-[11px] font-medium text-slate-700 mb-0.5">Nama Komponen <span class="text-rose-500">*</span></label>
                        <input type="text" name="component_name" x-ref="createComponentName" value="{{ old('_form_type') === 'create' ? old('component_name') : '' }}" placeholder="Contoh: Dinamo Wiper 24V" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:outline-none">
                    </div>

                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block text-[11px] font-medium text-slate-700 mb-0.5">Qty <span class="text-rose-500">*</span></label>
                            <input type="number" step="0.01" min="0.01" name="initial_quantity" x-ref="createInitialQty" value="{{ old('_form_type') === 'create' ? old('initial_quantity') : '' }}" placeholder="1" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-slate-700 mb-0.5">Satuan</label>
                            <input type="text" name="uom" value="{{ old('_form_type') === 'create' ? old('uom', 'PCS') : 'PCS' }}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:outline-none uppercase">
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-slate-700 mb-0.5">Tanggal <span class="text-rose-500">*</span></label>
                            <input type="date" name="deposited_at" x-ref="createDepositedAt" value="{{ old('_form_type') === 'create' ? old('deposited_at', date('Y-m-d')) : date('Y-m-d') }}" class="w-full px-2 py-1.5 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[11px] font-medium text-slate-700 mb-0.5">Nama PIC Penitip <span class="text-rose-500">*</span></label>
                            <input type="text" name="depositor_name" x-ref="createDepositorName" value="{{ old('_form_type') === 'create' ? old('depositor_name') : '' }}" placeholder="Nama penitip" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-slate-700 mb-0.5">Lokasi Taro (Opsional)</label>
                            <input type="text" name="storage_note" value="{{ old('_form_type') === 'create' ? old('storage_note') : '' }}" placeholder="Meja Staging / Rak B" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:outline-none">
                        </div>
                    </div>

                    {{-- Foto / Lampiran PDF Barang (Drag & Drop / Pilih File / Kamera Langsung) --}}
                    <div class="space-y-1.5">
                        <label class="block text-[11px] font-medium text-slate-700">Foto / Lampiran PDF Barang (Opsional)</label>
                        <div @dragover.prevent="isDraggingPhoto = true"
                             @dragleave.prevent="isDraggingPhoto = false"
                             @drop.prevent="handlePhotoDrop($event)"
                             :class="isDraggingPhoto ? 'border-teal-500 bg-teal-50/70' : 'border-slate-300 bg-slate-50/60'"
                             class="p-2.5 rounded-xl border border-dashed transition space-y-2">
                            <div class="flex items-center gap-2 flex-wrap">
                                <label class="px-2.5 py-1.5 bg-white hover:bg-slate-100 text-slate-700 text-[11px] font-medium rounded-lg border border-slate-200 cursor-pointer inline-flex items-center space-x-1.5 transition">
                                    <i class="fa-solid fa-folder-open text-slate-500"></i>
                                    <span>Pilih File</span>
                                    <input type="file" name="photo" x-ref="photoFileInput" accept="image/*,application/pdf,.pdf" @change="handlePhotoFile($event)" class="hidden">
                                </label>

                                <button type="button" @click="startCamera()" class="px-2.5 py-1.5 bg-teal-50 hover:bg-teal-100 text-teal-700 text-[11px] font-medium rounded-lg border border-teal-200 cursor-pointer inline-flex items-center space-x-1.5 transition">
                                    <i class="fa-solid fa-camera"></i>
                                    <span>Buka Kamera</span>
                                </button>

                                <span class="text-[10px] text-slate-400">atau seret foto / PDF ke sini</span>

                                <input type="hidden" name="photo_base64" x-ref="photoBase64Input">

                                <template x-if="photoPreviewUrl || photoIsPdf">
                                    <div class="flex items-center space-x-1.5 ml-auto">
                                        <template x-if="photoIsPdf">
                                            <div class="inline-flex items-center gap-1.5 px-2 py-1 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-[10px] font-medium max-w-[150px]">
                                                <i class="fa-solid fa-file-pdf shrink-0"></i>
                                                <span class="truncate" x-text="photoFileName || 'Dokumen.pdf'"></span>
                                            </div>
                                        </template>
                                        <template x-if="!photoIsPdf && photoPreviewUrl">
                                            <img :src="photoPreviewUrl" class="w-8 h-8 rounded-lg object-cover border border-slate-200">
                                        </template>
                                        <button type="button" @click="clearPhoto()" class="text-[10px] font-medium text-rose-600 hover:underline cursor-pointer">Hapus</button>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <p x-show="cameraError" x-cloak class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5" x-text="cameraError"></p>

                        {{-- Live Camera Preview --}}
                        <div x-show="cameraActive" x-transition class="p-2 bg-slate-900 rounded-xl space-y-2">
                            <video x-ref="cameraVideo" autoplay playsinline muted class="w-full max-h-48 object-cover rounded-lg bg-black"></video>
                            <div class="flex items-center justify-end space-x-1.5">
                                <button type="button" @click="stopCamera()" class="px-2.5 py-1 bg-slate-700 text-white text-[11px] font-medium rounded-lg cursor-pointer">Batal</button>
                                <button type="button" @click="capturePhoto()" class="px-3 py-1 bg-teal-500 hover:bg-teal-400 text-slate-950 text-[11px] font-semibold rounded-lg cursor-pointer">
                                    <i class="fa-solid fa-camera mr-1"></i>Jepret Foto
                                </button>
                            </div>
                        </div>
                    </div>

                    {{-- Canvas TTD Digital Penitip (Area Diperbesar h-44) --}}
                    <div class="space-y-1" x-ref="depCanvasWrapper">
                        <div class="flex items-center justify-between">
                            <label class="text-[11px] font-medium text-slate-700">TTD Digital Penitip <span class="text-rose-500">*</span></label>
                            <button type="button" @click="clearCanvas('dep')" class="text-[10px] font-medium text-rose-600 hover:text-rose-700 cursor-pointer">
                                <i class="fa-solid fa-eraser mr-0.5"></i>Bersihkan
                            </button>
                        </div>
                        <div class="relative border border-dashed rounded-xl bg-white overflow-hidden touch-none transition"
                             :class="depSigError ? 'border-rose-400 ring-2 ring-rose-100' : 'border-slate-300'">
                            <span x-show="!canvases.dep.hasStroke"
                                  class="pointer-events-none absolute inset-0 flex items-center justify-center text-xs text-slate-300 select-none">
                                Tanda tangan di sini
                            </span>
                            <canvas x-ref="depCanvas" width="480" height="180" class="w-full h-44 bg-white cursor-crosshair block"></canvas>
                        </div>
                        <input type="hidden" name="signature_data" x-ref="depSignatureInput">
                        <p x-show="depSigError" class="text-[11px] text-rose-600 font-medium" x-text="depSigError"></p>
                    </div>

                    <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-100">
                        <button type="button" @click="closeCreateModal()" class="px-3 py-1.5 text-xs font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer">Batal</button>
                        <button type="submit" class="px-4 py-1.5 text-xs font-medium text-white bg-[#0a2342] hover:bg-slate-800 rounded-lg shadow-xs cursor-pointer">Simpan Titipan</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- ===================================================================== --}}
        {{-- MODAL 2: AMBIL BARANG TITIPAN (PARSIAL / PENUH) + TTD DIGITAL         --}}
        {{-- ===================================================================== --}}
        <div x-show="pickupOpen"
             x-cloak
             @keydown.escape.window="pickupOpen = false"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-3">
            <div class="bg-white rounded-2xl max-w-lg w-full p-5 shadow-xl border border-slate-200 space-y-3 my-4" @click.stop>
                <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900">Pengambilan Titipan</h3>
                        <p class="text-[11px] text-slate-500" x-text="selectedItem ? selectedItem.component_name : ''"></p>
                    </div>
                    <button type="button" @click="pickupOpen = false" class="text-slate-400 hover:text-slate-600 p-1 cursor-pointer">
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>
                </div>

                <div x-show="pickupFormError" x-cloak class="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-[11px] font-medium flex items-center gap-1.5">
                    <i class="fa-solid fa-circle-exclamation text-rose-600 shrink-0"></i>
                    <span x-text="pickupFormError"></span>
                </div>

                <form x-ref="pickupForm" method="POST" :action="selectedItem ? '{{ url('/komponen-titipan') }}/' + selectedItem.id + '/pickup' : '#'" novalidate @submit.prevent="submitPickupForm($event)" class="space-y-3 text-xs">
                    @csrf
                    <div class="py-2 px-3 rounded-xl bg-teal-50/70 border border-teal-200 flex items-center justify-between">
                        <span class="text-teal-800 font-semibold text-[11px]">Sisa Tersedia:</span>
                        <span class="font-semibold text-teal-900 text-xs" x-text="selectedItem ? (selectedItem.remaining_quantity + ' ' + selectedItem.uom) : ''"></span>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <div class="flex items-center justify-between mb-0.5">
                                <label class="text-[11px] font-medium text-slate-700">Qty Diambil <span class="text-rose-500">*</span></label>
                                <button type="button" @click="pickupQty = selectedItem ? selectedItem.remaining_quantity : 0" class="text-[10px] font-medium text-teal-700 hover:underline cursor-pointer">Semua</button>
                            </div>
                            <input type="number" step="0.01" min="0.01" :max="selectedItem ? selectedItem.remaining_quantity : ''" name="quantity_taken" x-ref="pickupQtyInput" x-model="pickupQty" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-slate-700 mb-0.5">Nama Pengambil <span class="text-rose-500">*</span></label>
                            <input type="text" name="picker_name" x-ref="pickupPickerName" placeholder="Nama PIC pengambil" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:outline-none">
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-medium text-slate-700 mb-0.5">Catatan (Opsional)</label>
                        <input type="text" name="notes" placeholder="Misal: Diambil sebagian untuk unit #12" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:outline-none">
                    </div>

                    {{-- Canvas TTD Digital Pengambil (Area Diperbesar h-44) --}}
                    <div class="space-y-1" x-ref="pickCanvasWrapper">
                        <div class="flex items-center justify-between">
                            <label class="text-[11px] font-medium text-slate-700">TTD Digital Pengambil <span class="text-rose-500">*</span></label>
                            <button type="button" @click="clearCanvas('pick')" class="text-[10px] font-medium text-rose-600 hover:text-rose-700 cursor-pointer">
                                <i class="fa-solid fa-eraser mr-0.5"></i>Bersihkan
                            </button>
                        </div>
                        <div class="relative border border-dashed rounded-xl bg-white overflow-hidden touch-none transition"
                             :class="pickSigError ? 'border-rose-400 ring-2 ring-rose-100' : 'border-slate-300'">
                            <span x-show="!canvases.pick.hasStroke"
                                  class="pointer-events-none absolute inset-0 flex items-center justify-center text-xs text-slate-300 select-none">
                                Tanda tangan di sini
                            </span>
                            <canvas x-ref="pickCanvas" width="480" height="180" class="w-full h-44 bg-white cursor-crosshair block"></canvas>
                        </div>
                        <input type="hidden" name="signature_data" x-ref="pickSignatureInput">
                        <p x-show="pickSigError" class="text-[11px] text-rose-600 font-medium" x-text="pickSigError"></p>
                    </div>

                    <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-100">
                        <button type="button" @click="pickupOpen = false" class="px-3 py-1.5 text-xs font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer">Batal</button>
                        <button type="submit" class="px-4 py-1.5 text-xs font-medium text-white bg-teal-600 hover:bg-teal-700 rounded-lg shadow-xs cursor-pointer">Konfirmasi Ambil</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- ===================================================================== --}}
        {{-- MODAL 3: DETAIL RIWAYAT (COMPACT TIMELINE GAYA WR)                    --}}
        {{-- ===================================================================== --}}
        <div x-show="detailOpen"
             x-cloak
             @keydown.escape.window="detailOpen = false"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-3">
            <div class="bg-white rounded-2xl max-w-xl w-full p-4 shadow-xl border border-slate-200 space-y-3 my-4" @click.stop x-show="selectedItem">
                <div class="flex items-start justify-between border-b border-slate-100 pb-2">
                    <div>
                        <div class="flex items-center space-x-2">
                            <h3 class="text-sm font-semibold text-slate-900" x-text="selectedItem?.component_name"></h3>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-medium border" :class="selectedItem?.status_class" x-text="selectedItem?.status_label"></span>
                        </div>
                        <p class="text-[11px] text-slate-500">
                            Sisa: <strong x-text="selectedItem ? (selectedItem.remaining_quantity + ' / ' + selectedItem.initial_quantity + ' ' + selectedItem.uom) : ''"></strong>
                            <span x-show="selectedItem?.storage_note" x-text="' â€¢ ' + selectedItem?.storage_note"></span>
                        </p>
                    </div>
                    <button type="button" @click="detailOpen = false" class="text-slate-400 hover:text-slate-600 p-1 cursor-pointer">
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>
                </div>

                {{-- Info Penitip & Foto --}}
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 bg-slate-50 rounded-xl p-3 border border-slate-200/70">
                    <div class="flex items-center justify-center">
                        <template x-if="selectedItem?.photo_url && selectedItem?.is_pdf">
                            <button type="button" @click="openPhotoModal(selectedItem.photo_url, selectedItem.component_name, true)" class="w-full h-24 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 flex flex-col items-center justify-center gap-1 cursor-pointer transition">
                                <i class="fa-solid fa-file-pdf text-2xl"></i>
                                <span class="text-[10px] font-medium">Lihat Lampiran PDF</span>
                            </button>
                        </template>
                        <template x-if="selectedItem?.photo_url && !selectedItem?.is_pdf">
                            <img :src="selectedItem.photo_url" class="max-h-24 rounded-lg border border-slate-200 object-contain bg-white cursor-pointer" @click="openPhotoModal(selectedItem.photo_url, selectedItem.component_name, false)">
                        </template>
                        <template x-if="!selectedItem?.photo_url">
                            <div class="w-full h-20 rounded-lg border border-dashed border-slate-300 flex items-center justify-center text-slate-400 text-[11px]">Tanpa Foto</div>
                        </template>
                    </div>
                    <div class="sm:col-span-2 flex flex-col justify-between space-y-1.5 text-xs">
                        <div>
                            <span class="text-[10px] font-medium uppercase text-blue-700 bg-blue-50 px-2 py-0.5 rounded-full border border-blue-200">1. Informasi Penitipan</span>
                            <p class="mt-1 text-slate-700">Tanggal: <strong x-text="selectedItem?.deposited_at"></strong> &bull; PIC: <strong x-text="selectedItem?.depositor_name"></strong></p>
                            <p class="text-slate-500 text-[11px]">Diterima Petugas: <span x-text="selectedItem?.creator_name"></span></p>
                        </div>
                        <div class="flex items-center space-x-2">
                            <span class="text-[10px] font-medium text-slate-400 uppercase">TTD Penitip:</span>
                            <img x-show="selectedItem?.signature_url" :src="selectedItem?.signature_url" class="h-10 bg-white border border-slate-200 rounded-md p-0.5 object-contain">
                        </div>
                    </div>
                </div>

                {{-- Timeline Riwayat Pengambilan --}}
                <div class="space-y-2">
                    <h4 class="text-[11px] font-semibold text-slate-700 uppercase tracking-wider">2. Riwayat Pengambilan (Parsial / Penuh)</h4>
                    <template x-if="!selectedItem?.pickups || selectedItem.pickups.length === 0">
                        <div class="p-3 rounded-xl border border-dashed border-slate-200 text-center text-[11px] text-slate-400">
                            Belum ada pengambilan. Barang masih utuh di gudang.
                        </div>
                    </template>
                    <div class="space-y-2 max-h-52 overflow-y-auto pr-1" x-show="selectedItem?.pickups?.length > 0">
                        <template x-for="p in selectedItem?.pickups || []" :key="p.id">
                            <div class="p-2.5 rounded-xl border border-slate-200 bg-white flex items-center justify-between gap-2.5 text-xs">
                                <div class="space-y-0.5 min-w-0">
                                    <div class="flex items-center space-x-1.5">
                                        <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-medium text-[10px]" x-text="'-' + p.quantity_taken + ' ' + selectedItem.uom"></span>
                                        <span class="font-medium text-slate-900" x-text="p.picker_name"></span>
                                    </div>
                                    <p class="text-[10px] text-slate-500" x-text="p.picked_up_at + ' â€¢ Petugas: ' + p.recorder_name"></p>
                                    <p x-show="p.notes" class="text-[10px] text-slate-600 italic" x-text="'Catatan: ' + p.notes"></p>
                                </div>
                                <div class="shrink-0 text-right">
                                    <span class="block text-[9px] font-medium text-slate-400 uppercase mb-0.5">TTD Pengambil</span>
                                    <img :src="p.signature_url" class="h-9 w-20 object-contain border border-slate-200 rounded-md bg-slate-50 p-0.5">
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        {{-- MODAL 4: LIGHTBOX FOTO & PDF --}}
        <div x-show="photoModal.open"
             x-cloak
             @keydown.escape.window="photoModal.open = false"
             @click="photoModal.open = false"
             class="fixed inset-0 z-[60] bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="w-full bg-white rounded-2xl p-3 space-y-2" :class="photoModal.isPdf ? 'max-w-3xl' : 'max-w-lg'" @click.stop>
                <div class="flex items-center justify-between gap-2">
                    <h4 class="text-xs font-medium text-slate-900 truncate" x-text="photoModal.title"></h4>
                    <div class="flex items-center gap-2 shrink-0">
                        <a x-show="photoModal.isPdf" :href="photoModal.url" target="_blank" class="text-[11px] font-medium text-blue-600 hover:underline">
                            <i class="fa-solid fa-arrow-up-right-from-square mr-1"></i>Tab Baru
                        </a>
                        <button type="button" @click="photoModal.open = false" class="text-slate-400 hover:text-slate-700 cursor-pointer"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                </div>
                <template x-if="photoModal.isPdf">
                    <iframe :src="photoModal.url" class="w-full h-[75vh] rounded-xl border border-slate-200 bg-slate-50"></iframe>
                </template>
                <template x-if="!photoModal.isPdf">
                    <img :src="photoModal.url" class="w-full max-h-[70vh] object-contain rounded-xl bg-slate-100">
                </template>
            </div>
        </div>
    </div>

    <script>
    function consignedComponentPage() {
        return {
            createOpen: {{ ($errors->any() && old('_form_type') === 'create') ? 'true' : 'false' }},
            pickupOpen: false,
            detailOpen: false,
            selectedItem: null,
            pickupQty: '',
            createFormError: '',
            pickupFormError: '',
            depSigError: '',
            pickSigError: '',
            photoPreviewUrl: '',
            photoIsPdf: false,
            photoFileName: '',
            isDraggingPhoto: false,
            cameraActive: false,
            cameraError: '',
            cameraStream: null,
            photoModal: { open: false, url: '', title: '', isPdf: false },
            canvases: {
                dep: { bound: false, hasStroke: false, drawing: false },
                pick: { bound: false, hasStroke: false, drawing: false }
            },

            init() {
                if (this.createOpen) {
                    this.$nextTick(() => {
                        this.initCanvas('dep', this.$refs.depCanvas);
                    });
                }
            },

            openCreateModal() {
                this.createOpen = true;
                this.createFormError = '';
                this.depSigError = '';
                this.cameraError = '';
                this.clearPhoto();
                this.$nextTick(() => {
                    this.initCanvas('dep', this.$refs.depCanvas);
                    this.clearCanvas('dep');
                });
            },

            closeCreateModal() {
                this.stopCamera();
                this.createOpen = false;
            },

            handlePhotoFile(e) {
                const file = e.target.files?.[0];
                if (!file) return;
                this.processSelectedPhotoFile(file);
            },

            handlePhotoDrop(e) {
                this.isDraggingPhoto = false;
                const file = e.dataTransfer?.files?.[0];
                if (!file) return;

                try {
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    if (this.$refs.photoFileInput) {
                        this.$refs.photoFileInput.files = dt.files;
                    }
                } catch (_) {}

                this.processSelectedPhotoFile(file);
            },

            processSelectedPhotoFile(file) {
                this.stopCamera();
                this.cameraError = '';
                this.createFormError = '';
                const isPdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');
                const isImg = file.type.startsWith('image/');
                if (!isPdf && !isImg) {
                    this.createFormError = 'Format file harus berupa gambar atau PDF.';
                    this.clearPhoto();
                    return;
                }
                if (this.$refs.photoBase64Input) this.$refs.photoBase64Input.value = '';
                this.photoIsPdf = isPdf;
                this.photoFileName = file.name;
                this.photoPreviewUrl = isPdf ? '' : URL.createObjectURL(file);
            },

            async startCamera() {
                this.cameraError = '';
                if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                    this.cameraError = 'Kamera langsung tidak tersedia di browser/koneksi ini (butuh HTTPS atau localhost). Silakan gunakan tombol "Pilih File".';
                    return;
                }

                try {
                    try {
                        this.cameraStream = await navigator.mediaDevices.getUserMedia({
                            video: { facingMode: { ideal: 'environment' } }
                        });
                    } catch (envErr) {
                        this.cameraStream = await navigator.mediaDevices.getUserMedia({ video: true });
                    }

                    this.cameraActive = true;
                    this.$nextTick(async () => {
                        if (this.$refs.cameraVideo) {
                            this.$refs.cameraVideo.srcObject = this.cameraStream;
                            try {
                                await this.$refs.cameraVideo.play();
                            } catch (_) {}
                        }
                    });
                } catch (err) {
                    this.cameraError = 'Gagal membuka kamera (' + (err?.name || 'izin ditolak/kamera tidak ditemukan') + '). Pastikan izin kamera diaktifkan atau gunakan "Pilih File".';
                }
            },

            capturePhoto() {
                const video = this.$refs.cameraVideo;
                if (!video) return;
                const canvas = document.createElement('canvas');
                canvas.width = video.videoWidth || 640;
                canvas.height = video.videoHeight || 480;
                canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
                const dataUrl = canvas.toDataURL('image/jpeg', 0.85);
                if (this.$refs.photoFileInput) this.$refs.photoFileInput.value = '';
                if (this.$refs.photoBase64Input) this.$refs.photoBase64Input.value = dataUrl;
                this.photoIsPdf = false;
                this.photoFileName = '';
                this.photoPreviewUrl = dataUrl;
                this.stopCamera();
            },

            stopCamera() {
                if (this.cameraStream) {
                    this.cameraStream.getTracks().forEach((t) => t.stop());
                    this.cameraStream = null;
                }
                this.cameraActive = false;
            },

            clearPhoto() {
                this.stopCamera();
                this.cameraError = '';
                this.photoPreviewUrl = '';
                this.photoIsPdf = false;
                this.photoFileName = '';
                this.isDraggingPhoto = false;
                if (this.$refs.photoFileInput) this.$refs.photoFileInput.value = '';
                if (this.$refs.photoBase64Input) this.$refs.photoBase64Input.value = '';
            },

            openPickupModal(item) {
                this.selectedItem = item;
                this.pickupQty = item.remaining_quantity;
                this.pickupFormError = '';
                this.pickSigError = '';
                this.pickupOpen = true;
                this.$nextTick(() => {
                    this.initCanvas('pick', this.$refs.pickCanvas);
                    this.clearCanvas('pick');
                });
            },

            openDetailModal(item) {
                this.selectedItem = item;
                this.detailOpen = true;
            },

            openPhotoModal(url, title, isPdf = false) {
                this.photoModal = { open: true, url, title, isPdf: Boolean(isPdf) };
            },

            syncCanvasSignature(key) {
                const canvas = key === 'dep' ? this.$refs.depCanvas : this.$refs.pickCanvas;
                const input = key === 'dep' ? this.$refs.depSignatureInput : this.$refs.pickSignatureInput;
                if (canvas && input && this.canvases[key].hasStroke) {
                    input.value = canvas.toDataURL('image/png');
                }
            },

            initCanvas(key, canvas) {
                if (!canvas || this.canvases[key].bound) return;
                const state = this.canvases[key];
                const ctx = canvas.getContext('2d');
                ctx.lineWidth = 2.6;
                ctx.lineCap = 'round';
                ctx.lineJoin = 'round';
                ctx.strokeStyle = '#0f172a';

                const getPos = (e) => {
                    const rect = canvas.getBoundingClientRect();
                    const w = rect.width || canvas.width;
                    const h = rect.height || canvas.height;
                    return {
                        x: (e.clientX - rect.left) * (canvas.width / w),
                        y: (e.clientY - rect.top) * (canvas.height / h)
                    };
                };

                canvas.addEventListener('pointerdown', (e) => {
                    try { canvas.setPointerCapture(e.pointerId); } catch (_) {}
                    state.drawing = true;
                    state.hasStroke = true;
                    if (key === 'dep') this.depSigError = '';
                    if (key === 'pick') this.pickSigError = '';
                    const pos = getPos(e);
                    ctx.beginPath();
                    ctx.moveTo(pos.x, pos.y);
                    ctx.lineTo(pos.x + 0.01, pos.y + 0.01);
                    ctx.stroke();
                });

                canvas.addEventListener('pointermove', (e) => {
                    if (!state.drawing) return;
                    state.hasStroke = true;
                    const pos = getPos(e);
                    ctx.lineTo(pos.x, pos.y);
                    ctx.stroke();
                });

                const stop = () => {
                    if (state.drawing) {
                        state.drawing = false;
                        this.syncCanvasSignature(key);
                    }
                };
                canvas.addEventListener('pointerup', stop);
                canvas.addEventListener('pointercancel', stop);
                canvas.addEventListener('pointerleave', stop);
                state.bound = true;
            },

            clearCanvas(key) {
                const canvas = key === 'dep' ? this.$refs.depCanvas : this.$refs.pickCanvas;
                const input = key === 'dep' ? this.$refs.depSignatureInput : this.$refs.pickSignatureInput;
                if (!canvas) return;
                const ctx = canvas.getContext('2d');
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                this.canvases[key].hasStroke = false;
                if (input) input.value = '';
            },

            focusMissingField(el, message, isPickup = false) {
                if (isPickup) {
                    this.pickupFormError = message;
                } else {
                    this.createFormError = message;
                }
                if (el) {
                    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    if (typeof el.focus === 'function') {
                        el.focus({ preventScroll: true });
                    }
                }
            },

            submitCreateForm(e) {
                this.createFormError = '';
                this.depSigError = '';

                const compEl = this.$refs.createComponentName;
                if (!compEl || !compEl.value.trim()) {
                    this.focusMissingField(compEl, 'Nama Komponen wajib diisi.');
                    return;
                }

                const qtyEl = this.$refs.createInitialQty;
                const qtyVal = parseFloat(qtyEl?.value || '0');
                if (!qtyEl || isNaN(qtyVal) || qtyVal <= 0) {
                    this.focusMissingField(qtyEl, 'Qty wajib diisi lebih dari 0.');
                    return;
                }

                const dateEl = this.$refs.createDepositedAt;
                if (!dateEl || !dateEl.value) {
                    this.focusMissingField(dateEl, 'Tanggal wajib diisi.');
                    return;
                }

                const picEl = this.$refs.createDepositorName;
                if (!picEl || !picEl.value.trim()) {
                    this.focusMissingField(picEl, 'Nama PIC Penitip wajib diisi.');
                    return;
                }

                if (!this.canvases.dep.hasStroke) {
                    this.depSigError = 'TTD digital penitip wajib diisi.';
                    this.focusMissingField(this.$refs.depCanvasWrapper, 'TTD Digital Penitip wajib diisi.');
                    return;
                }

                this.syncCanvasSignature('dep');
                if (!this.$refs.depSignatureInput.value) {
                    this.depSigError = 'TTD digital penitip gagal terbaca. Silakan tanda tangan ulang.';
                    this.focusMissingField(this.$refs.depCanvasWrapper, 'Silakan lengkapi TTD Digital Penitip.');
                    return;
                }

                this.$refs.createForm.submit();
            },

            submitPickupForm(e) {
                this.pickupFormError = '';
                this.pickSigError = '';

                const qtyEl = this.$refs.pickupQtyInput;
                const qtyVal = parseFloat(qtyEl?.value || '0');
                const maxQty = parseFloat(this.selectedItem?.remaining_quantity || '0');
                if (!qtyEl || isNaN(qtyVal) || qtyVal <= 0) {
                    this.focusMissingField(qtyEl, 'Qty Diambil wajib diisi lebih dari 0.', true);
                    return;
                }
                if (maxQty > 0 && qtyVal > maxQty) {
                    this.focusMissingField(qtyEl, 'Qty Diambil melebihi sisa titipan (' + maxQty + ').', true);
                    return;
                }

                const pickerEl = this.$refs.pickupPickerName;
                if (!pickerEl || !pickerEl.value.trim()) {
                    this.focusMissingField(pickerEl, 'Nama Pengambil wajib diisi.', true);
                    return;
                }

                if (!this.canvases.pick.hasStroke) {
                    this.pickSigError = 'TTD digital pengambil wajib diisi.';
                    this.focusMissingField(this.$refs.pickCanvasWrapper, 'TTD Digital Pengambil wajib diisi.', true);
                    return;
                }

                this.syncCanvasSignature('pick');
                this.$refs.pickupForm.submit();
            }
        };
    }
    </script>
</x-app-layout>
