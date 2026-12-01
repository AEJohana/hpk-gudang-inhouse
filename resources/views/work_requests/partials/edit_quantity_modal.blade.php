<!-- MODAL REVISI KUANTITAS (QTY) WORK REQUEST -->
<div x-show="editQuantityModalOpen"
     x-cloak
     style="display: none;"
     :class="{ 'pointer-events-none': !editQuantityModalOpen }"
     class="fixed inset-0 z-50 overflow-y-auto"
     aria-labelledby="modal-edit-qty-title"
     role="dialog"
     aria-modal="true">

    <!-- Backdrop Blur -->
    <div x-show="editQuantityModalOpen"
         x-transition:enter="ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         :class="{ 'pointer-events-none': !editQuantityModalOpen }"
         class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs transition-opacity"
         @click="closeEditQuantityModal()"></div>

    <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
        <div x-show="editQuantityModalOpen"
             x-transition:enter="ease-out duration-300"
             x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="ease-in duration-200"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             class="relative transform overflow-hidden rounded-3xl bg-white text-left shadow-2xl transition-all my-6 mx-auto w-full sm:max-w-md border border-slate-100"
             style="max-width: 420px;">

            <!-- Modal Header -->
            <div class="px-5 pt-5 pb-3 border-b border-slate-100 flex items-center justify-between">
                <div class="flex items-center space-x-2 text-blue-600" style="color: #1877F2;">
                    <i class="fa-regular fa-pen-to-square text-base"></i>
                    <h3 id="modal-edit-qty-title" class="text-base font-extrabold tracking-tight" style="color: #1877F2;">Ubah Kuantitas (Qty)</h3>
                </div>
                <button type="button"
                        @click="closeEditQuantityModal()"
                        class="w-7 h-7 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center transition cursor-pointer text-xs"
                        title="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <!-- Form Body -->
            <form :action="editQuantityData.actionUrl" method="POST" class="p-5 space-y-4" @submit="isSubmittingQuantity = true">
                @csrf
                @method('PUT')

                <!-- 1. Info Tiket & Komponen -->
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-slate-500 font-medium">No. WRI</span>
                        <span class="font-mono font-bold text-slate-900" x-text="editQuantityData.wriNumber"></span>
                    </div>
                    <div class="text-xs font-bold text-slate-800 truncate" x-text="editQuantityData.componentName"></div>
                    <div class="text-[11px] font-mono text-slate-500" x-text="editQuantityData.partNumber"></div>
                </div>

                <!-- 2. Input Qty Baru -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">
                        Jumlah Permintaan Baru <span class="text-rose-500 font-bold">*</span>
                    </label>
                    <div class="flex items-stretch rounded-xl border border-slate-200 bg-white focus-within:ring-2 focus-within:ring-blue-500 focus-within:border-blue-500 overflow-hidden transition">
                        <input type="number"
                               name="quantity_requested"
                               x-model="editQuantityData.newQty"
                               min="0.1"
                               step="any"
                               required
                               class="w-full px-3.5 py-2.5 text-sm font-extrabold text-slate-900 border-0 focus:ring-0 focus:outline-none bg-transparent">
                        <span class="px-3.5 py-2.5 bg-slate-100 text-slate-600 font-bold text-xs border-l border-slate-200 flex items-center"
                              x-text="editQuantityData.uom || 'PCS'"></span>
                    </div>
                    <p class="mt-1 text-[11px] text-slate-500">
                        Qty sebelumnya: <span class="font-bold text-slate-700" x-text="editQuantityData.currentQty + ' ' + (editQuantityData.uom || 'PCS')"></span>
                    </p>
                </div>

                <!-- 3. Alasan Perubahan (Wajib) -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">
                        Alasan Perubahan Qty <span class="text-rose-500 font-bold">*</span>
                    </label>
                    <textarea name="reason"
                              x-model="editQuantityData.reason"
                              rows="2"
                              required
                              maxlength="500"
                              placeholder="Contoh: Revisi kebutuhan SPK / penyesuaian stok gudang..."
                              class="w-full px-3.5 py-2 text-xs bg-white border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 focus:outline-none transition"></textarea>
                </div>

                <!-- Action Buttons -->
                <div class="pt-2 flex items-center justify-end space-x-2 border-t border-slate-100">
                    <button type="button"
                            @click="closeEditQuantityModal()"
                            class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition cursor-pointer">
                        Batal
                    </button>
                    <button type="submit"
                            :disabled="isSubmittingQuantity"
                            style="background-color: #1877F2; color: #ffffff;"
                            class="px-5 py-2 rounded-xl hover:opacity-95 font-extrabold text-xs shadow-sm transition cursor-pointer disabled:opacity-50 flex items-center space-x-1.5">
                        <i class="fa-solid fa-spinner fa-spin" x-show="isSubmittingQuantity"></i>
                        <i class="fa-solid fa-check" x-show="!isSubmittingQuantity"></i>
                        <span x-text="isSubmittingQuantity ? 'Menyimpan...' : 'Simpan Qty Baru'">Simpan Qty Baru</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
