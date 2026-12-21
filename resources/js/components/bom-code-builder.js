/**
 * Configuration-Driven BoM ID Number Generator (15 Karakter — Standar PT Hydraxle Perkasa)
 * Digunakan bersama oleh:
 * 1) Admin Panel -> Pengaturan Generator Komponen (Tab 3: Simulator Live & Editor Struktur Segmen)
 * 2) Generator Komponen -> Tahap 2 Verifikasi Engineering (_modal_verify.blade.php)
 */

const SEGMENT_BADGE_COLORS = [
    'bg-slate-800 text-amber-300 border-slate-700',
    'bg-indigo-600 text-white border-indigo-700',
    'bg-violet-600 text-white border-violet-700',
    'bg-sky-600 text-white border-sky-700',
    'bg-teal-600 text-white border-teal-700',
    'bg-emerald-600 text-white border-emerald-700',
    'bg-amber-500 text-slate-950 border-amber-600',
    'bg-rose-600 text-white border-rose-700',
];

function shortSegmentLabel(seg) {
    if (!seg) return '';
    const key = String(seg.key || '').toLowerCase();
    const unit = seg.unit ? ` (${seg.unit})` : '';
    const map = {
        level: 'Level',
        karoseri: 'Karoseri',
        sub_assembly: 'Sub Assy',
        body: 'Body',
        material: 'Material',
        hydraulic: 'Hidrolik',
        extra_material: 'Mat. Tamb',
        chassis: 'Chassis',
        variant: 'Varian',
        special_char: 'Spesial',
        length: `P${unit}`,
        width: `L${unit}`,
        thickness: `T${unit}`,
        fixed_zeros: 'Nol Tetap',
        running: 'Run',
    };
    return map[key] || seg.label || seg.key || '';
}

function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
}

function resolveSharedConfig(passedConfig) {
    if (passedConfig && typeof passedConfig === 'object' && Array.isArray(passedConfig.structures)) {
        return passedConfig;
    }
    const domHolder = document.getElementById('cg-bom-shared-config');
    if (domHolder && domHolder.dataset.bomConfig) {
        try {
            const parsed = JSON.parse(domHolder.dataset.bomConfig);
            if (parsed && Array.isArray(parsed.structures)) {
                return parsed;
            }
        } catch (e) {}
    }
    if (window.__hpkBomBuilderConfig && typeof window.__hpkBomBuilderConfig === 'object') {
        return window.__hpkBomBuilderConfig;
    }
    return {
        total_length: 15,
        levels: [],
        groups: {},
        segment_types: {},
        masters: {},
        structures: [],
    };
}

function resolveSharedPreviewUrl(passedUrl) {
    if (passedUrl) return passedUrl;
    const domHolder = document.getElementById('cg-bom-shared-config');
    if (domHolder && domHolder.dataset.bomPreviewUrl) {
        return domHolder.dataset.bomPreviewUrl;
    }
    return window.__hpkBomPreviewUrl || '';
}

export function hpkBomCodeBuilder(options = {}) {
    const cfg = resolveSharedConfig(options.config);
    const prefill = options.prefill && typeof options.prefill === 'object' ? options.prefill : {};
    const initialLevel = String(prefill.level_code || options.defaultLevel || 'C').toUpperCase();
    const initialSa = String(prefill.sub_assembly_code || options.defaultSubAssembly || '').toUpperCase();

    const initialResult = prefill.initial_result && typeof prefill.initial_result === 'object' ? prefill.initial_result : null;
    const stage1Keys = Array.isArray(prefill.stage1_prefilled_keys) ? prefill.stage1_prefilled_keys : [];
    const stage1RawMm = prefill.stage1_raw_mm && typeof prefill.stage1_raw_mm === 'object' ? prefill.stage1_raw_mm : {};

    return {
        config: cfg,
        previewUrl: resolveSharedPreviewUrl(options.previewUrl),
        excludeItemId: options.excludeItemId || null,
        mode: options.mode || 'simulator', // 'simulator' | 'verify'
        prefill,
        stage1PrefilledKeys: stage1Keys,
        stage1RawMm,
        showPrefilledEditor: false,

        levelCode: ['A', 'S', 'C'].includes(initialLevel) ? initialLevel : 'C',
        subAssemblyCode: initialSa,
        values: Object.assign({}, prefill.values || {}),
        manualTouched: {},

        // Server validation & running number check state
        checkingServer: false,
        serverResult: initialResult,
        serverError: '',
        serverFieldErrors: {},
        runningInfo: initialResult ? initialResult.running_info || null : null,
        appliedFeedback: '',
        checkDebounceTimer: null,
        checkAbortController: null,

        init() {
            // Pastikan untuk Level 2 ada Sub Assembly terpilih jika tersedia di struktur aktif
            if (this.levelCode === 'S' && !this.activeStructure) {
                const firstL2 = this.level2SubAssemblies[0];
                if (firstL2) {
                    this.subAssemblyCode = firstL2.code;
                }
            }
            this.syncStructureDefaults(false);

            // Jika mode verify dan prefix 14 char sudah lengkap namun belum ada hasil dari backend, langsung cek otomatis
            if (this.mode === 'verify' && !this.serverResult && this.isPrefix14Complete) {
                this.checkServerPreview(true);
            }
        },

        get levels() {
            return Array.isArray(this.config.levels) ? this.config.levels : [];
        },

        get structures() {
            return Array.isArray(this.config.structures) ? this.config.structures : [];
        },

        get masters() {
            return this.config.masters && typeof this.config.masters === 'object' ? this.config.masters : {};
        },

        get level2SubAssemblies() {
            const saMasters = Array.isArray(this.masters.sub_assembly) ? this.masters.sub_assembly : [];
            const activeL2Codes = new Set(
                this.structures
                    .filter((s) => s.level_code === 'S' && s.sub_assembly_code)
                    .map((s) => String(s.sub_assembly_code).toUpperCase())
            );
            const result = [];
            saMasters.forEach((m) => {
                const code = String(m.code || '').toUpperCase();
                if (activeL2Codes.has(code)) {
                    result.push({ code, name: m.name, description: m.description || '' });
                }
            });
            // Sertakan struktur Level 2 yang mungkin punya SA di luar master aktif
            this.structures
                .filter((s) => s.level_code === 'S' && s.sub_assembly_code)
                .forEach((s) => {
                    const code = String(s.sub_assembly_code).toUpperCase();
                    if (!result.some((r) => r.code === code)) {
                        result.push({ code, name: s.name, description: s.description || '' });
                    }
                });
            return result;
        },

        get activeStructure() {
            if (this.levelCode === 'S') {
                const sa = String(this.subAssemblyCode || '').toUpperCase();
                if (!sa) return null;
                return (
                    this.structures.find(
                        (s) => s.level_code === 'S' && String(s.sub_assembly_code || '').toUpperCase() === sa
                    ) || null
                );
            }
            return (
                this.structures.find(
                    (s) => s.level_code === this.levelCode && (!s.sub_assembly_code || s.sub_assembly_code === '')
                ) || null
            );
        },

        get activeSegments() {
            return this.activeStructure && Array.isArray(this.activeStructure.segments)
                ? this.activeStructure.segments
                : [];
        },

        get editableSegments() {
            return this.activeSegments.filter((seg) => seg.type !== 'fixed');
        },

        isStage1ProvidedSegment(seg) {
            if (!seg || this.mode !== 'verify') return false;
            if (seg.type === 'fixed' || seg.type === 'fixed_zero' || seg.type === 'running') return false;
            return this.stage1PrefilledKeys.includes(seg.key);
        },

        /**
         * Khusus mode verify: segmen yang BELUM tersedia di Langkah 1 (wajib dilengkapi Engineering)
         * seperti Tipe Body, Hidrolik, Material Tambahan, Chassis, Varian, Karakter Spesial,
         * atau segmen Langkah 1 yang tidak terpetakan otomatis (mis. bahan custom).
         */
        get engineeringRequiredSegments() {
            if (this.mode !== 'verify') {
                return this.editableSegments;
            }
            return this.editableSegments.filter((seg) => {
                if (seg.type === 'fixed_zero' || seg.type === 'running') return false;
                return !this.stage1PrefilledKeys.includes(seg.key);
            });
        },

        /**
         * Khusus mode verify: segmen yang sudah otomatis terisi dari Langkah 1 (ditampilkan ringkas sebagai chip hijau
         * dan tetap dapat dibuka lewat tombol "Sesuaikan Segmen" jika Engineering ingin mengubah).
         */
        get stage1AutoSegments() {
            if (this.mode !== 'verify') return [];
            return this.editableSegments.filter((seg) => {
                if (seg.type === 'fixed_zero' || seg.type === 'running') return false;
                return this.stage1PrefilledKeys.includes(seg.key);
            });
        },

        get fixedZeroSegments() {
            return this.editableSegments.filter((seg) => seg.type === 'fixed_zero');
        },

        get runningSegment() {
            return this.editableSegments.find((seg) => seg.type === 'running') || null;
        },

        getSegmentChipLabel(seg) {
            if (!seg) return '';
            const formatted = this.formatSegmentValue(seg);
            if (!formatted.valid) return 'Belum diisi';
            if (seg.type === 'master') {
                const opts = this.getMasterOptions(seg);
                const found = opts.find((o) => String(o.code).toUpperCase() === formatted.value);
                return found ? `[${found.code}] ${found.name}` : formatted.value;
            }
            if (seg.type === 'number_padded') {
                const rawMm = this.stage1RawMm[seg.key];
                const unitStr = seg.unit ? ` ${seg.unit}` : '';
                if (rawMm && seg.unit === 'cm') {
                    return `${formatted.display}${unitStr} (${rawMm} mm)`;
                }
                return `${formatted.display}${unitStr}`;
            }
            return formatted.display;
        },

        getDimensionOriginHint(seg) {
            if (!seg || seg.type !== 'number_padded') return '';
            const rawMm = this.stage1RawMm[seg.key];
            if (!rawMm) return '';
            if (seg.unit === 'cm') {
                const cur = this.values[seg.key];
                return `Dari Langkah 1: ${rawMm} mm → ${cur !== '' && cur !== undefined ? cur : '0'} cm`;
            }
            return `Dari Langkah 1: ${rawMm} mm`;
        },

        selectLevel(code) {
            const next = String(code || 'C').toUpperCase();
            if (!['A', 'S', 'C'].includes(next)) return;
            this.levelCode = next;

            if (next === 'S') {
                // Jika subAssemblyCode kosong / belum cocok struktur Level 2, coba ambil dari values.sub_assembly atau default pertama
                const candidateSa = String(this.subAssemblyCode || this.values.sub_assembly || '').toUpperCase();
                const hasMatch = this.level2SubAssemblies.some((sa) => sa.code === candidateSa);
                if (hasMatch) {
                    this.subAssemblyCode = candidateSa;
                } else if (this.level2SubAssemblies.length > 0) {
                    this.subAssemblyCode = this.level2SubAssemblies[0].code;
                }
            }

            this.syncStructureDefaults(true);
            this.resetServerStatus();
            this.scheduleAutoCheck();
        },

        onSubAssemblyChange() {
            this.subAssemblyCode = String(this.subAssemblyCode || '').toUpperCase();
            this.syncStructureDefaults(true);
            this.resetServerStatus();
            this.scheduleAutoCheck();
        },

        syncStructureDefaults(reapplyDimensions = false) {
            const segs = this.activeSegments;
            const dimsCm = this.prefill.dimensions_cm || {};
            const dimsMm = this.prefill.dimensions_mm || {};

            segs.forEach((seg) => {
                const key = seg.key;
                if (seg.type === 'fixed') {
                    this.values[key] = String(seg.default || '').toUpperCase();
                } else if (seg.type === 'fixed_zero') {
                    this.values[key] = '0'.repeat(Number(seg.length || 1));
                } else if (seg.type === 'running') {
                    if (this.values[key] === undefined || this.values[key] === null || this.values[key] === '') {
                        this.values[key] = String(seg.default || '0');
                    }
                } else if (seg.type === 'number_padded') {
                    // Auto-konversi dimensi dari Tahap 1 saat berpindah Level (kecuali sudah diubah manual)
                    if (
                        (reapplyDimensions || this.values[key] === undefined || this.values[key] === '') &&
                        !this.manualTouched[key]
                    ) {
                        const sourceMap = seg.unit === 'mm' ? dimsMm : dimsCm;
                        if (sourceMap && sourceMap[key] !== undefined && sourceMap[key] !== '') {
                            this.values[key] = String(sourceMap[key]);
                        }
                    }
                    if (this.values[key] === undefined) {
                        this.values[key] = '';
                    }
                } else if (seg.type === 'master') {
                    if (this.values[key] === undefined) {
                        this.values[key] = '';
                    }
                    // Validasi jika pilihan saat ini tidak lagi valid terhadap parent baru
                    const opts = this.getMasterOptions(seg);
                    const cur = String(this.values[key] || '').toUpperCase();
                    if (cur && !opts.some((o) => String(o.code).toUpperCase() === cur)) {
                        this.values[key] = '';
                    }
                }
            });
        },

        getParentValue(seg) {
            if (!seg || !seg.depends_on) return null;
            if (seg.depends_on === 'sub_assembly' && this.levelCode === 'S') {
                return String(this.subAssemblyCode || '').toUpperCase() || null;
            }
            const val = this.values[seg.depends_on];
            return val ? String(val).toUpperCase() : null;
        },

        getParentSegmentLabel(seg) {
            if (!seg || !seg.depends_on) return 'Induk';
            const parentSeg = this.activeSegments.find((s) => s.key === seg.depends_on);
            return parentSeg ? parentSeg.label : seg.depends_on;
        },

        getMasterOptions(seg) {
            if (!seg || !seg.master_group) return [];
            const all = Array.isArray(this.masters[seg.master_group]) ? this.masters[seg.master_group] : [];
            if (!seg.depends_on) return all;

            const parentVal = this.getParentValue(seg);
            if (!parentVal) return [];

            return all.filter((opt) => {
                if (opt.parent_code === null || opt.parent_code === undefined || opt.parent_code === '') {
                    return true; // Universal
                }
                return String(opt.parent_code).toUpperCase() === parentVal;
            });
        },

        onSegmentInput(seg, markTouched = true) {
            if (!seg) return;
            const key = seg.key;
            if (markTouched) {
                this.manualTouched[key] = true;
            }

            if (seg.type === 'number_padded') {
                const digitsOnly = String(this.values[key] ?? '').replace(/\D+/g, '').slice(0, Number(seg.length || 3));
                this.values[key] = digitsOnly;
            } else if (seg.type === 'running') {
                const d = String(this.values[key] ?? '').replace(/\D+/g, '').slice(0, 1);
                this.values[key] = d;
            } else if (seg.type === 'master') {
                this.values[key] = String(this.values[key] ?? '').toUpperCase();
                // Bersihkan child segment yang depends_on === key apabila pilihannya tak cocok lagi
                this.activeSegments.forEach((child) => {
                    if (child.depends_on === key) {
                        const validOpts = this.getMasterOptions(child);
                        const childVal = String(this.values[child.key] || '').toUpperCase();
                        if (childVal && !validOpts.some((o) => String(o.code).toUpperCase() === childVal)) {
                            this.values[child.key] = '';
                        }
                    }
                });
            }

            this.resetServerStatus();
            if (seg.type === 'running') {
                this.scheduleAutoCheck(false);
            } else {
                this.scheduleAutoCheck(true);
            }
        },

        formatSegmentValue(seg) {
            const len = Number(seg.length || 1);
            if (seg.type === 'fixed') {
                const v = String(seg.default || '').toUpperCase();
                return { value: v, display: v.padEnd(len, '_').slice(0, len), valid: v.length === len };
            }
            if (seg.type === 'fixed_zero') {
                const v = '0'.repeat(len);
                return { value: v, display: v, valid: true };
            }
            if (seg.type === 'master') {
                const v = String(this.values[seg.key] || '').toUpperCase();
                const opts = this.getMasterOptions(seg);
                const valid = v.length === len && opts.some((o) => String(o.code).toUpperCase() === v);
                return { value: v, display: valid ? v : '_'.repeat(len), valid };
            }
            if (seg.type === 'number_padded') {
                const raw = String(this.values[seg.key] ?? '').trim();
                if (raw === '' || !/^\d+$/.test(raw)) {
                    return { value: '', display: '_'.repeat(len), valid: false };
                }
                const num = Number(raw);
                const maxVal = Number('9'.repeat(len));
                if (Number.isNaN(num) || num < 0 || num > maxVal) {
                    return { value: '', display: '!'.repeat(len), valid: false };
                }
                const padded = String(num).padStart(len, '0');
                return { value: padded, display: padded, valid: true };
            }
            if (seg.type === 'running') {
                const raw = String(this.values[seg.key] ?? '').trim();
                const valid = /^\d$/.test(raw);
                return { value: valid ? raw : '', display: valid ? raw : '_', valid };
            }
            return { value: '', display: '_'.repeat(len), valid: false };
        },

        get previewSegments() {
            return this.activeSegments.map((seg) => {
                const formatted = this.formatSegmentValue(seg);
                let cellClass = 'bg-white text-slate-900';
                if (!formatted.valid) {
                    cellClass = 'bg-amber-50/90 text-amber-800';
                } else if (seg.type === 'fixed_zero') {
                    cellClass = 'bg-slate-50 text-slate-400';
                } else if (seg.type === 'running') {
                    cellClass = 'bg-indigo-50/60 text-indigo-800';
                }

                return {
                    key: seg.key,
                    label: seg.label,
                    shortLabel: shortSegmentLabel(seg),
                    type: seg.type,
                    start: seg.start,
                    end: seg.end,
                    length: seg.length,
                    unit: seg.unit || null,
                    value: formatted.value,
                    display: formatted.display,
                    valid: formatted.valid,
                    colorClass: cellClass,
                };
            });
        },

        get missingSegmentCount() {
            return this.previewSegments.filter((s) => !s.valid).length;
        },

        get assembledCode() {
            return this.previewSegments.map((s) => s.display).join('');
        },

        get validCharCount() {
            return this.previewSegments.reduce((acc, s) => acc + (s.valid ? Number(s.length || 0) : 0), 0);
        },

        get isPrefix14Complete() {
            const nonRunning = this.previewSegments.filter((s) => s.type !== 'running');
            if (nonRunning.length === 0) return false;
            return nonRunning.every((s) => s.valid);
        },

        get isCompleteClient() {
            const expected = Number(this.activeStructure?.total_length || 15);
            return (
                this.activeStructure !== null &&
                this.previewSegments.length > 0 &&
                this.previewSegments.every((s) => s.valid) &&
                this.assembledCode.length === expected &&
                /^[A-Z0-9]{15}$/.test(this.assembledCode)
            );
        },

        resetServerStatus() {
            this.serverResult = null;
            this.serverError = '';
            this.serverFieldErrors = {};
            this.appliedFeedback = '';
        },

        scheduleAutoCheck(autoRunning = true) {
            clearTimeout(this.checkDebounceTimer);
            if (!this.previewUrl || !this.isPrefix14Complete) {
                this.runningInfo = null;
                return;
            }
            this.checkDebounceTimer = setTimeout(() => {
                this.checkServerPreview(autoRunning);
            }, 250);
        },

        async checkServerPreview(autoRunning = false) {
            if (!this.previewUrl || !this.activeStructure) return null;

            if (this.checkAbortController) {
                try {
                    this.checkAbortController.abort();
                } catch (e) {}
            }
            const controller = new AbortController();
            this.checkAbortController = controller;

            this.checkingServer = true;
            this.serverError = '';
            this.serverFieldErrors = {};

            // Kumpulkan hanya segmen milik struktur aktif
            const payloadSegments = {};
            this.activeSegments.forEach((seg) => {
                payloadSegments[seg.key] = this.values[seg.key] ?? '';
            });

            try {
                const res = await fetch(this.previewUrl, {
                    method: 'POST',
                    signal: controller.signal,
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                    body: JSON.stringify({
                        level_code: this.levelCode,
                        sub_assembly_code: this.levelCode === 'S' ? this.subAssemblyCode : null,
                        segments: payloadSegments,
                        auto_running: Boolean(autoRunning),
                        exclude_item_id: this.excludeItemId,
                    }),
                });

                const data = await res.json().catch(() => ({}));
                if (controller.signal.aborted) return null;

                if (!res.ok) {
                    this.serverResult = null;
                    if (data.errors && typeof data.errors === 'object') {
                        this.serverFieldErrors = data.errors;
                        const firstMsg = Object.values(data.errors).flat()[0];
                        this.serverError = firstMsg || data.message || 'Validasi struktur kode gagal.';
                    } else {
                        this.serverError = data.message || 'Gagal memvalidasi ID Number BoM di server.';
                    }
                    return null;
                }

                const result = data.result || null;
                this.serverResult = result;
                this.runningInfo = result ? result.running_info || null : null;

                if (result && result.values) {
                    // Sinkronkan running number otomatis bila diminta
                    if (autoRunning && result.values.running !== undefined) {
                        this.values.running = String(result.values.running);
                    }
                }

                // Auto-sync real-time ke Kode Komponen Final di Tahap 2 Verifikasi Engineering
                if (this.mode === 'verify' && result && result.code) {
                    this.$dispatch('bom-code-synced', {
                        code: result.code,
                        levelCode: result.level_code,
                        subAssemblyCode: result.sub_assembly_code || '',
                        segmentsPayloadJson: JSON.stringify(result.values || {}),
                        structureName: result.structure_name || '',
                    });
                }

                return result;
            } catch (err) {
                if (err && err.name === 'AbortError') return null;
                this.serverError = 'Koneksi ke server validasi BoM terputus.';
                return null;
            } finally {
                if (this.checkAbortController === controller) {
                    this.checkingServer = false;
                }
            }
        },

        async applyToTarget() {
            if (!this.isCompleteClient) {
                this.serverError = 'Lengkapi seluruh segmen terlebih dahulu hingga tepat 15 karakter.';
                return;
            }

            // Pastikan tervalidasi penuh oleh server sebelum diterapkan ke Kode Final
            const verified = await this.checkServerPreview(false);
            if (!verified || !verified.code) {
                return;
            }

            const payload = {
                code: verified.code,
                levelCode: verified.level_code,
                subAssemblyCode: verified.sub_assembly_code || '',
                segmentsPayloadJson: JSON.stringify(verified.values || {}),
                structureName: verified.structure_name || '',
            };

            this.$dispatch('bom-code-applied', payload);
            this.appliedFeedback = `Kode ${verified.code} diterapkan ke Kode Final!`;
        },

        copyPreviewCode() {
            const code = this.serverResult?.code || (this.isCompleteClient ? this.assembledCode : '');
            if (!code) return;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(code).then(() => {
                    this.appliedFeedback = `Kode ${code} disalin!`;
                    setTimeout(() => {
                        this.appliedFeedback = '';
                    }, 2200);
                });
            }
        },

        resetFields() {
            this.manualTouched = {};
            this.values = {};
            this.syncStructureDefaults(false);
            this.resetServerStatus();
            this.runningInfo = null;
        },
    };
}

export function hpkBomStructureEditor(options = {}) {
    const groupDefs = options.groups || {};
    const storeUrl = options.storeUrl || '';

    const recomputePositions = (list) => {
        let cursor = 1;
        return list.map((seg) => {
            const len = Math.max(1, Number(seg.length || 1));
            const start = cursor;
            const end = cursor + len - 1;
            cursor += len;
            return Object.assign({}, seg, { length: len, start, end });
        });
    };

    const makeDefaultL2Segments = (saCode, template = 'panel') => {
        const cleanSa = String(saCode || 'XX').toUpperCase().slice(0, 2);
        const prefix = [
            { key: 'level', label: 'Kode Level', type: 'fixed', length: 1, master_group: '', depends_on: '', unit: '', default: 'S' },
            { key: 'karoseri', label: 'Tipe Karoseri', type: 'master', length: 2, master_group: 'karoseri', depends_on: '', unit: '', default: '' },
            { key: 'sub_assembly', label: 'Tipe Sub Assembly', type: 'fixed', length: 2, master_group: 'sub_assembly', depends_on: '', unit: '', default: cleanSa },
        ];
        const run = { key: 'running', label: 'Running Number', type: 'running', length: 1, master_group: '', depends_on: '', unit: '', default: '0' };

        let middle = [];
        if (template === 'subframe') {
            middle = [
                { key: 'hydraulic', label: 'Tipe Hidrolik', type: 'master', length: 2, master_group: 'hydraulic', depends_on: '', unit: '', default: '' },
                { key: 'extra_material', label: 'Material Tambahan', type: 'master', length: 2, master_group: 'extra_material', depends_on: '', unit: '', default: '' },
                { key: 'length', label: 'Panjang', type: 'number_padded', length: 3, master_group: '', depends_on: '', unit: 'cm', default: '' },
                { key: 'chassis', label: 'Tipe Chassis', type: 'master', length: 2, master_group: 'chassis', depends_on: '', unit: '', default: '' },
            ];
        } else if (template === 'hydraulic_zeros') {
            middle = [
                { key: 'hydraulic', label: 'Tipe Hidrolik', type: 'master', length: 2, master_group: 'hydraulic', depends_on: '', unit: '', default: '' },
                { key: 'fixed_zeros', label: 'Nilai Tetap (0000000)', type: 'fixed_zero', length: 7, master_group: '', depends_on: '', unit: '', default: '0000000' },
            ];
        } else {
            middle = [
                { key: 'body', label: 'Tipe Body', type: 'master', length: 2, master_group: 'body', depends_on: 'karoseri', unit: '', default: '' },
                { key: 'length', label: 'Panjang', type: 'number_padded', length: 3, master_group: '', depends_on: '', unit: 'cm', default: '' },
                { key: 'width', label: 'Lebar', type: 'number_padded', length: 3, master_group: '', depends_on: '', unit: 'cm', default: '' },
                { key: 'special_char', label: 'Karakter Spesial', type: 'master', length: 1, master_group: 'special_char', depends_on: 'sub_assembly', unit: '', default: '' },
            ];
        }

        return recomputePositions([...prefix, ...middle, run]);
    };

    return {
        open: false,
        mode: 'edit', // 'create' | 'edit'
        actionUrl: '',
        levelCode: 'S',
        subAssemblyCode: '',
        name: '',
        description: '',
        sortOrder: 31,
        isActive: true,
        segments: [],
        groupDefs,
        storeUrl,

        openCreate(defaultSortOrder = 31, defaultSaCode = '') {
            this.mode = 'create';
            this.actionUrl = this.storeUrl;
            this.levelCode = 'S';
            this.subAssemblyCode = String(defaultSaCode || '').toUpperCase();
            this.name = this.subAssemblyCode ? `Level 2 — Sub Assembly (${this.subAssemblyCode})` : '';
            this.description = '';
            this.sortOrder = Number(defaultSortOrder || 31);
            this.isActive = true;
            this.segments = makeDefaultL2Segments(this.subAssemblyCode || 'SA', 'panel');
            this.open = true;
        },

        openEdit(structure) {
            this.mode = 'edit';
            this.actionUrl = structure.updateUrl || '';
            this.levelCode = String(structure.level_code || 'S').toUpperCase();
            this.subAssemblyCode = structure.sub_assembly_code ? String(structure.sub_assembly_code).toUpperCase() : '';
            this.name = structure.name || '';
            this.description = structure.description || '';
            this.sortOrder = Number(structure.sort_order ?? 10);
            this.isActive = Boolean(structure.is_active);
            const raw = Array.isArray(structure.segments) ? structure.segments : [];
            this.segments = recomputePositions(
                raw.map((s) => ({
                    key: s.key || '',
                    label: s.label || '',
                    type: s.type || 'master',
                    length: Number(s.length || 1),
                    master_group: s.master_group || '',
                    depends_on: s.depends_on || '',
                    unit: s.unit || '',
                    default: s.default ?? '',
                }))
            );
            this.open = true;
        },

        close() {
            this.open = false;
        },

        applyTemplate(templateName) {
            if (this.mode !== 'create') return;
            const sa = String(this.subAssemblyCode || 'SA').toUpperCase();
            this.segments = makeDefaultL2Segments(sa, templateName);
        },

        syncCreateSaCode(saName = '') {
            const sa = String(this.subAssemblyCode || '').toUpperCase();
            this.subAssemblyCode = sa;
            if (saName && (!this.name || this.name.startsWith('Level 2 —'))) {
                this.name = `Level 2 — ${saName} (${sa})`;
            }
            const saSeg = this.segments.find((s) => s.key === 'sub_assembly');
            if (saSeg && saSeg.type === 'fixed' && sa) {
                saSeg.default = sa;
            }
        },

        addSegment() {
            // Sisipkan sebelum Running Number jika segmen terakhir adalah running
            const newSeg = {
                key: 'seg_' + (this.segments.length + 1),
                label: 'Segmen Baru',
                type: 'fixed_zero',
                length: 1,
                master_group: '',
                depends_on: '',
                unit: '',
                default: '0',
            };
            const lastIdx = this.segments.length - 1;
            if (lastIdx >= 0 && this.segments[lastIdx].type === 'running') {
                this.segments.splice(lastIdx, 0, newSeg);
            } else {
                this.segments.push(newSeg);
            }
            this.recalculate();
        },

        removeSegment(idx) {
            if (this.segments.length <= 2) return;
            this.segments.splice(idx, 1);
            this.recalculate();
        },

        moveSegment(idx, delta) {
            const target = idx + delta;
            if (target < 0 || target >= this.segments.length) return;
            const item = this.segments.splice(idx, 1)[0];
            this.segments.splice(target, 0, item);
            this.recalculate();
        },

        onTypeChange(seg) {
            if (seg.type === 'fixed_zero') {
                seg.master_group = '';
                seg.depends_on = '';
                seg.unit = '';
                seg.default = '0'.repeat(Math.max(1, Number(seg.length || 1)));
            } else if (seg.type === 'running') {
                seg.length = 1;
                seg.master_group = '';
                seg.depends_on = '';
                seg.unit = '';
                seg.default = '0';
            } else if (seg.type === 'master') {
                seg.unit = '';
                seg.default = '';
                if (!seg.master_group) {
                    seg.master_group = 'hydraulic';
                }
                this.onMasterGroupChange(seg);
            } else if (seg.type === 'number_padded') {
                seg.master_group = '';
                seg.depends_on = '';
                seg.length = 3;
                if (!seg.unit) seg.unit = 'cm';
                seg.default = '';
            } else if (seg.type === 'fixed') {
                seg.master_group = '';
                seg.depends_on = '';
                seg.unit = '';
            }
            this.recalculate();
        },

        onMasterGroupChange(seg) {
            const def = this.groupDefs[seg.master_group];
            if (def) {
                seg.length = Number(def.code_length || 2);
                if (def.parent_group) {
                    seg.depends_on = def.parent_group;
                } else {
                    seg.depends_on = '';
                }
            }
            this.recalculate();
        },

        recalculate() {
            this.segments = recomputePositions(
                this.segments.map((seg) => {
                    const copy = Object.assign({}, seg);
                    copy.length = Math.max(1, Math.min(15, Number(copy.length || 1)));
                    if (copy.type === 'fixed_zero') {
                        copy.default = '0'.repeat(copy.length);
                    } else if (copy.type === 'fixed' && copy.default) {
                        copy.default = String(copy.default).toUpperCase();
                    }
                    return copy;
                })
            );
        },

        get totalLength() {
            return this.segments.reduce((acc, s) => acc + Number(s.length || 0), 0);
        },

        get isTotalValid() {
            return this.totalLength === 15;
        },

        get serializedSegments() {
            return JSON.stringify(
                this.segments.map((s) => ({
                    key: String(s.key || '').trim().toLowerCase(),
                    label: String(s.label || '').trim(),
                    type: s.type,
                    length: Number(s.length || 1),
                    master_group: s.master_group || null,
                    depends_on: s.depends_on || null,
                    unit: s.unit || null,
                    default: s.default !== '' && s.default !== undefined ? s.default : null,
                }))
            );
        },

        colorForIndex(idx) {
            return SEGMENT_BADGE_COLORS[idx % SEGMENT_BADGE_COLORS.length];
        },
    };
}
