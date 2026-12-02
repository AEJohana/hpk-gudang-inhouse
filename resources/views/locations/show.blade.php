@php
    $backRoute = route(($routePrefix ?? 'locations-master') . '.index');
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

    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6"
         x-data="{ photoModal: { open: false, url: '', title: '' } }">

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
                            <tr class="hover:bg-slate-50/60 transition">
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
                                <td colspan="7" class="py-8 text-center text-slate-400">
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
    </div>
</x-app-layout>
