<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col items-start gap-1 sm:gap-1.5">
            <div>
                <a href="{{ route('disposals.index') }}" 
                   class="inline-flex items-center space-x-1.5 px-2.5 py-1 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-lg text-xs font-bold transition shadow-2xs cursor-pointer shrink-0" 
                   title="Kembali ke Daftar Disposal">
                    <i class="fa-solid fa-arrow-left text-[11px] text-slate-500"></i>
                    <span>Kembali</span>
                </a>
            </div>
            <h2 class="font-extrabold text-xl sm:text-2xl text-slate-900 tracking-tight leading-tight">
                Pengajuan Disposal Material / Scrap Besi
            </h2>
        </div>
    </x-slot>

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6"
         x-data="disposalCreateForm({
             stockOptions: {{ Js::from($stockOptionsByComponent ?? []) }},
             initialComponentId: '{{ old('items.0.component_id', $selectedComponentId ?? '') }}',
             initialType: '{{ old('disposal_type', 'scrap_iron') }}'
         })">

        @if ($errors->any())
            <div class="mb-4 p-4 bg-rose-50 border border-rose-200 rounded-2xl text-xs text-rose-800 space-y-1">
                <div class="font-extrabold flex items-center gap-1.5">
                    <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
                    <span>Periksa kembali isian pengajuan disposal:</span>
                </div>
                <ul class="list-disc pl-5 space-y-0.5">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('disposals.store') }}" enctype="multipart/form-data" 
              class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8 space-y-6">
            @csrf

            <!-- Section 1: General Info -->
            <div class="space-y-4">
                <h3 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-3">1. Informasi Pengajuan Disposal</h3>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                            Kategori Material Disposal <span class="text-rose-500">*</span>
                        </label>
                        <select name="disposal_type" x-model="disposalType" required class="w-full px-3.5 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none">
                            <option value="scrap_iron">Scrap Besi / Potongan Pelat Baja</option>
                            <option value="damaged_part">Komponen Rusak Fisik / Cacat Fabrikasi</option>
                            <option value="expired_chemical">Chemical / Cat / Thinner Kadaluarsa</option>
                            <option value="obsolete">Komponen Obsolete / Tidak Dipakai Lagi</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                            Estimasi Berat Timbangan (Kg)
                        </label>
                        <input type="number" 
                               step="0.01" 
                               name="estimated_weight_kg" 
                               value="{{ old('estimated_weight_kg') }}"
                               placeholder="Contoh: 450.5" 
                               class="w-full px-3.5 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                            Taksiran Nilai Sisa (Rp)
                        </label>
                        <input type="number" 
                               name="estimated_salvage_value" 
                               value="{{ old('estimated_salvage_value') }}"
                               placeholder="Contoh: 2500000" 
                               class="w-full px-3.5 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none">
                    </div>
                </div>

                <!-- Opsi Khusus Kategori Obsolete -->
                <div x-show="disposalType === 'obsolete'" x-cloak
                     class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 flex items-center justify-between gap-3">
                    <div>
                        <span class="block text-xs font-bold text-amber-950">Nonaktifkan Komponen dari Katalog Aktif (Obsolete)</span>
                        <span class="block text-[11px] text-amber-800">Jika setelah disposal total stok komponen menjadi 0, komponen otomatis diarsipkan agar tidak muncul di transaksi/WR baru (histori lama tetap utuh).</span>
                    </div>
                    <input type="checkbox"
                           name="deactivate_obsolete"
                           value="1"
                           {{ old('deactivate_obsolete', true) ? 'checked' : '' }}
                           class="w-4 h-4 rounded border-amber-300 text-amber-600 focus:ring-amber-500 cursor-pointer shrink-0">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                        Alasan Pengajuan Disposal / Scrap <span class="text-rose-500">*</span>
                    </label>
                    <textarea name="reason" 
                              rows="2" 
                              required 
                              placeholder="Jelaskan kondisi kerusakan atau alasan potongan material tidak dapat dimanfaatkan lagi..." 
                              class="w-full px-3.5 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none">{{ old('reason') }}</textarea>
                </div>
            </div>

            <!-- Section 2: Component Items Staged for Disposal -->
            <div class="space-y-4 pt-3 border-t border-slate-100">
                <h3 class="text-sm font-bold text-slate-900">2. Rincian Item Komponen yang Di-Afkir</h3>

                <div class="p-4 bg-rose-50/50 border border-rose-200 rounded-xl space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 uppercase mb-1">Komponen yang Di-Disposal:</label>
                            <select name="items[0][component_id]"
                                    x-model="componentId"
                                    @change="onComponentChange()"
                                    required
                                    class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white">
                                <option value="">-- Pilih Komponen --</option>
                                @foreach ($components as $comp)
                                    @php $stokTotal = (float) ($comp->total_stock_sum ?? $comp->total_stock ?? 0); @endphp
                                    <option value="{{ $comp->id }}">
                                        {{ $comp->part_number }} - {{ $comp->name }} (Stok: {{ number_format($stokTotal, 0) }} {{ $comp->uom }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 uppercase mb-1">Diambil dari Rak / Slot:</label>
                            <select x-model="selectedSlotIndex"
                                    @change="onSlotChange()"
                                    :disabled="availableSlots.length === 0"
                                    required
                                    class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-400">
                                <template x-if="availableSlots.length === 0">
                                    <option value="">-- Tidak ada stok tersedia di rak --</option>
                                </template>
                                <template x-for="(slot, idx) in availableSlots" :key="idx">
                                    <option :value="idx" x-text="slot.label"></option>
                                </template>
                            </select>
                            <input type="hidden" name="items[0][from_location_id]" :value="selectedLocationId">
                            <input type="hidden" name="items[0][specific_location_code]" :value="selectedSpecificCode">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-[11px] font-bold text-slate-700 uppercase">Jumlah Di-Disposal (Qty):</label>
                                <button type="button"
                                        x-show="maxQty > 0"
                                        @click="qty = maxQty"
                                        class="text-[10px] font-extrabold text-rose-700 bg-rose-100 hover:bg-rose-200 px-1.5 py-0.5 rounded cursor-pointer">
                                    Max (<span x-text="maxQty"></span>)
                                </button>
                            </div>
                            <input type="number" 
                                   step="0.01" 
                                   name="items[0][quantity]" 
                                   x-model.number="qty"
                                   min="0.01" 
                                   :max="maxQty > 0 ? maxQty : null"
                                   required 
                                   class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg font-bold bg-white">
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-700 uppercase mb-1">Keterangan Kondisi Fisik:</label>
                            <input type="text" 
                                   name="items[0][condition_description]" 
                                   value="{{ old('items.0.condition_description') }}"
                                   placeholder="Contoh: Tabung silinder bocor parah, drat rusak, karat parah..." 
                                   class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white">
                        </div>
                    </div>

                    <div data-drop-zone>
                        <label class="block text-[11px] font-bold text-slate-700 uppercase mb-1">Foto Bukti Fisik Kerusakan / Timbangan Scrap:</label>
                        <input type="file" 
                               name="items[0][photo]" 
                               accept="image/*" 
                               class="block w-full text-xs text-slate-500 file:mr-4 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-slate-900 file:text-white cursor-pointer">
                    </div>
                </div>
            </div>

            <!-- Submit Section -->
            <div class="pt-4 border-t border-slate-100 flex items-center justify-end space-x-3">
                <a href="{{ route('disposals.index') }}" class="px-5 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition">
                    Batal
                </a>
                <button type="submit"
                        :disabled="availableSlots.length === 0"
                        class="px-6 py-2.5 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl shadow transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                    Kirim Pengajuan Disposal
                </button>
            </div>
        </form>
    </div>

    <script>
        window.disposalCreateForm = function disposalCreateForm(config) {
            return {
                stockOptions: config.stockOptions || {},
                componentId: config.initialComponentId || '',
                disposalType: config.initialType || 'scrap_iron',
                availableSlots: [],
                selectedSlotIndex: '0',
                selectedLocationId: '',
                selectedSpecificCode: '',
                maxQty: 0,
                qty: 1,
                init() {
                    if (this.componentId) {
                        this.onComponentChange();
                    }
                },
                onComponentChange() {
                    this.availableSlots = this.stockOptions[this.componentId] || [];
                    if (this.availableSlots.length > 0) {
                        this.selectedSlotIndex = '0';
                        this.onSlotChange();
                    } else {
                        this.selectedSlotIndex = '';
                        this.selectedLocationId = '';
                        this.selectedSpecificCode = '';
                        this.maxQty = 0;
                    }
                },
                onSlotChange() {
                    const slot = this.availableSlots[Number(this.selectedSlotIndex)];
                    if (!slot) return;
                    this.selectedLocationId = slot.location_id;
                    this.selectedSpecificCode = slot.specific_location_code || '';
                    this.maxQty = Number(slot.quantity || 0);
                    if (this.qty > this.maxQty) {
                        this.qty = this.maxQty;
                    }
                }
            };
        };
    </script>
</x-app-layout>
