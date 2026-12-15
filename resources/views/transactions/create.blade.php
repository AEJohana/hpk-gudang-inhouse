<x-app-layout>
    @php
        $slotCatalog = $slotCatalog ?? [];
        $hasSession = request()->hasSession();
        $initialType = $hasSession ? old('type', $defaultType) : $defaultType;
        if (!in_array($initialType, ['inbound', 'outbound', 'transfer', 'return'], true)) {
            $initialType = $defaultType;
        }
        $initialNotes = $hasSession ? (string) old('notes', '') : '';
        $oldItemsRaw = $hasSession ? old('items', []) : [];
        $restoredItems = [];
        if (is_array($oldItemsRaw) && count($oldItemsRaw) > 0) {
            $componentsById = $components->keyBy('id');
            $locationsById = $locations->keyBy('id');
            foreach ($oldItemsRaw as $rawItem) {
                if (!is_array($rawItem)) {
                    continue;
                }
                $cid = (int) ($rawItem['component_id'] ?? 0);
                $comp = $componentsById->get($cid);
                if (!$comp) {
                    continue;
                }
                $fromLocId = !empty($rawItem['from_location_id']) ? (string) $rawItem['from_location_id'] : '';
                $toLocId = !empty($rawItem['to_location_id']) ? (string) $rawItem['to_location_id'] : '';
                $fromCode = trim((string) ($rawItem['from_specific_code'] ?? ''));
                $toCode = trim((string) ($rawItem['to_specific_code'] ?? ''));
                if ($fromCode === '' && $fromLocId !== '' && ($fLoc = $locationsById->get((int) $fromLocId))) {
                    $fromCode = $fLoc->clean_rack_code;
                }
                if ($toCode === '' && $toLocId !== '' && ($tLoc = $locationsById->get((int) $toLocId))) {
                    $toCode = $tLoc->clean_rack_code;
                }

                if ($initialType === 'inbound') {
                    $routeLabel = 'Masuk -> ' . ($toCode ?: 'Otomatis');
                } elseif ($initialType === 'outbound') {
                    $routeLabel = ($fromCode ?: 'Otomatis') . ' -> Keluar';
                } else {
                    $routeLabel = ($fromCode ?: 'Otomatis') . ' -> ' . ($toCode ?: '-');
                }

                $restoredItems[] = [
                    'component_id' => $cid,
                    'part_number' => $comp->part_number,
                    'name' => $comp->name,
                    'uom' => $comp->uom ?: 'PCS',
                    'image_url' => '/components/' . $cid . '/photo-stream',
                    'quantity' => max(0, (int) floor((float) ($rawItem['quantity'] ?? 0))),
                    'from_location_id' => $fromLocId,
                    'from_shelf_level' => (string) ($rawItem['from_shelf_level'] ?? ''),
                    'from_slot_number' => (string) ($rawItem['from_slot_number'] ?? ''),
                    'from_specific_code' => $fromCode,
                    'to_location_id' => $toLocId,
                    'to_shelf_level' => (string) ($rawItem['to_shelf_level'] ?? ''),
                    'to_slot_number' => (string) ($rawItem['to_slot_number'] ?? ''),
                    'to_specific_code' => $toCode,
                    'route_label' => $routeLabel,
                    'full_relocation' => !empty($rawItem['full_relocation']) && $rawItem['full_relocation'] !== '0',
                    'allow_merge_slot' => !empty($rawItem['allow_merge_slot']) && $rawItem['allow_merge_slot'] !== '0',
                    'is_wr_adhoc' => (bool) ($comp->is_wr_adhoc ?? false),
                ];
            }
        }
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

            @if (isset($errors) && $errors->any())
                <div class="p-3.5 bg-rose-50 border border-rose-300 rounded-2xl flex items-start space-x-3 text-xs text-rose-900 shadow-2xs" role="alert">
                    <i class="fa-solid fa-circle-exclamation text-rose-600 text-base mt-0.5 shrink-0"></i>
                    <div class="flex-1 min-w-0 space-y-1">
                        <p class="font-bold text-rose-950">Transaksi Gagal Diproses</p>
                        @if ($errors->count() === 1)
                            <p class="text-[11px] text-rose-800 leading-relaxed">{{ $errors->first() }}</p>
                        @else
                            <ul class="list-disc pl-4 space-y-0.5 text-[11px] text-rose-800 leading-relaxed">
                                @foreach ($errors->all() as $errMsg)
                                    <li>{{ $errMsg }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @if (count($restoredItems) > 0)
                            <p class="text-[10px] text-rose-700 font-medium pt-0.5">
                                Daftar {{ count($restoredItems) }} item Anda tetap dipertahankan di bawah — silakan perbaiki lalu proses kembali.
                            </p>
                        @endif
                    </div>
                </div>
            @endif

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

                <!-- 6. RAK / SLOT PENYIMPANAN (SEARCHABLE COMBOBOX KODE MURNI + MULTI-SLOT) -->
                <div class="space-y-2.5">
                    <template x-if="(txType === 'outbound' && !outboundSplitMode) || txType === 'transfer'">
                        <div class="relative" @click.away="closeFromSlotDropdown()">
                            <div class="flex items-center justify-between mb-1 gap-2">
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

                            <!-- Info Multi-Slot Outbound (muncul jika komponen tersebar di > 1 rak) -->
                            <template x-if="txType === 'outbound' && selectedComp && stockedSlotsForSelected().length > 1">
                                <div class="mt-1.5 px-2.5 py-2 rounded-xl bg-indigo-50/70 border border-indigo-200/80 flex items-center justify-between gap-2 text-[11px]">
                                    <span class="text-indigo-900">
                                        <i class="fa-solid fa-layer-group text-indigo-600 mr-1"></i>
                                        Tersebar di <strong x-text="stockedSlotsForSelected().length"></strong> rak &bull; Total: <strong x-text="totalAvailableStockForSelected() + ' ' + (selectedComp.uom || 'PCS')"></strong>
                                    </span>
                                    <button type="button"
                                            @click="enableOutboundSplitMode()"
                                            class="px-2 py-1 rounded-lg bg-white hover:bg-indigo-100 text-indigo-800 border border-indigo-300 font-bold text-[10px] transition shrink-0 cursor-pointer">
                                        Atur Lintas Rak
                                    </button>
                                </div>
                            </template>
                        </div>
                    </template>

                    <!-- PANEL PENGAMBILAN LINTAS RAK (KHUSUS BARANG KELUAR: KURAS CADANGAN DULU + EDIT MANUAL) -->
                    <template x-if="txType === 'outbound' && outboundSplitMode && selectedComp">
                        <div class="p-3 rounded-xl bg-rose-50/50 border border-rose-200 space-y-2.5 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <span class="font-bold text-slate-900 flex items-center gap-1.5">
                                        <i class="fa-solid fa-layer-group text-rose-600 text-[11px]"></i>
                                        <span>Pengambilan Lintas Rak</span>
                                    </span>
                                    <p class="text-[10px] text-slate-600 mt-0.5">
                                        Otomatis kuras rak cadangan (stok paling sedikit dulu) agar slot cepat kosong; angka tetap bisa diedit manual.
                                    </p>
                                </div>
                                <button type="button"
                                        @click="disableOutboundSplitMode()"
                                        class="px-2 py-1 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 text-[10px] font-bold transition shrink-0 cursor-pointer">
                                    1 Rak Saja
                                </button>
                            </div>

                            <div class="space-y-1.5">
                                <template x-for="(row, rIdx) in outboundAllocations" :key="'out-alloc-' + row.code">
                                    <div class="p-2 rounded-lg bg-white border border-slate-200 flex items-center justify-between gap-2">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="font-mono font-bold text-slate-900 text-xs" x-text="row.code"></span>
                                                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded border"
                                                      :class="row.is_default ? 'bg-blue-50 text-blue-800 border-blue-200' : 'bg-slate-100 text-slate-600 border-slate-200'"
                                                      x-text="row.is_default ? 'Utama' : 'Cadangan'"></span>
                                            </div>
                                            <div class="text-[10px] text-slate-500 mt-0.5 flex items-center gap-1.5">
                                                <span>Sedia: <strong class="text-slate-700" x-text="row.available + ' ' + (selectedComp.uom || 'PCS')"></strong></span>
                                                <template x-if="(parseInt(row.qty, 10) || 0) >= row.available && row.available > 0">
                                                    <span class="text-[9px] font-bold px-1.5 py-0.2 rounded bg-emerald-50 text-emerald-700 border border-emerald-200">Habis</span>
                                                </template>
                                                <template x-if="(parseInt(row.qty, 10) || 0) > 0 && (parseInt(row.qty, 10) || 0) < row.available">
                                                    <span class="text-[9px] font-medium text-slate-500" x-text="'Sisa ' + (row.available - (parseInt(row.qty, 10) || 0))"></span>
                                                </template>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <input type="number"
                                                   step="1"
                                                   min="0"
                                                   :max="row.available"
                                                   x-model="row.qty"
                                                   @input="onOutboundAllocInput(row)"
                                                   inputmode="numeric"
                                                   class="w-20 px-2 py-1.5 text-xs font-mono font-bold text-center border border-slate-300 rounded-lg focus:ring-1 focus:ring-rose-500 focus:outline-none text-slate-900 bg-white">
                                            <span class="text-[10px] text-slate-500 w-7" x-text="selectedComp.uom || 'PCS'"></span>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <div class="pt-2 border-t border-rose-200/80 flex flex-wrap items-center justify-between gap-2 text-[11px]">
                                <div class="font-bold"
                                     :class="isOutboundAllocMatched() ? 'text-emerald-700' : 'text-amber-800'">
                                    <span x-text="'Total Rincian: ' + outboundAllocatedTotal() + ' / ' + (parseInt(itemQty, 10) || 0) + ' ' + (selectedComp.uom || 'PCS')"></span>
                                    <span x-show="isOutboundAllocMatched()" class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800">Pas</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <button type="button"
                                            x-show="outboundAllocatedTotal() > 0 && outboundAllocatedTotal() !== (parseInt(itemQty, 10) || 0)"
                                            @click="syncItemQtyFromOutboundAlloc()"
                                            class="px-2 py-1 rounded-lg bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 text-[10px] font-bold transition cursor-pointer"
                                            x-text="'Sesuaikan Qty -> ' + outboundAllocatedTotal()"></button>
                                    <button type="button"
                                            @click="autoAllocateOutbound(parseInt(itemQty, 10) || 0, true)"
                                            class="px-2 py-1 rounded-lg bg-white hover:bg-rose-100 text-rose-700 border border-rose-200 text-[10px] font-bold transition cursor-pointer">
                                        Hitung Ulang Otomatis
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>

                    <template x-if="(txType === 'inbound' && !inboundSplitMode) || txType === 'transfer' || txType === 'return'">
                        <div class="relative" @click.away="closeToSlotDropdown()">
                            <div class="flex items-center justify-between mb-1 gap-2">
                                <label class="block text-xs font-medium text-slate-700">Simpan ke Rak</label>
                                <template x-if="txType === 'inbound' && selectedComp">
                                    <button type="button"
                                            @click="enableInboundSplitMode()"
                                            class="px-2 py-0.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-[10px] font-bold transition cursor-pointer">
                                        <i class="fa-solid fa-code-branch mr-1 text-[9px]"></i>Bagi ke Beberapa Rak
                                    </button>
                                </template>
                            </div>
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

                    <!-- PANEL DISTRIBUSI BARANG MASUK MULTI-RAK (OPSIONAL + TOMBOL BANTU BAGI RATA) -->
                    <template x-if="txType === 'inbound' && inboundSplitMode && selectedComp">
                        <div class="p-3 rounded-xl bg-emerald-50/50 border border-emerald-200 space-y-2.5 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <span class="font-bold text-slate-900 flex items-center gap-1.5">
                                        <i class="fa-solid fa-code-branch text-emerald-600 text-[11px]"></i>
                                        <span>Simpan ke Beberapa Rak</span>
                                    </span>
                                    <p class="text-[10px] text-slate-600 mt-0.5">
                                        Bagi jumlah barang masuk ke 2 atau lebih slot rak dalam 1 transaksi; gunakan "Bagi Rata" atau isi manual.
                                    </p>
                                </div>
                                <button type="button"
                                        @click="disableInboundSplitMode()"
                                        class="px-2 py-1 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 text-[10px] font-bold transition shrink-0 cursor-pointer">
                                    1 Rak Saja
                                </button>
                            </div>

                            <div class="space-y-2">
                                <template x-for="(row, sIdx) in inboundSplits" :key="row.uid">
                                    <div class="p-2 rounded-lg bg-white border border-slate-200 flex items-start gap-2">
                                        <div class="relative flex-1 min-w-0" @click.away="closeInboundSplitDropdown(row)">
                                            <input type="text"
                                                   x-model="row.query"
                                                   @focus="row.open = true; $el.select()"
                                                   @input="row.open = true"
                                                   @keydown.enter.prevent="onInboundSplitSlotEnter(row)"
                                                   placeholder="Ketik kode slot (mis. R1-L1-04)..."
                                                   autocomplete="off"
                                                   class="w-full px-2.5 py-1.5 text-xs font-mono font-semibold border border-slate-300 rounded-lg focus:ring-1 focus:ring-emerald-600 focus:outline-none text-slate-800 bg-white">
                                            <div x-show="row.open"
                                                 style="display: none;"
                                                 class="absolute z-30 left-0 right-0 mt-1 max-h-48 overflow-y-auto bg-white border border-slate-200 rounded-xl shadow-lg divide-y divide-slate-100">
                                                <template x-for="slot in filteredInboundSplitSlots(row)" :key="row.uid + '-' + slot.code">
                                                    <div @click="selectInboundSplitSlot(row, slot)"
                                                         class="px-2.5 py-1.5 hover:bg-slate-50 cursor-pointer flex items-center justify-between gap-2 text-xs transition"
                                                         :class="row.code === slot.code ? 'bg-emerald-50/70' : ''">
                                                        <span class="font-mono font-semibold text-slate-900" x-text="slot.code"></span>
                                                        <div class="flex items-center gap-1 shrink-0">
                                                            <template x-if="selectedComp && selectedComp.default_slot_code === slot.code">
                                                                <span class="text-[9px] font-bold px-1.5 py-0.2 rounded bg-blue-50 text-blue-800 border border-blue-200">Utama</span>
                                                            </template>
                                                            <template x-if="slotStockQty(slot.code) > 0">
                                                                <span class="text-[9px] font-bold px-1.5 py-0.2 rounded bg-emerald-50 text-emerald-800 border border-emerald-200"
                                                                      x-text="'Stok: ' + slotStockQty(slot.code)"></span>
                                                            </template>
                                                            <template x-if="slot.is_holding">
                                                                <span class="text-[9px] font-semibold px-1.5 py-0.2 rounded bg-slate-100 text-slate-500 border border-slate-200">Transit</span>
                                                            </template>
                                                        </div>
                                                    </div>
                                                </template>
                                                <div x-show="filteredInboundSplitSlots(row).length === 0" class="p-2.5 text-center text-[11px] text-slate-400">
                                                    Kode rak/slot tidak ditemukan
                                                </div>
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-1 shrink-0">
                                            <input type="number"
                                                   step="1"
                                                   min="1"
                                                   x-model="row.qty"
                                                   @input="onInboundSplitQtyInput(row)"
                                                   placeholder="Qty"
                                                   inputmode="numeric"
                                                   class="w-20 px-2 py-1.5 text-xs font-mono font-bold text-center border border-slate-300 rounded-lg focus:ring-1 focus:ring-emerald-600 focus:outline-none text-slate-900 bg-white">
                                            <button type="button"
                                                    x-show="inboundSplits.length > 1"
                                                    @click="removeInboundSplitRow(sIdx)"
                                                    title="Hapus baris rak"
                                                    class="p-1.5 text-slate-400 hover:text-rose-600 rounded-lg cursor-pointer">
                                                <i class="fa-solid fa-trash-can text-[11px]"></i>
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <p x-show="hasDuplicateInboundSplitSlots()"
                               style="display: none;"
                               class="text-[11px] font-semibold text-rose-600">
                                <i class="fa-solid fa-circle-exclamation mr-1"></i>
                                Terdapat kode slot tujuan yang sama pada lebih dari 1 baris. Pilih slot berbeda atau gabungkan jumlahnya.
                            </p>

                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                <div class="flex items-center gap-1.5">
                                    <button type="button"
                                            @click="addInboundSplitRow()"
                                            class="px-2.5 py-1 rounded-lg bg-white hover:bg-emerald-100 text-emerald-800 border border-emerald-300 text-[10px] font-bold transition cursor-pointer">
                                        <i class="fa-solid fa-plus mr-1 text-[9px]"></i>Tambah Rak
                                    </button>
                                    <button type="button"
                                            @click="distributeInboundEvenly()"
                                            :disabled="!(parseInt(itemQty, 10) > 0) || validInboundSplitSlotCount() === 0"
                                            class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[10px] font-bold transition cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed">
                                        <i class="fa-solid fa-scale-balanced mr-1 text-[9px]"></i>Bagi Rata
                                    </button>
                                </div>
                                <div class="flex items-center gap-1.5 text-[11px]">
                                    <span class="font-bold"
                                          :class="isInboundSplitMatched() ? 'text-emerald-700' : 'text-amber-800'"
                                          x-text="'Terbagi: ' + inboundSplitTotal() + ' / ' + (parseInt(itemQty, 10) || 0) + ' ' + (selectedComp.uom || 'PCS')"></span>
                                    <button type="button"
                                            x-show="inboundSplitTotal() > 0 && inboundSplitTotal() !== (parseInt(itemQty, 10) || 0)"
                                            @click="syncItemQtyFromInboundSplit()"
                                            class="px-2 py-0.5 rounded-lg bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 text-[10px] font-bold transition cursor-pointer"
                                            x-text="'Samakan Qty -> ' + inboundSplitTotal()"></button>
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
                                                      :class="occ.from_queue ? 'bg-indigo-50 text-indigo-800 border border-indigo-200' : (Number(occ.quantity || 0) > 0 ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200')"
                                                      x-text="occ.from_queue ? ('Antrean Multi-Item • ' + (Number(occ.quantity || 0) > 0 ? (Math.floor(Number(occ.quantity)) + ' ' + (occ.uom || 'PCS')) : 'Stok 0')) : (Number(occ.quantity || 0) > 0 ? (Math.floor(Number(occ.quantity)) + ' ' + (occ.uom || 'PCS')) : 'Alamat Terdaftar • Stok 0')"></span>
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
                               :min="(items.length > 0 && !selectedComp) ? null : (isZeroStockRelocation() ? 0 : 1)"
                               :max="isStockLimited() && selectedComp ? maxQtyForInput() : null"
                               :readonly="txType === 'transfer' && fullRelocation"
                               placeholder="0"
                               x-model="itemQty" 
                               @input="onQtyInput()"
                               inputmode="numeric" 
                               class="w-full px-3 py-2 text-sm font-semibold text-center border border-slate-300 rounded-xl focus:ring-1 focus:ring-slate-900 focus:outline-none text-slate-900 read-only:bg-blue-50/70 read-only:text-blue-950">
                        <button type="button" 
                                @click="stepQty(1)"
                                :disabled="(txType === 'transfer' && fullRelocation) || (isStockLimited() && selectedComp && (parseInt(itemQty, 10) || 0) >= maxQtyForInput())"
                                class="w-10 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-sm flex items-center justify-center border border-slate-200 transition active:scale-95 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed">
                            +
                        </button>
                        <button type="button"
                                x-show="isStockLimited() && selectedComp"
                                @click="setMaxQty()"
                                :disabled="!selectedComp || maxQtyForInput() <= 0"
                                :title="(txType === 'outbound' && outboundSplitMode) ? 'Isi otomatis sesuai total stok seluruh rak' : 'Isi otomatis sesuai stok maksimal yang tersedia di rak asal'"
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
                    <p x-show="isStockLimited() && selectedComp && maxQtyForInput() <= 0 && !isZeroStockRelocation()"
                       style="display: none;"
                       class="mt-1.5 text-[11px] font-semibold text-rose-600">
                        Stok di rak asal kosong (0). Pilih rak lain yang memiliki stok, centang "Pindah Rak Sepenuhnya" (khusus Transfer) untuk relokasi alamat, atau lakukan Barang Masuk terlebih dahulu.
                    </p>
                </div>

                <!-- 8. TANGGAL REALTIME & CATATAN OPSIONAL (COLLAPSIBLE) -->
                <div x-data="{ expanded: {{ $initialNotes !== '' ? 'true' : 'false' }} }" class="pt-1 border-t border-slate-100">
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
                                   value="{{ $initialNotes }}"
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
                <!-- Scenario A: Single Component Mode (1 slot atau Multi-Slot Lintas Rak) -->
                <template x-if="items.length === 0 && selectedComp">
                    <div>
                        <template x-for="(row, rIdx) in singleComponentSubmissionRows()" :key="'single-' + rIdx">
                            <div>
                                <input type="hidden" :name="'items[' + rIdx + '][component_id]'" :value="row.component_id">
                                <input type="hidden" :name="'items[' + rIdx + '][quantity]'" :value="row.quantity">
                                <input type="hidden" :name="'items[' + rIdx + '][from_location_id]'" :value="row.from_location_id || ''">
                                <input type="hidden" :name="'items[' + rIdx + '][from_shelf_level]'" :value="row.from_shelf_level || ''">
                                <input type="hidden" :name="'items[' + rIdx + '][from_slot_number]'" :value="row.from_slot_number || ''">
                                <input type="hidden" :name="'items[' + rIdx + '][from_specific_code]'" :value="row.from_specific_code || ''">
                                <input type="hidden" :name="'items[' + rIdx + '][to_location_id]'" :value="row.to_location_id || ''">
                                <input type="hidden" :name="'items[' + rIdx + '][to_shelf_level]'" :value="row.to_shelf_level || ''">
                                <input type="hidden" :name="'items[' + rIdx + '][to_slot_number]'" :value="row.to_slot_number || ''">
                                <input type="hidden" :name="'items[' + rIdx + '][to_specific_code]'" :value="row.to_specific_code || ''">
                                <input type="hidden" :name="'items[' + rIdx + '][full_relocation]'" :value="row.full_relocation ? 1 : 0">
                                <input type="hidden" :name="'items[' + rIdx + '][allow_merge_slot]'" :value="row.allow_merge_slot ? 1 : 0">
                            </div>
                        </template>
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

                <!-- 10. PESAN VALIDASI PRA-SUBMIT & TOMBOL KONFIRMASI TRANSAKSI (FORMAL NAVY HPK) -->
                <div x-show="submitError" style="display: none;" class="p-2.5 bg-rose-50 border border-rose-300 rounded-xl flex items-start justify-between gap-2 text-[11px] text-rose-800" role="alert">
                    <div class="flex items-start gap-2 min-w-0">
                        <i class="fa-solid fa-circle-exclamation text-rose-600 mt-0.5 shrink-0"></i>
                        <span class="leading-snug font-medium" x-text="submitError"></span>
                    </div>
                    <button type="button" @click="submitError = null" class="text-rose-400 hover:text-rose-700 p-0.5 shrink-0 cursor-pointer" title="Tutup">
                        <i class="fa-solid fa-xmark text-xs"></i>
                    </button>
                </div>

                <div class="pt-2">
                    <button type="submit" 
                            :disabled="isSubmitting"
                            class="w-full py-2.5 px-4 bg-[#0a2342] hover:bg-slate-800 active:bg-slate-950 text-white font-medium text-xs rounded-xl shadow-2xs transition flex items-center justify-center space-x-1.5 cursor-pointer disabled:opacity-60 disabled:cursor-wait">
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
            <div @click.away="if (!isSubmitting) confirmModalOpen = false"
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
                    <button type="button" :disabled="isSubmitting" @click="if (!isSubmitting) confirmModalOpen = false" class="text-slate-400 hover:text-slate-700 p-1 rounded-lg cursor-pointer disabled:opacity-40">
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
                                <template x-if="singleComponentSubmissionRows().length <= 1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-slate-500">Lokasi Rak</span>
                                        <span class="font-mono font-bold text-slate-900 text-right" x-text="currentRouteLabel()"></span>
                                    </div>
                                </template>
                                <template x-if="singleComponentSubmissionRows().length > 1">
                                    <div class="space-y-1">
                                        <span class="text-slate-500 block" x-text="'Rincian Multi-Rak (' + singleComponentSubmissionRows().length + ' Slot):'"></span>
                                        <div class="space-y-1 pl-1">
                                            <template x-for="(sRow, sIdx) in singleComponentSubmissionRows()" :key="'cfm-slot-' + sIdx">
                                                <div class="flex items-center justify-between gap-2 px-2 py-1 rounded-lg bg-white border border-slate-200 text-[11px]">
                                                    <span class="font-mono font-bold text-slate-800" x-text="sRow.route_label"></span>
                                                    <span class="font-mono font-bold text-slate-900" x-text="sRow.quantity + ' ' + (selectedComp.uom || 'PCS')"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                                <div class="flex items-center justify-between">
                                    <span class="text-slate-500">Total Jumlah</span>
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
                            <div class="pt-2 border-t border-slate-200/80 space-y-2">
                                <div class="flex items-center justify-between">
                                    <span class="text-slate-500">Total Item</span>
                                    <span class="font-bold text-slate-900" x-text="items.length + ' Komponen'"></span>
                                </div>
                                <div class="max-h-44 overflow-y-auto space-y-1.5 pr-0.5">
                                    <template x-for="(cItem, cIdx) in items" :key="'cfm-multi-' + cIdx">
                                        <div class="px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 text-[11px]">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="font-mono font-bold text-slate-900 truncate" x-text="(cIdx + 1) + '. ' + cItem.part_number"></span>
                                                <span class="font-mono font-bold text-slate-800 shrink-0" x-text="cItem.quantity + ' ' + (cItem.uom || 'PCS')"></span>
                                            </div>
                                            <div class="text-[10px] text-slate-600 truncate" x-text="cItem.name"></div>
                                            <div class="mt-0.5 flex items-center gap-1.5 flex-wrap text-[10px]">
                                                <span class="font-mono font-semibold text-slate-700" x-text="cItem.route_label"></span>
                                                <span x-show="cItem.full_relocation" class="px-1.5 py-0.2 rounded bg-blue-50 text-blue-800 border border-blue-200 font-semibold text-[9px]" x-text="Number(cItem.quantity) === 0 ? 'Relokasi Stok 0' : 'Pindah Penuh'"></span>
                                                <span x-show="cItem.allow_merge_slot" class="px-1.5 py-0.2 rounded bg-amber-50 text-amber-800 border border-amber-300 font-semibold text-[9px]">Gabung Slot</span>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2">
                    <button type="button"
                            :disabled="isSubmitting"
                            @click="confirmModalOpen = false"
                            class="px-4 py-2 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 text-xs font-semibold rounded-xl cursor-pointer disabled:opacity-50">
                        Batal
                    </button>
                    <button type="button"
                            :disabled="isSubmitting"
                            @click="proceedSubmit()"
                            class="px-4 py-2 bg-[#0a2342] hover:bg-slate-800 text-white text-xs font-bold rounded-xl shadow-xs cursor-pointer inline-flex items-center gap-1.5 disabled:opacity-60 disabled:cursor-wait">
                        <i x-show="isSubmitting" style="display: none;" class="fa-solid fa-spinner fa-spin text-[11px]"></i>
                        <span x-text="isSubmitting ? 'Memproses...' : 'Ya, Yakin & Proses'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Script for Transaction Flow and HTML5 QR Scanner -->
    <script>
        function transactionForm() {
            return {
                txType: '{{ $initialType }}',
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
                fullRelocation: '{{ $initialType }}' === 'transfer',
                allowMergeSlot: false,
                outboundSplitMode: false,
                outboundAllocations: [],
                outboundAllocManual: false,
                inboundSplitMode: false,
                inboundSplits: [],
                inboundSplitSeq: 1,
                items: {!! json_encode($restoredItems) !!},
                errorMessage: null,
                submitError: null,
                scannerActive: false,
                html5QrCode: null,
                dropdownOpen: false,
                confirmModalOpen: false,
                confirmedSubmit: false,
                isSubmitting: false,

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
                    window.addEventListener('pageshow', () => {
                        this.isSubmitting = false;
                        this.confirmedSubmit = false;
                    });
                    const presetId = '{{ request("component_id") }}';
                    if (presetId && this.items.length === 0) {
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

                slotBaseStockForComponent(compId, slotCode) {
                    const comp = this.allComponents.find(c => Number(c.id) === Number(compId));
                    if (!comp || !slotCode || !comp.slot_stocks) return 0;
                    const target = String(slotCode).toLowerCase();
                    for (const [code, qty] of Object.entries(comp.slot_stocks)) {
                        if (code.toLowerCase() === target) {
                            return Math.max(0, Math.floor(Number(qty || 0)));
                        }
                    }
                    return 0;
                },

                otherOccupantsForSlot(slot) {
                    if (!slot || slot.is_holding) return [];
                    const currentCompId = this.selectedComp ? Number(this.selectedComp.id) : null;
                    const slotCodeLower = String(slot.code || '').toLowerCase();

                    const map = new Map();
                    if (Array.isArray(slot.occupants)) {
                        for (const occ of slot.occupants) {
                            const cid = Number(occ.component_id);
                            if (currentCompId !== null && cid === currentCompId) continue;
                            map.set(cid, { ...occ, from_queue: false });
                        }
                    }

                    // Proyeksikan perubahan okupansi dari antrean Multi-Item (khusus Transfer Rak)
                    if (this.txType === 'transfer' && this.items.length > 0 && slotCodeLower !== '') {
                        let touched = false;
                        for (const it of this.items) {
                            if (String(it.from_specific_code || '').toLowerCase() === slotCodeLower
                                || String(it.to_specific_code || '').toLowerCase() === slotCodeLower) {
                                touched = true;
                                break;
                            }
                        }

                        if (touched) {
                            // 1. Penghuni yang pindah penuh keluar dari slot ini -> kosongkan dari proyeksi
                            for (const [cid] of Array.from(map.entries())) {
                                const leavingFull = this.items.some(it =>
                                    Number(it.component_id) === cid
                                    && !!it.full_relocation
                                    && String(it.from_specific_code || '').toLowerCase() === slotCodeLower
                                    && String(it.to_specific_code || '').toLowerCase() !== slotCodeLower
                                );
                                if (leavingFull) {
                                    const baseQty = this.slotBaseStockForComponent(cid, slot.code);
                                    const movedOutQty = this.items
                                        .filter(it => Number(it.component_id) === cid && String(it.from_specific_code || '').toLowerCase() === slotCodeLower)
                                        .reduce((sum, it) => sum + (Number(it.quantity) || 0), 0);
                                    if (baseQty - movedOutQty <= 0) {
                                        map.delete(cid);
                                    }
                                }
                            }

                            // 2. Komponen lain di antrean Multi-Item yang menuju slot ini -> tandai sebagai penghuni proyeksi
                            for (const it of this.items) {
                                const cid = Number(it.component_id);
                                if (currentCompId !== null && cid === currentCompId) continue;
                                if (String(it.to_specific_code || '').toLowerCase() !== slotCodeLower) continue;

                                if (map.has(cid)) {
                                    const existing = map.get(cid);
                                    existing.quantity = Number(existing.quantity || 0) + Number(it.quantity || 0);
                                    existing.from_queue = true;
                                } else {
                                    map.set(cid, {
                                        component_id: cid,
                                        part_number: it.part_number || '-',
                                        name: it.name || 'Komponen di Antrean',
                                        uom: it.uom || 'PCS',
                                        quantity: Number(it.quantity || 0),
                                        from_queue: true,
                                    });
                                }
                            }
                        }
                    }

                    return Array.from(map.values());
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

                stagedQtyForSlot(compId, slotCode) {
                    return this.items
                        .filter(it => Number(it.component_id) === Number(compId)
                            && String(it.from_specific_code || '').toLowerCase() === String(slotCode || '').toLowerCase())
                        .reduce((sum, it) => sum + (Number(it.quantity) || 0), 0);
                },

                stockedSlotsForSelected() {
                    if (!this.selectedComp || !this.selectedComp.slot_stocks) return [];
                    const defCode = (this.selectedComp.default_slot_code || '').toLowerCase();
                    const entries = Object.entries(this.selectedComp.slot_stocks || {});
                    const result = [];

                    for (const [code, rawQty] of entries) {
                        const base = Math.max(0, Math.floor(Number(rawQty || 0)));
                        const staged = this.stagedQtyForSlot(this.selectedComp.id, code);
                        const available = Math.max(0, base - staged);
                        if (available <= 0) continue;

                        const slotObj = this.findSlotByCode(code);
                        result.push({
                            code,
                            location_id: slotObj ? String(slotObj.location_id) : '',
                            shelf_level: slotObj ? (slotObj.shelf_level || '') : '',
                            slot_number: slotObj ? (slotObj.slot_number || '') : '',
                            available,
                            is_default: defCode !== '' && code.toLowerCase() === defCode,
                        });
                    }

                    // Prioritas kuras: slot cadangan (!is_default) dari stok paling sedikit dulu -> slot utama paling akhir
                    result.sort((a, b) => {
                        if (a.is_default !== b.is_default) return a.is_default ? 1 : -1;
                        if (a.available !== b.available) return a.available - b.available;
                        return a.code.localeCompare(b.code, undefined, { numeric: true, sensitivity: 'base' });
                    });

                    return result;
                },

                totalAvailableStockForSelected() {
                    if (!this.selectedComp) return 0;
                    const slots = this.stockedSlotsForSelected();
                    if (slots.length > 0) {
                        return slots.reduce((sum, s) => sum + s.available, 0);
                    }
                    const stagedTotal = this.items
                        .filter(it => Number(it.component_id) === Number(this.selectedComp.id))
                        .reduce((sum, it) => sum + (Number(it.quantity) || 0), 0);
                    return Math.max(0, Math.floor(Number(this.selectedComp.total_stock || 0)) - stagedTotal);
                },

                maxQtyForInput() {
                    if (!this.selectedComp) return 0;
                    if (this.txType === 'outbound') {
                        return this.totalAvailableStockForSelected();
                    }
                    if (this.txType === 'transfer') {
                        return this.availableStockAtOrigin();
                    }
                    return null;
                },

                resetMultiSlotState() {
                    this.outboundSplitMode = false;
                    this.outboundAllocations = [];
                    this.outboundAllocManual = false;
                    this.inboundSplitMode = false;
                    this.inboundSplits = [];
                },

                enableOutboundSplitMode(targetQty = null) {
                    if (!this.selectedComp || this.txType !== 'outbound') return;
                    const slots = this.stockedSlotsForSelected();
                    if (slots.length <= 1) return;
                    this.outboundSplitMode = true;
                    this.outboundAllocManual = false;
                    this.outboundAllocations = slots.map(s => ({ ...s, qty: 0 }));
                    const qtyToAlloc = targetQty !== null ? targetQty : (parseInt(this.itemQty, 10) || 0);
                    this.autoAllocateOutbound(qtyToAlloc, true);
                },

                disableOutboundSplitMode() {
                    this.outboundSplitMode = false;
                    this.outboundAllocations = [];
                    this.outboundAllocManual = false;
                    const originMax = this.availableStockAtOrigin();
                    if (this.itemQty && originMax !== null && Number(this.itemQty) > originMax) {
                        this.itemQty = originMax > 0 ? originMax : '';
                    }
                },

                autoAllocateOutbound(targetQty, force = false) {
                    if (!this.outboundSplitMode) return;
                    if (this.outboundAllocManual && !force) return;

                    const freshSlots = this.stockedSlotsForSelected();
                    let remaining = Math.max(0, Math.floor(Number(targetQty) || 0));
                    this.outboundAllocations = freshSlots.map(s => {
                        const take = Math.min(s.available, remaining);
                        remaining -= take;
                        return { ...s, qty: take };
                    });
                    this.outboundAllocManual = false;
                },

                onOutboundAllocInput(row) {
                    let n = Math.floor(Number(row.qty));
                    if (isNaN(n) || n < 0) n = 0;
                    if (n > row.available) n = row.available;
                    row.qty = n;
                    this.outboundAllocManual = true;
                },

                outboundAllocatedTotal() {
                    return this.outboundAllocations.reduce((sum, r) => sum + Math.max(0, parseInt(r.qty, 10) || 0), 0);
                },

                isOutboundAllocMatched() {
                    const target = parseInt(this.itemQty, 10) || 0;
                    return target > 0 && this.outboundAllocatedTotal() === target;
                },

                syncItemQtyFromOutboundAlloc() {
                    const tot = this.outboundAllocatedTotal();
                    if (tot > 0) {
                        this.itemQty = tot;
                    }
                },

                createInboundSplitRow(slot = null, qty = '') {
                    return {
                        uid: 'in-split-' + (this.inboundSplitSeq++),
                        code: slot ? slot.code : '',
                        location_id: slot ? String(slot.location_id) : '',
                        shelf_level: slot ? (slot.shelf_level || '') : '',
                        slot_number: slot ? (slot.slot_number || '') : '',
                        query: slot ? slot.code : '',
                        open: false,
                        qty: qty,
                    };
                },

                enableInboundSplitMode() {
                    if (!this.selectedComp || this.txType !== 'inbound') return;
                    this.inboundSplitMode = true;
                    const rows = [];
                    const seenCodes = new Set();

                    const primarySlot = this.findSlotByCode(this.toSpecificCode)
                        || this.resolveComponentSlot(this.selectedComp, 'destination');
                    if (primarySlot) {
                        const initialQty = (parseInt(this.itemQty, 10) > 0) ? parseInt(this.itemQty, 10) : '';
                        rows.push(this.createInboundSplitRow(primarySlot, initialQty));
                        seenCodes.add(primarySlot.code.toLowerCase());
                    }

                    // Sertakan slot lain tempat komponen ini sudah memiliki stok > 0
                    for (const s of this.stockedSlotsForSelected()) {
                        if (rows.length >= 4) break;
                        if (seenCodes.has(s.code.toLowerCase())) continue;
                        const slotObj = this.findSlotByCode(s.code);
                        if (slotObj) {
                            rows.push(this.createInboundSplitRow(slotObj, ''));
                            seenCodes.add(slotObj.code.toLowerCase());
                        }
                    }

                    while (rows.length < 2) {
                        rows.push(this.createInboundSplitRow(null, ''));
                    }

                    this.inboundSplits = rows;
                },

                disableInboundSplitMode() {
                    const firstValid = this.inboundSplits.find(r => r.code);
                    if (firstValid) {
                        const slot = this.findSlotByCode(firstValid.code);
                        if (slot) this.selectToSlot(slot);
                    }
                    this.inboundSplitMode = false;
                    this.inboundSplits = [];
                },

                addInboundSplitRow() {
                    this.inboundSplits.push(this.createInboundSplitRow(null, ''));
                },

                removeInboundSplitRow(idx) {
                    if (this.inboundSplits.length <= 1) return;
                    this.inboundSplits.splice(idx, 1);
                },

                filteredInboundSplitSlots(row) {
                    const rawQ = (row.query || '').trim();
                    const isUnchanged = rawQ !== '' && row.code && rawQ.toLowerCase() === row.code.toLowerCase();
                    const effectiveQ = isUnchanged ? '' : rawQ;
                    const list = effectiveQ
                        ? this.allSlots.filter(s => this.matchesSlotQuery(s.code, effectiveQ))
                        : this.allSlots;
                    return list.slice(0, 50);
                },

                selectInboundSplitSlot(row, slot) {
                    row.code = slot.code;
                    row.location_id = String(slot.location_id);
                    row.shelf_level = slot.shelf_level || '';
                    row.slot_number = slot.slot_number || '';
                    row.query = slot.code;
                    row.open = false;
                },

                closeInboundSplitDropdown(row) {
                    row.open = false;
                    row.query = row.code || '';
                },

                onInboundSplitSlotEnter(row) {
                    const q = (row.query || '').trim();
                    if (!q) {
                        row.code = '';
                        row.location_id = '';
                        row.shelf_level = '';
                        row.slot_number = '';
                        row.open = false;
                        return;
                    }
                    const exact = this.findSlotByCode(q);
                    if (exact) {
                        this.selectInboundSplitSlot(row, exact);
                        return;
                    }
                    const matches = this.filteredInboundSplitSlots(row);
                    if (matches.length > 0) {
                        this.selectInboundSplitSlot(row, matches[0]);
                    }
                },

                onInboundSplitQtyInput(row) {
                    if (row.qty === '' || row.qty === null) return;
                    let n = Math.floor(Number(row.qty));
                    if (isNaN(n) || n < 1) {
                        row.qty = '';
                        return;
                    }
                    row.qty = n;
                },

                validInboundSplitSlotCount() {
                    return this.inboundSplits.filter(r => r.location_id).length;
                },

                hasDuplicateInboundSplitSlots() {
                    const seen = new Set();
                    for (const r of this.inboundSplits) {
                        if (!r.code) continue;
                        const key = r.code.toLowerCase();
                        if (seen.has(key)) return true;
                        seen.add(key);
                    }
                    return false;
                },

                inboundSplitTotal() {
                    return this.inboundSplits.reduce((sum, r) => sum + Math.max(0, parseInt(r.qty, 10) || 0), 0);
                },

                isInboundSplitMatched() {
                    const target = parseInt(this.itemQty, 10) || 0;
                    return target > 0 && this.inboundSplitTotal() === target;
                },

                syncItemQtyFromInboundSplit() {
                    const tot = this.inboundSplitTotal();
                    if (tot > 0) {
                        this.itemQty = tot;
                    }
                },

                distributeInboundEvenly() {
                    const target = parseInt(this.itemQty, 10) || 0;
                    const validRows = this.inboundSplits.filter(r => r.location_id);
                    if (target <= 0 || validRows.length === 0) return;

                    const base = Math.floor(target / validRows.length);
                    let remainder = target % validRows.length;
                    let idx = 0;
                    for (const r of this.inboundSplits) {
                        if (!r.location_id) {
                            r.qty = '';
                            continue;
                        }
                        const share = base + (idx < remainder ? 1 : 0);
                        r.qty = share > 0 ? share : '';
                        idx++;
                    }
                },

                singleComponentSubmissionRows() {
                    if (!this.selectedComp) return [];

                    if (this.txType === 'outbound' && this.outboundSplitMode) {
                        return this.outboundAllocations
                            .filter(r => (parseInt(r.qty, 10) || 0) > 0)
                            .map(r => ({
                                component_id: this.selectedComp.id,
                                part_number: this.selectedComp.part_number,
                                name: this.selectedComp.name,
                                uom: this.selectedComp.uom,
                                image_url: this.selectedComp.image_url,
                                quantity: Math.floor(Number(r.qty)),
                                from_location_id: r.location_id || '',
                                from_shelf_level: r.shelf_level || '',
                                from_slot_number: r.slot_number || '',
                                from_specific_code: r.code || '',
                                to_location_id: '',
                                to_shelf_level: '',
                                to_slot_number: '',
                                to_specific_code: '',
                                route_label: (r.code || 'Otomatis') + ' -> Keluar',
                                full_relocation: false,
                                allow_merge_slot: false,
                                is_wr_adhoc: !!this.selectedComp.is_wr_adhoc,
                            }));
                    }

                    if (this.txType === 'inbound' && this.inboundSplitMode) {
                        return this.inboundSplits
                            .filter(r => r.location_id && (parseInt(r.qty, 10) || 0) > 0)
                            .map(r => ({
                                component_id: this.selectedComp.id,
                                part_number: this.selectedComp.part_number,
                                name: this.selectedComp.name,
                                uom: this.selectedComp.uom,
                                image_url: this.selectedComp.image_url,
                                quantity: Math.floor(Number(r.qty)),
                                from_location_id: '',
                                from_shelf_level: '',
                                from_slot_number: '',
                                from_specific_code: '',
                                to_location_id: r.location_id || '',
                                to_shelf_level: r.shelf_level || '',
                                to_slot_number: r.slot_number || '',
                                to_specific_code: r.code || '',
                                route_label: 'Masuk -> ' + (r.code || 'Otomatis'),
                                full_relocation: false,
                                allow_merge_slot: false,
                                is_wr_adhoc: !!this.selectedComp.is_wr_adhoc,
                            }));
                    }

                    const zeroReloc = this.isZeroStockRelocation();
                    return [{
                        component_id: this.selectedComp.id,
                        part_number: this.selectedComp.part_number,
                        name: this.selectedComp.name,
                        uom: this.selectedComp.uom,
                        image_url: this.selectedComp.image_url,
                        quantity: zeroReloc ? 0 : Math.floor(Number(this.itemQty || 0)),
                        from_location_id: (this.txType === 'inbound') ? '' : (this.fromLocId || ''),
                        from_shelf_level: (this.txType === 'inbound') ? '' : (this.fromShelfLevel || ''),
                        from_slot_number: (this.txType === 'inbound') ? '' : (this.fromSlotNumber || ''),
                        from_specific_code: (this.txType === 'inbound') ? '' : (this.fromSpecificCode || ''),
                        to_location_id: (this.txType === 'outbound') ? '' : (this.toLocId || ''),
                        to_shelf_level: (this.txType === 'outbound') ? '' : (this.toShelfLevel || ''),
                        to_slot_number: (this.txType === 'outbound') ? '' : (this.toSlotNumber || ''),
                        to_specific_code: (this.txType === 'outbound') ? '' : (this.toSpecificCode || ''),
                        route_label: this.currentRouteLabel(),
                        full_relocation: (this.txType === 'transfer' && this.fullRelocation),
                        allow_merge_slot: (this.txType === 'transfer' && this.allowMergeSlot),
                        is_wr_adhoc: !!this.selectedComp.is_wr_adhoc,
                    }];
                },

                setMaxQty() {
                    if (this.txType === 'outbound' && this.outboundSplitMode) {
                        const totalMax = this.totalAvailableStockForSelected();
                        if (totalMax > 0) {
                            this.itemQty = totalMax;
                            this.autoAllocateOutbound(totalMax, true);
                        }
                        return;
                    }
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
                    } else if (this.isStockLimited() && !this.outboundSplitMode && this.itemQty) {
                        const max = this.maxQtyForInput();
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
                            if (this.outboundSplitMode) {
                                this.autoAllocateOutbound(0, true);
                            }
                            return;
                        }
                        if (this.isStockLimited() && this.selectedComp) {
                            const max = this.maxQtyForInput();
                            if (max !== null && n > max) {
                                n = max > 0 ? max : '';
                            }
                        }
                        this.itemQty = n;

                        if (this.txType === 'outbound' && this.selectedComp && n > 0) {
                            const originAvail = this.availableStockAtOrigin();
                            if (!this.outboundSplitMode && this.stockedSlotsForSelected().length > 1 && n > originAvail) {
                                this.enableOutboundSplitMode(n);
                            } else if (this.outboundSplitMode) {
                                this.autoAllocateOutbound(n, true);
                            }
                        }
                    } else if (this.outboundSplitMode) {
                        this.autoAllocateOutbound(0, true);
                    }
                },

                stepQty(delta) {
                    if (this.txType === 'transfer' && this.fullRelocation) return;
                    const current = parseInt(this.itemQty, 10) || 0;
                    let next = Math.max(1, current + delta);
                    if (this.isStockLimited() && this.selectedComp) {
                        const max = this.maxQtyForInput();
                        if (max !== null) {
                            next = max > 0 ? Math.min(max, next) : '';
                        }
                    }
                    this.itemQty = next;
                    if (this.txType === 'outbound' && this.selectedComp && next > 0) {
                        const originAvail = this.availableStockAtOrigin();
                        if (!this.outboundSplitMode && this.stockedSlotsForSelected().length > 1 && next > originAvail) {
                            this.enableOutboundSplitMode(next);
                        } else if (this.outboundSplitMode) {
                            this.autoAllocateOutbound(next, true);
                        }
                    }
                },

                setTxType(type) {
                    this.txType = type;
                    this.fullRelocation = (type === 'transfer');
                    this.allowMergeSlot = false;
                    this.errorMessage = null;
                    this.submitError = null;
                    this.resetMultiSlotState();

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
                    this.resetMultiSlotState();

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
                    this.submitError = null;
                },

                clearSelection() {
                    this.selectedComp = null;
                    this.searchQuery = '';
                    this.itemQty = '';
                    this.dropdownOpen = false;
                    this.submitError = null;
                    this.resetMultiSlotState();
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
                    this.submitError = null;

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

                validateSingleComponentSelection() {
                    if (!this.selectedComp) {
                        return 'Silakan scan atau pilih komponen terlebih dahulu!';
                    }
                    if (this.isAdhocBlockedForCurrentTab() && this.selectedComp.is_wr_adhoc) {
                        return `Komponen "${this.selectedComp.part_number}" adalah komponen sementara dari Work Request (Non-Master) dan tidak dapat diproses pada ${this.txTypeLabel()}.`;
                    }
                    const zeroReloc = this.isZeroStockRelocation();
                    if (!zeroReloc && (!this.itemQty || Number(this.itemQty) <= 0)) {
                        return 'Jumlah quantity harus minimal 1';
                    }

                    if (this.txType === 'outbound' && this.outboundSplitMode) {
                        const rows = this.singleComponentSubmissionRows();
                        if (rows.length === 0) {
                            return 'Isi minimal 1 rak pada rincian pengambilan lintas rak.';
                        }
                        for (const r of this.outboundAllocations) {
                            const q = parseInt(r.qty, 10) || 0;
                            if (q > r.available) {
                                return `Jumlah ambil dari slot ${r.code} (${q}) melebihi stok tersedia (${r.available}).`;
                            }
                        }
                        if (!this.isOutboundAllocMatched()) {
                            return `Total rincian lintas rak (${this.outboundAllocatedTotal()}) belum sama dengan Qty diminta (${parseInt(this.itemQty, 10) || 0}). Sesuaikan angka atau klik "Hitung Ulang Otomatis".`;
                        }
                        return null;
                    }

                    if (this.txType === 'inbound' && this.inboundSplitMode) {
                        if (this.hasDuplicateInboundSplitSlots()) {
                            return 'Terdapat kode slot tujuan yang sama pada lebih dari 1 baris. Pilih slot berbeda atau gabungkan jumlahnya.';
                        }
                        for (const r of this.inboundSplits) {
                            const q = parseInt(r.qty, 10) || 0;
                            if (q > 0 && !r.location_id) {
                                return 'Ada baris distribusi yang sudah diisi Qty namun slot rak tujuannya belum dipilih.';
                            }
                        }
                        const rows = this.singleComponentSubmissionRows();
                        if (rows.length === 0) {
                            return 'Pilih minimal 1 rak tujuan dan isi jumlah barang masuknya.';
                        }
                        if (!this.isInboundSplitMatched()) {
                            return `Total terbagi (${this.inboundSplitTotal()}) belum sama dengan Jumlah Barang Masuk (${parseInt(this.itemQty, 10) || 0}). Gunakan tombol "Bagi Rata" atau "Samakan Qty".`;
                        }
                        return null;
                    }

                    if (this.isStockLimited() && !zeroReloc) {
                        const max = this.availableStockAtOrigin();
                        if (max <= 0 || Number(this.itemQty) > max) {
                            return 'Jumlah melebihi stok tersedia di rak asal (' + max + ').';
                        }
                    }

                    if (this.txType === 'transfer') {
                        if (!this.toLocId) {
                            return 'Silakan pilih rak/slot tujuan untuk Transfer Rak.';
                        }
                        if (this.isSameTransferSpot()) {
                            return 'Rak/slot asal dan rak/slot tujuan tidak boleh sama.';
                        }
                        if (this.fullRelocation && this.items.length > 0) {
                            const curOriginKey = String(this.fromSpecificCode || this.fromLocId || '').toLowerCase();
                            const dupFull = this.items.some(it =>
                                Number(it.component_id) === Number(this.selectedComp.id)
                                && !!it.full_relocation
                                && String(it.from_specific_code || it.from_location_id || '').toLowerCase() === curOriginKey
                            );
                            if (dupFull) {
                                return `Komponen "${this.selectedComp.part_number}" dari slot ${this.fromSpecificCode || 'asal'} sudah ada di Daftar Multi-Item dengan mode Pindah Rak Sepenuhnya.`;
                            }
                        }
                        if (this.destinationOtherOccupants().length > 0 && !this.allowMergeSlot) {
                            return 'Slot tujuan ' + this.toSpecificCode + ' sudah ditempati komponen lain. Centang "Gabungkan ke slot yang sama" atau pindahkan dulu penghuni slot tersebut ke HOLDING.';
                        }
                    }

                    return null;
                },

                notifyFormError(message) {
                    this.submitError = message;
                    if (typeof window.showToast === 'function') {
                        window.showToast({
                            type: 'error',
                            title: 'Periksa Data Transaksi',
                            message: message,
                            duration: 5500,
                        });
                    }
                },

                validateStagedItemsForSubmit() {
                    if (this.txType !== 'transfer' || this.items.length === 0) return null;

                    const slotOccupants = new Map();
                    const slotIsHolding = new Set();
                    for (const s of this.allSlots) {
                        const key = String(s.code || '').toLowerCase();
                        if (!key) continue;
                        if (s.is_holding) {
                            slotIsHolding.add(key);
                            continue;
                        }
                        const occMap = new Map();
                        if (Array.isArray(s.occupants)) {
                            for (const o of s.occupants) {
                                occMap.set(Number(o.component_id), {
                                    component_id: Number(o.component_id),
                                    part_number: o.part_number || '-',
                                    name: o.name || 'Komponen',
                                });
                            }
                        }
                        slotOccupants.set(key, occMap);
                    }

                    const laterMergedBySlot = new Map();
                    for (let idx = 0; idx < this.items.length; idx++) {
                        const it = this.items[idx];
                        const cid = Number(it.component_id);
                        const fromKey = String(it.from_specific_code || '').toLowerCase();
                        const toKey = String(it.to_specific_code || '').toLowerCase();

                        if (fromKey && fromKey !== toKey && it.full_relocation && slotOccupants.has(fromKey)) {
                            const baseQty = this.slotBaseStockForComponent(cid, it.from_specific_code);
                            const movedOutQty = this.items
                                .filter(x => Number(x.component_id) === cid && String(x.from_specific_code || '').toLowerCase() === fromKey)
                                .reduce((sum, x) => sum + (Number(x.quantity) || 0), 0);
                            if (baseQty - movedOutQty <= 0) {
                                slotOccupants.get(fromKey).delete(cid);
                            }
                        }

                        if (toKey && !slotIsHolding.has(toKey)) {
                            if (!slotOccupants.has(toKey)) {
                                slotOccupants.set(toKey, new Map());
                            }
                            slotOccupants.get(toKey).set(cid, {
                                component_id: cid,
                                part_number: it.part_number || '-',
                                name: it.name || 'Komponen',
                            });

                            if (it.allow_merge_slot) {
                                if (!laterMergedBySlot.has(toKey)) {
                                    laterMergedBySlot.set(toKey, new Map());
                                }
                                laterMergedBySlot.get(toKey).set(cid, idx);
                            }
                        }
                    }

                    for (let idx = 0; idx < this.items.length; idx++) {
                        const it = this.items[idx];
                        if (it.allow_merge_slot) continue;
                        const toKey = String(it.to_specific_code || '').toLowerCase();
                        if (!toKey || slotIsHolding.has(toKey)) continue;

                        const cid = Number(it.component_id);
                        const occMap = slotOccupants.get(toKey);
                        if (!occMap) continue;

                        const mergedMap = laterMergedBySlot.get(toKey);
                        const conflicting = [];
                        for (const [occCid, occInfo] of occMap.entries()) {
                            if (occCid === cid) continue;
                            const mergedIdx = mergedMap ? mergedMap.get(occCid) : undefined;
                            if (mergedIdx !== undefined && mergedIdx > idx) continue;
                            conflicting.push(occInfo);
                        }

                        if (conflicting.length > 0) {
                            const preview = conflicting.slice(0, 2).map(o => `[${o.part_number}] ${o.name}`).join(', ');
                            return `Slot tujuan ${it.to_specific_code} untuk [${it.part_number}] bentrok dengan ${preview}. Hapus item tersebut dari daftar lalu tambahkan ulang dengan mencentang "Gabungkan ke slot yang sama", atau pindahkan penghuni ke HOLDING.`;
                        }
                    }

                    return null;
                },

                addItemToTable() {
                    if (!this.selectedComp) return;
                    this.submitError = null;
                    const err = this.validateSingleComponentSelection();
                    if (err) {
                        this.notifyFormError(err);
                        return;
                    }

                    const rowsToStage = this.singleComponentSubmissionRows();
                    for (const row of rowsToStage) {
                        this.items.push(row);
                    }

                    // Reset staging box for next item (pertahankan default centang khusus Transfer Rak)
                    this.clearSelection();
                    this.itemQty = '';
                    this.fullRelocation = (this.txType === 'transfer');
                    this.allowMergeSlot = false;
                },

                removeItem(idx) {
                    this.items.splice(idx, 1);
                    this.submitError = null;
                },

                validateSubmit(e) {
                    this.submitError = null;
                    if (this.items.length === 0 && !this.selectedComp) {
                        e.preventDefault();
                        this.notifyFormError('Silakan scan atau pilih komponen terlebih dahulu!');
                        return false;
                    }
                    if (this.items.length > 0 && this.selectedComp) {
                        e.preventDefault();
                        this.notifyFormError(`Komponen "${this.selectedComp.part_number}" masih terpilih di form dan belum masuk Daftar Multi-Item. Klik "+ Tambah ke Daftar Multi-Item" agar ikut diproses, atau klik tombol X untuk mengosongkannya.`);
                        return false;
                    }
                    if (this.isAdhocBlockedForCurrentTab()) {
                        if (this.items.length > 0 && this.items.some(i => i.is_wr_adhoc)) {
                            e.preventDefault();
                            this.notifyFormError(`Terdapat komponen sementara Work Request (Non-Master) di daftar yang tidak dapat diproses pada ${this.txTypeLabel()}.`);
                            return false;
                        }
                    }
                    if (this.items.length > 0) {
                        const stagedErr = this.validateStagedItemsForSubmit();
                        if (stagedErr) {
                            e.preventDefault();
                            this.notifyFormError(stagedErr);
                            return false;
                        }
                    }
                    if (this.items.length === 0 && this.selectedComp) {
                        const err = this.validateSingleComponentSelection();
                        if (err) {
                            e.preventDefault();
                            this.notifyFormError(err);
                            return false;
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
                    if (this.isSubmitting) return;
                    this.isSubmitting = true;
                    this.confirmedSubmit = true;
                    this.$nextTick(() => {
                        this.$refs.txForm.submit();
                    });
                }
            };
        }
    </script>
</x-app-layout>
