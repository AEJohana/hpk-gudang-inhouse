<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col items-start gap-1 sm:gap-1.5">
            <div>
                <a href="{{ route('qr-requests.index') }}" 
                   class="inline-flex items-center space-x-1.5 px-2.5 py-1 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-lg text-xs font-bold transition shadow-2xs cursor-pointer shrink-0" 
                   title="Kembali ke Permintaan Label">
                    <i class="fa-solid fa-arrow-left text-[11px] text-slate-500"></i>
                    <span>Kembali</span>
                </a>
            </div>
            <h2 class="font-extrabold text-xl sm:text-2xl text-slate-900 tracking-tight leading-tight">
                Buat Permintaan Label QR Baru
            </h2>
        </div>
    </x-slot>

    @php
        $categoryGroups = $categoryGroups ?? collect();
        $maxStoreTickets = $maxStoreTickets ?? 2000;
        $maxStickersPerPdf = $maxStickersPerPdf ?? 200;
    @endphp

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-8" 
         x-data="qrRequestCreateForm(@js($componentsJson), @js($rackGroups), '{{ $selectedComponentId }}', @js($categoryGroups), {{ (int) $maxStoreTickets }}, {{ (int) $maxStickersPerPdf }})">

        @if (isset($errors) && $errors->any())
            <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1 shadow-2xs">
                <div class="font-extrabold flex items-center gap-1.5">
                    <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
                    <span>Pengajuan belum dapat diproses:</span>
                </div>
                <ul class="list-disc list-inside space-y-0.5 text-rose-700">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- 1. FORM INPUT PEMILIHAN KOMPONEN & JENIS LABEL -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 sm:p-8 space-y-6">
            
            <div class="border-b border-slate-100 pb-4 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                    <div>
                        <div class="flex items-center space-x-2">
                            <span class="w-6 h-6 rounded-full bg-cyan-100 text-cyan-800 font-black text-xs flex items-center justify-center">1</span>
                            <h3 class="font-extrabold text-base text-slate-900">Pilih Komponen & Tentukan Format Label</h3>
                        </div>
                        <p class="text-xs text-slate-500 mt-1">Pilih satuan, tarik semua komponen master (bebas rak), berdasarkan rak, belum punya rak, tempel kode part, maupun part baru / pindah rak.</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 text-[11px] font-bold self-start sm:self-center">
                        <i class="fa-solid fa-database text-[10px] text-cyan-700"></i>
                        <span>{{ number_format(count($components)) }} Master Komponen Aktif</span>
                    </span>
                </div>

                <!-- MODE SELEKSI TABS -->
                <div class="flex flex-wrap items-center gap-1.5 pt-1">
                    <button type="button"
                            @click="switchMode('single')"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 cursor-pointer border"
                            :class="selectionMode === 'single' ? 'bg-[#0a2342] text-white border-[#0a2342] shadow-xs' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-slate-900'">
                        <i class="fa-solid fa-magnifying-glass text-[11px]" :class="selectionMode === 'single' ? 'text-cyan-300' : 'text-slate-400'"></i>
                        <span>Satuan</span>
                    </button>

                    <button type="button"
                            @click="switchMode('all')"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 cursor-pointer border"
                            :class="selectionMode === 'all' ? 'bg-[#0a2342] text-white border-[#0a2342] shadow-xs' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-slate-900'">
                        <i class="fa-solid fa-boxes-stacked text-[11px]" :class="selectionMode === 'all' ? 'text-cyan-300' : 'text-cyan-600'"></i>
                        <span>Semua Komponen</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black"
                              :class="selectionMode === 'all' ? 'bg-cyan-400 text-slate-950' : 'bg-cyan-100 text-cyan-800'">
                            {{ number_format(count($components)) }}
                        </span>
                    </button>

                    <button type="button"
                            @click="switchMode('rack')"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 cursor-pointer border"
                            :class="selectionMode === 'rack' ? 'bg-[#0a2342] text-white border-[#0a2342] shadow-xs' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-slate-900'">
                        <i class="fa-solid fa-warehouse text-[11px]" :class="selectionMode === 'rack' ? 'text-emerald-300' : 'text-emerald-600'"></i>
                        <span>Berdasarkan Rak</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black"
                              :class="selectionMode === 'rack' ? 'bg-emerald-400 text-slate-950' : 'bg-emerald-100 text-emerald-800'">
                            {{ count($rackGroups) }}
                        </span>
                    </button>

                    <button type="button"
                            @click="switchMode('unassigned')"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 cursor-pointer border"
                            :class="selectionMode === 'unassigned' ? 'bg-[#0a2342] text-white border-[#0a2342] shadow-xs' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-slate-900'">
                        <i class="fa-solid fa-box-open text-[11px]" :class="selectionMode === 'unassigned' ? 'text-amber-300' : 'text-amber-600'"></i>
                        <span>Belum Punya Rak</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black"
                              :class="selectionMode === 'unassigned' ? 'bg-amber-400 text-slate-950' : 'bg-amber-100 text-amber-800'">
                            {{ number_format($unassignedCount) }}
                        </span>
                    </button>

                    <button type="button"
                            @click="switchMode('paste')"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 cursor-pointer border"
                            :class="selectionMode === 'paste' ? 'bg-[#0a2342] text-white border-[#0a2342] shadow-xs' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-slate-900'">
                        <i class="fa-solid fa-paste text-[11px]" :class="selectionMode === 'paste' ? 'text-violet-300' : 'text-violet-600'"></i>
                        <span>Tempel Kode Part</span>
                    </button>

                    <button type="button"
                            @click="switchMode('recent')"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 cursor-pointer border"
                            :class="selectionMode === 'recent' ? 'bg-[#0a2342] text-white border-[#0a2342] shadow-xs' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-slate-900'">
                        <i class="fa-solid fa-clock-rotate-left text-[11px]" :class="selectionMode === 'recent' ? 'text-sky-300' : 'text-sky-600'"></i>
                        <span>Baru / Pindah Rak</span>
                    </button>
                </div>
            </div>

            <!-- ========================================================= -->
            <!-- MODE 1: PEMILIHAN SATUAN (EKSISTING + SLIDING PREVIEW)    -->
            <!-- ========================================================= -->
            <div x-show="selectionMode === 'single'" class="space-y-2">
                <div class="flex items-center justify-between">
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider">
                        Pilih Komponen <span class="text-rose-500">*</span>
                    </label>
                    <span x-show="selectedComponent" 
                          x-cloak 
                          class="text-[11px] font-bold text-cyan-700 flex items-center space-x-1">
                        <i class="fa-solid fa-circle-check text-[10px] text-cyan-600"></i>
                        <span>Komponen Terpilih</span>
                    </span>
                </div>

                <select name="component_id" 
                        id="componentSelect"
                        x-model="selectedId"
                        data-smart-placeholder="Ketik kode part, nama komponen, atau kode rak..."
                        class="w-full px-3.5 py-2.5 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-cyan-500 focus:outline-none font-semibold">
                    <option value="">-- Cari & Pilih Komponen --</option>
                    @foreach ($components as $comp)
                        <option value="{{ $comp->id }}">
                            {{ $comp->part_number }} - {{ $comp->name }} (Lokasi: {{ $comp->default_full_location_code !== '-' ? $comp->default_full_location_code : ($comp->defaultLocation ? $comp->defaultLocation->full_location_code : 'Belum diatur') }})
                        </option>
                    @endforeach
                </select>

                <!-- SLIDING COMPONENT PREVIEW PANEL -->
                <div x-show="selectedComponent" 
                     x-cloak
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 -translate-y-2"
                     x-transition:enter-end="opacity-100 translate-y-0"
                     x-transition:leave="transition ease-in duration-150"
                     x-transition:leave-start="opacity-100 translate-y-0"
                     x-transition:leave-end="opacity-0 -translate-y-2"
                     class="pt-2">
                    
                    <div class="p-4 sm:p-5 bg-gradient-to-br from-slate-50 via-white to-cyan-50/40 rounded-2xl border border-cyan-200/90 shadow-xs">
                        
                        <div class="flex flex-col sm:flex-row gap-4 items-center sm:items-start">
                            <!-- FOTO KOMPONEN / THUMBNAIL (UKURAN KOMPAK TERKUNCI) -->
                            <div class="w-32 h-32 sm:w-36 sm:h-36 rounded-2xl overflow-hidden bg-slate-100 border border-slate-200/90 flex items-center justify-center shrink-0 relative group shadow-xs">
                                <template x-if="selectedComponent && selectedComponent.is_pdf">
                                    <div class="flex flex-col items-center justify-center p-3 text-center w-full h-full bg-rose-50/60">
                                        <i class="fa-solid fa-file-pdf text-3xl text-rose-500 mb-1"></i>
                                        <span class="text-[10px] font-bold text-rose-700 uppercase tracking-wider">Gambar CAD</span>
                                        <a :href="selectedComponent ? selectedComponent.image_url : '#'" 
                                           target="_blank" 
                                           class="mt-1.5 px-2.5 py-1 bg-rose-600 hover:bg-rose-700 text-white text-[10px] font-bold rounded-lg shadow-xs transition inline-flex items-center space-x-1">
                                            <i class="fa-solid fa-arrow-up-right-from-square text-[9px]"></i>
                                            <span>Buka PDF</span>
                                        </a>
                                    </div>
                                </template>

                                <template x-if="selectedComponent && !selectedComponent.is_pdf">
                                    <div class="w-full h-full relative">
                                        <img :src="selectedComponent ? selectedComponent.image_url : '{{ asset('images/placeholder_part.svg') }}'" 
                                             :alt="selectedComponent ? selectedComponent.name : 'Komponen'" 
                                             class="w-full h-full object-cover group-hover:scale-105 transition duration-300"
                                             x-on:error="$el.src = '{{ asset('images/placeholder_part.svg') }}'">
                                        
                                        <a :href="selectedComponent ? selectedComponent.image_url : '#'" 
                                           target="_blank" 
                                           x-show="selectedComponent && selectedComponent.image_url && !selectedComponent.image_url.includes('placeholder')" 
                                           class="absolute bottom-1.5 right-1.5 px-2 py-1 bg-slate-900/80 hover:bg-slate-900 text-white rounded-lg text-[10px] font-bold opacity-0 group-hover:opacity-100 transition shadow-xs flex items-center space-x-1 backdrop-blur-xs" 
                                           title="Buka Foto Ukuran Penuh">
                                            <i class="fa-solid fa-up-right-from-square text-[9px]"></i>
                                            <span>Perbesar</span>
                                        </a>
                                    </div>
                                </template>
                            </div>

                            <!-- IDENTITAS LENGKAP PART -->
                            <div class="flex-1 min-w-0 space-y-2.5 w-full">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono text-xs font-black text-cyan-900 bg-cyan-100/90 px-2.5 py-0.5 rounded-lg border border-cyan-200 shadow-2xs" 
                                              x-text="selectedComponent ? selectedComponent.part_number : '-'"></span>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-700" 
                                              x-text="selectedComponent ? selectedComponent.category : 'Umum'"></span>
                                        <span x-show="selectedComponent && selectedComponent.has_pending_qr"
                                              class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                            <i class="fa-solid fa-clock me-1 text-[9px]"></i> Ada di Antrean
                                        </span>
                                    </div>
                                    <h4 class="font-black text-base text-slate-900 mt-1" 
                                        x-text="selectedComponent ? selectedComponent.name : '-'"></h4>
                                    <p class="text-xs text-slate-500 line-clamp-2 mt-0.5" 
                                       x-text="selectedComponent && selectedComponent.specs ? selectedComponent.specs : 'Komponen standar fabrikasi karoseri PT Hydraxle Perkasa.'"></p>
                                </div>

                                <!-- GRID RINCIAN FISIK & GUDANG -->
                                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 pt-2 border-t border-slate-200/70 text-xs">
                                    <div class="p-2.5 bg-white rounded-xl border border-slate-200/80 shadow-2xs">
                                        <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider block">Lokasi Rak Simpan</span>
                                        <span class="font-mono font-bold text-cyan-800 block mt-0.5 truncate" 
                                              x-text="selectedComponent ? selectedComponent.location : 'Belum diatur'"></span>
                                    </div>
                                    <div class="p-2.5 bg-white rounded-xl border border-slate-200/80 shadow-2xs">
                                        <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider block">Dimensi (P x L x T)</span>
                                        <span class="font-semibold text-slate-700 block mt-0.5 truncate" 
                                              x-text="selectedComponent ? selectedComponent.dimension : '-'"></span>
                                    </div>
                                    <div class="col-span-2 sm:col-span-1 p-2.5 bg-white rounded-xl border border-slate-200/80 shadow-2xs">
                                        <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider block">Stok Gudang Terkini</span>
                                        <span class="font-black text-slate-900 block mt-0.5">
                                            <span x-text="selectedComponent ? selectedComponent.total_stock : 0"></span>
                                            <span class="text-[10px] font-semibold text-slate-500" x-text="selectedComponent ? selectedComponent.uom : 'Pcs'"></span>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>

            <!-- ========================================================= -->
            <!-- MODE 2-6: PANEL SELEKSI MASSAL + PREVIEW CHECKLIST        -->
            <!-- ========================================================= -->
            <div x-show="selectionMode !== 'single'" x-cloak class="space-y-4">

                <!-- 2.0 KONTROL MODE: SEMUA KOMPONEN MASTER (BEBAS RAK) -->
                <div x-show="selectionMode === 'all'" class="p-4 rounded-2xl bg-cyan-50/60 border border-cyan-200/90 space-y-3">
                    <div class="flex items-start gap-3">
                        <div class="w-9 h-9 rounded-xl bg-cyan-100 text-cyan-800 flex items-center justify-center shrink-0 mt-0.5">
                            <i class="fa-solid fa-boxes-stacked text-sm"></i>
                        </div>
                        <div class="text-xs text-cyan-950 space-y-1 flex-1 min-w-0">
                            <div class="font-extrabold">Semua Master Komponen Aktif (Tidak Bergantung Lokasi Rak)</div>
                            <p class="text-[11px] text-cyan-900/80 leading-relaxed">
                                Menampilkan seluruh <strong>{{ number_format(count($components)) }}</strong> komponen master aktif (baik yang sudah memiliki rak maupun belum).
                                Karena QR komponen hanya memuat <em>Nama &amp; Kode Komponen</em> (bebas kode rak), seluruh katalog dapat langsung diajukan dan dicetak massal.
                            </p>
                        </div>
                    </div>

                    <div class="pt-2.5 border-t border-cyan-200/70 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                        <!-- Filter Kategori Dinamis -->
                        <div class="flex items-center gap-2 flex-wrap">
                            <label class="text-[11px] font-bold text-slate-700 whitespace-nowrap">
                                <i class="fa-solid fa-tags text-cyan-700 me-1"></i> Kategori:
                            </label>
                            <select x-model="allCategoryFilter"
                                    @change="bulkPage = 1"
                                    data-smart-search="false"
                                    class="px-3 py-1.5 text-xs font-semibold bg-white border border-cyan-300/90 rounded-xl text-slate-700 focus:ring-2 focus:ring-cyan-500 focus:outline-none cursor-pointer">
                                <option value="all">Semua Kategori ({{ number_format(count($components)) }})</option>
                                <template x-for="cat in categoryGroups" :key="cat.name">
                                    <option :value="cat.name" x-text="cat.name + ' (' + cat.count + ')'"></option>
                                </template>
                            </select>
                        </div>

                        <!-- Filter Status Alamat Rak Opsional -->
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="text-[11px] font-bold text-slate-600 me-0.5">Status Rak:</span>
                            <button type="button"
                                    @click="allRackStatusFilter = 'all'; bulkPage = 1;"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold border transition cursor-pointer"
                                    :class="allRackStatusFilter === 'all' ? 'bg-cyan-700 text-white border-cyan-700 shadow-2xs' : 'bg-white text-slate-700 border-slate-200 hover:bg-cyan-100/60'">
                                Semua
                            </button>
                            <button type="button"
                                    @click="allRackStatusFilter = 'assigned'; bulkPage = 1;"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold border transition cursor-pointer"
                                    :class="allRackStatusFilter === 'assigned' ? 'bg-emerald-700 text-white border-emerald-700 shadow-2xs' : 'bg-white text-slate-700 border-slate-200 hover:bg-emerald-50'">
                                Punya Rak
                            </button>
                            <button type="button"
                                    @click="allRackStatusFilter = 'unassigned'; bulkPage = 1;"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold border transition cursor-pointer"
                                    :class="allRackStatusFilter === 'unassigned' ? 'bg-amber-600 text-white border-amber-600 shadow-2xs' : 'bg-white text-slate-700 border-slate-200 hover:bg-amber-50'">
                                Tanpa Rak
                            </button>
                        </div>
                    </div>
                </div>

                <!-- 2A. KONTROL MODE: BERDASARKAN RAK / FLOOR -->
                <div x-show="selectionMode === 'rack'" class="p-4 rounded-2xl bg-slate-50/80 border border-slate-200 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <label class="text-xs font-extrabold text-slate-800 uppercase tracking-wider flex items-center gap-1.5">
                                <i class="fa-solid fa-warehouse text-emerald-600"></i>
                                <span>Pilih 1 atau Beberapa Rak / Floor</span>
                            </label>
                            <p class="text-[11px] text-slate-500 mt-0.5">Klik rak yang ingin ditarik daftar komponennya. Anda juga bisa mempersempit ke lantai tertentu.</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <div class="relative w-full sm:w-52">
                                <i class="fa-solid fa-magnifying-glass text-[10px] text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                                <input type="text"
                                       x-model="rackSearch"
                                       placeholder="Cari kode rak (mis. R2)..."
                                       class="w-full pl-8 pr-3 py-1.5 text-xs bg-white border border-slate-300 rounded-xl focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                            </div>
                            <button type="button"
                                    x-show="selectedRackIds.length > 0"
                                    @click="clearRackSelection()"
                                    class="px-2.5 py-1.5 text-[11px] font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-xl transition cursor-pointer shrink-0">
                                Reset Rak
                            </button>
                        </div>
                    </div>

                    <div x-show="filteredRackGroups.length === 0" class="py-4 text-center text-xs text-slate-400">
                        Tidak ada rak/floor berpenghuni yang cocok dengan pencarian.
                    </div>

                    <div x-show="filteredRackGroups.length > 0" class="flex flex-wrap gap-2 max-h-40 overflow-y-auto pr-1">
                        <template x-for="rack in filteredRackGroups" :key="rack.id">
                            <button type="button"
                                    @click="toggleRack(rack.id)"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold border transition cursor-pointer"
                                    :class="selectedRackIds.includes(rack.id)
                                        ? 'bg-emerald-700 text-white border-emerald-700 shadow-xs ring-2 ring-emerald-200'
                                        : 'bg-white text-slate-700 border-slate-200 hover:border-emerald-400 hover:bg-emerald-50/50'">
                                <i class="fa-solid text-[10px]"
                                   :class="rack.is_floor ? 'fa-pallet' : 'fa-layer-group'"></i>
                                <span class="font-mono" x-text="rack.rack_code"></span>
                                <span class="text-[10px] px-1.5 py-0.2 rounded-full font-black"
                                      :class="selectedRackIds.includes(rack.id) ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600'"
                                      x-text="rack.count"></span>
                            </button>
                        </template>
                    </div>

                    <!-- SUB-FILTER LANTAI (MUNCUL SAAT RAK BERTINGKAT DIPILIH) -->
                    <div x-show="selectedRackIds.length > 0 && availableShelfLevels.length > 0"
                         x-transition
                         class="pt-2.5 border-t border-slate-200/80 flex flex-wrap items-center gap-1.5">
                        <span class="text-[11px] font-bold text-slate-600 me-1">
                            <i class="fa-solid fa-stairs text-cyan-700 me-1"></i> Lantai:
                        </span>
                        <button type="button"
                                @click="selectedShelfLevel = 'all'; bulkPage = 1;"
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold border transition cursor-pointer"
                                :class="selectedShelfLevel === 'all' ? 'bg-cyan-700 text-white border-cyan-700' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'">
                            Semua Lantai
                        </button>
                        <template x-for="lvl in availableShelfLevels" :key="lvl.code">
                            <button type="button"
                                    @click="selectedShelfLevel = lvl.code; bulkPage = 1;"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold border transition cursor-pointer inline-flex items-center gap-1"
                                    :class="selectedShelfLevel === lvl.code ? 'bg-cyan-700 text-white border-cyan-700' : 'bg-white text-slate-700 border-slate-200 hover:bg-cyan-50'">
                                <span class="font-mono" x-text="lvl.code"></span>
                                <span class="text-[10px] opacity-80" x-text="'(' + lvl.count + ')'"></span>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- 2B. KONTROL MODE: BELUM PUNYA RAK -->
                <div x-show="selectionMode === 'unassigned'" class="p-4 rounded-2xl bg-amber-50/70 border border-amber-200/90 flex items-start gap-3">
                    <div class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0 mt-0.5">
                        <i class="fa-solid fa-box-open text-sm"></i>
                    </div>
                    <div class="text-xs text-amber-900 space-y-1">
                        <div class="font-extrabold">Daftar Master Komponen Tanpa Lokasi Rak (Termasuk Area HOLDING)</div>
                        <p class="text-[11px] text-amber-800/90 leading-relaxed">
                            Ditemukan <strong>{{ number_format($unassignedCount) }}</strong> komponen master yang belum ditempatkan ke rak fisik.
                            Gunakan filter cepat di bawah (mis. <em>Hanya Stok &gt; 0</em> atau <em>Belum Pernah QR</em>) untuk memilih secara bertahap dan mencegah penumpukan tiket cetak.
                        </p>
                    </div>
                </div>

                <!-- 2C. KONTROL MODE: TEMPEL DAFTAR KODE PART (BULK PASTE) -->
                <div x-show="selectionMode === 'paste'" class="p-4 rounded-2xl bg-violet-50/50 border border-violet-200/80 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <label class="text-xs font-extrabold text-violet-950 uppercase tracking-wider flex items-center gap-1.5">
                                <i class="fa-solid fa-paste text-violet-600"></i>
                                <span>Tempel Daftar Kode Komponen (Part Number)</span>
                            </label>
                            <p class="text-[11px] text-violet-800/80 mt-0.5">Copy-paste daftar kode part dari Excel, WA, atau catatan (pisahkan dengan baris baru, koma, atau titik koma).</p>
                        </div>
                        <button type="button"
                                x-show="pasteInput.trim().length > 0 || pasteEvaluated"
                                @click="clearPaste()"
                                class="px-2.5 py-1 text-[11px] font-bold text-slate-600 bg-white hover:bg-slate-100 border border-slate-200 rounded-lg cursor-pointer self-start sm:self-center">
                            Bersihkan
                        </button>
                    </div>

                    <textarea x-model="pasteInput"
                              rows="4"
                              placeholder="Contoh:&#10;CSAA50310210000&#10;CSAA50310220000, CSAA50310230000"
                              class="w-full px-3.5 py-2.5 text-xs font-mono bg-white border border-violet-300 rounded-xl focus:ring-2 focus:ring-violet-500 focus:outline-none"></textarea>

                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <button type="button"
                                @click="matchPastedCodes()"
                                :disabled="pasteInput.trim().length === 0"
                                class="px-4 py-2 bg-violet-700 hover:bg-violet-800 disabled:opacity-50 text-white text-xs font-extrabold rounded-xl shadow-xs transition inline-flex items-center gap-1.5 cursor-pointer">
                            <i class="fa-solid fa-wand-magic-sparkles text-[11px]"></i>
                            <span>Cocokkan Kode & Centang Otomatis</span>
                        </button>

                        <div x-show="pasteEvaluated" class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="px-2.5 py-1 rounded-lg bg-emerald-100 text-emerald-800 font-bold border border-emerald-200">
                                <i class="fa-solid fa-circle-check me-1"></i>
                                <span x-text="pasteMatchedIds.length + ' Cocok'"></span>
                            </span>
                            <span x-show="pasteNotFoundTokens.length > 0"
                                  class="px-2.5 py-1 rounded-lg bg-rose-100 text-rose-800 font-bold border border-rose-200">
                                <i class="fa-solid fa-triangle-exclamation me-1"></i>
                                <span x-text="pasteNotFoundTokens.length + ' Tidak Ditemukan'"></span>
                            </span>
                        </div>
                    </div>

                    <div x-show="pasteEvaluated && pasteNotFoundTokens.length > 0"
                         class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-[11px] text-rose-800 space-y-1.5">
                        <div class="font-bold">Kode berikut tidak ditemukan di Master Komponen aktif:</div>
                        <div class="flex flex-wrap gap-1.5">
                            <template x-for="(tok, tIdx) in pasteNotFoundTokens" :key="tIdx">
                                <span class="font-mono px-2 py-0.5 rounded-md bg-white border border-rose-200 text-rose-700 font-bold" x-text="tok"></span>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- 2D. KONTROL MODE: PART BARU / BARU PINDAH RAK -->
                <div x-show="selectionMode === 'recent'" class="p-4 rounded-2xl bg-sky-50/60 border border-sky-200/80 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <div class="text-xs font-extrabold text-sky-950 uppercase tracking-wider flex items-center gap-1.5">
                                <i class="fa-solid fa-clock-rotate-left text-sky-600"></i>
                                <span>Komponen Baru Ditambahkan atau Baru Pindah Rak</span>
                            </div>
                            <p class="text-[11px] text-sky-800/80 mt-0.5">Menarik komponen yang baru ditambahkan ke Master atau baru mengalami relokasi rak untuk kebutuhan pengecekan &amp; pelabelan ulang fisik (QR komponen bebas kode rak).</p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <div class="flex items-center gap-1.5">
                            <span class="text-[11px] font-bold text-slate-600">Rentang:</span>
                            <template x-for="days in [7, 14, 30]" :key="days">
                                <button type="button"
                                        @click="recentDays = days; bulkPage = 1;"
                                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold border transition cursor-pointer"
                                        :class="recentDays === days ? 'bg-sky-700 text-white border-sky-700' : 'bg-white text-slate-700 border-slate-200 hover:bg-sky-100'"
                                        x-text="days + ' Hari'">
                                </button>
                            </template>
                        </div>

                        <div class="hidden sm:block w-px h-5 bg-sky-200"></div>

                        <div class="flex items-center gap-1.5">
                            <span class="text-[11px] font-bold text-slate-600">Jenis:</span>
                            <button type="button"
                                    @click="recentType = 'all'; bulkPage = 1;"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold border transition cursor-pointer"
                                    :class="recentType === 'all' ? 'bg-sky-700 text-white border-sky-700' : 'bg-white text-slate-700 border-slate-200 hover:bg-sky-100'">
                                Semua
                            </button>
                            <button type="button"
                                    @click="recentType = 'created'; bulkPage = 1;"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold border transition cursor-pointer"
                                    :class="recentType === 'created' ? 'bg-sky-700 text-white border-sky-700' : 'bg-white text-slate-700 border-slate-200 hover:bg-sky-100'">
                                Komponen Baru
                            </button>
                            <button type="button"
                                    @click="recentType = 'moved'; bulkPage = 1;"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold border transition cursor-pointer"
                                    :class="recentType === 'moved' ? 'bg-sky-700 text-white border-sky-700' : 'bg-white text-slate-700 border-slate-200 hover:bg-sky-100'">
                                Baru Pindah Rak
                            </button>
                        </div>
                    </div>
                </div>

                <!-- 2E. PANEL PREVIEW + CHECKLIST TERPADU -->
                <div x-show="shouldShowBulkChecklist" class="rounded-2xl border border-slate-200 bg-white overflow-hidden shadow-2xs">
                    
                    <!-- BARIS FILTER KOMBINASI CEPAT -->
                    <div class="p-3.5 bg-slate-50 border-b border-slate-200 space-y-2.5">
                        <div class="flex flex-col md:flex-row md:items-center gap-2">
                            <div class="relative flex-1">
                                <i class="fa-solid fa-magnifying-glass text-[11px] text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                                <input type="text"
                                       x-model="bulkSearch"
                                       @input="bulkPage = 1"
                                       placeholder="Filter cepat kode part, nama, atau slot rak..."
                                       class="w-full pl-8 pr-8 py-1.5 text-xs bg-white border border-slate-300 rounded-xl focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                                <button type="button"
                                        x-show="bulkSearch.length > 0"
                                        @click="bulkSearch = ''; bulkPage = 1;"
                                        class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-rose-600 cursor-pointer">
                                    <i class="fa-solid fa-xmark text-xs"></i>
                                </button>
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5">
                                <button type="button"
                                        @click="filterNeverQr = !filterNeverQr; bulkPage = 1;"
                                        class="px-2.5 py-1.5 rounded-xl text-[11px] font-bold border transition inline-flex items-center gap-1.5 cursor-pointer"
                                        :class="filterNeverQr ? 'bg-cyan-700 text-white border-cyan-700 shadow-2xs' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-100'">
                                    <i class="fa-solid fa-qrcode text-[10px]"></i>
                                    <span>Belum Pernah QR</span>
                                </button>

                                <button type="button"
                                        @click="filterStockOnly = !filterStockOnly; bulkPage = 1;"
                                        class="px-2.5 py-1.5 rounded-xl text-[11px] font-bold border transition inline-flex items-center gap-1.5 cursor-pointer"
                                        :class="filterStockOnly ? 'bg-emerald-700 text-white border-emerald-700 shadow-2xs' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-100'">
                                    <i class="fa-solid fa-cubes text-[10px]"></i>
                                    <span>Hanya Stok &gt; 0</span>
                                </button>

                                <button type="button"
                                        @click="filterNotInCart = !filterNotInCart; bulkPage = 1;"
                                        class="px-2.5 py-1.5 rounded-xl text-[11px] font-bold border transition inline-flex items-center gap-1.5 cursor-pointer"
                                        :class="filterNotInCart ? 'bg-slate-800 text-white border-slate-800 shadow-2xs' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-100'">
                                    <i class="fa-solid fa-filter text-[10px]"></i>
                                    <span>Belum di Keranjang</span>
                                </button>
                            </div>
                        </div>

                        <!-- TOOLBAR AKSI SELEKSI & ESTIMASI TIKET/A4 -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-1.5 border-t border-slate-200/70">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <button type="button"
                                        @click="toggleSelectAllFiltered()"
                                        :disabled="filteredBulkComponents.length === 0"
                                        class="px-3 py-1 rounded-lg text-[11px] font-bold border transition cursor-pointer disabled:opacity-40 shadow-2xs inline-flex items-center gap-1.5"
                                        :class="isAllFilteredSelected
                                            ? 'bg-emerald-600 hover:bg-emerald-700 text-white border-emerald-600'
                                            : 'bg-cyan-700 hover:bg-cyan-800 text-white border-cyan-700'">
                                    <i class="fa-solid text-[10px]" :class="isAllFilteredSelected ? 'fa-circle-check' : 'fa-check-double'"></i>
                                    <span x-text="isAllFilteredSelected ? ('Semua ' + filteredBulkComponents.length + ' Terpilih') : ('Pilih Semua Hasil (' + filteredBulkComponents.length + ')')"></span>
                                </button>

                                <button type="button"
                                        @click="toggleSelectCurrentPage()"
                                        :disabled="paginatedBulkComponents.length === 0"
                                        class="px-2.5 py-1 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-lg text-[11px] font-bold transition cursor-pointer disabled:opacity-40">
                                    <span x-text="isCurrentPageAllSelected ? 'Batal Halaman Ini' : 'Pilih Halaman Ini (' + paginatedBulkComponents.length + ')'"></span>
                                </button>

                                <button type="button"
                                        x-show="bulkSelectedIds.length > 0"
                                        @click="bulkSelectedIds = []"
                                        class="px-2.5 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg text-[11px] font-bold transition cursor-pointer">
                                    Bersihkan Pilihan
                                </button>
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                                <span class="px-2.5 py-1 rounded-lg font-extrabold border"
                                      :class="bulkSelectedIds.length > 0 ? 'bg-cyan-100 text-cyan-900 border-cyan-300' : 'bg-slate-100 text-slate-500 border-slate-200'">
                                    Terpilih: <span x-text="bulkSelectedIds.length"></span> Part
                                </span>
                                <span x-show="bulkSelectedIds.length > 0 && selectedLabelTypesCount > 0"
                                      class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 font-extrabold">
                                    <span x-text="estimatedBulkTicketCount + ' Tiket'"></span>
                                    <span class="opacity-70 mx-1">•</span>
                                    <span x-text="'≈ ' + estimatedBulkA4Sheets + ' Lembar A4'"></span>
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- PERINGATAN KONTEKSTUAL (SOFT WARNINGS) -->
                    <div x-show="estimatedBulkA4Sheets > 10 || estimatedBulkTicketCount > maxStickersPerPdf"
                         class="px-4 py-2.5 bg-orange-50 border-b border-orange-200 text-[11px] text-orange-900 flex items-start gap-2">
                        <i class="fa-solid fa-circle-info text-orange-600 mt-0.5 shrink-0"></i>
                        <span>
                            <strong>Pengajuan Berjumlah Besar:</strong> Anda memilih <strong x-text="bulkSelectedIds.length"></strong> part (<strong x-text="estimatedBulkTicketCount + ' tiket'"></strong>, estimasi <strong x-text="'≈ ' + estimatedBulkA4Sheets + ' lembar A4'"></strong>).
                            Batas sekali kirim maksimal <strong x-text="maxStoreTickets.toLocaleString('id-ID')"></strong> tiket, dan saat dicetak di halaman antrean program akan otomatis memecahnya menjadi file PDF terpisah per <strong>10 halaman (200 stiker)</strong> serta memisahkan file <strong>QR Rak</strong> dan <strong>QR Kartu</strong>.
                        </span>
                    </div>

                    <!-- STRIP KONFIRMASI SELEKSI LINTAS HALAMAN -->
                    <div x-show="totalBulkPages > 1 && isAllFilteredSelected"
                         x-cloak
                         class="px-4 py-2 bg-emerald-50 border-b border-emerald-200 text-[11px] text-emerald-900 flex flex-wrap items-center justify-between gap-2">
                        <span class="flex items-center gap-1.5">
                            <i class="fa-solid fa-circle-check text-emerald-600"></i>
                            <span>Seluruh <strong x-text="filteredBulkComponents.length"></strong> komponen hasil filter telah terpilih lintas <strong x-text="totalBulkPages"></strong> halaman.</span>
                        </span>
                        <button type="button"
                                @click="toggleSelectAllFiltered()"
                                class="font-extrabold text-emerald-800 hover:text-rose-700 underline cursor-pointer">
                            Batal Pilih Semua
                        </button>
                    </div>

                    <div x-show="totalBulkPages > 1 && isSomeFilteredSelected"
                         x-cloak
                         class="px-4 py-2 bg-cyan-50/90 border-b border-cyan-200 text-[11px] text-cyan-950 flex flex-wrap items-center justify-between gap-2">
                        <span class="flex items-center gap-1.5">
                            <i class="fa-solid fa-list-check text-cyan-700"></i>
                            <span>Terpilih <strong x-text="filteredSelectedCount"></strong> dari <strong x-text="filteredBulkComponents.length"></strong> komponen hasil filter.</span>
                        </span>
                        <button type="button"
                                @click="selectAllFiltered()"
                                class="px-2.5 py-0.5 bg-cyan-700 hover:bg-cyan-800 text-white rounded-md font-extrabold text-[11px] transition cursor-pointer">
                            <span x-text="'Pilih Semua ' + filteredBulkComponents.length + ' Komponen →'"></span>
                        </button>
                    </div>

                    <!-- TABEL PREVIEW CHECKLIST (PAGINASI CLIENT-SIDE, ZERO IMAGE STORM) -->
                    <div x-show="filteredBulkComponents.length === 0" class="py-10 px-4 text-center text-xs text-slate-400">
                        <i class="fa-solid fa-filter-circle-xmark text-2xl text-slate-300 mb-2 block"></i>
                        <span>Tidak ada komponen yang cocok dengan filter aktif saat ini.</span>
                    </div>

                    <div x-show="filteredBulkComponents.length > 0" class="overflow-x-auto max-h-[360px] overflow-y-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead class="sticky top-0 z-10 bg-slate-100 border-b border-slate-200 text-[10px] font-bold uppercase tracking-wider text-slate-500 shadow-2xs">
                                <tr>
                                    <th class="py-2.5 px-3 w-10 text-center">
                                        <input type="checkbox"
                                               :checked="isAllFilteredSelected"
                                               x-effect="$el.indeterminate = isSomeFilteredSelected"
                                               @change="toggleSelectAllFiltered()"
                                               class="rounded text-cyan-600 focus:ring-cyan-500 h-4 w-4 border-slate-300 cursor-pointer"
                                               :title="isAllFilteredSelected ? ('Batal Pilih Semua (' + filteredBulkComponents.length + ')') : ('Pilih Semua Hasil Filter (' + filteredBulkComponents.length + ' Komponen)')">
                                    </th>
                                    <th class="py-2.5 px-3">Kode & Nama Komponen</th>
                                    <th class="py-2.5 px-3 whitespace-nowrap">Lokasi Rak</th>
                                    <th class="py-2.5 px-3 text-right whitespace-nowrap">Stok</th>
                                    <th class="py-2.5 px-3 text-right whitespace-nowrap">Status QR</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="comp in paginatedBulkComponents" :key="comp.id">
                                    <tr @click="toggleBulkItem(comp.id)"
                                        class="cursor-pointer transition"
                                        :class="isBulkSelected(comp.id) ? 'bg-cyan-50/70 hover:bg-cyan-50' : 'hover:bg-slate-50'">
                                        <td class="py-2.5 px-3 text-center" @click.stop>
                                            <input type="checkbox"
                                                   :checked="isBulkSelected(comp.id)"
                                                   @change="toggleBulkItem(comp.id)"
                                                   class="rounded text-cyan-600 focus:ring-cyan-500 h-4 w-4 border-slate-300 cursor-pointer">
                                        </td>
                                        <td class="py-2.5 px-3 min-w-[200px]">
                                            <span class="font-mono font-bold text-slate-900 block" x-text="comp.part_number"></span>
                                            <span class="text-[11px] text-slate-600 block truncate max-w-md" x-text="comp.name"></span>
                                        </td>
                                        <td class="py-2.5 px-3 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-md font-mono text-[10px] font-bold border"
                                                  :class="comp.is_unassigned ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-slate-50 text-cyan-900 border-slate-200'"
                                                  x-text="comp.location"></span>
                                        </td>
                                        <td class="py-2.5 px-3 text-right whitespace-nowrap font-bold"
                                            :class="comp.total_stock > 0 ? 'text-slate-800' : 'text-slate-400'">
                                            <span x-text="comp.total_stock"></span>
                                            <span class="text-[10px] font-normal text-slate-400" x-text="comp.uom"></span>
                                        </td>
                                        <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                            <template x-if="isComponentInCart(comp.id)">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-cyan-100 text-cyan-900 border border-cyan-200">
                                                    <i class="fa-solid fa-basket-shopping me-1 text-[9px]"></i> Di Keranjang
                                                </span>
                                            </template>
                                            <template x-if="!isComponentInCart(comp.id) && comp.has_pending_qr">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                                    Ada di Antrean
                                                </span>
                                            </template>
                                            <template x-if="!isComponentInCart(comp.id) && !comp.has_pending_qr && comp.has_qr_history">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                    Pernah Cetak
                                                </span>
                                            </template>
                                            <template x-if="!isComponentInCart(comp.id) && !comp.has_qr_history">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                                                    Belum Pernah QR
                                                </span>
                                            </template>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <!-- FOOTER PAGINASI RINGAN -->
                    <div x-show="filteredBulkComponents.length > 0"
                         class="px-3.5 py-2.5 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-[11px] text-slate-600">
                        <div class="flex items-center gap-2">
                            <span x-text="'Tampil ' + bulkRangeStart + '–' + bulkRangeEnd + ' per halaman (total ' + filteredBulkComponents.length + ' komponen)'"></span>
                            <select x-model.number="bulkPerPage"
                                    @change="bulkPage = 1"
                                    data-smart-search="false"
                                    class="px-2 py-1 text-[11px] font-bold bg-white border border-slate-300 rounded-lg">
                                <option value="25">25 / hal</option>
                                <option value="50">50 / hal</option>
                                <option value="100">100 / hal</option>
                            </select>
                        </div>

                        <div class="flex items-center gap-1.5">
                            <button type="button"
                                    @click="if (bulkPage > 1) bulkPage--"
                                    :disabled="bulkPage <= 1"
                                    class="px-2.5 py-1 bg-white border border-slate-300 rounded-lg font-bold hover:bg-slate-100 disabled:opacity-40 cursor-pointer">
                                &laquo; Prev
                            </button>
                            <span class="px-2 font-bold text-slate-700" x-text="'Hal ' + bulkPage + ' / ' + totalBulkPages"></span>
                            <button type="button"
                                    @click="if (bulkPage < totalBulkPages) bulkPage++"
                                    :disabled="bulkPage >= totalBulkPages"
                                    class="px-2.5 py-1 bg-white border border-slate-300 rounded-lg font-bold hover:bg-slate-100 disabled:opacity-40 cursor-pointer">
                                Next &raquo;
                            </button>
                        </div>
                    </div>
                </div>

                <!-- PROMPT KOSONG SAAT BELUM PILIH RAK / BELUM PASTE -->
                <div x-show="!shouldShowBulkChecklist"
                     class="py-8 px-4 text-center border-2 border-dashed border-slate-200 rounded-2xl text-xs text-slate-400">
                    <i class="fa-solid fa-hand-pointer text-2xl text-slate-300 mb-2 block"></i>
                    <span x-show="selectionMode === 'rack'">Silakan klik minimal satu <strong>Rak / Floor</strong> di atas untuk melihat daftar komponennya.</span>
                    <span x-show="selectionMode === 'paste'">Tempel daftar kode komponen di atas lalu klik <strong>"Cocokkan Kode & Centang Otomatis"</strong>.</span>
                </div>
            </div>

            <!-- FORMAT / JENIS LABEL (2 PILIHAN PILL SESUAI MOCKUP) -->
            <div class="space-y-2 pt-2 border-t border-slate-100">
                <div class="flex items-center justify-between">
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider">
                        Format / Jenis Label <span class="text-rose-500">*</span>
                    </label>
                    <span class="text-[11px] text-slate-400">Bisa pilih salah satu atau keduanya</span>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <!-- Pill 1: Label QR Rak -->
                    <label class="inline-flex items-center px-4 py-2 rounded-full border text-xs font-bold cursor-pointer transition select-none shadow-2xs"
                           :class="selectedTypeRack ? 'bg-emerald-100 border-emerald-400 text-emerald-900 ring-2 ring-emerald-300/50' : 'bg-emerald-50/60 border-emerald-200/90 text-emerald-700 hover:bg-emerald-100/60'">
                        <input type="checkbox" x-model="selectedTypeRack" class="rounded text-emerald-600 focus:ring-emerald-500 me-2.5 h-4 w-4">
                        <i class="fa-solid fa-layer-group text-emerald-600 me-1.5 text-[11px]"></i>
                        <span>Label QR Rak</span>
                    </label>

                    <!-- Pill 2: Label QR Kartu -->
                    <label class="inline-flex items-center px-4 py-2 rounded-full border text-xs font-bold cursor-pointer transition select-none shadow-2xs"
                           :class="selectedTypeCard ? 'bg-cyan-100 border-cyan-400 text-cyan-900 ring-2 ring-cyan-300/50' : 'bg-cyan-50/60 border-cyan-200/90 text-cyan-700 hover:bg-cyan-100/60'">
                        <input type="checkbox" x-model="selectedTypeCard" class="rounded text-cyan-600 focus:ring-cyan-500 me-2.5 h-4 w-4">
                        <i class="fa-solid fa-id-card text-cyan-600 me-1.5 text-[11px]"></i>
                        <span>Label QR Kartu</span>
                    </label>
                </div>

                <div x-show="!selectedTypeRack && !selectedTypeCard" class="text-rose-600 text-xs font-semibold flex items-center space-x-1 mt-1">
                    <i class="fa-solid fa-circle-exclamation text-xs"></i>
                    <span>Silakan centang minimal salah satu format label (Label Rak atau Label Kartu).</span>
                </div>
            </div>

            <!-- PENGATURAN KUANTITAS SESUAI JENIS LABEL -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                <!-- Qty Rak: 1 input set = 10 label fisik (1 HVS = 20 label) -->
                <div x-show="selectedTypeRack" 
                     x-transition 
                     class="p-3.5 bg-emerald-50/50 rounded-2xl border border-emerald-200/70 space-y-1.5">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-emerald-900 uppercase tracking-wider">
                            Qty Set Rak (@10 Label | 1 HVS = 20 Label)
                        </span>
                        <span class="text-[10px] font-extrabold text-emerald-700 bg-emerald-100/80 px-2 py-0.5 rounded-md">Rak Fisik</span>
                    </div>
                    <div class="flex items-center space-x-2.5 pt-1">
                        <input type="number" 
                               min="1" 
                               max="50" 
                               x-model.number="qtyRack" 
                               class="w-24 px-3 py-1.5 text-xs font-black border border-emerald-300 rounded-xl text-emerald-900 focus:ring-2 focus:ring-emerald-500 text-center">
                        <span class="text-xs text-emerald-800 font-bold" x-text="'= ' + ((qtyRack || 0) * 10) + ' stiker label rak / part'"></span>
                    </div>
                    <div class="flex items-center gap-1.5 pt-0.5 text-[10px]">
                        <button type="button" @click="qtyRack = 1" class="px-2 py-0.5 bg-white border border-emerald-300 rounded-md text-emerald-800 hover:bg-emerald-100 font-bold cursor-pointer">1 Set (10 Label / 1/2 HVS)</button>
                        <button type="button" @click="qtyRack = 2" class="px-2 py-0.5 bg-white border border-emerald-300 rounded-md text-emerald-800 hover:bg-emerald-100 font-bold cursor-pointer">2 Set (20 Label / 1 HVS)</button>
                    </div>
                </div>

                <!-- Qty Kartu: 1 input = 1 label stiker kartu part -->
                <div x-show="selectedTypeCard" 
                     x-transition 
                     class="p-3.5 bg-cyan-50/50 rounded-2xl border border-cyan-200/70 space-y-1.5">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-cyan-900 uppercase tracking-wider">
                            Qty Label Kartu (1 Input = 1 Label)
                        </span>
                        <span class="text-[10px] font-extrabold text-cyan-700 bg-cyan-100/80 px-2 py-0.5 rounded-md">Stiker Part</span>
                    </div>
                    <div class="flex items-center space-x-2.5 pt-1">
                        <input type="number" 
                               min="1" 
                               max="500" 
                               x-model.number="qtyCard" 
                               class="w-24 px-3 py-1.5 text-xs font-black border border-cyan-300 rounded-xl text-cyan-900 focus:ring-2 focus:ring-cyan-500 text-center">
                        <span class="text-xs text-cyan-800 font-bold" x-text="'= ' + (qtyCard || 0) + ' stiker label kartu / part'"></span>
                    </div>
                    <div class="flex items-center gap-1.5 pt-0.5 text-[10px]">
                        <button type="button" @click="qtyCard = 2" class="px-2 py-0.5 bg-white border border-cyan-300 rounded-md text-cyan-800 hover:bg-cyan-100 font-bold cursor-pointer">2 pcs (1 baris)</button>
                        <button type="button" @click="qtyCard = 10" class="px-2 py-0.5 bg-white border border-cyan-300 rounded-md text-cyan-800 hover:bg-cyan-100 font-bold cursor-pointer">10 pcs (1/2 lembar)</button>
                        <button type="button" @click="qtyCard = 20" class="px-2 py-0.5 bg-white border border-cyan-300 rounded-md text-cyan-800 hover:bg-cyan-100 font-bold cursor-pointer">20 pcs (1 lembar)</button>
                    </div>
                </div>
            </div>

            <!-- CATATAN KEPERLUAN CETAK -->
            <div>
                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                    Catatan Keperluan Cetak (Opsional)
                </label>
                <input type="text" 
                       x-model="itemNotes"
                       placeholder="Contoh: Pelabelan ulang Rak 2 / stiker pengganti barcode yang rusak di lapangan..." 
                       class="w-full px-3.5 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-cyan-500 focus:outline-none">
            </div>

            <!-- TOMBOL AKSI: TAMBAH KE KERANJANG -->
            <div class="pt-3 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3">
                <div class="text-xs text-slate-400 w-full sm:w-auto text-center sm:text-left">
                    <span x-show="showToast" 
                          x-transition 
                          class="inline-flex items-center text-emerald-800 font-bold text-xs bg-emerald-100/90 px-3.5 py-1.5 rounded-xl border border-emerald-300 shadow-2xs">
                        <i class="fa-solid fa-circle-check text-emerald-600 me-1.5"></i>
                        <span x-text="toastMessage"></span>
                    </span>
                </div>

                <button type="button" 
                        @click="selectionMode === 'single' ? addToCart() : addSelectedBulkToCart()" 
                        :disabled="!canAddToCart"
                        class="w-full sm:w-auto px-6 py-3 bg-cyan-700 hover:bg-cyan-800 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-black rounded-xl shadow-md transition flex items-center justify-center space-x-2.5 cursor-pointer border border-cyan-800/30"
                        :style="!canAddToCart ? 'background-color: #cbd5e1; color: #64748b;' : 'background-color: #0e7490; color: #ffffff;'">
                    <i class="fa-solid fa-cart-plus text-amber-300 text-sm"></i>
                    <span class="font-black text-xs text-white"
                          :style="!canAddToCart ? 'color: #64748b;' : 'color: #ffffff;'"
                          x-text="selectionMode === 'single' ? '+ Masukkan ke Keranjang Pengajuan' : ('+ Masukkan ' + bulkSelectedIds.length + ' Part ke Keranjang (' + estimatedBulkTicketCount + ' Tiket)')"></span>
                </button>
            </div>
        </div>

        <!-- 2. DAFTAR KERANJANG PERMINTAAN CETAK (MULTI-ITEM CART) -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 sm:p-8 space-y-6">
            
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-slate-100 pb-4">
                <div class="flex items-center space-x-2.5">
                    <div class="w-8 h-8 rounded-xl bg-amber-100 text-amber-800 flex items-center justify-center font-black text-sm">
                        <i class="fa-solid fa-basket-shopping"></i>
                    </div>
                    <div>
                        <h3 class="font-extrabold text-base text-slate-900">Keranjang Permintaan Cetak Label</h3>
                        <p class="text-xs text-slate-500">Daftar label yang akan diajukan sekaligus ke antrean cetak. Qty masih dapat diedit langsung per baris.</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-3 py-1 rounded-full text-xs font-black bg-cyan-50 text-cyan-800 border border-cyan-200">
                        <span x-text="cartItems.length"></span> Tiket
                    </span>
                    <span class="px-3 py-1 rounded-full text-xs font-black bg-emerald-50 text-emerald-800 border border-emerald-200">
                        <span x-text="totalPhysicalStickers"></span> Stiker
                    </span>
                    <span class="px-3 py-1 rounded-full text-xs font-black bg-slate-100 text-slate-700 border border-slate-200">
                        ≈ <span x-text="totalEstimatedA4Sheets"></span> Lembar A4
                    </span>
                </div>
            </div>

            <!-- PERINGATAN JIKA KERANJANG MELEBIHI BATAS AMAN TIKET -->
            <div x-show="cartItems.length > maxStoreTickets"
                 class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-800 font-bold flex items-center gap-2">
                <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
                <span>Keranjang melebihi batas <span x-text="maxStoreTickets.toLocaleString('id-ID')"></span> tiket per sekali pengajuan. Kurangi sebagian item sebelum mengirim.</span>
            </div>

            <!-- EMPTY STATE: KERANJANG KOSONG -->
            <div x-show="cartItems.length === 0" class="py-12 px-4 text-center border-2 border-dashed border-slate-200 rounded-2xl space-y-3">
                <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 mx-auto flex items-center justify-center text-lg">
                    <i class="fa-solid fa-cart-shopping"></i>
                </div>
                <div>
                    <h4 class="font-bold text-sm text-slate-700">Keranjang Masih Kosong</h4>
                    <p class="text-xs text-slate-400 mt-0.5 max-w-md mx-auto">
                        Pilih komponen secara satuan atau gunakan tab <strong>Semua Komponen / Berdasarkan Rak / Belum Punya Rak / Tempel Kode Part</strong> di atas, lalu masukkan ke keranjang pengajuan.
                    </p>
                </div>
            </div>

            <!-- BILAH CARI MINI KERANJANG (TAMPIL OTOMATIS SAAT > 25 TIKET) -->
            <div x-show="cartItems.length > 25" class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div class="relative w-full sm:w-80">
                    <i class="fa-solid fa-magnifying-glass text-[11px] text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    <input type="text"
                           x-model="cartSearch"
                           @input="cartPage = 1"
                           placeholder="Cari di keranjang (kode part, nama, jenis)..."
                           class="w-full pl-8 pr-8 py-1.5 text-xs bg-slate-50 focus:bg-white border border-slate-300 rounded-xl focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                    <button type="button"
                            x-show="cartSearch.length > 0"
                            @click="cartSearch = ''; cartPage = 1;"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-rose-600 cursor-pointer">
                        <i class="fa-solid fa-xmark text-xs"></i>
                    </button>
                </div>
                <span class="text-[11px] text-slate-500 font-semibold"
                      x-text="'Menampilkan ' + cartRangeStart + '–' + cartRangeEnd + ' dari ' + filteredCartEntries.length + ' tiket'"></span>
            </div>

            <!-- TABEL ITEM KERANJANG (EDIT QTY INLINE + PAGINASI RINGAN) -->
            <div x-show="cartItems.length > 0" class="overflow-x-auto max-h-[480px] overflow-y-auto rounded-xl border border-slate-200/80">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="sticky top-0 z-10 bg-slate-50 border-b border-slate-200 text-slate-500 text-[10px] font-bold uppercase tracking-wider">
                        <tr>
                            <th class="py-3 px-3 w-10 text-center">#</th>
                            <th class="py-3 px-3">Komponen</th>
                            <th class="py-3 px-3 whitespace-nowrap min-w-[140px]">Format / Jenis Label</th>
                            <th class="py-3 px-3 text-center whitespace-nowrap min-w-[140px]">Qty Cetak (Edit Inline)</th>
                            <th class="py-3 px-3">Catatan</th>
                            <th class="py-3 px-3 w-14 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-if="paginatedCartEntries.length === 0">
                            <tr>
                                <td colspan="6" class="py-8 text-center text-xs text-slate-400">
                                    Tidak ada tiket di keranjang yang cocok dengan pencarian "<span x-text="cartSearch"></span>".
                                </td>
                            </tr>
                        </template>
                        <template x-for="entry in paginatedCartEntries" :key="entry.item.component_id + ':' + entry.item.label_type">
                            <tr class="hover:bg-slate-50/60 transition">
                                <td class="py-3 px-3 text-center font-bold text-slate-400" x-text="entry.idx + 1"></td>
                                
                                <td class="py-3 px-3">
                                    <div class="flex items-center space-x-2.5">
                                        <div class="w-9 h-9 rounded-lg overflow-hidden bg-slate-100 border border-slate-200 shrink-0">
                                            <img :src="entry.item.image_url" loading="lazy" class="w-full h-full object-cover" x-on:error="$el.src = '{{ asset('images/placeholder_part.svg') }}'">
                                        </div>
                                        <div class="min-w-0">
                                            <span class="font-mono font-bold text-slate-900 block truncate" x-text="entry.item.part_number"></span>
                                            <span class="text-slate-600 block text-[11px] truncate max-w-xs" x-text="entry.item.name"></span>
                                            <span class="text-[10px] text-slate-400 block" x-text="'Rak: ' + entry.item.location"></span>
                                        </div>
                                    </div>
                                </td>

                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-[10px] font-bold border whitespace-nowrap shadow-2xs" 
                                          :class="entry.item.badge_class" 
                                          x-text="entry.item.label_name"></span>
                                </td>

                                <td class="py-3 px-3 text-center whitespace-nowrap">
                                    <div class="inline-flex flex-col items-center gap-0.5">
                                        <div class="flex items-center gap-1.5">
                                            <input type="number"
                                                   min="1"
                                                   :max="entry.item.label_type === 'rack' ? 50 : 500"
                                                   x-model.number="entry.item.print_qty"
                                                   @change="sanitizeCartQty(entry.idx)"
                                                   class="w-16 px-2 py-1 text-xs font-black text-center border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                                            <span class="text-[10px] font-bold text-slate-500" x-text="entry.item.label_type === 'rack' ? 'Set' : 'Pcs'"></span>
                                        </div>
                                        <span class="text-[10px] text-slate-400"
                                              x-text="entry.item.label_type === 'rack' ? ('= ' + ((parseInt(entry.item.print_qty) || 1) * 10) + ' stiker') : ((parseInt(entry.item.print_qty) || 1) + ' stiker')"></span>
                                    </div>
                                </td>

                                <td class="py-3 px-3">
                                    <span class="text-slate-600 line-clamp-1 italic text-[11px]" x-text="entry.item.notes || '-'"></span>
                                </td>

                                <td class="py-3 px-3 text-center">
                                    <button type="button" 
                                            @click="removeFromCart(entry.idx)" 
                                            class="w-7 h-7 rounded-lg text-rose-500 hover:bg-rose-50 hover:text-rose-700 transition flex items-center justify-center cursor-pointer mx-auto" 
                                            title="Hapus dari Keranjang">
                                        <i class="fa-solid fa-trash-can text-xs"></i>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <!-- FOOTER PAGINASI KERANJANG (MUNCUL SAAT > 25 TIKET) -->
            <div x-show="cartItems.length > 25 && filteredCartEntries.length > 0"
                 class="px-3.5 py-2.5 bg-slate-50 rounded-xl border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-[11px] text-slate-600">
                <div class="flex items-center gap-2">
                    <span x-text="'Menampilkan ' + cartRangeStart + '–' + cartRangeEnd + ' dari ' + filteredCartEntries.length + ' tiket di keranjang'"></span>
                    <select x-model.number="cartPerPage"
                            @change="cartPage = 1"
                            data-smart-search="false"
                            class="px-2 py-1 text-[11px] font-bold bg-white border border-slate-300 rounded-lg">
                        <option value="25">25 / hal</option>
                        <option value="50">50 / hal</option>
                        <option value="100">100 / hal</option>
                    </select>
                </div>
                <div class="flex items-center gap-1.5">
                    <button type="button"
                            @click="if (cartPage > 1) cartPage--"
                            :disabled="cartPage <= 1"
                            class="px-2.5 py-1 bg-white border border-slate-300 rounded-lg font-bold hover:bg-slate-100 disabled:opacity-40 cursor-pointer">
                        &laquo; Prev
                    </button>
                    <span class="px-2 font-bold text-slate-700" x-text="'Hal ' + cartPage + ' / ' + totalCartPages"></span>
                    <button type="button"
                            @click="if (cartPage < totalCartPages) cartPage++"
                            :disabled="cartPage >= totalCartPages"
                            class="px-2.5 py-1 bg-white border border-slate-300 rounded-lg font-bold hover:bg-slate-100 disabled:opacity-40 cursor-pointer">
                        Next &raquo;
                    </button>
                </div>
            </div>

            <!-- FORM SUBMIT MASSAL KERANJANG -->
            <div x-show="cartItems.length > 0" class="pt-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3">
                <button type="button" 
                        @click="$dispatch('open-confirm-modal', {
                            title: 'Kosongkan Keranjang QR',
                            message: 'Apakah Anda yakin ingin menghapus seluruh daftar komponen di keranjang permintaan label?',
                            confirmText: 'Ya, Kosongkan',
                            cancelText: 'Batal',
                            type: 'warning',
                            icon: 'fa-solid fa-rotate-left',
                            onConfirm: () => { cartItems = []; cartSearch = ''; cartPage = 1; }
                        })" 
                        class="text-xs font-bold text-slate-500 hover:text-rose-600 transition flex items-center space-x-1 cursor-pointer">
                    <i class="fa-solid fa-rotate-left text-xs"></i>
                    <span>Kosongkan Keranjang</span>
                </button>

                <form method="POST"
                      action="{{ route('qr-requests.store') }}"
                      data-turbo="false"
                      @submit="if (isSubmitting || cartItems.length === 0 || cartItems.length > maxStoreTickets) { $event.preventDefault(); return; } isSubmitting = true;"
                      class="flex items-center space-x-3 w-full sm:w-auto">
                    @csrf
                    <input type="hidden" name="cart_data" :value="JSON.stringify(serializedCartPayload)">

                    <a href="{{ route('qr-requests.index') }}" class="w-full sm:w-auto text-center px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition">
                        Batal
                    </a>

                    <button type="submit" 
                            :disabled="isSubmitting || cartItems.length === 0 || cartItems.length > maxStoreTickets"
                            class="w-full sm:w-auto px-6 py-2.5 bg-cyan-700 hover:bg-cyan-800 disabled:opacity-50 text-white text-xs font-black rounded-xl shadow-md transition flex items-center justify-center space-x-2 cursor-pointer"
                            style="background-color: #0e7490; color: #ffffff;">
                        <i class="fa-solid text-amber-300" :class="isSubmitting ? 'fa-spinner fa-spin' : 'fa-paper-plane'"></i>
                        <span class="text-white font-black text-xs" x-text="isSubmitting ? 'Mengirim Permintaan...' : ('Kirim Semua Permintaan (' + cartItems.length + ' Tiket)')"></span>
                    </button>
                </form>
            </div>

        </div>

    </div>

    <script>
        window.qrRequestCreateForm = function(
            componentsList,
            rackGroupsList,
            initialSelectedId,
            categoryGroupsList = [],
            maxStoreTickets = 2000,
            maxStickersPerPdf = 200
        ) {
            return {
                components: componentsList || [],
                rackGroups: rackGroupsList || [],
                categoryGroups: categoryGroupsList || [],
                maxStoreTickets: parseInt(maxStoreTickets) || 2000,
                maxStickersPerPdf: parseInt(maxStickersPerPdf) || 200,
                selectionMode: 'single',

                // State Mode Satuan
                selectedId: initialSelectedId ? String(initialSelectedId) : '',

                // State Mode Semua Komponen
                allCategoryFilter: 'all',
                allRackStatusFilter: 'all',

                // State Mode Berdasarkan Rak
                selectedRackIds: [],
                rackSearch: '',
                selectedShelfLevel: 'all',

                // State Mode Paste Kode Part
                pasteInput: '',
                pasteEvaluated: false,
                pasteMatchedIds: [],
                pasteNotFoundTokens: [],

                // State Mode Baru / Pindah Rak
                recentDays: 30,
                recentType: 'all',

                // State Filter Kombinasi & Checklist Massal
                bulkSearch: '',
                filterNeverQr: false,
                filterStockOnly: false,
                filterNotInCart: false,
                bulkSelectedIds: [],
                bulkPage: 1,
                bulkPerPage: 50,

                // State Format Label & Keranjang (Berpaginasi)
                selectedTypeRack: false,
                selectedTypeCard: true, // Default aktif label kartu
                qtyRack: 1,
                qtyCard: 2, // Default 2 label stiker kartu (1 baris pada HVS)
                itemNotes: '',
                cartItems: [],
                cartSearch: '',
                cartPage: 1,
                cartPerPage: 50,
                showToast: false,
                toastMessage: 'Berhasil dimasukkan ke keranjang pengajuan!',
                toastTimer: null,
                isSubmitting: false,

                switchMode(mode) {
                    if (this.selectionMode === mode) return;
                    this.selectionMode = mode;
                    this.bulkSelectedIds = [];
                    this.bulkPage = 1;
                    this.bulkSearch = '';
                    if (mode === 'paste' && this.pasteMatchedIds.length > 0) {
                        this.bulkSelectedIds = [...this.pasteMatchedIds];
                    }
                },

                get componentsById() {
                    const map = {};
                    for (let i = 0; i < this.components.length; i++) {
                        map[this.components[i].id] = this.components[i];
                    }
                    return map;
                },

                get selectedComponent() {
                    if (!this.selectedId) return null;
                    return this.componentsById[String(this.selectedId)] || null;
                },

                get filteredRackGroups() {
                    const q = (this.rackSearch || '').trim().toLowerCase();
                    if (!q) return this.rackGroups;
                    return this.rackGroups.filter(r =>
                        (r.rack_code || '').toLowerCase().includes(q) ||
                        (r.label || '').toLowerCase().includes(q) ||
                        (r.display_name || '').toLowerCase().includes(q)
                    );
                },

                get availableShelfLevels() {
                    if (this.selectedRackIds.length === 0) return [];
                    const levelCounts = {};
                    for (const rack of this.rackGroups) {
                        if (!this.selectedRackIds.includes(rack.id)) continue;
                        for (const lvl of (rack.levels || [])) {
                            levelCounts[lvl.code] = (levelCounts[lvl.code] || 0) + (lvl.count || 0);
                        }
                    }
                    return Object.keys(levelCounts)
                        .sort((a, b) => a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' }))
                        .map(code => ({ code, count: levelCounts[code] }));
                },

                toggleRack(rackId) {
                    const id = String(rackId);
                    const idx = this.selectedRackIds.indexOf(id);
                    if (idx >= 0) {
                        this.selectedRackIds.splice(idx, 1);
                    } else {
                        this.selectedRackIds.push(id);
                    }
                    this.selectedShelfLevel = 'all';
                    this.bulkPage = 1;
                    // Sinkronkan centang agar tetap valid dengan rak yang masih dipilih
                    const validSet = new Set(this.baseBulkComponents.map(c => c.id));
                    this.bulkSelectedIds = this.bulkSelectedIds.filter(cid => validSet.has(cid));
                },

                clearRackSelection() {
                    this.selectedRackIds = [];
                    this.selectedShelfLevel = 'all';
                    this.bulkSelectedIds = [];
                    this.bulkPage = 1;
                },

                matchPastedCodes() {
                    const raw = (this.pasteInput || '').trim();
                    if (!raw) return;

                    const tokens = raw
                        .split(/[\r\n,;\t]+/)
                        .map(t => t.trim())
                        .filter(Boolean);

                    const uniqueTokens = [];
                    const seenTok = new Set();
                    for (const tok of tokens) {
                        const key = tok.toUpperCase();
                        if (!seenTok.has(key)) {
                            seenTok.add(key);
                            uniqueTokens.push(tok);
                        }
                    }

                    const byPartNumber = {};
                    for (const comp of this.components) {
                        byPartNumber[(comp.part_number || '').trim().toUpperCase()] = comp.id;
                    }

                    const matched = [];
                    const notFound = [];
                    for (const tok of uniqueTokens) {
                        const id = byPartNumber[tok.toUpperCase()];
                        if (id) {
                            matched.push(id);
                        } else {
                            notFound.push(tok);
                        }
                    }

                    this.pasteMatchedIds = matched;
                    this.pasteNotFoundTokens = notFound;
                    this.pasteEvaluated = true;
                    this.bulkSelectedIds = [...matched];
                    this.bulkPage = 1;
                },

                clearPaste() {
                    this.pasteInput = '';
                    this.pasteEvaluated = false;
                    this.pasteMatchedIds = [];
                    this.pasteNotFoundTokens = [];
                    this.bulkSelectedIds = [];
                    this.bulkPage = 1;
                },

                get shouldShowBulkChecklist() {
                    if (this.selectionMode === 'all') return true;
                    if (this.selectionMode === 'rack') return this.selectedRackIds.length > 0;
                    if (this.selectionMode === 'unassigned') return true;
                    if (this.selectionMode === 'paste') return this.pasteEvaluated;
                    if (this.selectionMode === 'recent') return true;
                    return false;
                },

                get baseBulkComponents() {
                    if (this.selectionMode === 'all') {
                        return this.components.filter(c => {
                            if (this.allCategoryFilter !== 'all' && (c.category || 'Belum Dikategorikan') !== this.allCategoryFilter) {
                                return false;
                            }
                            if (this.allRackStatusFilter === 'assigned' && c.is_unassigned) {
                                return false;
                            }
                            if (this.allRackStatusFilter === 'unassigned' && !c.is_unassigned) {
                                return false;
                            }
                            return true;
                        });
                    }
                    if (this.selectionMode === 'rack') {
                        if (this.selectedRackIds.length === 0) return [];
                        const rackSet = new Set(this.selectedRackIds);
                        return this.components.filter(c => {
                            if (!c.location_id || !rackSet.has(c.location_id)) return false;
                            if (this.selectedShelfLevel !== 'all' && c.shelf_level !== this.selectedShelfLevel) return false;
                            return true;
                        });
                    }
                    if (this.selectionMode === 'unassigned') {
                        return this.components.filter(c => c.is_unassigned);
                    }
                    if (this.selectionMode === 'paste') {
                        if (!this.pasteEvaluated || this.pasteMatchedIds.length === 0) return [];
                        const matchSet = new Set(this.pasteMatchedIds);
                        return this.components.filter(c => matchSet.has(c.id));
                    }
                    if (this.selectionMode === 'recent') {
                        const maxDays = parseInt(this.recentDays) || 30;
                        return this.components.filter(c => {
                            const isNew = (typeof c.created_days_ago === 'number') && c.created_days_ago <= maxDays;
                            const isMoved = (c.moved_days_ago !== null && c.moved_days_ago !== undefined) && c.moved_days_ago <= maxDays;
                            if (this.recentType === 'created') return isNew;
                            if (this.recentType === 'moved') return isMoved;
                            return isNew || isMoved;
                        });
                    }
                    return [];
                },

                get filteredBulkComponents() {
                    const q = (this.bulkSearch || '').trim().toLowerCase();
                    const { byCompId, byKey } = this.cartLookup;
                    const needRack = this.selectedTypeRack;
                    const needCard = this.selectedTypeCard;

                    return this.baseBulkComponents.filter(c => {
                        if (this.filterNeverQr && c.has_qr_history) return false;
                        if (this.filterStockOnly && !(c.total_stock > 0)) return false;
                        if (this.filterNotInCart) {
                            const cid = String(c.id);
                            const fullyInCart = (!needRack && !needCard)
                                ? !!byCompId[cid]
                                : ((!needRack || !!byKey[`${cid}:rack`]) && (!needCard || !!byKey[`${cid}:card`]));
                            if (fullyInCart) return false;
                        }
                        if (q) {
                            const hay = ((c.part_number || '') + ' ' + (c.name || '') + ' ' + (c.category || '') + ' ' + (c.location || '')).toLowerCase();
                            if (!hay.includes(q)) return false;
                        }
                        return true;
                    });
                },

                get totalBulkPages() {
                    return Math.max(1, Math.ceil(this.filteredBulkComponents.length / this.bulkPerPage));
                },

                get paginatedBulkComponents() {
                    const safePage = Math.min(this.bulkPage, this.totalBulkPages);
                    const start = (safePage - 1) * this.bulkPerPage;
                    return this.filteredBulkComponents.slice(start, start + this.bulkPerPage);
                },

                get bulkRangeStart() {
                    if (this.filteredBulkComponents.length === 0) return 0;
                    const safePage = Math.min(this.bulkPage, this.totalBulkPages);
                    return ((safePage - 1) * this.bulkPerPage) + 1;
                },

                get bulkRangeEnd() {
                    const safePage = Math.min(this.bulkPage, this.totalBulkPages);
                    return Math.min(safePage * this.bulkPerPage, this.filteredBulkComponents.length);
                },

                get bulkSelectedSet() {
                    return new Set(this.bulkSelectedIds);
                },

                isBulkSelected(id) {
                    return this.bulkSelectedSet.has(String(id));
                },

                toggleBulkItem(id) {
                    const strId = String(id);
                    const idx = this.bulkSelectedIds.indexOf(strId);
                    if (idx >= 0) {
                        this.bulkSelectedIds.splice(idx, 1);
                    } else {
                        this.bulkSelectedIds.push(strId);
                    }
                },

                get isCurrentPageAllSelected() {
                    const pageItems = this.paginatedBulkComponents;
                    if (pageItems.length === 0) return false;
                    const selectedSet = this.bulkSelectedSet;
                    return pageItems.every(c => selectedSet.has(c.id));
                },

                get filteredSelectedCount() {
                    const selectedSet = this.bulkSelectedSet;
                    let count = 0;
                    for (const comp of this.filteredBulkComponents) {
                        if (selectedSet.has(comp.id)) count++;
                    }
                    return count;
                },

                get isAllFilteredSelected() {
                    return this.filteredBulkComponents.length > 0
                        && this.filteredSelectedCount === this.filteredBulkComponents.length;
                },

                get isSomeFilteredSelected() {
                    return this.filteredSelectedCount > 0 && !this.isAllFilteredSelected;
                },

                toggleSelectAllFiltered() {
                    if (this.isAllFilteredSelected) {
                        const filteredSet = new Set(this.filteredBulkComponents.map(c => c.id));
                        this.bulkSelectedIds = this.bulkSelectedIds.filter(id => !filteredSet.has(id));
                    } else {
                        this.selectAllFiltered();
                    }
                },

                toggleSelectCurrentPage() {
                    const pageIds = this.paginatedBulkComponents.map(c => c.id);
                    if (this.isCurrentPageAllSelected) {
                        const pageSet = new Set(pageIds);
                        this.bulkSelectedIds = this.bulkSelectedIds.filter(id => !pageSet.has(id));
                    } else {
                        const selectedSet = new Set(this.bulkSelectedIds);
                        for (const id of pageIds) {
                            selectedSet.add(id);
                        }
                        this.bulkSelectedIds = Array.from(selectedSet);
                    }
                },

                selectAllFiltered() {
                    const selectedSet = new Set(this.bulkSelectedIds);
                    for (const comp of this.filteredBulkComponents) {
                        selectedSet.add(comp.id);
                    }
                    this.bulkSelectedIds = Array.from(selectedSet);
                },

                get selectedLabelTypesCount() {
                    return (this.selectedTypeRack ? 1 : 0) + (this.selectedTypeCard ? 1 : 0);
                },

                get estimatedBulkTicketCount() {
                    return this.bulkSelectedIds.length * this.selectedLabelTypesCount;
                },

                get estimatedBulkA4Sheets() {
                    const count = this.bulkSelectedIds.length;
                    if (count === 0) return 0;
                    const rackStickers = this.selectedTypeRack ? count * Math.max(1, parseInt(this.qtyRack) || 1) * 10 : 0;
                    const cardStickers = this.selectedTypeCard ? count * Math.max(1, parseInt(this.qtyCard) || 1) : 0;
                    return Math.ceil(rackStickers / 20) + Math.ceil(cardStickers / 20);
                },

                get canAddToCart() {
                    if (!this.selectedTypeRack && !this.selectedTypeCard) return false;
                    if (this.selectionMode === 'single') {
                        return !!this.selectedComponent;
                    }
                    return this.bulkSelectedIds.length > 0;
                },

                get cartLookup() {
                    const byCompId = {};
                    const byKey = {};
                    for (let i = 0; i < this.cartItems.length; i++) {
                        const item = this.cartItems[i];
                        const cid = String(item.component_id);
                        byCompId[cid] = true;
                        byKey[`${cid}:${item.label_type}`] = true;
                    }
                    return { byCompId, byKey };
                },

                isComponentInCart(compId) {
                    return !!this.cartLookup.byCompId[String(compId)];
                },

                isComponentFullyInCartForSelectedTypes(compId) {
                    const strId = String(compId);
                    const { byCompId, byKey } = this.cartLookup;
                    if (!this.selectedTypeRack && !this.selectedTypeCard) {
                        return !!byCompId[strId];
                    }
                    const hasRack = !this.selectedTypeRack || !!byKey[`${strId}:rack`];
                    const hasCard = !this.selectedTypeCard || !!byKey[`${strId}:card`];
                    return hasRack && hasCard;
                },

                get filteredCartEntries() {
                    const q = (this.cartSearch || '').trim().toLowerCase();
                    const entries = [];
                    for (let i = 0; i < this.cartItems.length; i++) {
                        const item = this.cartItems[i];
                        if (q) {
                            const hay = ((item.part_number || '') + ' ' + (item.name || '') + ' ' + (item.location || '') + ' ' + (item.label_name || '') + ' ' + (item.notes || '')).toLowerCase();
                            if (!hay.includes(q)) continue;
                        }
                        entries.push({ item, idx: i });
                    }
                    return entries;
                },

                get totalCartPages() {
                    return Math.max(1, Math.ceil(this.filteredCartEntries.length / this.cartPerPage));
                },

                get paginatedCartEntries() {
                    if (this.cartItems.length <= 25 && !this.cartSearch) {
                        return this.filteredCartEntries;
                    }
                    const safePage = Math.min(this.cartPage, this.totalCartPages);
                    const start = (safePage - 1) * this.cartPerPage;
                    return this.filteredCartEntries.slice(start, start + this.cartPerPage);
                },

                get cartRangeStart() {
                    if (this.filteredCartEntries.length === 0) return 0;
                    const safePage = Math.min(this.cartPage, this.totalCartPages);
                    return ((safePage - 1) * this.cartPerPage) + 1;
                },

                get cartRangeEnd() {
                    const safePage = Math.min(this.cartPage, this.totalCartPages);
                    return Math.min(safePage * this.cartPerPage, this.filteredCartEntries.length);
                },

                get totalPhysicalStickers() {
                    return this.cartItems.reduce((sum, item) => {
                        const qty = Math.max(1, parseInt(item.print_qty) || 1);
                        return sum + (item.label_type === 'rack' ? qty * 10 : qty);
                    }, 0);
                },

                get totalEstimatedA4Sheets() {
                    let rackStickers = 0;
                    let cardStickers = 0;
                    for (const item of this.cartItems) {
                        const qty = Math.max(1, parseInt(item.print_qty) || 1);
                        if (item.label_type === 'rack') {
                            rackStickers += qty * 10;
                        } else {
                            cardStickers += qty;
                        }
                    }
                    return Math.ceil(rackStickers / 20) + Math.ceil(cardStickers / 20);
                },

                get serializedCartPayload() {
                    return this.cartItems.map(item => ({
                        component_id: item.component_id,
                        label_type: item.label_type,
                        print_qty: Math.max(1, parseInt(item.print_qty) || 1),
                        notes: item.notes || '',
                    }));
                },

                buildCartRow(comp, labelType, qty, notes) {
                    const isRack = labelType === 'rack';
                    return {
                        component_id: comp.id,
                        part_number: comp.part_number,
                        name: comp.name,
                        image_url: comp.image_url,
                        location: comp.location,
                        label_type: isRack ? 'rack' : 'card',
                        label_name: isRack ? 'Label QR Rak' : 'Label QR Kartu',
                        print_qty: qty,
                        notes: notes,
                        badge_class: isRack
                            ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                            : 'bg-cyan-50 text-cyan-800 border border-cyan-200',
                    };
                },

                triggerToast(message) {
                    this.toastMessage = message;
                    this.showToast = true;
                    if (this.toastTimer) clearTimeout(this.toastTimer);
                    this.toastTimer = setTimeout(() => { this.showToast = false; }, 3500);
                },

                addToCart() {
                    if (!this.selectedComponent) {
                        return;
                    }
                    if (!this.selectedTypeRack && !this.selectedTypeCard) {
                        return;
                    }

                    const comp = this.selectedComponent;
                    const notes = this.itemNotes ? this.itemNotes.trim() : '';
                    let added = 0;
                    let updated = 0;

                    const upsertSingle = (labelType, qty) => {
                        const existing = this.cartItems.find(
                            item => String(item.component_id) === String(comp.id) && item.label_type === labelType
                        );
                        if (existing) {
                            const maxQty = labelType === 'rack' ? 50 : 500;
                            existing.print_qty = Math.min(maxQty, (parseInt(existing.print_qty) || 1) + qty);
                            if (notes) existing.notes = notes;
                            updated++;
                        } else {
                            this.cartItems.push(this.buildCartRow(comp, labelType, qty, notes));
                            added++;
                        }
                    };

                    if (this.selectedTypeRack) {
                        upsertSingle('rack', Math.min(50, Math.max(1, parseInt(this.qtyRack) || 1)));
                    }
                    if (this.selectedTypeCard) {
                        upsertSingle('card', Math.min(500, Math.max(1, parseInt(this.qtyCard) || 1)));
                    }

                    // Reset formulir input agar siap memilih komponen berikutnya
                    this.selectedId = '';
                    const selectEl = document.getElementById('componentSelect');
                    if (selectEl) {
                        selectEl.value = '';
                        selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    this.itemNotes = '';
                    this.qtyRack = 1;
                    this.qtyCard = 2;

                    if (updated > 0 && added === 0) {
                        this.triggerToast('Item sudah ada di keranjang — Qty berhasil diperbarui!');
                    } else if (updated > 0) {
                        this.triggerToast(`Berhasil menambahkan ${added} tiket baru & memperbarui ${updated} item di keranjang.`);
                    } else {
                        this.triggerToast('Berhasil dimasukkan ke keranjang pengajuan!');
                    }
                },

                addSelectedBulkToCart() {
                    if (this.bulkSelectedIds.length === 0 || (!this.selectedTypeRack && !this.selectedTypeCard)) {
                        return;
                    }

                    const notes = this.itemNotes ? this.itemNotes.trim() : '';
                    const qtyR = Math.min(50, Math.max(1, parseInt(this.qtyRack) || 1));
                    const qtyC = Math.min(500, Math.max(1, parseInt(this.qtyCard) || 1));
                    const map = this.componentsById;

                    const existingKeys = new Set(
                        this.cartItems.map(item => `${item.component_id}:${item.label_type}`)
                    );

                    let added = 0;
                    let skipped = 0;

                    for (const compId of this.bulkSelectedIds) {
                        const comp = map[String(compId)];
                        if (!comp) continue;

                        if (this.selectedTypeRack) {
                            const key = `${comp.id}:rack`;
                            if (existingKeys.has(key)) {
                                skipped++;
                            } else {
                                this.cartItems.push(this.buildCartRow(comp, 'rack', qtyR, notes));
                                existingKeys.add(key);
                                added++;
                            }
                        }

                        if (this.selectedTypeCard) {
                            const key = `${comp.id}:card`;
                            if (existingKeys.has(key)) {
                                skipped++;
                            } else {
                                this.cartItems.push(this.buildCartRow(comp, 'card', qtyC, notes));
                                existingKeys.add(key);
                                added++;
                            }
                        }
                    }

                    this.bulkSelectedIds = [];

                    if (added > 0 && skipped > 0) {
                        this.triggerToast(`Berhasil menambahkan ${added} tiket ke keranjang (${skipped} dilewati karena sudah ada di keranjang).`);
                    } else if (added > 0) {
                        this.triggerToast(`Berhasil menambahkan ${added} tiket ke keranjang pengajuan!`);
                    } else if (skipped > 0) {
                        this.triggerToast(`Semua item terpilih (${skipped} tiket) sudah ada di keranjang.`);
                    }
                },

                sanitizeCartQty(idx) {
                    const item = this.cartItems[idx];
                    if (!item) return;
                    const maxQty = item.label_type === 'rack' ? 50 : 500;
                    let val = parseInt(item.print_qty) || 1;
                    if (val < 1) val = 1;
                    if (val > maxQty) val = maxQty;
                    item.print_qty = val;
                },

                removeFromCart(idx) {
                    this.cartItems.splice(idx, 1);
                    if (this.cartPage > this.totalCartPages) {
                        this.cartPage = this.totalCartPages;
                    }
                }
            };
        };
    </script>
</x-app-layout>
