<div x-data="locationMasterManager({
    zones: {{ Js::from($zonesFlat) }},
    nextRackNumber: {{ (int) ($nextRackNumber ?? 1) }},
    storeUrl: '{{ route($routePrefix . '.store') }}',
    baseUrl: '{{ url($isAdminRoute ? '/admin/locations-master' : '/locations-master') }}'
})">

    @if ($errors->any())
        <div class="mb-5 p-4 bg-rose-50 border border-rose-200 rounded-2xl text-xs text-rose-800 space-y-1">
            <div class="font-extrabold flex items-center gap-1.5">
                <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
                <span>Periksa kembali isian lokasi rak:</span>
            </div>
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
        <!-- Left Column: Warehouse & Zone Selector -->
        <div class="lg:col-span-1 space-y-4">
            <div class="bg-[#0a2342] text-white rounded-2xl border border-slate-700/80 shadow-md p-5">
                <div class="flex items-center justify-between pb-3 border-b border-white/10 mb-4">
                    <div class="flex items-center space-x-2">
                        <i class="fa-solid fa-warehouse text-amber-400 text-sm"></i>
                        <span class="font-extrabold text-xs uppercase tracking-wider text-slate-200">Gedung &amp; Area</span>
                    </div>
                    <span class="text-[10px] bg-amber-400/20 text-amber-300 px-2 py-0.5 rounded-full font-bold">
                        {{ $warehouses->count() }} Gedung
                    </span>
                </div>

                <a href="{{ route($routePrefix . '.index') }}"
                   class="flex items-center justify-between px-3 py-2 mb-3 rounded-xl text-xs font-bold transition {{ !request('warehouse_id') && !request('zone_id') ? 'bg-amber-400 text-slate-950 shadow-xs' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                    <span>Semua Gedung &amp; Zona</span>
                    <span class="text-[10px] font-mono px-1.5 py-0.5 rounded-full {{ !request('warehouse_id') && !request('zone_id') ? 'bg-slate-950/20 text-slate-950' : 'bg-white/10 text-slate-300' }}">
                        {{ \App\Models\Location::count() }}
                    </span>
                </a>

                @foreach($warehouses as $wh)
                    <div class="mb-4 last:mb-0 pt-3 border-t border-white/10">
                        <a href="{{ route($routePrefix . '.index', ['warehouse_id' => $wh->id]) }}"
                           class="block font-black text-xs text-white hover:text-amber-300 transition mb-1">
                            {{ $wh->name }}
                        </a>
                        <p class="text-[10px] text-slate-300 leading-relaxed mb-2.5">{{ $wh->description }}</p>

                        <div class="space-y-1">
                            @foreach($wh->zones as $z)
                                @php
                                    $zoneLetter = $z->code;
                                    $zoneColor = match($zoneLetter) {
                                        '1' => 'text-sky-300',
                                        '2' => 'text-emerald-300',
                                        'A' => 'text-amber-400',
                                        'B' => 'text-blue-400',
                                        'C' => 'text-teal-400',
                                        'D' => 'text-rose-400',
                                        'E' => 'text-purple-400',
                                        'F' => 'text-orange-400',
                                        default => 'text-slate-300',
                                    };
                                    $isSelected = (int) request('zone_id') === (int) $z->id;
                                @endphp
                                <a href="{{ route($routePrefix . '.index', ['warehouse_id' => $wh->id, 'zone_id' => $z->id]) }}"
                                   class="flex items-center justify-between px-2.5 py-1.5 rounded-xl text-xs transition {{ $isSelected ? 'bg-white/20 text-amber-300 font-black border border-white/20' : 'text-slate-300 hover:bg-white/10 hover:text-white font-medium' }}">
                                    <div class="flex items-center space-x-2 min-w-0">
                                        <span class="w-5 h-5 rounded-md bg-white/10 flex items-center justify-center font-bold text-[10px] shrink-0 {{ $zoneColor }}">
                                            {{ $zoneLetter }}
                                        </span>
                                        <span class="truncate">{{ $z->name }}</span>
                                    </div>
                                    <span class="text-[10px] font-mono bg-white/10 px-2 py-0.5 rounded-full text-slate-300 shrink-0">
                                        {{ $z->computed_locations_count ?? 0 }}
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <!-- Right Column: Locations Table & Management Controls -->
        <div class="lg:col-span-3">
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5 sm:p-6 space-y-4">

                <!-- Header Bar + Tambah Rak CTA -->
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 border-b border-slate-100">
                    <div>
                        <h3 class="font-extrabold text-slate-900 text-base">Daftar Master Rak &amp; Titik Penyimpanan</h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Semua perubahan rak di sini otomatis menjadi pilihan di Master Komponen &amp; Transaksi.
                        </p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="text-xs font-bold text-slate-600 bg-slate-100 px-3 py-1.5 rounded-xl">
                            {{ $locations->total() }} Lokasi
                        </span>
                        @can('lokasi-rak.create')
                            <button type="button"
                                    @click="openCreateModal()"
                                    class="px-4 py-2 bg-[#0a2342] hover:bg-slate-800 text-white text-xs font-bold rounded-xl shadow-xs transition inline-flex items-center gap-1.5 cursor-pointer">
                                <i class="fa-solid fa-plus text-[11px] text-amber-400"></i>
                                <span>Tambah Lokasi / Rak</span>
                            </button>
                        @endcan
                    </div>
                </div>

                <!-- Search & Storage Type Filter Bar -->
                <form method="GET" action="{{ route($routePrefix . '.index') }}" class="flex flex-wrap items-center gap-2.5">
                    @if(request('warehouse_id'))
                        <input type="hidden" name="warehouse_id" value="{{ request('warehouse_id') }}">
                    @endif
                    @if(request('zone_id'))
                        <input type="hidden" name="zone_id" value="{{ request('zone_id') }}">
                    @endif
                    <div class="relative flex-1 min-w-[200px]">
                        <i class="fa-solid fa-magnifying-glass text-xs text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                        <input type="text"
                               name="q"
                               value="{{ request('q') }}"
                               placeholder="Cari kode rak (R5, BOX-BIRU), area, atau deskripsi..."
                               class="w-full pl-8 pr-3 py-2 text-xs border border-slate-300 rounded-xl bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
                    </div>
                    <select name="storage_type"
                            onchange="this.form.submit()"
                            class="px-3 py-2 text-xs border border-slate-300 rounded-xl bg-white font-semibold text-slate-700 focus:ring-2 focus:ring-blue-500 focus:outline-none">
                        <option value="">Semua Jenis</option>
                        <option value="rack" {{ request('storage_type') === 'rack' ? 'selected' : '' }}>Rak Bertingkat</option>
                        <option value="pallet" {{ request('storage_type') === 'pallet' ? 'selected' : '' }}>Pallet Lantai</option>
                        <option value="holding" {{ request('storage_type') === 'holding' ? 'selected' : '' }}>Penampungan (HOLDING)</option>
                    </select>
                    <button type="submit" class="px-3.5 py-2 bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl transition cursor-pointer">
                        Cari
                    </button>
                    @if(request()->hasAny(['q', 'storage_type', 'warehouse_id', 'zone_id']))
                        <a href="{{ route($routePrefix . '.index') }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition">
                            Reset
                        </a>
                    @endif
                </form>

                <x-pagination-bar :paginator="$locations" position="top" wrapper-class="p-3 sm:px-4 sm:py-3 bg-slate-50/80 rounded-xl border border-slate-200/80" />

                <div class="overflow-x-auto rounded-xl border border-slate-200/80 shadow-xs">
                    <table class="w-full text-left text-xs whitespace-nowrap">
                        <thead class="bg-slate-50 uppercase tracking-wider text-slate-600 font-extrabold border-b border-slate-200">
                            <tr>
                                <th class="px-4 py-3.5">Kode &amp; Nama Rak</th>
                                <th class="px-4 py-3.5">Gedung &amp; Area</th>
                                <th class="px-4 py-3.5">Lantai &amp; Slot</th>
                                <th class="px-4 py-3.5">Isi Terdaftar</th>
                                <th class="px-4 py-3.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                            @forelse($locations as $loc)
                                @php
                                    $isHolding = strtoupper((string) $loc->rack_code) === 'HOLDING';
                                    $zoneBadge = match($loc->zone_code) {
                                        '1' => 'bg-sky-100 text-sky-800 border-sky-200',
                                        '2' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                        'A' => 'bg-amber-100 text-amber-800 border-amber-300',
                                        'B' => 'bg-blue-100 text-blue-800 border-blue-300',
                                        'C' => 'bg-teal-100 text-teal-800 border-teal-300',
                                        'D' => 'bg-rose-100 text-rose-800 border-rose-300',
                                        'E' => 'bg-purple-100 text-purple-800 border-purple-300',
                                        'F' => 'bg-orange-100 text-orange-800 border-orange-300',
                                        default => 'bg-slate-100 text-slate-800 border-slate-300',
                                    };

                                    $rawRackCode = (string) $loc->clean_rack_code;
                                    $isNumericRack = (bool) preg_match('/^(?:R|PLT)(\d+)$/i', $rawRackCode, $numMatch);
                                    $editPayload = [
                                        'id' => $loc->id,
                                        'warehouse_id' => $loc->warehouse_id,
                                        'zone_id' => $loc->zone_id,
                                        'storage_type' => $loc->storage_type ?: ($loc->is_pallet ? 'pallet' : 'rack'),
                                        'mode' => $isNumericRack ? 'numbered' : 'custom',
                                        'rack_number_seq' => $isNumericRack ? (int) $numMatch[1] : 1,
                                        'custom_rack_code' => $rawRackCode,
                                        'custom_rack_name' => $loc->rack_number ?: $rawRackCode,
                                        'total_levels' => max(1, (int) ($loc->total_levels ?: 1)),
                                        'slots_per_level' => max(1, (int) ($loc->slots_per_level ?: 1)),
                                        'aisle' => (string) ($loc->aisle ?? ''),
                                        'description' => (string) ($loc->description ?? ''),
                                        'is_holding' => $isHolding,
                                    ];
                                @endphp
                                <tr class="hover:bg-slate-50/80 transition {{ $isHolding ? 'bg-amber-50/40' : '' }}">
                                    <!-- Kode & Nama Rak -->
                                    <td class="px-4 py-3.5">
                                        <div class="flex items-center gap-2">
                                            <a href="{{ route($routePrefix . '.show', $loc) }}"
                                               class="font-mono font-black px-2.5 py-1 rounded-lg border text-xs transition {{ $isHolding ? 'bg-amber-100 text-amber-900 border-amber-300' : 'bg-blue-50 text-blue-900 border-blue-200 hover:bg-blue-100' }}">
                                                {{ $isHolding ? 'HOLDING' : $loc->full_rack_code }}
                                            </a>
                                            <div>
                                                <a href="{{ route($routePrefix . '.show', $loc) }}" class="font-bold text-slate-900 hover:text-blue-700 block">
                                                    {{ $loc->rack_number ?: $loc->display_rack_name }}
                                                </a>
                                                <span class="text-[10px] text-slate-400">
                                                    {{ $isHolding ? 'Area Penampungan Sistem' : ($loc->is_pallet ? 'Pallet Lantai' : 'Rak Bertingkat') }}
                                                    @if($loc->aisle) &bull; {{ $loc->aisle }} @endif
                                                </span>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Gedung & Area -->
                                    <td class="px-4 py-3.5">
                                        <div class="text-[11px] font-bold text-slate-800">{{ $loc->warehouse?->name ?? 'Gedung 1' }}</div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border mt-0.5 {{ $zoneBadge }}">
                                            Area {{ $loc->zone_code }} &bull; {{ $loc->zone_name }}
                                        </span>
                                    </td>

                                    <!-- Lantai & Slot (Badge Pembeda) -->
                                    <td class="px-4 py-3.5">
                                        <div class="flex items-center gap-1.5">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-indigo-50 text-indigo-800 border border-indigo-200">
                                                {{ max(1, (int) ($loc->total_levels ?? 1)) }} Lantai (L1–L{{ max(1, (int) ($loc->total_levels ?? 1)) }})
                                            </span>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                                {{ max(1, (int) ($loc->slots_per_level ?? 1)) }} Slot
                                            </span>
                                        </div>
                                        <div class="text-[10px] text-slate-400 mt-0.5 max-w-[220px] truncate" title="{{ $loc->description }}">
                                            {{ $loc->description ?: '-' }}
                                        </div>
                                    </td>

                                    <!-- Isi Terdaftar -->
                                    <td class="px-4 py-3.5">
                                        <div class="font-bold text-slate-900">{{ (int) ($loc->stock_balances_count ?? 0) }} Posisi Stok</div>
                                        <div class="text-[11px] text-slate-500">
                                            {{ number_format((float) ($loc->total_stored_qty ?? 0), 0) }} pcs &bull; {{ (int) ($loc->components_count ?? 0) }} part default
                                        </div>
                                    </td>

                                    <!-- Aksi -->
                                    <td class="px-4 py-3.5 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <a href="{{ route($routePrefix . '.show', $loc) }}"
                                               class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1"
                                               title="Lihat daftar semua komponen dan stok di rak ini">
                                                <i class="fa-solid fa-eye text-[10px] text-blue-600"></i>
                                                <span>Lihat Isi</span>
                                            </a>

                                            @can('lokasi-rak.edit')
                                                <button type="button"
                                                        @click="openEditModal({{ Js::from($editPayload) }})"
                                                        class="px-2.5 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1 cursor-pointer"
                                                        title="Ubah konfigurasi rak, lantai & slot">
                                                    <i class="fa-solid fa-pen text-[10px]"></i>
                                                    <span>Edit</span>
                                                </button>
                                            @endcan

                                            @can('lokasi-rak.delete')
                                                @if(!$isHolding)
                                                    @php
                                                        $deleteConfirmPayload = [
                                                            'title' => 'Hapus Lokasi Rak?',
                                                            'message' => 'Anda yakin ingin menghapus ' . $loc->full_rack_code . ' (' . ($loc->rack_number ?: $loc->display_rack_name) . ')? Sistem otomatis menolak bila rak masih dipakai oleh komponen, stok, atau histori transaksi.',
                                                            'confirmText' => 'Ya, Hapus Rak',
                                                            'cancelText' => 'Batal',
                                                            'type' => 'danger',
                                                            'icon' => 'fa-solid fa-trash-can',
                                                            'actionUrl' => route($routePrefix . '.destroy', $loc),
                                                            'method' => 'DELETE',
                                                        ];
                                                    @endphp
                                                    <button type="button"
                                                            @click="$dispatch('open-confirm-modal', {{ Js::from($deleteConfirmPayload) }})"
                                                            class="px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1 cursor-pointer"
                                                            title="Hapus rak kosong">
                                                        <i class="fa-solid fa-trash-can text-[10px]"></i>
                                                    </button>
                                                @endif
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-6 py-12 text-center text-slate-500">
                                        <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3 text-lg">
                                            <i class="fa-solid fa-boxes-stacked"></i>
                                        </div>
                                        <p class="font-bold text-sm text-slate-700">Tidak ada lokasi yang cocok dengan pencarian</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <x-pagination-bar :paginator="$locations" position="bottom" wrapper-class="p-3 sm:px-4 sm:py-3 bg-slate-50/80 rounded-xl border border-slate-200/80" />
            </div>
        </div>
    </div>

    <!-- MODAL TAMBAH / EDIT LOKASI RAK (KONTROL NAIK-TURUN TANPA BATAS & PEMBEDA VISUAL) -->
    <div x-show="modalOpen"
         style="display: none;"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs"
         :class="{ 'pointer-events-none': !modalOpen }">
        <div @click.away="closeModal()"
             class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-xl max-h-[90vh] overflow-y-auto">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between sticky top-0 z-10">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-[#0a2342] text-amber-400 flex items-center justify-center">
                        <i class="fa-solid fa-boxes-stacked"></i>
                    </div>
                    <div>
                        <h4 class="font-extrabold text-sm text-slate-900" x-text="isEditing ? 'Edit Konfigurasi Lokasi Rak' : 'Tambah Lokasi / Rak Baru'"></h4>
                        <p class="text-[11px] text-slate-500">Nomor Rak, Lantai &amp; Slot bebas diatur naik-turun sesuai fisik gudang.</p>
                    </div>
                </div>
                <button type="button" @click="closeModal()" class="text-slate-400 hover:text-slate-700 p-1.5 rounded-lg cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form method="POST" :action="formAction" class="p-6 space-y-4">
                @csrf
                <template x-if="isEditing">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <template x-if="form.is_holding">
                    <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-900 font-medium">
                        Area <b>HOLDING</b> adalah lokasi sistem otomatis untuk barang yang belum ditempatkan ke rak fisik. Hanya catatan deskripsinya yang dapat diubah.
                    </div>
                </template>

                <!-- Gedung & Zona -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3" x-show="!form.is_holding">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">Gedung <span class="text-rose-500">*</span></label>
                        <select name="warehouse_id" x-model="form.warehouse_id" @change="onWarehouseChange()" required
                                class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none">
                            @foreach($warehouses as $wh)
                                <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">Area / Zona <span class="text-rose-500">*</span></label>
                        <select name="zone_id" x-model="form.zone_id" required
                                class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none">
                            <template x-for="z in filteredZones()" :key="z.id">
                                <option :value="z.id" x-text="'Area ' + z.code + ' — ' + z.name"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <!-- Jenis Lokasi & Format Nama -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3" x-show="!form.is_holding">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">Jenis Penyimpanan</label>
                        <select name="storage_type" x-model="form.storage_type"
                                class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none">
                            <option value="rack">Rak Bertingkat (R)</option>
                            <option value="pallet">Pallet Lantai (PLT)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">Mode Penamaan Kode</label>
                        <select name="mode" x-model="form.mode"
                                class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none">
                            <option value="numbered">Nomor Urut Naik-Turun (R1, R2, R11...)</option>
                            <option value="custom">Kode Khusus / Box (Contoh: BOX-BIRU)</option>
                        </select>
                    </div>
                </div>

                <!-- KONTROL NAIK-TURUN BERWARNA PEMBEDA: RAK (BIRU), LANTAI (UNGU), SLOT (HIJAU) -->
                <div class="space-y-3" x-show="!form.is_holding">
                    <!-- 1. Nomor Rak / Kode Khusus (Tema Biru) -->
                    <div class="p-3.5 rounded-xl bg-blue-50/70 border border-blue-200">
                        <div class="flex items-center justify-between mb-2">
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-blue-600 text-white text-[10px] font-black uppercase tracking-wider">
                                <i class="fa-solid fa-layer-group"></i> 1. Identitas Rak
                            </span>
                            <span class="text-[11px] font-bold text-blue-900" x-text="form.mode === 'numbered' ? 'Kode: ' + computedRackCode() : 'Kode & Nama Bebas'"></span>
                        </div>

                        <template x-if="form.mode === 'numbered'">
                            <div class="flex items-center gap-2">
                                <button type="button" @click="stepValue('rack_number_seq', -1)"
                                        class="w-10 h-9 rounded-xl bg-white hover:bg-blue-100 text-blue-800 border border-blue-300 font-black text-base cursor-pointer">-</button>
                                <div class="flex-1 relative">
                                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-mono font-black text-blue-700"
                                          x-text="form.storage_type === 'pallet' ? 'PLT' : 'R'"></span>
                                    <input type="number" name="rack_number_seq" x-model.number="form.rack_number_seq" min="1" step="1"
                                           class="w-full pl-10 pr-3 py-2 text-center font-mono font-black text-sm border border-blue-300 rounded-xl bg-white text-slate-900 focus:ring-2 focus:ring-blue-500">
                                </div>
                                <button type="button" @click="stepValue('rack_number_seq', 1)"
                                        class="w-10 h-9 rounded-xl bg-white hover:bg-blue-100 text-blue-800 border border-blue-300 font-black text-base cursor-pointer">+</button>
                            </div>
                        </template>

                        <template x-if="form.mode === 'custom'">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <input type="text" name="custom_rack_code" x-model="form.custom_rack_code" placeholder="Kode (cth: BOX-BIRU)"
                                       class="w-full px-3 py-2 text-xs font-mono font-bold uppercase border border-blue-300 rounded-xl bg-white">
                                <input type="text" name="custom_rack_name" x-model="form.custom_rack_name" placeholder="Nama Tampil (cth: Box Biru)"
                                       class="w-full px-3 py-2 text-xs font-bold border border-blue-300 rounded-xl bg-white">
                            </div>
                        </template>
                    </div>

                    <!-- 2. Jumlah Lantai (Ungu) & 3. Jumlah Slot per Lantai (Hijau) -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="p-3.5 rounded-xl bg-indigo-50/70 border border-indigo-200">
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-indigo-600 text-white text-[10px] font-black uppercase tracking-wider mb-2">
                                <i class="fa-solid fa-stairs"></i> 2. Jumlah Lantai (L)
                            </span>
                            <div class="flex items-center gap-2">
                                <button type="button" @click="stepValue('total_levels', -1)"
                                        class="w-9 h-9 rounded-xl bg-white hover:bg-indigo-100 text-indigo-800 border border-indigo-300 font-black cursor-pointer">-</button>
                                <input type="number" name="total_levels" x-model.number="form.total_levels" min="1" step="1" required
                                       class="w-full py-2 text-center font-mono font-black text-sm border border-indigo-300 rounded-xl bg-white text-indigo-950 focus:ring-2 focus:ring-indigo-500">
                                <button type="button" @click="stepValue('total_levels', 1)"
                                        class="w-9 h-9 rounded-xl bg-white hover:bg-indigo-100 text-indigo-800 border border-indigo-300 font-black cursor-pointer">+</button>
                            </div>
                            <p class="text-[10px] text-indigo-700 mt-1.5 font-semibold" x-text="'Rentang: L1 s/d L' + (form.total_levels || 1)"></p>
                        </div>

                        <div class="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200">
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-emerald-600 text-white text-[10px] font-black uppercase tracking-wider mb-2">
                                <i class="fa-solid fa-grip"></i> 3. Slot per Lantai
                            </span>
                            <div class="flex items-center gap-2">
                                <button type="button" @click="stepValue('slots_per_level', -1)"
                                        class="w-9 h-9 rounded-xl bg-white hover:bg-emerald-100 text-emerald-800 border border-emerald-300 font-black cursor-pointer">-</button>
                                <input type="number" name="slots_per_level" x-model.number="form.slots_per_level" min="1" step="1" required
                                       class="w-full py-2 text-center font-mono font-black text-sm border border-emerald-300 rounded-xl bg-white text-emerald-950 focus:ring-2 focus:ring-emerald-500">
                                <button type="button" @click="stepValue('slots_per_level', 1)"
                                        class="w-9 h-9 rounded-xl bg-white hover:bg-emerald-100 text-emerald-800 border border-emerald-300 font-black cursor-pointer">+</button>
                            </div>
                            <p class="text-[10px] text-emerald-700 mt-1.5 font-semibold" x-text="'Slot: 01 s/d ' + String(form.slots_per_level || 1).padStart(2, '0')"></p>
                        </div>
                    </div>

                    <!-- Live Preview Kode Alamat Lengkap -->
                    <div class="p-3 rounded-xl bg-slate-900 text-white flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span class="text-slate-300 font-semibold">Contoh Format Alamat QR:</span>
                        <div class="flex items-center gap-1 font-mono font-black">
                            <span class="px-2 py-0.5 rounded bg-slate-700 text-slate-100" x-text="'Area ' + selectedZoneCode()"></span>
                            <span>-</span>
                            <span class="px-2 py-0.5 rounded bg-blue-600 text-white" x-text="computedRackCode()"></span>
                            <span>-</span>
                            <span class="px-2 py-0.5 rounded bg-indigo-600 text-white" x-text="'L1..L' + (form.total_levels || 1)"></span>
                            <span>-</span>
                            <span class="px-2 py-0.5 rounded bg-emerald-600 text-white" x-text="'01..' + String(form.slots_per_level || 1).padStart(2, '0')"></span>
                        </div>
                    </div>
                </div>

                <!-- Lorong & Deskripsi -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div x-show="!form.is_holding">
                        <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">Lorong / Aisle (Opsional)</label>
                        <input type="text" name="aisle" x-model="form.aisle" placeholder="Contoh: Lorong 2"
                               class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl">
                    </div>
                    <div :class="form.is_holding ? 'sm:col-span-2' : ''">
                        <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">Fungsi / Deskripsi Rak</label>
                        <input type="text" name="description" x-model="form.description" placeholder="Contoh: Rak Komponen Hidrolik & U-Bolt"
                               class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl">
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" @click="closeModal()" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 bg-[#0a2342] hover:bg-slate-800 text-white text-xs font-bold rounded-xl shadow-xs cursor-pointer">
                        <span x-text="isEditing ? 'Simpan Perubahan' : 'Tambahkan Lokasi'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function locationMasterManager(config) {
        return {
            zones: config.zones || [],
            nextRackNumber: config.nextRackNumber || 1,
            storeUrl: config.storeUrl,
            baseUrl: config.baseUrl,
            modalOpen: false,
            isEditing: false,
            formAction: config.storeUrl,
            form: {
                id: null,
                warehouse_id: '',
                zone_id: '',
                storage_type: 'rack',
                mode: 'numbered',
                rack_number_seq: 1,
                custom_rack_code: '',
                custom_rack_name: '',
                total_levels: 4,
                slots_per_level: 10,
                aisle: '',
                description: '',
                is_holding: false,
            },

            openCreateModal() {
                this.isEditing = false;
                this.formAction = this.storeUrl;
                const firstZone = this.zones[0] || null;
                this.form = {
                    id: null,
                    warehouse_id: firstZone ? String(firstZone.warehouse_id) : '',
                    zone_id: firstZone ? String(firstZone.id) : '',
                    storage_type: 'rack',
                    mode: 'numbered',
                    rack_number_seq: this.nextRackNumber,
                    custom_rack_code: '',
                    custom_rack_name: '',
                    total_levels: 4,
                    slots_per_level: 10,
                    aisle: '',
                    description: '',
                    is_holding: false,
                };
                this.modalOpen = true;
            },

            openEditModal(payload) {
                this.isEditing = true;
                this.formAction = `${this.baseUrl}/${payload.id}`;
                this.form = {
                    id: payload.id,
                    warehouse_id: String(payload.warehouse_id || ''),
                    zone_id: String(payload.zone_id || ''),
                    storage_type: payload.storage_type || 'rack',
                    mode: payload.mode || 'numbered',
                    rack_number_seq: Number(payload.rack_number_seq || 1),
                    custom_rack_code: payload.custom_rack_code || '',
                    custom_rack_name: payload.custom_rack_name || '',
                    total_levels: Number(payload.total_levels || 1),
                    slots_per_level: Number(payload.slots_per_level || 1),
                    aisle: payload.aisle || '',
                    description: payload.description || '',
                    is_holding: Boolean(payload.is_holding),
                };
                if (!this.form.zone_id) {
                    const list = this.filteredZones();
                    if (list.length > 0) this.form.zone_id = String(list[0].id);
                }
                this.modalOpen = true;
            },

            closeModal() {
                this.modalOpen = false;
            },

            filteredZones() {
                return this.zones.filter(z => String(z.warehouse_id) === String(this.form.warehouse_id));
            },

            onWarehouseChange() {
                const list = this.filteredZones();
                this.form.zone_id = list.length > 0 ? String(list[0].id) : '';
            },

            selectedZoneCode() {
                const z = this.zones.find(item => String(item.id) === String(this.form.zone_id));
                return z ? z.code : '1';
            },

            computedRackCode() {
                if (this.form.mode === 'custom') {
                    return (this.form.custom_rack_code || 'KUSTOM').toUpperCase();
                }
                const seq = Math.max(1, Number(this.form.rack_number_seq || 1));
                return (this.form.storage_type === 'pallet' ? 'PLT' : 'R') + seq;
            },

            stepValue(field, delta) {
                const current = Number(this.form[field] || 1);
                this.form[field] = Math.max(1, current + delta);
            },
        };
    }
</script>
