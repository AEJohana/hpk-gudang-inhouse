{{-- SHARED PARTIAL: Interactive BoM ID Number Builder (15 Karakter — Standar PT Hydraxle Perkasa) --}}
{{-- Dipakai bersama oleh Admin Tab 3 (mode='simulator') dan Tahap 2 Verifikasi Engineering (mode='verify') --}}
@php
    $builderMode = $builderMode ?? 'simulator';
    $builderPrefill = $builderPrefill ?? [];
    $builderExcludeItemId = $builderExcludeItemId ?? null;
    $builderOptions = [
        'mode' => $builderMode,
        'prefill' => $builderPrefill,
        'excludeItemId' => $builderExcludeItemId,
    ];
    if (isset($inlineConfig) && is_array($inlineConfig)) {
        $builderOptions['config'] = $inlineConfig;
    }
    if (!empty($inlinePreviewUrl)) {
        $builderOptions['previewUrl'] = $inlinePreviewUrl;
    }
@endphp

<div x-data="window.hpkBomCodeBuilder({{ \Illuminate\Support\Js::from($builderOptions) }})"
     class="{{ $builderMode === 'verify' ? 'space-y-4' : 'rounded-2xl border border-slate-200/90 bg-white shadow-sm overflow-hidden' }}">

    @if ($builderMode === 'simulator')
        {{-- Header Khusus Mode Simulator Admin Panel --}}
        <div class="px-4 py-3 bg-[#0a2342] text-white flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2 min-w-0">
                <span class="w-7 h-7 rounded-lg bg-amber-400 text-slate-950 flex items-center justify-center text-xs shrink-0 shadow-xs">
                    <i class="fa-solid fa-barcode"></i>
                </span>
                <div class="min-w-0">
                    <h4 class="text-xs font-extrabold tracking-wide leading-tight">
                        Simulator Live Generator ID Number BoM (15 Karakter)
                    </h4>
                    <p class="text-[10px] text-slate-300 truncate">
                        Standar PT Hydraxle Perkasa (EPC-FO-018 Rev 0.3) &bull; Level 1 Assembly, Level 2 Sub Assembly, Level 3 Component
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-1.5 shrink-0">
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold font-mono"
                      :class="isCompleteClient ? 'bg-emerald-400 text-slate-950' : 'bg-white/15 text-amber-200'">
                    <span x-text="validCharCount"></span> / 15 char
                </span>
                <button type="button"
                        @click="resetFields()"
                        class="px-2 py-1 rounded-lg bg-white/10 hover:bg-white/20 text-slate-200 text-[10px] font-semibold transition cursor-pointer"
                        title="Reset input segmen">
                    <i class="fa-solid fa-rotate-left mr-1"></i>Reset
                </button>
            </div>
        </div>
    @endif

    <div class="{{ $builderMode === 'verify' ? 'space-y-4' : 'p-4 space-y-4' }}">

        {{-- ================================================================= --}}
        {{-- BAGIAN 1: AREA KONFIRMASI & KELENGKAPAN ENGINEERING (SATU ZONA!)  --}}
        {{-- ================================================================= --}}
        <div class="{{ $builderMode === 'verify' ? 'rounded-xl border border-indigo-200/80 bg-indigo-50/20 p-3.5 space-y-3' : 'space-y-3' }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="text-xs font-bold text-[#0a2342] flex items-center gap-1.5">
                    @if ($builderMode === 'verify')
                        <span class="w-5 h-5 rounded-full bg-[#0a2342] text-white text-[10px] font-bold inline-flex items-center justify-center shrink-0">1</span>
                        <span>Konfirmasi &amp; Lengkapi Data Engineering</span>
                    @else
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-600">Pilih Level BoM</span>
                    @endif
                </div>
                @if ($builderMode === 'verify')
                    <span class="text-[10px] font-medium text-indigo-700">
                        Wajib cek Level BoM &amp; lengkapi atribut yang masih kosong
                    </span>
                @endif
            </div>

            {{-- 1A. Pemilih Level BoM (Menyatu di Area Konfirmasi — Bebas Kotak Info Ke-4 & Bebas Badge Ramai) --}}
            <div class="space-y-1.5">
                <label class="block text-[11px] font-semibold text-slate-700">
                    Level BoM <span class="text-rose-500">*</span>
                </label>
                <div class="grid grid-cols-3 gap-2">
                    <template x-for="lvl in levels" :key="lvl.code">
                        <button type="button"
                                @click="selectLevel(lvl.code)"
                                :class="levelCode === lvl.code
                                    ? 'bg-[#0a2342] text-white border-[#0a2342] shadow-xs'
                                    : 'bg-white text-slate-700 border-slate-200 hover:border-slate-400 hover:bg-slate-50'"
                                class="px-3 py-2 rounded-xl border text-left transition flex items-center gap-2 cursor-pointer">
                            <span class="w-6 h-6 rounded-lg font-mono font-bold text-xs flex items-center justify-center shrink-0"
                                  :class="levelCode === lvl.code ? 'bg-white/15 text-amber-300' : 'bg-slate-100 text-slate-700'"
                                  x-text="lvl.code"></span>
                            <span class="text-xs font-bold truncate" x-text="lvl.short.replace(/\s*\([ASC]\)$/, '')"></span>
                        </button>
                    </template>
                </div>
            </div>

            {{-- 1B. Selector Sub Assembly Khusus Level 2 (S) --}}
            <div x-show="levelCode === 'S'" x-cloak>
                <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                    Tipe Sub Assembly (Level 2) <span class="text-rose-500">*</span>
                </label>
                <select x-model="subAssemblyCode"
                        x-effect="const v = String(subAssemblyCode || ''); const _n = level2SubAssemblies.length; $nextTick(() => { if ($el.value !== v) { $el.value = v; } })"
                        @change="onSubAssemblyChange()"
                        class="w-full px-3 py-2 text-xs font-semibold border border-slate-300 rounded-xl bg-white text-slate-900 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    <option value="">-- Pilih Tipe Sub Assembly --</option>
                    <template x-for="sa in level2SubAssemblies" :key="sa.code">
                        <option :value="sa.code"
                                :selected="String(subAssemblyCode || '') === String(sa.code)"
                                x-text="`[${sa.code}] ${sa.name}`"></option>
                    </template>
                </select>
            </div>

            @if ($builderMode === 'verify')
                {{-- 1C. Atribut Belum Ada di Langkah 1 (Langsung Menyatu dalam Zona Konfirmasi) --}}
                <div x-show="activeStructure && engineeringRequiredSegments.length > 0"
                     x-cloak
                     class="pt-3 border-t border-indigo-200/70 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-1.5">
                        <span class="text-[11px] font-semibold text-slate-800">
                            Atribut Tambahan <span class="text-amber-700 font-bold" x-text="`(${engineeringRequiredSegments.length} kolom belum ada di Langkah 1)`"></span>
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                        <template x-for="seg in engineeringRequiredSegments" :key="`eng_${levelCode}_${subAssemblyCode}_${seg.key}`">
                            <div class="space-y-1">
                                <div class="flex items-center justify-between gap-1">
                                    <label class="text-[11px] font-semibold text-slate-700 truncate">
                                        <span x-text="seg.label"></span>
                                        <span x-show="seg.unit" class="text-slate-400 font-mono text-[10px]" x-text="`(${seg.unit})`"></span>
                                        <span class="text-rose-500">*</span>
                                    </label>
                                </div>

                                <template x-if="seg.type === 'master'">
                                    <div>
                                        <select x-model="values[seg.key]"
                                                x-effect="const v = String(values[seg.key] || ''); const _n = getMasterOptions(seg).length; $nextTick(() => { if ($el.value !== v) { $el.value = v; } })"
                                                @change="onSegmentInput(seg)"
                                                :disabled="Boolean(seg.depends_on && !getParentValue(seg))"
                                                :class="formatSegmentValue(seg).valid ? 'border-slate-300' : 'border-amber-400 bg-amber-50/30'"
                                                class="w-full px-2.5 py-2 text-xs font-medium border rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-400 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                                            <option value=""
                                                    x-text="seg.depends_on && !getParentValue(seg)
                                                        ? `-- Pilih ${getParentSegmentLabel(seg)} dahulu --`
                                                        : `-- Pilih ${seg.label} --`"></option>
                                            <template x-for="opt in getMasterOptions(seg)" :key="`${opt.code}_${opt.parent_code || 'all'}`">
                                                <option :value="opt.code"
                                                        :selected="String(values[seg.key] || '') === String(opt.code)"
                                                        x-text="`[${opt.code}] ${opt.name}`"></option>
                                            </template>
                                        </select>
                                    </div>
                                </template>

                                <template x-if="seg.type === 'number_padded'">
                                    <div class="flex items-center gap-1.5">
                                        <input type="text"
                                               inputmode="numeric"
                                               x-model="values[seg.key]"
                                               @input="onSegmentInput(seg)"
                                               :maxlength="seg.length"
                                               :placeholder="`0–${'9'.repeat(seg.length)}`"
                                               :class="formatSegmentValue(seg).valid ? 'border-slate-300' : 'border-amber-400 bg-amber-50/30'"
                                               class="w-full px-2.5 py-2 text-xs font-mono font-semibold border rounded-lg bg-white focus:ring-2 focus:ring-indigo-500">
                                        <span class="px-2 py-1.5 rounded-lg bg-slate-100 border border-slate-200 font-mono text-[10px] font-bold text-slate-700 shrink-0"
                                              x-text="formatSegmentValue(seg).display"></span>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- 1D. Data Otomatis dari Langkah 1 (1 Baris Tenang + Toggle Sesuaikan) --}}
                <div x-show="activeStructure && stage1AutoSegments.length > 0"
                     class="pt-2.5 border-t border-indigo-200/60 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                            <span class="text-[10px] font-semibold text-slate-500 mr-0.5">Dari Langkah 1:</span>
                            <template x-for="seg in stage1AutoSegments" :key="`chip_${levelCode}_${subAssemblyCode}_${seg.key}`">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[11px] text-slate-700">
                                    <i class="fa-solid fa-check text-[9px] text-emerald-600" x-show="formatSegmentValue(seg).valid"></i>
                                    <span class="text-slate-400" x-text="seg.label + ':'"></span>
                                    <span class="font-semibold text-slate-800" x-text="getSegmentChipLabel(seg)"></span>
                                </span>
                            </template>
                        </div>

                        <button type="button"
                                @click="showPrefilledEditor = !showPrefilledEditor"
                                class="text-[11px] font-semibold text-indigo-700 hover:text-indigo-900 hover:underline cursor-pointer shrink-0">
                            <span x-text="showPrefilledEditor ? 'Tutup Ubah' : 'Sesuaikan'"></span>
                        </button>
                    </div>

                    {{-- Grid Edit Segmen Langkah 1 (Hanya Dibuka Bila Engineering Ingin Override) --}}
                    <div x-show="showPrefilledEditor" x-cloak class="pt-2 border-t border-slate-200/80 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                        <template x-for="seg in stage1AutoSegments" :key="`ov_${levelCode}_${subAssemblyCode}_${seg.key}`">
                            <div class="space-y-1">
                                <label class="block text-[10px] font-semibold text-slate-600 truncate">
                                    <span x-text="seg.label"></span>
                                    <span x-show="seg.unit" class="text-slate-400 font-mono" x-text="`(${seg.unit})`"></span>
                                </label>

                                <template x-if="seg.type === 'master'">
                                    <select x-model="values[seg.key]"
                                            x-effect="const v = String(values[seg.key] || ''); const _n = getMasterOptions(seg).length; $nextTick(() => { if ($el.value !== v) { $el.value = v; } })"
                                            @change="onSegmentInput(seg)"
                                            :disabled="Boolean(seg.depends_on && !getParentValue(seg))"
                                            class="w-full px-2.5 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white focus:ring-2 focus:ring-indigo-500">
                                        <option value="" x-text="`-- Pilih ${seg.label} --`"></option>
                                        <template x-for="opt in getMasterOptions(seg)" :key="`${opt.code}_${opt.parent_code || 'all'}`">
                                            <option :value="opt.code"
                                                    :selected="String(values[seg.key] || '') === String(opt.code)"
                                                    x-text="`[${opt.code}] ${opt.name}`"></option>
                                        </template>
                                    </select>
                                </template>

                                <template x-if="seg.type === 'number_padded'">
                                    <div>
                                        <div class="flex items-center gap-1.5">
                                            <input type="text"
                                                   inputmode="numeric"
                                                   x-model="values[seg.key]"
                                                   @input="onSegmentInput(seg)"
                                                   :maxlength="seg.length"
                                                   :placeholder="`0–${'9'.repeat(seg.length)}`"
                                                   class="w-full px-2.5 py-1.5 text-xs font-mono font-semibold border border-slate-300 rounded-lg bg-white focus:ring-2 focus:ring-indigo-500">
                                            <span class="px-2 py-1 rounded-lg bg-slate-100 border border-slate-200 font-mono text-[10px] font-bold text-slate-700 shrink-0"
                                                  x-text="formatSegmentValue(seg).display"></span>
                                        </div>
                                        <p x-show="getDimensionOriginHint(seg)" class="text-[9px] text-slate-500 mt-0.5" x-text="getDimensionOriginHint(seg)"></p>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            @endif
        </div>

        {{-- ================================================================= --}}
        {{-- BAGIAN 2: STRIP STRUKTUR KODE (15 KARAKTER) — BERSIH & MUDAH BACA --}}
        {{-- ================================================================= --}}
        <div x-show="activeStructure" class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center flex-wrap gap-2">
                    <span class="text-[11px] font-bold text-slate-700">Struktur Kode (15 Karakter)</span>

                    <span x-show="checkingServer" x-cloak class="text-[10px] text-slate-500 font-medium inline-flex items-center gap-1">
                        <i class="fa-solid fa-spinner fa-spin text-[9px] text-indigo-600"></i>
                        <span>Memeriksa...</span>
                    </span>
                    <span x-show="!checkingServer && isCompleteClient" x-cloak class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <i class="fa-solid fa-check mr-0.5 text-[9px]"></i>15/15 Valid
                    </span>
                    <span x-show="!checkingServer && !isCompleteClient" x-cloak class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                        Lengkapi <span x-text="missingSegmentCount"></span> kolom
                    </span>
                </div>

                <div class="flex items-center gap-2">
                    @if ($builderMode === 'verify')
                        <template x-if="runningSegment">
                            <div class="inline-flex items-center gap-1.5">
                                <span class="text-[10px] font-semibold text-slate-500">Running:</span>
                                <select x-model="values[runningSegment.key]"
                                        x-effect="const v = String(values[runningSegment.key] ?? '0'); $nextTick(() => { if ($el.value !== v) { $el.value = v; } })"
                                        @change="onSegmentInput(runningSegment)"
                                        data-smart-search="false"
                                        class="px-2 py-1 text-[11px] font-mono font-bold border border-slate-300 rounded-lg bg-white text-slate-800 focus:ring-2 focus:ring-indigo-500">
                                    <template x-for="d in ['0','1','2','3','4','5','6','7','8','9']" :key="d">
                                        <option :value="d"
                                                :selected="String(values[runningSegment.key] ?? '') === String(d)"
                                                x-text="runningInfo && runningInfo.used_digits && runningInfo.used_digits.includes(d) ? `${d} (Terpakai)` : `${d}${runningInfo && runningInfo.suggested === d ? ' (Saran)' : ''}`"></option>
                                    </template>
                                </select>
                            </div>
                        </template>
                    @else
                        <button type="button"
                                @click="checkServerPreview(true)"
                                :disabled="!isPrefix14Complete || checkingServer"
                                class="px-2.5 py-1 rounded-lg bg-white hover:bg-slate-100 disabled:opacity-40 text-slate-700 border border-slate-300 text-[10px] font-semibold transition inline-flex items-center gap-1 cursor-pointer">
                            <i class="fa-solid fa-wand-magic-sparkles text-indigo-600 text-[9px]"></i>
                            <span>Cek Running</span>
                        </button>
                    @endif

                    <button type="button"
                            @click="copyPreviewCode()"
                            :disabled="!isCompleteClient"
                            class="px-2 py-1 rounded-lg bg-white hover:bg-slate-100 disabled:opacity-40 text-slate-600 border border-slate-200 text-[10px] font-semibold transition inline-flex items-center gap-1 cursor-pointer"
                            title="Salin kode 15 karakter">
                        <i class="fa-regular fa-copy text-[10px]"></i>
                        <span>Copy</span>
                    </button>
                </div>
            </div>

            {{-- Strip Tipografi Monokrom Terbagi Garis Halus (Zero Warna Pelangi & Zero Teks Terpotong) --}}
            <div class="overflow-x-auto">
                <div class="inline-flex sm:flex w-full rounded-lg border border-slate-200 bg-white divide-x divide-slate-200 overflow-hidden">
                    <template x-for="seg in previewSegments" :key="seg.key">
                        <div class="flex-1 min-w-[56px] px-2 py-2 text-center transition"
                             :class="seg.colorClass"
                             :title="`${seg.label} (Posisi ${seg.start}${seg.end > seg.start ? '–' + seg.end : ''})`">
                            <div class="font-mono font-bold text-sm tracking-wider leading-none" x-text="seg.display"></div>
                            <div class="text-[10px] mt-1 leading-none whitespace-nowrap"
                                 :class="seg.valid ? 'text-slate-500 font-medium' : 'text-amber-700 font-semibold'"
                                 x-text="seg.shortLabel"></div>
                        </div>
                    </template>
                </div>
            </div>

            @if ($builderMode === 'simulator')
                <div class="flex items-center justify-between gap-2 pt-1 text-xs">
                    <span class="text-[11px] text-slate-500">Hasil Gabungan:</span>
                    <span class="font-mono font-extrabold text-sm tracking-[0.14em]"
                          :class="isCompleteClient ? 'text-[#0a2342]' : 'text-slate-400'"
                          x-text="assembledCode || '_______________'"></span>
                </div>
            @endif
        </div>

        {{-- Grid Input Lengkap Khusus Mode Simulator Admin Panel --}}
        @if ($builderMode === 'simulator')
            <div x-show="activeStructure" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                <template x-for="seg in editableSegments" :key="`${levelCode}_${subAssemblyCode}_${seg.key}`">
                    <div class="p-2.5 rounded-xl border bg-white"
                         :class="seg.type === 'fixed_zero' ? 'border-slate-200 bg-slate-50/70' : 'border-slate-200/90'">
                        <div class="flex items-center justify-between gap-1 mb-1">
                            <label class="text-[10px] font-bold text-slate-700 truncate">
                                <span x-text="seg.label"></span>
                                <span x-show="seg.unit" class="text-indigo-600 font-mono" x-text="`(${seg.unit})`"></span>
                                <span x-show="seg.type !== 'fixed_zero'" class="text-rose-500">*</span>
                            </label>
                            <span class="px-1.5 py-0.2 rounded bg-slate-100 text-slate-500 font-mono text-[9px] font-bold shrink-0"
                                  x-text="seg.start === seg.end ? `Pos ${seg.start}` : `Pos ${seg.start}-${seg.end}`"></span>
                        </div>

                        <template x-if="seg.type === 'master'">
                            <div>
                                <select x-model="values[seg.key]"
                                        x-effect="const v = String(values[seg.key] || ''); const _n = getMasterOptions(seg).length; $nextTick(() => { if ($el.value !== v) { $el.value = v; } })"
                                        @change="onSegmentInput(seg)"
                                        :disabled="Boolean(seg.depends_on && !getParentValue(seg))"
                                        class="w-full px-2.5 py-1.5 text-xs font-semibold border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-400 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                                    <option value=""
                                            x-text="seg.depends_on && !getParentValue(seg)
                                                ? `-- Pilih ${getParentSegmentLabel(seg)} dahulu --`
                                                : `-- Pilih ${seg.label} --`"></option>
                                    <template x-for="opt in getMasterOptions(seg)" :key="`${opt.code}_${opt.parent_code || 'all'}`">
                                        <option :value="opt.code"
                                                :selected="String(values[seg.key] || '') === String(opt.code)"
                                                x-text="`[${opt.code}] ${opt.name}`"></option>
                                    </template>
                                </select>
                            </div>
                        </template>

                        <template x-if="seg.type === 'number_padded'">
                            <div class="flex items-center gap-1.5">
                                <input type="text"
                                       inputmode="numeric"
                                       x-model="values[seg.key]"
                                       @input="onSegmentInput(seg)"
                                       :maxlength="seg.length"
                                       :placeholder="`0–${'9'.repeat(seg.length)}`"
                                       class="w-full px-2.5 py-1.5 text-xs font-mono font-bold border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500">
                                <span class="px-2 py-1 rounded-lg bg-slate-100 border border-slate-200 font-mono text-[10px] font-bold text-slate-700 shrink-0"
                                      x-text="formatSegmentValue(seg).display"></span>
                            </div>
                        </template>

                        <template x-if="seg.type === 'fixed_zero'">
                            <div class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-slate-100 border border-dashed border-slate-300">
                                <span class="font-mono font-bold text-xs text-slate-600 tracking-widest" x-text="'0'.repeat(seg.length)"></span>
                                <span class="text-[9px] font-semibold text-slate-500 uppercase">Auto</span>
                            </div>
                        </template>

                        <template x-if="seg.type === 'running'">
                            <select x-model="values[seg.key]"
                                    x-effect="const v = String(values[seg.key] ?? '0'); $nextTick(() => { if ($el.value !== v) { $el.value = v; } })"
                                    @change="onSegmentInput(seg)"
                                    class="w-full px-2.5 py-1.5 text-xs font-mono font-bold border border-slate-300 rounded-lg bg-white focus:ring-2 focus:ring-indigo-500">
                                <template x-for="d in ['0','1','2','3','4','5','6','7','8','9']" :key="d">
                                    <option :value="d"
                                            :selected="String(values[seg.key] ?? '') === String(d)"
                                            x-text="runningInfo && runningInfo.used_digits && runningInfo.used_digits.includes(d) ? `${d} (Sudah Terpakai)` : `${d}${runningInfo && runningInfo.suggested === d ? ' (Disarankan)' : ''}`"></option>
                                </template>
                            </select>
                        </template>
                    </div>
                </template>
            </div>
        @endif

        {{-- Pesan jika struktur belum aktif --}}
        <div x-show="!activeStructure" x-cloak class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
            <i class="fa-solid fa-triangle-exclamation text-amber-600 mr-1.5"></i>
            Pilih <strong>Tipe Sub Assembly</strong> terlebih dahulu untuk menampilkan struktur kode Level 2.
        </div>

        {{-- Banner Feedback Kontekstual (Hanya Muncul Saat Ada Error / Bentrok Running Number) --}}
        <div x-show="serverError" x-cloak class="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-[11px] text-rose-800 font-semibold flex items-start gap-2">
            <i class="fa-solid fa-circle-exclamation text-rose-600 mt-0.5 shrink-0"></i>
            <span x-text="serverError"></span>
        </div>

        <div x-show="appliedFeedback" x-cloak class="p-2 rounded-xl bg-emerald-50 border border-emerald-200 text-[11px] text-emerald-800 font-semibold flex items-center gap-2">
            <i class="fa-solid fa-circle-check text-emerald-600 shrink-0"></i>
            <span x-text="appliedFeedback"></span>
        </div>

        <div x-show="runningInfo && runningInfo.exhausted" x-cloak class="p-2.5 rounded-xl bg-amber-50 border border-amber-300 text-[11px] text-amber-950 font-semibold flex items-start gap-2">
            <i class="fa-solid fa-triangle-exclamation text-amber-600 mt-0.5 shrink-0"></i>
            <span x-text="runningInfo ? runningInfo.warning : ''"></span>
        </div>

        <div x-show="runningInfo && runningInfo.used_digits && runningInfo.used_digits.length > 0 && !runningInfo.exhausted"
             x-cloak
             class="p-2.5 rounded-xl bg-sky-50/80 border border-sky-200 text-[11px] text-sky-900 space-y-1">
            <div class="flex flex-wrap items-center justify-between gap-1.5">
                <span>
                    <i class="fa-solid fa-circle-info text-sky-600 mr-1"></i>
                    Prefix <span class="font-mono font-bold" x-text="runningInfo?.prefix14"></span> sudah memakai digit:
                    <span class="font-mono font-bold text-rose-700" x-text="(runningInfo?.used_digits || []).join(', ')"></span>
                </span>
                <span class="font-mono text-[10px] font-bold text-emerald-800">
                    Disarankan: <span x-text="runningInfo?.suggested"></span>
                </span>
            </div>
            <div x-show="runningInfo?.exact_matches?.length > 0" class="flex flex-wrap gap-1.5 pt-0.5">
                <template x-for="m in (runningInfo?.exact_matches || [])" :key="`${m.source}_${m.code}`">
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-white border border-sky-200 text-[10px] text-slate-700">
                        <span class="font-mono font-bold text-slate-900" x-text="m.code"></span>
                        <span class="text-slate-400">&bull;</span>
                        <span class="truncate max-w-[160px]" x-text="m.name"></span>
                    </span>
                </template>
            </div>
        </div>
    </div>
</div>
