{{-- POP-UP 1: AJUKAN KOMPONEN BARU (MULTI-KOMPONEN + SPLIT-VIEW LIVE RADAR KEMIRIPAN) --}}
@can('generator-komponen.create')
<div x-show="createModalOpen"
     x-cloak
     style="display: none;"
     :class="{ 'pointer-events-none': !createModalOpen }"
     class="fixed inset-0 z-50 overflow-y-auto"
     role="dialog"
     aria-modal="true"
     aria-labelledby="cg-create-modal-title">

    {{-- Backdrop --}}
    <div x-show="createModalOpen"
         x-transition:enter="ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 bg-slate-950/70 backdrop-blur-xs transition-opacity"
         @click="closeCreateModal()"></div>

    <div class="flex min-h-full items-center justify-center p-2.5 sm:p-4">
        <div x-show="createModalOpen"
             x-transition:enter="ease-out duration-200"
             x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             class="relative w-full sm:max-w-3xl lg:max-w-6xl sm:my-4 rounded-3xl bg-slate-100 text-left shadow-2xl border border-slate-200 flex flex-col max-h-[92vh] overflow-hidden">

            <form x-ref="createBatchForm"
                  method="POST"
                  action="{{ route('component-generators.store') }}"
                  enctype="multipart/form-data"
                  data-cg-ajax-form="create"
                  @submit.prevent="handleModalFormSubmit($event)"
                  @change="handlePhotoInputChange($event)"
                  class="flex flex-col max-h-[92vh] overflow-hidden">
                @csrf

                {{-- Sticky Header --}}
                <div class="px-5 py-3.5 bg-white border-b border-slate-200/90 flex items-center justify-between gap-3 shrink-0">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-700 flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-wand-magic-sparkles text-sm"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <h3 id="cg-create-modal-title" class="font-bold text-sm sm:text-base text-[#0a2342] truncate">
                                    Ajukan Pembuatan Komponen Baru
                                </h3>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 border border-indigo-200 shrink-0"
                                      x-text="createRows.length + ' Komponen'"></span>
                            </div>
                            <p class="text-[11px] text-slate-500 truncate">
                                Tahap 1 (Gudang): Sistem memindai kemiripan Nama, Dimensi (sama &amp; mirip), serta Bahan secara live sebelum diajukan
                            </p>
                        </div>
                    </div>
                    <button type="button"
                            @click="closeCreateModal()"
                            class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center transition shrink-0 cursor-pointer"
                            title="Tutup">
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>
                </div>

                {{-- SPLIT-VIEW BODY: KIRI (FORM INPUT 58%) | KANAN (LIVE RADAR DATABASE 42% STICKY) --}}
                <div class="flex-1 min-h-0 flex flex-col lg:flex-row overflow-hidden">

                    {{-- KOLOM KIRI: FORM MULTI-KOMPONEN --}}
                    <div x-ref="createFormScroll" class="w-full lg:w-[58%] overflow-y-auto p-4 sm:p-5 space-y-4">
                        {{-- Banner Error Validasi / Upload AJAX --}}
                        <template x-if="createErrors.length > 0">
                            <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
                                <p class="font-bold flex items-center gap-1.5">
                                    <i class="fa-solid fa-triangle-exclamation text-rose-600"></i>
                                    <span>Mohon periksa kembali input Anda:</span>
                                </p>
                                <ul class="list-disc list-inside ps-2 space-y-0.5">
                                    <template x-for="(errMsg, eIdx) in createErrors" :key="eIdx">
                                        <li x-text="errMsg"></li>
                                    </template>
                                </ul>
                            </div>
                        </template>

                        {{-- Daftar Komponen Multi-Baris --}}
                        <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-4 space-y-3.5">
                            <div class="border-b border-slate-100 pb-2">
                                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800">Daftar Komponen yang Diajukan</h4>
                                <p class="text-[11px] text-slate-500">Semua kolom bertanda <span class="text-rose-500 font-bold">*</span> wajib diisi. Gunakan tombol <strong>+ Tambah Komponen</strong> di kiri bawah untuk menambah baris.</p>
                            </div>

                            <div class="space-y-3.5">
                                <template x-for="(row, idx) in createRows" :key="row._key">
                                    <div @click="setActiveRow(row)"
                                         @focusin="setActiveRow(row)"
                                         class="p-3.5 rounded-2xl border transition space-y-3"
                                         :class="activeRowKey === row._key
                                            ? 'bg-indigo-50/30 border-indigo-300 ring-2 ring-indigo-500/15'
                                            : 'bg-slate-50/90 border-slate-200 hover:border-slate-300'">

                                        {{-- Header Baris + Pill Status Kemiripan --}}
                                        <div class="flex items-center justify-between gap-2 flex-wrap">
                                            <div class="flex items-center gap-2">
                                                <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-lg"
                                                      :class="activeRowKey === row._key ? 'bg-indigo-600 text-white' : 'bg-indigo-100 text-indigo-900'"
                                                      x-text="'Komponen #' + (idx + 1)"></span>

                                                <template x-if="getRowRadarStatus(row).level === 'loading'">
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                        <i class="fa-solid fa-spinner fa-spin text-[9px]"></i>
                                                        <span>Memeriksa DB...</span>
                                                    </span>
                                                </template>
                                                <template x-if="getRowRadarStatus(row).level === 'safe'">
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                        <i class="fa-solid fa-circle-check text-[9px]"></i>
                                                        <span>Aman (0 Mirip)</span>
                                                    </span>
                                                </template>
                                                <template x-if="getRowRadarStatus(row).level === 'medium'">
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-300">
                                                        <i class="fa-solid fa-triangle-exclamation text-[9px]"></i>
                                                        <span x-text="getRowRadarStatus(row).label"></span>
                                                    </span>
                                                </template>
                                                <template x-if="getRowRadarStatus(row).level === 'high'">
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-300">
                                                        <i class="fa-solid fa-bell text-[9px]"></i>
                                                        <span x-text="getRowRadarStatus(row).label"></span>
                                                    </span>
                                                </template>
                                            </div>

                                            <button type="button"
                                                    x-show="createRows.length > 1"
                                                    @click.stop="removeCreateRow(idx)"
                                                    class="text-[11px] font-semibold text-rose-600 hover:text-rose-800 cursor-pointer">
                                                <i class="fa-solid fa-trash-can mr-1"></i>Hapus Baris
                                            </button>
                                        </div>

                                        {{-- Baris 1: Nama Komponen & Jenis Bahan --}}
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                            <div>
                                                <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                                                    Nama Komponen <span class="text-rose-500">*</span>
                                                </label>
                                                <input type="text"
                                                       :name="`items[${idx}][requested_name]`"
                                                       x-model="row.requested_name"
                                                       @input="scheduleSimilarityCheck(row)"
                                                       required
                                                       placeholder="Contoh: Bracket Dudukan Silinder Hoist"
                                                       class="w-full px-3 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                            </div>

                                            <div class="relative" @click.away="row.materialOpen = false">
                                                <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                                                    Jenis Bahan <span class="text-rose-500">*</span>
                                                </label>
                                                <div class="relative">
                                                    <input type="text"
                                                           :name="`items[${idx}][material_type]`"
                                                           x-model="row.material_type"
                                                           @focus="row.materialOpen = true; row.materialHighlightIdx = 0"
                                                           @input="row.materialOpen = true; row.materialHighlightIdx = 0; scheduleSimilarityCheck(row)"
                                                           @keydown.arrow-down.prevent="moveMaterialHighlight(row, 1)"
                                                           @keydown.arrow-up.prevent="moveMaterialHighlight(row, -1)"
                                                           @keydown.enter="handleMaterialEnter(row, $event)"
                                                           @keydown.escape.stop="row.materialOpen = false"
                                                           autocomplete="off"
                                                           required
                                                           placeholder="Pilih atau ketik bahan (mis. Plat Baja SS400)"
                                                           class="w-full pl-3 pr-8 py-1.5 text-xs bg-white border border-slate-300 rounded-lg hover:border-slate-400 focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500 focus:outline-none transition">
                                                    <button type="button"
                                                            @mousedown.prevent="row.materialOpen = !row.materialOpen; row.materialHighlightIdx = 0"
                                                            tabindex="-1"
                                                            class="absolute inset-y-0 right-0 px-2.5 flex items-center text-slate-400 hover:text-indigo-600 cursor-pointer"
                                                            title="Pilih dari daftar jenis bahan">
                                                        <i class="fa-solid fa-chevron-down text-[10px] transition-transform duration-150"
                                                           :class="row.materialOpen ? 'rotate-180 text-indigo-600' : ''"></i>
                                                    </button>
                                                </div>

                                                <div x-show="row.materialOpen"
                                                     x-cloak
                                                     x-transition:enter="transition ease-out duration-100"
                                                     x-transition:enter-start="opacity-0 -translate-y-1"
                                                     x-transition:enter-end="opacity-100 translate-y-0"
                                                     x-transition:leave="transition ease-in duration-75"
                                                     x-transition:leave-start="opacity-100"
                                                     x-transition:leave-end="opacity-0"
                                                     class="absolute left-0 right-0 mt-1 z-30 bg-white border border-slate-200 rounded-xl shadow-xl max-h-52 overflow-y-auto p-1 space-y-0.5">
                                                    <template x-for="(mat, mIdx) in filteredMaterialSuggestions(row.material_type)" :key="mat">
                                                        <button type="button"
                                                                @mouseenter="row.materialHighlightIdx = mIdx"
                                                                @mousedown.prevent="selectMaterialSuggestion(row, mat)"
                                                                class="w-full text-left px-2.5 py-1.5 rounded-lg text-xs flex items-center justify-between gap-2 transition cursor-pointer"
                                                                :class="row.material_type === mat
                                                                    ? 'bg-indigo-50 text-indigo-900 font-bold'
                                                                    : (row.materialHighlightIdx === mIdx ? 'bg-slate-100 text-slate-900' : 'text-slate-700 hover:bg-slate-50')">
                                                            <span x-text="mat" class="truncate"></span>
                                                            <i x-show="row.material_type === mat" class="fa-solid fa-check text-[10px] text-indigo-600 shrink-0"></i>
                                                        </button>
                                                    </template>
                                                    <div x-show="filteredMaterialSuggestions(row.material_type).length === 0 && (row.material_type || '').trim() !== ''"
                                                         class="px-2.5 py-2 text-[11px] text-slate-500 flex items-center justify-between gap-2">
                                                        <span class="truncate">Bahan custom: <strong class="text-slate-800" x-text="row.material_type.trim()"></strong></span>
                                                        <button type="button"
                                                                @mousedown.prevent="row.materialOpen = false; scheduleSimilarityCheck(row)"
                                                                class="px-2 py-0.5 rounded-md bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold text-[10px] shrink-0 cursor-pointer">
                                                            Pakai
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        {{-- Baris 2: Kategori Komponen, Tipe Sub Assembly, & Untuk Unit (Semua Wajib) --}}
                                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                            <div>
                                                <div class="flex items-center justify-between mb-1">
                                                    <label class="text-[11px] font-semibold text-slate-700">
                                                        Kategori <span class="text-rose-500">*</span>
                                                    </label>
                                                    @if (auth()->user()?->hasAnyRole(['admin_gudang', 'supervisor']))
                                                        <a href="{{ route('admin.generator-settings.index', ['tab' => 'category']) }}"
                                                           target="_blank"
                                                           class="text-[10px] font-semibold text-teal-600 hover:underline">
                                                            Kelola &rarr;
                                                        </a>
                                                    @endif
                                                </div>
                                                <select :name="`items[${idx}][category]`"
                                                        x-model="row.category"
                                                        data-smart-placeholder="Cari kategori komponen..."
                                                        required
                                                        class="w-full px-3 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                                    <option value="">-- Pilih Kategori --</option>
                                                    @foreach ($categories as $catKey => $catLabel)
                                                        <option value="{{ $catKey }}">{{ $catLabel }}</option>
                                                    @endforeach
                                                </select>
                                            </div>

                                            <div>
                                                <div class="flex items-center justify-between mb-1">
                                                    <label class="text-[11px] font-semibold text-slate-700">
                                                        Tipe Sub Assembly <span class="text-rose-500">*</span>
                                                    </label>
                                                    @if (auth()->user()?->hasAnyRole(['admin_gudang', 'supervisor']))
                                                        <a href="{{ route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'sub_assembly']) }}"
                                                           target="_blank"
                                                           class="text-[10px] font-semibold text-indigo-600 hover:underline">
                                                            Kelola &rarr;
                                                        </a>
                                                    @endif
                                                </div>
                                                <select :name="`items[${idx}][sub_assembly_type]`"
                                                        x-model="row.sub_assembly_type"
                                                        data-smart-placeholder="Cari tipe sub assembly..."
                                                        required
                                                        class="w-full px-3 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                                    <option value="">-- Pilih Sub Assembly --</option>
                                                    @foreach ($subAssemblyTypes as $saValue => $saLabel)
                                                        <option value="{{ $saValue }}">{{ $saLabel }}</option>
                                                    @endforeach
                                                </select>
                                            </div>

                                            <div>
                                                <div class="flex items-center justify-between mb-1">
                                                    <label class="text-[11px] font-semibold text-slate-700">
                                                        Untuk Unit <span class="text-rose-500">*</span>
                                                    </label>
                                                    @if (auth()->user()?->hasAnyRole(['admin_gudang', 'supervisor']))
                                                        <a href="{{ route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'karoseri']) }}"
                                                           target="_blank"
                                                           class="text-[10px] font-semibold text-sky-600 hover:underline">
                                                            Kelola &rarr;
                                                        </a>
                                                    @endif
                                                </div>
                                                <select :name="`items[${idx}][unit_type]`"
                                                        x-model="row.unit_type"
                                                        data-smart-placeholder="Cari tipe unit karoseri..."
                                                        required
                                                        class="w-full px-3 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                                    <option value="">-- Pilih Untuk Unit --</option>
                                                    @foreach ($unitTypes ?? [] as $uValue => $uLabel)
                                                        <option value="{{ $uValue }}">{{ $uLabel }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>

                                        {{-- Baris 3: Ukuran Fisik (mm) — Semua Wajib --}}
                                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                            <div>
                                                <label class="block text-[10px] font-semibold text-slate-600 mb-1">
                                                    Panjang (mm) <span class="text-rose-500">*</span>
                                                </label>
                                                <input type="text"
                                                       :name="`items[${idx}][length_mm]`"
                                                       x-model="row.length_mm"
                                                       @input="scheduleSimilarityCheck(row)"
                                                       required
                                                       placeholder="Mis. 600 atau 1200"
                                                       class="w-full px-2.5 py-1.5 text-xs font-mono bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                            </div>

                                            <div>
                                                <div class="flex items-center justify-between mb-1">
                                                    <label class="text-[10px] font-semibold text-slate-600">
                                                        Diameter / Lebar (mm) <span class="text-rose-500">*</span>
                                                    </label>
                                                    <button type="button"
                                                            @click="row.width_or_diameter_mm = (row.width_or_diameter_mm ? '⌀ ' + row.width_or_diameter_mm : '⌀ '); scheduleSimilarityCheck(row)"
                                                            class="text-[9px] font-bold text-indigo-700 bg-indigo-100 hover:bg-indigo-200 px-1.5 py-0.2 rounded cursor-pointer">+ ⌀</button>
                                                </div>
                                                <input type="text"
                                                       :name="`items[${idx}][width_or_diameter_mm]`"
                                                       x-model="row.width_or_diameter_mm"
                                                       @input="scheduleSimilarityCheck(row)"
                                                       required
                                                       placeholder="Mis. 150 atau ⌀ 32"
                                                       class="w-full px-2.5 py-1.5 text-xs font-mono bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                            </div>

                                            <div>
                                                <div class="flex items-center justify-between mb-1">
                                                    <label class="text-[10px] font-semibold text-slate-600">
                                                        Tebal / Tinggi (mm) <span class="text-rose-500">*</span>
                                                    </label>
                                                    <div class="flex items-center gap-1">
                                                        <button type="button"
                                                                @click="row.thickness_or_height_mm = (row.thickness_or_height_mm ? '⌀ ' + row.thickness_or_height_mm : '⌀ '); scheduleSimilarityCheck(row)"
                                                                class="text-[9px] font-bold text-indigo-700 bg-indigo-100 hover:bg-indigo-200 px-1.5 py-0.2 rounded cursor-pointer">+ ⌀</button>
                                                        <button type="button"
                                                                @click="row.thickness_or_height_mm = 'PEJAL'; scheduleSimilarityCheck(row)"
                                                                class="text-[9px] font-bold text-emerald-800 bg-emerald-100 hover:bg-emerald-200 px-1.5 py-0.2 rounded cursor-pointer">PEJAL</button>
                                                    </div>
                                                </div>
                                                <input type="text"
                                                       :name="`items[${idx}][thickness_or_height_mm]`"
                                                       x-model="row.thickness_or_height_mm"
                                                       @input="scheduleSimilarityCheck(row)"
                                                       required
                                                       placeholder="Mis. 8 atau PEJAL"
                                                       class="w-full px-2.5 py-1.5 text-xs font-mono bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                            </div>
                                        </div>

                                        {{-- Baris 4: Foto Wajib & Catatan Opsional --}}
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-0.5">
                                            <div>
                                                <label class="block text-[10px] font-semibold text-slate-600 mb-1">
                                                    Foto / Sketsa / PDF Awal <span class="text-rose-500">*</span>
                                                </label>
                                                <input type="file"
                                                       :name="`items[${idx}][photo]`"
                                                       data-cg-photo-input
                                                       required
                                                       accept="image/*,.pdf"
                                                       class="block w-full text-[11px] text-slate-500 file:mr-2.5 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-medium file:bg-slate-800 file:text-white hover:file:bg-slate-700 cursor-pointer">
                                                <p data-cg-file-status class="text-[10px] text-slate-400 mt-1">
                                                    Wajib unggah foto/sketsa/PDF awal. Foto &gt; 1 MB otomatis dikompresi.
                                                </p>
                                            </div>
                                            <div>
                                                <label class="block text-[10px] font-semibold text-slate-600 mb-1">Catatan Pengaju (Opsional)</label>
                                                <input type="text"
                                                       :name="`items[${idx}][requester_notes]`"
                                                       x-model="row.requester_notes"
                                                       placeholder="Keterangan singkat pemakaian part..."
                                                       class="w-full px-2.5 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                            </div>
                                        </div>

                                        {{-- MOBILE / TABLET (< lg): PANEL RADAR RINGKAS COLLAPSIBLE --}}
                                        <div class="lg:hidden"
                                             x-show="row.similarMaster.length > 0 || row.similarPending.length > 0 || getInFormDuplicates(row).length > 0"
                                             x-cloak>
                                            <div class="rounded-xl border overflow-hidden"
                                                 :class="getRowRadarStatus(row).level === 'high' ? 'bg-rose-50/70 border-rose-300' : 'bg-amber-50/90 border-amber-300'">
                                                <button type="button"
                                                        @click.stop="row.mobileRadarOpen = !row.mobileRadarOpen"
                                                        class="w-full px-3 py-2 flex items-center justify-between gap-2 text-left text-[11px] font-extrabold cursor-pointer"
                                                        :class="getRowRadarStatus(row).level === 'high' ? 'text-rose-900' : 'text-amber-950'">
                                                    <span class="flex items-center gap-1.5">
                                                        <i class="fa-solid fa-magnifying-glass-chart text-xs"></i>
                                                        <span x-text="'Radar Kemiripan: ' + getRowRadarStatus(row).label"></span>
                                                    </span>
                                                    <i class="fa-solid text-[10px]" :class="row.mobileRadarOpen ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                                                </button>
                                                <div x-show="row.mobileRadarOpen" class="p-2.5 pt-0 space-y-1.5 max-h-56 overflow-y-auto">
                                                    <template x-for="dup in getInFormDuplicates(row)" :key="'mf-' + dup.rowKey">
                                                        <div class="p-2 rounded-lg bg-rose-100/80 border border-rose-200 text-[10px] text-rose-900">
                                                            <strong>Mirip Baris #<span x-text="dup.rowNumber"></span>:</strong>
                                                            <span x-text="dup.name + ' (' + dup.dims + ')'"></span>
                                                        </div>
                                                    </template>
                                                    <template x-for="m in row.similarMaster" :key="'mm-' + m.id">
                                                        <div class="p-2 rounded-lg bg-white border border-amber-200 text-[10px] space-y-1">
                                                            <div class="flex items-center justify-between gap-1.5">
                                                                <span class="font-mono font-bold text-slate-900" x-text="m.part_number"></span>
                                                                <span class="px-1.5 py-0.2 rounded-full text-[9px] font-bold"
                                                                      :class="m.severity === 'high' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-900'"
                                                                      x-text="m.match_label"></span>
                                                            </div>
                                                            <p class="font-bold text-slate-800 truncate" x-text="m.name"></p>
                                                            <p class="font-mono text-slate-600" x-text="'P×L×T: ' + m.dimensions_combined + ' • Rak: ' + m.location_code"></p>
                                                        </div>
                                                    </template>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- KOLOM KANAN (DESKTOP >= lg): STICKY LIVE RADAR CEK DATABASE GUDANG --}}
                    <div class="hidden lg:flex lg:flex-col lg:w-[42%] border-l border-slate-200/90 bg-white overflow-hidden">
                        {{-- Radar Header --}}
                        <div class="px-4 py-3 border-b border-slate-200 bg-slate-50/80 space-y-2 shrink-0">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="w-7 h-7 rounded-lg bg-indigo-600 text-white flex items-center justify-center shrink-0 shadow-2xs">
                                        <i class="fa-solid fa-magnifying-glass-chart text-xs"></i>
                                    </span>
                                    <div class="min-w-0">
                                        <h4 class="text-xs font-extrabold text-[#0a2342] truncate">Radar Cek Database Gudang</h4>
                                        <p class="text-[10px] text-slate-500 truncate">
                                            Memantau: <strong class="text-indigo-700" x-text="'Komponen #' + (activeRowIndex + 1)"></strong>
                                            <span x-show="activeRow && activeRow.requested_name" x-text="' — ' + activeRow.requested_name"></span>
                                        </p>
                                    </div>
                                </div>
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-black uppercase tracking-wider bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Live
                                </span>
                            </div>

                            {{-- Switcher Cepat Antar Baris Saat Multi-Komponen --}}
                            <div x-show="createRows.length > 1" class="flex items-center gap-1 overflow-x-auto pb-0.5">
                                <template x-for="(rItem, rIdx) in createRows" :key="'rsw-' + rItem._key">
                                    <button type="button"
                                            @click="setActiveRow(rItem)"
                                            class="px-2 py-0.5 rounded-lg text-[10px] font-bold border transition inline-flex items-center gap-1 shrink-0 cursor-pointer"
                                            :class="activeRowKey === rItem._key
                                                ? 'bg-[#0a2342] text-white border-[#0a2342]'
                                                : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'">
                                        <span x-text="'#' + (rIdx + 1)"></span>
                                        <span x-show="getRowRadarStatus(rItem).count > 0"
                                              class="px-1 rounded-full text-[9px] font-black"
                                              :class="getRowRadarStatus(rItem).level === 'high' ? 'bg-rose-500 text-white' : 'bg-amber-400 text-slate-950'"
                                              x-text="getRowRadarStatus(rItem).count"></span>
                                    </button>
                                </template>
                            </div>

                            {{-- Banner Status & Filter Cepat --}}
                            <template x-if="activeRow">
                                <div class="space-y-2">
                                    <div class="px-3 py-2 rounded-xl border text-[11px] flex items-center justify-between gap-2"
                                         :class="{
                                            'bg-slate-100/80 border-slate-200 text-slate-600': getRowRadarStatus(activeRow).level === 'idle',
                                            'bg-indigo-50 border-indigo-200 text-indigo-800': getRowRadarStatus(activeRow).level === 'loading',
                                            'bg-emerald-50 border-emerald-200 text-emerald-800': getRowRadarStatus(activeRow).level === 'safe',
                                            'bg-amber-50 border-amber-300 text-amber-950': getRowRadarStatus(activeRow).level === 'medium',
                                            'bg-rose-50 border-rose-300 text-rose-900': getRowRadarStatus(activeRow).level === 'high'
                                         }">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <i class="fa-solid shrink-0"
                                               :class="{
                                                  'fa-circle-info text-slate-400': getRowRadarStatus(activeRow).level === 'idle',
                                                  'fa-spinner fa-spin text-indigo-600': getRowRadarStatus(activeRow).level === 'loading',
                                                  'fa-circle-check text-emerald-600': getRowRadarStatus(activeRow).level === 'safe',
                                                  'fa-triangle-exclamation text-amber-600': getRowRadarStatus(activeRow).level === 'medium',
                                                  'fa-bell text-rose-600': getRowRadarStatus(activeRow).level === 'high'
                                               }"></i>
                                            <span class="font-bold truncate"
                                                  x-text="getRowRadarStatus(activeRow).level === 'idle'
                                                    ? 'Ketik Nama, pilih Bahan, atau isi 2+ Dimensi'
                                                    : (getRowRadarStatus(activeRow).level === 'loading'
                                                        ? 'Memindai Master Komponen & antrean aktif...'
                                                        : (getRowRadarStatus(activeRow).level === 'safe'
                                                            ? 'Aman — Belum ditemukan part sama/mirip di Gudang'
                                                            : (getRowRadarStatus(activeRow).level === 'high'
                                                                ? 'Potensi Duplikat Tinggi — Periksa sebelum ajukan!'
                                                                : 'Ditemukan Komponen Mirip di Database Gudang')))"></span>
                                        </div>
                                        <span x-show="getRowRadarStatus(activeRow).count > 0"
                                              class="px-2 py-0.5 rounded-full text-[10px] font-black shrink-0"
                                              :class="getRowRadarStatus(activeRow).level === 'high' ? 'bg-rose-600 text-white' : 'bg-amber-400 text-slate-950'"
                                              x-text="getRowRadarStatus(activeRow).count"></span>
                                    </div>

                                    {{-- Filter Cepat Hasil Master --}}
                                    <div x-show="activeRow.similarMaster.length > 0" class="flex items-center gap-1">
                                        <button type="button"
                                                @click="radarFilter = 'all'"
                                                :class="radarFilter === 'all' ? 'bg-[#0a2342] text-white' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'"
                                                class="px-2.5 py-1 rounded-lg text-[10px] font-bold border transition cursor-pointer">
                                            Semua (<span x-text="activeRow.similarMaster.length"></span>)
                                        </button>
                                        <button type="button"
                                                @click="radarFilter = 'dimension'"
                                                :class="radarFilter === 'dimension' ? 'bg-[#0a2342] text-white' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'"
                                                class="px-2.5 py-1 rounded-lg text-[10px] font-bold border transition cursor-pointer">
                                            Dimensi (<span x-text="activeRow.similarMaster.filter(m => m.dimension_level && m.dimension_level !== 'none').length"></span>)
                                        </button>
                                        <button type="button"
                                                @click="radarFilter = 'name'"
                                                :class="radarFilter === 'name' ? 'bg-[#0a2342] text-white' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'"
                                                class="px-2.5 py-1 rounded-lg text-[10px] font-bold border transition cursor-pointer">
                                            Nama (<span x-text="activeRow.similarMaster.filter(m => m.name_matched).length"></span>)
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        {{-- Scrollable Radar Content --}}
                        <div class="flex-1 overflow-y-auto p-4 space-y-3 bg-slate-50/60">
                            <template x-if="activeRow">
                                <div class="space-y-3">
                                    {{-- 1. Peringatan Duplikat Antar-Baris di Form Ini (Client-Side 0ms) --}}
                                    <div x-show="getInFormDuplicates(activeRow).length > 0"
                                         class="p-3 rounded-2xl bg-rose-50 border border-rose-300 space-y-1.5">
                                        <p class="text-[11px] font-extrabold text-rose-900 flex items-center gap-1.5">
                                            <i class="fa-solid fa-clone text-rose-600"></i>
                                            <span>Mirip dengan Baris Lain di Pengajuan Ini:</span>
                                        </p>
                                        <template x-for="dup in getInFormDuplicates(activeRow)" :key="'df-' + dup.rowKey">
                                            <div class="p-2 rounded-xl bg-white border border-rose-200 flex items-center justify-between gap-2 text-[10px]">
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-1.5 flex-wrap">
                                                        <span class="font-bold text-rose-800" x-text="'Komponen #' + dup.rowNumber"></span>
                                                        <template x-for="rs in dup.reasons" :key="rs">
                                                            <span class="px-1.5 py-0.2 rounded bg-rose-100 text-rose-800 font-bold text-[9px]" x-text="rs"></span>
                                                        </template>
                                                    </div>
                                                    <p class="font-semibold text-slate-800 truncate mt-0.5" x-text="dup.name"></p>
                                                    <p class="font-mono text-slate-500" x-text="'P×L×T: ' + dup.dims"></p>
                                                </div>
                                                <button type="button"
                                                        @click="activeRowKey = dup.rowKey"
                                                        class="px-2 py-1 rounded-lg bg-rose-100 hover:bg-rose-200 text-rose-800 font-bold shrink-0 cursor-pointer">
                                                    Cek
                                                </button>
                                            </div>
                                        </template>
                                    </div>

                                    {{-- 2. Daftar Kandidat Master Komponen Gudang --}}
                                    <div x-show="getFilteredRadarMaster(activeRow).length > 0" class="space-y-2">
                                        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500">
                                            Master Komponen Gudang (<span x-text="getFilteredRadarMaster(activeRow).length"></span>)
                                        </p>

                                        <template x-for="m in getFilteredRadarMaster(activeRow)" :key="'rm-' + m.id">
                                            <div class="p-2.5 rounded-2xl bg-white border shadow-2xs space-y-2 transition"
                                                 :class="m.severity === 'high' ? 'border-rose-300 ring-1 ring-rose-200' : 'border-amber-200/90 hover:border-amber-300'">
                                                <div class="flex items-start gap-2.5">
                                                    <button type="button"
                                                            @click="openPreview(m.image_url, m.is_pdf, m.part_number + ' - ' + m.name)"
                                                            class="w-12 h-12 rounded-xl overflow-hidden border border-slate-200 bg-slate-50 flex items-center justify-center shrink-0 cursor-pointer hover:border-indigo-400 transition"
                                                            title="Klik untuk perbesar foto">
                                                        <template x-if="m.is_pdf">
                                                            <i class="fa-solid fa-file-pdf text-rose-600 text-lg"></i>
                                                        </template>
                                                        <template x-if="!m.is_pdf">
                                                            <img :src="m.image_url" :alt="m.name" class="w-full h-full object-cover" loading="lazy">
                                                        </template>
                                                    </button>

                                                    <div class="min-w-0 flex-1">
                                                        <div class="flex items-center justify-between gap-1.5">
                                                            <span class="font-mono font-extrabold text-[11px] text-[#0a2342] truncate" x-text="m.part_number"></span>
                                                            <span class="px-1.5 py-0.5 rounded-full text-[9px] font-extrabold border shrink-0"
                                                                  :class="m.severity === 'high'
                                                                    ? 'bg-rose-100 text-rose-800 border-rose-300'
                                                                    : 'bg-amber-100 text-amber-900 border-amber-300'"
                                                                  x-text="m.severity === 'high' ? 'Sangat Mirip' : 'Mirip'"></span>
                                                        </div>
                                                        <p class="font-bold text-xs text-slate-900 leading-snug mt-0.5" x-text="m.name"></p>

                                                        {{-- Chip Alasan Kemiripan --}}
                                                        <div class="flex flex-wrap items-center gap-1 mt-1">
                                                            <template x-for="reason in (m.match_reasons || [m.match_label])" :key="reason">
                                                                <span class="px-1.5 py-0.2 rounded text-[9px] font-bold border"
                                                                      :class="reason.includes('Sama')
                                                                        ? 'bg-rose-50 text-rose-800 border-rose-200'
                                                                        : (reason.includes('Bahan')
                                                                            ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                                                            : 'bg-amber-50 text-amber-900 border-amber-200')"
                                                                      x-text="reason"></span>
                                                            </template>
                                                        </div>
                                                    </div>
                                                </div>

                                                {{-- Metadata Dimensi, Bahan/Spek, Rak & Stok --}}
                                                <div class="pt-1.5 border-t border-slate-100 space-y-1 text-[10px]">
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        <span class="font-mono font-bold text-indigo-900 bg-indigo-50 px-1.5 py-0.5 rounded border border-indigo-100"
                                                              x-text="'P×L×T: ' + m.dimensions_combined"></span>
                                                        <span class="font-mono text-slate-700 bg-slate-100 px-1.5 py-0.5 rounded" x-text="'Rak: ' + m.location_code"></span>
                                                        <span class="font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-100"
                                                              x-text="'Stok: ' + formatNumber(m.total_stock) + ' ' + m.uom"></span>
                                                    </div>
                                                    <div class="flex flex-wrap items-center justify-between gap-2 text-slate-500">
                                                        <div class="truncate min-w-0">
                                                            <span x-text="m.category_label"></span>
                                                            <span x-show="m.unit_type" x-text="' • Unit: ' + m.unit_type"></span>
                                                            <span x-show="m.specification" class="block truncate text-[9.5px] text-slate-400" x-text="m.specification"></span>
                                                        </div>
                                                        @can('master-komponen.view')
                                                        <a x-show="m.detail_url"
                                                           :href="m.detail_url"
                                                           target="_blank"
                                                           rel="noopener"
                                                           class="px-2 py-0.5 bg-slate-100 hover:bg-indigo-100 text-slate-700 hover:text-indigo-800 text-[10px] font-bold rounded-lg border border-slate-200 transition shrink-0">
                                                            Master &rarr;
                                                        </a>
                                                        @endcan
                                                    </div>
                                                </div>
                                            </div>
                                        </template>
                                    </div>

                                    {{-- 3. Pengajuan Aktif di Batch Generator Lain --}}
                                    <div x-show="activeRow.similarPending.length > 0"
                                         class="p-3 rounded-2xl bg-indigo-50/90 border border-indigo-200 space-y-1.5">
                                        <p class="text-[10px] font-extrabold text-indigo-900 flex items-center gap-1.5">
                                            <i class="fa-solid fa-clock-rotate-left text-indigo-600"></i>
                                            <span>Sedang Diajukan di Batch Generator Aktif Lain:</span>
                                        </p>
                                        <template x-for="pm in activeRow.similarPending" :key="'rp-' + pm.item_id">
                                            <div class="p-2 rounded-xl bg-white border border-indigo-100 text-[10px] space-y-1">
                                                <div class="flex items-center justify-between gap-1.5">
                                                    <span class="font-mono font-bold text-indigo-800" x-text="pm.batch_number"></span>
                                                    <span class="px-1.5 py-0.2 rounded bg-slate-100 text-slate-700 font-semibold text-[9px]" x-text="pm.status_label"></span>
                                                </div>
                                                <p class="font-bold text-slate-900" x-text="pm.name"></p>
                                                <div class="flex flex-wrap items-center gap-1 text-[9.5px] text-slate-600">
                                                    <span class="font-mono" x-text="'P×L×T: ' + pm.dimensions_combined"></span>
                                                    <span x-show="pm.material_type" x-text="'• ' + pm.material_type"></span>
                                                    <span class="px-1.5 py-0.2 rounded bg-amber-100 text-amber-900 font-bold text-[9px]" x-text="pm.match_label"></span>
                                                </div>
                                            </div>
                                        </template>
                                    </div>

                                    {{-- Empty / Idle State di Radar Kanan --}}
                                    <div x-show="!activeRow.similarLoading && getFilteredRadarMaster(activeRow).length === 0 && activeRow.similarPending.length === 0 && getInFormDuplicates(activeRow).length === 0"
                                         class="py-10 px-4 text-center space-y-2">
                                        <div class="w-12 h-12 mx-auto rounded-2xl flex items-center justify-center border shadow-2xs"
                                             :class="activeRow.similarChecked ? 'bg-emerald-50 border-emerald-200 text-emerald-600' : 'bg-white border-slate-200 text-slate-400'">
                                            <i class="fa-solid text-lg" :class="activeRow.similarChecked ? 'fa-shield-halved' : 'fa-magnifying-glass'"></i>
                                        </div>
                                        <p class="text-xs font-bold text-slate-700"
                                           x-text="activeRow.similarChecked ? 'Tidak ada komponen sama/mirip ditemukan' : 'Radar Kemiripan Siap Memindai'"></p>
                                        <p class="text-[11px] text-slate-400 leading-relaxed max-w-xs mx-auto"
                                           x-text="activeRow.similarChecked
                                            ? 'Belum ada komponen di Master Gudang maupun antrean aktif yang sama/mirip dengan filter ini. Aman untuk diajukan.'
                                            : 'Mulai ketik Nama Komponen, pilih Jenis Bahan, atau isi minimal 2 dimensi (P/L/T) di sebelah kiri. Kandidat yang sama maupun mirip (±10%) akan otomatis muncul di sini.'"></p>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                {{-- Sticky Footer (1 Tombol Tunggal '+ Tambah Komponen' di Kiri Bawah) --}}
                <div class="px-5 py-3.5 bg-white border-t border-slate-200 flex items-center justify-between flex-wrap gap-2 shrink-0">
                    <button type="button"
                            @click="addCreateRow()"
                            class="px-3.5 py-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 text-xs font-bold rounded-xl transition inline-flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-plus text-[10px]"></i>
                        <span>Tambah Komponen</span>
                    </button>

                    <div class="flex items-center gap-2">
                        <button type="button"
                                @click="closeCreateModal()"
                                class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition cursor-pointer">
                            Batal
                        </button>
                        <button type="submit"
                                :disabled="submittingForm || compressingCount > 0"
                                class="px-4 py-2 bg-[#0a2342] hover:bg-slate-800 disabled:opacity-60 text-white text-xs font-bold rounded-xl shadow-xs transition inline-flex items-center gap-1.5 cursor-pointer">
                            <i class="fa-solid fa-spinner fa-spin text-[11px]" x-show="submittingForm || compressingCount > 0" x-cloak></i>
                            <i class="fa-solid fa-paper-plane text-[11px] text-indigo-300" x-show="!submittingForm && compressingCount === 0"></i>
                            <span x-text="compressingCount > 0 ? 'Mengompresi Foto...' : (submittingForm ? 'Menyimpan...' : 'Generate Kode & Kirim ke Engineering')"></span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endcan
