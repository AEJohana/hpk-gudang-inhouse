<!-- MODAL PILIHAN EXPORT EXCEL TRANSAKSI KOMPONEN -->
<div x-data="{
        open: false,
        scope: 'all',
        type: 'all',
        startDate: '',
        endDate: '',
        isDownloading: false,
        hasCurrentFilter: {{ (request()->filled('search') || request()->filled('type')) ? 'true' : 'false' }},
        init() {
            if (this.hasCurrentFilter) {
                this.scope = 'current_filter';
            }
        },
        triggerDownload() {
            this.isDownloading = true;
            const basePath = @js(route('transactions.export', [], false));
            const url = new URL(basePath, window.location.origin);
            url.searchParams.set('scope', this.scope);

            if (this.scope === 'current_filter') {
                const currentParams = new URLSearchParams(window.location.search);
                ['search', 'type'].forEach((key) => {
                    const val = currentParams.get(key);
                    if (val !== null && val !== '') {
                        url.searchParams.set(key, val);
                    }
                });
            } else if (this.scope === 'custom') {
                if (this.type && this.type !== 'all') {
                    url.searchParams.set('type', this.type);
                }
                if (this.startDate) {
                    url.searchParams.set('start_date', this.startDate);
                }
                if (this.endDate) {
                    url.searchParams.set('end_date', this.endDate);
                }
            }

            window.location.assign(url.toString());
            setTimeout(() => {
                this.isDownloading = false;
                this.open = false;
            }, 600);
        }
     }"
     @open-transaction-export-modal.window="open = true; isDownloading = false"
     @keydown.escape.window="open = false"
     x-show="open"
     x-cloak
     style="display: none;"
     class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">

    <div class="bg-white rounded-3xl max-w-md w-full p-5 sm:p-6 shadow-2xl border border-slate-200 space-y-4" @click.outside="open = false">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <div class="flex items-center space-x-2.5">
                <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 flex items-center justify-center">
                    <i class="fa-solid fa-file-excel text-base"></i>
                </div>
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900">Export Excel Transaksi Komponen</h3>
                    <p class="text-[11px] text-slate-500">Kolom: No. Transaksi &amp; Tgl, Tipe Mutasi, No. SPK / Referensi, Item Komponen, Petugas / Operator</p>
                </div>
            </div>
            <button type="button" @click="open = false" class="text-slate-400 hover:text-slate-600 p-1 cursor-pointer">
                <i class="fa-solid fa-xmark text-base"></i>
            </button>
        </div>

        <div class="space-y-2.5">
            <label class="flex items-start space-x-3 p-3 rounded-2xl border cursor-pointer transition"
                   :class="scope === 'all' ? 'border-teal-600 bg-teal-50/40' : 'border-slate-200 hover:bg-slate-50'">
                <input type="radio" x-model="scope" value="all" class="mt-0.5 text-teal-600 focus:ring-teal-500">
                <div>
                    <p class="text-xs font-bold text-slate-800">Semua Data Transaksi</p>
                    <p class="text-[11px] text-slate-500">Ekspor seluruh riwayat transaksi komponen.</p>
                </div>
            </label>

            <label class="flex items-start space-x-3 p-3 rounded-2xl border cursor-pointer transition"
                   :class="scope === 'current_filter' ? 'border-teal-600 bg-teal-50/40' : 'border-slate-200 hover:bg-slate-50'">
                <input type="radio" x-model="scope" value="current_filter" class="mt-0.5 text-teal-600 focus:ring-teal-500">
                <div>
                    <p class="text-xs font-bold text-slate-800">Sesuai Filter Saat Ini</p>
                    <p class="text-[11px] text-slate-500">Ikuti pencarian &amp; tipe mutasi yang sedang tampil di layar.</p>
                </div>
            </label>

            <label class="flex items-start space-x-3 p-3 rounded-2xl border cursor-pointer transition"
                   :class="scope === 'custom' ? 'border-teal-600 bg-teal-50/40' : 'border-slate-200 hover:bg-slate-50'">
                <input type="radio" x-model="scope" value="custom" class="mt-0.5 text-teal-600 focus:ring-teal-500">
                <div class="w-full">
                    <p class="text-xs font-bold text-slate-800">Filter Kustom</p>
                    <p class="text-[11px] text-slate-500">Tentukan tipe mutasi dan rentang tanggal.</p>

                    <div x-show="scope === 'custom'" x-transition class="mt-3 space-y-2.5 pt-2.5 border-t border-slate-200/70">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Tipe Mutasi</label>
                            <select x-model="type" class="w-full py-1.5 px-2.5 text-xs border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-teal-500 focus:outline-none">
                                <option value="all">Semua Tipe Mutasi</option>
                                <option value="inbound">Semua Penerimaan (Inbound)</option>
                                <option value="inbound_wr">Inbound dari Work Request (WRI)</option>
                                <option value="inbound_manual">Inbound Transaksi Langsung</option>
                                <option value="outbound">Pengeluaran (Outbound)</option>
                                <option value="transfer">Transfer Antar Rak</option>
                                <option value="return">Retur Material</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Dari Tanggal</label>
                                <input type="date" x-model="startDate" class="w-full py-1.5 px-2 text-xs border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-teal-500 focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Sampai Tanggal</label>
                                <input type="date" x-model="endDate" class="w-full py-1.5 px-2 text-xs border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-teal-500 focus:outline-none">
                            </div>
                        </div>
                    </div>
                </div>
            </label>
        </div>

        <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-100">
            <button type="button" @click="open = false" class="px-4 py-2 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl transition cursor-pointer">
                Batal
            </button>
            <button type="button" @click="triggerDownload()" :disabled="isDownloading"
                    class="px-4 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                <i class="fa-solid" :class="isDownloading ? 'fa-spinner fa-spin' : 'fa-download'"></i>
                <span x-text="isDownloading ? 'Mengunduh...' : 'Download Excel (.xlsx)'"></span>
            </button>
        </div>
    </div>
</div>
