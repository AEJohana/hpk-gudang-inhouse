<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-2.5 sm:gap-4 w-full">
            <div class="flex items-center space-x-2 sm:space-x-3 min-w-0">
                <a href="{{ route('component-generators.index') }}"
                   class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200/80 flex items-center justify-center text-slate-700 transition shrink-0 cursor-pointer"
                   title="Kembali ke Daftar Generator Komponen">
                    <i class="fa-solid fa-arrow-left text-xs text-slate-600"></i>
                </a>
                <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-indigo-50 border border-indigo-200/80 flex items-center justify-center text-indigo-700 shrink-0">
                    <i class="fa-solid fa-wand-magic-sparkles text-sm"></i>
                </div>
                <div class="min-w-0">
                    <div class="flex items-center flex-wrap gap-1.5">
                        <span class="font-mono text-[11px] font-semibold text-indigo-900 bg-indigo-100 px-2 py-0.5 rounded-md shrink-0">{{ $batch->batch_number }}</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-medium border shrink-0 {{ $batch->status_badge['class'] }}">
                            {{ $batch->status_badge['label'] }}
                        </span>
                    </div>
                    <h2 class="font-semibold text-sm sm:text-base text-[#0a2342] tracking-tight leading-tight truncate mt-0.5">
                        {{ $batch->title }}
                    </h2>
                </div>
            </div>

            <div class="flex items-center gap-1.5 shrink-0 ml-auto">
                <button type="button"
                        @click="$dispatch('cg-copy-bulk')"
                        class="px-3 py-1.5 bg-slate-900 hover:bg-slate-800 text-white font-medium text-xs rounded-xl shadow-xs transition inline-flex items-center space-x-1.5 cursor-pointer whitespace-nowrap"
                        title="Salin semua kode, nama, bahan & ukuran (format Tab untuk ERP/Excel)">
                    <i class="fa-regular fa-copy text-[11px] text-indigo-300"></i>
                    <span class="hidden sm:inline">Copy Semua (ERP/Excel)</span>
                    <span class="sm:hidden">Copy ERP</span>
                </button>
            </div>
        </div>
    </x-slot>

    @php
        $pendingEngCount = $batch->items->where('item_status', 'pending_engineering')->count();
        $verifiedItems = $batch->items->where('item_status', 'verified_engineering');
        $eliminatedItems = $batch->items->where('item_status', 'eliminated_duplicate');
        $approvedHeadItems = $batch->items->where('item_status', 'approved_head');
        $rejectedHeadItems = $batch->items->where('item_status', 'rejected_head');
        $registeredItems = $batch->items->where('item_status', 'registered');

        $currentStep = match ($batch->status) {
            'submitted' => 2,
            'pending_head_approval' => 3,
            'approved_engineering' => 4,
            'completed', 'closed_rejected' => 5,
            default => 1,
        };
    @endphp

    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-4 space-y-4"
         x-data="generatorShowPage(@js($erpBulkCopyText))"
         @cg-copy-bulk.window="copyText(bulkErpText, 'Seluruh daftar kode & nama berhasil disalin (format Tab ERP/Excel)!')"
         @keydown.escape.window="previewModal = false">

        {{-- Floating Copy Toast --}}
        <div x-show="copyToast"
             x-cloak
             x-transition
             class="fixed bottom-5 right-5 z-50 px-4 py-2.5 rounded-xl bg-[#0a2342] text-white text-xs font-semibold shadow-lg border border-indigo-400/40 flex items-center gap-2">
            <i class="fa-solid fa-circle-check text-emerald-400"></i>
            <span x-text="copyToast"></span>
        </div>

        @if($errors->any())
            <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
                <p class="font-semibold"><i class="fa-solid fa-triangle-exclamation mr-1"></i>Periksa kembali input Anda:</p>
                <ul class="list-disc list-inside ps-3">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Stepper 4 Tahap --}}
        <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs p-3.5">
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
                @foreach ([
                    1 => ['label' => '1. Pengajuan Gudang', 'sub' => $batch->requestedBy?->name ?? '-'],
                    2 => ['label' => '2. Cek Engineering', 'sub' => $batch->engineeringCheckedBy?->name ?? 'Menunggu verifikasi'],
                    3 => ['label' => '3. Approval Ka. Eng', 'sub' => $batch->headApprovedBy?->name ?? 'Menunggu keputusan'],
                    4 => ['label' => '4. Finalisasi Gudang', 'sub' => $registeredItems->count() . '/' . ($approvedHeadItems->count() + $registeredItems->count()) . ' terdaftar'],
                ] as $stepNum => $stepMeta)
                    @php
                        $done = $currentStep > $stepNum;
                        $active = $currentStep === $stepNum;
                    @endphp
                    <div class="p-2.5 rounded-xl border flex items-center gap-2.5 {{ $active ? 'bg-indigo-50/70 border-indigo-300' : ($done ? 'bg-emerald-50/50 border-emerald-200' : 'bg-slate-50 border-slate-200/70') }}">
                        <div class="w-6 h-6 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0 {{ $done ? 'bg-emerald-600 text-white' : ($active ? 'bg-indigo-600 text-white' : 'bg-slate-200 text-slate-600') }}">
                            @if ($done)
                                <i class="fa-solid fa-check text-[10px]"></i>
                            @else
                                {{ $stepNum }}
                            @endif
                        </div>
                        <div class="min-w-0">
                            <p class="font-semibold text-[11px] truncate {{ $active ? 'text-indigo-950' : ($done ? 'text-emerald-950' : 'text-slate-600') }}">{{ $stepMeta['label'] }}</p>
                            <p class="text-[10px] text-slate-500 truncate">{{ $stepMeta['sub'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- ===================================================================== --}}
        {{-- TAHAP 2: PANEL VERIFIKASI & ELIMINASI ENGINEERING                     --}}
        {{-- ===================================================================== --}}
        @if ($batch->status === 'submitted')
            <div class="bg-white rounded-xl border border-amber-200 shadow-2xs p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="text-xs font-bold text-amber-950 flex items-center gap-1.5">
                        <i class="fa-solid fa-magnifying-glass-chart text-amber-600"></i>
                        <span>Tahap Verifikasi &amp; Eliminasi Engineering</span>
                    </h3>
                    <p class="text-[11px] text-slate-600 mt-0.5">
                        Cek kode &amp; nama di sistem perusahaan (gunakan tombol <strong>Copy</strong>), lengkapi foto/CAD resmi, atau eliminasi item yang sudah ada di database.
                        Status cek: <strong>{{ $batch->items->count() - $pendingEngCount }} / {{ $batch->items->count() }} item selesai dicek</strong>.
                    </p>
                </div>
                @can('generator-komponen.verify')
                <form method="POST" action="{{ route('component-generators.submit-to-head', $batch) }}">
                    @csrf
                    <button type="submit"
                            @if($pendingEngCount > 0) disabled @endif
                            class="px-4 py-2 text-xs font-semibold rounded-xl shadow-xs transition whitespace-nowrap inline-flex items-center gap-1.5 {{ $pendingEngCount > 0 ? 'bg-slate-200 text-slate-500 cursor-not-allowed' : 'bg-purple-700 hover:bg-purple-800 text-white cursor-pointer' }}">
                        <i class="fa-solid fa-paper-plane text-[11px]"></i>
                        <span>Kirim ke Approval Ka. Engineering</span>
                    </button>
                </form>
                @endcan
            </div>

            {{-- Daftar Item untuk Diverifikasi Engineering --}}
            <div class="space-y-3">
                @foreach ($batch->items as $item)
                    @php
                        $dups = $potentialDuplicatesByItem[$item->id] ?? collect();
                        $rowCopyText = implode("\t", [$item->effective_code, $item->effective_name, $item->material_type, $item->dimensions_summary]);
                    @endphp
                    <div class="bg-white rounded-xl border {{ $item->item_status === 'eliminated_duplicate' ? 'border-rose-200 bg-rose-50/20' : ($item->item_status === 'verified_engineering' ? 'border-indigo-200' : 'border-slate-200/80') }} shadow-2xs p-4 space-y-3"
                         x-data="{ mode: '{{ $item->item_status === 'eliminated_duplicate' ? 'eliminate' : 'verify' }}', dupRefId: '{{ $item->duplicate_reference_component_id ?? '' }}', elimNotes: @js($item->engineering_notes ?? '') }">

                        {{-- Item Header + Quick Copy Tools --}}
                        <div class="flex flex-wrap items-start justify-between gap-2 pb-2.5 border-b border-slate-100">
                            <div class="flex items-center gap-2.5 min-w-0">
                                @if ($item->photo_url)
                                    @if ($item->is_pdf_photo)
                                        <button type="button" @click="openPreview(@js($item->photo_url), true)" class="w-10 h-10 rounded-lg bg-rose-50 border border-rose-200 text-rose-600 flex items-center justify-center shrink-0 cursor-pointer" title="Pratinjau PDF">
                                            <i class="fa-solid fa-file-pdf text-base"></i>
                                        </button>
                                    @else
                                        <button type="button" @click="openPreview(@js($item->photo_url), false)" class="w-10 h-10 rounded-lg overflow-hidden border border-slate-200 bg-slate-50 shrink-0 cursor-pointer">
                                            <img src="{{ $item->photo_url }}" class="w-full h-full object-cover">
                                        </button>
                                    @endif
                                @else
                                    <div class="w-10 h-10 rounded-lg border border-dashed border-slate-300 bg-slate-50 flex items-center justify-center text-slate-400 shrink-0">
                                        <i class="fa-regular fa-image text-xs"></i>
                                    </div>
                                @endif
                                <div class="min-w-0">
                                    <div class="flex items-center flex-wrap gap-1.5">
                                        <span class="font-mono font-bold text-xs text-indigo-900">{{ $item->effective_code }}</span>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-medium border {{ $item->status_badge['class'] }}">{{ $item->status_badge['label'] }}</span>
                                    </div>
                                    <p class="font-semibold text-xs text-slate-900 truncate">{{ $item->effective_name }}</p>
                                    <p class="text-[11px] text-slate-500">Bahan: <strong>{{ $item->material_type }}</strong> &bull; Ukuran: <span class="font-mono">{{ $item->dimensions_summary }}</span></p>
                                </div>
                            </div>

                            {{-- 3 Tombol Copy Cepat untuk Cek Sistem Perusahaan --}}
                            <div class="flex items-center flex-wrap gap-1.5 shrink-0">
                                <button type="button"
                                        @click="copyText(@js($item->effective_code), 'Kode ' + @js($item->effective_code) + ' disalin!')"
                                        class="px-2 py-1 bg-slate-100 hover:bg-indigo-100 hover:text-indigo-800 text-slate-700 text-[10px] font-semibold rounded-lg border border-slate-200 transition cursor-pointer">
                                    <i class="fa-regular fa-copy mr-1"></i>Copy Kode
                                </button>
                                <button type="button"
                                        @click="copyText(@js($item->effective_name), 'Nama komponen disalin!')"
                                        class="px-2 py-1 bg-slate-100 hover:bg-indigo-100 hover:text-indigo-800 text-slate-700 text-[10px] font-semibold rounded-lg border border-slate-200 transition cursor-pointer">
                                    <i class="fa-regular fa-copy mr-1"></i>Copy Nama
                                </button>
                                <button type="button"
                                        @click="copyText(@js($rowCopyText), 'Baris format ERP disalin!')"
                                        class="px-2 py-1 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 text-[10px] font-semibold rounded-lg border border-indigo-200 transition cursor-pointer">
                                    <i class="fa-solid fa-table-columns mr-1"></i>Copy Baris ERP
                                </button>
                            </div>
                        </div>

                        {{-- Auto-Detect Potential Duplicates in Master DB --}}
                        @if ($dups->isNotEmpty())
                            <div class="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-[11px] space-y-1.5">
                                <p class="font-bold text-amber-950 flex items-center gap-1.5">
                                    <i class="fa-solid fa-triangle-exclamation text-amber-600"></i>
                                    <span>Terdeteksi {{ $dups->count() }} komponen mirip di Master Komponen:</span>
                                </p>
                                <div class="space-y-1">
                                    @foreach ($dups as $dup)
                                        <div class="flex items-center justify-between gap-2 bg-white px-2.5 py-1.5 rounded-lg border border-amber-200/80">
                                            <div class="min-w-0">
                                                <span class="font-mono font-bold text-slate-900">{{ $dup->part_number }}</span>
                                                <span class="text-slate-600">&mdash; {{ $dup->name }}</span>
                                            </div>
                                            <div class="flex items-center gap-1.5 shrink-0">
                                                @can('generator-komponen.verify')
                                                <button type="button"
                                                        @click="mode = 'eliminate'; dupRefId = '{{ $dup->id }}'; elimNotes = 'Komponen sudah terdaftar di Master dengan kode {{ $dup->part_number }} ({{ addslashes($dup->name) }}). Silakan gunakan part eksisting tersebut.'"
                                                        class="px-2 py-0.5 bg-rose-100 hover:bg-rose-200 text-rose-800 text-[10px] font-semibold rounded cursor-pointer">
                                                    Tandai Duplikat Ini
                                                </button>
                                                @endcan
                                                @can('master-komponen.view')
                                                <a href="{{ route('components.show', $dup) }}" target="_blank" class="text-[10px] font-semibold text-blue-600 hover:underline">Lihat &rarr;</a>
                                                @endcan
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        {{-- Form Aksi Engineering (Verify / Eliminate) --}}
                        @can('generator-komponen.verify')
                            <div class="flex items-center gap-2">
                                <button type="button" @click="mode = 'verify'"
                                        :class="mode === 'verify' ? 'bg-indigo-600 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                                        class="px-3 py-1 rounded-lg text-[11px] font-semibold transition cursor-pointer">
                                    <i class="fa-solid fa-check mr-1"></i>Verifikasi &amp; Lanjutkan
                                </button>
                                <button type="button" @click="mode = 'eliminate'"
                                        :class="mode === 'eliminate' ? 'bg-rose-600 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                                        class="px-3 py-1 rounded-lg text-[11px] font-semibold transition cursor-pointer">
                                    <i class="fa-solid fa-ban mr-1"></i>Eliminasi (Sudah Ada di DB/ERP)
                                </button>
                            </div>

                            {{-- Mode Verify --}}
                            <form x-show="mode === 'verify'" method="POST" action="{{ route('component-generators.verify-item', [$batch, $item]) }}" enctype="multipart/form-data" class="space-y-2.5 pt-1 text-xs">
                                @csrf
                                <input type="hidden" name="action" value="verify">

                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Kode Komponen Final <span class="text-rose-500">*</span></label>
                                        <input type="text" name="final_code" value="{{ $item->effective_code }}" required class="w-full px-2.5 py-1.5 text-xs font-mono font-semibold uppercase border border-indigo-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Nama Standar Final <span class="text-rose-500">*</span></label>
                                        <input type="text" name="final_name" value="{{ $item->effective_name }}" required class="w-full px-2.5 py-1.5 text-xs border border-indigo-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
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
                                        <input type="file" name="photo" accept="image/*,.pdf" class="block w-full text-[11px] text-slate-500 file:mr-2.5 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-medium file:bg-slate-800 file:text-white hover:file:bg-slate-700 cursor-pointer">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Catatan Verifikasi Engineering (Opsional)</label>
                                        <input type="text" name="engineering_notes" value="{{ $item->item_status === 'verified_engineering' ? $item->engineering_notes : '' }}" placeholder="Misal: Sudah dicek di ERP, kode belum dipakai" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg">
                                    </div>
                                </div>

                                <div class="flex justify-end">
                                    <button type="submit" class="px-3.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-xs transition cursor-pointer">
                                        Simpan Verifikasi Item
                                    </button>
                                </div>
                            </form>

                            {{-- Mode Eliminate --}}
                            <form x-show="mode === 'eliminate'" x-cloak method="POST" action="{{ route('component-generators.verify-item', [$batch, $item]) }}" class="space-y-2.5 pt-1 text-xs">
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
                                    <button type="submit" class="px-3.5 py-1.5 bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold rounded-lg shadow-xs transition cursor-pointer">
                                        Simpan Eliminasi Duplikat
                                    </button>
                                </div>
                            </form>
                        @endcan
                    </div>
                @endforeach
            </div>

        {{-- ===================================================================== --}}
        {{-- TAHAP 3: RINGKASAN APPROVAL KEPALA ENGINEERING                        --}}
        {{-- ===================================================================== --}}
        @elseif ($batch->status === 'pending_head_approval')
            <div class="bg-white rounded-xl border border-purple-200 shadow-2xs p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-sm font-bold text-purple-950 flex items-center gap-1.5">
                            <i class="fa-solid fa-user-check text-purple-600"></i>
                            <span>Approval Kepala Engineering</span>
                        </h3>
                        <p class="text-xs text-slate-500">Tinjau seluruh komponen yang lolos verifikasi Engineering beserta daftar item yang dieliminasi.</p>
                    </div>
                    @can('generator-komponen.approve')
                        @if ($verifiedItems->isNotEmpty())
                            <button type="button"
                                    @click="$dispatch('cg-approve-all-items')"
                                    class="px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-semibold rounded-xl transition cursor-pointer">
                                <i class="fa-solid fa-check-double mr-1"></i>Pilih Setujui Semua ({{ $verifiedItems->count() }})
                            </button>
                        @endif
                    @endcan
                </div>

                @can('generator-komponen.approve')
                <form method="POST" action="{{ route('component-generators.head-decision', $batch) }}" class="space-y-4">
                    @csrf

                    {{-- Seksi A: Item Diusulkan Lolos Engineering --}}
                    <div class="space-y-2.5">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-indigo-800">
                            A. Komponen Diusulkan Lolos Verifikasi ({{ $verifiedItems->count() }} Item)
                        </h4>

                        @forelse ($verifiedItems as $vItem)
                            <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/70 space-y-2.5"
                                 x-data="{ dec: '{{ old("decisions.{$vItem->id}.decision", 'approve') }}' }"
                                 @cg-approve-all-items.window="dec = 'approve'">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        @if ($vItem->photo_url)
                                            <button type="button" @click="openPreview(@js($vItem->photo_url), @js($vItem->is_pdf_photo))" class="w-10 h-10 rounded-lg overflow-hidden border border-slate-200 bg-white flex items-center justify-center shrink-0 cursor-pointer">
                                                @if ($vItem->is_pdf_photo)
                                                    <i class="fa-solid fa-file-pdf text-rose-600 text-base"></i>
                                                @else
                                                    <img src="{{ $vItem->photo_url }}" class="w-full h-full object-cover">
                                                @endif
                                            </button>
                                        @endif
                                        <div class="min-w-0">
                                            <span class="font-mono font-bold text-xs text-indigo-900">{{ $vItem->effective_code }}</span>
                                            <p class="font-semibold text-xs text-slate-900">{{ $vItem->effective_name }}</p>
                                            <p class="text-[11px] text-slate-500">Bahan: <strong>{{ $vItem->material_type }}</strong> &bull; Ukuran: <span class="font-mono">{{ $vItem->dimensions_summary }}</span></p>
                                            @if ($vItem->engineering_notes)
                                                <p class="text-[11px] text-indigo-700 mt-0.5"><i class="fa-solid fa-note-sticky mr-1"></i>Cat. Eng: {{ $vItem->engineering_notes }}</p>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-2 shrink-0">
                                        <label class="px-3 py-1.5 rounded-lg text-xs font-semibold border cursor-pointer transition flex items-center gap-1.5"
                                               :class="dec === 'approve' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-slate-700 border-slate-300'">
                                            <input type="radio" name="decisions[{{ $vItem->id }}][decision]" value="approve" x-model="dec" class="hidden">
                                            <i class="fa-solid fa-check text-[10px]"></i> Setujui
                                        </label>
                                        <label class="px-3 py-1.5 rounded-lg text-xs font-semibold border cursor-pointer transition flex items-center gap-1.5"
                                               :class="dec === 'reject' ? 'bg-rose-600 text-white border-rose-600' : 'bg-white text-slate-700 border-slate-300'">
                                            <input type="radio" name="decisions[{{ $vItem->id }}][decision]" value="reject" x-model="dec" class="hidden">
                                            <i class="fa-solid fa-xmark text-[10px]"></i> Tolak
                                        </label>
                                    </div>
                                </div>

                                <div>
                                    <input type="text"
                                           name="decisions[{{ $vItem->id }}][notes]"
                                           value="{{ old("decisions.{$vItem->id}.notes") }}"
                                           :required="dec === 'reject'"
                                           :placeholder="dec === 'reject' ? 'Wajib isi alasan penolakan komponen ini...' : 'Catatan persetujuan Kepala Engineering (opsional)...'"
                                           :class="dec === 'reject' ? 'border-rose-300 bg-rose-50/40' : 'border-slate-200 bg-white'"
                                           class="w-full px-3 py-1.5 text-xs border rounded-lg focus:outline-none">
                                </div>
                            </div>
                        @empty
                            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-500 text-center">
                                Tidak ada komponen yang lolos verifikasi Engineering (seluruh item dieliminasi sebagai duplikat).
                            </div>
                        @endforelse
                    </div>

                    {{-- Seksi B: Ringkasan Item Dieliminasi Engineering --}}
                    @if ($eliminatedItems->isNotEmpty())
                        <div class="space-y-2 pt-2 border-t border-slate-100">
                            <h4 class="text-xs font-bold uppercase tracking-wider text-rose-700">
                                B. Komponen Dieliminasi Engineering — Sudah Ada di DB/ERP ({{ $eliminatedItems->count() }} Item)
                            </h4>
                            <div class="space-y-1.5">
                                @foreach ($eliminatedItems as $eItem)
                                    <div class="p-3 rounded-xl bg-rose-50/60 border border-rose-200 text-xs">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-semibold text-rose-950">{{ $eItem->requested_name }} <span class="font-mono text-rose-700">({{ $eItem->generated_code }})</span></span>
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-100 text-rose-800 border border-rose-200">Dieliminasi</span>
                                        </div>
                                        <p class="text-[11px] text-rose-800 mt-1"><strong>Keterangan Engineering:</strong> {{ $eItem->engineering_notes }}</p>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="pt-3 border-t border-slate-100 space-y-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-1">Catatan Ringkasan Kepala Engineering (Opsional)</label>
                            <textarea name="head_summary_notes" rows="2" placeholder="Catatan umum keputusan batch..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none">{{ old('head_summary_notes') }}</textarea>
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" class="px-5 py-2 bg-[#0a2342] hover:bg-slate-800 text-white text-xs font-semibold rounded-xl shadow-xs transition cursor-pointer">
                                Selesaikan Approval Kepala Engineering
                            </button>
                        </div>
                    </div>
                </form>
                @else
                    <p class="text-xs text-slate-500">Menunggu persetujuan dari akun yang memiliki otoritas <code>generator-komponen.approve</code>.</p>
                @endcan
            </div>

        {{-- ===================================================================== --}}
        {{-- TAHAP 4 & SELESAI: FINALISASI STAFF GUDANG + RINGKASAN LENGKAP        --}}
        {{-- ===================================================================== --}}
        @else
            {{-- Ringkasan Keputusan Kepala Engineering --}}
            @if ($batch->head_approved_by)
                <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs p-4 text-xs flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="font-semibold text-slate-900">Keputusan Kepala Engineering oleh {{ $batch->headApprovedBy?->name ?? 'User Dihapus' }}</span>
                        <span class="text-slate-400 ml-1">({{ $batch->head_approved_at?->format('d M Y H:i') }})</span>
                        @if ($batch->head_summary_notes)
                            <p class="text-[11px] text-slate-600 mt-0.5">Catatan: {{ $batch->head_summary_notes }}</p>
                        @endif
                    </div>
                    <div class="flex items-center gap-2 text-[11px] font-semibold">
                        <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800">{{ $registeredItems->count() }} Terdaftar Master</span>
                        <span class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-800">{{ $approvedHeadItems->count() }} Menunggu Gudang</span>
                        <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800">{{ $eliminatedItems->count() + $rejectedHeadItems->count() }} Ditolak/Duplikat</span>
                    </div>
                </div>
            @endif

            {{-- Form Finalisasi Staff Gudang untuk Item yang Disetujui --}}
            @if ($approvedHeadItems->isNotEmpty())
                <div class="space-y-3">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-blue-900 flex items-center gap-1.5">
                        <i class="fa-solid fa-boxes-packing text-blue-600"></i>
                        <span>Menunggu Finalisasi Staff Gudang ({{ $approvedHeadItems->count() }} Komponen)</span>
                    </h3>

                    @foreach ($approvedHeadItems as $aItem)
                        <div class="bg-white rounded-xl border border-blue-200 shadow-2xs p-4 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-2.5 border-b border-slate-100">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    @if ($aItem->photo_url)
                                        <button type="button" @click="openPreview(@js($aItem->photo_url), @js($aItem->is_pdf_photo))" class="w-11 h-11 rounded-lg overflow-hidden border border-slate-200 bg-slate-50 flex items-center justify-center shrink-0 cursor-pointer">
                                            @if ($aItem->is_pdf_photo)
                                                <i class="fa-solid fa-file-pdf text-rose-600 text-lg"></i>
                                            @else
                                                <img src="{{ $aItem->photo_url }}" class="w-full h-full object-cover">
                                            @endif
                                        </button>
                                    @else
                                        <div class="w-11 h-11 rounded-lg border border-dashed border-slate-300 bg-slate-50 flex items-center justify-center text-slate-400 shrink-0">
                                            <i class="fa-regular fa-image text-xs"></i>
                                        </div>
                                    @endif
                                    <div class="min-w-0">
                                        <span class="font-mono font-bold text-xs text-blue-900">{{ $aItem->effective_code }}</span>
                                        <p class="font-semibold text-xs text-slate-900">{{ $aItem->effective_name }}</p>
                                        <p class="text-[11px] text-slate-500">Bahan: <strong>{{ $aItem->material_type }}</strong> &bull; Ukuran: <span class="font-mono">{{ $aItem->dimensions_summary }}</span></p>
                                    </div>
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-100 text-blue-800 border border-blue-200">Siap Lengkapi Data Gudang</span>
                            </div>

                            @can('generator-komponen.finalize')
                            <form method="POST" action="{{ route('component-generators.finalize-item', [$batch, $aItem]) }}" enctype="multipart/form-data" class="space-y-3 text-xs">
                                @csrf
                                <div class="grid grid-cols-1 sm:grid-cols-4 gap-2.5">
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Kategori Komponen</label>
                                        <select name="category" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                                            <option value="">-- Pilih Kategori --</option>
                                            @foreach ($categories as $catKey => $catLabel)
                                                <option value="{{ $catKey }}">{{ $catLabel }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Satuan (UoM) <span class="text-rose-500">*</span></label>
                                        <select name="uom" required class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                                            @foreach ($uoms as $uom)
                                                <option value="{{ $uom }}">{{ $uom }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Safety Stock (Min)</label>
                                        <input type="number" name="minimum_stock" min="0" value="0" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Lokasi Rak Default</label>
                                        <select name="default_location_id" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                                            <option value="">-- HOLDING (Belum Ditempatkan) --</option>
                                            @foreach ($locations as $loc)
                                                <option value="{{ $loc->id }}">{{ $loc->full_rack_code ?? ($loc->rack_code ?: $loc->code) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Lantai (Opsional)</label>
                                        <input type="text" name="default_shelf_level" placeholder="L1" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Slot (Opsional)</label>
                                        <input type="text" name="default_slot_number" placeholder="01" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg">
                                    </div>
                                    <div class="col-span-2">
                                        <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Keterangan / Catatan Tambahan Gudang</label>
                                        <input type="text" name="warehouse_notes" placeholder="Catatan penyimpanan atau instruksi gudang..." class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg">
                                    </div>
                                </div>

                                @if (!$aItem->photo_path)
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Upload Foto Komponen (Opsional — Belum diunggah Engineering)</label>
                                        <input type="file" name="photo" accept="image/*,.pdf" class="block w-full text-[11px] text-slate-500 file:mr-2.5 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-medium file:bg-slate-800 file:text-white">
                                    </div>
                                @endif

                                <div class="flex justify-end pt-1">
                                    <button type="submit" class="px-4 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg shadow-xs transition inline-flex items-center gap-1.5 cursor-pointer">
                                        <i class="fa-solid fa-check-circle text-[11px]"></i>
                                        <span>Sahkan &amp; Masukkan ke Master Komponen</span>
                                    </button>
                                </div>
                            </form>
                            @endcan
                        </div>
                    @endforeach
                </div>
            @endif

            {{-- Daftar Item yang Sudah Terdaftar di Master Komponen --}}
            @if ($registeredItems->isNotEmpty())
                <div class="bg-white rounded-xl border border-emerald-200 shadow-2xs overflow-hidden">
                    <div class="px-4 py-3 bg-emerald-50/70 border-b border-emerald-200">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-emerald-900">Komponen Resmi Terdaftar di Master ({{ $registeredItems->count() }})</h3>
                    </div>
                    <div class="divide-y divide-slate-100 text-xs">
                        @foreach ($registeredItems as $rItem)
                            <div class="p-3.5 flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    @if ($rItem->photo_url)
                                        <button type="button" @click="openPreview(@js($rItem->photo_url), @js($rItem->is_pdf_photo))" class="w-9 h-9 rounded-lg overflow-hidden border border-slate-200 bg-slate-50 flex items-center justify-center shrink-0 cursor-pointer">
                                            @if ($rItem->is_pdf_photo)
                                                <i class="fa-solid fa-file-pdf text-rose-600"></i>
                                            @else
                                                <img src="{{ $rItem->photo_url }}" class="w-full h-full object-cover">
                                            @endif
                                        </button>
                                    @endif
                                    <div class="min-w-0">
                                        <span class="font-mono font-bold text-emerald-900">{{ $rItem->effective_code }}</span>
                                        <p class="font-semibold text-slate-900">{{ $rItem->effective_name }}</p>
                                        <p class="text-[11px] text-slate-500">
                                            Satuan: <strong>{{ $rItem->uom }}</strong> &bull; Safety Stock: <strong>{{ $rItem->minimum_stock ?? 0 }}</strong>
                                            &bull; Disahkan oleh {{ $rItem->finalizedBy?->name ?? '-' }}
                                        </p>
                                    </div>
                                </div>
                                @if ($rItem->registeredComponent)
                                    @can('master-komponen.view')
                                    <a href="{{ route('components.show', $rItem->registeredComponent) }}" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg transition shrink-0">
                                        Buka Master Part &rarr;
                                    </a>
                                    @endcan
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Daftar Item Dieliminasi / Ditolak Beserta Alasan Lengkap --}}
            @if ($eliminatedItems->isNotEmpty() || $rejectedHeadItems->isNotEmpty())
                <div class="bg-white rounded-xl border border-rose-200 shadow-2xs overflow-hidden">
                    <div class="px-4 py-3 bg-rose-50/70 border-b border-rose-200">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-rose-900">
                            Komponen Dieliminasi / Ditolak ({{ $eliminatedItems->count() + $rejectedHeadItems->count() }})
                        </h3>
                    </div>
                    <div class="divide-y divide-slate-100 text-xs">
                        @foreach ($eliminatedItems->concat($rejectedHeadItems) as $xItem)
                            <div class="p-3.5 space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <div>
                                        <span class="font-mono font-semibold text-slate-800">{{ $xItem->effective_code }}</span>
                                        <span class="font-semibold text-slate-900 ml-1">{{ $xItem->effective_name }}</span>
                                    </div>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-medium border {{ $xItem->status_badge['class'] }}">{{ $xItem->status_badge['label'] }}</span>
                                </div>
                                @if ($xItem->engineering_notes)
                                    <p class="text-[11px] text-rose-800"><strong>Keterangan Engineering:</strong> {{ $xItem->engineering_notes }}</p>
                                @endif
                                @if ($xItem->head_approval_notes)
                                    <p class="text-[11px] text-rose-800"><strong>Alasan Kepala Engineering:</strong> {{ $xItem->head_approval_notes }}</p>
                                @endif
                                @if ($xItem->duplicateReferenceComponent)
                                    @can('master-komponen.view')
                                    <p class="text-[11px] text-blue-700">
                                        Part eksisting di Master:
                                        <a href="{{ route('components.show', $xItem->duplicateReferenceComponent) }}" class="font-mono font-bold underline">
                                            {{ $xItem->duplicateReferenceComponent->part_number }} - {{ $xItem->duplicateReferenceComponent->name }} &rarr;
                                        </a>
                                    </p>
                                    @endcan
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        @endif

        {{-- Modal Preview Foto / PDF --}}
        <div x-show="previewModal" x-cloak class="fixed inset-0 z-50 bg-slate-950/75 backdrop-blur-xs flex items-center justify-center p-4">
            <div @click.away="previewModal = false" class="bg-white rounded-2xl max-w-4xl w-full p-4 shadow-2xl border border-slate-200 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                    <h3 class="font-semibold text-sm text-slate-900">Pratinjau Foto / Gambar CAD</h3>
                    <button type="button" @click="previewModal = false" class="text-slate-400 hover:text-slate-600 p-1 cursor-pointer">
                        <i class="fa-solid fa-xmark text-base"></i>
                    </button>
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

    <script>
        function generatorShowPage(bulkErpText) {
            return {
                bulkErpText: bulkErpText || '',
                copyToast: '',
                copyTimer: null,
                previewModal: false,
                previewUrl: '',
                previewIsPdf: false,

                openPreview(url, isPdf) {
                    this.previewUrl = url;
                    this.previewIsPdf = !!isPdf;
                    this.previewModal = true;
                },

                async copyText(text, message) {
                    try {
                        if (navigator.clipboard && window.isSecureContext) {
                            await navigator.clipboard.writeText(text);
                        } else {
                            const ta = document.createElement('textarea');
                            ta.value = text;
                            ta.style.position = 'fixed';
                            ta.style.opacity = '0';
                            document.body.appendChild(ta);
                            ta.focus();
                            ta.select();
                            document.execCommand('copy');
                            document.body.removeChild(ta);
                        }
                        this.copyToast = message || 'Disalin ke clipboard!';
                        clearTimeout(this.copyTimer);
                        this.copyTimer = setTimeout(() => { this.copyToast = ''; }, 2600);
                    } catch (e) {
                        console.error('Gagal menyalin teks:', e);
                    }
                }
            };
        }
    </script>
</x-app-layout>
