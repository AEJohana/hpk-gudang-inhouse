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

            <datalist id="cg-material-suggestions-list">
                @foreach ($materialSuggestions as $mat)
                    <option value="{{ $mat }}"></option>
                @endforeach
            </datalist>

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

                    {{-- 1. Informasi Batch Pengajuan --}}
                    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-4 space-y-3">
                        <div class="border-b border-slate-100 pb-2">
                            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800">1. Informasi Batch Pengajuan</h4>
                            <p class="text-[11px] text-slate-500">Beri judul kelompok pengajuan (bisa berisi 1 atau banyak komponen sekaligus)</p>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                                    Judul Pengajuan <span class="text-rose-500">*</span>
                                </label>
                                <input type="text"
                                       name="title"
                                       x-model="createTitle"
                                       required
                                       placeholder="Contoh: Pengajuan Part Baru Karoseri Dump 10T"
                                       class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 mb-1">Catatan Umum (Opsional)</label>
                                <input type="text"
                                       name="notes"
                                       x-model="createNotes"
                                       placeholder="Misal: Kebutuhan proyek unit baru / stok awal gudang"
                                       class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                            </div>
                        </div>
                    </div>

                    {{-- 2. Daftar Komponen Multi-Baris --}}
                    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-4 space-y-3.5">
                        <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2">
                            <div>
                                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800">2. Daftar Komponen yang Diajukan</h4>
                                <p class="text-[11px] text-slate-500">Isi Nama, Jenis Bahan, Ukuran (mm), serta Foto/Sketsa awal (otomatis dikompresi jika &gt; 1 MB)</p>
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

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                                                Nama Komponen <span class="text-rose-500">*</span>
                                            </label>
                                            <input type="text"
                                                   :name="`items[${idx}][requested_name]`"
                                                   x-model="row.requested_name"
                                                   required
                                                   placeholder="Contoh: Bracket Dudukan Silinder Hoist"
                                                   class="w-full px-3 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                        </div>

                                        <div>
                                            <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                                                Jenis Bahan <span class="text-rose-500">*</span>
                                            </label>
                                            <input type="text"
                                                   :name="`items[${idx}][material_type]`"
                                                   x-model="row.material_type"
                                                   list="cg-material-suggestions-list"
                                                   required
                                                   placeholder="Pilih atau ketik jenis bahan (mis. Plat Baja SS400)"
                                                   class="w-full px-3 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                        </div>
                                    </div>

                                    {{-- Ukuran Fisik (mm) --}}
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                        <div>
                                            <label class="block text-[10px] font-semibold text-slate-600 mb-1">Panjang (mm)</label>
                                            <input type="text"
                                                   :name="`items[${idx}][length_mm]`"
                                                   x-model="row.length_mm"
                                                   placeholder="Mis. 600 atau 1200"
                                                   class="w-full px-2.5 py-1.5 text-xs font-mono bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                        </div>

                                        <div>
                                            <div class="flex items-center justify-between mb-1">
                                                <label class="text-[10px] font-semibold text-slate-600">Diameter / Lebar (mm)</label>
                                                <button type="button"
                                                        @click="row.width_or_diameter_mm = (row.width_or_diameter_mm ? '⌀ ' + row.width_or_diameter_mm : '⌀ ')"
                                                        class="text-[9px] font-bold text-indigo-700 bg-indigo-100 hover:bg-indigo-200 px-1.5 py-0.2 rounded cursor-pointer">+ ⌀</button>
                                            </div>
                                            <input type="text"
                                                   :name="`items[${idx}][width_or_diameter_mm]`"
                                                   x-model="row.width_or_diameter_mm"
                                                   placeholder="Mis. 150 atau ⌀ 32"
                                                   class="w-full px-2.5 py-1.5 text-xs font-mono bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                        </div>

                                        <div>
                                            <div class="flex items-center justify-between mb-1">
                                                <label class="text-[10px] font-semibold text-slate-600">Tebal / Tinggi (mm)</label>
                                                <div class="flex items-center gap-1">
                                                    <button type="button"
                                                            @click="row.thickness_or_height_mm = (row.thickness_or_height_mm ? '⌀ ' + row.thickness_or_height_mm : '⌀ ')"
                                                            class="text-[9px] font-bold text-indigo-700 bg-indigo-100 hover:bg-indigo-200 px-1.5 py-0.2 rounded cursor-pointer">+ ⌀</button>
                                                    <button type="button"
                                                            @click="row.thickness_or_height_mm = 'PEJAL'"
                                                            class="text-[9px] font-bold text-emerald-800 bg-emerald-100 hover:bg-emerald-200 px-1.5 py-0.2 rounded cursor-pointer">PEJAL</button>
                                                </div>
                                            </div>
                                            <input type="text"
                                                   :name="`items[${idx}][thickness_or_height_mm]`"
                                                   x-model="row.thickness_or_height_mm"
                                                   placeholder="Mis. 8 atau PEJAL"
                                                   class="w-full px-2.5 py-1.5 text-xs font-mono bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-0.5">
                                        <div>
                                            <label class="block text-[10px] font-semibold text-slate-600 mb-1">Foto / Sketsa / PDF Awal (Opsional)</label>
                                            <input type="file"
                                                   :name="`items[${idx}][photo]`"
                                                   data-cg-photo-input
                                                   accept="image/*,.pdf"
                                                   class="block w-full text-[11px] text-slate-500 file:mr-2.5 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-medium file:bg-slate-800 file:text-white hover:file:bg-slate-700 cursor-pointer">
                                            <p data-cg-file-status class="text-[10px] text-slate-400 mt-1">
                                                Disimpan di staging (baru masuk NAS Master setelah disahkan Gudang). Foto &gt; 1 MB otomatis dikompresi.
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
