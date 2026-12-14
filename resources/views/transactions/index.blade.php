<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-2.5 sm:gap-4 w-full">
            <!-- Left: Back Button + Icon Badge + Title (Judul Saja Tanpa Deskripsi) -->
            <div class="flex items-center space-x-2 sm:space-x-3.5 min-w-0">
                <a href="{{ route('dashboard') }}" 
                   class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200/80 flex items-center justify-center text-slate-700 transition shadow-2xs shrink-0 cursor-pointer" 
                   title="Kembali ke Beranda">
                    <i class="fa-solid fa-arrow-left text-sm text-slate-600"></i>
                </a>
                <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-blue-50 border border-blue-200/80 flex items-center justify-center text-blue-700 shadow-2xs shrink-0">
                    <i class="fa-solid fa-right-left text-base sm:text-lg"></i>
                </div>
                <h2 class="font-extrabold text-base sm:text-xl text-[#0a2342] tracking-tight leading-tight truncate">
                    Transaksi Komponen
                </h2>
            </div>

            <!-- Right: Action Buttons (Anchored to Far Right) -->
            <div class="flex items-center space-x-1.5 sm:space-x-2 shrink-0 ml-auto">
                @can('transaksi-komponen.view')
                <button type="button"
                        @click="$dispatch('open-transaction-export-modal')"
                        class="px-3 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer whitespace-nowrap">
                    <i class="fa-solid fa-file-excel text-xs"></i>
                    <span>Export Excel</span>
                </button>
                @endcan

                @can('transaksi-komponen.create')
                <a href="{{ route('transactions.create') }}" class="px-3.5 py-2 bg-[#0a2342] hover:bg-slate-800 text-white font-bold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer whitespace-nowrap">
                    <i class="fa-solid fa-plus text-teal-400 text-xs"></i>
                    <span>Transaksi Baru</span>
                </a>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6"
         @live-filter-updated="if ($event.detail.ids) { allIds = $event.detail.ids; selectedIds = selectedIds.filter(id => allIds.includes(id)); }"
         x-data="{
             selectedIds: [],
             allIds: {{ json_encode($transactions->pluck('id')->all()) }},
             toggleAll() {
                 if (this.selectedIds.length === this.allIds.length) {
                     this.selectedIds = [];
                 } else {
                     this.selectedIds = [...this.allIds];
                 }
             },
             isAllSelected() {
                 return this.allIds.length > 0 && this.selectedIds.length === this.allIds.length;
             }
         }">

        <!-- Search & Filter Bar (Sejajar & Otomatis Filter Secara Live) -->
        <div class="bg-white rounded-2xl p-3 sm:p-4 border border-slate-200/80 shadow-xs">
            <form method="GET" action="{{ route('transactions.index') }}" data-live-filter data-live-target="#transactions-results" class="flex items-center gap-2 w-full">
                <!-- Search Input (Live Debounced) -->
                <div class="relative flex-1 min-w-[130px]">
                    <input type="text" 
                           name="search" 
                           value="{{ request('search') }}" 
                           placeholder="Cari No. Transaksi, No. SPK Unit, atau Surat Jalan..." 
                           class="w-full pl-9 pr-8 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-teal-500 focus:outline-none bg-slate-50/50 focus:bg-white transition">
                    <i class="fa-solid fa-magnifying-glass text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 text-xs pointer-events-none"></i>
                    <span data-live-spinner class="hidden absolute right-3 top-1/2 -translate-y-1/2 text-teal-600 text-xs pointer-events-none">
                        <i class="fa-solid fa-spinner fa-spin"></i>
                    </span>
                    <button type="button" 
                            data-live-clear="input[name='search']" 
                            class="hidden absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-rose-600 p-0.5 transition cursor-pointer" 
                            title="Hapus pencarian">
                        <i class="fa-solid fa-xmark text-xs"></i>
                    </button>
                </div>

                <!-- Jenis Transaksi Filter (Live Auto-Filter) -->
                <div class="w-44 sm:w-64 shrink-0">
                    <select name="type" 
                            class="w-full py-2 px-2.5 sm:px-3 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-teal-500 focus:outline-none text-slate-700 font-semibold bg-white cursor-pointer shadow-2xs">
                        <option value="">Semua Jenis Transaksi</option>
                        <option value="inbound" {{ request('type') == 'inbound' ? 'selected' : '' }}>Semua Penerimaan (Inbound)</option>
                        <option value="inbound_wr" {{ request('type') == 'inbound_wr' ? 'selected' : '' }}>↳ Inbound dari Work Request (WRI)</option>
                        <option value="inbound_manual" {{ request('type') == 'inbound_manual' ? 'selected' : '' }}>↳ Inbound Transaksi Langsung (PO/Supplier)</option>
                        <option value="outbound" {{ request('type') == 'outbound' ? 'selected' : '' }}>Pengeluaran (Outbound)</option>
                        <option value="transfer" {{ request('type') == 'transfer' ? 'selected' : '' }}>Transfer Antar Rak</option>
                        <option value="return" {{ request('type') == 'return' ? 'selected' : '' }}>Retur Material</option>
                    </select>
                </div>

                <!-- Reset Button -->
                <div class="flex items-center space-x-1.5 shrink-0">
                    <a href="{{ route('transactions.index') }}" 
                       data-live-reset
                       class="{{ request()->hasAny(['search', 'type']) ? '' : 'hidden' }} py-2 px-2.5 sm:px-3 bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs rounded-xl flex items-center justify-center font-bold transition shadow-2xs cursor-pointer"
                       title="Reset Seluruh Filter">
                        <i class="fa-solid fa-rotate-left text-xs sm:mr-1"></i>
                        <span class="hidden sm:inline">Reset</span>
                    </a>
                </div>
            </form>
        </div>

        <div id="transactions-results">
        @fragment('results')
        <div data-live-meta data-page-ids='@json($transactions->pluck("id")->values())'>

        <x-pagination-bar :paginator="$transactions" position="top" />

        <!-- 1. Mobile Card List View (< md screens) -->
        <div class="block md:hidden space-y-3">
            @forelse ($transactions as $tx)
                <div class="mobile-data-card space-y-3" :class="{ 'ring-2 ring-teal-500 bg-teal-50/20': selectedIds.includes({{ $tx->id }}) }">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center space-x-2.5">
                            <input type="checkbox" 
                                   :value="{{ $tx->id }}" 
                                   x-model.number="selectedIds" 
                                   class="rounded border-slate-300 text-teal-600 focus:ring-teal-500 cursor-pointer w-4 h-4">
                            <div>
                                <span class="font-mono font-bold text-xs text-slate-900 block">{{ $tx->transaction_number }}</span>
                                <span class="text-[10px] text-slate-400 font-medium">{{ $tx->transaction_date->format('d M Y') }}</span>
                            </div>
                        </div>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-bold border {{ $tx->type_badge['class'] }}">
                            <i class="fa-solid {{ $tx->type_badge['icon'] }} text-[9px]"></i>
                            <span>{{ $tx->type_badge['label'] }}</span>
                        </span>
                    </div>

                    @if ($tx->spk_number || $tx->reference_document)
                    <div class="p-2 bg-slate-50 rounded-xl border border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-[10px] text-slate-400">Referensi:</span>
                        <div class="font-mono font-bold text-slate-700 text-[11px] truncate max-w-[200px]">
                            @if ($tx->is_from_work_request)
                                <span class="inline-flex items-center text-indigo-700">
                                    <i class="fa-solid fa-industry text-[9px] mr-1 text-indigo-500"></i>
                                    {{ $tx->reference_document ?: ($tx->workRequest?->wri_number ?: 'Tiket WRI') }}
                                </span>
                            @else
                                <span>{{ $tx->spk_number ?: ($tx->reference_document ?: 'Internal Memo') }}</span>
                            @endif
                        </div>
                    </div>
                    @endif

                    @php
                        $uniqueCompIdsMobile = $tx->items->pluck('component_id')->unique();
                        $isSingleCompMultiSlotMobile = $uniqueCompIdsMobile->count() === 1 && $tx->items->count() > 1;
                    @endphp
                    <div class="text-xs">
                        <span class="text-[10px] text-slate-400 uppercase font-bold block mb-1">
                            @if ($isSingleCompMultiSlotMobile)
                                Komponen (1 Komponen &bull; {{ $tx->items->count() }} Slot):
                            @else
                                Komponen ({{ $tx->items->count() }} item):
                            @endif
                        </span>
                        <p class="font-semibold text-slate-800 truncate">
                            {{ $tx->items->first()?->component?->name }}
                            @if ($isSingleCompMultiSlotMobile)
                                <span class="text-slate-500 font-normal">(Total {{ number_format($tx->items->sum('quantity'), 0) }} {{ $tx->items->first()?->component?->uom }})</span>
                            @else
                                <span class="text-slate-500 font-normal">({{ number_format($tx->items->first()?->quantity ?? 0, 0) }} {{ $tx->items->first()?->component?->uom }})</span>
                            @endif
                        </p>
                        @if (!$isSingleCompMultiSlotMobile && $tx->items->count() > 1)
                            <span class="text-[10px] text-amber-600 font-bold block mt-0.5">+{{ $tx->items->count() - 1 }} komponen lainnya</span>
                        @endif
                    </div>

                    <div class="flex items-center justify-between pt-2 border-t border-slate-100 text-xs">
                        <div>
                            <span class="text-[10px] text-slate-400 block">Petugas:</span>
                            <span class="font-semibold text-slate-700 text-[11px]">{{ $tx->user?->name ?? 'User Dihapus' }}</span>
                        </div>
                        <a href="{{ route('transactions.show', $tx) }}" class="px-3.5 py-1.5 bg-[#0a2342] text-white text-xs font-bold rounded-lg flex items-center">
                            Detail Slip <i class="fa-solid fa-arrow-right ms-1 text-[10px]"></i>
                        </a>
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs">
                    <x-empty-state
                        icon="fa-solid fa-right-left"
                        title="Belum ada catatan transaksi"
                        description="Tidak ditemukan transaksi yang sesuai dengan filter pencarian Anda."
                    />
                </div>
            @endforelse
        </div>

        <!-- 2. Desktop & Tablet Super Table (>= md screens) -->
        <div class="hidden md:block overflow-x-auto pb-4">
            <table class="super-table">
                <thead>
                    <tr>
                        <th class="py-3 px-3 w-10 text-center">
                            <input type="checkbox" 
                                   @click="toggleAll()" 
                                   :checked="isAllSelected()" 
                                   class="rounded border-slate-300 text-teal-600 focus:ring-teal-500 cursor-pointer w-4 h-4"
                                   title="Pilih Semua di Halaman Ini">
                        </th>
                        <th class="py-3 px-4">No. Transaksi & Tgl</th>
                        <th class="py-3 px-4">Tipe Mutasi</th>
                        <th class="py-3 px-4">No. SPK / Referensi</th>
                        <th class="py-3 px-4">Item Komponen</th>
                        <th class="py-3 px-4">Petugas / Operator</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($transactions as $tx)
                        <tr class="super-row" :class="{ 'bg-teal-50/30': selectedIds.includes({{ $tx->id }}) }">
                            <!-- Checkbox -->
                            <td class="py-4 px-3 text-center">
                                <input type="checkbox" 
                                       :value="{{ $tx->id }}" 
                                       x-model.number="selectedIds" 
                                       class="rounded border-slate-300 text-teal-600 focus:ring-teal-500 cursor-pointer w-4 h-4">
                            </td>

                            <!-- Transaction Number & Date -->
                            <td class="py-4 px-4">
                                <span class="font-mono font-bold text-slate-900 block text-xs">{{ $tx->transaction_number }}</span>
                                <span class="text-[11px] text-slate-400 font-medium">{{ $tx->transaction_date->format('d M Y') }}</span>
                            </td>

                            <!-- Type Badge -->
                            <td class="py-4 px-4">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold border {{ $tx->type_badge['class'] }}">
                                    <i class="fa-solid {{ $tx->type_badge['icon'] }} text-[10px]"></i>
                                    <span>{{ $tx->type_badge['label'] }}</span>
                                </span>
                            </td>

                            <!-- SPK / Reference Doc -->
                            <td class="py-4 px-4">
                                @if ($tx->spk_number)
                                    <span class="font-mono text-xs font-bold text-blue-900 bg-blue-50 px-2.5 py-1 rounded-lg border border-blue-200 block w-max">
                                        {{ $tx->spk_number }}
                                    </span>
                                @endif
                                <span class="text-[11px] text-slate-500 block {{ $tx->spk_number ? 'mt-1' : '' }}">
                                    @if ($tx->is_from_work_request)
                                        <span class="inline-flex items-center font-mono font-semibold text-indigo-700 bg-indigo-50/70 px-2 py-0.5 rounded border border-indigo-200">
                                            <i class="fa-solid fa-industry text-[9px] mr-1.5 text-indigo-500"></i>
                                            {{ $tx->reference_document ?: ($tx->workRequest?->wri_number ?: 'Tiket WRI') }}
                                        </span>
                                    @else
                                        Ref: {{ $tx->reference_document ?: 'Internal Memo' }}
                                    @endif
                                </span>
                            </td>

                            <!-- Items summary -->
                            @php
                                $uniqueCompIds = $tx->items->pluck('component_id')->unique();
                                $isSingleCompMultiSlot = $uniqueCompIds->count() === 1 && $tx->items->count() > 1;
                            @endphp
                            <td class="py-4 px-4">
                                @if ($isSingleCompMultiSlot)
                                    <span class="font-bold text-slate-800">1 Komponen ({{ $tx->items->count() }} Slot)</span>
                                    <p class="text-[11px] text-slate-500 truncate max-w-xs mt-0.5">
                                        {{ $tx->items->first()?->component?->name }}
                                        (Total {{ number_format($tx->items->sum('quantity'), 0) }} {{ $tx->items->first()?->component?->uom }})
                                    </p>
                                @else
                                    <span class="font-bold text-slate-800">{{ $tx->items->count() }} Komponen</span>
                                    <p class="text-[11px] text-slate-500 truncate max-w-xs mt-0.5">
                                        {{ $tx->items->first()?->component?->name }} 
                                        ({{ number_format($tx->items->first()?->quantity ?? 0, 0) }} {{ $tx->items->first()?->component?->uom }})
                                        @if ($tx->items->count() > 1)
                                            <span class="text-amber-600 font-bold">+{{ $tx->items->count() - 1 }} lainnya</span>
                                        @endif
                                    </p>
                                @endif
                            </td>

                            <!-- User -->
                            <td class="py-4 px-4">
                                <span class="font-semibold text-slate-800 block">{{ $tx->user?->name ?? 'User Dihapus' }}</span>
                                <span class="text-[10px] text-teal-700 font-medium">{{ $tx->user?->role_badge ?? '-' }}</span>
                            </td>

                            <!-- Actions -->
                            <td class="py-4 px-4 text-right whitespace-nowrap">
                                <a href="{{ route('transactions.show', $tx) }}" class="px-3 py-1.5 bg-slate-100 hover:bg-teal-50 hover:text-teal-700 text-slate-700 font-bold text-xs rounded-xl transition inline-flex items-center">
                                    Detail Slip <i class="fa-solid fa-arrow-right ms-1.5 text-[10px]"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="bg-white rounded-2xl shadow-sm p-0">
                                <x-empty-state
                                    icon="fa-solid fa-right-left"
                                    title="Belum ada catatan transaksi"
                                    description="Tidak ditemukan transaksi yang sesuai dengan filter pencarian Anda."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-pagination-bar :paginator="$transactions" position="bottom" />
        </div>
        @endfragment
        </div>

        <!-- Sticky Floating Action Bar for Bulk Slip Print (Hemat Kertas @2 Slip / HVS) -->
        <div x-show="selectedIds.length > 0" 
             x-cloak
             x-transition:enter="transition ease-out duration-300 transform"
             x-transition:enter-start="translate-y-full opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             x-transition:leave="transition ease-in duration-200 transform"
             x-transition:leave-start="translate-y-0 opacity-100"
             x-transition:leave-end="translate-y-full opacity-0"
             class="fixed bottom-6 left-1/2 -translate-x-1/2 z-40 bg-[#0a2342] text-white px-5 py-3 rounded-2xl shadow-2xl border border-white/10 flex flex-wrap items-center justify-between gap-4 max-w-xl w-[92%] sm:w-auto">
            <div class="flex items-center space-x-3">
                <span class="w-8 h-8 rounded-full bg-teal-500/20 text-teal-300 flex items-center justify-center font-bold text-xs">
                    <span x-text="selectedIds.length"></span>
                </span>
                <div>
                    <p class="font-bold text-xs text-white leading-tight">
                        <span x-text="selectedIds.length"></span> Transaksi Terpilih
                    </p>
                    <p class="text-[10px] text-teal-300 font-medium">Hemat kertas &bull; Otomatis 2 slip / lembar A4</p>
                </div>
            </div>

            <div class="flex items-center space-x-2">
                <button type="button" @click="selectedIds = []" class="px-3 py-1.5 bg-white/10 hover:bg-white/20 text-slate-200 text-xs font-semibold rounded-xl transition cursor-pointer">
                    Batal
                </button>
                <form method="POST" action="{{ route('transactions.bulk-print') }}" target="_blank">
                    @csrf
                    <template x-for="id in selectedIds" :key="id">
                        <input type="hidden" name="ids[]" :value="id">
                    </template>
                    <button type="submit" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold rounded-xl shadow-sm transition flex items-center space-x-1.5 cursor-pointer">
                        <i class="fa-solid fa-print"></i>
                        <span>Cetak Slip Terpilih</span>
                    </button>
                </form>
            </div>
        </div>

    </div>

    @include('transactions.partials.export_modal')
</x-app-layout>
