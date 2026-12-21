{{-- POP-UP 3C: AKSI TAHAP 4 — FINALISASI STAFF GUDANG KE MASTER KOMPONEN (AJAX PER ITEM) --}}
@php
    $p = $batch->item_progress_summary;
    $approvedHeadItems = $batch->items->where('item_status', 'approved_head');
    $registeredItems = $batch->items->where('item_status', 'registered');
@endphp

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
                <span class="font-mono text-[11px] font-bold text-blue-900 bg-blue-100 border border-blue-300 px-2 py-0.5 rounded-lg">{{ $batch->batch_number }}</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                    {{ $p['registered'] }} / {{ $p['approved_total'] }} Terdaftar Master
                </span>
            </div>
            <h3 id="cg-batch-modal-title" class="font-extrabold text-xs sm:text-sm text-[#0a2342] truncate mt-0.5">
                Finalisasi Staff Gudang &mdash; {{ $batch->title }}
            </h3>
        </div>
    </div>

    <button type="button"
            @click="closeBatchModal()"
            class="w-7 h-7 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center transition cursor-pointer shrink-0"
            title="Tutup">
        <i class="fa-solid fa-xmark text-sm"></i>
    </button>
</div>

{{-- Scrollable Body --}}
<div class="p-4 sm:p-5 overflow-y-auto space-y-4 flex-1 text-xs">
    <div class="p-3 rounded-2xl bg-blue-50/90 border border-blue-200 text-[11px] text-blue-950 flex items-start gap-2.5">
        <i class="fa-solid fa-boxes-packing text-blue-600 text-sm mt-0.5 shrink-0"></i>
        <p class="leading-relaxed">
            Kode, nama, bahan, dan ukuran telah dikunci oleh Engineering. Lengkapi atribut operasional gudang di bawah lalu klik <strong>Sahkan &amp; Masukkan ke Master Komponen</strong> (foto otomatis dipromosikan ke NAS &amp; Mirror).
        </p>
    </div>

    {{-- Item Siap Difinalisasi --}}
    @if ($approvedHeadItems->isNotEmpty())
        <div class="space-y-3">
            @foreach ($approvedHeadItems as $aItem)
                <div class="bg-white rounded-2xl border border-blue-200 shadow-2xs p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-2.5 border-b border-slate-100">
                        <div class="flex items-center gap-2.5 min-w-0">
                            @if ($aItem->photo_url)
                                <button type="button"
                                        data-preview-url="{{ $aItem->photo_url }}"
                                        data-preview-pdf="{{ $aItem->is_pdf_photo ? '1' : '0' }}"
                                        data-preview-title="{{ $aItem->effective_code }} - {{ $aItem->effective_name }}"
                                        @click="openPreview($el.dataset.previewUrl, $el.dataset.previewPdf === '1', $el.dataset.previewTitle)"
                                        class="w-11 h-11 rounded-xl overflow-hidden border border-slate-200 bg-slate-50 flex items-center justify-center shrink-0 cursor-pointer hover:border-blue-400 transition">
                                    @if ($aItem->is_pdf_photo)
                                        <i class="fa-solid fa-file-pdf text-rose-600 text-lg"></i>
                                    @else
                                        <img src="{{ $aItem->photo_url }}" alt="{{ $aItem->effective_name }}" class="w-full h-full object-cover">
                                    @endif
                                </button>
                            @else
                                <div class="w-11 h-11 rounded-xl border border-dashed border-slate-300 bg-slate-50 flex items-center justify-center text-slate-400 shrink-0">
                                    <i class="fa-regular fa-image text-xs"></i>
                                </div>
                            @endif
                            <div class="min-w-0">
                                <span class="font-mono font-bold text-xs text-blue-900">{{ $aItem->effective_code }}</span>
                                <p class="font-bold text-xs text-slate-900">{{ $aItem->effective_name }}</p>
                                <div class="flex flex-wrap items-center gap-1 mt-0.5">
                                    @if ($aItem->category)
                                        <span class="px-1.5 py-0.2 rounded bg-teal-50 text-teal-800 border border-teal-200 text-[10px] font-semibold">Kat: {{ $aItem->category_label }}</span>
                                    @endif
                                    @if ($aItem->sub_assembly_type)
                                        <span class="px-1.5 py-0.2 rounded bg-violet-50 text-violet-800 border border-violet-200 text-[10px] font-semibold">Sub: {{ $aItem->sub_assembly_type }}</span>
                                    @endif
                                    @if ($aItem->unit_type)
                                        <span class="px-1.5 py-0.2 rounded bg-sky-50 text-sky-800 border border-sky-200 text-[10px] font-semibold">Unit: {{ $aItem->unit_type }}</span>
                                    @endif
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5">Bahan: <strong>{{ $aItem->material_type }}</strong> &bull; Ukuran: <span class="font-mono">{{ $aItem->dimensions_summary }}</span></p>
                            </div>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-800 border border-blue-200">Siap Lengkapi Data Gudang</span>
                    </div>

                    <form method="POST"
                          action="{{ route('component-generators.finalize-item', [$batch, $aItem]) }}"
                          enctype="multipart/form-data"
                          data-cg-ajax-form="finalize-item"
                          class="space-y-3 text-xs">
                        @csrf

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Kategori Komponen</label>
                                <select name="category" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                                    <option value="">-- Pilih Kategori --</option>
                                    @foreach ($categories as $catKey => $catLabel)
                                        <option value="{{ $catKey }}" @selected($aItem->category === $catKey)>{{ $catLabel }}</option>
                                    @endforeach
                                    @if ($aItem->category && !array_key_exists($aItem->category, $categories))
                                        <option value="{{ $aItem->category }}" selected>{{ $aItem->category_label }}</option>
                                    @endif
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Tipe Sub Assembly</label>
                                <select name="sub_assembly_type" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                                    <option value="">-- Pilih Tipe Sub Assembly --</option>
                                    @foreach ($subAssemblyTypes as $saValue => $saLabel)
                                        <option value="{{ $saValue }}" @selected($aItem->sub_assembly_type === $saValue)>{{ $saLabel }}</option>
                                    @endforeach
                                    @if ($aItem->sub_assembly_type && !array_key_exists($aItem->sub_assembly_type, $subAssemblyTypes))
                                        <option value="{{ $aItem->sub_assembly_type }}" selected>{{ $aItem->sub_assembly_type }}</option>
                                    @endif
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Untuk Unit</label>
                                <select name="unit_type" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                                    <option value="">-- Pilih Untuk Unit --</option>
                                    @foreach ($unitTypes ?? [] as $uValue => $uLabel)
                                        <option value="{{ $uValue }}" @selected($aItem->unit_type === $uValue)>{{ $uLabel }}</option>
                                    @endforeach
                                    @if ($aItem->unit_type && !array_key_exists($aItem->unit_type, $unitTypes ?? []))
                                        <option value="{{ $aItem->unit_type }}" selected>{{ $aItem->unit_type }}</option>
                                    @endif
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
                            <div class="sm:col-span-2">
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
                                <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Upload Foto Komponen (Opsional &mdash; Belum diunggah Engineering)</label>
                                <input type="file" name="photo" data-cg-photo-input accept="image/*,.pdf" class="block w-full text-[11px] text-slate-500 file:mr-2.5 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-medium file:bg-slate-800 file:text-white cursor-pointer">
                                <p data-cg-file-status class="text-[10px] text-slate-400 mt-0.5">Foto &gt; 1 MB otomatis dikompresi sebelum dikirim.</p>
                            </div>
                        @endif

                        <div class="flex justify-end pt-1">
                            <button type="submit"
                                    :disabled="submittingForm || compressingCount > 0"
                                    class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 text-white text-xs font-bold rounded-xl shadow-xs transition inline-flex items-center gap-1.5 cursor-pointer">
                                <i class="fa-solid fa-spinner fa-spin text-[11px]" x-show="submittingForm" x-cloak></i>
                                <i class="fa-solid fa-check-circle text-[11px]" x-show="!submittingForm"></i>
                                <span>Sahkan &amp; Masukkan ke Master Komponen</span>
                            </button>
                        </div>
                    </form>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Ringkasan Item yang Sudah Resmi Terdaftar di Master --}}
    @if ($registeredItems->isNotEmpty())
        <div class="bg-white rounded-2xl border border-emerald-200 shadow-2xs overflow-hidden">
            <div class="px-4 py-2.5 bg-emerald-50/80 border-b border-emerald-200">
                <h4 class="text-[11px] font-bold uppercase tracking-wider text-emerald-900">
                    <i class="fa-solid fa-circle-check mr-1"></i>Sudah Resmi Terdaftar di Master ({{ $registeredItems->count() }})
                </h4>
            </div>
            <div class="divide-y divide-slate-100">
                @foreach ($registeredItems as $rItem)
                    <div class="p-3 flex flex-wrap items-center justify-between gap-2">
                        <div class="min-w-0">
                            <span class="font-mono font-bold text-emerald-900">{{ $rItem->effective_code }}</span>
                            <span class="font-semibold text-slate-800 ml-1">{{ $rItem->effective_name }}</span>
                            <p class="text-[10px] text-slate-500">
                                Satuan: <strong>{{ $rItem->uom }}</strong> &bull; Safety Stock: <strong>{{ $rItem->minimum_stock ?? 0 }}</strong> &bull; Disahkan oleh {{ $rItem->finalizedBy?->name ?? '-' }}
                            </p>
                        </div>
                        @if ($rItem->registeredComponent)
                            @can('master-komponen.view')
                            <a href="{{ route('components.show', $rItem->registeredComponent) }}" target="_blank" class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-semibold rounded-lg transition shrink-0">
                                Buka Master Part &rarr;
                            </a>
                            @endcan
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>

{{-- Sticky Footer --}}
<div class="px-5 py-3 bg-white border-t border-slate-200 flex items-center justify-between gap-2 shrink-0">
    <button type="button"
            @click="switchModalMode({{ $batch->id }}, 'detail')"
            class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition cursor-pointer">
        &larr; Kembali ke Detail
    </button>
    <button type="button"
            @click="closeBatchModal()"
            class="px-5 py-2 bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl transition cursor-pointer">
        Tutup
    </button>
</div>
