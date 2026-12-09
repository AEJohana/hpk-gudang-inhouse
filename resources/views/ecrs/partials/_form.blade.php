@php
    $isEdit = isset($ecr) && $ecr?->exists;
    $initialComponentId = (string) old('component_id', $isEdit ? $ecr->component_id : ($selectedComponentId ?? ''));
    $initialRevisionType = old('revision_type', $isEdit ? $ecr->revision_type : 'spec_change');
    $initialStockPolicy = old('stock_policy', $isEdit ? $ecr->stock_policy : 'run_out');
    $initialReplacementId = (string) old('replacement_component_id', $isEdit ? ($ecr->replacement_component_id ?? '') : '');
    $initialNewDims = $isEdit && is_array($ecr->new_dimensions) ? $ecr->new_dimensions : [];
    $initialApplyDoc = (bool) old('apply_document_to_master', $isEdit ? $ecr->apply_document_to_master : true);
@endphp

@if($errors->any())
    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
        <p class="font-semibold"><i class="fa-solid fa-triangle-exclamation mr-1"></i>Mohon periksa kembali input Anda:</p>
        <ul class="list-disc list-inside ps-3">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form method="POST"
      action="{{ $isEdit ? route('ecrs.update', $ecr) : route('ecrs.store') }}"
      enctype="multipart/form-data"
      x-data="ecrFormManager({
          components: @js($componentOptions),
          initialComponentId: @js($initialComponentId),
          initialRevisionType: @js($initialRevisionType),
          initialReplacementId: @js($initialReplacementId),
          impactUrlTemplate: @js(route('ecrs.component-impact', ['component' => '__ID__'])),
      })"
      class="bg-white rounded-xl border border-slate-200/80 shadow-2xs p-5 sm:p-6 space-y-5">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    {{-- Section 1: Target Component (Searchable Picker) --}}
    <div class="p-4 bg-purple-50/50 rounded-xl border border-purple-200/70 space-y-3">
        <div>
            <h3 class="font-semibold text-xs text-purple-950">1. Komponen Target Revisi <span class="text-rose-500">*</span></h3>
            <p class="text-[11px] text-slate-500">Cari dan pilih komponen dari Master Komponen yang akan diajukan revisi</p>
        </div>

        <input type="hidden" name="component_id" :value="selectedCompId" required>

        <div class="relative" @click.away="compDropdownOpen = false">
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <input type="text"
                       x-model="compQuery"
                       @focus="compDropdownOpen = true"
                       @input="compDropdownOpen = true"
                       placeholder="Ketik part number atau nama komponen..."
                       class="w-full pl-8 pr-8 py-2 text-xs bg-white border border-purple-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none font-medium">
                <button type="button"
                        x-show="selectedCompId"
                        @click="clearComponent()"
                        class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-rose-600 cursor-pointer"
                        title="Ganti Komponen">
                    <i class="fa-solid fa-xmark text-xs"></i>
                </button>
            </div>

            <div x-show="compDropdownOpen && filteredComponents.length > 0"
                 x-cloak
                 class="absolute z-30 mt-1 w-full bg-white border border-slate-200 rounded-xl shadow-lg max-h-60 overflow-y-auto divide-y divide-slate-100">
                <template x-for="c in filteredComponents" :key="c.id">
                    <button type="button"
                            @click="selectComponent(c)"
                            class="w-full text-left px-3 py-2 hover:bg-purple-50 transition flex items-center justify-between gap-2 cursor-pointer">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span class="font-mono font-semibold text-xs text-slate-900" x-text="c.part_number"></span>
                                <template x-if="c.current_revision">
                                    <span class="font-mono text-[9px] font-bold px-1.5 py-0.5 rounded bg-purple-100 text-purple-800" x-text="c.current_revision"></span>
                                </template>
                            </div>
                            <p class="text-[11px] text-slate-600 truncate" x-text="c.name"></p>
                        </div>
                        <div class="text-right shrink-0">
                            <span class="text-[10px] font-semibold text-slate-700 block" x-text="'Stok: ' + c.stock + ' ' + c.uom"></span>
                            <span class="text-[10px] text-slate-400 font-mono" x-text="c.rack"></span>
                        </div>
                    </button>
                </template>
            </div>
        </div>

        {{-- Selected Component Summary + Real-Time Impact Assessment --}}
        <template x-if="selectedComp">
            <div class="space-y-2.5 pt-1">
                <div class="p-3 bg-white rounded-xl border border-purple-200/80 flex items-center gap-3">
                    <template x-if="selectedComp.is_pdf_drawing">
                        <div class="w-11 h-11 rounded-lg bg-rose-50 border border-rose-200 text-rose-600 flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-file-pdf text-lg"></i>
                        </div>
                    </template>
                    <template x-if="!selectedComp.is_pdf_drawing">
                        <img :src="selectedComp.image_url" class="w-11 h-11 rounded-lg object-cover border border-slate-200 bg-slate-50 shrink-0">
                    </template>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="font-mono font-bold text-xs text-purple-900" x-text="selectedComp.part_number"></span>
                            <template x-if="selectedComp.current_revision">
                                <span class="font-mono text-[10px] font-bold px-1.5 py-0.5 rounded bg-purple-100 text-purple-800" x-text="selectedComp.current_revision"></span>
                            </template>
                        </div>
                        <p class="text-xs font-semibold text-slate-800 truncate" x-text="selectedComp.name"></p>
                        <p class="text-[10px] text-slate-500">
                            Dimensi saat ini:
                            <span class="font-mono text-slate-700" x-text="formatDimSummary(selectedComp)"></span>
                        </p>
                    </div>
                </div>

                {{-- Real-Time Impact Panel --}}
                <div class="p-3 rounded-xl border text-xs"
                     :class="impactData && impactData.active_work_requests.length > 0 ? 'bg-amber-50 border-amber-300' : 'bg-slate-50 border-slate-200'">
                    <div class="flex items-center justify-between gap-2 mb-1.5">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-700 flex items-center gap-1.5">
                            <i class="fa-solid fa-radar text-purple-600"></i>
                            <span>Analisis Dampak Stok &amp; Produksi</span>
                        </span>
                        <span x-show="impactLoading" class="text-[10px] text-purple-600"><i class="fa-solid fa-spinner fa-spin mr-1"></i>Memeriksa...</span>
                    </div>

                    <template x-if="impactData">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-[11px]">
                            <div class="bg-white rounded-lg p-2 border border-slate-200/80">
                                <span class="text-slate-400 block text-[10px]">Total Stok di Gudang</span>
                                <span class="font-bold text-slate-900" x-text="impactData.total_stock + ' ' + impactData.component.uom"></span>
                                <span class="text-[10px] text-slate-500 block truncate"
                                      x-text="impactData.stock_locations.length ? impactData.stock_locations.map(l => l.code + ' (' + l.quantity + ')').join(', ') : 'Tidak ada saldo rak'"></span>
                            </div>
                            <div class="bg-white rounded-lg p-2 border"
                                 :class="impactData.active_work_requests.length > 0 ? 'border-amber-300 bg-amber-50/50' : 'border-slate-200/80'">
                                <span class="text-slate-400 block text-[10px]">Work Request (WR) Aktif</span>
                                <span class="font-bold"
                                      :class="impactData.active_work_requests.length > 0 ? 'text-amber-800' : 'text-emerald-700'"
                                      x-text="impactData.active_work_requests.length > 0 ? (impactData.active_work_requests.length + ' Tiket Berjalan!') : 'Aman (0 WR Aktif)'"></span>
                                <template x-if="impactData.active_work_requests.length > 0">
                                    <span class="text-[10px] text-amber-800 block truncate"
                                          x-text="impactData.active_work_requests.map(w => w.wri_number).join(', ')"></span>
                                </template>
                            </div>
                            <div class="bg-white rounded-lg p-2 border border-slate-200/80">
                                <span class="text-slate-400 block text-[10px]">Riwayat ECR Terdahulu</span>
                                <span class="font-bold text-slate-900" x-text="impactData.previous_ecr_count + ' Dokumen'"></span>
                                <span class="text-[10px] text-slate-500 block" x-text="impactData.component.current_revision ? ('Versi Aktif: ' + impactData.component.current_revision) : 'Belum pernah direvisi'"></span>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </template>
    </div>

    {{-- Section 2: Jenis Revisi & Kebijakan Stok --}}
    <div class="space-y-4">
        <div>
            <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                Judul Permohonan Revisi ECR <span class="text-rose-500">*</span>
            </label>
            <input type="text"
                   name="title"
                   value="{{ old('title', $isEdit ? $ecr->title : '') }}"
                   required
                   placeholder="Contoh: Revisi Tebal Pelat Bracket Pompa dari 6mm menjadi 8mm"
                   class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none">
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                    Jenis Revisi <span class="text-rose-500">*</span>
                </label>
                <select name="revision_type"
                        x-model="revisionType"
                        required
                        class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none bg-white font-medium">
                    <option value="spec_change">Revisi Nama / Dimensi / Gambar CAD</option>
                    <option value="part_replacement">Pergantian Part Alternatif / Substitusi</option>
                    <option value="discontinue">Penghentian Komponen (Discontinue)</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                    Kebijakan Terhadap Stok Lama <span class="text-rose-500">*</span>
                </label>
                <select name="stock_policy"
                        required
                        class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none bg-white font-medium">
                    <option value="run_out" {{ $initialStockPolicy === 'run_out' ? 'selected' : '' }}>Habiskan Stok Lama Terlebih Dahulu (Run-Out)</option>
                    <option value="immediate_scrap" {{ $initialStockPolicy === 'immediate_scrap' ? 'selected' : '' }}>Langsung Ganti Baru &amp; Ajukan Disposal/Scrap</option>
                    <option value="rework" {{ $initialStockPolicy === 'rework' ? 'selected' : '' }}>Modifikasi / Rework di Workshop Karoseri</option>
                </select>
            </div>
        </div>

        {{-- Dynamic Block A: spec_change (Nama, Dimensi, Gambar CAD — TANPA Keterangan/Specification) --}}
        <div x-show="revisionType === 'spec_change'" class="p-4 rounded-xl bg-slate-50/80 border border-slate-200 space-y-4">
            <div class="border-b border-slate-200/80 pb-2">
                <h4 class="text-xs font-bold text-slate-800">Rincian Perubahan Teknis (Isi bagian yang berubah saja)</h4>
                <p class="text-[11px] text-slate-500">Kolom yang dibiarkan kosong akan tetap mempertahankan nilai lama di Master Komponen.</p>
            </div>

            {{-- Revisi Nama Komponen --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-medium text-slate-500 mb-1">Nama Komponen Saat Ini</label>
                    <input type="text"
                           :value="selectedComp ? selectedComp.name : '-'"
                           readonly
                           class="w-full px-3 py-2 text-xs bg-slate-100 border border-slate-200 rounded-lg text-slate-600 cursor-not-allowed">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-purple-800 mb-1">Nama Komponen Baru (Opsional)</label>
                    <input type="text"
                           name="new_name"
                           value="{{ old('new_name', $isEdit ? ($ecr->new_name ?? '') : '') }}"
                           placeholder="Kosongkan jika nama komponen tidak berubah"
                           class="w-full px-3 py-2 text-xs bg-white border border-purple-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none">
                </div>
            </div>

            {{-- Revisi Dimensi (P / L-D / T mm) --}}
            <div class="space-y-2">
                <span class="text-[11px] font-semibold text-slate-700 block">Perbandingan Dimensi Fisik (Satuan mm)</span>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="bg-white p-2.5 rounded-lg border border-slate-200 space-y-1.5">
                        <div class="flex items-center justify-between">
                            <label class="text-[11px] font-semibold text-slate-700">Panjang (mm)</label>
                            <span class="text-[10px] font-mono text-slate-400" x-text="'Lama: ' + (selectedComp?.length_mm || '-')"></span>
                        </div>
                        <input type="text"
                               name="new_length_mm"
                               value="{{ old('new_length_mm', $initialNewDims['length_mm'] ?? '') }}"
                               placeholder="Isi jika berubah"
                               class="w-full px-2.5 py-1.5 text-xs font-mono border border-purple-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none">
                    </div>

                    <div class="bg-white p-2.5 rounded-lg border border-slate-200 space-y-1.5">
                        <div class="flex items-center justify-between">
                            <label class="text-[11px] font-semibold text-slate-700">Diameter / Lebar</label>
                            <button type="button" onclick="const f = this.closest('div').parentElement.querySelector('input'); f.value = (f.value ? '⌀ ' + f.value : '⌀ '); f.focus();" class="text-[10px] font-bold text-purple-700 bg-purple-100 hover:bg-purple-200 px-1.5 py-0.5 rounded transition cursor-pointer">+ ⌀</button>
                        </div>
                        <input type="text"
                               name="new_width_or_diameter_mm"
                               value="{{ old('new_width_or_diameter_mm', $initialNewDims['width_or_diameter_mm'] ?? '') }}"
                               placeholder="Isi jika berubah"
                               class="w-full px-2.5 py-1.5 text-xs font-mono border border-purple-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none">
                        <span class="text-[10px] font-mono text-slate-400 block" x-text="'Lama: ' + (selectedComp?.width_or_diameter_mm || '-')"></span>
                    </div>

                    <div class="bg-white p-2.5 rounded-lg border border-slate-200 space-y-1.5">
                        <div class="flex items-center justify-between">
                            <label class="text-[11px] font-semibold text-slate-700">Tebal / Tinggi</label>
                            <div class="flex items-center gap-1">
                                <button type="button" onclick="const f = this.closest('div').parentElement.parentElement.querySelector('input'); f.value = (f.value ? '⌀ ' + f.value : '⌀ '); f.focus();" class="text-[10px] font-bold text-purple-700 bg-purple-100 hover:bg-purple-200 px-1.5 py-0.5 rounded transition cursor-pointer">+ ⌀</button>
                                <button type="button" onclick="const f = this.closest('div').parentElement.parentElement.querySelector('input'); f.value = 'PEJAL'; f.focus();" class="text-[10px] font-bold text-emerald-800 bg-emerald-100 hover:bg-emerald-200 px-1.5 py-0.5 rounded transition cursor-pointer">PEJAL</button>
                            </div>
                        </div>
                        <input type="text"
                               name="new_thickness_or_height_mm"
                               value="{{ old('new_thickness_or_height_mm', $initialNewDims['thickness_or_height_mm'] ?? '') }}"
                               placeholder="Isi jika berubah"
                               class="w-full px-2.5 py-1.5 text-xs font-mono border border-purple-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none">
                        <span class="text-[10px] font-mono text-slate-400 block" x-text="'Lama: ' + (selectedComp?.thickness_or_height_mm || '-')"></span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Dynamic Block B: part_replacement --}}
        <div x-show="revisionType === 'part_replacement'" x-cloak class="p-4 rounded-xl bg-indigo-50/50 border border-indigo-200 space-y-2.5">
            <div>
                <h4 class="text-xs font-bold text-indigo-950">Komponen Pengganti (Substitusi Resmi) <span class="text-rose-500">*</span></h4>
                <p class="text-[11px] text-slate-500">Pilih part pengganti yang sudah terdaftar di Master Komponen</p>
            </div>

            <input type="hidden" name="replacement_component_id" :value="replacementCompId">

            <div class="relative" @click.away="repDropdownOpen = false">
                <div class="relative">
                    <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    <input type="text"
                           x-model="repQuery"
                           @focus="repDropdownOpen = true"
                           @input="repDropdownOpen = true"
                           placeholder="Cari part number atau nama komponen pengganti..."
                           class="w-full pl-8 pr-8 py-2 text-xs bg-white border border-indigo-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none font-medium">
                    <button type="button"
                            x-show="replacementCompId"
                            @click="clearReplacement()"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-rose-600 cursor-pointer">
                        <i class="fa-solid fa-xmark text-xs"></i>
                    </button>
                </div>

                <div x-show="repDropdownOpen && filteredReplacements.length > 0"
                     x-cloak
                     class="absolute z-30 mt-1 w-full bg-white border border-slate-200 rounded-xl shadow-lg max-h-56 overflow-y-auto divide-y divide-slate-100">
                    <template x-for="c in filteredReplacements" :key="c.id">
                        <button type="button"
                                @click="selectReplacement(c)"
                                class="w-full text-left px-3 py-2 hover:bg-indigo-50 transition flex items-center justify-between gap-2 cursor-pointer">
                            <div class="min-w-0">
                                <span class="font-mono font-semibold text-xs text-slate-900 block" x-text="c.part_number"></span>
                                <span class="text-[11px] text-slate-600 truncate block" x-text="c.name"></span>
                            </div>
                            <span class="text-[10px] font-semibold text-slate-600 shrink-0" x-text="'Stok: ' + c.stock + ' ' + c.uom"></span>
                        </button>
                    </template>
                </div>
            </div>
        </div>

        {{-- Dynamic Block C: discontinue --}}
        <div x-show="revisionType === 'discontinue'" x-cloak class="p-3.5 rounded-xl bg-rose-50/60 border border-rose-200 text-xs text-rose-900 flex items-start gap-2.5">
            <i class="fa-solid fa-circle-info text-rose-600 mt-0.5 shrink-0"></i>
            <div>
                <p class="font-semibold">Penghentian Pemakaian Komponen (Discontinue)</p>
                <p class="text-[11px] text-rose-800 mt-0.5">Saat ECR ini disetujui, komponen akan otomatis dinonaktifkan apabila saldo stoknya sudah 0. Jika stok masih tersedia, tindak lanjut mengikuti Kebijakan Stok Lama (Run-Out / Disposal / Rework).</p>
            </div>
        </div>

        {{-- Alasan Perubahan --}}
        <div>
            <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                Alasan &amp; Latar Belakang Perubahan <span class="text-rose-500">*</span>
            </label>
            <textarea name="reason"
                      rows="3"
                      required
                      placeholder="Jelaskan mengapa komponen ini perlu direvisi (desain baru, kendala lapangan, efisiensi material, dsb.)..."
                      class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none">{{ old('reason', $isEdit ? $ecr->reason : '') }}</textarea>
        </div>

        {{-- Lampiran Gambar Teknik / CAD / Foto --}}
        <div data-drop-zone class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
            <label class="block text-[11px] font-semibold text-slate-700">
                Dokumen Pendukung / Gambar CAD Baru (Opsional)
            </label>
            @if ($isEdit && $ecr->document_path)
                <p class="text-[11px] text-purple-700">
                    <i class="fa-solid fa-paperclip mr-1"></i>File terlampir saat ini:
                    <a href="{{ asset($ecr->document_path) }}" target="_blank" class="underline font-semibold">{{ basename($ecr->document_path) }}</a>
                </p>
            @endif
            <input type="file"
                   name="document"
                   accept=".pdf,.jpg,.jpeg,.png,.webp,.dwg,.zip"
                   class="block w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-slate-900 file:text-white hover:file:bg-slate-800 cursor-pointer">
            <p class="text-[10px] text-slate-400">Mendukung format PDF, JPG, PNG, WEBP, DWG, atau ZIP hingga 15MB (bisa seret file langsung ke sini).</p>

            <label x-show="revisionType === 'spec_change'" class="flex items-center space-x-2 pt-1 cursor-pointer select-none">
                <input type="checkbox"
                       name="apply_document_to_master"
                       value="1"
                       {{ $initialApplyDoc ? 'checked' : '' }}
                       class="rounded border-slate-300 text-purple-600 focus:ring-purple-500 h-4 w-4 cursor-pointer">
                <span class="text-[11px] font-medium text-slate-700">
                    Terapkan file Gambar/PDF ini sebagai Gambar/CAD aktif di Master Komponen saat ECR disetujui
                </span>
            </label>
        </div>
    </div>

    {{-- Submit Section --}}
    <div class="pt-4 border-t border-slate-100 flex items-center justify-end space-x-2">
        <a href="{{ $isEdit ? route('ecrs.show', $ecr) : route('ecrs.index') }}"
           class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium rounded-lg transition">
            Batal
        </a>
        <button type="submit"
                class="px-4 py-2 bg-[#0a2342] hover:bg-slate-800 text-white text-xs font-medium rounded-lg shadow-xs transition cursor-pointer">
            {{ $isEdit ? 'Simpan Perubahan ECR' : 'Kirim Permohonan ECR' }}
        </button>
    </div>
</form>

<script>
    function ecrFormManager(config) {
        return {
            components: config.components || [],
            selectedCompId: config.initialComponentId || '',
            selectedComp: null,
            compQuery: '',
            compDropdownOpen: false,

            revisionType: config.initialRevisionType || 'spec_change',

            replacementCompId: config.initialReplacementId || '',
            repQuery: '',
            repDropdownOpen: false,

            impactData: null,
            impactLoading: false,
            impactUrlTemplate: config.impactUrlTemplate,

            init() {
                if (this.selectedCompId) {
                    const found = this.components.find(c => String(c.id) === String(this.selectedCompId));
                    if (found) {
                        this.selectComponent(found, true);
                    }
                }
                if (this.replacementCompId) {
                    const rep = this.components.find(c => String(c.id) === String(this.replacementCompId));
                    if (rep) {
                        this.repQuery = `${rep.part_number} - ${rep.name}`;
                    }
                }
            },

            get filteredComponents() {
                const q = this.compQuery.trim().toLowerCase();
                if (!q) return this.components.slice(0, 30);
                return this.components
                    .filter(c => (c.part_number || '').toLowerCase().includes(q) || (c.name || '').toLowerCase().includes(q))
                    .slice(0, 30);
            },

            get filteredReplacements() {
                const q = this.repQuery.trim().toLowerCase();
                return this.components
                    .filter(c => String(c.id) !== String(this.selectedCompId))
                    .filter(c => !q || (c.part_number || '').toLowerCase().includes(q) || (c.name || '').toLowerCase().includes(q))
                    .slice(0, 30);
            },

            selectComponent(comp, silent = false) {
                this.selectedCompId = String(comp.id);
                this.selectedComp = comp;
                this.compQuery = `${comp.part_number} - ${comp.name}`;
                this.compDropdownOpen = false;
                if (String(this.replacementCompId) === String(comp.id)) {
                    this.clearReplacement();
                }
                this.fetchImpact(comp.id);
            },

            clearComponent() {
                this.selectedCompId = '';
                this.selectedComp = null;
                this.compQuery = '';
                this.impactData = null;
                this.compDropdownOpen = true;
            },

            selectReplacement(comp) {
                this.replacementCompId = String(comp.id);
                this.repQuery = `${comp.part_number} - ${comp.name}`;
                this.repDropdownOpen = false;
            },

            clearReplacement() {
                this.replacementCompId = '';
                this.repQuery = '';
                this.repDropdownOpen = true;
            },

            formatDimSummary(c) {
                const parts = [];
                if (c.length_mm) parts.push('P: ' + c.length_mm);
                if (c.width_or_diameter_mm) parts.push('L/D: ' + c.width_or_diameter_mm);
                if (c.thickness_or_height_mm) parts.push('T: ' + c.thickness_or_height_mm);
                return parts.length ? parts.join(' × ') + ' mm' : 'Belum tercatat';
            },

            async fetchImpact(id) {
                this.impactLoading = true;
                try {
                    const url = this.impactUrlTemplate.replace('__ID__', id);
                    const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                    if (res.ok) {
                        this.impactData = await res.json();
                    }
                } catch (e) {
                    console.error('Gagal mengambil analisis dampak ECR:', e);
                } finally {
                    this.impactLoading = false;
                }
            }
        };
    }
</script>
