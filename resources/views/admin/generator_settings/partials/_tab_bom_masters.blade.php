{{-- TAB 2: MASTER KODE BoM (9 GRUP KAMUS RESMI EPC-FO-018 — SINGLE SOURCE OF TRUTH) --}}
<div x-show="activeTab === 'bom_master'"
     x-cloak
     x-data="{
         bomEditOpen: false,
         bomEdit: {
             id: null,
             group_key: 'karoseri',
             group_label: '',
             code_length: 2,
             parent_group: null,
             parent_label: null,
             code: '',
             code_locked: false,
             name: '',
             description: '',
             parent_code: '',
             sort_order: 10,
             is_active: true,
             updateUrl: ''
         },
         openBomEdit(item) {
             this.bomEdit = {
                 id: item.id,
                 group_key: item.group_key,
                 group_label: item.group_label,
                 code_length: item.code_length,
                 parent_group: item.parent_group,
                 parent_label: item.parent_label,
                 code: item.code || '',
                 code_locked: Boolean(item.code_locked),
                 name: item.name || '',
                 description: item.description || '',
                 parent_code: item.parent_code || '',
                 sort_order: item.sort_order ?? 10,
                 is_active: Boolean(item.is_active),
                 updateUrl: item.updateUrl
             };
             this.bomEditOpen = true;
         }
     }"
     class="space-y-6">

    {{-- Sub-navigasi 9 Grup Kamus Kode BoM --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 border-b border-slate-100">
            <div>
                <h3 class="font-extrabold text-slate-900 text-base flex items-center gap-2">
                    <i class="fa-solid fa-database text-violet-600"></i>
                    <span>Master Data Kamus Kode BoM Resmi PT Hydraxle Perkasa (9 Grup)</span>
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    Sumber tunggal (<em>Single Source of Truth</em>) berdasarkan dokumen <strong>EPC-FO-018 Rev 0.3</strong>. Grup bertanda <span class="px-1.5 py-0.2 rounded bg-emerald-100 text-emerald-800 font-bold text-[10px]">Dipakai Tahap 1</span> otomatis mengisi dropdown form Pengajuan Gudang.
                </p>
            </div>
            <span class="inline-flex items-center px-3 py-1 rounded-full text-[11px] font-bold bg-violet-50 text-violet-800 border border-violet-200 shrink-0">
                {{ $bomMastersActive }} Aktif / {{ $bomMastersTotal }} Total Kode
            </span>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2">
            @foreach ($bomGroupDefs as $gk => $gDef)
                <button type="button"
                        @click="switchBomGroup('{{ $gk }}')"
                        :class="activeBomGroup === '{{ $gk }}'
                            ? 'bg-violet-700 text-white border-violet-700 shadow-sm'
                            : 'bg-slate-50/80 text-slate-700 border-slate-200 hover:border-violet-300 hover:bg-violet-50/40'"
                        class="px-3 py-2.5 rounded-xl border text-left transition cursor-pointer flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5">
                            <i class="fa-solid {{ $gDef['icon'] }} text-[11px]"
                               :class="activeBomGroup === '{{ $gk }}' ? 'text-amber-300' : 'text-violet-500'"></i>
                            <span class="text-xs font-extrabold truncate">{{ $gDef['short'] }}</span>
                        </div>
                        <div class="text-[10px] mt-0.5 flex flex-wrap items-center gap-1"
                             :class="activeBomGroup === '{{ $gk }}' ? 'text-violet-200' : 'text-slate-400'">
                            <span>{{ $gDef['code_length'] }} char{{ $gDef['parent_group'] ? ' • Induk' : '' }}</span>
                            @if (!empty($gDef['stage1_badge']))
                                <span class="px-1.5 py-0.2 rounded text-[9px] font-bold"
                                      :class="activeBomGroup === '{{ $gk }}' ? 'bg-emerald-400 text-slate-950' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'">
                                    Dipakai Tahap 1
                                </span>
                            @endif
                        </div>
                    </div>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black shrink-0"
                          :class="activeBomGroup === '{{ $gk }}' ? 'bg-amber-400 text-slate-950' : 'bg-white text-slate-700 border border-slate-200'">
                        {{ $bomMasterCounts[$gk] ?? 0 }}
                    </span>
                </button>
            @endforeach
        </div>
    </div>

    {{-- Panel Per Grup (Form Tambah + Tabel Master) --}}
    @foreach ($bomGroupDefs as $gk => $gDef)
        @php
            $groupRows = $bomMastersByGroup[$gk] ?? collect();
            $parentGroupKey = $gDef['parent_group'] ?? null;
            $parentOptions = $parentGroupKey ? ($bomMastersByGroup[$parentGroupKey] ?? collect()) : collect();
            $nextOrder = $nextBomMasterSortOrders[$gk] ?? 10;
            $isOldThisGroup = old('_tab') === 'bom_master' && old('group_key') === $gk;
        @endphp

        <div x-show="activeBomGroup === '{{ $gk }}'" x-cloak class="space-y-5">
            {{-- Form Tambah Kode Baru pada Grup Ini --}}
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6">
                <div class="pb-4 mb-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h4 class="font-extrabold text-slate-900 text-sm sm:text-base flex items-center gap-2">
                            <i class="fa-solid {{ $gDef['icon'] }} text-violet-600"></i>
                            <span>Tambah Kode {{ $gDef['label'] }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-violet-100 text-violet-800 border border-violet-200">
                                Tepat {{ $gDef['code_length'] }} Karakter
                            </span>
                            @if (!empty($gDef['stage1_badge']))
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                    <i class="fa-solid fa-link text-[9px] mr-0.5"></i>Dipakai Tahap 1: {{ $gDef['stage1_badge'] }}
                                </span>
                            @endif
                        </h4>
                        <p class="text-xs text-slate-500 mt-0.5">{{ $gDef['description'] }}</p>
                    </div>
                </div>

                <form action="{{ route('admin.generator-settings.bom-masters.store') }}" method="POST" class="grid grid-cols-1 md:grid-cols-12 gap-3.5 items-end">
                    @csrf
                    <input type="hidden" name="_tab" value="bom_master">
                    <input type="hidden" name="group_key" value="{{ $gk }}">

                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            Kode ({{ $gDef['code_length'] }} Char) <span class="text-rose-500">*</span>
                        </label>
                        <input type="text"
                               name="code"
                               value="{{ $isOldThisGroup ? old('code') : '' }}"
                               required
                               maxlength="{{ $gDef['code_length'] }}"
                               minlength="{{ $gDef['code_length'] }}"
                               placeholder="{{ $gDef['code_length'] === 1 ? 'Mis: A' : 'Mis: DT' }}"
                               class="w-full px-3 py-2.5 text-sm font-mono font-black uppercase border border-slate-300 rounded-xl focus:ring-2 focus:ring-violet-500 focus:border-violet-500">
                    </div>

                    <div class="{{ $parentGroupKey ? 'md:col-span-3' : 'md:col-span-4' }}">
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            Nama {{ $gDef['short'] }} <span class="text-rose-500">*</span>
                        </label>
                        <input type="text"
                               name="name"
                               value="{{ $isOldThisGroup ? old('name') : '' }}"
                               required
                               maxlength="120"
                               placeholder="Nama resmi {{ $gDef['short'] }}"
                               class="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-violet-500 focus:border-violet-500">
                    </div>

                    @if ($parentGroupKey)
                        <div class="md:col-span-2">
                            <label class="block text-xs font-bold text-slate-700 mb-1.5">
                                Induk {{ $gDef['parent_label'] }} @if($gk === 'body')<span class="text-rose-500">*</span>@endif
                            </label>
                            <select name="parent_code"
                                    @if($gk === 'body') required @endif
                                    class="w-full px-3 py-2.5 text-xs font-semibold border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-violet-500">
                                @if ($gk === 'special_char')
                                    <option value="">Semua / Universal</option>
                                @else
                                    <option value="">-- Pilih {{ $gDef['parent_label'] }} --</option>
                                @endif
                                @foreach ($parentOptions as $pOpt)
                                    <option value="{{ $pOpt->code }}" @selected($isOldThisGroup && old('parent_code') === $pOpt->code)>
                                        [{{ $pOpt->code }}] {{ $pOpt->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div class="{{ $parentGroupKey ? 'md:col-span-2' : 'md:col-span-3' }}">
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            Deskripsi (Opsional)
                        </label>
                        <input type="text"
                               name="description"
                               value="{{ $isOldThisGroup ? old('description') : '' }}"
                               maxlength="255"
                               placeholder="Catatan penggunaan kode"
                               class="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-violet-500 focus:border-violet-500">
                    </div>

                    <div class="md:col-span-1">
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Urutan</label>
                        <input type="number"
                               name="sort_order"
                               value="{{ $isOldThisGroup ? old('sort_order', $nextOrder) : $nextOrder }}"
                               min="0"
                               max="9999"
                               class="w-full px-2.5 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-violet-500">
                    </div>

                    <div class="md:col-span-2">
                        <button type="submit"
                                class="w-full px-4 py-2.5 bg-violet-600 hover:bg-violet-700 text-white font-bold text-xs rounded-xl shadow-md transition inline-flex items-center justify-center gap-1.5 cursor-pointer">
                            <i class="fa-solid fa-plus"></i>
                            <span>Tambah Kode</span>
                        </button>
                    </div>
                </form>
            </div>

            {{-- Tabel Daftar Kode Grup Ini --}}
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6 space-y-4">
                <div class="pb-3 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h4 class="font-extrabold text-slate-900 text-base">Daftar Kode — {{ $gDef['label'] }}</h4>
                        <p class="text-xs text-slate-500">
                            Kode menggunakan huruf kapital &amp; langsung aktif pada Generator ID Number BoM 15 karakter.
                        </p>
                    </div>
                    <span class="text-xs font-semibold text-slate-500">
                        {{ $groupRows->where('is_active', true)->count() }} aktif dari {{ $groupRows->count() }} kode
                    </span>
                </div>

                @php
                    $showOperationalUsage = in_array($gk, ['sub_assembly', 'karoseri'], true);
                @endphp
                <div class="overflow-x-auto rounded-xl border border-slate-200/80 shadow-xs">
                    <table class="w-full text-left text-xs whitespace-nowrap">
                        <thead class="bg-slate-50 uppercase tracking-wider text-slate-600 font-extrabold border-b border-slate-200">
                            <tr>
                                <th class="px-4 py-3 text-center w-16">Urutan</th>
                                <th class="px-4 py-3">Kode</th>
                                <th class="px-4 py-3">Nama</th>
                                @if ($parentGroupKey)
                                    <th class="px-4 py-3">Induk ({{ $gDef['parent_label'] }})</th>
                                @endif
                                <th class="px-4 py-3">Deskripsi</th>
                                @if ($showOperationalUsage)
                                    <th class="px-4 py-3 text-center">Pemakaian</th>
                                @endif
                                <th class="px-4 py-3 text-center">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                            @forelse ($groupRows as $bm)
                                @php
                                    $refCount = (int) ($bomMasterRefCounts[$bm->id] ?? 0);
                                    $usageInfo = $bomMasterUsageCounts[$bm->id] ?? ['gen' => 0, 'comp' => 0, 'total' => 0];
                                    $opUsageTotal = (int) ($usageInfo['total'] ?? 0);
                                    $canDeleteBomMaster = ($refCount === 0 && $opUsageTotal === 0);
                                    $bmEditPayload = [
                                        'id' => $bm->id,
                                        'group_key' => $gk,
                                        'group_label' => $gDef['label'],
                                        'code_length' => $gDef['code_length'],
                                        'parent_group' => $parentGroupKey,
                                        'parent_label' => $gDef['parent_label'] ?? null,
                                        'code' => $bm->code,
                                        'code_locked' => $refCount > 0,
                                        'name' => $bm->name,
                                        'description' => $bm->description,
                                        'parent_code' => $bm->parent_code,
                                        'sort_order' => $bm->sort_order,
                                        'is_active' => $bm->is_active,
                                        'updateUrl' => route('admin.generator-settings.bom-masters.update', $bm),
                                    ];
                                @endphp
                                <tr class="hover:bg-slate-50/80 transition">
                                    <td class="px-4 py-3 text-center">
                                        <span class="font-mono font-bold text-slate-600 bg-slate-100 px-2 py-0.5 rounded-md border border-slate-200">{{ $bm->sort_order }}</span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="font-mono font-black text-violet-900 bg-violet-50 px-2.5 py-1 rounded-lg border border-violet-200 text-xs tracking-wider">{{ $bm->code }}</span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="font-extrabold text-slate-900">{{ $bm->name }}</span>
                                    </td>
                                    @if ($parentGroupKey)
                                        <td class="px-4 py-3">
                                            @if ($bm->parent_code)
                                                <span class="font-mono font-bold text-sky-900 bg-sky-50 px-2 py-0.5 rounded-md border border-sky-200 text-[11px]">{{ $bm->parent_code }}</span>
                                            @else
                                                <span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">Universal (Semua)</span>
                                            @endif
                                        </td>
                                    @endif
                                    <td class="px-4 py-3 text-slate-500 max-w-xs truncate" title="{{ $bm->description }}">
                                        {{ $bm->description ?: '-' }}
                                    </td>
                                    @if ($showOperationalUsage)
                                        <td class="px-4 py-3 text-center">
                                            @if ($opUsageTotal > 0)
                                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                    <span>{{ $usageInfo['gen'] }} Ajuan</span>
                                                    <span class="text-indigo-300">&bull;</span>
                                                    <span>{{ $usageInfo['comp'] }} Master</span>
                                                </span>
                                            @else
                                                <span class="text-[11px] text-slate-400">Belum dipakai</span>
                                            @endif
                                        </td>
                                    @endif
                                    <td class="px-4 py-3 text-center">
                                        @if ($bm->is_active)
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 mr-1.5"></span> Aktif
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-500 border border-slate-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-slate-400 mr-1.5"></span> Nonaktif
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button"
                                                    @click="openBomEdit({{ \Illuminate\Support\Js::from($bmEditPayload) }})"
                                                    class="px-2.5 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1 cursor-pointer">
                                                <i class="fa-solid fa-pen text-[10px]"></i>
                                                <span>Edit</span>
                                            </button>

                                            <form action="{{ route('admin.generator-settings.bom-masters.toggle', $bm) }}" method="POST" class="inline">
                                                @csrf
                                                <button type="submit"
                                                        class="px-2.5 py-1.5 font-bold text-[11px] rounded-lg border transition inline-flex items-center gap-1 cursor-pointer {{ $bm->is_active ? 'bg-slate-100 hover:bg-slate-200 text-slate-700 border-slate-200' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-200' }}">
                                                    <i class="fa-solid {{ $bm->is_active ? 'fa-eye-slash' : 'fa-eye' }} text-[10px]"></i>
                                                    <span>{{ $bm->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                                </button>
                                            </form>

                                            @if ($canDeleteBomMaster)
                                                <button type="button"
                                                        @click="$dispatch('open-confirm-modal', {
                                                            title: 'Hapus Master Kode BoM?',
                                                            message: 'Anda yakin ingin menghapus kode [{{ addslashes($bm->code) }}] {{ addslashes($bm->name) }} dari grup {{ addslashes($gDef['label']) }}?',
                                                            confirmText: 'Ya, Hapus',
                                                            cancelText: 'Batal',
                                                            type: 'danger',
                                                            icon: 'fa-solid fa-trash-can',
                                                            actionUrl: '{{ route('admin.generator-settings.bom-masters.destroy', $bm) }}',
                                                            method: 'DELETE'
                                                        })"
                                                        class="px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1 cursor-pointer"
                                                        title="Hapus permanen">
                                                    <i class="fa-solid fa-trash-can text-[10px]"></i>
                                                </button>
                                            @else
                                                <span class="px-2 py-1 rounded-lg bg-slate-100 text-slate-400 text-[10px] font-semibold" title="Dirujuk oleh {{ $refCount }} struktur/anak dan {{ $opUsageTotal }} data operasional (gunakan Nonaktifkan)">
                                                    <i class="fa-solid fa-lock text-[9px] mr-0.5"></i>{{ $refCount + $opUsageTotal }}
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ 6 + ($parentGroupKey ? 1 : 0) + ($showOperationalUsage ? 1 : 0) }}" class="p-0">
                                        <x-empty-state icon="fa-solid {{ $gDef['icon'] }}" title="Belum ada kode pada {{ $gDef['label'] }}" description="Tambahkan kode referensi baru menggunakan formulir di atas." />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endforeach

    {{-- Modal Edit Master Kode BoM --}}
    <div x-show="bomEditOpen"
         x-cloak
         style="display: none;"
         :class="{ 'pointer-events-none': !bomEditOpen }"
         class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-4">
        <div @click.away="bomEditOpen = false"
             class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-lg w-full overflow-hidden">
            <div class="px-6 py-4 bg-violet-950 text-white flex items-center justify-between">
                <div>
                    <h3 class="font-extrabold text-sm">Edit Master Kode BoM</h3>
                    <p class="text-[11px] text-violet-200" x-text="bomEdit.group_label"></p>
                </div>
                <button type="button" @click="bomEditOpen = false" class="text-violet-300 hover:text-white p-1.5 rounded-lg cursor-pointer">
                    <i class="fa-solid fa-xmark text-base"></i>
                </button>
            </div>

            <form :action="bomEdit.updateUrl" method="POST" class="p-6 space-y-4">
                @csrf
                @method('PUT')
                <input type="hidden" name="_tab" value="bom_master">
                <input type="hidden" name="group_key" :value="bomEdit.group_key">

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            Kode (<span x-text="bomEdit.code_length"></span> Char) <span class="text-rose-500">*</span>
                        </label>
                        <input type="text"
                               name="code"
                               x-model="bomEdit.code"
                               :readonly="bomEdit.code_locked"
                               :maxlength="bomEdit.code_length"
                               :minlength="bomEdit.code_length"
                               required
                               :class="bomEdit.code_locked ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white'"
                               class="w-full px-3 py-2.5 text-sm font-mono font-black uppercase border border-slate-300 rounded-xl focus:ring-2 focus:ring-violet-500">
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            Nama <span class="text-rose-500">*</span>
                        </label>
                        <input type="text"
                               name="name"
                               x-model="bomEdit.name"
                               required
                               maxlength="120"
                               class="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-violet-500">
                    </div>
                </div>

                <p x-show="bomEdit.code_locked" class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2">
                    <i class="fa-solid fa-lock mr-1"></i>
                    Kode dikunci karena sudah dirujuk oleh Master anak / Struktur Kode BoM. Anda tetap bisa mengubah Nama, Deskripsi, Urutan, dan Status.
                </p>

                <div x-show="bomEdit.parent_group === 'karoseri'" x-cloak>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">
                        Induk Tipe Karoseri <span class="text-rose-500">*</span>
                    </label>
                    <select name="parent_code"
                            :disabled="bomEdit.parent_group !== 'karoseri'"
                            x-model="bomEdit.parent_code"
                            class="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-violet-500">
                        <option value="">-- Pilih Tipe Karoseri --</option>
                        @foreach (($bomMastersByGroup['karoseri'] ?? collect()) as $kOpt)
                            <option value="{{ $kOpt->code }}">[{{ $kOpt->code }}] {{ $kOpt->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="bomEdit.parent_group === 'sub_assembly'" x-cloak>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">
                        Induk Tipe Sub Assembly (Kosongkan = Universal)
                    </label>
                    <select name="parent_code"
                            :disabled="bomEdit.parent_group !== 'sub_assembly'"
                            x-model="bomEdit.parent_code"
                            class="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-violet-500">
                        <option value="">Semua / Universal</option>
                        @foreach (($bomMastersByGroup['sub_assembly'] ?? collect()) as $saOpt)
                            <option value="{{ $saOpt->code }}">[{{ $saOpt->code }}] {{ $saOpt->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Deskripsi (Opsional)</label>
                    <input type="text"
                           name="description"
                           x-model="bomEdit.description"
                           maxlength="255"
                           class="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-violet-500">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-center">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Urutan Tampil</label>
                        <input type="number"
                               name="sort_order"
                               x-model="bomEdit.sort_order"
                               min="0"
                               max="9999"
                               class="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-violet-500">
                    </div>

                    <div class="pt-4">
                        <label class="inline-flex items-center gap-2.5 cursor-pointer select-none">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox"
                                   name="is_active"
                                   value="1"
                                   x-model="bomEdit.is_active"
                                   class="w-4 h-4 rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                            <span class="text-xs font-bold text-slate-700">Aktif pada Generator BoM</span>
                        </label>
                    </div>
                </div>

                <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button"
                            @click="bomEditOpen = false"
                            class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold text-xs transition cursor-pointer">
                        Batal
                    </button>
                    <button type="submit"
                            class="px-5 py-2 rounded-xl bg-violet-600 hover:bg-violet-700 text-white font-bold text-xs shadow-md transition cursor-pointer">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
