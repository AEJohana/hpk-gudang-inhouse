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
                    <h2 class="font-semibold text-sm sm:text-lg text-[#0a2342] tracking-tight leading-tight truncate">
                        Ajukan ECR Baru
                    </h2>
                    <p class="text-[11px] text-slate-500 hidden sm:block truncate">
                        Pengajuan perubahan spesifikasi teknis, pergantian part, atau penghentian komponen
                    </p>
                </div>
            </div>
        </div>
    </x-slot>

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-4 space-y-4">
        @if($errors->any())
            <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
                <p class="font-medium"><i class="fa-solid fa-triangle-exclamation mr-1"></i>Mohon periksa kembali input Anda:</p>
                <ul class="list-disc list-inside ps-3">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('ecrs.store') }}" enctype="multipart/form-data"
              x-data="ecrForm()"
              class="bg-white rounded-xl border border-slate-200/80 shadow-2xs p-5 sm:p-6 space-y-5">
            @csrf

            <!-- Section 1: Target Component -->
            <div class="p-4 bg-purple-50/50 rounded-xl border border-purple-200/70 space-y-2.5">
                <div>
                    <h3 class="font-semibold text-xs text-purple-900">1. Komponen Target Revisi</h3>
                    <p class="text-[11px] text-slate-500">Pilih komponen dari Master Komponen yang akan diubah spesifikasinya</p>
                </div>

                <div>
                    <select name="component_id"
                            required
                            x-model="selectedCompId"
                            @change="onSelectComp($event.target.value)"
                            class="w-full px-3 py-2 text-xs border border-purple-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none font-medium bg-white">
                        <option value="">-- Pilih Komponen dari Master Data --</option>
                        @foreach ($components as $comp)
                            <option value="{{ $comp->id }}"
                                    data-spec="{{ $comp->specification }}"
                                    {{ (string) old('component_id', $selectedComponentId) === (string) $comp->id ? 'selected' : '' }}>
                                {{ $comp->part_number }} - {{ $comp->name }} (Stok: {{ $comp->total_stock }} {{ $comp->uom }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- Section 2: Revision Details -->
            <div class="space-y-4">
                <div>
                    <label class="block text-[11px] font-medium text-slate-700 mb-1">
                        Judul Permohonan Revisi ECR <span class="text-rose-500">*</span>
                    </label>
                    <input type="text"
                           name="title"
                           value="{{ old('title') }}"
                           required
                           placeholder="Contoh: Penggantian Grade Seal Kit Silinder Telescopic Menjadi Viton High Temp"
                           class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-medium text-slate-700 mb-1">
                            Jenis Revisi <span class="text-rose-500">*</span>
                        </label>
                        <select name="revision_type" required class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none bg-white">
                            <option value="spec_change" {{ old('revision_type') === 'spec_change' ? 'selected' : '' }}>Perubahan Spesifikasi Teknis / Dimensi</option>
                            <option value="part_replacement" {{ old('revision_type') === 'part_replacement' ? 'selected' : '' }}>Pergantian Part Number Alternatif / Substitusi</option>
                            <option value="discontinue" {{ old('revision_type') === 'discontinue' ? 'selected' : '' }}>Penghentian Pemakaian Komponen (Discontinue)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[11px] font-medium text-slate-700 mb-1">
                            Kebijakan Terhadap Stok Lama <span class="text-rose-500">*</span>
                        </label>
                        <select name="stock_policy" required class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none bg-white">
                            <option value="run_out" {{ old('stock_policy') === 'run_out' ? 'selected' : '' }}>Habiskan Stok Lama Terlebih Dahulu (Run-Out)</option>
                            <option value="immediate_scrap" {{ old('stock_policy') === 'immediate_scrap' ? 'selected' : '' }}>Langsung Ganti Baru &amp; Ajukan Disposal/Scrap</option>
                            <option value="rework" {{ old('stock_policy') === 'rework' ? 'selected' : '' }}>Modifikasi / Rework di Workshop Karoseri</option>
                        </select>
                    </div>
                </div>

                <!-- Side by Side Specification Diff -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                    <div>
                        <label class="block text-[11px] font-medium text-slate-500 mb-1">
                            Spesifikasi Lama (Current Specs)
                        </label>
                        <textarea name="old_specification"
                                  x-model="oldSpec"
                                  rows="4"
                                  placeholder="Spesifikasi saat ini..."
                                  class="w-full px-3 py-2 text-xs border border-slate-200 bg-slate-50 rounded-lg text-slate-700 font-mono focus:outline-none"></textarea>
                    </div>

                    <div>
                        <label class="block text-[11px] font-medium text-purple-700 mb-1">
                            Spesifikasi Baru yang Diusulkan <span class="text-rose-500">*</span>
                        </label>
                        <textarea name="new_specification"
                                  rows="4"
                                  required
                                  placeholder="Tuliskan perubahan dimensi, grade material, merk, atau toleransi baru..."
                                  class="w-full px-3 py-2 text-xs border border-purple-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none font-mono">{{ old('new_specification') }}</textarea>
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-medium text-slate-700 mb-1">
                        Alasan &amp; Latar Belakang Perubahan (Engineering Justification) <span class="text-rose-500">*</span>
                    </label>
                    <textarea name="reason"
                              rows="3"
                              required
                              placeholder="Jelaskan mengapa komponen ini perlu direvisi (masalah kualitas di lapangan, efisiensi biaya perakitan, kelangkaan part di pasar, atau desain karoseri baru)..."
                              class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:outline-none">{{ old('reason') }}</textarea>
                </div>

                <!-- Attachment -->
                <div data-drop-zone class="pt-1">
                    <label class="block text-[11px] font-medium text-slate-700 mb-1">
                        Dokumen Pendukung (Gambar CAD / PDF Gambar Teknik)
                    </label>
                    <input type="file"
                           name="document"
                           accept=".pdf,.jpg,.png,.dwg,.zip"
                           class="block w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-slate-900 file:text-white hover:file:bg-slate-800 cursor-pointer">
                    <p class="text-[10px] text-slate-400 mt-1">Mendukung format PDF, JPG, PNG, DWG, atau ZIP hingga 10MB</p>
                </div>
            </div>

            <!-- Submit Section -->
            <div class="pt-4 border-t border-slate-100 flex items-center justify-end space-x-2">
                <a href="{{ route('ecrs.index') }}" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium rounded-lg transition">
                    Batal
                </a>
                <button type="submit" class="px-4 py-2 bg-[#0a2342] hover:bg-slate-800 text-white text-xs font-medium rounded-lg shadow-xs transition cursor-pointer">
                    Kirim Permohonan ECR
                </button>
            </div>
        </form>
    </div>

    <script>
        function ecrForm() {
            return {
                selectedCompId: @js((string) old('component_id', $selectedComponentId ?? '')),
                oldSpec: @js((string) old('old_specification', '')),

                init() {
                    if (this.selectedCompId && !this.oldSpec) {
                        this.onSelectComp(this.selectedCompId);
                    }
                },

                onSelectComp(id) {
                    if (!id) {
                        this.oldSpec = '';
                        return;
                    }
                    const select = document.querySelector('select[name="component_id"]');
                    const option = select ? select.querySelector(`option[value="${id}"]`) : null;
                    if (option) {
                        this.oldSpec = option.getAttribute('data-spec') || 'Tidak ada spesifikasi tercatat.';
                    }
                }
            };
        }
    </script>
</x-app-layout>
