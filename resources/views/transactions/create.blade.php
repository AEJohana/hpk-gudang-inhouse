<x-app-layout>
    @php
        $slotCatalog = $slotCatalog ?? [];
    @endphp
    <x-slot name="header">
        <div class="flex flex-col items-start gap-1 sm:gap-1.5">
            <div>
                <a href="{{ route('transactions.index') }}" 
                   class="inline-flex items-center space-x-1.5 px-2.5 py-1 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-lg text-xs font-bold transition shadow-2xs cursor-pointer shrink-0" 
                   title="Kembali ke Riwayat Transaksi">
                    <i class="fa-solid fa-arrow-left text-[11px] text-slate-500"></i>
                    <span>Kembali</span>
                </a>
            </div>
            <h2 class="font-extrabold text-xl sm:text-2xl text-slate-900 tracking-tight leading-tight">
                Transaksi Komponen Gudang
            </h2>
        </div>
    </x-slot>

    <div class="max-w-xl mx-auto px-3 sm:px-4 py-4 sm:py-6" x-data="transactionForm()">
        <form x-ref="txForm" method="POST" action="{{ route('transactions.store') }}" @submit="validateSubmit($event)" class="space-y-4">
            @csrf

            @if ($components->isEmpty())
                <div class="p-3.5 bg-slate-50 border border-slate-200 rounded-xl flex items-start space-x-3 text-xs text-slate-700">
                    <i class="fa-solid fa-circle-info text-slate-500 text-sm mt-0.5"></i>
                    <div class="flex-1">
                        <p class="font-medium text-slate-900">Belum Ada Master Komponen</p>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Silakan daftarkan master komponen terlebih dahulu sebelum melakukan transaksi.
                        </p>
                        @can('master-komponen.create')
                        <div class="mt-2">
                            <a href="{{ route('components.create') }}" class="inline-flex items-center px-2.5 py-1 bg-slate-800 hover:bg-slate-700 text-white rounded-lg text-[11px] font-medium transition">
                                Tambah Komponen
                            </a>
                        </div>
                        @endcan
                    </div>
                </div>
            @endif

            <!-- UNIFIED FORMAL CARD CONTAINER -->
            <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-4 sm:p-5 space-y-3.5">
                
                <!-- 1. BAR JENIS TRANSAKSI (3 CLEAN TABS - TANPA DROPDOWN GANDA) -->
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="text-xs font-medium text-slate-700">Jenis Transaksi</label>
                        <span class="text-[11px] text-slate-400">Petugas: {{ auth()->user()->name }}</span>
                    </div>

                    <div class="grid grid-cols-3 gap-1 p-1 bg-slate-100 rounded-xl">
                        <button type="button" 
                                @click="setTxType('inbound')" 
                                :class="txType === 'inbound' ? 'bg-emerald-600 text-white shadow-xs font-bold' : 'text-slate-600 hover:text-emerald-700 font-medium'"
                                class="py-2 px-2 text-xs rounded-lg transition text-center cursor-pointer">
                            Barang Masuk
                            <span class="sr-only">Inbound (Barang Masuk / Penerimaan)</span>
                        </button>
                        <button type="button" 
                                @click="setTxType('outbound')" 
                                :class="txType === 'outbound' ? 'bg-rose-600 text-white shadow-xs font-bold' : 'text-slate-600 hover:text-rose-700 font-medium'"
                                class="py-2 px-2 text-xs rounded-lg transition text-center cursor-pointer">
                            Barang Keluar
                            <span class="sr-only">Outbound (Barang Keluar / Perakitan)</span>
                        </button>
                        <button type="button" 
                                @click="setTxType('transfer')" 
                                :class="txType === 'transfer' ? 'bg-blue-600 text-white shadow-xs font-bold' : 'text-slate-600 hover:text-blue-700 font-medium'"
                                class="py-2 px-2 text-xs rounded-lg transition text-center cursor-pointer">
                            Transfer Rak
                            <span class="sr-only">Transfer Antar Rak / Zona</span>
                        </button>
                    </div>

                    <!-- Hidden Input for Form Submission -->
                    <input type="hidden" name="type" :value="txType">
                </div>

                <!-- 2. PEMINDAI KAMERA (CLEAN BUTTON) -->
                <div class="space-y-2">
                    <button type="button" 
                            @click="toggleCameraScanner()" 
                            class="w-full py-2 px-3 bg-white hover:bg-slate-50 text-slate-700 text-xs font-medium rounded-xl border border-slate-300 shadow-2xs transition flex items-center justify-center space-x-1.5 cursor-pointer">
                        <i class="fa-solid fa-camera text-slate-500 text-xs"></i>
                        <span x-text="scannerActive ? 'Tutup Pemindai Kamera' : 'Buka Pemindai QR / Barcode'"></span>
                    </button>

                    <!-- Camera Viewport Box -->
                    <div x-show="scannerActive" style="display: none;" class="p-3 bg-slate-950 rounded-xl border border-slate-800 transition-all">
                        <div class="max-w-[200px] mx-auto aspect-square relative flex items-center justify-center overflow-hidden rounded-lg bg-black">
                            <div id="tx-camera-reader" class="w-full"></div>
                            <div class="absolute inset-x-4 top-1/2 -translate-y-1/2 h-0.5 bg-amber-400 shadow-xs pointer-events-none"></div>
                        </div>
                        <p class="text-center text-[11px] text-slate-400 mt-2">Arahkan kamera ke label QR / Barcode part</p>
                    </div>
                </div>

                <!-- 3. PRATINJAU FOTO KOMPONEN -->
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Pratinjau Komponen</label>
                    <div class="w-full min-h-[120px] rounded-xl border border-slate-200 bg-slate-50/60 flex flex-col items-center justify-center p-3 overflow-hidden text-center transition">
                        <template x-if="selectedComp && selectedComp.image_url">
                            <div class="flex flex-col items-center space-y-1">
                                <img :src="selectedComp.image_url" 
                                     onerror="this.src='{{ asset('images/placeholder_part.svg') }}'" 
                                     :alt="selectedComp.name" 
                                     class="h-24 max-w-full object-contain rounded-lg border border-slate-200 bg-white shadow-2xs">
                                <span class="text-[10px] font-mono text-slate-600 bg-slate-200/70 px-2 py-0.5 rounded" x-text="selectedComp.part_number"></span>
                            </div>
                        </template>
                        <template x-if="!selectedComp || !selectedComp.image_url">
                            <div class="text-slate-400 text-xs py-4 flex flex-col items-center space-y-1">
                                <i class="fa-regular fa-image text-xl text-slate-300"></i>
                                <span class="text-[11px]">Pratinjau fisik part akan muncul saat dipilih</span>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- 4. COMBOBOX: SEARCHABLE AUTOCOMPLETE DROPDOWN DALAM 1 KOTAK -->
                <div class="relative" @click.away="dropdownOpen = false">
                    <label class="block text-xs font-medium text-slate-700 mb-1">Kode / Nama Komponen</label>
                    
                    <div class="relative">
                        <input type="text" 
                               x-model="searchQuery" 
                               @focus="dropdownOpen = true" 
                               @input="onInputSearch()" 
                               @keydown.enter.prevent="onEnterKey()"
                               placeholder="Ketik kode part atau klik untuk pilih..." 
                               class="w-full pl-3 pr-10 py-2.5 text-xs border border-slate-300 rounded-xl focus:ring-1 focus:ring-slate-900 focus:outline-none font-mono text-slate-800 bg-white">
                        
                        <!-- Toggle / Clear Button -->
                        <div class="absolute right-2.5 top-2.5 flex items-center space-x-1">
                            <button type="button" 
                                    x-show="searchQuery" 
                                    @click="clearSelection()" 
                                    class="text-slate-400 hover:text-slate-600 p-0.5" 
                                    title="Bersihkan">
                                <i class="fa-solid fa-xmark text-xs"></i>
                            </button>
                            <button type="button" 
                                    @click="dropdownOpen = !dropdownOpen" 
                                    class="text-slate-400 hover:text-slate-600 p-0.5">
                                <i class="fa-solid fa-chevron-down text-xs transition-transform" :class="{ 'rotate-180': dropdownOpen }"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Floating Searchable Dropdown List -->
                    <div x-show="dropdownOpen" 
                         style="display: none;" 
                         class="absolute z-30 left-0 right-0 mt-1 max-h-56 overflow-y-auto bg-white border border-slate-200 rounded-xl shadow-lg divide-y divide-slate-100">
                        <template x-for="comp in filteredComponents" :key="comp.id">
                            <div @click="selectComponent(comp)" 
                                 class="p-2.5 hover:bg-slate-50 cursor-pointer flex items-center justify-between text-xs transition">
                                <div class="min-w-0 pr-2">
                                    <span class="font-mono font-semibold text-slate-900 block" x-text="comp.part_number"></span>
                                    <span class="text-slate-600 text-[11px] truncate block" x-text="comp.name"></span>
                                </div>
                                <div class="text-right shrink-0">
                                    <span class="text-[11px] font-semibold text-slate-700 block" x-text="comp.total_stock + ' ' + comp.uom"></span>
                                </div>
                            </div>
                        </template>
                        <div x-show="filteredComponents.length === 0" class="p-3 text-center text-xs text-slate-400">
                            Tidak ada komponen yang cocok
                        </div>
                    </div>

                    <div x-show="errorMessage" style="display: none;" class="mt-1 p-2 bg-rose-50 border border-rose-200 text-rose-700 text-[11px] rounded-lg" x-text="errorMessage"></div>
                </div>

                <!-- 5. NAMA BARANG & SALDO GUDANG (READ-ONLY) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Nama Komponen</label>
                        <div class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-slate-50 text-slate-800 min-h-[38px] flex items-center">
                            <span x-text="selectedComp ? selectedComp.name : '-'"
                                  :class="selectedComp ? 'font-medium text-slate-900' : 'text-slate-400 italic text-[11px]'"></span>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Stok Saat Ini</label>
                        <div class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-slate-50 text-slate-800 min-h-[38px] flex items-center justify-between">
                            <span x-text="selectedComp ? (selectedComp.total_stock + ' ' + (selectedComp.uom || 'Pcs')) : '-'"
                                  :class="selectedComp ? 'font-semibold text-slate-900' : 'text-slate-400 italic text-[11px]'"></span>
                            <template x-if="selectedComp">
                                <span class="text-[10px] px-2 py-0.5 rounded"
                                      :class="selectedComp.is_low_stock ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-slate-100 text-slate-600 border border-slate-200'"
                                      x-text="selectedComp.is_low_stock ? 'Perlu Restock' : 'Aman'"></span>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- 6. RAK / SLOT PENYIMPANAN (SEARCHABLE COMBOBOX KODE MURNI) -->
                <div class="space-y-2.5">
                    <template x-if="txType === 'outbound' || txType === 'transfer'">
                        <div class="relative" @click.away="closeFromSlotDropdown()">
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-medium text-slate-700">Ambil dari Rak</label>
                                <template x-if="selectedComp">
                                    <span class="text-[11px] font-bold px-2 py-0.5 rounded-md border"
                                          :class="availableStockAtOrigin() > 0 ? 'bg-blue-50 text-blue-800 border-blue-200' : 'bg-rose-50 text-rose-700 border-rose-200'">
                                        Tersedia di rak: <span x-text="availableStockAtOrigin() + ' ' + (selectedComp.uom || 'PCS')"></span>
                                    </span>
                                </template>
                            </div>
                            <div class="relative">
                                <input type="text"
                                       x-model="fromSlotQuery"
                                       @focus="fromSlotOpen = true; $el.select()"
                                       @input="fromSlotOpen = true"
                                       @keydown.enter.prevent="onFromSlotEnter()"
                                       placeholder="Ketik kode rak/slot asal (mis. R1-L1-04)..."
                                       autocomplete="off"
                                       class="w-full pl-3 pr-10 py-2 text-xs font-mono font-semibold border border-slate-300 rounded-xl focus:ring-1 focus:ring-slate-900 focus:outline-none text-slate-800 bg-white">
                                <div class="absolute right-2.5 top-2 flex items-center space-x-1">
                                    <button type="button"
                                            x-show="fromSlotQuery || fromSpecificCode"
                                            @click="clearFromSlot()"
                                            class="text-slate-400 hover:text-slate-600 p-0.5 cursor-pointer"
                                            title="Bersihkan Rak Asal">
                                        <i class="fa-solid fa-xmark text-xs"></i>
                                    </button>
                                    <button type="button"
                                            @click="fromSlotOpen = !fromSlotOpen"
                                            class="text-slate-400 hover:text-slate-600 p-0.5 cursor-pointer">
                                        <i class="fa-solid fa-chevron-down text-xs transition-transform" :class="{ 'rotate-180': fromSlotOpen }"></i>
                                    </button>
                                </div>
                            </div>

                            <div x-show="fromSlotOpen"
                                 style="display: none;"
                                 class="absolute z-30 left-0 right-0 mt-1 max-h-56 overflow-y-auto bg-white border border-slate-200 rounded-xl shadow-lg divide-y divide-slate-100">
                                <template x-for="slot in filteredFromSlots" :key="'from-' + slot.code">
                                    <div @click="selectFromSlot(slot)"
                                         class="px-3 py-2 hover:bg-slate-50 cursor-pointer flex items-center justify-between text-xs transition"
                                         :class="fromSpecificCode === slot.code ? 'bg-blue-50/70' : ''">
                                        <span class="font-mono font-semibold text-slate-900" x-text="slot.code"></span>
                                        <template x-if="selectedComp">
                                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-md border shrink-0"
                                                  :class="slotStockQty(slot.code) > 0 ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-400 border-slate-200'"
                                                  x-text="slotStockQty(slot.code) + ' ' + (selectedComp.uom || 'PCS')"></span>
                                        </template>
                                    </div>
                                </template>
                                <div x-show="filteredFromSlots.length === 0" class="p-3 text-center text-xs text-slate-400">
                                    Kode rak/slot tidak ditemukan
                                </div>
                            </div>
                        </div>
                    </template>

                    <template x-if="txType === 'inbound' || txType === 'transfer' || txType === 'return'">
                        <div class="relative" @click.away="closeToSlotDropdown()">
                            <label class="block text-xs font-medium text-slate-700 mb-1">Simpan ke Rak</label>
                            <div class="relative">
                                <input type="text"
                                       x-model="toSlotQuery"
                                       @focus="toSlotOpen = true; $el.select()"
                                       @input="toSlotOpen = true"
                                       @keydown.enter.prevent="onToSlotEnter()"
                                       placeholder="Ketik kode rak/slot tujuan (mis. R1-L1-04)..."
                                       autocomplete="off"
                                       class="w-full pl-3 pr-10 py-2 text-xs font-mono font-semibold border border-slate-300 rounded-xl focus:ring-1 focus:ring-slate-900 focus:outline-none text-slate-800 bg-white">
                                <div class="absolute right-2.5 top-2 flex items-center space-x-1">
                                    <button type="button"
                                            x-show="toSlotQuery || toSpecificCode"
                                            @click="clearToSlot()"
                                            class="text-slate-400 hover:text-slate-600 p-0.5 cursor-pointer"
                                            title="Bersihkan Rak Tujuan">
                                        <i class="fa-solid fa-xmark text-xs"></i>
                                    </button>
                                    <button type="button"
                                            @click="toSlotOpen = !toSlotOpen"
                                            class="text-slate-400 hover:text-slate-600 p-0.5 cursor-pointer">
                                        <i class="fa-solid fa-chevron-down text-xs transition-transform" :class="{ 'rotate-180': toSlotOpen }"></i>
                                    </button>
                                </div>
                            </div>

                            <div x-show="toSlotOpen"
                                 style="display: none;"
                                 class="absolute z-30 left-0 right-0 mt-1 max-h-56 overflow-y-auto bg-white border border-slate-200 rounded-xl shadow-lg divide-y divide-slate-100">
                                <template x-for="slot in filteredToSlots" :key="'to-' + slot.code">
                                    <div @click="selectToSlot(slot)"
                                         class="px-3 py-2 hover:bg-slate-50 cursor-pointer flex items-center justify-between gap-2 text-xs transition"
                                         :class="toSpecificCode === slot.code ? 'bg-blue-50/70' : ''">
                                        <span class="font-mono font-semibold text-slate-900" x-text="slot.code"></span>
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <template x-if="slot.is_holding">
                                                <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 border border-slate-200">Transit</span>
                                            </template>
                                            <template x-if="!slot.is_holding && otherOccupantsForSlot(slot).length > 0">
                                                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-300"
                                                      x-text="'Terisi (' + otherOccupantsForSlot(slot).length + ' Part)'"></span>
                                            </template>
                                            <span x-show="toSpecificCode === slot.code" class="text-[10px] font-bold text-blue-700">
                                                <i class="fa-solid fa-check"></i>
                                            </span>
                                        </div>
                                    </div>
                                </template>
                                <div x-show="filteredToSlots.length === 0" class="p-3 text-center text-xs text-slate-400">
                                    Kode rak/slot tidak ditemukan
                                </div>
                            </div>
                        </div>
                    </template>

                    <!-- Peringatan Slot Tujuan Sudah Ditempati (Khusus Transfer Rak, Tanpa Barter) -->
                    <template x-if="txType === 'transfer' && destinationOtherOccupants().length > 0">
                        <div class="p-3 rounded-xl bg-amber-50 border border-amber-300 space-y-2 text-xs">
                            <div class="flex items-start gap-2">
                                <i class="fa-solid fa-triangle-exclamation text-amber-600 text-sm mt-0.5 shrink-0"></i>
                                <div class="min-w-0 flex-1">
                                    <p class="font-bold text-amber-950">
                                        Slot <span class="font-mono" x-text="toSpecificCode"></span> sudah ditempati komponen lain:
                                    </p>
                                    <div class="mt-1.5 space-y-1">
                                        <template x-for="occ in destinationOtherOccupants()" :key="'occ-' + occ.component_id">
                                            <div class="flex items-center justify-between gap-2 bg-white/90 px-2.5 py-1.5 rounded-lg border border-amber-200 text-[11px]">
                                                <div class="min-w-0 truncate">
                                                    <span class="font-mono font-bold text-slate-900" x-text="occ.part_number"></span>
                                                    <span class="text-slate-600" x-text="' — ' + occ.name"></span>
                                                </div>
                                                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded shrink-0"
                                                      :class="Number(occ.quantity || 0) > 0 ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200'"
                                                      x-text="Number(occ.quantity || 0) > 0 ? (Math.floor(Number(occ.quantity)) + ' ' + (occ.uom || 'PCS')) : 'Alamat Terdaftar • Stok 0'"></span>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>

                            <label class="flex items-start gap-2 pt-2 border-t border-amber-200 cursor-pointer">
                                <input type="checkbox"
                                       x-model="allowMergeSlot"
                                       class="mt-0.5 w-4 h-4 rounded border-amber-400 text-amber-600 focus:ring-amber-500 cursor-pointer shrink-0">
                                <span class="text-[11px] font-bold text-amber-950 leading-snug">
                                    Gabungkan ke slot yang sama (berbagi slot dengan komponen di atas)
                                </span>
                            </label>
                            <p class="text-[10px] text-amber-800 leading-snug">
                                Jika tidak ingin digabung, pindahkan dulu komponen penghuni di atas ke <strong>HOLDING</strong> (Transit) agar slot ini kosong.
                            </p>
                        </div>
                    </template>

                    <!-- Opsi Khusus Transfer Rak: Pindah Rak Sepenuhnya -->
                    <template x-if="txType === 'transfer'">
                        <label class="flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition"
                               :class="fullRelocation ? 'bg-blue-50 border-blue-300 ring-1 ring-blue-300' : 'bg-slate-50 border-slate-200 hover:bg-slate-100/70'">
                            <input type="checkbox"
                                   x-model="fullRelocation"
                                   @change="onFullRelocationToggle()"
                                   class="mt-0.5 w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 cursor-pointer shrink-0">
                            <div class="text-xs">
                                <span class="font-bold text-slate-900 block">Pindah Rak Sepenuhnya</span>
                                <span class="text-[11px] text-slate-600 leading-snug block mt-0.5">
                                    Otomatis memindahkan seluruh stok (Max Qty), membersihkan komponen dari rak lama, dan memperbarui alamat utama ke rak tujuan (riwayat tetap tersimpan).
                                </span>
                            </div>
                        </label>
                    </template>
                </div>

                <!-- 7. JUMLAH BARANG (QTY) - BILANGAN BULAT MURNI (INTEGER) -->
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="text-xs font-medium text-slate-700">Jumlah Barang (Qty)</label>
                        <span class="text-[11px] text-slate-500" x-text="selectedComp ? ('Satuan: ' + selectedComp.uom) : 'Satuan: Pcs'"></span>
                    </div>
                    <div class="flex items-center space-x-2">
                        <button type="button" 
                                @click="stepQty(-1)"
                                :disabled="txType === 'transfer' && fullRelocation"
                                class="w-10 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-sm flex items-center justify-center border border-slate-200 transition active:scale-95 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed">
                            -
                        </button>
                        <input type="number" 
                               step="1" 
                               :min="isZeroStockRelocation() ? 0 : 1"
                               :max="isStockLimited() && selectedComp ? availableStockAtOrigin() : null"
                               :readonly="txType === 'transfer' && fullRelocation"
                               placeholder="0"
                               x-model="itemQty" 
                               @input="onQtyInput()"
                               inputmode="numeric" 
                               class="w-full px-3 py-2 text-sm font-semibold text-center border border-slate-300 rounded-xl focus:ring-1 focus:ring-slate-900 focus:outline-none text-slate-900 read-only:bg-blue-50/70 read-only:text-blue-950">
                        <button type="button" 
                                @click="stepQty(1)"
                                :disabled="(txType === 'transfer' && fullRelocation) || (isStockLimited() && selectedComp && (parseInt(itemQty, 10) || 0) >= availableStockAtOrigin())"
                                class="w-10 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-sm flex items-center justify-center border border-slate-200 transition active:scale-95 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed">
                            +
                        </button>
                        <button type="button"
                                x-show="isStockLimited() && selectedComp"
                                @click="setMaxQty()"
                                :disabled="!selectedComp || availableStockAtOrigin() <= 0"
                                title="Isi otomatis sesuai stok maksimal yang tersedia di rak asal"
                                class="px-3 h-9 rounded-xl bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 font-extrabold text-xs transition shrink-0 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed">
                            Max
                        </button>
                    </div>
                    <p x-show="isZeroStockRelocation()"
                       style="display: none;"
                       class="mt-1.5 p-2 rounded-lg bg-blue-50 border border-blue-200 text-[11px] font-medium text-blue-800">
                        <i class="fa-solid fa-circle-info mr-1 text-blue-600"></i>
                        <strong>Mode Relokasi Alamat Rak (Stok 0):</strong> Alamat penyimpanan komponen akan dipindahkan ke slot tujuan tanpa mengubah saldo stok.
                    </p>
                    <p x-show="isStockLimited() && selectedComp && availableStockAtOrigin() <= 0 && !isZeroStockRelocation()"
                       style="display: none;"
                       class="mt-1.5 text-[11px] font-semibold text-rose-600">
                        Stok di rak asal kosong (0). Pilih rak lain yang memiliki stok, centang "Pindah Rak Sepenuhnya" (khusus Transfer) untuk relokasi alamat, atau lakukan Barang Masuk terlebih dahulu.
                    </p>
                </div>

                <!-- 8. TANGGAL REALTIME & CATATAN OPSIONAL (COLLAPSIBLE) -->
                <div x-data="{ expanded: false }" class="pt-1 border-t border-slate-100">
                    <button type="button" @click="expanded = !expanded" class="text-[11px] font-medium text-slate-600 hover:text-slate-900 flex items-center space-x-1 cursor-pointer">
                        <i class="fa-solid fa-chevron-right text-[8px] transition-transform" :class="{ 'rotate-90': expanded }"></i>
                        <span>Tanggal & Catatan Tambahan</span>
                    </button>
                    <div x-show="expanded" style="display: none;" class="mt-2 space-y-2 pt-1">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="text-[11px] font-medium text-slate-600">Tanggal Transaksi</label>
                                <span class="text-[10px] text-slate-500 bg-slate-100 px-2 py-0.5 rounded">Real-time</span>
                            </div>
                            <input type="date" 
                                   name="transaction_date" 
                                   value="{{ date('Y-m-d') }}" 
                                   readonly 
                                   class="w-full px-3 py-1.5 text-xs border border-slate-200 rounded-lg bg-slate-100 text-slate-700 font-normal cursor-not-allowed select-none focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-slate-600 mb-1">Catatan Transaksi</label>
                            <input type="text" 
                                   name="notes" 
                                   placeholder="Keterangan transaksi (opsional)..." 
                                   class="w-full px-3 py-1.5 text-xs border border-slate-300 rounded-lg focus:ring-1 focus:ring-slate-900 focus:outline-none text-slate-800">
                        </div>
                    </div>
                </div>

                <!-- 9. MULTI-ITEM STAGING LIST (MINIMALIST) -->
                <div class="pt-1 flex items-center justify-between border-t border-slate-100">
                    <button type="button" 
                            @click="addItemToTable()" 
                            :disabled="!selectedComp" 
                            class="text-xs font-medium text-slate-600 hover:text-slate-900 flex items-center space-x-1.5 py-1 px-1.5 rounded-lg hover:bg-slate-100 transition disabled:opacity-40 cursor-pointer">
                        <i class="fa-solid fa-plus text-[10px]"></i>
                        <span>Tambah ke Daftar Multi-Item</span>
                    </button>
                    <span class="text-[10px] font-medium text-slate-600 bg-slate-100 px-2 py-0.5 rounded" 
                          x-show="items.length > 0" 
                          x-text="items.length + ' Part Siap'"></span>
                </div>

                <!-- Staged List Items -->
                <div x-show="items.length > 0" class="space-y-1.5 pt-1">
                    <template x-for="(item, idx) in items" :key="idx">
                        <div class="p-2 bg-slate-50 border border-slate-200 rounded-lg flex items-center justify-between gap-2 text-xs">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center space-x-2">
                                    <span class="font-mono font-semibold text-slate-900 text-xs" x-text="item.part_number"></span>
                                    <span class="text-slate-600 truncate max-w-[150px] text-[11px]" x-text="item.name"></span>
                                </div>
                                <div class="text-[10px] font-mono text-slate-500 mt-0.5 flex items-center gap-1.5 flex-wrap">
                                    <span x-text="item.route_label"></span>
                                    <span x-show="item.full_relocation" class="px-1.5 py-0.2 rounded bg-blue-100 text-blue-800 font-sans font-semibold text-[9px]" x-text="Number(item.quantity) === 0 ? 'Relokasi Stok 0' : 'Pindah Sepenuhnya'"></span>
                                    <span x-show="item.allow_merge_slot" class="px-1.5 py-0.2 rounded bg-amber-100 text-amber-800 font-sans font-semibold text-[9px]">Gabung Slot</span>
                                </div>
                            </div>
                            <div class="flex items-center space-x-2 shrink-0">
                                <span class="font-semibold text-slate-800 text-xs" x-text="item.quantity + ' ' + item.uom"></span>
                                <button type="button" @click="removeItem(idx)" class="text-slate-400 hover:text-rose-600 p-1 cursor-pointer">
                                    <i class="fa-solid fa-trash-can text-xs"></i>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- HIDDEN INPUTS FOR FORM SUBMISSION -->
                <!-- Scenario A: Single Item Instant Mode -->
                <template x-if="items.length === 0 && selectedComp">
                    <div>
                        <input type="hidden" name="items[0][component_id]" :value="selectedComp.id">
                        <input type="hidden" name="items[0][quantity]" :value="itemQty">
                        <input type="hidden" name="items[0][from_location_id]" :value="(txType === 'inbound') ? '' : (fromLocId || '')">
                        <input type="hidden" name="items[0][from_shelf_level]" :value="(txType === 'inbound') ? '' : (fromShelfLevel || '')">
                        <input type="hidden" name="items[0][from_slot_number]" :value="(txType === 'inbound') ? '' : (fromSlotNumber || '')">
                        <input type="hidden" name="items[0][from_specific_code]" :value="(txType === 'inbound') ? '' : (fromSpecificCode || '')">
                        <input type="hidden" name="items[0][to_location_id]" :value="(txType === 'outbound') ? '' : (toLocId || '')">
                        <input type="hidden" name="items[0][to_shelf_level]" :value="(txType === 'outbound') ? '' : (toShelfLevel || '')">
                        <input type="hidden" name="items[0][to_slot_number]" :value="(txType === 'outbound') ? '' : (toSlotNumber || '')">
                        <input type="hidden" name="items[0][to_specific_code]" :value="(txType === 'outbound') ? '' : (toSpecificCode || '')">
                        <input type="hidden" name="items[0][full_relocation]" :value="(txType === 'transfer' && fullRelocation) ? 1 : 0">
                        <input type="hidden" name="items[0][allow_merge_slot]" :value="(txType === 'transfer' && allowMergeSlot) ? 1 : 0">
                    </div>
                </template>

                <!-- Scenario B: Multi-Items Mode -->
                <template x-for="(item, idx) in items" :key="idx">
                    <div>
                        <input type="hidden" :name="'items[' + idx + '][component_id]'" :value="item.component_id">
                        <input type="hidden" :name="'items[' + idx + '][quantity]'" :value="item.quantity">
                        <input type="hidden" :name="'items[' + idx + '][from_location_id]'" :value="item.from_location_id || ''">
                        <input type="hidden" :name="'items[' + idx + '][from_shelf_level]'" :value="item.from_shelf_level || ''">
                        <input type="hidden" :name="'items[' + idx + '][from_slot_number]'" :value="item.from_slot_number || ''">
                        <input type="hidden" :name="'items[' + idx + '][from_specific_code]'" :value="item.from_specific_code || ''">
                        <input type="hidden" :name="'items[' + idx + '][to_location_id]'" :value="item.to_location_id || ''">
                        <input type="hidden" :name="'items[' + idx + '][to_shelf_level]'" :value="item.to_shelf_level || ''">
                        <input type="hidden" :name="'items[' + idx + '][to_slot_number]'" :value="item.to_slot_number || ''">
                        <input type="hidden" :name="'items[' + idx + '][to_specific_code]'" :value="item.to_specific_code || ''">
                        <input type="hidden" :name="'items[' + idx + '][full_relocation]'" :value="item.full_relocation ? 1 : 0">
                        <input type="hidden" :name="'items[' + idx + '][allow_merge_slot]'" :value="item.allow_merge_slot ? 1 : 0">
                    </div>
                </template>

                <!-- 10. TOMBOL KONFIRMASI TRANSAKSI (FORMAL NAVY HPK) -->
                <div class="pt-2">
                    <button type="submit" 
                            class="w-full py-2.5 px-4 bg-[#0a2342] hover:bg-slate-800 active:bg-slate-950 text-white font-medium text-xs rounded-xl shadow-2xs transition flex items-center justify-center space-x-1.5 cursor-pointer">
                        <span x-text="items.length > 0 ? ('Proses Transaksi (' + items.length + ' Item)') : 'Konfirmasi Transaksi'"></span>
                    </button>
                </div>

            </div>
        </form>

        <!-- POP-UP KEYAKINAN KONFIRMASI TRANSAKSI -->
        <div x-show="confirmModalOpen"
             style="display: none;"
             class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs"
             :class="{ 'pointer-events-none': !confirmModalOpen }">
            <div @click.away="confirmModalOpen = false"
                 class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md overflow-hidden">
                <div class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center">
                            <i class="fa-solid fa-circle-question text-base"></i>
                        </div>
                        <div>
                            <h4 class="font-extrabold text-sm text-slate-900">Konfirmasi Transaksi</h4>
                            <p class="text-[11px] text-slate-500">Pastikan data transaksi sudah benar sebelum diproses.</p>
                        </div>
                    </div>
                    <button type="button" @click="confirmModalOpen = false" class="text-slate-400 hover:text-slate-700 p-1 rounded-lg cursor-pointer">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="p-5 space-y-3 text-xs">
                    <p class="text-slate-700 font-medium leading-relaxed">
                        Apakah Anda sudah yakin ingin melakukan transaksi ini? Perubahan stok akan langsung tercatat ke sistem.
                    </p>

                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500 font-medium">Jenis Transaksi</span>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                                  :class="txTypeBadgeClass()"
                                  x-text="txTypeLabel()"></span>
                        </div>

                        <template x-if="items.length === 0 && selectedComp">
                            <div class="pt-2 border-t border-slate-200/80 space-y-1.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-500">Komponen</span>
                                    <span class="font-bold text-slate-900 text-right" x-text="selectedComp.part_number + ' — ' + selectedComp.name"></span>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-500">Lokasi Rak</span>
                                    <span class="font-mono font-bold text-slate-900 text-right" x-text="currentRouteLabel()"></span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span class="text-slate-500">Jumlah</span>
                                    <span class="font-mono font-bold text-slate-900" x-text="itemQty + ' ' + (selectedComp.uom || 'PCS')"></span>
                                </div>
                                <template x-if="txType === 'transfer'">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-slate-500">Mode Pindah</span>
                                        <div class="flex items-center gap-1 flex-wrap justify-end">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                                                  :class="fullRelocation ? 'bg-blue-50 text-blue-800 border-blue-200' : 'bg-slate-100 text-slate-700 border-slate-200'"
                                                  x-text="isZeroStockRelocation() ? 'Relokasi Alamat (Stok 0)' : (fullRelocation ? 'Pindah Rak Sepenuhnya' : 'Pindah Sebagian')"></span>
                                            <template x-if="allowMergeSlot && destinationOtherOccupants().length > 0">
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border bg-amber-50 text-amber-800 border-amber-300">Gabung Slot</span>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>

                        <template x-if="items.length > 0">
                            <div class="pt-2 border-t border-slate-200/80 flex items-center justify-between">
                                <span class="text-slate-500">Total Item</span>
                                <span class="font-bold text-slate-900" x-text="items.length + ' Komponen'"></span>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2">
                    <button type="button"
                            @click="confirmModalOpen = false"
                            class="px-4 py-2 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 text-xs font-semibold rounded-xl cursor-pointer">
                        Batal
                    </button>
                    <button type="button"
                            @click="proceedSubmit()"
                            class="px-4 py-2 bg-[#0a2342] hover:bg-slate-800 text-white text-xs font-bold rounded-xl shadow-xs cursor-pointer">
                        Ya, Yakin &amp; Proses
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Script for Transaction Flow and HTML5 QR Scanner -->
    <script>
        function transactionForm() {
            return {
                txType: '{{ $defaultType }}',
                searchQuery: '',
                selectedComp: null,
                itemQty: '',
                fromLocId: '',
                fromShelfLevel: '',
                fromSlotNumber: '',
                fromSpecificCode: '',
                fromSlotQuery: '',
                fromSlotOpen: false,
                toLocId: '',
                toShelfLevel: '',
                toSlotNumber: '',
                toSpecificCode: '',
                toSlotQuery: '',
                toSlotOpen: false,
                fullRelocation: '{{ $defaultType }}' === 'transfer',
                allowMergeSlot: false,
                items: [],
                errorMessage: null,
                scannerActive: false,
                html5QrCode: null,
                dropdownOpen: false,
                confirmModalOpen: false,
                confirmedSubmit: false,

                allSlots: {!! json_encode($slotCatalog) !!},

                allComponents: {!! json_encode($components->map(function($c) {
                    return [
                        'id' => (int) $c->id,
                        'part_number' => $c->part_number,
                        'name' => $c->name,
                        'uom' => $c->uom ?: 'PCS',
                        'total_stock' => (float) ($c->total_stock ?? 0),
                        'minimum_stock' => (float) ($c->minimum_stock ?? 0),
                        'default_location_id' => $c->default_location_id,
                        'default_slot_code' => $c->default_slot_code ?? null,
                        'primary_stock_location_id' => $c->primary_stock_location_id ?? null,
                        'primary_stock_slot_code' => $c->primary_stock_slot_code ?? null,
                        'location_stocks' => $c->location_stocks ?? new \stdClass(),
                        'slot_stocks' => $c->slot_stocks ?? new \stdClass(),
                        'is_low_stock' => (($c->minimum_stock ?? 0) > 0 && ($c->total_stock ?? 0) < $c->minimum_stock),
                        'is_wr_adhoc' => (bool) ($c->is_wr_adhoc ?? false),
                    ];
                })) !!},

                isAdhocBlockedForCurrentTab() {
                    return this.txType === 'inbound' || this.txType === 'transfer';
                },

                availableComponents() {
                    if (this.isAdhocBlockedForCurrentTab()) {
                        return this.allComponents.filter(c => !c.is_wr_adhoc);
                    }
                    return this.allComponents;
                },

                get filteredComponents() {
                    const pool = this.availableComponents();
                    if (!this.searchQuery || !this.searchQuery.trim()) {
                        return pool.slice(0, 40);
                    }
                    const q = this.searchQuery.toLowerCase().trim();
                    return pool.filter(c => 
                        (c.part_number && c.part_number.toLowerCase().includes(q)) || 
                        (c.name && c.name.toLowerCase().includes(q))
                    ).slice(0, 40);
                },

                matchesSlotQuery(code, query) {
                    const q = (query || '').trim().toLowerCase();
                    if (!q) return true;
                    const lowerCode = (code || '').toLowerCase();
                    if (lowerCode.includes(q)) return true;
                    const compactQ = q.replace(/[\s\-_]+/g, '');
                    const compactCode = lowerCode.replace(/[\s\-_]+/g, '');
                    return compactQ !== '' && compactCode.includes(compactQ);
                },

                get filteredFromSlots() {
                    const rawQ = (this.fromSlotQuery || '').trim();
                    const isUnchangedSelected = rawQ !== '' && this.fromSpecificCode && rawQ.toLowerCase() === this.fromSpecificCode.toLowerCase();
                    const effectiveQ = isUnchangedSelected ? '' : rawQ;

                    let list = effectiveQ
                        ? this.allSlots.filter(s => this.matchesSlotQuery(s.code, effectiveQ))
                        : this.allSlots.slice();

                    if (this.selectedComp) {
                        const withStock = [];
                        const withoutStock = [];
                        for (const s of list) {
                            if (this.slotStockQty(s.code) > 0) {
                                withStock.push(s);
                            } else {
                                withoutStock.push(s);
                            }
                        }
                        withStock.sort((a, b) => this.slotStockQty(b.code) - this.slotStockQty(a.code));
                        list = withStock.concat(withoutStock);
                    }

                    return list.slice(0, 60);
                },

                get filteredToSlots() {
                    const rawQ = (this.toSlotQuery || '').trim();
                    const isUnchangedSelected = rawQ !== '' && this.toSpecificCode && rawQ.toLowerCase() === this.toSpecificCode.toLowerCase();
                    const effectiveQ = isUnchangedSelected ? '' : rawQ;

                    const list = effectiveQ
                        ? this.allSlots.filter(s => this.matchesSlotQuery(s.code, effectiveQ))
                        : this.allSlots;

                    return list.slice(0, 60);
                },

                init() {
                    this.fullRelocation = (this.txType === 'transfer');
                    const presetId = '{{ request("component_id") }}';
                    if (presetId) {
                        this.lookupById(presetId);
                    }
                },

                findSlotByCode(code) {
                    if (!code) return null;
                    const target = String(code).trim().toLowerCase();
                    return this.allSlots.find(s => s.code.toLowerCase() === target) || null;
                },

                findSlotByLocationId(locId) {
                    if (!locId) return null;
                    return this.allSlots.find(s => String(s.location_id) === String(locId)) || null;
                },

                resolveComponentSlot(comp, preferredMode = 'origin') {
                    if (!comp) return null;
                    if (preferredMode === 'origin') {
                        return this.findSlotByCode(comp.primary_stock_slot_code)
                            || this.findSlotByCode(comp.default_slot_code)
                            || this.findSlotByLocationId(comp.primary_stock_location_id || comp.default_location_id);
                    }
                    return this.findSlotByCode(comp.default_slot_code)
                        || this.findSlotByCode(comp.primary_stock_slot_code)
                        || this.findSlotByLocationId(comp.default_location_id || comp.primary_stock_location_id);
                },

                selectFromSlot(slot) {
                    if (!slot) {
                        this.clearFromSlot();
                        return;
                    }
                    this.fromLocId = String(slot.location_id);
                    this.fromShelfLevel = slot.shelf_level || '';
                    this.fromSlotNumber = slot.slot_number || '';
                    this.fromSpecificCode = slot.code;
                    this.fromSlotQuery = slot.code;
                    this.fromSlotOpen = false;
                    this.onFromLocationChange();
                },

                clearFromSlot() {
                    this.fromLocId = '';
                    this.fromShelfLevel = '';
                    this.fromSlotNumber = '';
                    this.fromSpecificCode = '';
                    this.fromSlotQuery = '';
                    this.fromSlotOpen = false;
                    this.onFromLocationChange();
                },

                closeFromSlotDropdown() {
                    this.fromSlotOpen = false;
                    this.fromSlotQuery = this.fromSpecificCode || '';
                },

                onFromSlotEnter() {
                    const q = (this.fromSlotQuery || '').trim();
                    if (!q) {
                        this.clearFromSlot();
                        return;
                    }
                    const exact = this.findSlotByCode(q);
                    if (exact) {
                        this.selectFromSlot(exact);
                        return;
                    }
                    if (this.filteredFromSlots.length > 0) {
                        this.selectFromSlot(this.filteredFromSlots[0]);
                    }
                },

                selectToSlot(slot) {
                    if (!slot) {
                        this.clearToSlot();
                        return;
                    }
                    this.toLocId = String(slot.location_id);
                    this.toShelfLevel = slot.shelf_level || '';
                    this.toSlotNumber = slot.slot_number || '';
                    this.toSpecificCode = slot.code;
                    this.toSlotQuery = slot.code;
                    this.toSlotOpen = false;
                    this.allowMergeSlot = false;
                },

                clearToSlot() {
                    this.toLocId = '';
                    this.toShelfLevel = '';
                    this.toSlotNumber = '';
                    this.toSpecificCode = '';
                    this.toSlotQuery = '';
                    this.toSlotOpen = false;
                    this.allowMergeSlot = false;
                },

                otherOccupantsForSlot(slot) {
                    if (!slot || slot.is_holding || !Array.isArray(slot.occupants)) return [];
                    const currentCompId = this.selectedComp ? Number(this.selectedComp.id) : null;
                    return slot.occupants.filter(o => currentCompId === null || Number(o.component_id) !== currentCompId);
                },

                destinationOtherOccupants() {
                    if (this.txType !== 'transfer' || !this.toSpecificCode) return [];
                    const slot = this.findSlotByCode(this.toSpecificCode);
                    return this.otherOccupantsForSlot(slot);
                },

                isZeroStockRelocation() {
                    return this.txType === 'transfer'
                        && this.fullRelocation
                        && !!this.selectedComp
                        && this.availableStockAtOrigin() <= 0;
                },

                closeToSlotDropdown() {
                    this.toSlotOpen = false;
                    this.toSlotQuery = this.toSpecificCode || '';
                },

                onToSlotEnter() {
                    const q = (this.toSlotQuery || '').trim();
                    if (!q) {
                        this.clearToSlot();
                        return;
                    }
                    const exact = this.findSlotByCode(q);
                    if (exact) {
                        this.selectToSlot(exact);
                        return;
                    }
                    if (this.filteredToSlots.length > 0) {
                        this.selectToSlot(this.filteredToSlots[0]);
                    }
                },

                isStockLimited() {
                    return this.txType === 'outbound' || this.txType === 'transfer';
                },

                locationStockQty(locId) {
                    if (!this.selectedComp || !this.selectedComp.location_stocks) return 0;
                    const raw = this.selectedComp.location_stocks[String(locId)];
                    return Math.max(0, Math.floor(Number(raw || 0)));
                },

                slotStockQty(slotCode) {
                    if (!this.selectedComp || !slotCode) return 0;
                    if (this.selectedComp.slot_stocks && this.selectedComp.slot_stocks[slotCode] !== undefined) {
                        return Math.max(0, Math.floor(Number(this.selectedComp.slot_stocks[slotCode] || 0)));
                    }
                    return 0;
                },

                availableStockAtOrigin() {
                    if (!this.selectedComp) return 0;
                    if (!this.isStockLimited()) return null;

                    let base = 0;
                    if (this.fromSpecificCode) {
                        base = this.slotStockQty(this.fromSpecificCode);
                    } else if (this.fromLocId) {
                        base = this.locationStockQty(this.fromLocId);
                    } else {
                        base = Math.max(0, Math.floor(Number(this.selectedComp.total_stock || 0)));
                    }

                    const stagedQty = this.items
                        .filter(it => Number(it.component_id) === Number(this.selectedComp.id)
                            && String(it.from_specific_code || it.from_location_id || '') === String(this.fromSpecificCode || this.fromLocId || ''))
                        .reduce((sum, it) => sum + (Number(it.quantity) || 0), 0);

                    return Math.max(0, base - stagedQty);
                },

                setMaxQty() {
                    const max = this.availableStockAtOrigin();
                    if (max !== null && max > 0) {
                        this.itemQty = max;
                    } else if (this.txType === 'transfer' && this.fullRelocation && this.selectedComp) {
                        this.itemQty = 0;
                    }
                },

                onFullRelocationToggle() {
                    if (this.fullRelocation) {
                        this.setMaxQty();
                    } else if (Number(this.itemQty) === 0) {
                        this.itemQty = '';
                    }
                },

                onFromLocationChange() {
                    if (this.txType === 'transfer' && this.fullRelocation) {
                        this.setMaxQty();
                    } else if (this.isStockLimited() && this.itemQty) {
                        const max = this.availableStockAtOrigin();
                        if (max !== null && Number(this.itemQty) > max) {
                            this.itemQty = max > 0 ? max : '';
                        }
                    }
                },

                onQtyInput() {
                    if (this.itemQty !== '' && this.itemQty !== null) {
                        let n = Math.floor(Number(this.itemQty));
                        if (isNaN(n) || n < 1) {
                            this.itemQty = '';
                            return;
                        }
                        if (this.isStockLimited() && this.selectedComp) {
                            const max = this.availableStockAtOrigin();
                            if (max !== null && n > max) {
                                n = max > 0 ? max : '';
                            }
                        }
                        this.itemQty = n;
                    }
                },

                stepQty(delta) {
                    if (this.txType === 'transfer' && this.fullRelocation) return;
                    const current = parseInt(this.itemQty, 10) || 0;
                    let next = Math.max(1, current + delta);
                    if (this.isStockLimited() && this.selectedComp) {
                        const max = this.availableStockAtOrigin();
                        if (max !== null) {
                            next = max > 0 ? Math.min(max, next) : '';
                        }
                    }
                    this.itemQty = next;
                },

                setTxType(type) {
                    this.txType = type;
                    this.fullRelocation = (type === 'transfer');
                    this.allowMergeSlot = false;
                    this.errorMessage = null;

                    if (this.isAdhocBlockedForCurrentTab()) {
                        const notices = [];
                        if (this.selectedComp && this.selectedComp.is_wr_adhoc) {
                            const skippedPn = this.selectedComp.part_number;
                            this.clearSelection();
                            notices.push(`Komponen sementara WR "${skippedPn}" dikosongkan karena tidak dapat diproses di tab ${this.txTypeLabel()}.`);
                        }
                        if (this.items.some(i => i.is_wr_adhoc)) {
                            const removedCount = this.items.filter(i => i.is_wr_adhoc).length;
                            this.items = this.items.filter(i => !i.is_wr_adhoc);
                            notices.push(`${removedCount} item komponen sementara WR dihapus dari antrean karena tidak dapat diproses di tab ${this.txTypeLabel()}.`);
                        }
                        if (notices.length > 0) {
                            this.errorMessage = notices.join(' ');
                        }
                    }

                    if (type === 'inbound') {
                        this.clearFromSlot();
                        const destSlot = this.resolveComponentSlot(this.selectedComp, 'destination');
                        if (destSlot) this.selectToSlot(destSlot);
                        else this.clearToSlot();
                    } else if (type === 'outbound') {
                        this.clearToSlot();
                        const origSlot = this.resolveComponentSlot(this.selectedComp, 'origin');
                        if (origSlot) this.selectFromSlot(origSlot);
                        else this.clearFromSlot();
                    } else {
                        this.clearToSlot();
                        const origSlot = this.resolveComponentSlot(this.selectedComp, 'origin');
                        if (origSlot) this.selectFromSlot(origSlot);
                        else this.clearFromSlot();
                    }
                    this.onFromLocationChange();
                },

                selectComponent(comp) {
                    this.selectedComp = {
                        ...comp,
                        location_stocks: comp.location_stocks || {},
                        slot_stocks: comp.slot_stocks || {},
                        image_url: comp.image_url || ('/components/' + comp.id + '/photo-stream')
                    };
                    this.searchQuery = comp.part_number + ' - ' + comp.name;
                    this.itemQty = '';
                    this.fullRelocation = (this.txType === 'transfer');
                    this.allowMergeSlot = false;

                    if (this.txType === 'inbound') {
                        this.clearFromSlot();
                        const destSlot = this.resolveComponentSlot(comp, 'destination');
                        if (destSlot) this.selectToSlot(destSlot);
                        else this.clearToSlot();
                    } else if (this.txType === 'outbound') {
                        this.clearToSlot();
                        const origSlot = this.resolveComponentSlot(comp, 'origin');
                        if (origSlot) this.selectFromSlot(origSlot);
                        else this.clearFromSlot();
                    } else {
                        this.clearToSlot();
                        const origSlot = this.resolveComponentSlot(comp, 'origin');
                        if (origSlot) this.selectFromSlot(origSlot);
                        else this.clearFromSlot();
                        if (this.fullRelocation) {
                            this.setMaxQty();
                        }
                    }

                    this.dropdownOpen = false;
                    this.errorMessage = null;
                },

                clearSelection() {
                    this.selectedComp = null;
                    this.searchQuery = '';
                    this.dropdownOpen = false;
                    this.clearFromSlot();
                    this.clearToSlot();
                },

                currentRouteLabel() {
                    if (this.txType === 'inbound') {
                        return 'Masuk -> ' + (this.toSpecificCode || 'Otomatis');
                    }
                    if (this.txType === 'outbound') {
                        return (this.fromSpecificCode || 'Otomatis') + ' -> Keluar';
                    }
                    return (this.fromSpecificCode || 'Otomatis') + ' -> ' + (this.toSpecificCode || '-');
                },

                isSameTransferSpot() {
                    if (!this.toLocId) return false;
                    if (this.fromSpecificCode && this.toSpecificCode) {
                        return this.fromSpecificCode.toLowerCase() === this.toSpecificCode.toLowerCase();
                    }
                    return String(this.fromLocId || '') !== '' && String(this.fromLocId || '') === String(this.toLocId || '');
                },

                onInputSearch() {
                    this.dropdownOpen = true;
                    // If user clears input, reset selected component
                    if (!this.searchQuery.trim()) {
                        this.selectedComp = null;
                    }
                },

                onEnterKey() {
                    if (!this.searchQuery || !this.searchQuery.trim()) return;
                    const q = this.searchQuery.toLowerCase().trim();
                    
                    // 1. Try exact part_number match within components allowed for the active tab
                    const exact = this.availableComponents().find(c => c.part_number && c.part_number.toLowerCase() === q);
                    if (exact) {
                        this.selectComponent(exact);
                        return;
                    }

                    // 1b. If user typed/scanned a WR ad-hoc code on Barang Masuk / Transfer Rak, show clear notice immediately
                    if (this.isAdhocBlockedForCurrentTab()) {
                        const blockedAdhoc = this.allComponents.find(c => c.is_wr_adhoc && c.part_number && c.part_number.toLowerCase() === q);
                        if (blockedAdhoc) {
                            this.selectedComp = null;
                            this.dropdownOpen = false;
                            this.errorMessage = `Komponen "${blockedAdhoc.part_number}" adalah komponen sementara dari Work Request (Non-Master) dan tidak dapat diproses pada ${this.txTypeLabel()}.`;
                            return;
                        }
                    }

                    // 2. Try first match in filtered list
                    if (this.filteredComponents.length > 0) {
                        this.selectComponent(this.filteredComponents[0]);
                        return;
                    }

                    // 3. Fallback to API lookup
                    this.searchComponent();
                },

                toggleCameraScanner() {
                    this.scannerActive = !this.scannerActive;
                    if (this.scannerActive) {
                        this.$nextTick(() => {
                            this.startCamera();
                        });
                    } else {
                        this.stopCamera();
                    }
                },

                startCamera() {
                    if (typeof Html5Qrcode === 'undefined') return;

                    if (this.html5QrCode) {
                        this.stopCamera();
                    }

                    try {
                        this.html5QrCode = new Html5Qrcode('tx-camera-reader');
                        this.html5QrCode.start(
                            { facingMode: 'environment' },
                            { fps: 10, qrbox: { width: 180, height: 180 } },
                            (text) => {
                                this.searchQuery = text;
                                this.onEnterKey();
                                this.scannerActive = false;
                                this.stopCamera();
                            },
                            (err) => {}
                        ).then(() => {
                            if (!this.scannerActive) {
                                this.stopCamera();
                            }
                        }).catch(e => {
                            console.warn('Tx camera start error:', e);
                        });
                    } catch (e) {
                        console.warn('Tx camera init error:', e);
                    }
                },

                async stopCamera() {
                    if (this.html5QrCode) {
                        const scanner = this.html5QrCode;
                        this.html5QrCode = null;
                        try {
                            const state = typeof scanner.getState === 'function' ? scanner.getState() : null;
                            if (state === 2 || state === 3) {
                                await scanner.stop();
                            }
                        } catch (e) {
                            console.warn('Tx camera stop error:', e);
                        }
                        try {
                            scanner.clear();
                        } catch (e) {}
                    }
                },

                searchComponent() {
                    if (!this.searchQuery || !this.searchQuery.trim()) return;
                    this.errorMessage = null;

                    const masterParam = this.isAdhocBlockedForCurrentTab() ? '&master_only=1' : '';
                    fetch(`/api/components/search?q=${encodeURIComponent(this.searchQuery.trim())}${masterParam}`)
                        .then(res => res.json())
                        .then(res => {
                            if (res.success && res.data) {
                                const localMatch = this.allComponents.find(c => Number(c.id) === Number(res.data.id));
                                const resolved = localMatch || res.data;
                                if (this.isAdhocBlockedForCurrentTab() && resolved.is_wr_adhoc) {
                                    this.selectedComp = null;
                                    this.errorMessage = `Komponen "${resolved.part_number}" adalah komponen sementara dari Work Request (Non-Master) dan tidak dapat diproses pada ${this.txTypeLabel()}.`;
                                    return;
                                }
                                this.selectComponent(resolved);
                            } else {
                                this.selectedComp = null;
                                this.errorMessage = res.message || `Komponen "${this.searchQuery}" tidak ditemukan.`;
                            }
                        })
                        .catch(err => {
                            this.errorMessage = 'Terjadi kesalahan saat memeriksa data komponen.';
                        });
                },

                lookupById(id) {
                    const found = this.availableComponents().find(c => String(c.id) === String(id));
                    if (found) {
                        this.selectComponent(found);
                        return;
                    }
                    if (this.isAdhocBlockedForCurrentTab()) {
                        const blocked = this.allComponents.find(c => String(c.id) === String(id) && c.is_wr_adhoc);
                        if (blocked) {
                            this.errorMessage = `Komponen "${blocked.part_number}" adalah komponen sementara dari Work Request (Non-Master) dan tidak dapat diproses pada ${this.txTypeLabel()}.`;
                            return;
                        }
                    }
                    const masterParam = this.isAdhocBlockedForCurrentTab() ? '&master_only=1' : '';
                    fetch(`/api/components/search?q=${encodeURIComponent(id)}${masterParam}`)
                        .then(res => res.json())
                        .then(res => {
                            if (res.success && res.data) {
                                const localMatch = this.allComponents.find(c => Number(c.id) === Number(res.data.id));
                                this.selectComponent(localMatch || res.data);
                            }
                        });
                },

                addItemToTable() {
                    if (!this.selectedComp) return;
                    if (this.isAdhocBlockedForCurrentTab() && this.selectedComp.is_wr_adhoc) {
                        alert(`Komponen "${this.selectedComp.part_number}" adalah komponen sementara dari Work Request (Non-Master) dan tidak dapat diproses pada ${this.txTypeLabel()}.`);
                        return;
                    }
                    const zeroReloc = this.isZeroStockRelocation();
                    if (!zeroReloc && (!this.itemQty || Number(this.itemQty) <= 0)) {
                        alert('Jumlah quantity harus lebih besar dari 0');
                        return;
                    }
                    if (this.isStockLimited() && !zeroReloc) {
                        const max = this.availableStockAtOrigin();
                        if (max <= 0 || Number(this.itemQty) > max) {
                            alert('Jumlah melebihi stok tersedia di rak asal (' + max + ').');
                            return;
                        }
                    }
                    if (this.txType === 'transfer') {
                        if (!this.toLocId) {
                            alert('Silakan pilih rak/slot tujuan untuk Transfer Rak.');
                            return;
                        }
                        if (this.isSameTransferSpot()) {
                            alert('Rak/slot asal dan rak/slot tujuan tidak boleh sama.');
                            return;
                        }
                        if (this.destinationOtherOccupants().length > 0 && !this.allowMergeSlot) {
                            alert('Slot tujuan ' + this.toSpecificCode + ' sudah ditempati komponen lain. Centang "Gabungkan ke slot yang sama" atau pindahkan dulu penghuni slot tersebut ke HOLDING.');
                            return;
                        }
                    }

                    const fromLocIdVal = (this.txType === 'inbound') ? null : (this.fromLocId || null);
                    const toLocIdVal = (this.txType === 'outbound') ? null : (this.toLocId || null);

                    this.items.push({
                        component_id: this.selectedComp.id,
                        part_number: this.selectedComp.part_number,
                        name: this.selectedComp.name,
                        uom: this.selectedComp.uom,
                        image_url: this.selectedComp.image_url,
                        quantity: zeroReloc ? 0 : Math.floor(this.itemQty),
                        from_location_id: fromLocIdVal,
                        from_shelf_level: (this.txType === 'inbound') ? '' : (this.fromShelfLevel || ''),
                        from_slot_number: (this.txType === 'inbound') ? '' : (this.fromSlotNumber || ''),
                        from_specific_code: (this.txType === 'inbound') ? '' : (this.fromSpecificCode || ''),
                        to_location_id: toLocIdVal,
                        to_shelf_level: (this.txType === 'outbound') ? '' : (this.toShelfLevel || ''),
                        to_slot_number: (this.txType === 'outbound') ? '' : (this.toSlotNumber || ''),
                        to_specific_code: (this.txType === 'outbound') ? '' : (this.toSpecificCode || ''),
                        route_label: this.currentRouteLabel(),
                        full_relocation: (this.txType === 'transfer' && this.fullRelocation),
                        allow_merge_slot: (this.txType === 'transfer' && this.allowMergeSlot),
                        is_wr_adhoc: !!this.selectedComp.is_wr_adhoc,
                    });

                    // Reset staging box for next item (pertahankan default centang khusus Transfer Rak)
                    this.clearSelection();
                    this.itemQty = '';
                    this.fullRelocation = (this.txType === 'transfer');
                    this.allowMergeSlot = false;
                },

                removeItem(idx) {
                    this.items.splice(idx, 1);
                },

                validateSubmit(e) {
                    if (this.items.length === 0 && !this.selectedComp) {
                        e.preventDefault();
                        alert('Silakan scan atau pilih komponen terlebih dahulu!');
                        return false;
                    }
                    if (this.isAdhocBlockedForCurrentTab()) {
                        if (this.items.length > 0 && this.items.some(i => i.is_wr_adhoc)) {
                            e.preventDefault();
                            alert(`Terdapat komponen sementara Work Request (Non-Master) di daftar yang tidak dapat diproses pada ${this.txTypeLabel()}.`);
                            return false;
                        }
                        if (this.items.length === 0 && this.selectedComp && this.selectedComp.is_wr_adhoc) {
                            e.preventDefault();
                            alert(`Komponen "${this.selectedComp.part_number}" adalah komponen sementara dari Work Request (Non-Master) dan tidak dapat diproses pada ${this.txTypeLabel()}.`);
                            return false;
                        }
                    }
                    if (this.items.length === 0 && this.selectedComp) {
                        const zeroReloc = this.isZeroStockRelocation();
                        if (!zeroReloc && (!this.itemQty || Number(this.itemQty) <= 0)) {
                            e.preventDefault();
                            alert('Jumlah quantity harus minimal 1');
                            return false;
                        }
                        if (this.isStockLimited() && !zeroReloc) {
                            const max = this.availableStockAtOrigin();
                            if (max <= 0 || Number(this.itemQty) > max) {
                                e.preventDefault();
                                alert('Jumlah melebihi stok tersedia di rak asal (' + max + ').');
                                return false;
                            }
                        }
                        if (this.txType === 'transfer') {
                            if (!this.toLocId) {
                                e.preventDefault();
                                alert('Silakan pilih rak/slot tujuan untuk Transfer Rak.');
                                return false;
                            }
                            if (this.isSameTransferSpot()) {
                                e.preventDefault();
                                alert('Rak/slot asal dan rak/slot tujuan tidak boleh sama.');
                                return false;
                            }
                            if (this.destinationOtherOccupants().length > 0 && !this.allowMergeSlot) {
                                e.preventDefault();
                                alert('Slot tujuan ' + this.toSpecificCode + ' sudah ditempati komponen lain. Centang "Gabungkan ke slot yang sama" atau pindahkan dulu penghuni slot tersebut ke HOLDING.');
                                return false;
                            }
                        }
                    }
                    if (!this.confirmedSubmit) {
                        e.preventDefault();
                        this.confirmModalOpen = true;
                        return false;
                    }
                    return true;
                },

                txTypeLabel() {
                    if (this.txType === 'inbound') return 'Barang Masuk';
                    if (this.txType === 'outbound') return 'Barang Keluar';
                    return 'Transfer Rak';
                },

                txTypeBadgeClass() {
                    if (this.txType === 'inbound') return 'bg-emerald-50 text-emerald-700 border-emerald-200';
                    if (this.txType === 'outbound') return 'bg-rose-50 text-rose-700 border-rose-200';
                    return 'bg-blue-50 text-blue-700 border-blue-200';
                },

                proceedSubmit() {
                    this.confirmedSubmit = true;
                    this.confirmModalOpen = false;
                    this.$nextTick(() => {
                        this.$refs.txForm.submit();
                    });
                }
            };
        }
    </script>
</x-app-layout>
