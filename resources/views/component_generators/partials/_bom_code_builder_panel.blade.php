{{-- SHARED PARTIAL: Interactive BoM ID Number Builder (15 Karakter — Standar PT Hydraxle Perkasa) --}}
{{-- Dipakai bersama oleh Admin Tab 5 (mode='simulator') dan Tahap 2 Verifikasi Engineering (mode='verify') --}}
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
     class="rounded-2xl border {{ $builderMode === 'verify' ? 'border-indigo-200/90 bg-gradient-to-br from-indigo-50/50 via-white to-slate-50/70' : 'border-slate-200/90 bg-white shadow-sm' }} overflow-hidden">

    {{-- Header Panel --}}
    <div class="px-4 py-3 {{ $builderMode === 'verify' ? 'bg-indigo-950 text-white' : 'bg-[#0a2342] text-white' }} flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2 min-w-0">
            <span class="w-7 h-7 rounded-lg bg-amber-400 text-slate-950 flex items-center justify-center text-xs shrink-0 shadow-xs">
                <i class="fa-solid fa-barcode"></i>
            </span>
            <div class="min-w-0">
                <h4 class="text-xs font-extrabold tracking-wide leading-tight">
                    {{ $builderMode === 'verify' ? 'Generator ID Number BoM (15 Karakter)' : 'Simulator Live Generator ID Number BoM (15 Karakter)' }}
                </h4>
                <p class="text-[10px] text-slate-300 truncate">
                    Standar PT Hydraxle Perkasa &bull; Configuration-Driven (Level 1 Assembly, Level 2 Sub Assembly Dinamis, Level 3 Component)
                </p>
            </div>
        </div>
        <div class="flex items-center gap-1.5 shrink-0">
            <span class="px-2 py-0.5 rounded-full text-[10px] font-black font-mono"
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

    <div class="p-4 space-y-3.5">
        {{-- 1. Pilih Level BoM (A / S / C) & Khusus Level 2 Pilih Sub Assembly --}}
        <div class="grid grid-cols-1 {{ $builderMode === 'verify' ? 'md:grid-cols-12' : 'lg:grid-cols-12' }} gap-3 items-end">
            <div class="md:col-span-7 lg:col-span-7">
                <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                    1. Pilih Level BoM <span class="text-rose-500">*</span>
                </label>
                <div class="grid grid-cols-3 gap-1.5">
                    <template x-for="lvl in levels" :key="lvl.code">
                        <button type="button"
                                @click="selectLevel(lvl.code)"
                                :class="levelCode === lvl.code
                                    ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                                    : 'bg-white text-slate-700 border-slate-300 hover:border-indigo-400 hover:bg-indigo-50/40'"
                                class="px-2.5 py-2 rounded-xl border text-left transition cursor-pointer">
                            <div class="flex items-center justify-between gap-1">
                                <span class="font-mono font-black text-xs" x-text="lvl.code"></span>
                                <span class="text-[9px] font-bold uppercase px-1.5 py-0.2 rounded"
                                      :class="levelCode === lvl.code ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500'"
                                      x-text="lvl.dynamic_sa ? 'Dinamis' : 'Statis'"></span>
                            </div>
                            <div class="text-[10px] font-semibold truncate mt-0.5" x-text="lvl.short"></div>
                        </button>
                    </template>
                </div>
            </div>

            {{-- Selector Sub Assembly Khusus Level 2 (S) --}}
            <div x-show="levelCode === 'S'" x-cloak class="md:col-span-5 lg:col-span-5">
                <label class="block text-[10px] font-extrabold uppercase tracking-wider text-violet-700 mb-1.5">
                    2. Tipe Sub Assembly (Menentukan Struktur Dinamis) <span class="text-rose-500">*</span>
                </label>
                <select x-model="subAssemblyCode"
                        @change="onSubAssemblyChange()"
                        class="w-full px-3 py-2 text-xs font-semibold border border-violet-300 rounded-xl bg-violet-50/40 text-slate-900 focus:ring-2 focus:ring-violet-500 focus:border-violet-500">
                    <option value="">-- Pilih Tipe Sub Assembly --</option>
                    <template x-for="sa in level2SubAssemblies" :key="sa.code">
                        <option :value="sa.code" x-text="`[${sa.code}] ${sa.name}`"></option>
                    </template>
                </select>
            </div>

            {{-- Info Struktur Statis untuk Level 1 & 3 --}}
            <div x-show="levelCode !== 'S'" class="md:col-span-5 lg:col-span-5">
                <div class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-[11px] text-slate-600">
                    <div class="font-bold text-slate-800 flex items-center gap-1.5">
                        <i class="fa-solid fa-ruler-horizontal text-indigo-500 text-[10px]"></i>
                        <span x-text="activeStructure ? activeStructure.name : 'Struktur belum tersedia'"></span>
                    </div>
                    <p class="text-[10px] text-slate-500 mt-0.5 truncate" x-text="activeStructure ? activeStructure.description : ''"></p>
                </div>
            </div>
        </div>

        {{-- 2. Live 15-Character Visual Preview Ruler --}}
        <div class="p-3 rounded-xl bg-slate-950 text-white space-y-2 shadow-inner">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">
                    Preview ID Number Real-Time (Tepat 15 Karakter)
                </div>
                <div class="flex items-center gap-2">
                    <span x-show="checkingServer" x-cloak class="text-[10px] text-amber-300 font-semibold inline-flex items-center gap-1">
                        <i class="fa-solid fa-spinner fa-spin text-[9px]"></i>
                        <span>Cek Running Number &amp; Validasi...</span>
                    </span>
                    <span x-show="!checkingServer && serverResult" x-cloak class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-400/40">
                        <i class="fa-solid fa-circle-check mr-1"></i>Tervalidasi Server (15/15)
                    </span>
                </div>
            </div>

            {{-- Deretan Segmen Berwarna + Posisi --}}
            <div class="flex flex-wrap items-stretch gap-1.5">
                <template x-for="seg in previewSegments" :key="seg.key">
                    <div class="rounded-lg border px-2 py-1 text-center min-w-[44px]"
                         :class="seg.colorClass"
                         :title="`${seg.label} (Posisi ${seg.start}${seg.end > seg.start ? '–' + seg.end : ''})`">
                        <div class="font-mono font-black text-sm tracking-widest leading-tight" x-text="seg.display"></div>
                        <div class="text-[8px] opacity-85 font-semibold leading-tight mt-0.5 truncate max-w-[92px]"
                             x-text="`${seg.start}${seg.end > seg.start ? '-' + seg.end : ''} ${seg.label}`"></div>
                    </div>
                </template>
            </div>

            {{-- String Gabungan 15 Karakter + Tombol Aksi Cepat --}}
            <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-white/10">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="text-[10px] text-slate-400 font-semibold">Hasil:</span>
                    <span class="font-mono font-black text-base sm:text-lg tracking-[0.14em]"
                          :class="isCompleteClient ? 'text-amber-300' : 'text-slate-500'"
                          x-text="assembledCode || '_______________'"></span>
                </div>
                <div class="flex items-center flex-wrap gap-1.5">
                    <button type="button"
                            @click="checkServerPreview(true)"
                            :disabled="!isPrefix14Complete || checkingServer"
                            class="px-2.5 py-1 rounded-lg bg-white/10 hover:bg-white/20 disabled:opacity-40 text-white text-[10px] font-bold transition inline-flex items-center gap-1 cursor-pointer">
                        <i class="fa-solid fa-wand-magic-sparkles text-amber-300 text-[9px]"></i>
                        <span>Cek Running Otomatis</span>
                    </button>
                    <button type="button"
                            @click="copyPreviewCode()"
                            :disabled="!isCompleteClient"
                            class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 disabled:opacity-40 text-slate-200 border border-slate-700 text-[10px] font-bold transition inline-flex items-center gap-1 cursor-pointer">
                        <i class="fa-regular fa-copy text-[9px]"></i>
                        <span>Copy</span>
                    </button>
                    @if ($builderMode === 'verify')
                        <button type="button"
                                @click="applyToTarget()"
                                :disabled="!isCompleteClient || checkingServer"
                                class="px-3 py-1 rounded-lg bg-emerald-400 hover:bg-emerald-300 disabled:opacity-40 text-slate-950 text-[11px] font-black shadow-xs transition inline-flex items-center gap-1 cursor-pointer">
                            <i class="fa-solid fa-check text-[10px]"></i>
                            <span>Terapkan ke Kode Final</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>

        {{-- 3. Field Input Dinamis Berdasarkan Struktur Aktif (Zero Hardcode) --}}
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

                    {{-- Tipe: Master Data Dropdown (Mendukung Filter Induk) --}}
                    <template x-if="seg.type === 'master'">
                        <div>
                            <select x-model="values[seg.key]"
                                    @change="onSegmentInput(seg)"
                                    :disabled="Boolean(seg.depends_on && !getParentValue(seg))"
                                    class="w-full px-2.5 py-1.5 text-xs font-semibold border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-400 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                                <option value=""
                                        x-text="seg.depends_on && !getParentValue(seg)
                                            ? `-- Pilih ${getParentSegmentLabel(seg)} dahulu --`
                                            : `-- Pilih ${seg.label} --`"></option>
                                <template x-for="opt in getMasterOptions(seg)" :key="`${opt.code}_${opt.parent_code || 'all'}`">
                                    <option :value="opt.code"
                                            x-text="`[${opt.code}] ${opt.name}`"></option>
                                </template>
                            </select>
                            <p x-show="seg.depends_on && getParentValue(seg)" class="text-[9px] text-slate-400 mt-0.5">
                                Tersaring untuk induk: <span class="font-mono font-bold text-indigo-600" x-text="getParentValue(seg)"></span>
                            </p>
                        </div>
                    </template>

                    {{-- Tipe: Number Padded (Leading Zero) --}}
                    <template x-if="seg.type === 'number_padded'">
                        <div>
                            <div class="flex items-center gap-1.5">
                                <input type="text"
                                       inputmode="numeric"
                                       x-model="values[seg.key]"
                                       @input="onSegmentInput(seg)"
                                       :maxlength="seg.length"
                                       :placeholder="`0 - ${'9'.repeat(seg.length)}`"
                                       class="w-full px-2.5 py-1.5 text-xs font-mono font-bold border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                                <span class="px-2 py-1 rounded-lg bg-indigo-50 border border-indigo-200 font-mono text-[10px] font-black text-indigo-700 shrink-0"
                                      x-text="formatSegmentValue(seg).display"></span>
                            </div>
                            <p class="text-[9px] text-slate-400 mt-0.5">
                                Otomatis <em>leading zero</em> (<span x-text="seg.length"></span> digit<span x-show="seg.unit" x-text="`, satuan ${seg.unit}`"></span>).
                            </p>
                        </div>
                    </template>

                    {{-- Tipe: Fixed Zero (Otomatis 0000...) --}}
                    <template x-if="seg.type === 'fixed_zero'">
                        <div class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-slate-100 border border-dashed border-slate-300">
                            <span class="font-mono font-black text-xs text-slate-700 tracking-widest" x-text="'0'.repeat(seg.length)"></span>
                            <span class="text-[9px] font-bold text-slate-500 uppercase">Auto Sistem</span>
                        </div>
                    </template>

                    {{-- Tipe: Running Number (0-9) --}}
                    <template x-if="seg.type === 'running'">
                        <div>
                            <div class="flex items-center gap-1.5">
                                <select x-model="values[seg.key]"
                                        @change="onSegmentInput(seg)"
                                        class="w-full px-2.5 py-1.5 text-xs font-mono font-bold border border-slate-300 rounded-lg bg-white focus:ring-2 focus:ring-indigo-500">
                                    <template x-for="d in ['0','1','2','3','4','5','6','7','8','9']" :key="d">
                                        <option :value="d"
                                                x-text="runningInfo && runningInfo.used_digits && runningInfo.used_digits.includes(d) ? `${d} (Sudah Terpakai)` : `${d}${runningInfo && runningInfo.suggested === d ? ' (Disarankan)' : ''}`"></option>
                                    </template>
                                </select>
                            </div>
                            <p class="text-[9px] text-slate-400 mt-0.5">
                                Digit 0–9. Klik <strong>Cek Running Otomatis</strong> untuk cek bentrok DB.
                            </p>
                        </div>
                    </template>
                </div>
            </template>
        </div>

        {{-- Pesan jika struktur belum aktif --}}
        <div x-show="!activeStructure" x-cloak class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
            <i class="fa-solid fa-triangle-exclamation text-amber-600 mr-1.5"></i>
            Pilih <strong>Tipe Sub Assembly</strong> untuk memuat struktur dinamis Level 2, atau pastikan konfigurasi struktur aktif di Pengaturan Generator Komponen.
        </div>

        {{-- 4. Banner Feedback: Error Validasi, Peringatan Running Exhausted, atau Info Prefix Eksisting --}}
        <div x-show="serverError" x-cloak class="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-[11px] text-rose-800 font-semibold flex items-start gap-2">
            <i class="fa-solid fa-circle-exclamation text-rose-600 mt-0.5 shrink-0"></i>
            <span x-text="serverError"></span>
        </div>

        <div x-show="appliedFeedback" x-cloak class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-[11px] text-emerald-800 font-bold flex items-center gap-2">
            <i class="fa-solid fa-circle-check text-emerald-600 shrink-0"></i>
            <span x-text="appliedFeedback"></span>
        </div>

        <div x-show="runningInfo && runningInfo.exhausted" x-cloak class="p-2.5 rounded-xl bg-amber-50 border border-amber-300 text-[11px] text-amber-950 font-semibold flex items-start gap-2">
            <i class="fa-solid fa-triangle-exclamation text-amber-600 mt-0.5 shrink-0"></i>
            <span x-text="runningInfo ? runningInfo.warning : ''"></span>
        </div>

        <div x-show="runningInfo && runningInfo.used_digits && runningInfo.used_digits.length > 0 && !runningInfo.exhausted"
             x-cloak
             class="p-2.5 rounded-xl bg-sky-50 border border-sky-200 text-[11px] text-sky-900 space-y-1">
            <div class="flex flex-wrap items-center justify-between gap-1.5 font-semibold">
                <span>
                    <i class="fa-solid fa-circle-info text-sky-600 mr-1"></i>
                    Prefix <span class="font-mono font-bold" x-text="runningInfo?.prefix14"></span> sudah memakai digit:
                    <span class="font-mono font-bold text-rose-700" x-text="(runningInfo?.used_digits || []).join(', ')"></span>
                </span>
                <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300 font-mono text-[10px] font-bold">
                    Saran Running: <span x-text="runningInfo?.suggested"></span>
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
