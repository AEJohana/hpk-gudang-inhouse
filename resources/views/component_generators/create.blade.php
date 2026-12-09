<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-2.5 sm:gap-4 w-full">
            <div class="flex items-center space-x-2 sm:space-x-3 min-w-0">
                <a href="{{ route('component-generators.index') }}"
                   class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200/80 flex items-center justify-center text-slate-700 transition shrink-0 cursor-pointer"
                   title="Kembali ke Generator Komponen">
                    <i class="fa-solid fa-arrow-left text-xs text-slate-600"></i>
                </a>
                <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-indigo-50 border border-indigo-200/80 flex items-center justify-center text-indigo-700 shrink-0">
                    <i class="fa-solid fa-wand-magic-sparkles text-sm"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="font-semibold text-sm sm:text-lg text-[#0a2342] tracking-tight leading-tight truncate">
                        Ajukan Pembuatan Komponen Baru
                    </h2>
                    <p class="text-[11px] text-slate-500 hidden sm:block truncate">
                        Tahap 1 (Gudang): Masukkan 1 atau beberapa komponen sekaligus — kode default dibuat otomatis untuk dicek Engineering
                    </p>
                </div>
            </div>
        </div>
    </x-slot>

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-4 space-y-4">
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

        <datalist id="material-suggestions-list">
            @foreach ($materialSuggestions as $mat)
                <option value="{{ $mat }}"></option>
            @endforeach
        </datalist>

        <form method="POST"
              action="{{ route('component-generators.store') }}"
              enctype="multipart/form-data"
              x-data="generatorCreateForm(@js(old('items')))"
              class="space-y-4">
            @csrf

            {{-- Header Batch --}}
            <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs p-5 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">1. Informasi Batch Pengajuan</h3>
                        <p class="text-[11px] text-slate-500">Beri judul kelompok pengajuan (bisa berisi 1 atau banyak komponen sekaligus)</p>
                    </div>
                    <span class="text-[10px] font-bold px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200" x-text="rows.length + ' Komponen'"></span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                            Judul Pengajuan <span class="text-rose-500">*</span>
                        </label>
                        <input type="text"
                               name="title"
                               value="{{ old('title') }}"
                               required
                               placeholder="Contoh: Pengajuan Part Baru Karoseri Dump 10T"
                               class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-1">Catatan Umum (Opsional)</label>
                        <input type="text"
                               name="notes"
                               value="{{ old('notes') }}"
                               placeholder="Misal: Kebutuhan proyek unit baru / stok awal gudang"
                               class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>
                </div>
            </div>

            {{-- Multi-Komponen Items --}}
            <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">2. Daftar Komponen yang Diajukan</h3>
                        <p class="text-[11px] text-slate-500">Isi Nama, Jenis Bahan, Ukuran (mm), serta Foto/Sketsa awal jika tersedia (kode dibuat otomatis)</p>
                    </div>
                    <button type="button"
                            @click="addRow()"
                            class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-xs transition inline-flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-plus text-[10px]"></i>
                        <span>Tambah Komponen</span>
                    </button>
                </div>

                <div class="space-y-3">
                    <template x-for="(row, idx) in rows" :key="row._key">
                        <div class="p-4 rounded-xl bg-slate-50/80 border border-slate-200 space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-bold text-indigo-900 bg-indigo-100 px-2 py-0.5 rounded-md" x-text="'Komponen #' + (idx + 1)"></span>
                                <button type="button"
                                        x-show="rows.length > 1"
                                        @click="removeRow(idx)"
                                        class="text-[11px] font-medium text-rose-600 hover:text-rose-800 cursor-pointer">
                                    <i class="fa-solid fa-trash-can mr-1"></i>Hapus Baris
                                </button>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                                        Nama Komponen <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text"
                                           :name="`items[${idx}][requested_name]`"
                                           x-model="row.requested_name"
                                           required
                                           placeholder="Contoh: Bracket Dudukan Silinder Hoist"
                                           class="w-full px-3 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                </div>

                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                                        Jenis Bahan <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text"
                                           :name="`items[${idx}][material_type]`"
                                           x-model="row.material_type"
                                           list="material-suggestions-list"
                                           required
                                           placeholder="Pilih atau ketik jenis bahan (mis. Plat Baja SS400)"
                                           class="w-full px-3 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                </div>
                            </div>

                            {{-- Ukuran Fisik (mm) --}}
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-600 mb-1">Panjang (mm)</label>
                                    <input type="text"
                                           :name="`items[${idx}][length_mm]`"
                                           x-model="row.length_mm"
                                           placeholder="Mis. 600 atau 1200"
                                           class="w-full px-2.5 py-1.5 text-xs font-mono bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                </div>

                                <div>
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="text-[10px] font-semibold text-slate-600">Diameter / Lebar (mm)</label>
                                        <button type="button" @click="row.width_or_diameter_mm = (row.width_or_diameter_mm ? '⌀ ' + row.width_or_diameter_mm : '⌀ ')" class="text-[9px] font-bold text-indigo-700 bg-indigo-100 hover:bg-indigo-200 px-1.5 py-0.2 rounded cursor-pointer">+ ⌀</button>
                                    </div>
                                    <input type="text"
                                           :name="`items[${idx}][width_or_diameter_mm]`"
                                           x-model="row.width_or_diameter_mm"
                                           placeholder="Mis. 150 atau ⌀ 32"
                                           class="w-full px-2.5 py-1.5 text-xs font-mono bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                </div>

                                <div>
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="text-[10px] font-semibold text-slate-600">Tebal / Tinggi (mm)</label>
                                        <div class="flex items-center gap-1">
                                            <button type="button" @click="row.thickness_or_height_mm = (row.thickness_or_height_mm ? '⌀ ' + row.thickness_or_height_mm : '⌀ ')" class="text-[9px] font-bold text-indigo-700 bg-indigo-100 hover:bg-indigo-200 px-1.5 py-0.2 rounded cursor-pointer">+ ⌀</button>
                                            <button type="button" @click="row.thickness_or_height_mm = 'PEJAL'" class="text-[9px] font-bold text-emerald-800 bg-emerald-100 hover:bg-emerald-200 px-1.5 py-0.2 rounded cursor-pointer">PEJAL</button>
                                        </div>
                                    </div>
                                    <input type="text"
                                           :name="`items[${idx}][thickness_or_height_mm]`"
                                           x-model="row.thickness_or_height_mm"
                                           placeholder="Mis. 8 atau PEJAL"
                                           class="w-full px-2.5 py-1.5 text-xs font-mono bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-600 mb-1">Foto / Sketsa / PDF Awal (Opsional)</label>
                                    <input type="file"
                                           :name="`items[${idx}][photo]`"
                                           accept="image/*,.pdf"
                                           class="block w-full text-[11px] text-slate-500 file:mr-2.5 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-medium file:bg-slate-800 file:text-white hover:file:bg-slate-700 cursor-pointer">
                                    <p class="text-[10px] text-slate-400 mt-0.5">Disimpan di staging (baru masuk NAS Master setelah disahkan Gudang).</p>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-600 mb-1">Catatan Pengaju (Opsional)</label>
                                    <input type="text"
                                           :name="`items[${idx}][requester_notes]`"
                                           x-model="row.requester_notes"
                                           placeholder="Keterangan singkat pemakaian part..."
                                           class="w-full px-2.5 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-between flex-wrap gap-2">
                    <button type="button"
                            @click="addRow()"
                            class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium rounded-lg transition inline-flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-plus text-[10px]"></i>
                        <span>Tambah Baris Lain</span>
                    </button>

                    <div class="flex items-center space-x-2">
                        <a href="{{ route('component-generators.index') }}" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium rounded-lg transition">
                            Batal
                        </a>
                        <button type="submit" class="px-4 py-2 bg-[#0a2342] hover:bg-slate-800 text-white text-xs font-semibold rounded-lg shadow-xs transition cursor-pointer">
                            Generate Kode &amp; Kirim ke Engineering
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script>
        function generatorCreateForm(oldItems) {
            const seedRows = Array.isArray(oldItems) && oldItems.length > 0
                ? oldItems.map((it, i) => ({
                    _key: 'r_' + Date.now() + '_' + i,
                    requested_name: it.requested_name || '',
                    material_type: it.material_type || '',
                    length_mm: it.length_mm || '',
                    width_or_diameter_mm: it.width_or_diameter_mm || '',
                    thickness_or_height_mm: it.thickness_or_height_mm || '',
                    requester_notes: it.requester_notes || '',
                }))
                : [{
                    _key: 'r_' + Date.now() + '_0',
                    requested_name: '',
                    material_type: '',
                    length_mm: '',
                    width_or_diameter_mm: '',
                    thickness_or_height_mm: '',
                    requester_notes: '',
                }];

            return {
                rows: seedRows,
                addRow() {
                    this.rows.push({
                        _key: 'r_' + Date.now() + '_' + Math.random().toString(36).slice(2, 6),
                        requested_name: '',
                        material_type: '',
                        length_mm: '',
                        width_or_diameter_mm: '',
                        thickness_or_height_mm: '',
                        requester_notes: '',
                    });
                },
                removeRow(idx) {
                    if (this.rows.length > 1) {
                        this.rows.splice(idx, 1);
                    }
                }
            };
        }
    </script>
</x-app-layout>
