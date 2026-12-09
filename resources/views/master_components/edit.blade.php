@php
    $componentItem = $componentItem ?? $masterComponent ?? ($component ?? null);
    $rawBackUrl = request('back_url');
    $safeBackUrl = null;
    if (is_string($rawBackUrl) && $rawBackUrl !== '') {
        $parsedHost = parse_url($rawBackUrl, PHP_URL_HOST);
        if (str_starts_with($rawBackUrl, '/') || $parsedHost === request()->getHost()) {
            $safeBackUrl = $rawBackUrl;
        }
    }
    $backHref = $safeBackUrl ?: route('components.show', $componentItem);
@endphp
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col items-start gap-1 sm:gap-1.5">
            <div>
                <a href="{{ $backHref }}" 
                   class="inline-flex items-center space-x-1.5 px-2.5 py-1 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-lg text-xs font-bold transition shadow-2xs cursor-pointer shrink-0" 
                   title="{{ $safeBackUrl ? 'Kembali ke Halaman Sebelumnya' : 'Kembali ke Detail Komponen' }}">
                    <i class="fa-solid fa-arrow-left text-[11px] text-slate-500"></i>
                    <span>Kembali</span>
                </a>
            </div>
            <h2 class="font-extrabold text-xl sm:text-2xl text-slate-900 tracking-tight leading-tight">
                Edit Data Komponen: {{ $componentItem->part_number }}
            </h2>
        </div>
    </x-slot>

    @php
        $isAdmin = auth()->user()?->hasRole('admin_gudang') ?? false;
        $hasExistingPhoto = !empty($componentItem->image_path);
    @endphp

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
        @if ($errors->any())
            <div class="mb-4 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
                <p class="font-bold"><i class="fa-solid fa-circle-exclamation mr-1"></i>Periksa kembali input Anda:</p>
                <ul class="list-disc list-inside ps-3">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('components.update', $componentItem) }}" enctype="multipart/form-data" 
              x-data="cameraCaptureEdit()" 
              class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8 space-y-6">
            @csrf
            @method('PUT')

            <!-- Banner Tata Kelola Data Teknis vs Data Gudang (Opsi 1A) -->
            <div class="p-4 rounded-xl bg-purple-50/70 border border-purple-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-start space-x-2.5">
                    <div class="w-8 h-8 rounded-lg bg-purple-100 text-purple-700 flex items-center justify-center shrink-0 mt-0.5">
                        <i class="fa-solid fa-lock text-xs"></i>
                    </div>
                    <div class="text-xs">
                        <p class="font-bold text-purple-950">Pemisahan Data Gudang &amp; Data Teknis Terkontrol ECR</p>
                        <p class="text-[11px] text-purple-800 mt-0.5 leading-relaxed">
                            <strong>Kategori, Satuan, Safety Stock, Keterangan/Catatan, dan Lokasi Rak</strong> dapat diubah langsung di sini. Perubahan <strong>Nama Komponen, Dimensi (P/L/T), atau Gambar CAD</strong> wajib diajukan melalui menu <strong>ECR Revisi Part</strong> agar riwayat revisi tercatat.
                        </p>
                    </div>
                </div>
                @can('ecr.create')
                <a href="{{ route('ecrs.create', ['component_id' => $componentItem->id]) }}"
                   class="px-3 py-1.5 bg-purple-700 hover:bg-purple-800 text-white font-semibold text-xs rounded-xl shadow-xs transition whitespace-nowrap inline-flex items-center space-x-1.5 self-start sm:self-center shrink-0">
                    <i class="fa-solid fa-file-pen text-[11px]"></i>
                    <span>Ajukan Revisi via ECR &rarr;</span>
                </a>
                @endcan
            </div>

            @if ($isAdmin)
            <div class="p-3.5 rounded-xl border transition"
                 :class="adminTypoOverride ? 'bg-amber-50 border-amber-300' : 'bg-slate-50 border-slate-200'">
                <div class="flex items-center justify-between gap-3">
                    <label class="flex items-center space-x-2.5 cursor-pointer select-none">
                        <input type="checkbox"
                               name="admin_typo_override"
                               value="1"
                               x-model="adminTypoOverride"
                               class="rounded border-slate-300 text-amber-600 focus:ring-amber-500 h-4 w-4 cursor-pointer">
                        <span class="text-xs font-bold text-slate-800">
                            Mode Koreksi Data Awal / Typo (Khusus Admin)
                        </span>
                    </label>
                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full"
                          :class="adminTypoOverride ? 'bg-amber-200 text-amber-950' : 'bg-slate-200 text-slate-600'"
                          x-text="adminTypoOverride ? 'Field Teknis Terbuka' : 'Field Teknis Terkunci'"></span>
                </div>
                <div x-show="adminTypoOverride" x-cloak class="mt-3 pt-2.5 border-t border-amber-200/80">
                    <label class="block text-[11px] font-bold text-amber-950 mb-1">
                        Alasan Koreksi Data Awal <span class="text-rose-600">*</span>
                    </label>
                    <input type="text"
                           name="correction_reason"
                           value="{{ old('correction_reason') }}"
                           :required="adminTypoOverride"
                           placeholder="Contoh: Koreksi salah ketik ukuran/nama dari input awal CSV (bukan revisi desain)"
                           class="w-full px-3 py-1.5 text-xs bg-white border border-amber-300 rounded-lg focus:ring-2 focus:ring-amber-500 focus:outline-none">
                    <p class="text-[10px] text-amber-800 mt-1">Alasan ini akan dicatat secara permanen ke Audit Log sistem.</p>
                </div>
            </div>
            @endif

            <!-- Section 1: Photo & Visual Recognition -->
            <div class="p-5 bg-slate-50 rounded-xl border border-slate-200">
                <div class="flex items-center justify-between gap-2 mb-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="font-bold text-sm text-slate-900">Foto Fisik / Gambar CAD Komponen</h3>
                            @if ($hasExistingPhoto)
                                <span x-show="!adminTypoOverride" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-purple-100 text-purple-800 border border-purple-200">
                                    <i class="fa-solid fa-lock text-[9px]"></i> Terkontrol ECR
                                </span>
                            @endif
                        </div>
                        <p class="text-xs text-slate-500">
                            @if ($hasExistingPhoto)
                                Penggantian foto/CAD aktif dilakukan melalui menu ECR Revisi Part.
                            @else
                                Belum ada foto terdaftar. Anda dapat mengunggah foto awal atau mengambil dari kamera.
                            @endif
                        </p>
                    </div>
                    <div class="flex space-x-2" x-show="canEditPhoto" x-cloak>
                        <button type="button" 
                                @click="mode = 'upload'; stopCamera();" 
                                :class="mode === 'upload' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 border border-slate-300'"
                                class="px-3 py-1.5 text-xs font-semibold rounded-lg transition">
                            Upload File
                        </button>
                        <button type="button" 
                                @click="mode = 'camera'; startCamera();" 
                                :class="mode === 'camera' ? 'bg-amber-500 text-slate-950 font-bold' : 'bg-white text-slate-700 border border-slate-300'"
                                class="px-3 py-1.5 text-xs font-semibold rounded-lg transition flex items-center">
                            <svg class="w-3.5 h-3.5 me-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            Ambil Kamera
                        </button>
                    </div>
                </div>

                <!-- Mode 1: Upload / Preview -->
                <div x-show="mode === 'upload'" data-drop-zone class="flex items-center space-x-4">
                    <div class="w-24 h-24 rounded-xl border-2 border-dashed border-slate-300 bg-white flex items-center justify-center overflow-hidden flex-shrink-0 p-1">
                        <template x-if="isPdf">
                            <div class="text-center">
                                <i class="fa-solid fa-file-pdf text-rose-500 text-2xl"></i>
                                <span class="text-[9px] font-bold text-slate-600 block truncate max-w-[80px]" x-text="pdfFileName"></span>
                            </div>
                        </template>
                        <template x-if="!isPdf && imagePreview">
                            <img :src="imagePreview" class="w-full h-full object-contain">
                        </template>
                        <template x-if="!isPdf && !imagePreview">
                            @if($componentItem->is_pdf_drawing)
                                <div class="text-center">
                                    <i class="fa-solid fa-file-pdf text-rose-500 text-2xl"></i>
                                    <span class="text-[9px] font-bold text-slate-600 block">CAD PDF Aktif</span>
                                </div>
                            @else
                                <img src="{{ $componentItem->image_url }}" class="w-full h-full object-contain">
                            @endif
                        </template>
                    </div>
                    <div class="flex-1">
                        <div x-show="canEditPhoto" x-cloak>
                            <input type="file" 
                                   name="image" 
                                   accept="image/*,application/pdf" 
                                   @change="previewFile($event)"
                                   class="block w-full text-xs text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-slate-900 file:text-white hover:file:bg-slate-800 cursor-pointer">
                            <p class="text-[11px] text-slate-400 mt-1">Mendukung format gambar (JPEG, PNG, WEBP, SVG) atau Dokumen CAD (PDF) hingga 15MB. Biarkan kosong jika tidak ingin mengubah.</p>
                        </div>
                        <div x-show="!canEditPhoto" x-cloak class="text-xs text-slate-500 space-y-1">
                            <p class="font-medium text-slate-700"><i class="fa-solid fa-shield-halved text-purple-600 mr-1"></i>Gambar / CAD aktif dikunci untuk menjaga versi revisi.</p>
                            <p class="text-[11px] text-slate-400">Untuk mengganti gambar teknik dengan versi baru, gunakan tombol <strong>Ajukan Revisi via ECR</strong> di atas.</p>
                        </div>
                    </div>
                </div>

                <!-- Mode 2: Camera -->
                <div x-show="mode === 'camera'" style="display: none;" class="space-y-3">
                    <div class="relative bg-slate-950 rounded-xl overflow-hidden max-w-sm mx-auto aspect-video flex items-center justify-center">
                        <video x-ref="videoElem" class="w-full h-full object-cover" autoplay playsinline></video>
                        <canvas x-ref="canvasElem" style="display: none;"></canvas>
                        <div class="absolute top-2 left-2 bg-red-600/90 text-white text-[10px] font-bold px-2 py-0.5 rounded-full flex items-center shadow">
                            <span class="w-1.5 h-1.5 rounded-full bg-white me-1 animate-ping"></span>
                            KAMERA LIVE
                        </div>
                    </div>

                    <div class="flex items-center justify-center">
                        <button type="button" @click="takeSnapshot()" class="px-4 py-2 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-xs rounded-xl shadow transition flex items-center">
                            <svg class="w-4 h-4 me-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            Jepret Foto Baru
                        </button>
                    </div>

                    <template x-if="cameraSnapshot">
                        <div class="p-3 bg-emerald-50 border border-emerald-200 rounded-xl flex items-center space-x-3">
                            <img :src="cameraSnapshot" class="w-16 h-16 rounded-lg object-cover border border-emerald-300">
                            <div>
                                <span class="text-xs font-bold text-emerald-800 block">Foto Baru Berhasil Dijepret!</span>
                                <span class="text-[11px] text-emerald-600">Klik "Perbarui Data Komponen" di bawah untuk menyimpan.</span>
                            </div>
                        </div>
                    </template>
                </div>

                <input type="hidden" name="camera_snapshot" :value="cameraSnapshot">
            </div>

            <!-- Identifiers -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                        Kode Komponen
                    </label>
                    <input type="text" 
                           value="{{ $componentItem->part_number }}" 
                           disabled 
                           class="w-full px-3.5 py-2 text-xs border border-slate-200 bg-slate-100 rounded-xl text-slate-700 font-mono font-bold cursor-not-allowed">
                    <p class="text-[11px] text-slate-400 mt-1">Kode komponen adalah identifikasi permanen yang telah disahkan.</p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                        Kategori Komponen <span class="text-slate-400 font-normal">(Opsional / Perlu Diisi)</span>
                    </label>
                    <select name="category" class="w-full px-3.5 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-amber-500 focus:outline-none font-medium">
                        <option value="">-- Pilih Kategori Resmi --</option>
                        @foreach ($categories as $catKey => $catLabel)
                            <option value="{{ $catKey }}" {{ old('category', $componentItem->category) == $catKey ? 'selected' : '' }}>
                                {{ $catLabel }}
                            </option>
                        @endforeach
                        @if (!empty($componentItem->category) && !array_key_exists($componentItem->category, $categories))
                            <option value="{{ $componentItem->category }}" selected>
                                {{ $componentItem->category_label }} (Kategori Sebelumnya)
                            </option>
                        @endif
                    </select>
                </div>
            </div>

            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider">
                        Nama Lengkap Komponen <span class="text-rose-500">*</span>
                    </label>
                    <span x-show="!adminTypoOverride" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-purple-100 text-purple-800 border border-purple-200">
                        <i class="fa-solid fa-lock text-[9px]"></i> Terkontrol ECR
                    </span>
                </div>
                <input type="text" 
                       name="name" 
                       value="{{ old('name', $componentItem->name) }}" 
                       required 
                       :readonly="!adminTypoOverride"
                       :class="!adminTypoOverride ? 'bg-slate-100 border-slate-200 text-slate-600 cursor-not-allowed' : 'bg-white border-amber-400 text-slate-900 focus:ring-2 focus:ring-amber-500'"
                       class="w-full px-3.5 py-2 text-xs border rounded-xl focus:outline-none font-semibold transition">
                <p class="text-[11px] text-slate-500 mt-1 flex items-center gap-1.5">
                    <i class="fa-solid fa-circle-info text-purple-600"></i>
                    <span x-show="!adminTypoOverride">Perubahan nama resmi komponen dilakukan melalui menu <strong>ECR Revisi Part</strong>.</span>
                    <span x-show="adminTypoOverride" x-cloak class="text-amber-700 font-medium">Mode Koreksi Admin aktif — gunakan hanya untuk perbaikan typo awal.</span>
                </p>
            </div>

            <!-- Section: Physical Dimensions (Satuan mm - Terkontrol ECR) -->
            <div class="p-4 rounded-xl border space-y-2 transition"
                 :class="!adminTypoOverride ? 'bg-slate-50/80 border-slate-200' : 'bg-amber-50/40 border-amber-300'">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <label class="block text-xs font-bold text-slate-800 uppercase tracking-wider">
                            Ukuran Fisik Komponen (Satuan mm)
                        </label>
                        <span x-show="!adminTypoOverride" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-purple-100 text-purple-800 border border-purple-200">
                            <i class="fa-solid fa-lock text-[9px]"></i> Terkontrol ECR
                        </span>
                    </div>
                    <span class="text-[11px] text-slate-400 font-medium hidden sm:inline">Revisi dimensi dilakukan melalui ECR</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Panjang (mm)</label>
                        <div class="relative">
                            <input type="text" 
                                   name="length_mm" 
                                   value="{{ old('length_mm', $componentItem->length_mm) }}" 
                                   :readonly="!adminTypoOverride"
                                   :class="!adminTypoOverride ? 'bg-slate-100 border-slate-200 text-slate-600 cursor-not-allowed' : 'bg-white border-amber-400 text-slate-900 focus:ring-2 focus:ring-amber-500'"
                                   placeholder="Contoh: 6000 atau 845" 
                                   class="w-full px-3 py-2 text-xs border rounded-xl focus:outline-none pr-10 font-mono transition">
                            <span class="absolute right-3 top-2 text-[10px] text-slate-400 font-bold">mm</span>
                        </div>
                    </div>
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-[11px] font-semibold text-slate-600">Diameter / Lebar (mm)</label>
                            <button type="button" x-show="adminTypoOverride" x-cloak onclick="const f = this.closest('div').parentElement.querySelector('input'); f.value = (f.value ? '⌀ ' + f.value : '⌀ '); f.focus();" class="text-[10px] font-bold text-amber-700 bg-amber-100 hover:bg-amber-200 px-1.5 py-0.5 rounded transition">
                                + ⌀
                            </button>
                        </div>
                        <div class="relative">
                            <input type="text" 
                                   name="width_or_diameter_mm" 
                                   value="{{ old('width_or_diameter_mm', $componentItem->width_or_diameter_mm) }}" 
                                   :readonly="!adminTypoOverride"
                                   :class="!adminTypoOverride ? 'bg-slate-100 border-slate-200 text-slate-600 cursor-not-allowed' : 'bg-white border-amber-400 text-slate-900 focus:ring-2 focus:ring-amber-500'"
                                   placeholder="Contoh: 1500, ⌀ 25, 34,72" 
                                   class="w-full px-3 py-2 text-xs border rounded-xl focus:outline-none pr-10 font-mono transition">
                            <span class="absolute right-3 top-2 text-[10px] text-slate-400 font-bold">mm</span>
                        </div>
                    </div>
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-[11px] font-semibold text-slate-600">Tebal / Tinggi (mm)</label>
                            <div class="flex items-center gap-1" x-show="adminTypoOverride" x-cloak>
                                <button type="button" onclick="const f = this.closest('div').parentElement.parentElement.querySelector('input'); f.value = (f.value ? '⌀ ' + f.value : '⌀ '); f.focus();" class="text-[10px] font-bold text-amber-700 bg-amber-100 hover:bg-amber-200 px-1.5 py-0.5 rounded transition">
                                    + ⌀
                                </button>
                                <button type="button" onclick="const f = this.closest('div').parentElement.parentElement.querySelector('input'); f.value = 'PEJAL'; f.focus();" class="text-[10px] font-bold text-emerald-800 bg-emerald-100 hover:bg-emerald-200 px-1.5 py-0.5 rounded transition">
                                    PEJAL
                                </button>
                            </div>
                        </div>
                        <div class="relative">
                            <input type="text" 
                                   name="thickness_or_height_mm" 
                                   value="{{ old('thickness_or_height_mm', $componentItem->thickness_or_height_mm) }}" 
                                   :readonly="!adminTypoOverride"
                                   :class="!adminTypoOverride ? 'bg-slate-100 border-slate-200 text-slate-600 cursor-not-allowed' : 'bg-white border-amber-400 text-slate-900 focus:ring-2 focus:ring-amber-500'"
                                   placeholder="Contoh: 6.5, PEJAL, 3/4&quot;" 
                                   class="w-full px-3 py-2 text-xs border rounded-xl focus:outline-none pr-10 font-mono transition">
                            <span class="absolute right-3 top-2 text-[10px] text-slate-400 font-bold">mm</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                        Satuan (UoM) <span class="text-rose-500">*</span>
                    </label>
                    <select name="uom" required class="w-full px-3.5 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-amber-500 focus:outline-none">
                        @foreach(['Pcs', 'Set', 'Batang (6m)', 'Lembar', 'Kg', 'Liter', 'Box', 'Meter'] as $uom)
                            <option value="{{ $uom }}" {{ old('uom', $componentItem->uom) == $uom ? 'selected' : '' }}>{{ $uom }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                        Safety Stock (Batas Minimum)
                    </label>
                    <input type="number" 
                           name="minimum_stock" 
                           value="{{ old('minimum_stock', $componentItem->minimum_stock ?: '') }}" 
                           min="0" 
                           placeholder="0 (Biarkan kosong jika tidak dibatasi)"
                           class="w-full px-3.5 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-amber-500 focus:outline-none font-mono">
                    <p class="text-[11px] text-slate-400 mt-1">Opsional - Batas minimum untuk alarm peringatan stok kritis.</p>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                    Keterangan / Catatan Tambahan (Opsional)
                </label>
                <textarea name="specification" 
                          rows="3" 
                          placeholder="Catatan fabrikasi, standar material, instruksi assembling karoseri, dsb."
                          class="w-full px-3.5 py-2 text-xs border border-slate-300 rounded-xl focus:ring-2 focus:ring-amber-500 focus:outline-none">{{ old('specification', $componentItem->specification) }}</textarea>
            </div>

            <div class="pt-3 border-t border-slate-100">
                @include('master_components.partials._rack_slot_picker', [
                    'locations' => $locations,
                    'component' => $componentItem,
                ])
            </div>

            <div class="pt-4 border-t border-slate-100 flex items-center justify-end space-x-3">
                <a href="{{ route('components.show', $componentItem) }}" class="px-5 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition">
                    Batal
                </a>
                <button type="submit" class="px-6 py-2.5 bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-bold rounded-xl shadow transition">
                    Perbarui Data Komponen
                </button>
            </div>
        </form>
    </div>

    <script>
        function cameraCaptureEdit() {
            return {
                mode: 'upload',
                imagePreview: null,
                isPdf: false,
                pdfFileName: '',
                cameraSnapshot: '',
                mediaStream: null,
                hasExistingPhoto: @js($hasExistingPhoto),
                adminTypoOverride: @js($isAdmin && (bool) old('admin_typo_override', false)),

                get canEditPhoto() {
                    return !this.hasExistingPhoto || this.adminTypoOverride;
                },

                previewFile(e) {
                    const file = e.target.files[0];
                    if (file) {
                        this.isPdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');
                        this.pdfFileName = this.isPdf ? file.name : '';
                        this.imagePreview = this.isPdf ? null : URL.createObjectURL(file);
                        this.cameraSnapshot = '';
                    }
                },

                startCamera() {
                    const video = this.$refs.videoElem;
                    if (!video) return;

                    if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
                        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })
                            .then(stream => {
                                this.mediaStream = stream;
                                video.srcObject = stream;
                            })
                            .catch(err => {
                                alert('Tidak dapat mengakses kamera: ' + err.message);
                                this.mode = 'upload';
                            });
                    } else {
                        alert('Browser Anda tidak mendukung akses kamera.');
                        this.mode = 'upload';
                    }
                },

                stopCamera() {
                    if (this.mediaStream) {
                        this.mediaStream.getTracks().forEach(track => track.stop());
                        this.mediaStream = null;
                    }
                },

                takeSnapshot() {
                    const video = this.$refs.videoElem;
                    const canvas = this.$refs.canvasElem;
                    if (!video || !canvas) return;

                    canvas.width = video.videoWidth || 640;
                    canvas.height = video.videoHeight || 480;

                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

                    this.cameraSnapshot = canvas.toDataURL('image/jpeg', 0.85);
                    this.stopCamera();
                }
            };
        }
    </script>
</x-app-layout>
