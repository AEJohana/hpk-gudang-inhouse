<div x-data="locationMasterManager({
    nextRackNumber: {{ (int) ($nextRackNumber ?? 1) }},
    nextFloorNumber: {{ (int) ($nextFloorNumber ?? 1) }},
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

    <div class="w-full">
        <!-- Locations Table & Management Controls -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5 sm:p-6 space-y-4">

            <!-- Header Bar + Tambah Rak CTA -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-slate-900 text-base">Daftar Master Rak &amp; Floor Penyimpanan</h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Semua perubahan rak &amp; floor di sini otomatis menjadi pilihan di Master Komponen &amp; Transaksi.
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
                <div class="relative flex-1 min-w-[200px]">
                    <i class="fa-solid fa-magnifying-glass text-xs text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                    <input type="text"
                           name="q"
                           value="{{ request('q') }}"
                           placeholder="Cari kode lokasi (R1, R5, Floor 1)..."
                           class="w-full pl-8 pr-3 py-2 text-xs border border-slate-300 rounded-xl bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
                </div>
                <select name="storage_type"
                        onchange="this.form.submit()"
                        class="px-3 py-2 text-xs border border-slate-300 rounded-xl bg-white font-semibold text-slate-700 focus:ring-2 focus:ring-blue-500 focus:outline-none">
                    <option value="">Semua Jenis</option>
                    <option value="rack" {{ request('storage_type') === 'rack' ? 'selected' : '' }}>Rak</option>
                    <option value="floor" {{ request('storage_type') === 'floor' ? 'selected' : '' }}>Floor</option>
                    <option value="holding" {{ request('storage_type') === 'holding' ? 'selected' : '' }}>Penampungan (HOLDING)</option>
                </select>
                <button type="submit" class="px-3.5 py-2 bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl transition cursor-pointer">
                    Cari
                </button>
                @if(request()->hasAny(['q', 'storage_type']))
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
                            <th class="px-4 py-3.5">Kode &amp; Nama Lokasi</th>
                            <th class="px-4 py-3.5">Jenis</th>
                            <th class="px-4 py-3.5">Lantai &amp; Slot</th>
                            <th class="px-4 py-3.5">Isi Terdaftar</th>
                            <th class="px-4 py-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                        @forelse($locations as $loc)
                            @php
                                $isHolding = strtoupper((string) $loc->rack_code) === 'HOLDING';
                                $isFloor = !$isHolding && $loc->is_pallet;
                                $rawRackCode = (string) $loc->clean_rack_code;
                                $isSeq = (bool) preg_match('/^(?:R|Floor\s*|PLT)(\d+)$/i', $rawRackCode, $numMatch);
                                $editPayload = [
                                    'id' => $loc->id,
                                    'storage_type' => $isFloor ? 'floor' : 'rack',
                                    'rack_number_seq' => $isSeq ? (int) $numMatch[1] : 1,
                                    'total_levels' => max(1, (int) ($loc->total_levels ?: 1)),
                                    'slots_per_level' => max(1, (int) ($loc->slots_per_level ?: 1)),
                                    'description' => (string) ($loc->description ?? ''),
                                    'is_holding' => $isHolding,
                                ];
                            @endphp
                            <tr class="hover:bg-slate-50/80 transition {{ $isHolding ? 'bg-amber-50/40' : '' }}">
                                <!-- Kode & Nama Lokasi -->
                                <td class="px-4 py-3.5">
                                    <div class="flex items-center gap-2.5">
                                        <a href="{{ route($routePrefix . '.show', $loc) }}"
                                           class="font-mono font-black px-2.5 py-1 rounded-lg border text-xs transition {{ $isHolding ? 'bg-amber-100 text-amber-900 border-amber-300' : 'bg-slate-100 text-slate-900 border-slate-300 hover:bg-slate-200' }}">
                                            {{ $isHolding ? 'HOLDING' : $loc->full_rack_code }}
                                        </a>
                                        <a href="{{ route($routePrefix . '.show', $loc) }}" class="font-bold text-slate-900 hover:text-blue-700">
                                            {{ $loc->rack_number ?: $loc->display_rack_name }}
                                        </a>
                                    </div>
                                </td>

                                <!-- Jenis -->
                                <td class="px-4 py-3.5">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $isHolding ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-slate-50 text-slate-700 border-slate-200' }}">
                                        {{ $isHolding ? 'Penampungan Sistem' : ($isFloor ? 'Floor' : 'Rak') }}
                                    </span>
                                </td>

                                <!-- Lantai & Slot -->
                                <td class="px-4 py-3.5">
                                    @if($isHolding)
                                        <span class="text-[11px] text-slate-500">Transit Sementara</span>
                                    @elseif($isFloor)
                                        <span class="text-[11px] text-slate-600 font-semibold">Area Lantai (Tanpa Lantai/Slot)</span>
                                    @else
                                        <div class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-700">
                                            <span class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200">
                                                {{ max(1, (int) ($loc->total_levels ?? 1)) }} Lantai (L1–L{{ max(1, (int) ($loc->total_levels ?? 1)) }})
                                            </span>
                                            <span class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200">
                                                {{ max(1, (int) ($loc->slots_per_level ?? 1)) }} Slot
                                            </span>
                                        </div>
                                    @endif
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

    <!-- MODAL TAMBAH / EDIT LOKASI RAK (SIMPLE & NETRAL) -->
    <div x-show="modalOpen"
         style="display: none;"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs"
         :class="{ 'pointer-events-none': !modalOpen }">
        <div @click.away="closeModal()"
             class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between sticky top-0 z-10">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-[#0a2342] text-amber-400 flex items-center justify-center">
                        <i class="fa-solid fa-boxes-stacked"></i>
                    </div>
                    <div>
                        <h4 class="font-extrabold text-sm text-slate-900" x-text="isEditing ? 'Edit Konfigurasi Lokasi' : 'Tambah Lokasi / Rak Baru'"></h4>
                        <p class="text-[11px] text-slate-500">Atur jenis penyimpanan dan nomor urut lokasi.</p>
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
                    <div class="space-y-3">
                        <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-900 font-medium">
                            Area <b>HOLDING</b> adalah lokasi sistem otomatis untuk barang yang belum ditempatkan ke rak fisik. Hanya catatan deskripsinya yang dapat diubah.
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">Catatan Sistem HOLDING</label>
                            <input type="text" name="description" x-model="form.description"
                                   class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl">
                        </div>
                    </div>
                </template>

                <div class="space-y-4" x-show="!form.is_holding">
                    <!-- Jenis Penyimpanan: hanya Rak dan Floor -->
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">Jenis Penyimpanan</label>
                        <select name="storage_type" x-model="form.storage_type" @change="onStorageTypeChange()"
                                class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-slate-400 focus:outline-none">
                            <option value="rack">Rak</option>
                            <option value="floor">Floor</option>
                        </select>
                    </div>

                    <!-- Identitas Rak / Floor (Netral tanpa warna-warni) -->
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wider"
                                  x-text="form.storage_type === 'floor' ? 'Nomor Floor' : 'Nomor Rak'"></span>
                            <span class="text-[11px] font-mono font-bold text-slate-600" x-text="'Kode: ' + computedRackCode()"></span>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="stepValue('rack_number_seq', -1)"
                                    class="w-10 h-9 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold text-base cursor-pointer">-</button>
                            <div class="flex-1 relative">
                                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-mono font-bold text-slate-500"
                                      x-text="form.storage_type === 'floor' ? 'Floor' : 'R'"></span>
                                <input type="number" name="rack_number_seq" x-model.number="form.rack_number_seq" min="1" step="1" required
                                       class="w-full pl-14 pr-3 py-2 text-center font-mono font-bold text-sm border border-slate-300 rounded-xl bg-white text-slate-900 focus:ring-2 focus:ring-slate-400 focus:outline-none">
                            </div>
                            <button type="button" @click="stepValue('rack_number_seq', 1)"
                                    class="w-10 h-9 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold text-base cursor-pointer">+</button>
                        </div>
                    </div>

                    <!-- Jumlah Lantai & Slot per Lantai (Hanya tampil jika Jenis = Rak) -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3" x-show="form.storage_type === 'rack'">
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                            <span class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-2">Jumlah Lantai (L)</span>
                            <div class="flex items-center gap-2">
                                <button type="button" @click="stepValue('total_levels', -1)"
                                        class="w-9 h-9 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold cursor-pointer">-</button>
                                <input type="number" name="total_levels" x-model.number="form.total_levels" min="1" step="1" :required="form.storage_type === 'rack'"
                                       class="w-full py-2 text-center font-mono font-bold text-sm border border-slate-300 rounded-xl bg-white text-slate-900 focus:ring-2 focus:ring-slate-400 focus:outline-none">
                                <button type="button" @click="stepValue('total_levels', 1)"
                                        class="w-9 h-9 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold cursor-pointer">+</button>
                            </div>
                            <p class="text-[10px] text-slate-500 mt-1.5 font-medium" x-text="'Rentang: L1 s/d L' + (form.total_levels || 1)"></p>
                        </div>

                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                            <span class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-2">Slot per Lantai</span>
                            <div class="flex items-center gap-2">
                                <button type="button" @click="stepValue('slots_per_level', -1)"
                                        class="w-9 h-9 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold cursor-pointer">-</button>
                                <input type="number" name="slots_per_level" x-model.number="form.slots_per_level" min="1" step="1" :required="form.storage_type === 'rack'"
                                       class="w-full py-2 text-center font-mono font-bold text-sm border border-slate-300 rounded-xl bg-white text-slate-900 focus:ring-2 focus:ring-slate-400 focus:outline-none">
                                <button type="button" @click="stepValue('slots_per_level', 1)"
                                        class="w-9 h-9 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold cursor-pointer">+</button>
                            </div>
                            <p class="text-[10px] text-slate-500 mt-1.5 font-medium" x-text="'Slot: 01 s/d ' + String(form.slots_per_level || 1).padStart(2, '0')"></p>
                        </div>
                    </div>

                    <!-- Live Preview Kode Lokasi -->
                    <div class="p-3 rounded-xl bg-slate-100 border border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span class="text-slate-600 font-semibold">Format Lokasi Terbentuk:</span>
                        <span class="font-mono font-black text-slate-900" x-text="previewFormat()"></span>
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
            nextRackNumber: config.nextRackNumber || 1,
            nextFloorNumber: config.nextFloorNumber || 1,
            storeUrl: config.storeUrl,
            baseUrl: config.baseUrl,
            modalOpen: false,
            isEditing: false,
            formAction: config.storeUrl,
            form: {
                id: null,
                storage_type: 'rack',
                rack_number_seq: 1,
                total_levels: 4,
                slots_per_level: 10,
                description: '',
                is_holding: false,
            },

            openCreateModal() {
                this.isEditing = false;
                this.formAction = this.storeUrl;
                this.form = {
                    id: null,
                    storage_type: 'rack',
                    rack_number_seq: this.nextRackNumber,
                    total_levels: 4,
                    slots_per_level: 10,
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
                    storage_type: payload.storage_type || 'rack',
                    rack_number_seq: Number(payload.rack_number_seq || 1),
                    total_levels: Number(payload.total_levels || 1),
                    slots_per_level: Number(payload.slots_per_level || 1),
                    description: payload.description || '',
                    is_holding: Boolean(payload.is_holding),
                };
                this.modalOpen = true;
            },

            closeModal() {
                this.modalOpen = false;
            },

            onStorageTypeChange() {
                if (!this.isEditing) {
                    this.form.rack_number_seq = this.form.storage_type === 'floor'
                        ? this.nextFloorNumber
                        : this.nextRackNumber;
                }
            },

            computedRackCode() {
                const seq = Math.max(1, Number(this.form.rack_number_seq || 1));
                return this.form.storage_type === 'floor' ? ('Floor ' + seq) : ('R' + seq);
            },

            previewFormat() {
                const code = this.computedRackCode();
                if (this.form.storage_type === 'floor') {
                    return code;
                }
                const maxL = Math.max(1, Number(this.form.total_levels || 1));
                const maxS = String(Math.max(1, Number(this.form.slots_per_level || 1))).padStart(2, '0');
                return `${code}-L1-01 s/d ${code}-L${maxL}-${maxS}`;
            },

            stepValue(field, delta) {
                const current = Number(this.form[field] || 1);
                this.form[field] = Math.max(1, current + delta);
            },
        };
    }
</script>
