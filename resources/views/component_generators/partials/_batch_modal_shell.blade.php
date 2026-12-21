{{-- POP-UP 2 & 3: SMART MODAL SHELL ON-DEMAND (DETAIL / VERIFY / APPROVE / FINALIZE) --}}
<div x-show="batchModalOpen"
     x-cloak
     style="display: none;"
     :class="{ 'pointer-events-none': !batchModalOpen }"
     class="fixed inset-0 z-50 overflow-y-auto"
     role="dialog"
     aria-modal="true"
     aria-labelledby="cg-batch-modal-title">

    {{-- Backdrop Blur --}}
    <div x-show="batchModalOpen"
         x-transition:enter="ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 bg-slate-950/70 backdrop-blur-xs transition-opacity"
         @click="closeBatchModal()"></div>

    <div class="flex min-h-full items-center justify-center p-2.5 sm:p-4">
        <div x-show="batchModalOpen"
             x-transition:enter="ease-out duration-200"
             x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             :class="batchModalMode === 'verify' ? 'sm:max-w-3xl lg:max-w-6xl' : (batchModalMode === 'detail' ? 'sm:max-w-xl' : 'sm:max-w-2xl')"
             class="relative w-full sm:my-6 rounded-3xl bg-slate-100 text-left shadow-2xl border border-slate-200 flex flex-col max-h-[92vh] overflow-hidden">

            {{-- Loading Skeleton --}}
            <div x-show="batchModalLoading" class="p-8 sm:p-10 bg-white flex flex-col items-center justify-center text-center space-y-3">
                <div class="w-12 h-12 rounded-2xl bg-indigo-50 border border-indigo-200 text-indigo-600 flex items-center justify-center text-xl">
                    <i class="fa-solid fa-spinner fa-spin"></i>
                </div>
                <div>
                    <p class="text-sm font-bold text-slate-800">Memuat data batch...</p>
                    <p class="text-[11px] text-slate-400">Mengambil status tahapan terbaru secara real-time</p>
                </div>
            </div>

            {{-- Inline AJAX Error Banner --}}
            <div x-show="!batchModalLoading && batchModalErrors.length > 0"
                 x-cloak
                 class="mx-4 sm:mx-5 mt-3 p-3 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-start justify-between gap-2 shrink-0">
                <div class="space-y-1">
                    <p class="font-bold flex items-center gap-1.5">
                        <i class="fa-solid fa-triangle-exclamation text-rose-600"></i>
                        <span>Terjadi kendala saat memproses aksi:</span>
                    </p>
                    <ul class="list-disc list-inside ps-2 space-y-0.5">
                        <template x-for="(errMsg, idx) in batchModalErrors" :key="idx">
                            <li x-text="errMsg"></li>
                        </template>
                    </ul>
                </div>
                <button type="button"
                        @click="batchModalErrors = []"
                        class="text-rose-400 hover:text-rose-700 p-1 cursor-pointer shrink-0"
                        title="Tutup peringatan">
                    <i class="fa-solid fa-xmark text-xs"></i>
                </button>
            </div>

            {{-- Dynamic HTML Content Container (Delegated AJAX Submit & File Compression) --}}
            <div x-ref="batchModalContent"
                 x-show="!batchModalLoading"
                 @submit.prevent="handleModalFormSubmit($event)"
                 @change="handlePhotoInputChange($event)"
                 class="flex flex-col flex-1 min-h-0 overflow-hidden"></div>
        </div>
    </div>
</div>

{{-- POP-UP 4: LIGHTBOX PREVIEW FOTO / GAMBAR CAD (Z-60, DI ATAS MODAL AKTIF) --}}
<div x-show="previewModal"
     x-cloak
     style="display: none;"
     class="fixed inset-0 z-[60] bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
     role="dialog"
     aria-modal="true">
    <div @click.away="closePreview()"
         :class="previewIsPdf ? 'sm:max-w-4xl' : 'sm:max-w-2xl'"
         class="bg-white rounded-2xl w-full p-4 shadow-2xl border border-slate-200 space-y-3">
        <div class="flex items-center justify-between border-b border-slate-100 pb-2">
            <div class="min-w-0 pr-3">
                <h3 class="font-bold text-sm text-slate-900 truncate" x-text="previewTitle || 'Pratinjau Foto / Gambar CAD'"></h3>
                <p class="text-[10px] text-slate-400">Tekan Esc atau klik di luar untuk menutup pratinjau</p>
            </div>
            <div class="flex items-center gap-1.5 shrink-0">
                <a :href="previewUrl"
                   target="_blank"
                   rel="noopener"
                   class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold transition inline-flex items-center gap-1">
                    <i class="fa-solid fa-up-right-from-square text-[10px]"></i>
                    <span>Buka Tab Baru</span>
                </a>
                <button type="button"
                        @click="closePreview()"
                        class="w-7 h-7 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center transition cursor-pointer"
                        title="Tutup Pratinjau">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>
        </div>
        <div class="w-full max-h-[75vh] overflow-auto flex items-center justify-center bg-slate-50 rounded-xl border border-slate-200 p-2">
            <template x-if="previewIsPdf && previewUrl">
                <iframe :src="previewUrl" class="w-full h-[70vh] rounded-lg bg-white"></iframe>
            </template>
            <template x-if="!previewIsPdf && previewUrl">
                <img :src="previewUrl" alt="Pratinjau Komponen" class="max-h-[70vh] object-contain rounded-lg">
            </template>
        </div>
    </div>
</div>
