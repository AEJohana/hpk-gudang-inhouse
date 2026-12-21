{{-- POP-UP 3A: AKSI TAHAP 2 — VERIFIKASI & ELIMINASI ENGINEERING (AJAX PER ITEM) --}}
@php
    $p = $batch->item_progress_summary;
    $pendingEngCount = $p['pending_eng'];
    $hasBomConfig = !empty($bomBuilderConfig) && !empty($bomBuilderConfig['structures']);
@endphp

@if ($hasBomConfig)
    {{-- Single DOM Config Holder (Bebas duplikasi JSON per baris & 100% aman untuk AJAX innerHTML + Alpine.initTree) --}}
    <div id="cg-bom-shared-config"
         class="hidden"
         data-bom-config="{{ json_encode($bomBuilderConfig) }}"
         data-bom-preview-url="{{ $bomPreviewUrl ?? route('component-generators.bom.preview') }}"></div>
@endif

{{-- Sticky Header --}}
<div class="px-5 py-3.5 bg-white border-b border-slate-200/90 flex flex-wrap items-center justify-between gap-2.5 shrink-0">
    <div class="flex items-center gap-2.5 min-w-0">
        <button type="button"
                @click="switchModalMode({{ $batch->id }}, 'detail')"
                class="px-2.5 py-1 text-xs font-bold text-slate-700 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 rounded-xl border border-slate-200 transition inline-flex items-center gap-1.5 cursor-pointer shrink-0"
                title="Kembali ke Detail & Timeline">
            <i class="fa-solid fa-arrow-left text-xs text-slate-500"></i>
            <span>Detail</span>
        </button>
        <div class="min-w-0">
            <div class="flex items-center flex-wrap gap-1.5">
                <span class="font-mono text-[11px] font-bold text-amber-900 bg-amber-100 border border-amber-300 px-2 py-0.5 rounded-lg">{{ $batch->batch_number }}</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $pendingEngCount === 0 ? 'bg-emerald-100 text-emerald-800 border-emerald-300' : 'bg-amber-50 text-amber-800 border-amber-200' }}">
                    {{ $p['checked_eng'] }} / {{ $p['total'] }} Selesai Dicek
                </span>
            </div>
            <h3 id="cg-batch-modal-title" class="font-extrabold text-xs sm:text-sm text-[#0a2342] truncate mt-0.5">
                Verifikasi &amp; Eliminasi Engineering &mdash; {{ $batch->title }}
            </h3>
        </div>
    </div>

    <div class="flex items-center gap-1.5 shrink-0">
        <button type="button"
                data-copy-text="{{ $erpBulkCopyText }}"
                @click="copyText($el.dataset.copyText, 'Seluruh daftar kode & nama disalin (format Tab ERP/Excel)!')"
                class="px-2.5 py-1.5 bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-semibold rounded-xl transition inline-flex items-center gap-1.5 cursor-pointer"
                title="Salin seluruh baris untuk paste ke Excel/ERP">
            <i class="fa-regular fa-copy text-indigo-300 text-[10px]"></i>
            <span class="hidden sm:inline">Copy Semua ERP</span>
            <span class="sm:hidden">Copy ERP</span>
        </button>
        <button type="button"
                @click="closeBatchModal()"
                class="w-7 h-7 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center transition cursor-pointer"
                title="Tutup">
            <i class="fa-solid fa-xmark text-sm"></i>
        </button>
    </div>
</div>

{{-- Scrollable Body --}}
<div class="p-4 sm:p-5 overflow-y-auto space-y-3 flex-1">
    <div class="p-3 rounded-2xl bg-amber-50/90 border border-amber-200 text-[11px] text-amber-950 flex items-start gap-2.5">
        <i class="fa-solid fa-magnifying-glass-chart text-amber-600 text-sm mt-0.5 shrink-0"></i>
        <p class="leading-relaxed">
            Cek kode &amp; nama di sistem perusahaan (gunakan tombol <strong>Copy</strong>), lengkapi foto/CAD resmi, atau eliminasi item yang sudah ada di DB/ERP.
            Item yang sudah selesai dicek akan otomatis terlipat agar fokus pada sisa item (klik header item jika ingin mengubah lagi).
        </p>
    </div>

    @foreach ($batch->items as $itemIndex => $item)
        @php
            $dups = $potentialDuplicatesByItem[$item->id] ?? collect();
            $rowCopyText = implode("\t", [$item->effective_code, $item->effective_name, $item->material_type, $item->dimensions_summary]);
            $isPending = $item->item_status === 'pending_engineering';
            $isElim = $item->item_status === 'eliminated_duplicate';
            $isVerified = $item->item_status === 'verified_engineering';
            $cardBorder = $isElim ? 'border-rose-200 bg-rose-50/20' : ($isVerified ? 'border-emerald-200 bg-emerald-50/15' : 'border-slate-200/90 bg-white');
        @endphp

        <div class="rounded-2xl border shadow-2xs overflow-hidden {{ $cardBorder }}"
             data-elim-notes="{{ $item->engineering_notes ?? '' }}"
             data-initial-code="{{ $item->effective_code }}"
             data-bom-level="{{ $item->bom_level ?? '' }}"
             data-bom-sa="{{ $item->bom_sub_assembly_code ?? '' }}"
             data-bom-payload="{{ $item->bom_segments_payload ? json_encode($item->bom_segments_payload) : '' }}"
             x-data="{
                open: {{ $isPending ? 'true' : 'false' }},
                mode: '{{ $isElim ? 'eliminate' : 'verify' }}',
                bomBuilderOpen: false,
                finalCode: '',
                bomLevel: '',
                bomSubAssemblyCode: '',
                bomSegmentsPayload: '',
                dupRefId: '{{ $item->duplicate_reference_component_id ?? '' }}',
                elimNotes: ''
             }"
             x-init="
                elimNotes = $el.dataset.elimNotes || '';
                finalCode = $el.dataset.initialCode || '';
                bomLevel = $el.dataset.bomLevel || '';
                bomSubAssemblyCode = $el.dataset.bomSa || '';
                bomSegmentsPayload = $el.dataset.bomPayload || '';
             "
             @bom-code-applied="
                finalCode = $event.detail.code || finalCode;
                bomLevel = $event.detail.levelCode || '';
                bomSubAssemblyCode = $event.detail.subAssemblyCode || '';
                bomSegmentsPayload = $event.detail.segmentsPayloadJson || '';
                if (typeof showToast === 'function') {
                    showToast('ID Number BoM ' + finalCode + ' diterapkan ke Kode Komponen Final!', 'success');
                }
             ">

            {{-- Item Header (Klik untuk lipat/buka) --}}
            <div class="p-3.5 bg-white/90 flex flex-wrap items-center justify-between gap-2.5">
                <div class="flex items-center gap-2.5 min-w-0 flex-1">
                    @if ($item->photo_url)
                        <button type="button"
                                data-preview-url="{{ $item->photo_url }}"
                                data-preview-pdf="{{ $item->is_pdf_photo ? '1' : '0' }}"
                                data-preview-title="{{ $item->effective_code }} - {{ $item->effective_name }}"
                                @click="openPreview($el.dataset.previewUrl, $el.dataset.previewPdf === '1', $el.dataset.previewTitle)"
                                class="w-10 h-10 rounded-xl overflow-hidden border border-slate-200 bg-slate-50 flex items-center justify-center shrink-0 cursor-pointer hover:border-indigo-400 transition"
                                title="Pratinjau Foto/PDF">
                            @if ($item->is_pdf_photo)
                                <i class="fa-solid fa-file-pdf text-rose-600 text-base"></i>
                            @else
                                <img src="{{ $item->photo_url }}" alt="{{ $item->effective_name }}" class="w-full h-full object-cover">
                            @endif
                        </button>
                    @else
                        <div class="w-10 h-10 rounded-xl border border-dashed border-slate-300 bg-slate-50 flex items-center justify-center text-slate-400 shrink-0">
                            <i class="fa-regular fa-image text-xs"></i>
                        </div>
                    @endif

                    <div class="min-w-0 flex-1 cursor-pointer" @click="open = !open">
                        <div class="flex items-center flex-wrap gap-1.5">
                            <span class="text-[10px] font-bold text-slate-400">#{{ $itemIndex + 1 }}</span>
                            <span class="font-mono font-bold text-xs text-indigo-900">{{ $item->effective_code }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ $item->status_badge['class'] }}">{{ $item->status_badge['label'] }}</span>
                            @if ($dups->isNotEmpty() && $isPending)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-300">
                                    <i class="fa-solid fa-triangle-exclamation text-[9px] mr-0.5"></i>{{ $dups->count() }} Mirip Master
                                </span>
                            @endif
                        </div>
                        <p class="font-bold text-xs text-slate-900 truncate mt-0.5">{{ $item->effective_name }}</p>
                        <div class="flex flex-wrap items-center gap-1 mt-0.5">
                            @if ($item->category)
                                <span class="px-1.5 py-0.2 rounded bg-teal-50 text-teal-800 border border-teal-200 text-[10px] font-semibold">Kat: {{ $item->category_label }}</span>
                            @endif
                            @if ($item->sub_assembly_type)
                                <span class="px-1.5 py-0.2 rounded bg-violet-50 text-violet-800 border border-violet-200 text-[10px] font-semibold">Sub: {{ $item->sub_assembly_type }}</span>
                            @endif
                            @if ($item->unit_type)
                                <span class="px-1.5 py-0.2 rounded bg-sky-50 text-sky-800 border border-sky-200 text-[10px] font-semibold">Unit: {{ $item->unit_type }}</span>
                            @endif
                        </div>
                        <p class="text-[11px] text-slate-500 truncate mt-0.5">
                            Bahan: <strong>{{ $item->material_type }}</strong> &bull; Ukuran: <span class="font-mono">{{ $item->dimensions_summary }}</span>
                        </p>
                    </div>
                </div>

                {{-- Copy Cepat + Toggle Accordion --}}
                <div class="flex items-center flex-wrap gap-1.5 shrink-0">
                    <button type="button"
                            data-copy-text="{{ $item->effective_code }}"
                            @click="copyText($el.dataset.copyText, 'Kode disalin!')"
                            class="px-2 py-1 bg-slate-100 hover:bg-indigo-100 hover:text-indigo-800 text-slate-700 text-[10px] font-semibold rounded-lg border border-slate-200 transition cursor-pointer">
                        <i class="fa-regular fa-copy mr-1"></i>Kode
                    </button>
                    <button type="button"
                            data-copy-text="{{ $item->effective_name }}"
                            @click="copyText($el.dataset.copyText, 'Nama komponen disalin!')"
                            class="px-2 py-1 bg-slate-100 hover:bg-indigo-100 hover:text-indigo-800 text-slate-700 text-[10px] font-semibold rounded-lg border border-slate-200 transition cursor-pointer">
                        <i class="fa-regular fa-copy mr-1"></i>Nama
                    </button>
                    <button type="button"
                            data-copy-text="{{ $rowCopyText }}"
                            @click="copyText($el.dataset.copyText, 'Baris ERP disalin!')"
                            class="px-2 py-1 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 text-[10px] font-semibold rounded-lg border border-indigo-200 transition cursor-pointer">
                        <i class="fa-solid fa-table-columns mr-1"></i>ERP
                    </button>
                    <button type="button"
                            @click="open = !open"
                            class="px-2.5 py-1 rounded-lg text-[10px] font-bold border transition cursor-pointer"
                            :class="open ? 'bg-slate-800 text-white border-slate-800' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-100'">
                        <span x-text="open ? 'Lipat' : '{{ $isPending ? 'Buka' : 'Ubah' }}'"></span>
                        <i class="fa-solid ml-1 text-[9px]" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                    </button>
                </div>
            </div>

            {{-- Collapsible Body --}}
            <div x-show="open" x-cloak class="p-4 pt-3 border-t border-slate-100 bg-white space-y-3">
                {{-- Auto-Detect Potential Duplicates --}}
                @if ($dups->isNotEmpty())
                    <div class="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-[11px] space-y-1.5">
                        <p class="font-bold text-amber-950 flex items-center gap-1.5">
                            <i class="fa-solid fa-triangle-exclamation text-amber-600"></i>
                            <span>Terdeteksi {{ $dups->count() }} komponen mirip di Master Komponen:</span>
                        </p>
                        <div class="space-y-1">
                            @foreach ($dups as $dup)
                                @php
                                    $dupSeverity = $dup->getAttribute('duplicate_severity') ?? 'medium';
                                    $dupMatchLabel = $dup->getAttribute('duplicate_match_label') ?? 'Mirip Master';
                                    $dupReasons = $dup->getAttribute('duplicate_match_reasons') ?? [$dupMatchLabel];
                                    $dupDims = $dup->getAttribute('duplicate_dimensions_combined') ?: $dup->dimension_formatted;
                                    $dupBadgeClass = $dupSeverity === 'high'
                                        ? 'bg-rose-100 text-rose-800 border-rose-300'
                                        : 'bg-amber-100 text-amber-900 border-amber-300';
                                @endphp
                                <div class="flex flex-wrap items-center justify-between gap-2 bg-white px-2.5 py-1.5 rounded-lg border border-amber-200/80">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="font-mono font-bold text-slate-900">{{ $dup->part_number }}</span>
                                            <span class="px-1.5 py-0.2 rounded-full text-[9px] font-bold border {{ $dupBadgeClass }}">{{ $dupMatchLabel }}</span>
                                            @foreach ($dupReasons as $rChip)
                                                @if ($rChip !== $dupMatchLabel)
                                                    <span class="px-1.5 py-0.2 rounded text-[9px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">{{ $rChip }}</span>
                                                @endif
                                            @endforeach
                                        </div>
                                        <div class="text-slate-700 font-medium">{{ $dup->name }}</div>
                                        <div class="text-[10px] text-slate-500 font-mono">P×L×T: {{ $dupDims }} &bull; Rak: {{ $dup->default_full_location_code }}</div>
                                    </div>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <button type="button"
                                                data-dup-id="{{ $dup->id }}"
                                                data-dup-note="Komponen sudah terdaftar di Master dengan kode {{ $dup->part_number }} ({{ $dup->name }}). Silakan gunakan part eksisting tersebut."
                                                @click="mode = 'eliminate'; dupRefId = $el.dataset.dupId; elimNotes = $el.dataset.dupNote;"
                                                class="px-2 py-0.5 bg-rose-100 hover:bg-rose-200 text-rose-800 text-[10px] font-semibold rounded cursor-pointer">
                                            Tandai Duplikat Ini
                                        </button>
                                        @can('master-komponen.view')
                                        <a href="{{ route('components.show', $dup) }}" target="_blank" class="text-[10px] font-semibold text-blue-600 hover:underline">Lihat &rarr;</a>
                                        @endcan
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Mode Switcher --}}
                <div class="flex items-center flex-wrap gap-2">
                    <button type="button" @click="mode = 'verify'"
                            :class="mode === 'verify' ? 'bg-indigo-600 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                            class="px-3 py-1.5 rounded-xl text-[11px] font-semibold transition cursor-pointer">
                        <i class="fa-solid fa-check mr-1"></i>Verifikasi &amp; Lanjutkan
                    </button>
                    <button type="button" @click="mode = 'eliminate'"
                            :class="mode === 'eliminate' ? 'bg-rose-600 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                            class="px-3 py-1.5 rounded-xl text-[11px] font-semibold transition cursor-pointer">
                        <i class="fa-solid fa-ban mr-1"></i>Eliminasi (Sudah Ada di DB/ERP)
                    </button>
                </div>

                {{-- Form Verify --}}
                <form x-show="mode === 'verify'"
                      method="POST"
                      action="{{ route('component-generators.verify-item', [$batch, $item]) }}"
                      enctype="multipart/form-data"
                      data-cg-ajax-form="verify-item"
                      class="space-y-2.5 text-xs">
                    @csrf
                    <input type="hidden" name="action" value="verify">
                    <input type="hidden" name="bom_level" :value="bomLevel">
                    <input type="hidden" name="bom_sub_assembly_code" :value="bomSubAssemblyCode">
                    <input type="hidden" name="bom_segments_payload" :value="bomSegmentsPayload">

                    @if ($hasBomConfig)
                        {{-- Toggle Bar Interactive BoM Code Generator (15 Karakter) --}}
                        <div class="p-2.5 rounded-xl bg-indigo-50/70 border border-indigo-200/90 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="w-6 h-6 rounded-lg bg-indigo-600 text-white flex items-center justify-center text-[11px] shrink-0">
                                    <i class="fa-solid fa-barcode"></i>
                                </span>
                                <div class="min-w-0">
                                    <div class="font-extrabold text-[11px] text-indigo-950 flex flex-wrap items-center gap-1.5">
                                        <span>Generator ID Number BoM (15 Karakter)</span>
                                        <span x-show="bomLevel" x-cloak class="px-1.5 py-0.2 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300 font-mono text-[9px] font-bold">
                                            Level <span x-text="bomLevel"></span><span x-show="bomSubAssemblyCode" x-text="'/' + bomSubAssemblyCode"></span>
                                        </span>
                                    </div>
                                    <p class="text-[10px] text-indigo-700/90 truncate">
                                        Auto-prefill dari data Gudang Tahap 1 + cek Running Number (0–9) otomatis terhadap Master.
                                    </p>
                                </div>
                            </div>
                            <button type="button"
                                    @click="bomBuilderOpen = !bomBuilderOpen"
                                    class="px-3 py-1.5 rounded-lg text-[11px] font-bold transition inline-flex items-center gap-1.5 cursor-pointer shrink-0"
                                    :class="bomBuilderOpen ? 'bg-slate-900 text-amber-300' : 'bg-indigo-600 hover:bg-indigo-700 text-white shadow-xs'">
                                <i class="fa-solid text-[10px]" :class="bomBuilderOpen ? 'fa-chevron-up' : 'fa-wand-magic-sparkles'"></i>
                                <span x-text="bomBuilderOpen ? 'Tutup Generator BoM' : 'Buka Generator Kode BoM'"></span>
                            </button>
                        </div>

                        <div x-show="bomBuilderOpen" x-cloak class="grid grid-cols-1 lg:grid-cols-12 gap-3.5 items-start" data-cg-verify-side-preview>
                            {{-- KOLOM KIRI (36%): PRATINJAU GAMBAR / PDF & SPESIFIKASI TAHAP 1 SIDE-BY-SIDE --}}
                            <div class="lg:col-span-4 rounded-2xl border border-slate-200/90 bg-white shadow-2xs overflow-hidden">
                                <div class="px-3.5 py-2.5 bg-slate-900 text-white flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-1.5 min-w-0">
                                        <i class="fa-regular fa-image text-amber-300 text-xs shrink-0"></i>
                                        <span class="text-[11px] font-extrabold truncate">Gambar &amp; Data Tahap 1</span>
                                    </div>
                                    @if ($item->photo_url)
                                        <span class="px-1.5 py-0.2 rounded bg-white/15 text-amber-200 text-[9px] font-bold shrink-0">
                                            {{ $item->is_pdf_photo ? 'PDF CAD' : 'Klik Zoom' }}
                                        </span>
                                    @endif
                                </div>

                                <div class="p-3 space-y-2.5">
                                    @if ($item->photo_url)
                                        @if ($item->is_pdf_photo)
                                            <div class="rounded-xl overflow-hidden border border-slate-200 bg-slate-50">
                                                <iframe src="{{ $item->photo_url }}"
                                                        title="Pratinjau PDF {{ $item->effective_name }}"
                                                        class="w-full h-[280px] bg-white"></iframe>
                                            </div>
                                            <div class="flex items-center gap-1.5">
                                                <button type="button"
                                                        data-preview-url="{{ $item->photo_url }}"
                                                        data-preview-pdf="1"
                                                        data-preview-title="{{ $item->effective_code }} - {{ $item->effective_name }}"
                                                        @click="openPreview($el.dataset.previewUrl, true, $el.dataset.previewTitle)"
                                                        class="flex-1 px-2.5 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 text-[10px] font-bold transition inline-flex items-center justify-center gap-1 cursor-pointer">
                                                    <i class="fa-solid fa-magnifying-glass-plus text-[10px]"></i>
                                                    <span>Buka PDF Penuh</span>
                                                </button>
                                                <a href="{{ $item->photo_url }}"
                                                   target="_blank"
                                                   rel="noopener"
                                                   class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 text-[10px] font-bold transition inline-flex items-center gap-1">
                                                    <i class="fa-solid fa-up-right-from-square text-[9px]"></i>
                                                    <span>Tab Baru</span>
                                                </a>
                                            </div>
                                        @else
                                            <button type="button"
                                                    data-preview-url="{{ $item->photo_url }}"
                                                    data-preview-pdf="0"
                                                    data-preview-title="{{ $item->effective_code }} - {{ $item->effective_name }}"
                                                    @click="openPreview($el.dataset.previewUrl, false, $el.dataset.previewTitle)"
                                                    class="group relative w-full rounded-xl overflow-hidden border border-slate-200 bg-slate-50 flex items-center justify-center p-1.5 cursor-pointer hover:border-indigo-400 transition"
                                                    title="Klik untuk memperbesar gambar (Zoom Penuh)">
                                                <img src="{{ $item->photo_url }}"
                                                     alt="{{ $item->effective_name }}"
                                                     class="max-h-[300px] w-full object-contain rounded-lg">
                                                <span class="absolute bottom-2 right-2 px-2 py-1 rounded-lg bg-slate-950/80 text-white text-[10px] font-bold opacity-90 group-hover:opacity-100 transition inline-flex items-center gap-1 shadow-sm">
                                                    <i class="fa-solid fa-magnifying-glass-plus text-amber-300 text-[10px]"></i>
                                                    <span>Perbesar</span>
                                                </span>
                                            </button>
                                        @endif
                                    @else
                                        <div class="h-44 rounded-xl border border-dashed border-slate-300 bg-slate-50 flex flex-col items-center justify-center text-center p-4 text-slate-400 space-y-1.5">
                                            <i class="fa-regular fa-image text-2xl"></i>
                                            <p class="text-[11px] font-semibold text-slate-500">Belum ada lampiran gambar dari Gudang</p>
                                        </div>
                                    @endif

                                    {{-- Ringkasan Data Pengajuan Tahap 1 --}}
                                    <div class="rounded-xl bg-slate-50/90 border border-slate-200/80 p-2.5 space-y-1.5 text-[11px]">
                                        <div class="text-[9px] font-extrabold uppercase tracking-wider text-slate-500">
                                            Ringkasan Data Gudang (Tahap 1)
                                        </div>
                                        <div class="space-y-1">
                                            <div class="flex items-start justify-between gap-2">
                                                <span class="text-slate-500 shrink-0">Nama:</span>
                                                <span class="font-bold text-slate-900 text-right leading-snug">{{ $item->requested_name }}</span>
                                            </div>
                                            <div class="flex items-start justify-between gap-2">
                                                <span class="text-slate-500 shrink-0">Bahan:</span>
                                                <span class="font-semibold text-slate-800 text-right">{{ $item->material_type }}</span>
                                            </div>
                                            <div class="flex items-start justify-between gap-2">
                                                <span class="text-slate-500 shrink-0">Dimensi (mm):</span>
                                                <span class="font-mono font-bold text-indigo-900 text-right">{{ $item->dimensions_summary }}</span>
                                            </div>
                                            <div class="flex items-start justify-between gap-2">
                                                <span class="text-slate-500 shrink-0">Kategori:</span>
                                                <span class="font-semibold text-teal-800 text-right">{{ $item->category ? $item->category_label : '-' }}</span>
                                            </div>
                                            <div class="flex items-start justify-between gap-2">
                                                <span class="text-slate-500 shrink-0">Sub Assembly:</span>
                                                <span class="font-semibold text-violet-800 text-right">{{ $item->sub_assembly_type ?: '-' }}</span>
                                            </div>
                                            <div class="flex items-start justify-between gap-2">
                                                <span class="text-slate-500 shrink-0">Untuk Unit:</span>
                                                <span class="font-semibold text-sky-800 text-right">{{ $item->unit_type ?: '-' }}</span>
                                            </div>
                                            @if ($item->requester_notes)
                                                <div class="pt-1 mt-1 border-t border-slate-200/80 text-[10px] text-slate-600">
                                                    <span class="font-bold text-slate-700">Catatan Gudang:</span> {{ $item->requester_notes }}
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- KOLOM KANAN (64%): INTERACTIVE BoM CODE BUILDER 15 KARAKTER --}}
                            <div class="lg:col-span-8 min-w-0">
                                @include('component_generators.partials._bom_code_builder_panel', [
                                    'builderMode' => 'verify',
                                    'builderPrefill' => $bomPrefillByItem[$item->id] ?? [],
                                    'builderExcludeItemId' => $item->id,
                                ])
                            </div>
                        </div>
                    @endif

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <div>
                            <div class="flex items-center justify-between gap-1 mb-0.5">
                                <label class="block text-[10px] font-semibold text-slate-600">Kode Komponen Final <span class="text-rose-500">*</span></label>
                                <span class="font-mono text-[9px] font-bold px-1.5 py-0.2 rounded"
                                      :class="finalCode.trim().length === 15 ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-500'"
                                      x-text="`${finalCode.trim().length} char`"></span>
                            </div>
                            <input type="text"
                                   name="final_code"
                                   x-model="finalCode"
                                   required
                                   class="w-full px-2.5 py-1.5 text-xs font-mono font-semibold uppercase border border-indigo-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                            <p class="text-[9px] text-slate-400 mt-0.5">Hasil generator 15 char tetap bebas diedit manual (mis. akhiran R/L).</p>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Nama Standar Final <span class="text-rose-500">*</span></label>
                            <input type="text" name="final_name" value="{{ $item->effective_name }}" required class="w-full px-2.5 py-1.5 text-xs border border-indigo-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Kategori Komponen</label>
                            <select name="category" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                                <option value="">-- Pilih Kategori --</option>
                                @foreach ($categories as $catKey => $catLabel)
                                    <option value="{{ $catKey }}" @selected($item->category === $catKey)>{{ $catLabel }}</option>
                                @endforeach
                                @if ($item->category && !array_key_exists($item->category, $categories))
                                    <option value="{{ $item->category }}" selected>{{ $item->category_label }}</option>
                                @endif
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Tipe Sub Assembly</label>
                            <select name="sub_assembly_type" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                                <option value="">-- Pilih Tipe Sub Assembly --</option>
                                @foreach ($subAssemblyTypes as $saValue => $saLabel)
                                    <option value="{{ $saValue }}" @selected($item->sub_assembly_type === $saValue)>{{ $saLabel }}</option>
                                @endforeach
                                @if ($item->sub_assembly_type && !array_key_exists($item->sub_assembly_type, $subAssemblyTypes))
                                    <option value="{{ $item->sub_assembly_type }}" selected>{{ $item->sub_assembly_type }}</option>
                                @endif
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Untuk Unit</label>
                            <select name="unit_type" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                                <option value="">-- Pilih Untuk Unit --</option>
                                @foreach ($unitTypes ?? [] as $uValue => $uLabel)
                                    <option value="{{ $uValue }}" @selected($item->unit_type === $uValue)>{{ $uLabel }}</option>
                                @endforeach
                                @if ($item->unit_type && !array_key_exists($item->unit_type, $unitTypes ?? []))
                                    <option value="{{ $item->unit_type }}" selected>{{ $item->unit_type }}</option>
                                @endif
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Jenis Bahan <span class="text-rose-500">*</span></label>
                            <input type="text" name="material_type" value="{{ $item->material_type }}" required class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg">
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Panjang (mm)</label>
                            <input type="text" name="length_mm" value="{{ $item->length_mm }}" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg">
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Diameter / Lebar</label>
                            <input type="text" name="width_or_diameter_mm" value="{{ $item->width_or_diameter_mm }}" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg">
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Tebal / Tinggi</label>
                            <input type="text" name="thickness_or_height_mm" value="{{ $item->thickness_or_height_mm }}" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Upload Foto / Gambar CAD Resmi (Opsional)</label>
                            <input type="file" name="photo" data-cg-photo-input accept="image/*,.pdf" class="block w-full text-[11px] text-slate-500 file:mr-2.5 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-medium file:bg-slate-800 file:text-white hover:file:bg-slate-700 cursor-pointer">
                            <p data-cg-file-status class="text-[10px] text-slate-400 mt-0.5">Foto &gt; 1 MB otomatis dikompresi sebelum dikirim.</p>
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Catatan Verifikasi Engineering (Opsional)</label>
                            <input type="text" name="engineering_notes" value="{{ $isVerified ? $item->engineering_notes : '' }}" placeholder="Misal: Sudah dicek di ERP, kode belum dipakai" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg">
                        </div>
                    </div>

                    <div class="flex justify-end pt-1">
                        <button type="submit"
                                :disabled="submittingForm || compressingCount > 0"
                                class="px-4 py-1.5 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white text-xs font-semibold rounded-xl shadow-xs transition inline-flex items-center gap-1.5 cursor-pointer">
                            <i class="fa-solid fa-spinner fa-spin text-[10px]" x-show="submittingForm" x-cloak></i>
                            <i class="fa-solid fa-check text-[10px]" x-show="!submittingForm"></i>
                            <span>Simpan Verifikasi Item</span>
                        </button>
                    </div>
                </form>

                {{-- Form Eliminate --}}
                <form x-show="mode === 'eliminate'"
                      x-cloak
                      method="POST"
                      action="{{ route('component-generators.verify-item', [$batch, $item]) }}"
                      data-cg-ajax-form="eliminate-item"
                      class="space-y-2.5 text-xs">
                    @csrf
                    <input type="hidden" name="action" value="eliminate">
                    <input type="hidden" name="duplicate_reference_component_id" :value="dupRefId">

                    <div>
                        <label class="block text-[10px] font-semibold text-rose-800 mb-0.5">
                            Keterangan Detail Komponen yang Sudah Ada di DB / ERP <span class="text-rose-600">*</span>
                        </label>
                        <textarea name="engineering_notes" x-model="elimNotes" rows="2" required placeholder="Tuliskan kode part eksisting, nama resmi, atau lokasi part yang sudah ada agar gudang tinggal memakainya..." class="w-full px-2.5 py-1.5 text-xs border border-rose-300 rounded-lg focus:ring-2 focus:ring-rose-500 focus:outline-none bg-white"></textarea>
                    </div>
                    <div class="flex justify-end">
                        <button type="submit"
                                :disabled="submittingForm"
                                class="px-4 py-1.5 bg-rose-600 hover:bg-rose-700 disabled:opacity-60 text-white text-xs font-semibold rounded-xl shadow-xs transition inline-flex items-center gap-1.5 cursor-pointer">
                            <i class="fa-solid fa-spinner fa-spin text-[10px]" x-show="submittingForm" x-cloak></i>
                            <i class="fa-solid fa-ban text-[10px]" x-show="!submittingForm"></i>
                            <span>Simpan Eliminasi Duplikat</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endforeach
</div>

{{-- Sticky Footer --}}
<div class="px-5 py-3.5 bg-white border-t border-slate-200 flex flex-wrap items-center justify-between gap-2.5 shrink-0">
    <div class="text-[11px]">
        @if ($pendingEngCount > 0)
            <span class="text-amber-700 font-semibold">
                <i class="fa-solid fa-clock mr-1"></i>Masih ada {{ $pendingEngCount }} komponen yang belum dicek Engineering.
            </span>
        @else
            <span class="text-emerald-700 font-bold">
                <i class="fa-solid fa-circle-check mr-1"></i>Seluruh komponen selesai dicek! Siap dikirim ke Kepala Engineering.
            </span>
        @endif
    </div>

    <div class="flex items-center gap-2 ml-auto">
        <button type="button"
                @click="closeBatchModal()"
                class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition cursor-pointer">
            Tutup
        </button>
        <form method="POST"
              action="{{ route('component-generators.submit-to-head', $batch) }}"
              data-cg-ajax-form="submit-to-head">
            @csrf
            <button type="submit"
                    @if($pendingEngCount > 0) disabled @endif
                    :disabled="submittingForm || {{ $pendingEngCount > 0 ? 'true' : 'false' }}"
                    class="px-4 py-2 text-xs font-bold rounded-xl shadow-xs transition inline-flex items-center gap-1.5 {{ $pendingEngCount > 0 ? 'bg-slate-200 text-slate-500 cursor-not-allowed' : 'bg-purple-700 hover:bg-purple-800 text-white cursor-pointer' }}">
                <i class="fa-solid fa-spinner fa-spin text-[11px]" x-show="submittingForm" x-cloak></i>
                <i class="fa-solid fa-paper-plane text-[11px]" x-show="!submittingForm"></i>
                <span>Kirim ke Approval Ka. Engineering</span>
            </button>
        </form>
    </div>
</div>
