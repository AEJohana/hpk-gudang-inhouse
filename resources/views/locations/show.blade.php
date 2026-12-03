@php
    $backRoute = route(($routePrefix ?? 'locations-master') . '.index');
    $previewRoute = route(($routePrefix ?? 'locations-master') . '.rack-codes.preview', $location);
    $stockedCodes = $location->stockBalances
        ->map(fn ($sb) => $sb->computed_location_code)
        ->filter()
        ->unique()
        ->values()
        ->all();
    $allSlotCodes = collect($allRackSlots ?? [])
        ->pluck('raw_code')
        ->filter()
        ->unique()
        ->values()
        ->all();
@endphp
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col items-start gap-1 sm:gap-1.5">
            <div>
                <a href="{{ $backRoute }}"
                   class="inline-flex items-center space-x-1.5 px-2.5 py-1 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-lg text-xs font-bold transition shadow-2xs cursor-pointer shrink-0"
                   title="Kembali ke Gudang & Lokasi Rak">
                    <i class="fa-solid fa-arrow-left text-[11px] text-slate-500"></i>
                    <span>Kembali ke Daftar Rak</span>
                </a>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2 mt-1">
                    <span class="font-mono text-xs font-black text-white bg-[#0a2342] px-2.5 py-0.5 rounded-lg">
                        {{ $location->rack_code === 'HOLDING' ? 'HOLDING' : $location->full_rack_code }}
                    </span>
                    <span class="text-xs text-slate-600 font-semibold">
                        {{ $location->rack_code === 'HOLDING' ? 'Area Penampungan Sistem' : $location->display_type_label }}
                    </span>
                </div>
                <h2 class="font-bold text-xl text-slate-900 leading-tight mt-1">
                    Detail Isi Rak: {{ $location->rack_number ?: $location->display_rack_name }}
                </h2>
            </div>
        </div>
    </x-slot>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 pb-24 space-y-6"
         x-data="{
            photoModal: { open: false, url: '', title: '' },
            selectedCodes: [],
            stockedCodes: @js($stockedCodes),
            allSlotCodes: @js($allSlotCodes),
            showAllSlotsPanel: false,
            toggleCode(code) {
                if (this.selectedCodes.includes(code)) {
                    this.selectedCodes = this.selectedCodes.filter(c => c !== code);
                } else {
                    this.selectedCodes.push(code);
                }
            },
            toggleAllStocked(checked) {
                if (checked) {
                    const merged = new Set([...this.selectedCodes, ...this.stockedCodes]);
                    this.selectedCodes = Array.from(merged);
                } else {
                    this.selectedCodes = this.selectedCodes.filter(c => !this.stockedCodes.includes(c));
                }
            },
            isAllStockedSelected() {
                return this.stockedCodes.length > 0 && this.stockedCodes.every(c => this.selectedCodes.includes(c));
            },
            selectAllSlots() {
                const merged = new Set([...this.selectedCodes, ...this.allSlotCodes]);
                this.selectedCodes = Array.from(merged);
                this.showAllSlotsPanel = true;
            },
            clearSelection() {
                this.selectedCodes = [];
            }
         }">

        <!-- Rack Overview Card -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <span class="text-slate-500 text-[10px] uppercase font-black block">Kode Lokasi</span>
                    <span class="font-mono font-black text-slate-900 text-sm mt-0.5 block">
                        {{ $location->rack_code === 'HOLDING' ? 'HOLDING' : $location->full_rack_code }}
                    </span>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <span class="text-slate-500 text-[10px] uppercase font-black block">Tingkat Lantai</span>
                    <span class="font-black text-slate-900 text-sm mt-0.5 block">
                        @if($location->is_pallet)
                            Floor
                        @else
                            {{ max(1, (int) ($location->total_levels ?? 1)) }} Lantai (L1–L{{ max(1, (int) ($location->total_levels ?? 1)) }})
                        @endif
                    </span>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <span class="text-slate-500 text-[10px] uppercase font-black block">Slot per Lantai</span>
                    <span class="font-black text-slate-900 text-sm mt-0.5 block">
                        @if($location->is_pallet)
                            -
                        @elseif(is_array($location->level_slots_config) && count($location->level_slots_config) > 0)
                            @php
                                $lvlTotal = max(1, (int) ($location->total_levels ?? 1));
                                $perLevelSummary = [];
                                for ($li = 1; $li <= $lvlTotal; $li++) {
                                    $perLevelSummary[] = "L{$li}:" . $location->getSlotsForLevel($li);
                                }
                            @endphp
                            <span class="text-xs font-mono">{{ implode(' • ', $perLevelSummary) }}</span>
                        @else
                            {{ max(1, (int) ($location->slots_per_level ?? 1)) }} Slot (01–{{ str_pad((string) max(1, (int) ($location->slots_per_level ?? 1)), 2, '0', STR_PAD_LEFT) }})
                        @endif
                    </span>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <span class="text-slate-500 text-[10px] uppercase font-black block">Total Saldo Fisik</span>
                    <span class="font-black text-slate-900 text-sm mt-0.5 block">
                        {{ number_format((float) $location->stockBalances->sum('quantity'), 0) }} Unit ({{ $location->stockBalances->count() }} Posisi)
                    </span>
                </div>
            </div>
        </div>

        <!-- Toolbar Cetak Kode Rak -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-[#0a2342] text-white font-bold">
                    <i class="fa-solid fa-tags text-[11px]"></i>
                    <span>Cetak Label Kode Rak (Grid 4&times;17 A4)</span>
                </span>
                <span class="px-2.5 py-1 rounded-lg font-bold border"
                      :class="selectedCodes.length > 0 ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-slate-50 text-slate-500 border-slate-200'">
                    <span x-text="selectedCodes.length"></span> Kode Terpilih
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs">
                @if(count($stockedCodes) > 0)
                    <button type="button"
                            @click="toggleAllStocked(!isAllStockedSelected())"
                            class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-bold transition cursor-pointer">
                        <span x-text="isAllStockedSelected() ? 'Batal Pilih Isi Rak' : 'Pilih Semua Isi Rak ({{ count($stockedCodes) }})'"></span>
                    </button>
                @endif

                <button type="button"
                        @click="selectAllSlots()"
                        class="px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 font-bold transition cursor-pointer">
                    Pilih Semua Slot Rak ({{ count($allSlotCodes) }})
                </button>

                <button type="button"
                        @click="showAllSlotsPanel = !showAllSlotsPanel"
                        class="px-3 py-1.5 rounded-lg border border-slate-300 bg-slate-50 hover:bg-slate-100 text-slate-700 font-bold transition cursor-pointer">
                    <i class="fa-solid fa-table-cells me-1"></i>
                    <span x-text="showAllSlotsPanel ? 'Tutup Daftar Slot' : 'Pilih Slot Manual (Termasuk Kosong)'"></span>
                </button>
            </div>
        </div>

        <!-- Panel Collapsible: Pilih dari Semua Slot Rak (Termasuk Slot Kosong) -->
        @if(!empty($allRackSlots))
            <div x-show="showAllSlotsPanel"
                 x-cloak
                 class="bg-white rounded-2xl border border-indigo-200 shadow-sm overflow-hidden">
                <div class="p-4 bg-indigo-50/70 border-b border-indigo-200 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-indigo-950">
                            Daftar Semua Slot Rak ({{ count($allRackSlots) }} Slot)
                        </h3>
                        <p class="text-[11px] text-indigo-700 mt-0.5">
                            Centang slot yang ingin dicetak labelnya (termasuk slot yang saat ini masih kosong).
                        </p>
                    </div>
                    <button type="button"
                            @click="selectAllSlots()"
                            class="px-2.5 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] font-bold transition cursor-pointer">
                        Centang Semua Slot
                    </button>
                </div>
                <div class="p-4 grid grid-cols-2 sm:grid-cols-4 md:grid-cols-6 gap-2.5">
                    @foreach($allRackSlots as $slotItem)
                        <label class="flex items-start gap-2 p-2.5 rounded-xl border text-xs cursor-pointer transition"
                               :class="selectedCodes.includes(@js($slotItem['raw_code'])) ? 'border-indigo-500 bg-indigo-50/60 ring-1 ring-indigo-500' : 'border-slate-200 bg-white hover:bg-slate-50'">
                            <input type="checkbox"
                                   class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                   :checked="selectedCodes.includes(@js($slotItem['raw_code']))"
                                   @change="toggleCode(@js($slotItem['raw_code']))">
                            <div class="min-w-0 flex-1">
                                <div class="font-mono font-bold text-slate-900 text-[11px] truncate">
                                    {{ $slotItem['display_code'] }}
                                </div>
                                @if($slotItem['is_occupied'])
                                    <span class="inline-block mt-1 px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-100 text-emerald-800">
                                        Terisi
                                    </span>
                                @else
                                    <span class="inline-block mt-1 px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-100 text-slate-500">
                                        Kosong
                                    </span>
                                @endif
                            </div>
                        </label>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Stored Components Table -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="p-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">Daftar Komponen yang Tersimpan di Rak Ini</h3>
                <span class="text-xs text-slate-500 font-semibold">{{ $location->stockBalances->count() }} Posisi Stok</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-600">
                    <thead class="bg-slate-50/50 text-[10px] uppercase tracking-wider text-slate-400 font-bold border-b border-slate-200">
                        <tr>
                            <th class="py-3 px-4 w-10 text-center">
                                <input type="checkbox"
                                       class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                       title="Pilih Semua Isi Rak"
                                       :checked="isAllStockedSelected()"
                                       @change="toggleAllStocked($event.target.checked)">
                            </th>
                            <th class="py-3 px-4">Foto &amp; Part Number</th>
                            <th class="py-3 px-4">Nama Komponen</th>
                            <th class="py-3 px-4">Alamat Lantai &amp; Slot</th>
                            <th class="py-3 px-4">Kategori</th>
                            <th class="py-3 px-4">No. Batch / Lot</th>
                            <th class="py-3 px-4 text-center">Stok di Slot</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($location->stockBalances as $sb)
                            @php
                                $lvlText = $sb->shelf_level ?: 'L1';
                                $slotText = $sb->slot_number ? str_pad((string) preg_replace('/\D+/', '', $sb->slot_number), 2, '0', STR_PAD_LEFT) : '01';
                            @endphp
                            <tr class="hover:bg-slate-50/60 transition"
                                :class="selectedCodes.includes(@js($sb->computed_location_code)) ? 'bg-indigo-50/40' : ''">
                                <td class="py-3 px-4 text-center">
                                    <input type="checkbox"
                                           class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                           aria-label="Pilih kode {{ $sb->computed_location_code }}"
                                           :checked="selectedCodes.includes(@js($sb->computed_location_code))"
                                           @change="toggleCode(@js($sb->computed_location_code))">
                                </td>
                                <td class="py-3 px-4">
                                    <div class="flex items-center space-x-2.5">
                                        @if($sb->component)
                                            <button type="button"
                                                    @click="photoModal = { open: true, url: @js($sb->component->image_url), title: @js($sb->component->name) }"
                                                    class="w-10 h-10 rounded-lg overflow-hidden border border-slate-200 bg-white shrink-0 cursor-pointer hover:ring-2 hover:ring-blue-500 transition"
                                                    title="Klik untuk memperbesar foto">
                                                <img src="{{ $sb->component->image_url }}" alt="{{ $sb->component->name }}" class="w-full h-full object-cover">
                                            </button>
                                            <span class="font-mono font-bold text-slate-900 block">{{ $sb->component->part_number }}</span>
                                        @else
                                            <span class="text-slate-400 italic">Komponen terhapus</span>
                                        @endif
                                    </div>
                                </td>

                                <td class="py-3 px-4">
                                    @if($sb->component)
                                        <a href="{{ route('components.show', ['component' => $sb->component, 'back_url' => url()->current()]) }}" class="font-bold text-slate-900 hover:text-blue-600 block">
                                            {{ $sb->component->name }}
                                        </a>
                                    @else
                                        <span>-</span>
                                    @endif
                                </td>

                                <td class="py-3 px-4">
                                    <div class="space-y-1">
                                        <span class="font-mono text-xs font-bold px-2 py-0.5 rounded bg-slate-900 text-white inline-block">
                                            {{ $sb->computed_location_code }}
                                        </span>
                                        <div class="flex items-center gap-1 text-[10px] font-bold">
                                            <span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-800 border border-indigo-200">{{ $lvlText }}</span>
                                            <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200">Slot {{ $slotText }}</span>
                                        </div>
                                    </div>
                                </td>

                                <td class="py-3 px-4">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700">
                                        {{ $sb->component?->category_label ?? '-' }}
                                    </span>
                                </td>

                                <td class="py-3 px-4 font-mono text-[11px] text-slate-500">
                                    {{ $sb->batch_lot_number ?: '-' }}
                                </td>

                                <td class="py-3 px-4 text-center font-bold text-slate-900 text-sm">
                                    {{ number_format($sb->quantity, 0) }} {{ $sb->component?->uom ?? 'PCS' }}
                                </td>

                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    @if($sb->component)
                                        <div class="inline-flex items-center gap-1.5">
                                            @can('master-komponen.edit')
                                                <a href="{{ route('components.edit', ['component' => $sb->component, 'back_url' => url()->current()]) }}" class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-xs rounded-lg transition">
                                                    Atur Rak
                                                </a>
                                            @endcan
                                            @can('transaksi-komponen.create')
                                                <a href="{{ route('transactions.create', ['component_id' => $sb->component->id]) }}" class="px-2.5 py-1.5 bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold text-xs rounded-lg transition inline-flex items-center">
                                                    Transaksi
                                                </a>
                                            @endcan
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-8 text-center text-slate-400">
                                    Tidak ada saldo stok fisik di rak ini saat ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if(isset($assignedWithoutStockHere) && $assignedWithoutStockHere->isNotEmpty())
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="p-4 bg-amber-50/70 border-b border-amber-200 flex items-center justify-between">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-amber-900">Komponen Terdaftar Default di Rak Ini (Saldo Saat Ini 0)</h3>
                    <span class="text-xs text-amber-800 font-semibold">{{ $assignedWithoutStockHere->count() }} Komponen</span>
                </div>
                <div class="divide-y divide-slate-100">
                    @foreach($assignedWithoutStockHere as $comp)
                        <div class="px-4 py-3 flex items-center justify-between text-xs">
                            <div>
                                <a href="{{ route('components.show', ['component' => $comp, 'back_url' => url()->current()]) }}" class="font-bold text-slate-900 hover:text-blue-600">
                                    {{ $comp->name }}
                                </a>
                                <span class="font-mono text-slate-500 ms-2">[{{ $comp->part_number }}]</span>
                                <span class="ms-2 font-mono text-[11px] px-2 py-0.5 rounded bg-slate-100 text-slate-700">
                                    {{ $comp->default_full_location_code }}
                                </span>
                            </div>
                            <span class="font-bold text-slate-400">0 {{ $comp->uom }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Modal Lightbox Perbesar Foto Komponen -->
        <div x-show="photoModal.open"
             style="display: none;"
             @keydown.escape.window="photoModal.open = false"
             @click="photoModal.open = false"
             class="fixed inset-0 z-50 bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="max-w-lg w-full bg-white rounded-2xl p-3 space-y-2 shadow-2xl" @click.stop>
                <div class="flex items-center justify-between gap-2">
                    <h4 class="text-xs font-bold text-slate-900 truncate" x-text="photoModal.title"></h4>
                    <button type="button" @click="photoModal.open = false" class="text-slate-400 hover:text-slate-700 p-1 cursor-pointer">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <img :src="photoModal.url" :alt="photoModal.title" class="w-full max-h-[75vh] object-contain rounded-xl bg-slate-100">
            </div>
        </div>

        <!-- Floating Bottom Bar Cetak Kode Rak (Mengambang di Tengah Bawah) -->
        <div x-show="selectedCodes.length > 0"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0 translate-y-8"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100 translate-y-0"
             x-transition:leave-end="opacity-0 translate-y-8"
             class="fixed bottom-6 left-1/2 -translate-x-1/2 z-50 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-2xl border border-slate-700/80 flex items-center gap-4 max-w-xl w-[92%] sm:w-auto"
             style="display: none;">
            <div class="flex items-center space-x-2.5">
                <span class="w-7 h-7 rounded-lg bg-emerald-400 text-slate-950 font-black text-xs flex items-center justify-center shadow-xs"
                      x-text="selectedCodes.length"></span>
                <span class="text-xs font-bold text-slate-200 whitespace-nowrap">Kode Rak Terpilih</span>
            </div>

            <form method="POST" action="{{ $previewRoute }}" target="_blank" class="flex items-center gap-2">
                @csrf
                <template x-for="(code, idx) in selectedCodes" :key="'float-' + code + '-' + idx">
                    <input type="hidden" name="codes[]" :value="code">
                </template>
                <button type="submit"
                        class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white font-extrabold text-xs rounded-xl shadow-md transition flex items-center gap-1.5 cursor-pointer whitespace-nowrap">
                    <i class="fa-solid fa-print text-amber-300"></i>
                    <span>Preview &amp; Cetak Kode Rak</span>
                </button>
            </form>

            <button type="button"
                    @click="clearSelection()"
                    class="text-xs text-slate-400 hover:text-white transition px-2 py-1 font-semibold cursor-pointer">
                Batal
            </button>
        </div>
    </div>
</x-app-layout>
