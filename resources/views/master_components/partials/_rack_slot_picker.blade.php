@php
    $selectedLocId = old('default_location_id', $component?->default_location_id ?? '');
    $rawShelfLevel = old('default_shelf_level', $component?->default_shelf_level ?? 'L1');
    $rawSlotNumber = old('default_slot_number', $component?->default_slot_number ?? '01');

    $initLevelNum = max(1, (int) preg_replace('/\D+/', '', (string) $rawShelfLevel));
    $initSlotNum = max(1, (int) preg_replace('/\D+/', '', (string) $rawSlotNumber));

    $rackItemsPayload = $locations->map(function ($loc) {
        return [
            'id' => (string) $loc->id,
            'rack_code' => $loc->clean_rack_code,
            'full_rack_code' => $loc->full_rack_code,
            'rack_name' => $loc->rack_number ?: $loc->display_rack_name,
            'total_levels' => max(1, (int) ($loc->total_levels ?: 1)),
            'slots_per_level' => max(1, (int) ($loc->slots_per_level ?: 1)),
            'level_slots_config' => is_array($loc->level_slots_config) ? $loc->level_slots_config : null,
            'storage_type' => $loc->is_pallet ? 'floor' : 'rack',
        ];
    })->values();
@endphp

<div x-data="rackSlotPicker({
    racks: {{ Js::from($rackItemsPayload) }},
    initialLocationId: '{{ $selectedLocId }}',
    initialLevelNum: {{ $initLevelNum }},
    initialSlotNum: {{ $initSlotNum }}
})" class="space-y-3">
    <input type="hidden" name="default_location_id" :value="isAllocated ? selectedLocationId : ''">
    <input type="hidden" name="default_shelf_level" :value="isAllocated ? ('L' + levelNum) : ''">
    <input type="hidden" name="default_slot_number" :value="isAllocated ? formatSlot(slotNum) : ''">

    <!-- Toggle: Belum Ditempatkan vs Tempatkan ke Rak -->
    <div class="flex flex-wrap items-center justify-between gap-2">
        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider">
            Penempatan Alamat Rak, Lantai &amp; Slot (Opsional)
        </label>
        @can('lokasi-rak.view')
            <a href="{{ route('locations-master.index') }}" target="_blank"
               class="text-[11px] font-bold text-blue-600 hover:underline inline-flex items-center gap-1">
                <i class="fa-solid fa-warehouse text-[10px]"></i>
                <span>Kelola Daftar Rak</span>
            </a>
        @endcan
    </div>

    <div class="grid grid-cols-2 gap-2 p-1 bg-slate-100 rounded-xl">
        <button type="button"
                @click="setAllocated(false)"
                :class="!isAllocated ? 'bg-white text-amber-900 shadow-xs font-bold border border-amber-200' : 'text-slate-600 hover:text-slate-800 font-medium'"
                class="py-2 px-3 rounded-lg text-xs transition flex items-center justify-center gap-1.5 cursor-pointer">
            <i class="fa-solid fa-hourglass-half text-[11px]"></i>
            <span>Belum Ditempatkan ke Rak</span>
        </button>
        <button type="button"
                @click="setAllocated(true)"
                :class="isAllocated ? 'bg-[#0a2342] text-white shadow-xs font-bold' : 'text-slate-600 hover:text-slate-800 font-medium'"
                class="py-2 px-3 rounded-lg text-xs transition flex items-center justify-center gap-1.5 cursor-pointer">
            <i class="fa-solid fa-location-dot text-[11px] text-amber-400"></i>
            <span>Pilih Rak Terdaftar</span>
        </button>
    </div>

    <div x-show="!isAllocated" class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-[11px] text-amber-900">
        Jika dibiarkan <b>Belum Ditempatkan ke Rak</b>, sistem otomatis menampung saldo awal di area penampungan (<b>HOLDING</b>) sampai dialokasikan ke rak fisik.
    </div>

    <!-- Pemilih Rak (Dari Master Gudang & Lokasi Rak) + Stepper Naik-Turun Rak, Lantai, Slot -->
    <div x-show="isAllocated" class="space-y-3 p-4 rounded-2xl border border-slate-200 bg-slate-50/60">

        <!-- 1. PEMILIH RAK (TEMATIK BIRU) -->
        <div class="p-3.5 rounded-xl bg-blue-50/70 border border-blue-200 space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-blue-600 text-white text-[10px] font-black uppercase tracking-wider">
                    <i class="fa-solid fa-layer-group"></i> 1. Pilih Rak (Data Master Gudang)
                </span>
                <span class="text-[11px] font-bold text-blue-900" x-show="currentRack()">
                    <span x-text="currentRack() ? (currentRack().storage_type === 'floor' ? 'Jenis: Floor' : 'Jenis: Rak') : ''"></span>
                </span>
            </div>

            <!-- Kontrol Naik-Turun Antar Rak Terdaftar -->
            <div class="flex items-center gap-2">
                <button type="button"
                        @click="stepRack(-1)"
                        :disabled="racks.length === 0"
                        title="Geser ke rak sebelumnya"
                        class="px-3 h-10 rounded-xl bg-white hover:bg-blue-100 text-blue-900 border border-blue-300 font-bold text-xs flex items-center gap-1 shrink-0 cursor-pointer disabled:opacity-40">
                    <i class="fa-solid fa-chevron-left text-[10px]"></i>
                    <span class="hidden sm:inline">Rak Sebelumnya</span>
                </button>

                <div class="flex-1 px-3 py-2 bg-white border border-blue-300 rounded-xl flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0">
                        <div class="font-mono font-black text-sm text-blue-950 truncate"
                             x-text="currentRack() ? (currentRack().full_rack_code + ' — ' + currentRack().rack_name) : 'Belum ada rak terdaftar'"></div>
                        <div class="text-[10px] text-blue-700 font-semibold truncate"
                             x-text="currentRack() ? (currentRack().storage_type === 'floor' ? 'Penyimpanan Area Floor' : ('Kapasitas Setting: ' + currentRack().total_levels + ' Lantai × ' + currentRack().slots_per_level + ' Slot')) : ''"></div>
                    </div>
                    <span class="text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-blue-100 text-blue-800 shrink-0"
                          x-show="racks.length > 0"
                          x-text="(currentRackIndex() + 1) + ' / ' + racks.length"></span>
                </div>

                <button type="button"
                        @click="stepRack(1)"
                        :disabled="racks.length === 0"
                        title="Geser ke rak berikutnya"
                        class="px-3 h-10 rounded-xl bg-white hover:bg-blue-100 text-blue-900 border border-blue-300 font-bold text-xs flex items-center gap-1 shrink-0 cursor-pointer disabled:opacity-40">
                    <span class="hidden sm:inline">Rak Berikutnya</span>
                    <i class="fa-solid fa-chevron-right text-[10px]"></i>
                </button>
            </div>

            <!-- Pencarian Rak Terdaftar (Dropdown Autocomplete Saat Mengetik) -->
            <div class="relative" @click.away="rackDropdownOpen = false">
                <div class="relative">
                    <i class="fa-solid fa-magnifying-glass text-[11px] text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    <input type="text"
                           x-model="rackSearch"
                           @focus="if (rackSearch.trim().length > 0) rackDropdownOpen = true"
                           @input="rackDropdownOpen = rackSearch.trim().length > 0"
                           placeholder="Ketik kode / nama rak (misal: R5, Floor 1)..."
                           class="w-full pl-8 pr-8 py-1.5 text-xs border border-blue-200 rounded-lg bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
                    <button type="button"
                            x-show="rackSearch.length > 0"
                            @click="rackSearch = ''; rackDropdownOpen = false"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 cursor-pointer">
                        <i class="fa-solid fa-xmark text-xs"></i>
                    </button>
                </div>

                <div x-show="rackDropdownOpen && rackSearch.trim().length > 0"
                     style="display: none;"
                     class="absolute z-30 w-full mt-1 bg-white border border-slate-200 rounded-xl shadow-lg max-h-48 overflow-y-auto divide-y divide-slate-100">
                    <template x-for="r in filteredRacks()" :key="r.id">
                        <button type="button"
                                @click="selectRack(r.id)"
                                class="w-full px-3 py-2 text-left text-xs hover:bg-blue-50 transition flex items-center justify-between gap-2 cursor-pointer"
                                :class="String(selectedLocationId) === String(r.id) ? 'bg-blue-50/80 font-bold text-blue-900' : 'text-slate-700'">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="font-mono font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-900 text-[11px] shrink-0" x-text="r.full_rack_code"></span>
                                <span class="truncate" x-text="r.rack_name"></span>
                            </div>
                            <span class="text-[10px] text-slate-400 shrink-0"
                                  x-text="r.storage_type === 'floor' ? 'Floor' : (r.total_levels + ' Lantai × ' + r.slots_per_level + ' Slot')"></span>
                        </button>
                    </template>
                    <div x-show="filteredRacks().length === 0" class="px-3 py-3 text-center text-[11px] text-slate-400">
                        Tidak ada rak yang cocok dengan pencarian.
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. LANTAI (UNGU) & 3. SLOT (HIJAU) — HANYA UNTUK JENIS RAK -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3" x-show="!currentRack() || currentRack().storage_type !== 'floor'">
            <!-- LANTAI -->
            <div class="p-3.5 rounded-xl bg-indigo-50/70 border border-indigo-200">
                <div class="flex items-center justify-between mb-2">
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-indigo-600 text-white text-[10px] font-black uppercase tracking-wider">
                        <i class="fa-solid fa-stairs"></i> 2. Lantai (Level)
                    </span>
                    <span class="text-[10px] font-bold text-indigo-700"
                          x-text="currentRack() ? ('Rak ini: L1–L' + currentRack().total_levels) : ''"></span>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button"
                            @click="stepLevel(-1)"
                            class="w-10 h-9 rounded-xl bg-white hover:bg-indigo-100 text-indigo-800 border border-indigo-300 font-black text-base cursor-pointer">-</button>
                    <div class="flex-1 relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-mono font-black text-indigo-600">L</span>
                        <input type="number"
                               x-model.number="levelNum"
                               min="1"
                               step="1"
                               @input="if (!levelNum || levelNum < 1) levelNum = 1"
                               class="w-full pl-7 pr-3 py-2 text-center font-mono font-black text-sm border border-indigo-300 rounded-xl bg-white text-indigo-950 focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <button type="button"
                            @click="stepLevel(1)"
                            class="w-10 h-9 rounded-xl bg-white hover:bg-indigo-100 text-indigo-800 border border-indigo-300 font-black text-base cursor-pointer">+</button>
                </div>
                <p x-show="currentRack() && levelNum > currentRack().total_levels"
                   style="display: none;"
                   class="text-[10px] text-amber-800 font-semibold mt-1.5">
                    Catatan: Melebihi batas setting rak (<span x-text="'L' + currentRack().total_levels"></span>), tetap diperbolehkan bila memang dipakai.
                </p>
            </div>

            <!-- SLOT -->
            <div class="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200">
                <div class="flex items-center justify-between mb-2">
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-emerald-600 text-white text-[10px] font-black uppercase tracking-wider">
                        <i class="fa-solid fa-grip"></i> 3. Nomor Slot
                    </span>
                    <span class="text-[10px] font-bold text-emerald-700"
                          x-text="currentRack() ? ('L' + levelNum + ': 01–' + formatSlot(currentLevelMaxSlots())) : ''"></span>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button"
                            @click="stepSlot(-1)"
                            class="w-10 h-9 rounded-xl bg-white hover:bg-emerald-100 text-emerald-800 border border-emerald-300 font-black text-base cursor-pointer">-</button>
                    <div class="flex-1 relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-[10px] font-mono font-black text-emerald-700">SLOT</span>
                        <input type="number"
                               x-model.number="slotNum"
                               min="1"
                               step="1"
                               @input="if (!slotNum || slotNum < 1) slotNum = 1"
                               class="w-full pl-12 pr-3 py-2 text-center font-mono font-black text-sm border border-emerald-300 rounded-xl bg-white text-emerald-950 focus:ring-2 focus:ring-emerald-500">
                    </div>
                    <button type="button"
                            @click="stepSlot(1)"
                            class="w-10 h-9 rounded-xl bg-white hover:bg-emerald-100 text-emerald-800 border border-emerald-300 font-black text-base cursor-pointer">+</button>
                </div>
                <p x-show="currentRack() && slotNum > currentLevelMaxSlots()"
                   style="display: none;"
                   class="text-[10px] text-amber-800 font-semibold mt-1.5">
                    Catatan: Melebihi batas setting L<span x-text="levelNum"></span> (Slot <span x-text="formatSlot(currentLevelMaxSlots())"></span>), tetap diperbolehkan bila memang dipakai.
                </p>
            </div>
        </div>

        <!-- 4. LIVE PREVIEW ALAMAT LENGKAP -->
        <div class="p-3 rounded-xl bg-slate-900 text-white flex flex-wrap items-center justify-between gap-2 text-xs">
            <span class="text-slate-300 font-semibold">Alamat Lengkap Terbentuk (Label QR &amp; Stok):</span>
            <div class="flex items-center gap-1.5 font-mono font-black">
                <span class="px-2 py-0.5 rounded bg-blue-600 text-white" x-text="currentRack() ? currentRack().rack_code : 'R1'"></span>
                <template x-if="!currentRack() || currentRack().storage_type !== 'floor'">
                    <div class="inline-flex items-center gap-1.5">
                        <span>-</span>
                        <span class="px-2 py-0.5 rounded bg-indigo-600 text-white" x-text="'L' + (levelNum || 1)"></span>
                        <span>-</span>
                        <span class="px-2 py-0.5 rounded bg-emerald-600 text-white" x-text="formatSlot(slotNum || 1)"></span>
                    </div>
                </template>
                <span class="ms-2 text-amber-300" x-text="'(' + fullPreviewCode() + ')'"></span>
            </div>
        </div>
    </div>
</div>

<script>
    function rackSlotPicker(config) {
        return {
            racks: config.racks || [],
            isAllocated: Boolean(config.initialLocationId),
            selectedLocationId: config.initialLocationId
                ? String(config.initialLocationId)
                : ((config.racks && config.racks[0]) ? String(config.racks[0].id) : ''),
            levelNum: Math.max(1, Number(config.initialLevelNum || 1)),
            slotNum: Math.max(1, Number(config.initialSlotNum || 1)),
            rackSearch: '',
            rackDropdownOpen: false,

            setAllocated(val) {
                this.isAllocated = Boolean(val);
                if (this.isAllocated && !this.selectedLocationId && this.racks.length > 0) {
                    this.selectedLocationId = String(this.racks[0].id);
                }
            },

            currentRackIndex() {
                const idx = this.racks.findIndex(r => String(r.id) === String(this.selectedLocationId));
                return idx >= 0 ? idx : 0;
            },

            currentRack() {
                if (this.racks.length === 0) return null;
                return this.racks[this.currentRackIndex()] || this.racks[0];
            },

            currentLevelMaxSlots() {
                const rack = this.currentRack();
                if (!rack) return 1;
                const lvl = Math.max(1, Number(this.levelNum || 1));
                const cfg = rack.level_slots_config;
                if (cfg && typeof cfg === 'object') {
                    const custom = cfg[lvl] ?? cfg[String(lvl)] ?? cfg['L' + lvl];
                    if (custom) {
                        return Math.max(1, Number(custom));
                    }
                }
                return Math.max(1, Number(rack.slots_per_level || 1));
            },

            selectRack(id) {
                this.selectedLocationId = String(id);
                this.rackSearch = '';
                this.rackDropdownOpen = false;
            },

            stepRack(delta) {
                if (this.racks.length === 0) return;
                const len = this.racks.length;
                const nextIdx = (this.currentRackIndex() + delta + len) % len;
                this.selectedLocationId = String(this.racks[nextIdx].id);
            },

            filteredRacks() {
                const q = (this.rackSearch || '').trim().toLowerCase();
                if (!q) return this.racks;
                return this.racks.filter(r =>
                    (r.full_rack_code || '').toLowerCase().includes(q) ||
                    (r.rack_name || '').toLowerCase().includes(q)
                );
            },

            stepLevel(delta) {
                this.levelNum = Math.max(1, Number(this.levelNum || 1) + delta);
            },

            stepSlot(delta) {
                this.slotNum = Math.max(1, Number(this.slotNum || 1) + delta);
            },

            formatSlot(n) {
                const num = Math.max(1, Number(n || 1));
                return num < 10 ? '0' + num : String(num);
            },

            fullPreviewCode() {
                const rack = this.currentRack();
                if (!rack) return '-';
                if (rack.storage_type === 'floor') {
                    return rack.rack_code;
                }
                return `${rack.rack_code}-L${Math.max(1, Number(this.levelNum || 1))}-${this.formatSlot(this.slotNum)}`;
            }
        };
    }
</script>
