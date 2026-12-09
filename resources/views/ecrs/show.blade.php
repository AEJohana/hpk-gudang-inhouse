<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-2.5 sm:gap-4 w-full">
            <div class="flex items-center space-x-2 sm:space-x-3 min-w-0">
                <a href="{{ route('ecrs.index') }}"
                   class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200/80 flex items-center justify-center text-slate-700 transition shrink-0 cursor-pointer"
                   title="Kembali ke Daftar ECR">
                    <i class="fa-solid fa-arrow-left text-xs text-slate-600"></i>
                </a>
                <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-purple-50 border border-purple-200/80 flex items-center justify-center text-purple-700 shrink-0">
                    <i class="fa-solid fa-file-pen text-sm"></i>
                </div>
                <div class="min-w-0">
                    <div class="flex items-center flex-wrap gap-1.5">
                        <span class="font-mono text-[11px] font-semibold text-purple-900 bg-purple-100 px-2 py-0.5 rounded-md shrink-0">{{ $ecr->ecr_number }}</span>
                        @if ($ecr->revision_code)
                            <span class="font-mono text-[10px] font-bold text-purple-800 bg-purple-50 border border-purple-200 px-1.5 py-0.5 rounded-md shrink-0">{{ $ecr->revision_code }}</span>
                        @endif
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-medium border shrink-0 {{ $ecr->status_badge['class'] }}">
                            {{ $ecr->status_badge['label'] }}
                        </span>
                    </div>
                    <h2 class="font-semibold text-sm sm:text-base text-[#0a2342] tracking-tight leading-tight truncate mt-0.5">
                        {{ $ecr->title }}
                    </h2>
                </div>
            </div>

            <div class="flex items-center flex-wrap justify-end gap-1.5 shrink-0 ml-auto">
                <a href="{{ route('ecrs.print', $ecr) }}"
                   target="_blank"
                   class="px-3 py-1.5 bg-slate-900 hover:bg-slate-800 text-white font-medium text-xs rounded-xl shadow-xs transition inline-flex items-center space-x-1.5 whitespace-nowrap">
                    <i class="fa-solid fa-print text-[11px]"></i>
                    <span class="hidden sm:inline">Cetak A4</span>
                </a>

                @if ($canModifyPending)
                    <a href="{{ route('ecrs.edit', $ecr) }}"
                       class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium text-xs rounded-xl border border-slate-200 transition inline-flex items-center space-x-1 whitespace-nowrap">
                        <i class="fa-solid fa-pen text-[10px]"></i>
                        <span class="hidden sm:inline">Edit</span>
                    </a>
                    <button type="button"
                            @click="$dispatch('open-ecr-cancel-modal')"
                            class="px-3 py-1.5 bg-white hover:bg-rose-50 text-rose-600 font-medium text-xs rounded-xl border border-rose-200 transition cursor-pointer whitespace-nowrap">
                        Batalkan
                    </button>
                @endif

                @can('ecr.approve')
                    @if ($ecr->status === 'submitted')
                        <button type="button"
                                @click="$dispatch('open-ecr-reject-modal')"
                                class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 font-medium text-xs rounded-xl border border-rose-200 transition cursor-pointer whitespace-nowrap">
                            Tolak
                        </button>
                        <button type="button"
                                @click="$dispatch('open-ecr-approve-modal')"
                                class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-medium text-xs rounded-xl shadow-xs transition inline-flex items-center space-x-1.5 cursor-pointer whitespace-nowrap">
                            <i class="fa-solid fa-check text-[11px]"></i>
                            <span>Setujui ECR</span>
                        </button>
                    @endif
                @endcan
            </div>
        </div>
    </x-slot>

    @php
        $oldDims = is_array($ecr->old_dimensions) ? $ecr->old_dimensions : [];
        $newDims = is_array($ecr->new_dimensions) ? $ecr->new_dimensions : [];
        $currentStock = $liveImpact['total_stock'] ?? ($ecr->component?->total_stock ?? 0);
        $activeWrs = $liveImpact['active_work_requests'] ?? [];
        $stockLocs = $liveImpact['stock_locations'] ?? [];
    @endphp

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-4 space-y-4"
         x-data="{
            approveModal: false,
            rejectModal: false,
            cancelModal: false,
            previewModal: false,
            previewUrl: '',
            previewIsPdf: false,
            openPreview(url, isPdf) {
                this.previewUrl = url;
                this.previewIsPdf = isPdf;
                this.previewModal = true;
            }
         }"
         @open-ecr-approve-modal.window="approveModal = true"
         @open-ecr-reject-modal.window="rejectModal = true"
         @open-ecr-cancel-modal.window="cancelModal = true"
         @keydown.escape.window="approveModal = false; rejectModal = false; cancelModal = false; previewModal = false">

        {{-- Target Component Preview Card --}}
        <div class="bg-white rounded-xl p-4 border border-slate-200/80 shadow-2xs flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center space-x-3 min-w-0">
                <img src="{{ $ecr->component?->image_url ?? asset('images/logo_hpk.webp') }}"
                     alt="{{ $ecr->component?->name ?? 'Komponen' }}"
                     class="w-12 h-12 rounded-xl object-cover border border-slate-200 bg-slate-50 shrink-0">
                <div class="min-w-0">
                    <span class="text-[10px] uppercase font-semibold text-slate-400">Komponen Target Revisi</span>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="font-semibold text-sm text-slate-900 truncate">{{ $ecr->component?->name ?? 'Komponen Dihapus' }}</h3>
                        @if ($ecr->component?->current_revision)
                            <span class="font-mono text-[10px] font-bold px-1.5 py-0.5 rounded bg-purple-100 text-purple-800">{{ $ecr->component->current_revision }}</span>
                        @endif
                    </div>
                    <div class="flex items-center flex-wrap gap-x-2 text-xs text-slate-500 mt-0.5">
                        <span class="font-mono font-semibold text-slate-700">{{ $ecr->component?->part_number ?? '-' }}</span>
                        <span>&bull;</span>
                        <span>Stok Saat Ini: <strong class="text-slate-800">{{ rtrim(rtrim(number_format((float) $currentStock, 2, '.', ''), '0'), '.') }} {{ $ecr->component?->uom ?? '' }}</strong></span>
                    </div>
                </div>
            </div>
            @if ($ecr->component)
                @can('master-komponen.view')
                <a href="{{ route('components.show', $ecr->component) }}" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium text-xs rounded-lg transition shrink-0">
                    Lihat Master Part &rarr;
                </a>
                @endcan
            @endif
        </div>

        {{-- Kartu Analisis Dampak Stok & WR Aktif --}}
        <div class="rounded-xl p-4 border shadow-2xs space-y-2.5 {{ count($activeWrs) > 0 ? 'bg-amber-50/70 border-amber-300' : 'bg-white border-slate-200/80' }}">
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-700 flex items-center gap-1.5">
                    <i class="fa-solid fa-radar text-purple-600"></i>
                    <span>Analisis Dampak Stok &amp; Work Request Aktif</span>
                </h3>
                @if (count($activeWrs) > 0)
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-200 text-amber-950">
                        <i class="fa-solid fa-triangle-exclamation mr-1"></i>{{ count($activeWrs) }} WR Sedang Berjalan
                    </span>
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div class="bg-white rounded-lg p-3 border border-slate-200/80">
                    <span class="text-[10px] uppercase font-semibold text-slate-400 block">Sebaran Stok Lama di Gudang</span>
                    <p class="font-semibold text-slate-900 mt-0.5">{{ rtrim(rtrim(number_format((float) $currentStock, 2, '.', ''), '0'), '.') }} {{ $ecr->component?->uom ?? 'PCS' }}</p>
                    @if (!empty($stockLocs))
                        <div class="flex flex-wrap gap-1.5 mt-1.5">
                            @foreach ($stockLocs as $sl)
                                <span class="font-mono text-[10px] px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-slate-700">
                                    {{ $sl['code'] }}: <strong>{{ rtrim(rtrim(number_format((float) $sl['quantity'], 2, '.', ''), '0'), '.') }}</strong>
                                </span>
                            @endforeach
                        </div>
                    @else
                        <p class="text-[11px] text-slate-400 mt-0.5">Tidak ada saldo aktif di rak.</p>
                    @endif
                </div>

                <div class="bg-white rounded-lg p-3 border {{ count($activeWrs) > 0 ? 'border-amber-300' : 'border-slate-200/80' }}">
                    <span class="text-[10px] uppercase font-semibold text-slate-400 block">Work Request (WR) Aktif di Produksi</span>
                    @if (count($activeWrs) > 0)
                        <ul class="mt-1 space-y-1">
                            @foreach ($activeWrs as $wr)
                                <li class="flex items-center justify-between gap-2 text-[11px]">
                                    <a href="{{ $wr['url'] }}" class="font-mono font-semibold text-amber-900 hover:underline truncate">{{ $wr['wri_number'] }}</a>
                                    <span class="text-[10px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 shrink-0">{{ $wr['dept_penerima'] }} ({{ $wr['status'] }})</span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-[11px] text-emerald-700 font-medium mt-1"><i class="fa-solid fa-circle-check mr-1"></i>Tidak ada tiket WR aktif untuk komponen ini.</p>
                    @endif
                </div>
            </div>
        </div>

        {{-- Rincian Perubahan & Perbandingan Sebelum vs Sesudah --}}
        <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
            <h3 class="text-xs font-semibold text-slate-900 uppercase tracking-wider border-b border-slate-100 pb-2.5">
                Rincian Perubahan ({{ $ecr->revision_type_label }})
            </h3>

            @if ($ecr->revision_type === 'spec_change')
                {{-- Diff Nama Komponen --}}
                @if ($ecr->new_name)
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                            <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-400 block mb-1">Nama Lama</span>
                            <p class="text-xs font-medium text-slate-700">{{ $ecr->old_name ?: ($ecr->component?->name ?? '-') }}</p>
                        </div>
                        <div class="p-3 rounded-xl bg-purple-50/70 border border-purple-200">
                            <span class="text-[10px] font-semibold uppercase tracking-wider text-purple-700 block mb-1">Nama Baru yang Diusulkan</span>
                            <p class="text-xs font-semibold text-purple-950">{{ $ecr->new_name }}</p>
                        </div>
                    </div>
                @endif

                {{-- Diff Dimensi P / L-D / T --}}
                @if (!empty($oldDims) || !empty($newDims))
                    <div class="overflow-x-auto border border-slate-200 rounded-xl">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-[10px] uppercase font-semibold text-slate-500">
                                    <th class="py-2 px-3">Parameter Dimensi</th>
                                    <th class="py-2 px-3">Sebelum Revisi (Lama)</th>
                                    <th class="py-2 px-3 text-purple-800">Sesudah Revisi (Baru)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ([
                                    'length_mm' => 'Panjang (mm)',
                                    'width_or_diameter_mm' => 'Diameter / Lebar (mm)',
                                    'thickness_or_height_mm' => 'Tebal / Tinggi (mm)',
                                ] as $dimKey => $dimLabel)
                                    @php
                                        $oldVal = $oldDims[$dimKey] ?? null;
                                        $newVal = $newDims[$dimKey] ?? $oldVal;
                                        $changed = (string) ($oldVal ?? '') !== (string) ($newVal ?? '');
                                    @endphp
                                    <tr class="{{ $changed ? 'bg-purple-50/40' : '' }}">
                                        <td class="py-2 px-3 font-medium text-slate-700">{{ $dimLabel }}</td>
                                        <td class="py-2 px-3 font-mono text-slate-600">{{ $oldVal ?: '-' }}</td>
                                        <td class="py-2 px-3 font-mono {{ $changed ? 'font-bold text-purple-900' : 'text-slate-600' }}">
                                            {{ $newVal ?: '-' }}
                                            @if ($changed)
                                                <span class="ml-1.5 text-[9px] font-sans font-semibold px-1.5 py-0.5 rounded bg-purple-100 text-purple-800">Berubah</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                {{-- Kompatibilitas mundur data ECR historis lama (jika memiliki old_specification/new_specification) --}}
                @if ($ecr->old_specification || $ecr->new_specification)
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                            <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-400 block mb-1">Catatan Teknis Sebelumnya</span>
                            <div class="text-xs font-mono text-slate-700 whitespace-pre-line">{{ $ecr->old_specification ?: '-' }}</div>
                        </div>
                        <div class="p-3 rounded-xl bg-purple-50/60 border border-purple-200">
                            <span class="text-[10px] font-semibold uppercase tracking-wider text-purple-700 block mb-1">Catatan Teknis Baru</span>
                            <div class="text-xs font-mono text-purple-950 whitespace-pre-line">{{ $ecr->new_specification ?: '-' }}</div>
                        </div>
                    </div>
                @endif
            @elseif ($ecr->revision_type === 'part_replacement')
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                        <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-400 block mb-1">Komponen Lama</span>
                        <p class="font-mono font-semibold text-xs text-slate-800">{{ $ecr->component?->part_number ?? '-' }}</p>
                        <p class="text-xs text-slate-600">{{ $ecr->component?->name ?? 'Komponen Dihapus' }}</p>
                    </div>
                    <div class="p-3.5 rounded-xl bg-indigo-50/70 border border-indigo-200 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <span class="text-[10px] font-semibold uppercase tracking-wider text-indigo-700 block mb-1">Komponen Pengganti Resmi</span>
                            <p class="font-mono font-bold text-xs text-indigo-950">{{ $ecr->replacementComponent?->part_number ?? '-' }}</p>
                            <p class="text-xs text-indigo-900 truncate">{{ $ecr->replacementComponent?->name ?? 'Belum dipilih' }}</p>
                        </div>
                        @if ($ecr->replacementComponent)
                            <a href="{{ route('components.show', $ecr->replacementComponent) }}" class="px-2.5 py-1 bg-white hover:bg-indigo-100 text-indigo-700 text-[11px] font-semibold rounded-lg border border-indigo-200 shrink-0">
                                Lihat &rarr;
                            </a>
                        @endif
                    </div>
                </div>
            @elseif ($ecr->revision_type === 'discontinue')
                <div class="p-3.5 rounded-xl bg-rose-50/70 border border-rose-200 text-xs text-rose-900">
                    <p class="font-semibold"><i class="fa-solid fa-ban mr-1 text-rose-600"></i>Penghentian Pemakaian Komponen (Discontinue)</p>
                    <p class="text-[11px] text-rose-800 mt-0.5">
                        Status aktif komponen di Master Komponen: <strong>{{ $ecr->component?->is_active ? 'Masih Aktif' : 'Sudah Dinonaktifkan' }}</strong>.
                        Kebijakan stok lama: <strong>{{ $ecr->stock_policy_label }}</strong>.
                    </p>
                </div>
            @endif

            {{-- Justification --}}
            <div>
                <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 block mb-1">Alasan &amp; Latar Belakang Perubahan</span>
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-xs text-slate-800 leading-relaxed whitespace-pre-line">{{ $ecr->reason }}</div>
            </div>

            {{-- ECR Details Grid --}}
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-3 border-t border-slate-100 text-xs">
                <div>
                    <span class="text-slate-400 text-[10px] uppercase font-semibold">Jenis Revisi</span>
                    <span class="font-medium text-slate-900 mt-0.5 block">{{ $ecr->revision_type_label }}</span>
                </div>
                <div>
                    <span class="text-slate-400 text-[10px] uppercase font-semibold">Kebijakan Stok Lama</span>
                    <span class="font-medium text-slate-900 mt-0.5 block">{{ $ecr->stock_policy_label }}</span>
                </div>
                <div>
                    <span class="text-slate-400 text-[10px] uppercase font-semibold">Diajukan Oleh</span>
                    <span class="font-medium text-slate-900 mt-0.5 block">{{ $ecr->requestedBy?->name ?? 'User Dihapus' }}</span>
                    <span class="text-[10px] text-slate-400">{{ $ecr->created_at?->format('d M Y H:i') ?? '-' }}</span>
                </div>
                <div>
                    <span class="text-slate-400 text-[10px] uppercase font-semibold">Dokumen / Gambar CAD</span>
                    @if ($ecr->document_path)
                        <div class="flex items-center gap-2 mt-0.5 flex-wrap">
                            @if ($ecr->is_image_document || $ecr->is_pdf_document)
                                <button type="button"
                                        @click="openPreview(@js(asset($ecr->document_path)), @js($ecr->is_pdf_document))"
                                        class="font-semibold text-purple-700 hover:underline cursor-pointer">
                                    <i class="fa-solid fa-eye mr-0.5"></i>Pratinjau
                                </button>
                            @endif
                            <a href="{{ asset($ecr->document_path) }}" target="_blank" class="font-medium text-slate-600 hover:underline">
                                Unduh &rarr;
                            </a>
                        </div>
                        @if ($ecr->apply_document_to_master)
                            <span class="text-[10px] text-emerald-700 block mt-0.5"><i class="fa-solid fa-check mr-0.5"></i>Terapkan ke Master Part</span>
                        @endif
                    @else
                        <span class="text-slate-400 italic mt-0.5 block">Tidak ada lampiran</span>
                    @endif
                </div>
            </div>

            {{-- Approval Audit Status --}}
            @if ($ecr->approved_by)
                <div class="p-3.5 rounded-xl {{ $ecr->status === 'approved' ? 'bg-emerald-50 border border-emerald-200 text-emerald-900' : 'bg-rose-50 border border-rose-200 text-rose-900' }} text-xs">
                    <div class="flex items-center justify-between font-semibold flex-wrap gap-2">
                        <span>Status: {{ $ecr->status === 'approved' ? 'Telah Disetujui' : 'Telah Ditolak' }} oleh {{ $ecr->approvedBy?->name ?? 'User Dihapus' }}</span>
                        <span>{{ $ecr->approved_at ? $ecr->approved_at->format('d M Y H:i') : '' }}</span>
                    </div>
                    @if ($ecr->approval_notes)
                        <p class="mt-1 text-[11px] {{ $ecr->status === 'approved' ? 'text-emerald-700' : 'text-rose-700' }}">
                            Catatan: {{ $ecr->approval_notes }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        {{-- Panel Tindak Lanjut 1-Klik Pasca-Approval --}}
        @if ($ecr->status === 'approved' && $ecr->component)
            <div class="bg-white rounded-xl border border-emerald-200 shadow-2xs p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h4 class="text-xs font-bold text-emerald-950 flex items-center gap-1.5">
                        <i class="fa-solid fa-bolt text-emerald-600"></i>
                        <span>Tindak Lanjut Operasional Gudang &amp; Produksi</span>
                    </h4>
                    <p class="text-[11px] text-slate-500 mt-0.5">Lanjutkan eksekusi kebijakan stok lama atau pembaruan label QR untuk komponen ini.</p>
                </div>
                <div class="flex items-center flex-wrap gap-2">
                    @if ($ecr->stock_policy === 'immediate_scrap' && (float) $currentStock > 0)
                        @can('disposal.create')
                        <a href="{{ route('disposals.create', ['component_id' => $ecr->component_id]) }}"
                           class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 text-white text-xs font-medium rounded-lg transition inline-flex items-center gap-1.5">
                            <i class="fa-solid fa-trash-can text-[11px]"></i>
                            <span>Ajukan Disposal (Scrap)</span>
                        </a>
                        @endcan
                    @endif

                    @if ($ecr->stock_policy === 'rework' && (float) $currentStock > 0)
                        @can('work-request.create')
                        <a href="{{ route('work-requests.create', ['component_id' => $ecr->component_id]) }}"
                           class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-medium rounded-lg transition inline-flex items-center gap-1.5">
                            <i class="fa-solid fa-wrench text-[11px]"></i>
                            <span>Buat WR Rework</span>
                        </a>
                        @endcan
                    @endif

                    @can('label-qr.create')
                    <a href="{{ route('qr-requests.create', ['component_id' => $ecr->component_id]) }}"
                       class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium rounded-lg border border-slate-200 transition inline-flex items-center gap-1.5">
                        <i class="fa-solid fa-qrcode text-[11px]"></i>
                        <span>Cetak Label QR Baru</span>
                    </a>
                    @endcan
                </div>
            </div>
        @endif

        {{-- Modal 1: Approve ECR --}}
        <div x-show="approveModal" x-cloak class="fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4">
            <div @click.away="approveModal = false" class="bg-white rounded-2xl max-w-md w-full p-5 shadow-xl border border-slate-200 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                    <h3 class="font-semibold text-sm text-slate-900">Setujui Permohonan ECR?</h3>
                    <button type="button" @click="approveModal = false" class="text-slate-400 hover:text-slate-600 p-1 cursor-pointer">
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>
                </div>
                <p class="text-xs text-slate-500">Persetujuan akan menaikkan versi revisi komponen dan menerapkan perubahan teknis ke Master Komponen secara otomatis.</p>

                <form method="POST" action="{{ route('ecrs.approve', $ecr) }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="block text-[11px] font-medium text-slate-700 mb-1">Catatan Persetujuan (Opsional)</label>
                        <textarea name="approval_notes" rows="2" class="w-full text-xs p-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none" placeholder="Contoh: Disetujui, segera sosialisasikan ke tim fabrikasi..."></textarea>
                    </div>
                    <div class="flex justify-end space-x-2 pt-1">
                        <button type="button" @click="approveModal = false" class="px-3 py-1.5 text-xs font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer">Batal</button>
                        <button type="submit" class="px-4 py-1.5 text-xs font-medium text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg shadow-xs cursor-pointer">Konfirmasi Setujui</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal 2: Reject ECR --}}
        <div x-show="rejectModal" x-cloak class="fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4">
            <div @click.away="rejectModal = false" class="bg-white rounded-2xl max-w-md w-full p-5 shadow-xl border border-slate-200 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                    <h3 class="font-semibold text-sm text-slate-900">Tolak Permohonan ECR</h3>
                    <button type="button" @click="rejectModal = false" class="text-slate-400 hover:text-slate-600 p-1 cursor-pointer">
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>
                </div>
                <p class="text-xs text-slate-500">Masukkan alasan penolakan sebagai catatan untuk pengaju.</p>

                <form method="POST" action="{{ route('ecrs.reject', $ecr) }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="block text-[11px] font-medium text-slate-700 mb-1">Alasan Penolakan <span class="text-rose-500">*</span></label>
                        <textarea name="approval_notes" required rows="3" class="w-full text-xs p-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-rose-500 focus:outline-none" placeholder="Tuliskan alasan penolakan..."></textarea>
                    </div>
                    <div class="flex justify-end space-x-2 pt-1">
                        <button type="button" @click="rejectModal = false" class="px-3 py-1.5 text-xs font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer">Batal</button>
                        <button type="submit" class="px-4 py-1.5 text-xs font-medium text-white bg-rose-600 hover:bg-rose-700 rounded-lg shadow-xs cursor-pointer">Konfirmasi Tolak</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal 3: Cancel / Withdraw ECR --}}
        <div x-show="cancelModal" x-cloak class="fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4">
            <div @click.away="cancelModal = false" class="bg-white rounded-2xl max-w-md w-full p-5 shadow-xl border border-slate-200 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                    <h3 class="font-semibold text-sm text-slate-900">Batalkan Pengajuan ECR?</h3>
                    <button type="button" @click="cancelModal = false" class="text-slate-400 hover:text-slate-600 p-1 cursor-pointer">
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>
                </div>
                <p class="text-xs text-slate-600">Dokumen <strong>{{ $ecr->ecr_number }}</strong> yang masih menunggu persetujuan akan ditarik dan dihapus dari antrean ECR.</p>

                <form method="POST" action="{{ route('ecrs.destroy', $ecr) }}" class="flex justify-end space-x-2 pt-2">
                    @csrf
                    @method('DELETE')
                    <button type="button" @click="cancelModal = false" class="px-3 py-1.5 text-xs font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer">Kembali</button>
                    <button type="submit" class="px-4 py-1.5 text-xs font-medium text-white bg-rose-600 hover:bg-rose-700 rounded-lg shadow-xs cursor-pointer">Ya, Batalkan ECR</button>
                </form>
            </div>
        </div>

        {{-- Modal 4: Preview Lampiran (Gambar / PDF) --}}
        <div x-show="previewModal" x-cloak class="fixed inset-0 z-50 bg-slate-950/75 backdrop-blur-xs flex items-center justify-center p-4">
            <div @click.away="previewModal = false" class="bg-white rounded-2xl max-w-4xl w-full p-4 shadow-2xl border border-slate-200 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                    <h3 class="font-semibold text-sm text-slate-900">Pratinjau Lampiran {{ $ecr->ecr_number }}</h3>
                    <div class="flex items-center gap-2">
                        <a :href="previewUrl" target="_blank" class="px-2.5 py-1 text-xs font-medium text-purple-700 bg-purple-50 hover:bg-purple-100 rounded-lg">Buka Tab Baru</a>
                        <button type="button" @click="previewModal = false" class="text-slate-400 hover:text-slate-600 p-1 cursor-pointer">
                            <i class="fa-solid fa-xmark text-base"></i>
                        </button>
                    </div>
                </div>
                <div class="w-full max-h-[75vh] overflow-auto flex items-center justify-center bg-slate-50 rounded-xl border border-slate-200 p-2">
                    <template x-if="previewIsPdf">
                        <iframe :src="previewUrl" class="w-full h-[70vh] rounded-lg bg-white"></iframe>
                    </template>
                    <template x-if="!previewIsPdf && previewUrl">
                        <img :src="previewUrl" class="max-h-[70vh] object-contain rounded-lg">
                    </template>
                </div>
            </div>
        </div>

    </div>
</x-app-layout>
