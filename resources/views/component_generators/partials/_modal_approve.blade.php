{{-- POP-UP 3B: AKSI TAHAP 3 — APPROVAL KEPALA ENGINEERING (AJAX) --}}
@php
    $verifiedItems = $batch->items->where('item_status', 'verified_engineering');
    $eliminatedItems = $batch->items->where('item_status', 'eliminated_duplicate');
@endphp

<form method="POST"
      action="{{ route('component-generators.head-decision', $batch) }}"
      data-cg-ajax-form="head-decision"
      class="flex flex-col flex-1 min-h-0 overflow-hidden">
    @csrf

    {{-- Sticky Header --}}
    <div class="px-5 py-3.5 bg-white border-b border-slate-200/90 flex flex-wrap items-center justify-between gap-2.5 shrink-0">
        <div class="flex items-center gap-2.5 min-w-0">
            <button type="button"
                    @click="switchModalMode({{ $batch->id }}, 'detail')"
                    class="px-2.5 py-1 text-xs font-bold text-slate-700 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 rounded-xl border border-slate-200 transition inline-flex items-center gap-1.5 cursor-pointer shrink-0">
                <i class="fa-solid fa-arrow-left text-xs text-slate-500"></i>
                <span>Detail</span>
            </button>
            <div class="min-w-0">
                <div class="flex items-center flex-wrap gap-1.5">
                    <span class="font-mono text-[11px] font-bold text-purple-900 bg-purple-100 border border-purple-300 px-2 py-0.5 rounded-lg">{{ $batch->batch_number }}</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-800 border border-indigo-200">{{ $verifiedItems->count() }} Lolos Eng</span>
                    @if ($eliminatedItems->isNotEmpty())
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">{{ $eliminatedItems->count() }} Dieliminasi</span>
                    @endif
                </div>
                <h3 id="cg-batch-modal-title" class="font-extrabold text-xs sm:text-sm text-[#0a2342] truncate mt-0.5">
                    Approval Kepala Engineering &mdash; {{ $batch->title }}
                </h3>
            </div>
        </div>

        <div class="flex items-center gap-1.5 shrink-0">
            @if ($verifiedItems->isNotEmpty())
                <button type="button"
                        @click="$dispatch('cg-approve-all-items')"
                        class="px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-bold rounded-xl transition cursor-pointer">
                    <i class="fa-solid fa-check-double mr-1"></i>Setujui Semua ({{ $verifiedItems->count() }})
                </button>
            @endif
            <button type="button"
                    @click="closeBatchModal()"
                    class="w-7 h-7 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center transition cursor-pointer"
                    title="Tutup">
                <i class="fa-solid fa-xmark text-sm"></i>
            </button>
        </div>
    </div>

    {{-- Scrollable Body --}}
    <div class="p-4 sm:p-5 overflow-y-auto space-y-4 flex-1 text-xs">
        {{-- Seksi A: Item Diusulkan Lolos Engineering --}}
        <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-4 space-y-3">
            <h4 class="text-xs font-bold uppercase tracking-wider text-indigo-800 border-b border-slate-100 pb-2">
                A. Komponen Diusulkan Lolos Verifikasi ({{ $verifiedItems->count() }} Item)
            </h4>

            @forelse ($verifiedItems as $vItem)
                <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/70 space-y-2.5"
                     x-data="{ dec: 'approve' }"
                     @cg-approve-all-items.window="dec = 'approve'">
                    <div class="flex flex-wrap items-center justify-between gap-2.5">
                        <div class="flex items-center gap-2.5 min-w-0 flex-1">
                            @if ($vItem->photo_url)
                                <button type="button"
                                        data-preview-url="{{ $vItem->photo_url }}"
                                        data-preview-pdf="{{ $vItem->is_pdf_photo ? '1' : '0' }}"
                                        data-preview-title="{{ $vItem->effective_code }} - {{ $vItem->effective_name }}"
                                        @click="openPreview($el.dataset.previewUrl, $el.dataset.previewPdf === '1', $el.dataset.previewTitle)"
                                        class="w-11 h-11 rounded-xl overflow-hidden border border-slate-200 bg-white flex items-center justify-center shrink-0 cursor-pointer hover:border-purple-400 transition">
                                    @if ($vItem->is_pdf_photo)
                                        <i class="fa-solid fa-file-pdf text-rose-600 text-lg"></i>
                                    @else
                                        <img src="{{ $vItem->photo_url }}" alt="{{ $vItem->effective_name }}" class="w-full h-full object-cover">
                                    @endif
                                </button>
                            @endif
                            <div class="min-w-0">
                                <span class="font-mono font-bold text-xs text-indigo-900">{{ $vItem->effective_code }}</span>
                                <p class="font-bold text-xs text-slate-900">{{ $vItem->effective_name }}</p>
                                <div class="flex flex-wrap items-center gap-1 mt-0.5">
                                    @if ($vItem->category)
                                        <span class="px-1.5 py-0.2 rounded bg-teal-50 text-teal-800 border border-teal-200 text-[10px] font-semibold">Kat: {{ $vItem->category_label }}</span>
                                    @endif
                                    @if ($vItem->sub_assembly_type)
                                        <span class="px-1.5 py-0.2 rounded bg-violet-50 text-violet-800 border border-violet-200 text-[10px] font-semibold">Sub: {{ $vItem->sub_assembly_type }}</span>
                                    @endif
                                    @if ($vItem->unit_type)
                                        <span class="px-1.5 py-0.2 rounded bg-sky-50 text-sky-800 border border-sky-200 text-[10px] font-semibold">Unit: {{ $vItem->unit_type }}</span>
                                    @endif
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5">Bahan: <strong>{{ $vItem->material_type }}</strong> &bull; Ukuran: <span class="font-mono">{{ $vItem->dimensions_summary }}</span></p>
                                @if ($vItem->engineering_notes)
                                    <p class="text-[11px] text-indigo-700 mt-0.5"><i class="fa-solid fa-note-sticky mr-1"></i>Cat. Eng: {{ $vItem->engineering_notes }}</p>
                                @endif
                            </div>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <label class="px-3 py-1.5 rounded-xl text-xs font-bold border cursor-pointer transition flex items-center gap-1.5"
                                   :class="dec === 'approve' ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs' : 'bg-white text-slate-700 border-slate-300'">
                                <input type="radio" name="decisions[{{ $vItem->id }}][decision]" value="approve" x-model="dec" class="hidden">
                                <i class="fa-solid fa-check text-[10px]"></i> Setujui
                            </label>
                            <label class="px-3 py-1.5 rounded-xl text-xs font-bold border cursor-pointer transition flex items-center gap-1.5"
                                   :class="dec === 'reject' ? 'bg-rose-600 text-white border-rose-600 shadow-xs' : 'bg-white text-slate-700 border-slate-300'">
                                <input type="radio" name="decisions[{{ $vItem->id }}][decision]" value="reject" x-model="dec" class="hidden">
                                <i class="fa-solid fa-xmark text-[10px]"></i> Tolak
                            </label>
                        </div>
                    </div>

                    <div>
                        <input type="text"
                               name="decisions[{{ $vItem->id }}][notes]"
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
            <div class="bg-white rounded-2xl border border-rose-200 shadow-2xs p-4 space-y-2.5">
                <h4 class="text-xs font-bold uppercase tracking-wider text-rose-700 border-b border-rose-100 pb-2">
                    B. Komponen Dieliminasi Engineering &mdash; Sudah Ada di DB/ERP ({{ $eliminatedItems->count() }} Item)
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

        {{-- Catatan Ringkasan Batch --}}
        <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-4 space-y-1.5">
            <label class="block text-[11px] font-bold text-slate-700">Catatan Ringkasan Kepala Engineering (Opsional)</label>
            <textarea name="head_summary_notes" rows="2" placeholder="Catatan umum keputusan batch..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-purple-500 focus:outline-none"></textarea>
            <p class="text-[10px] text-slate-400">
                <i class="fa-solid fa-broom mr-1"></i>File foto staging milik item yang ditolak/dieliminasi akan dibersihkan otomatis setelah approval selesai.
            </p>
        </div>
    </div>

    {{-- Sticky Footer --}}
    <div class="px-5 py-3.5 bg-white border-t border-slate-200 flex items-center justify-between gap-2 shrink-0">
        <button type="button"
                @click="switchModalMode({{ $batch->id }}, 'detail')"
                class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition cursor-pointer">
            Kembali ke Detail
        </button>
        <button type="submit"
                :disabled="submittingForm"
                class="px-5 py-2 bg-[#0a2342] hover:bg-slate-800 disabled:opacity-60 text-white text-xs font-bold rounded-xl shadow-xs transition inline-flex items-center gap-1.5 cursor-pointer">
            <i class="fa-solid fa-spinner fa-spin text-[11px]" x-show="submittingForm" x-cloak></i>
            <i class="fa-solid fa-user-check text-[11px] text-purple-300" x-show="!submittingForm"></i>
            <span>Selesaikan Approval Kepala Engineering</span>
        </button>
    </div>
</form>
