{{-- POP-UP 1: AJUKAN KOMPONEN BARU (MULTI-KOMPONEN / BATCH) --}}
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

    <div class="flex min-h-full items-center justify-center p-3 sm:p-4">
        <div x-show="createModalOpen"
             x-transition:enter="ease-out duration-200"
             x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             class="relative w-full sm:max-w-2xl sm:my-6 rounded-3xl bg-slate-100 text-left shadow-2xl border border-slate-200 flex flex-col max-h-[92vh] overflow-hidden">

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
                                Tahap 1 (Gudang): Masukkan 1 atau beberapa komponen sekaligus — kode default dibuat otomatis untuk dicek Engineering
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

                {{-- Scrollable Body --}}
                <div class="p-4 sm:p-5 overflow-y-auto space-y-4 flex-1">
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
                        <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2">
                            <div>
                                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800">Daftar Komponen yang Diajukan</h4>
                                <p class="text-[11px] text-slate-500">Semua kolom wajib diisi kecuali Catatan Pengaju. Sistem otomatis mengecek kemiripan Nama &amp; Dimensi (P×L×T) terhadap Master Komponen.</p>
                            </div>
                            <button type="button"
                                    @click="addCreateRow()"
                                    class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-xl shadow-xs transition inline-flex items-center gap-1.5 shrink-0 cursor-pointer">
                                <i class="fa-solid fa-plus text-[10px]"></i>
                                <span>Tambah Komponen</span>
                            </button>
                        </div>

                        <div class="space-y-3">
                            <template x-for="(row, idx) in createRows" :key="row._key">
                                <div class="p-3.5 rounded-2xl bg-slate-50/90 border border-slate-200 space-y-3">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[11px] font-bold text-indigo-900 bg-indigo-100 px-2.5 py-0.5 rounded-lg"
                                              x-text="'Komponen #' + (idx + 1)"></span>
                                        <button type="button"
                                                x-show="createRows.length > 1"
                                                @click="removeCreateRow(idx)"
                                                class="text-[11px] font-semibold text-rose-600 hover:text-rose-800 cursor-pointer">
                                            <i class="fa-solid fa-trash-can mr-1"></i>Hapus Baris
                                        </button>
                                    </div>

                                    {{-- Nama Komponen & Jenis Bahan --}}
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
                                                       @input="row.materialOpen = true; row.materialHighlightIdx = 0"
                                                       @keydown.arrow-down.prevent="moveMaterialHighlight(row, 1)"
                                                       @keydown.arrow-up.prevent="moveMaterialHighlight(row, -1)"
                                                       @keydown.enter="handleMaterialEnter(row, $event)"
                                                       @keydown.escape.stop="row.materialOpen = false"
                                                       autocomplete="off"
                                                       required
                                                       placeholder="Pilih atau ketik jenis bahan (mis. Plat Baja SS400)"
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
                                                            @mousedown.prevent="row.materialOpen = false"
                                                            class="px-2 py-0.5 rounded-md bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold text-[10px] shrink-0 cursor-pointer">
                                                        Pakai
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Kategori Komponen & Tipe Sub Assembly --}}
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                                                Kategori Komponen <span class="text-rose-500">*</span>
                                            </label>
                                            <select :name="`items[${idx}][category]`"
                                                    x-model="row.category"
                                                    data-smart-placeholder="Cari kategori komponen..."
                                                    required
                                                    class="w-full px-3 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                                <option value="">-- Pilih Kategori Komponen --</option>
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
                                                    <a href="{{ route('admin.generator-settings.index') }}"
                                                       target="_blank"
                                                       class="text-[10px] font-semibold text-indigo-600 hover:underline">
                                                        Kelola Opsi &rarr;
                                                    </a>
                                                @endif
                                            </div>
                                            <select :name="`items[${idx}][sub_assembly_type]`"
                                                    x-model="row.sub_assembly_type"
                                                    data-smart-placeholder="Cari tipe sub assembly..."
                                                    required
                                                    class="w-full px-3 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                                <option value="">-- Pilih Tipe Sub Assembly --</option>
                                                @foreach ($subAssemblyTypes as $saName)
                                                    <option value="{{ $saName }}">{{ $saName }}</option>
                                                @endforeach
                                            </select>
                                            @if (empty($subAssemblyTypes))
                                                <p class="text-[10px] text-amber-700 mt-1">
                                                    Belum ada opsi Tipe Sub Assembly aktif. Tambahkan melalui Admin Panel &rarr; Generator Komponen.
                                                </p>
                                            @endif
                                        </div>
                                    </div>

                                    {{-- Ukuran Fisik (mm) — Semua Wajib --}}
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

                                    {{-- Panel Deteksi Kemiripan Real-Time Master Komponen & Batch Aktif (Soft Warning) --}}
                                    <div x-show="row.similarLoading"
                                         x-cloak
                                         class="px-3 py-2 rounded-xl bg-indigo-50/70 border border-indigo-200/80 text-[11px] text-indigo-800 flex items-center gap-2">
                                        <i class="fa-solid fa-spinner fa-spin text-indigo-600"></i>
                                        <span>Memeriksa kemiripan Nama &amp; Dimensi (P×L×T) di Master Komponen &amp; antrean aktif...</span>
                                    </div>

                                    <div x-show="!row.similarLoading && (row.similarMaster.length > 0 || row.similarPending.length > 0)"
                                         x-cloak
                                         class="p-3 rounded-xl bg-amber-50/90 border border-amber-300 space-y-2.5">
                                        <div class="flex flex-wrap items-start justify-between gap-2">
                                            <div class="flex items-start gap-2 min-w-0">
                                                <i class="fa-solid fa-triangle-exclamation text-amber-600 text-sm mt-0.5 shrink-0"></i>
                                                <div class="min-w-0">
                                                    <p class="text-[11px] font-extrabold text-amber-950">
                                                        Peringatan Kemiripan Database:
                                                        <span x-show="row.similarMaster.length > 0"
                                                              x-text="row.similarMaster.length + ' Master Komponen'"></span>
                                                        <span x-show="row.similarMaster.length > 0 && row.similarPending.length > 0"> &amp; </span>
                                                        <span x-show="row.similarPending.length > 0"
                                                              x-text="row.similarPending.length + ' Pengajuan Aktif'"></span>
                                                        terdeteksi sama / mirip
                                                    </p>
                                                    <p class="text-[10px] text-amber-800 leading-snug">
                                                        Periksa komponen di bawah sebelum mengajukan agar tidak duplikat. Jika fisik/detail berbeda, Anda tetap dapat melanjutkan pengajuan.
                                                    </p>
                                                </div>
                                            </div>
                                            <button type="button"
                                                    x-show="createRows.length > 1"
                                                    @click="removeCreateRow(idx)"
                                                    class="px-2 py-1 rounded-lg bg-rose-100 hover:bg-rose-200 text-rose-800 text-[10px] font-bold transition cursor-pointer shrink-0">
                                                <i class="fa-solid fa-trash-can mr-1"></i>Batalkan Baris Ini
                                            </button>
                                        </div>

                                        {{-- Daftar Kandidat Master Komponen --}}
                                        <div x-show="row.similarMaster.length > 0" class="space-y-1.5">
                                            <template x-for="m in row.similarMaster" :key="'sm-' + m.id">
                                                <div class="p-2 rounded-xl bg-white border border-amber-200/90 flex flex-wrap sm:flex-nowrap items-center justify-between gap-2.5">
                                                    <div class="flex items-center gap-2.5 min-w-0 flex-1">
                                                        <button type="button"
                                                                @click="openPreview(m.image_url, m.is_pdf, m.part_number + ' - ' + m.name)"
                                                                class="w-11 h-11 rounded-lg overflow-hidden border border-slate-200 bg-slate-50 flex items-center justify-center shrink-0 cursor-pointer hover:border-indigo-400 transition"
                                                                title="Klik untuk perbesar foto">
                                                            <template x-if="m.is_pdf">
                                                                <i class="fa-solid fa-file-pdf text-rose-600 text-base"></i>
                                                            </template>
                                                            <template x-if="!m.is_pdf">
                                                                <img :src="m.image_url" :alt="m.name" class="w-full h-full object-cover" loading="lazy">
                                                            </template>
                                                        </button>

                                                        <div class="min-w-0 flex-1">
                                                            <div class="flex items-center flex-wrap gap-1.5">
                                                                <span class="font-mono font-bold text-[11px] text-slate-900" x-text="m.part_number"></span>
                                                                <span class="px-1.5 py-0.5 rounded-full text-[9px] font-extrabold border"
                                                                      :class="m.match_type === 'exact_both'
                                                                        ? 'bg-rose-100 text-rose-800 border-rose-300'
                                                                        : (m.match_type === 'exact_dimension'
                                                                            ? 'bg-amber-100 text-amber-900 border-amber-300'
                                                                            : 'bg-yellow-50 text-amber-800 border-amber-200')"
                                                                      x-text="m.match_label"></span>
                                                            </div>
                                                            <p class="font-bold text-[11px] text-slate-900 truncate mt-0.5" x-text="m.name"></p>
                                                            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[10px] text-slate-600 mt-0.5">
                                                                <span class="font-mono font-semibold text-indigo-900 bg-indigo-50 px-1.5 py-0.2 rounded border border-indigo-100"
                                                                      x-text="'P×L×T: ' + m.dimensions_combined"></span>
                                                                <span x-text="'Kat: ' + m.category_label"></span>
                                                                <span x-show="m.sub_assembly_type" x-text="'• Sub: ' + m.sub_assembly_type"></span>
                                                                <span class="font-mono" x-text="'• Rak: ' + m.location_code"></span>
                                                                <span class="font-bold text-emerald-700" x-text="'• Stok: ' + formatNumber(m.total_stock) + ' ' + m.uom"></span>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    @can('master-komponen.view')
                                                    <a x-show="m.detail_url"
                                                       :href="m.detail_url"
                                                       target="_blank"
                                                       rel="noopener"
                                                       class="px-2.5 py-1 bg-slate-100 hover:bg-indigo-100 text-slate-700 hover:text-indigo-800 text-[10px] font-bold rounded-lg border border-slate-200 transition shrink-0">
                                                        Buka Master &rarr;
                                                    </a>
                                                    @endcan
                                                </div>
                                            </template>
                                        </div>

                                        {{-- Strip Pengajuan Aktif di Batch Generator Lain --}}
                                        <div x-show="row.similarPending.length > 0"
                                             class="p-2 rounded-lg bg-indigo-50/90 border border-indigo-200 space-y-1">
                                            <p class="text-[10px] font-bold text-indigo-900 flex items-center gap-1.5">
                                                <i class="fa-solid fa-clock-rotate-left text-indigo-600"></i>
                                                <span>Sedang Diajukan di Batch Generator Aktif Lain:</span>
                                            </p>
                                            <template x-for="pm in row.similarPending" :key="'sp-' + pm.item_id">
                                                <div class="text-[10px] text-indigo-950 flex flex-wrap items-center justify-between gap-1.5 bg-white/90 px-2 py-1 rounded border border-indigo-100">
                                                    <div class="min-w-0">
                                                        <span class="font-mono font-bold text-indigo-800" x-text="pm.batch_number"></span>
                                                        <span class="text-slate-400 mx-1">&bull;</span>
                                                        <span class="font-semibold" x-text="pm.name"></span>
                                                        <span class="font-mono text-slate-600 ml-1" x-text="'(' + pm.dimensions_combined + ')'"></span>
                                                    </div>
                                                    <div class="flex items-center gap-1 shrink-0">
                                                        <span class="px-1.5 py-0.2 rounded bg-amber-100 text-amber-900 font-bold text-[9px]" x-text="pm.match_label"></span>
                                                        <span class="px-1.5 py-0.2 rounded bg-slate-100 text-slate-700 font-semibold text-[9px]" x-text="pm.status_label"></span>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </div>

                                    {{-- Foto Wajib & Catatan Opsional --}}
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
                                                Wajib unggah foto/sketsa/PDF awal. Disimpan di staging; foto &gt; 1 MB otomatis dikompresi.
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
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                {{-- Sticky Footer --}}
                <div class="px-5 py-3.5 bg-white border-t border-slate-200 flex items-center justify-between flex-wrap gap-2 shrink-0">
                    <button type="button"
                            @click="addCreateRow()"
                            class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition inline-flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-plus text-[10px]"></i>
                        <span>Tambah Baris Lain</span>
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
