<x-admin-layout>
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 pt-4 pb-12 space-y-8">

        <!-- 1. HERO SECTION WITH CURVED WAVE HEADER -->
        <div class="relative -mt-4 -mx-4 sm:-mx-6 lg:-mx-8 mb-6 overflow-hidden">
            <div class="wave-header" style="height: 220px;">
                <div class="wave-shape-2"></div>
            </div>

            <div class="relative z-10 pt-6 pb-10 px-4 sm:px-6 lg:px-8">
                <div class="flex items-center space-x-2.5 mb-2">
                    <a href="{{ route('admin.departments.index') }}" class="text-xs font-semibold text-amber-300 hover:text-amber-200 transition flex items-center">
                        <i class="fa-solid fa-arrow-left me-1.5"></i> Kembali ke Daftar Stasiun
                    </a>
                    <span class="text-white/40">&bull;</span>
                    <span class="text-xs font-semibold text-teal-300 uppercase tracking-wider">Form Stasiun Mesin</span>
                </div>

                <h1 class="font-black text-2xl sm:text-3xl text-white tracking-wide">
                    Tambah Stasiun Mesin Baru
                </h1>
                <p class="text-xs sm:text-sm text-slate-300 mt-1">
                    Stasiun mesin yang ditambahkan langsung tersedia di Manajemen User dan tujuan Work Request.
                </p>
            </div>
        </div>

        <!-- 2. FORM CARD -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6 sm:p-8">
            <form action="{{ route('admin.departments.store') }}" method="POST" class="space-y-5">
                @csrf

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <!-- Kode Stasiun -->
                    <div>
                        <label for="code" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Kode Stasiun <span class="text-rose-500">*</span>
                        </label>
                        <input type="text"
                               id="code"
                               name="code"
                               value="{{ old('code', $suggestedCode) }}"
                               placeholder="Contoh: 16"
                               required
                               class="w-full px-3.5 py-2.5 text-xs font-mono rounded-xl border border-slate-300 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 bg-white shadow-xs transition @error('code') border-rose-400 @enderror">
                        <p class="text-[10px] text-slate-400 mt-1">Kode unik stasiun (otomatis disarankan urutan berikutnya).</p>
                        @error('code')
                            <p class="text-rose-500 text-[11px] font-semibold mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Nama Departemen / Stasiun -->
                    <div>
                        <label for="name" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Nama Departemen / Stasiun <span class="text-rose-500">*</span>
                        </label>
                        <input type="text"
                               id="name"
                               name="name"
                               value="{{ old('name') }}"
                               placeholder="Contoh: Dept Laser UNP"
                               required
                               autofocus
                               class="w-full px-3.5 py-2.5 text-xs rounded-xl border border-slate-300 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 bg-white shadow-xs transition @error('name') border-rose-400 @enderror">
                        <p class="text-[10px] text-slate-400 mt-1">Otomatis diawali <b>Dept</b> jika belum ditulis (misal <i>Laser UNP</i> &rarr; <i>Dept Laser UNP</i>).</p>
                        @error('name')
                            <p class="text-rose-500 text-[11px] font-semibold mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <!-- Alias / Fungsi Mesin -->
                <div>
                    <label for="alias" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Alias / Fungsi Mesin
                    </label>
                    <input type="text"
                           id="alias"
                           name="alias"
                           value="{{ old('alias') }}"
                           placeholder="Contoh: Laser Cutting UNP &amp; Profil"
                           class="w-full px-3.5 py-2.5 text-xs rounded-xl border border-slate-300 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 bg-white shadow-xs transition @error('alias') border-rose-400 @enderror">
                    <p class="text-[10px] text-slate-400 mt-1">Keterangan fungsi stasiun yang tampil di dropdown pemilihan mesin pada form User.</p>
                    @error('alias')
                        <p class="text-rose-500 text-[11px] font-semibold mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Status Aktif -->
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between">
                    <div>
                        <span class="block text-xs font-bold text-slate-800">Aktifkan Stasiun Mesin</span>
                        <span class="block text-[11px] text-slate-500">Jika aktif, stasiun langsung muncul di pilihan User baru dan Work Request.</span>
                    </div>
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox"
                           name="is_active"
                           value="1"
                           {{ old('is_active', true) ? 'checked' : '' }}
                           class="w-4 h-4 rounded border-slate-300 text-amber-500 focus:ring-amber-500 cursor-pointer">
                </div>

                <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-3">
                    <a href="{{ route('admin.departments.index') }}"
                       class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition">
                        Batal
                    </a>
                    <button type="submit"
                            class="px-5 py-2.5 bg-[#0a2342] hover:bg-slate-800 text-white text-xs font-bold rounded-xl shadow-xs transition cursor-pointer">
                        Simpan Stasiun Mesin
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-admin-layout>
