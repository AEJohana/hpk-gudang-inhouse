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
                    <div class="flex items-center space-x-2">
                        <span class="font-mono text-[11px] font-semibold text-purple-900 bg-purple-100 px-2 py-0.5 rounded-md shrink-0">{{ $ecr->ecr_number }}</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-medium border shrink-0 {{ $ecr->status_badge['class'] }}">
                            {{ $ecr->status_badge['label'] }}
                        </span>
                    </div>
                    <h2 class="font-semibold text-sm sm:text-base text-[#0a2342] tracking-tight leading-tight truncate mt-0.5">
                        {{ $ecr->title }}
                    </h2>
                </div>
            </div>

            <!-- Approval Actions (If user has ecr.approve authority & ECR is pending) -->
            @can('ecr.approve')
            @if ($ecr->status === 'submitted' || $ecr->status === 'reviewed_qc')
                <div class="flex items-center space-x-1.5 sm:space-x-2 shrink-0 ml-auto" x-data="{ approveModal: false, rejectModal: false }">
                    <button type="button" @click="rejectModal = true" class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 font-medium text-xs rounded-xl border border-rose-200 transition cursor-pointer whitespace-nowrap">
                        Tolak
                    </button>
                    <button type="button" @click="approveModal = true" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-medium text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer whitespace-nowrap">
                        <i class="fa-solid fa-check text-[11px]"></i>
                        <span>Setujui ECR</span>
                    </button>

                    <!-- Approve Modal -->
                    <div x-show="approveModal" x-cloak @keydown.escape.window="approveModal = false" class="fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4">
                        <div @click.away="approveModal = false" class="bg-white rounded-2xl max-w-md w-full p-5 shadow-xl border border-slate-200 space-y-3">
                            <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                                <h3 class="font-semibold text-sm text-slate-900">Setujui Permohonan ECR?</h3>
                                <button type="button" @click="approveModal = false" class="text-slate-400 hover:text-slate-600 p-1 cursor-pointer">
                                    <i class="fa-solid fa-xmark text-sm"></i>
                                </button>
                            </div>
                            <p class="text-xs text-slate-500">Persetujuan ECR akan memperbarui spesifikasi teknis komponen secara resmi di sistem gudang HPK.</p>

                            <form method="POST" action="{{ route('ecrs.approve', $ecr) }}" class="space-y-3">
                                @csrf
                                <div>
                                    <label class="block text-[11px] font-medium text-slate-700 mb-1">Catatan Persetujuan (Opsional)</label>
                                    <textarea name="approval_notes" rows="2" class="w-full text-xs p-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none" placeholder="Contoh: Disetujui sesuai rapat desain karoseri dump..."></textarea>
                                </div>

                                <div class="flex justify-end space-x-2 pt-1">
                                    <button type="button" @click="approveModal = false" class="px-3 py-1.5 text-xs font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer">Batal</button>
                                    <button type="submit" class="px-4 py-1.5 text-xs font-medium text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg shadow-xs cursor-pointer">Konfirmasi Setujui</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Reject Modal -->
                    <div x-show="rejectModal" x-cloak @keydown.escape.window="rejectModal = false" class="fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4">
                        <div @click.away="rejectModal = false" class="bg-white rounded-2xl max-w-md w-full p-5 shadow-xl border border-slate-200 space-y-3">
                            <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                                <h3 class="font-semibold text-sm text-slate-900">Tolak Permohonan ECR</h3>
                                <button type="button" @click="rejectModal = false" class="text-slate-400 hover:text-slate-600 p-1 cursor-pointer">
                                    <i class="fa-solid fa-xmark text-sm"></i>
                                </button>
                            </div>
                            <p class="text-xs text-slate-500">Silakan masukkan alasan penolakan untuk catatan tim engineering.</p>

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
                </div>
            @endif
            @endcan
        </div>
    </x-slot>

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-4 space-y-4">

        <!-- Target Component Preview Card -->
        <div class="bg-white rounded-xl p-4 border border-slate-200/80 shadow-2xs flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center space-x-3 min-w-0">
                <img src="{{ $ecr->component?->image_url ?? asset('images/logo_hpk.webp') }}"
                     alt="{{ $ecr->component?->name ?? 'Komponen' }}"
                     class="w-12 h-12 rounded-xl object-cover border border-slate-200 bg-slate-50 shrink-0">
                <div class="min-w-0">
                    <span class="text-[10px] uppercase font-semibold text-slate-400">Komponen Target Revisi</span>
                    <h3 class="font-semibold text-sm text-slate-900 truncate">{{ $ecr->component?->name ?? 'Komponen Dihapus' }}</h3>
                    <div class="flex items-center space-x-2 mt-0.5 text-xs text-slate-500">
                        <span class="font-mono font-semibold text-slate-700">{{ $ecr->component?->part_number ?? '-' }}</span>
                        <span>&bull;</span>
                        <span>Stok Saat Ini: <strong class="text-slate-800">{{ $ecr->component?->total_stock ?? 0 }} {{ $ecr->component?->uom ?? '' }}</strong></span>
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

        <!-- Specification Comparison Section (Diff View) -->
        <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
            <h3 class="text-xs font-semibold text-slate-900 uppercase tracking-wider border-b border-slate-100 pb-2.5">Perbandingan Spesifikasi Teknis</h3>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <!-- Old Spec -->
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                    <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-400 block mb-1.5">Spesifikasi Lama (Sebelum Revisi)</span>
                    <div class="text-xs font-mono text-slate-700 whitespace-pre-line leading-relaxed">
                        {{ $ecr->old_specification ?: 'Tidak ada spesifikasi lama.' }}
                    </div>
                </div>

                <!-- New Spec -->
                <div class="p-3.5 rounded-xl bg-purple-50/60 border border-purple-200">
                    <span class="text-[10px] font-semibold uppercase tracking-wider text-purple-700 block mb-1.5">Spesifikasi Baru yang Diusulkan</span>
                    <div class="text-xs font-mono text-purple-950 whitespace-pre-line leading-relaxed font-medium">
                        {{ $ecr->new_specification ?: '-' }}
                    </div>
                </div>
            </div>

            <!-- Justification -->
            <div class="pt-1">
                <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 block mb-1">Alasan &amp; Rekomendasi Engineering</span>
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-xs text-slate-800 leading-relaxed">
                    {{ $ecr->reason }}
                </div>
            </div>

            <!-- ECR Details Grid -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-3 border-t border-slate-100 text-xs">
                <div>
                    <span class="text-slate-400 text-[10px] uppercase font-semibold">Jenis Revisi</span>
                    <span class="font-medium text-slate-900 mt-0.5 block">{{ $ecr->revision_type_label }}</span>
                </div>
                <div>
                    <span class="text-slate-400 text-[10px] uppercase font-semibold">Kebijakan Stok Lama</span>
                    <span class="font-medium text-slate-900 mt-0.5 block">
                        {{ match($ecr->stock_policy) {
                            'run_out' => 'Habiskan Stok Lama (Run-Out)',
                            'immediate_scrap' => 'Langsung Scrap/Disposal',
                            'rework' => 'Rework Workshop',
                            default => $ecr->stock_policy
                        } }}
                    </span>
                </div>
                <div>
                    <span class="text-slate-400 text-[10px] uppercase font-semibold">Diajukan Oleh</span>
                    <span class="font-medium text-slate-900 mt-0.5 block">{{ $ecr->requestedBy?->name ?? 'User Dihapus' }}</span>
                    <span class="text-[10px] text-slate-400">{{ $ecr->created_at?->format('d M Y H:i') ?? '-' }}</span>
                </div>
                <div>
                    <span class="text-slate-400 text-[10px] uppercase font-semibold">Dokumen Pendukung</span>
                    @if ($ecr->document_path)
                        <a href="{{ asset($ecr->document_path) }}" target="_blank" class="font-medium text-purple-700 hover:underline mt-0.5 block">
                            Unduh File Lampiran &rarr;
                        </a>
                    @else
                        <span class="text-slate-400 italic mt-0.5 block">Tidak ada lampiran</span>
                    @endif
                </div>
            </div>

            <!-- Approval Audit Status -->
            @if ($ecr->approved_by)
                <div class="p-3.5 rounded-xl {{ $ecr->status === 'approved' ? 'bg-emerald-50 border border-emerald-200 text-emerald-900' : 'bg-rose-50 border border-rose-200 text-rose-900' }} text-xs">
                    <div class="flex items-center justify-between font-semibold">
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

    </div>
</x-app-layout>
