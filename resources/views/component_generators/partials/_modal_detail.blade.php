{{-- POP-UP 2: DETAIL INFORMASI & TIMELINE PELACAKAN 4 TAHAP (ALA WR) --}}
@php
    $p = $batch->item_progress_summary;
    $currentStep = $batch->current_step_number;

    $heroMeta = match ($batch->status) {
        'submitted' => [
            'circle' => 'bg-amber-100 border-amber-50 text-amber-600',
            'icon' => 'fa-magnifying-glass-chart',
            'title' => 'Menunggu Cek Engineering',
            'sub' => "Progres pemeriksaan: {$p['checked_eng']} dari {$p['total']} komponen telah dicek",
            'titleClass' => 'text-slate-900',
        ],
        'pending_head_approval' => [
            'circle' => 'bg-purple-100 border-purple-50 text-purple-600',
            'icon' => 'fa-user-check',
            'title' => 'Menunggu Approval Ka. Engineering',
            'sub' => "{$p['verified']} komponen lolos verifikasi, {$p['eliminated']} dieliminasi duplikat",
            'titleClass' => 'text-slate-900',
        ],
        'approved_engineering' => [
            'circle' => 'bg-blue-100 border-blue-50 text-blue-600',
            'icon' => 'fa-boxes-packing',
            'title' => 'Menunggu Finalisasi Staff Gudang',
            'sub' => "{$p['registered']} dari {$p['approved_total']} komponen disetujui telah terdaftar ke Master",
            'titleClass' => 'text-slate-900',
        ],
        'completed' => [
            'circle' => 'bg-emerald-600 border-emerald-100 text-white',
            'icon' => 'fa-circle-check',
            'title' => 'Selesai — Terdaftar di Master Komponen',
            'sub' => "{$p['registered']} komponen resmi masuk katalog Master" . ($p['discarded_total'] > 0 ? " • {$p['discarded_total']} ditolak/duplikat" : ''),
            'titleClass' => 'text-emerald-900',
        ],
        'closed_rejected' => [
            'circle' => 'bg-rose-100 border-rose-50 text-rose-600',
            'icon' => 'fa-ban',
            'title' => 'Batch Ditutup (Tidak Ada Item Disetujui)',
            'sub' => 'Seluruh item dieliminasi sebagai duplikat atau ditolak Kepala Engineering',
            'titleClass' => 'text-rose-900',
        ],
        default => [
            'circle' => 'bg-slate-100 border-slate-50 text-slate-600',
            'icon' => 'fa-circle-info',
            'title' => $batch->status_badge['label'],
            'sub' => '',
            'titleClass' => 'text-slate-900',
        ],
    };

    $lastFinalizedItem = $batch->items->whereNotNull('finalized_at')->sortByDesc('finalized_at')->first();
    $passedEngCount = $p['verified'] + $p['approved_total'] + $p['rejected_head'];

    $timelineSteps = [
        [
            'num' => 1,
            'title' => 'Pengajuan Gudang',
            'state' => 'done',
            'pic' => $batch->requestedBy?->name ?? 'User Dihapus',
            'time' => $batch->created_at?->format('d/m/Y H:i') ?? '-',
            'note' => $batch->notes ?: "Mengajukan {$p['total']} komponen baru (kode default otomatis).",
        ],
        [
            'num' => 2,
            'title' => 'Verifikasi & Eliminasi Engineering',
            'state' => $currentStep > 2 ? 'done' : ($currentStep === 2 ? 'active' : 'pending'),
            'pic' => $batch->engineeringCheckedBy?->name ?? ($currentStep === 2 ? 'Sedang diperiksa Engineering' : 'Menunggu'),
            'time' => $batch->engineering_checked_at?->format('d/m/Y H:i') ?? '-',
            'note' => $currentStep > 2
                ? "Selesai: {$passedEngCount} diusulkan lolos, {$p['eliminated']} dieliminasi duplikat."
                : "Progres cek: {$p['checked_eng']} / {$p['total']} item selesai dicek.",
        ],
        [
            'num' => 3,
            'title' => 'Approval Kepala Engineering',
            'state' => $batch->status === 'closed_rejected' ? 'rejected' : ($currentStep > 3 ? 'done' : ($currentStep === 3 ? 'active' : 'pending')),
            'pic' => $batch->headApprovedBy?->name ?? ($currentStep === 3 ? 'Menunggu keputusan Ka. Eng' : 'Menunggu'),
            'time' => $batch->head_approved_at?->format('d/m/Y H:i') ?? '-',
            'note' => $batch->head_summary_notes
                ?: ($batch->head_approved_at
                    ? "Keputusan: {$p['approved_total']} disetujui, {$p['rejected_head']} ditolak."
                    : 'Menunggu persetujuan akhir Kepala Engineering.'),
        ],
        [
            'num' => 4,
            'title' => 'Finalisasi Staff Gudang ke Master',
            'state' => $batch->status === 'completed'
                ? 'done'
                : ($batch->status === 'closed_rejected' ? 'skipped' : ($currentStep === 4 ? 'active' : 'pending')),
            'pic' => $lastFinalizedItem?->finalizedBy?->name ?? ($currentStep === 4 ? 'Menunggu Staff Gudang' : ($batch->status === 'closed_rejected' ? '-' : 'Menunggu')),
            'time' => $lastFinalizedItem?->finalized_at?->format('d/m/Y H:i') ?? '-',
            'note' => $batch->status === 'closed_rejected'
                ? 'Dilewati karena tidak ada komponen yang disetujui.'
                : ($p['approved_total'] > 0
                    ? "{$p['registered']} dari {$p['approved_total']} komponen resmi terdaftar di Master Komponen."
                    : 'Melengkapi kategori, satuan, safety stock, & lokasi rak untuk masuk Master.'),
        ],
    ];
@endphp

{{-- Sticky Top Bar --}}
<div class="px-5 py-3 bg-white border-b border-slate-200/80 flex items-center justify-between gap-2 shrink-0">
    <div class="flex items-center gap-2 min-w-0">
        <button type="button"
                @click="closeBatchModal()"
                class="px-2.5 py-1 text-xs font-bold text-slate-700 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 rounded-xl border border-slate-200 transition flex items-center gap-1.5 cursor-pointer shrink-0">
            <i class="fa-solid fa-arrow-left text-xs text-slate-500"></i>
            <span>Kembali</span>
        </button>
        <div class="min-w-0 hidden sm:block">
            <span class="font-mono text-xs font-bold text-indigo-900 bg-indigo-50 border border-indigo-200 px-2 py-0.5 rounded-lg">{{ $batch->batch_number }}</span>
        </div>
    </div>

    <div class="flex items-center gap-1.5 shrink-0">
        <button type="button"
                data-copy-text="{{ $erpBulkCopyText }}"
                @click="copyText($el.dataset.copyText, 'Seluruh daftar kode & nama disalin (format Tab ERP/Excel)!')"
                class="px-2.5 py-1 bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-semibold rounded-xl transition inline-flex items-center gap-1.5 cursor-pointer"
                title="Salin seluruh baris untuk paste ke Excel/ERP">
            <i class="fa-regular fa-copy text-indigo-300 text-[10px]"></i>
            <span class="hidden sm:inline">Copy Semua ERP</span>
            <span class="sm:hidden">Copy ERP</span>
        </button>
        <button type="button"
                @click="closeBatchModal()"
                class="w-7 h-7 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-400 hover:text-slate-700 flex items-center justify-center transition cursor-pointer"
                title="Tutup">
            <i class="fa-solid fa-xmark text-sm"></i>
        </button>
    </div>
</div>

{{-- Scrollable Body --}}
<div class="p-4 sm:p-5 overflow-y-auto space-y-4 text-xs text-slate-700 flex-1">

    @if (!empty($notice))
        <div class="p-3 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-center gap-2">
            <i class="fa-solid fa-circle-info text-amber-600 shrink-0"></i>
            <span>{{ $notice }}</span>
        </div>
    @endif

    {{-- 1. HERO STATUS BADGE (Gaya WR Detail Modal) --}}
    <div class="pt-1 pb-1 text-center">
        <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-full border-4 flex items-center justify-center text-xl sm:text-2xl shadow-sm mx-auto {{ $heroMeta['circle'] }}">
            <i class="fa-solid {{ $heroMeta['icon'] }}"></i>
        </div>
        <h3 id="cg-batch-modal-title" class="font-extrabold text-base sm:text-lg mt-2 {{ $heroMeta['titleClass'] }}">
            {{ $heroMeta['title'] }}
        </h3>
        <p class="text-[11px] text-slate-500 font-medium mt-0.5">{{ $heroMeta['sub'] }}</p>
    </div>

    {{-- 2. IDENTITAS BATCH & RINGKASAN ANGKA --}}
    <div class="bg-white p-4 rounded-2xl border border-slate-200/90 shadow-2xs space-y-3">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
                <div class="flex items-center flex-wrap gap-1.5">
                    <span class="font-mono font-bold text-xs text-indigo-900 bg-indigo-50 px-2 py-0.5 rounded-md border border-indigo-200">{{ $batch->batch_number }}</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ $batch->status_badge['class'] }}">{{ $batch->status_badge['label'] }}</span>
                </div>
                <h4 class="font-extrabold text-sm text-slate-900 mt-1.5 leading-snug">{{ $batch->title }}</h4>
                @if ($batch->notes)
                    <p class="text-[11px] text-slate-500 mt-0.5">{{ $batch->notes }}</p>
                @endif
            </div>
            <div class="text-right text-[10px] text-slate-400 shrink-0">
                <div>Diajukan: <strong class="text-slate-700">{{ $batch->created_at?->format('d M Y H:i') ?? '-' }}</strong></div>
                <div>Pengaju: <strong class="text-slate-700">{{ $batch->requestedBy?->name ?? 'User Dihapus' }}</strong></div>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-center pt-2.5 border-t border-slate-100">
            <div class="p-2 rounded-xl bg-slate-50 border border-slate-200/70">
                <span class="text-[9px] uppercase font-bold text-slate-500 block">Total Item</span>
                <span class="font-black text-sm text-slate-900">{{ $p['total'] }}</span>
            </div>
            <div class="p-2 rounded-xl bg-indigo-50/70 border border-indigo-200/60">
                <span class="text-[9px] uppercase font-bold text-indigo-700 block">Lolos / Proses</span>
                <span class="font-black text-sm text-indigo-900">{{ $p['verified'] + $p['approved_head'] }}</span>
            </div>
            <div class="p-2 rounded-xl bg-emerald-50/70 border border-emerald-200/60">
                <span class="text-[9px] uppercase font-bold text-emerald-700 block">Terdaftar Master</span>
                <span class="font-black text-sm text-emerald-900">{{ $p['registered'] }}</span>
            </div>
            <div class="p-2 rounded-xl bg-rose-50/70 border border-rose-200/60">
                <span class="text-[9px] uppercase font-bold text-rose-700 block">Ditolak / Duplikat</span>
                <span class="font-black text-sm text-rose-800">{{ $p['discarded_total'] }}</span>
            </div>
        </div>
    </div>

    {{-- 3. TIMELINE PELACAKAN 4 TAHAP --}}
    <div class="bg-white p-4 rounded-2xl border border-slate-200/90 shadow-2xs space-y-2.5">
        <h5 class="font-bold text-slate-400 text-[10px] tracking-wider uppercase">Pelacakan Tahapan Proses</h5>
        <div class="space-y-2">
            @foreach ($timelineSteps as $st)
                @php
                    $dotClass = match ($st['state']) {
                        'done' => 'bg-emerald-600 text-white',
                        'active' => 'bg-indigo-600 text-white ring-4 ring-indigo-100',
                        'rejected' => 'bg-rose-600 text-white',
                        'skipped' => 'bg-slate-200 text-slate-400',
                        default => 'bg-slate-200 text-slate-600',
                    };
                    $boxClass = match ($st['state']) {
                        'done' => 'bg-emerald-50/40 border-emerald-200/80',
                        'active' => 'bg-indigo-50/60 border-indigo-300',
                        'rejected' => 'bg-rose-50/50 border-rose-200',
                        default => 'bg-slate-50/60 border-slate-200/70',
                    };
                @endphp
                <div class="p-3 rounded-xl border flex items-start gap-3 {{ $boxClass }}">
                    <div class="w-6 h-6 rounded-full flex items-center justify-center text-[10px] font-bold shrink-0 mt-0.5 {{ $dotClass }}">
                        @if ($st['state'] === 'done')
                            <i class="fa-solid fa-check text-[9px]"></i>
                        @elseif ($st['state'] === 'rejected')
                            <i class="fa-solid fa-xmark text-[9px]"></i>
                        @elseif ($st['state'] === 'skipped')
                            <i class="fa-solid fa-minus text-[9px]"></i>
                        @else
                            {{ $st['num'] }}
                        @endif
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center justify-between gap-1">
                            <span class="font-bold text-xs text-slate-900">{{ $st['num'] }}. {{ $st['title'] }}</span>
                            <span class="text-[10px] font-mono text-slate-400">{{ $st['time'] }}</span>
                        </div>
                        <p class="text-[11px] font-semibold text-slate-700 mt-0.5">PIC: {{ $st['pic'] }}</p>
                        <p class="text-[11px] text-slate-500 mt-0.5 leading-snug">{{ $st['note'] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- 4. DAFTAR KOMPONEN DI DALAM BATCH --}}
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs overflow-hidden">
        <div class="px-4 py-2.5 bg-slate-50/90 border-b border-slate-200/80 flex items-center justify-between gap-2">
            <h5 class="font-bold text-[10px] uppercase tracking-wider text-slate-500">Daftar Komponen ({{ $batch->items->count() }} Item)</h5>
            <span class="text-[10px] text-slate-400">Klik foto untuk memperbesar</span>
        </div>
        <div class="divide-y divide-slate-100">
            @foreach ($batch->items as $item)
                @php
                    $rowCopyText = implode("\t", [$item->effective_code, $item->effective_name, $item->material_type, $item->dimensions_summary]);
                @endphp
                <div class="p-3.5 space-y-2">
                    <div class="flex flex-wrap items-start justify-between gap-2.5">
                        <div class="flex items-start gap-2.5 min-w-0 flex-1">
                            @if ($item->photo_url)
                                <button type="button"
                                        data-preview-url="{{ $item->photo_url }}"
                                        data-preview-pdf="{{ $item->is_pdf_photo ? '1' : '0' }}"
                                        data-preview-title="{{ $item->effective_code }} - {{ $item->effective_name }}"
                                        @click="openPreview($el.dataset.previewUrl, $el.dataset.previewPdf === '1', $el.dataset.previewTitle)"
                                        class="w-11 h-11 rounded-xl overflow-hidden border border-slate-200 bg-slate-50 flex items-center justify-center shrink-0 cursor-pointer hover:border-indigo-400 transition"
                                        title="Klik untuk memperbesar">
                                    @if ($item->is_pdf_photo)
                                        <i class="fa-solid fa-file-pdf text-rose-600 text-lg"></i>
                                    @else
                                        <img src="{{ $item->photo_url }}" alt="{{ $item->effective_name }}" class="w-full h-full object-cover">
                                    @endif
                                </button>
                            @else
                                <div class="w-11 h-11 rounded-xl border border-dashed border-slate-300 bg-slate-50 flex items-center justify-center text-slate-400 shrink-0">
                                    <i class="fa-regular fa-image text-xs"></i>
                                </div>
                            @endif

                            <div class="min-w-0 flex-1">
                                <div class="flex items-center flex-wrap gap-1.5">
                                    <span class="font-mono font-bold text-xs text-indigo-900">{{ $item->effective_code }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-medium border {{ $item->status_badge['class'] }}">{{ $item->status_badge['label'] }}</span>
                                </div>
                                <p class="font-bold text-xs text-slate-900 mt-0.5">{{ $item->effective_name }}</p>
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
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    Bahan: <strong class="text-slate-700">{{ $item->material_type }}</strong> &bull;
                                    Ukuran: <span class="font-mono text-slate-700">{{ $item->dimensions_summary }}</span>
                                </p>
                                @if ($item->requester_notes)
                                    <p class="text-[10px] text-slate-400 mt-0.5">Cat. Pengaju: {{ $item->requester_notes }}</p>
                                @endif
                            </div>
                        </div>

                        <div class="flex items-center flex-wrap gap-1 shrink-0">
                            <button type="button"
                                    data-copy-text="{{ $item->effective_code }}"
                                    @click="copyText($el.dataset.copyText, 'Kode disalin!')"
                                    class="px-2 py-1 bg-slate-100 hover:bg-indigo-100 hover:text-indigo-800 text-slate-600 text-[10px] font-semibold rounded-lg border border-slate-200 transition cursor-pointer"
                                    title="Salin Kode">
                                <i class="fa-regular fa-copy mr-0.5"></i>Kode
                            </button>
                            <button type="button"
                                    data-copy-text="{{ $rowCopyText }}"
                                    @click="copyText($el.dataset.copyText, 'Baris ERP disalin!')"
                                    class="px-2 py-1 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-[10px] font-semibold rounded-lg border border-indigo-200 transition cursor-pointer"
                                    title="Salin Baris Tab ERP">
                                <i class="fa-solid fa-table-columns mr-0.5"></i>ERP
                            </button>
                            @if ($item->registeredComponent)
                                @can('master-komponen.view')
                                <a href="{{ route('components.show', $item->registeredComponent) }}"
                                   class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white text-[10px] font-semibold rounded-lg transition">
                                    Master &rarr;
                                </a>
                                @endcan
                            @endif
                        </div>
                    </div>

                    @if ($item->engineering_notes || $item->head_approval_notes || $item->duplicateReferenceComponent || $item->item_status === 'registered')
                        <div class="pl-0 sm:pl-12 space-y-1 text-[11px]">
                            @if ($item->engineering_notes)
                                <p class="{{ $item->item_status === 'eliminated_duplicate' ? 'text-rose-700 bg-rose-50 px-2.5 py-1 rounded-lg border border-rose-200' : 'text-indigo-700' }}">
                                    <strong>Keterangan Engineering:</strong> {{ $item->engineering_notes }}
                                </p>
                            @endif
                            @if ($item->duplicateReferenceComponent)
                                @can('master-komponen.view')
                                <p class="text-blue-700">
                                    Part Eksisting di Master:
                                    <a href="{{ route('components.show', $item->duplicateReferenceComponent) }}" target="_blank" class="font-mono font-bold underline">
                                        {{ $item->duplicateReferenceComponent->part_number }} - {{ $item->duplicateReferenceComponent->name }} &rarr;
                                    </a>
                                </p>
                                @endcan
                            @endif
                            @if ($item->head_approval_notes)
                                <p class="{{ $item->item_status === 'rejected_head' ? 'text-rose-700 bg-rose-50 px-2.5 py-1 rounded-lg border border-rose-200' : 'text-purple-700' }}">
                                    <strong>Catatan Kepala Engineering:</strong> {{ $item->head_approval_notes }}
                                </p>
                            @endif
                            @if ($item->item_status === 'registered')
                                <p class="text-emerald-700">
                                    <i class="fa-solid fa-circle-check mr-1"></i>
                                    Satuan: <strong>{{ $item->uom }}</strong> &bull; Safety Stock: <strong>{{ $item->minimum_stock ?? 0 }}</strong>
                                    @if ($item->defaultLocation)
                                        &bull; Rak: <strong class="font-mono">{{ $item->defaultLocation->full_rack_code ?? ($item->defaultLocation->rack_code ?: $item->defaultLocation->code) }}</strong>
                                    @endif
                                    &bull; Disahkan oleh <strong>{{ $item->finalizedBy?->name ?? '-' }}</strong>
                                </p>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    {{-- 5. KARTU AKSI CEPAT BERBASIS GILIRAN (PERSIS GAYA WR) --}}
    @if ($availableAction)
        @php
            $ctaCardClass = match ($availableAction['color']) {
                'amber' => 'border-amber-300 from-amber-50/90 via-orange-50/40 to-white',
                'purple' => 'border-purple-300 from-purple-50/90 via-indigo-50/40 to-white',
                'blue' => 'border-blue-300 from-blue-50/90 via-sky-50/40 to-white',
                default => 'border-indigo-200 from-indigo-50/90 to-white',
            };
            $ctaIconBg = match ($availableAction['color']) {
                'amber' => 'bg-amber-500 text-slate-950',
                'purple' => 'bg-purple-600 text-white',
                'blue' => 'bg-blue-600 text-white',
                default => 'bg-indigo-600 text-white',
            };
            $ctaBtnClass = match ($availableAction['color']) {
                'amber' => 'bg-amber-500 hover:bg-amber-600 text-slate-950',
                'purple' => 'bg-purple-600 hover:bg-purple-700 text-white',
                'blue' => 'bg-blue-600 hover:bg-blue-700 text-white',
                default => 'bg-indigo-600 hover:bg-indigo-700 text-white',
            };
        @endphp
        <div class="p-4 rounded-2xl border bg-gradient-to-r flex flex-col sm:flex-row items-center justify-between gap-3 shadow-xs {{ $ctaCardClass }}">
            <div class="flex items-center gap-3 min-w-0 flex-1">
                <div class="w-10 h-10 rounded-xl flex items-center justify-center text-sm font-bold shrink-0 shadow-2xs {{ $ctaIconBg }}">
                    <i class="fa-solid {{ $availableAction['icon'] }}"></i>
                </div>
                <div class="min-w-0 flex-1">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-600 block">Giliran Anda — Langkah Siap Dikerjakan:</span>
                    <h4 class="font-extrabold text-slate-900 text-xs sm:text-sm truncate mt-0.5">{{ $availableAction['label'] }}</h4>
                    <p class="text-[11px] text-slate-600">{{ $availableAction['description'] }}</p>
                </div>
            </div>
            <button type="button"
                    @click="switchModalMode({{ $batch->id }}, '{{ $availableAction['mode'] }}')"
                    class="w-full sm:w-auto px-4 py-2.5 font-extrabold text-xs rounded-xl shadow-sm transition inline-flex items-center justify-center gap-2 shrink-0 cursor-pointer {{ $ctaBtnClass }}">
                <i class="fa-solid fa-bolt"></i>
                <span>{{ $availableAction['cta_label'] }}</span>
                <i class="fa-solid fa-arrow-right text-[10px]"></i>
            </button>
        </div>
    @elseif (!$batch->is_final)
        <div class="p-3.5 rounded-2xl bg-slate-200/60 border border-slate-300/70 text-slate-600 flex items-center gap-2.5">
            <i class="fa-solid fa-hourglass-half text-slate-500 text-sm shrink-0"></i>
            <p class="text-[11px] leading-snug">
                <strong>Mode Pemantauan:</strong> Saat ini batch berada pada tahap <strong>{{ $batch->waiting_stage_label }}</strong>. Aksi hanya terbuka bagi akun yang mendapat giliran pada tahap aktif.
            </p>
        </div>
    @endif
</div>

{{-- Sticky Footer --}}
<div class="px-5 py-3 bg-white border-t border-slate-200 flex items-center justify-between gap-2 shrink-0">
    <span class="text-[11px] text-slate-400 hidden sm:inline">
        Batch {{ $batch->batch_number }} &bull; {{ $p['total'] }} Komponen
    </span>
    <button type="button"
            @click="closeBatchModal()"
            class="ml-auto px-5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs transition flex items-center gap-1.5 cursor-pointer">
        <i class="fa-solid fa-arrow-left text-xs"></i>
        <span>Kembali / Tutup</span>
    </button>
</div>
