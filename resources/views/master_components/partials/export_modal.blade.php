<!-- MODAL PILIHAN EXPORT EXCEL MASTER KOMPONEN -->
<div x-data="{
        open: false,
        scope: 'all',
        category: 'all',
        stockCondition: 'all',
        rackStatus: 'all',
        hasCurrentFilter: {{ (request()->filled('search') || request()->filled('category') || request()->filled('low_stock') || request()->filled('unallocated') || request()->filled('uncategorized')) ? 'true' : 'false' }},
        init() {
            if (this.hasCurrentFilter) {
                this.scope = 'current_filter';
            }
        }
     }"
     @open-export-modal.window="open = true"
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
                    <h3 class="text-sm font-extrabold text-slate-900">Export Excel Saldo Komponen</h3>
                    <p class="text-[11px] text-slate-500">Kolom: Kode Komponen, Nama Komponen, Saldo Komponen</p>
                </div>
            </div>
            <button type="button" @click="open = false" class="w-7 h-7 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center cursor-pointer text-xs">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="GET" action="{{ route('components.export') }}" @submit="setTimeout(() => open = false, 300)" class="space-y-3">
            <div class="space-y-2">
                <label class="block text-xs font-bold text-slate-700">Pilih Cakupan Data:</label>

                <!-- 1. Semua Data -->
                <label class="flex items-start space-x-2.5 p-3 rounded-xl border cursor-pointer transition"
                       :class="scope === 'all' ? 'border-blue-500 bg-blue-50/50' : 'border-slate-200 hover:bg-slate-50'">
                    <input type="radio" name="scope" value="all" x-model="scope" class="mt-0.5 text-blue-600">
                    <div class="text-xs">
                        <div class="font-extrabold text-slate-900">Semua Data Master Komponen</div>
                        <div class="text-[11px] text-slate-500">Seluruh komponen katalog resmi (tidak termasuk ad-hoc WR).</div>
                    </div>
                </label>

                <!-- 2. Sesuai Filter Layar -->
                <label class="flex items-start space-x-2.5 p-3 rounded-xl border cursor-pointer transition"
                       :class="scope === 'current_filter' ? 'border-blue-500 bg-blue-50/50' : 'border-slate-200 hover:bg-slate-50'">
                    <input type="radio" name="scope" value="current_filter" x-model="scope" class="mt-0.5 text-blue-600">
                    <div class="text-xs">
                        <div class="font-extrabold text-slate-900">Sesuai Filter Layar Saat Ini</div>
                        <div class="text-[11px] text-slate-500">
                            @if(request()->filled('search') || request()->filled('category') || request()->filled('low_stock') || request()->filled('unallocated') || request()->filled('uncategorized'))
                                Mengikuti filter aktif di halaman saat ini.
                            @else
                                Tidak ada filter aktif di layar (sama dengan semua data).
                            @endif
                        </div>
                    </div>
                </label>

                <!-- 3. Filter Kustom -->
                <label class="flex items-start space-x-2.5 p-3 rounded-xl border cursor-pointer transition"
                       :class="scope === 'custom' ? 'border-blue-500 bg-blue-50/50' : 'border-slate-200 hover:bg-slate-50'">
                    <input type="radio" name="scope" value="custom" x-model="scope" class="mt-0.5 text-blue-600">
                    <div class="text-xs">
                        <div class="font-extrabold text-slate-900">Filter Kustom</div>
                        <div class="text-[11px] text-slate-500">Pilih kategori, kondisi saldo, atau status rak secara spesifik.</div>
                    </div>
                </label>
            </div>

            <!-- Hidden inputs for current_filter -->
            <template x-if="scope === 'current_filter'">
                <div>
                    @if(request()->filled('search'))
                        <input type="hidden" name="search" value="{{ request('search') }}">
                    @endif
                    @if(request()->filled('category'))
                        <input type="hidden" name="category" value="{{ request('category') }}">
                    @endif
                    @if(request()->filled('low_stock'))
                        <input type="hidden" name="low_stock" value="{{ request('low_stock') }}">
                    @endif
                    @if(request()->filled('unallocated'))
                        <input type="hidden" name="unallocated" value="{{ request('unallocated') }}">
                    @endif
                    @if(request()->filled('uncategorized'))
                        <input type="hidden" name="uncategorized" value="{{ request('uncategorized') }}">
                    @endif
                </div>
            </template>

            <!-- Custom Filter Controls -->
            <div x-show="scope === 'custom'" x-cloak class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-2.5">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Kategori Komponen</label>
                    <select name="category" x-model="category" :disabled="scope !== 'custom'" class="w-full px-3 py-2 text-xs font-bold bg-white border border-slate-300 rounded-xl">
                        <option value="all">Semua Kategori</option>
                        @foreach($categories ?? [] as $catCode => $catLabel)
                            <option value="{{ $catCode }}">{{ $catLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Kondisi Saldo</label>
                        <select name="stock_condition" x-model="stockCondition" :disabled="scope !== 'custom'" class="w-full px-3 py-2 text-xs font-bold bg-white border border-slate-300 rounded-xl">
                            <option value="all">Semua Saldo</option>
                            <option value="positive">Ada Saldo (&gt; 0)</option>
                            <option value="zero">Saldo Kosong (= 0)</option>
                            <option value="low_stock">Stok Kritis (Low Stock)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Status Rak</label>
                        <select name="rack_status" x-model="rackStatus" :disabled="scope !== 'custom'" class="w-full px-3 py-2 text-xs font-bold bg-white border border-slate-300 rounded-xl">
                            <option value="all">Semua Rak</option>
                            <option value="allocated">Sudah di Rak</option>
                            <option value="unallocated">Belum di Rak</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="pt-2 flex items-center justify-end space-x-2 border-t border-slate-100">
                <button type="button" @click="open = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        style="background-color: #0a2342; color: #ffffff;"
                        class="px-5 py-2 rounded-xl hover:opacity-95 text-xs font-extrabold shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                    <i class="fa-solid fa-download text-teal-400"></i>
                    <span>Download Excel (.xlsx)</span>
                </button>
            </div>
        </form>
    </div>
</div>
