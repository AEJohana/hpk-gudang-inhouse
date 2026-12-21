{{-- TAB 3: STRUKTUR KODE BoM (CONFIGURATION-DRIVEN 15 KARAKTER) + SIMULATOR LIVE --}}
@php
    $segmentPalette = [
        'bg-slate-800 text-amber-300 border-slate-700',
        'bg-indigo-600 text-white border-indigo-700',
        'bg-violet-600 text-white border-violet-700',
        'bg-sky-600 text-white border-sky-700',
        'bg-teal-600 text-white border-teal-700',
        'bg-emerald-600 text-white border-emerald-700',
        'bg-amber-500 text-slate-950 border-amber-600',
        'bg-rose-600 text-white border-rose-700',
    ];
    $structureEditorInit = [
        'groups' => $bomGroupDefs,
        'storeUrl' => route('admin.generator-settings.bom-structures.store'),
    ];
@endphp

<div x-show="activeTab === 'bom_structure'"
     x-cloak
     x-data="window.hpkBomStructureEditor({{ \Illuminate\Support\Js::from($structureEditorInit) }})"
     class="space-y-6">

    {{-- 1. SIMULATOR LIVE GENERATOR ID NUMBER 15 KARAKTER --}}
    @include('component_generators.partials._bom_code_builder_panel', [
        'builderMode' => 'simulator',
        'inlineConfig' => $bomBuilderConfig,
        'inlinePreviewUrl' => $bomPreviewUrl,
        'builderPrefill' => ['level_code' => 'C'],
    ])

    {{-- 2. DAFTAR & VISUAL EDITOR KONFIGURASI STRUKTUR KODE 15 KARAKTER --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6 space-y-5">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 pb-4 border-b border-slate-100">
            <div>
                <h3 class="font-extrabold text-slate-900 text-base flex items-center gap-2">
                    <i class="fa-solid fa-ruler-horizontal text-amber-600"></i>
                    <span>Konfigurasi Struktur Kode BoM (Wajib 15 Karakter)</span>
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    Arsitektur <strong>Configuration-Driven</strong>: ubah aturan posisi karakter, satuan dimensi, atau tambah Sub Assembly Level 2 baru langsung dari sini tanpa mengubah source code.
                </p>
            </div>
            <button type="button"
                    @click="openCreate({{ (int) $nextBomStructureOrder }}, '{{ $bomAvailableLevel2SubAssemblies->first()?->code ?? '' }}')"
                    class="px-4 py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs rounded-xl shadow-sm transition inline-flex items-center gap-2 cursor-pointer shrink-0">
                <i class="fa-solid fa-plus"></i>
                <span>Tambah Struktur Level 2 Baru</span>
            </button>
        </div>

        <div class="space-y-3">
            @forelse ($bomStructures as $st)
                @php
                    $segs = is_array($st->segments) ? $st->segments : [];
                    $totalLen = $st->computed_total_length;
                    $levelBadge = match ($st->level_code) {
                        'A' => 'bg-indigo-100 text-indigo-800 border-indigo-200',
                        'S' => 'bg-violet-100 text-violet-800 border-violet-200',
                        'C' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                        default => 'bg-slate-100 text-slate-700 border-slate-200',
                    };
                    $editStructurePayload = [
                        'id' => $st->id,
                        'level_code' => $st->level_code,
                        'sub_assembly_code' => $st->sub_assembly_code,
                        'name' => $st->name,
                        'description' => $st->description,
                        'sort_order' => $st->sort_order,
                        'is_active' => (bool) $st->is_active,
                        'segments' => $segs,
                        'updateUrl' => route('admin.generator-settings.bom-structures.update', $st),
                    ];
                @endphp

                <div class="rounded-2xl border {{ $st->is_active ? 'border-slate-200/90 bg-white' : 'border-slate-200 bg-slate-50/70 opacity-80' }} p-4 space-y-3 hover:border-amber-300 transition">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="font-mono font-black text-[11px] px-2 py-0.5 rounded-lg border {{ $levelBadge }}">
                                    Level {{ $st->level_code }}
                                </span>
                                @if ($st->sub_assembly_code)
                                    <span class="font-mono font-black text-[11px] px-2 py-0.5 rounded-lg bg-slate-900 text-amber-300">
                                        SA: {{ $st->sub_assembly_code }}
                                    </span>
                                @else
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-lg bg-slate-100 text-slate-600 border border-slate-200">
                                        Struktur Statis Inti
                                    </span>
                                @endif
                                <span class="font-extrabold text-sm text-slate-900">{{ $st->name }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold {{ $totalLen === 15 ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                                    {{ $totalLen }} / 15 char
                                </span>
                                @if (!$st->is_active)
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-200 text-slate-600">Nonaktif</span>
                                @endif
                            </div>
                            @if ($st->description)
                                <p class="text-xs text-slate-500 mt-1">{{ $st->description }}</p>
                            @endif
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0">
                            <button type="button"
                                    @click="openEdit({{ \Illuminate\Support\Js::from($editStructurePayload) }})"
                                    class="px-3 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-200 font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1 cursor-pointer">
                                <i class="fa-solid fa-pen text-[10px]"></i>
                                <span>Edit Segmen</span>
                            </button>

                            <form action="{{ route('admin.generator-settings.bom-structures.toggle', $st) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit"
                                        class="px-2.5 py-1.5 font-bold text-[11px] rounded-lg border transition inline-flex items-center gap-1 cursor-pointer {{ $st->is_active ? 'bg-slate-100 hover:bg-slate-200 text-slate-700 border-slate-200' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-200' }}">
                                    <i class="fa-solid {{ $st->is_active ? 'fa-eye-slash' : 'fa-eye' }} text-[10px]"></i>
                                    <span>{{ $st->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                </button>
                            </form>

                            @if (!$st->is_core_static)
                                <button type="button"
                                        @click="$dispatch('open-confirm-modal', {
                                            title: 'Hapus Struktur Kode BoM?',
                                            message: 'Anda yakin ingin menghapus konfigurasi struktur &quot;{{ addslashes($st->name) }}&quot;? Struktur Level 2 dapat dibuat ulang kapan saja.',
                                            confirmText: 'Ya, Hapus',
                                            cancelText: 'Batal',
                                            type: 'danger',
                                            icon: 'fa-solid fa-trash-can',
                                            actionUrl: '{{ route('admin.generator-settings.bom-structures.destroy', $st) }}',
                                            method: 'DELETE'
                                        })"
                                        class="px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1 cursor-pointer"
                                        title="Hapus struktur Level 2">
                                    <i class="fa-solid fa-trash-can text-[10px]"></i>
                                </button>
                            @endif
                        </div>
                    </div>

                    {{-- Visual 15-Slot Color Bar --}}
                    <div class="overflow-x-auto pb-0.5">
                        <div class="grid gap-1 min-w-[640px]" style="grid-template-columns: repeat(15, minmax(0, 1fr));">
                            @foreach ($segs as $sIdx => $seg)
                                @php
                                    $sLen = max(1, (int) ($seg['length'] ?? 1));
                                    $sStart = (int) ($seg['start'] ?? 1);
                                    $sEnd = (int) ($seg['end'] ?? ($sStart + $sLen - 1));
                                    $sType = (string) ($seg['type'] ?? 'fixed');
                                    $sUnit = $seg['unit'] ?? null;
                                    $sColor = $segmentPalette[$sIdx % count($segmentPalette)];
                                    $sSample = match ($sType) {
                                        'fixed' => (string) ($seg['default'] ?? str_repeat('X', $sLen)),
                                        'fixed_zero' => str_repeat('0', $sLen),
                                        'number_padded' => str_repeat('0', $sLen) . ($sUnit ? " {$sUnit}" : ''),
                                        'running' => '0-9',
                                        default => strtoupper(substr((string) ($seg['master_group'] ?? 'M'), 0, 3)) . " ({$sLen})",
                                    };
                                @endphp
                                <div style="grid-column: span {{ $sLen }} / span {{ $sLen }};"
                                     class="rounded-lg border px-2 py-1.5 text-center {{ $sColor }} overflow-hidden"
                                     title="{{ $seg['label'] ?? $seg['key'] }} | Posisi {{ $sStart }}{{ $sEnd > $sStart ? '–' . $sEnd : '' }} ({{ $sLen }} char)">
                                    <div class="text-[9px] font-mono font-bold opacity-80 leading-none">
                                        {{ $sStart === $sEnd ? $sStart : "{$sStart}-{$sEnd}" }}
                                    </div>
                                    <div class="text-[10px] font-extrabold truncate leading-tight mt-0.5">
                                        {{ $seg['label'] ?? $seg['key'] }}
                                    </div>
                                    <div class="text-[9px] font-mono opacity-85 truncate leading-none mt-0.5">
                                        {{ $sSample }}
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @empty
                <x-empty-state icon="fa-solid fa-ruler-horizontal" title="Belum ada Struktur Kode BoM" description="Tambahkan struktur kode 15 karakter menggunakan tombol di atas." />
            @endforelse
        </div>
    </div>

    {{-- 3. MODAL VISUAL EDITOR SEGMEN STRUKTUR KODE (CREATE LEVEL 2 & EDIT ALL) --}}
    <div x-show="open"
         x-cloak
         style="display: none;"
         :class="{ 'pointer-events-none': !open }"
         class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/75 backdrop-blur-xs flex items-start justify-center p-4 py-8">
        <div @click.away="close()"
             class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-5xl w-full overflow-hidden">

            <div class="px-6 py-4 bg-[#0a2342] text-white flex items-center justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="px-2 py-0.5 rounded-md bg-amber-400 text-slate-950 font-mono text-[10px] font-black"
                              x-text="mode === 'create' ? 'LEVEL 2 BARU' : `LEVEL ${levelCode}${subAssemblyCode ? ' / ' + subAssemblyCode : ''}`"></span>
                        <h3 class="font-extrabold text-sm sm:text-base"
                            x-text="mode === 'create' ? 'Tambah Struktur Kode Level 2 (Sub Assembly Baru)' : 'Edit Konfigurasi Segmen Struktur Kode'"></h3>
                    </div>
                    <p class="text-[11px] text-slate-300 mt-0.5">
                        Atur susunan segmen secara visual. Total seluruh panjang karakter <strong>wajib tepat 15 karakter</strong> sebelum disimpan.
                    </p>
                </div>
                <button type="button" @click="close()" class="text-slate-300 hover:text-white p-1.5 rounded-lg cursor-pointer">
                    <i class="fa-solid fa-xmark text-base"></i>
                </button>
            </div>

            <form :action="actionUrl" method="POST" class="p-6 space-y-5">
                @csrf
                <template x-if="mode === 'edit'">
                    <input type="hidden" name="_method" value="PUT">
                </template>
                <input type="hidden" name="_tab" value="bom_structure">
                <input type="hidden" name="segments_json" :value="serializedSegments">

                {{-- Metadata Struktur --}}
                <div class="grid grid-cols-1 md:grid-cols-12 gap-3.5 items-end">
                    <template x-if="mode === 'create'">
                        <div class="md:col-span-4">
                            <label class="block text-xs font-bold text-slate-700 mb-1.5">
                                Pilih Sub Assembly (Master BoM) <span class="text-rose-500">*</span>
                            </label>
                            <select name="sub_assembly_code"
                                    x-model="subAssemblyCode"
                                    @change="syncCreateSaCode($event.target.selectedOptions[0]?.dataset?.name || '')"
                                    required
                                    class="w-full px-3 py-2 text-xs font-bold border border-violet-300 rounded-xl bg-violet-50/30 focus:ring-2 focus:ring-violet-500">
                                <option value="">-- Pilih Sub Assembly Belum Punya Struktur --</option>
                                @foreach ($bomAvailableLevel2SubAssemblies as $availSa)
                                    <option value="{{ $availSa->code }}" data-name="{{ $availSa->name }}">
                                        [{{ $availSa->code }}] {{ $availSa->name }}
                                    </option>
                                @endforeach
                            </select>
                            @if ($bomAvailableLevel2SubAssemblies->isEmpty())
                                <p class="text-[10px] text-amber-700 mt-1">
                                    Semua Sub Assembly saat ini sudah memiliki struktur Level 2. Tambahkan kode Sub Assembly baru di <strong>Tab 2: Master Kode BoM</strong> terlebih dahulu.
                                </p>
                            @endif
                        </div>
                    </template>

                    <div :class="mode === 'create' ? 'md:col-span-4' : 'md:col-span-5'">
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            Nama Struktur <span class="text-rose-500">*</span>
                        </label>
                        <input type="text"
                               name="name"
                               x-model="name"
                               required
                               maxlength="150"
                               placeholder="Contoh: Level 2 — Tangki Hidrolik (TH)"
                               class="w-full px-3 py-2 text-xs font-semibold border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500">
                    </div>

                    <div :class="mode === 'create' ? 'md:col-span-4' : 'md:col-span-5'">
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Deskripsi Ringkas</label>
                        <input type="text"
                               name="description"
                               x-model="description"
                               maxlength="255"
                               placeholder="Ringkasan susunan spesifikasi posisi 6-14"
                               class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500">
                    </div>

                    <div x-show="mode === 'edit'" class="md:col-span-2">
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Urutan</label>
                        <input type="number"
                               name="sort_order"
                               x-model="sortOrder"
                               min="0"
                               max="9999"
                               class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl">
                    </div>
                </div>

                {{-- Preset Cepat untuk Create Level 2 --}}
                <div x-show="mode === 'create'" x-cloak class="flex flex-wrap items-center gap-2 p-3 rounded-xl bg-amber-50/70 border border-amber-200 text-xs">
                    <span class="font-bold text-amber-950">Preset Cepat Level 2:</span>
                    <button type="button" @click="applyTemplate('panel')" class="px-2.5 py-1 rounded-lg bg-white hover:bg-amber-100 border border-amber-300 text-amber-950 font-bold text-[11px] cursor-pointer">
                        Pola Panel (Body + P + L + Spesial)
                    </button>
                    <button type="button" @click="applyTemplate('subframe')" class="px-2.5 py-1 rounded-lg bg-white hover:bg-amber-100 border border-amber-300 text-amber-950 font-bold text-[11px] cursor-pointer">
                        Pola Subframe (Hidrolik + Mat.Tamb + P + Chassis)
                    </button>
                    <button type="button" @click="applyTemplate('hydraulic_zeros')" class="px-2.5 py-1 rounded-lg bg-white hover:bg-amber-100 border border-amber-300 text-amber-950 font-bold text-[11px] cursor-pointer">
                        Pola Hidrolik + 0000000
                    </button>
                </div>

                {{-- Live 15-Slot Bar & Total Counter --}}
                <div class="p-3.5 rounded-xl bg-slate-950 text-white space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-300">
                            Visual Posisi Karakter (Kontigu 1–15)
                        </span>
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-mono font-black"
                              :class="isTotalValid ? 'bg-emerald-400 text-slate-950' : 'bg-rose-500 text-white'">
                            Total: <span x-text="totalLength"></span> / 15 karakter
                            <span x-text="isTotalValid ? '✓ Valid' : '✕ Wajib 15'"></span>
                        </span>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <template x-for="(seg, idx) in segments" :key="`bar_${idx}`">
                            <div class="rounded-lg border px-2 py-1 text-center"
                                 :class="colorForIndex(idx)">
                                <div class="text-[9px] font-mono opacity-85"
                                     x-text="seg.start === seg.end ? `P${seg.start}` : `P${seg.start}-${seg.end}`"></div>
                                <div class="text-[10px] font-extrabold truncate max-w-[110px]" x-text="seg.label || seg.key"></div>
                                <div class="text-[9px] font-mono opacity-80" x-text="`${seg.length} char`"></div>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Tabel Editor Baris Segmen --}}
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-600 font-extrabold border-b border-slate-200">
                            <tr>
                                <th class="px-2.5 py-2.5 w-16 text-center">Posisi</th>
                                <th class="px-2.5 py-2.5">Key</th>
                                <th class="px-2.5 py-2.5">Label Tampil</th>
                                <th class="px-2.5 py-2.5">Tipe Segmen</th>
                                <th class="px-2.5 py-2.5 w-16 text-center">Panjang</th>
                                <th class="px-2.5 py-2.5">Parameter (Master / Satuan / Default)</th>
                                <th class="px-2.5 py-2.5 w-24 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="(seg, idx) in segments" :key="`row_${idx}`">
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-2.5 py-2 text-center font-mono font-bold text-slate-600">
                                        <span x-text="seg.start === seg.end ? seg.start : `${seg.start}-${seg.end}`"></span>
                                    </td>
                                    <td class="px-2.5 py-2">
                                        <input type="text"
                                               x-model="seg.key"
                                               placeholder="key_segmen"
                                               class="w-28 px-2 py-1 text-[11px] font-mono border border-slate-300 rounded-lg">
                                    </td>
                                    <td class="px-2.5 py-2">
                                        <input type="text"
                                               x-model="seg.label"
                                               placeholder="Label"
                                               class="w-36 px-2 py-1 text-[11px] font-semibold border border-slate-300 rounded-lg">
                                    </td>
                                    <td class="px-2.5 py-2">
                                        <select x-model="seg.type"
                                                @change="onTypeChange(seg)"
                                                class="w-40 px-2 py-1 text-[11px] font-semibold border border-slate-300 rounded-lg bg-white">
                                            @foreach ($bomSegmentTypes as $stKey => $stMeta)
                                                <option value="{{ $stKey }}">{{ $stMeta['label'] }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="px-2.5 py-2 text-center">
                                        <input type="number"
                                               x-model.number="seg.length"
                                               @input="recalculate()"
                                               min="1"
                                               max="15"
                                               :readonly="seg.type === 'running'"
                                               class="w-14 px-2 py-1 text-[11px] text-center font-mono font-bold border border-slate-300 rounded-lg">
                                    </td>
                                    <td class="px-2.5 py-2">
                                        {{-- Param untuk type=master --}}
                                        <div x-show="seg.type === 'master'" class="flex flex-wrap items-center gap-1.5">
                                            <select x-model="seg.master_group"
                                                    @change="onMasterGroupChange(seg)"
                                                    class="px-2 py-1 text-[11px] border border-slate-300 rounded-lg bg-white">
                                                @foreach ($bomGroupDefs as $gk => $gDef)
                                                    <option value="{{ $gk }}">{{ $gDef['label'] }} ({{ $gDef['code_length'] }})</option>
                                                @endforeach
                                            </select>
                                            <input type="text"
                                                   x-model="seg.depends_on"
                                                   placeholder="Induk (opsional)"
                                                   title="Key segmen induk (mis. karoseri / sub_assembly)"
                                                   class="w-28 px-2 py-1 text-[11px] font-mono border border-slate-300 rounded-lg">
                                        </div>

                                        {{-- Param untuk type=number_padded --}}
                                        <div x-show="seg.type === 'number_padded'" class="flex items-center gap-1.5">
                                            <select x-model="seg.unit" class="px-2 py-1 text-[11px] border border-slate-300 rounded-lg bg-white">
                                                <option value="cm">Satuan: cm</option>
                                                <option value="mm">Satuan: mm</option>
                                                <option value="">Tanpa Satuan</option>
                                            </select>
                                        </div>

                                        {{-- Param untuk type=fixed --}}
                                        <div x-show="seg.type === 'fixed'">
                                            <input type="text"
                                                   x-model="seg.default"
                                                   @input="recalculate()"
                                                   placeholder="Nilai tetap (mis. S / SF)"
                                                   class="w-32 px-2 py-1 text-[11px] font-mono font-bold uppercase border border-slate-300 rounded-lg">
                                        </div>

                                        {{-- Param untuk type=fixed_zero --}}
                                        <div x-show="seg.type === 'fixed_zero'" class="font-mono text-[11px] text-slate-500">
                                            Otomatis: <strong x-text="'0'.repeat(Math.max(1, Number(seg.length || 1)))"></strong>
                                        </div>

                                        {{-- Param untuk type=running --}}
                                        <div x-show="seg.type === 'running'" class="text-[11px] text-slate-500">
                                            Auto 1 digit (0–9)
                                        </div>
                                    </td>
                                    <td class="px-2.5 py-2 text-right">
                                        <div class="inline-flex items-center gap-1">
                                            <button type="button" @click="moveSegment(idx, -1)" :disabled="idx === 0" class="px-1.5 py-1 rounded bg-slate-100 hover:bg-slate-200 disabled:opacity-30 text-slate-700 cursor-pointer" title="Naik">
                                                <i class="fa-solid fa-arrow-up text-[9px]"></i>
                                            </button>
                                            <button type="button" @click="moveSegment(idx, 1)" :disabled="idx === segments.length - 1" class="px-1.5 py-1 rounded bg-slate-100 hover:bg-slate-200 disabled:opacity-30 text-slate-700 cursor-pointer" title="Turun">
                                                <i class="fa-solid fa-arrow-down text-[9px]"></i>
                                            </button>
                                            <button type="button" @click="removeSegment(idx)" :disabled="segments.length <= 2" class="px-1.5 py-1 rounded bg-rose-50 hover:bg-rose-100 disabled:opacity-30 text-rose-700 cursor-pointer" title="Hapus segmen">
                                                <i class="fa-solid fa-trash-can text-[9px]"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
                    <div class="flex items-center gap-3">
                        <button type="button"
                                @click="addSegment()"
                                class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-xs transition inline-flex items-center gap-1.5 cursor-pointer">
                            <i class="fa-solid fa-plus text-[10px]"></i>
                            <span>Tambah Baris Segmen</span>
                        </button>
                        <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" x-model="isActive" class="w-4 h-4 rounded border-slate-300 text-indigo-600">
                            <span class="text-xs font-bold text-slate-700">Struktur Aktif</span>
                        </label>
                    </div>

                    <div class="flex items-center gap-2">
                        <button type="button"
                                @click="close()"
                                class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold text-xs transition cursor-pointer">
                            Batal
                        </button>
                        <button type="submit"
                                :disabled="!isTotalValid"
                                class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-40 disabled:cursor-not-allowed text-white font-bold text-xs shadow-md transition inline-flex items-center gap-1.5 cursor-pointer">
                            <i class="fa-solid fa-check text-[10px]"></i>
                            <span x-text="mode === 'create' ? 'Simpan Struktur Baru (15 Char)' : 'Simpan Perubahan Struktur'"></span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
