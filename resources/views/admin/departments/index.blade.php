<x-admin-layout>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-4 pb-12 space-y-8">

        <!-- 1. HERO SECTION WITH CURVED WAVE HEADER -->
        <div class="relative -mt-4 -mx-4 sm:-mx-6 lg:-mx-8 mb-6 overflow-hidden">
            <div class="wave-header" style="height: 240px;">
                <div class="wave-shape-2"></div>
            </div>

            <div class="relative z-10 pt-6 pb-12 px-4 sm:px-6 lg:px-8">
                <div class="flex items-center space-x-2.5 mb-3">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-black bg-amber-400 text-slate-950 uppercase tracking-widest shadow-xs">
                        <i class="fa-solid fa-industry me-1 text-[9px]"></i> MASTER DATA
                    </span>
                    <span class="text-xs font-semibold text-teal-300 uppercase tracking-wider">
                        Stasiun Mesin &amp; Departemen
                    </span>
                </div>

                <div class="flex flex-col md:flex-row md:items-end md:justify-between">
                    <div class="flex flex-col items-start gap-1 sm:gap-1.5">
                        <div>
                            <a href="{{ route('admin.dashboard') }}" 
                               class="inline-flex items-center space-x-1.5 px-2.5 py-1 bg-white/10 hover:bg-white/20 text-white border border-white/20 rounded-lg text-xs font-bold transition shadow-2xs cursor-pointer shrink-0" 
                               title="Kembali ke Pusat Kendali Administrator">
                                <i class="fa-solid fa-arrow-left text-[11px] text-amber-300"></i>
                                <span>Kembali</span>
                            </a>
                        </div>
                        <h1 class="font-black text-xl sm:text-3xl text-white tracking-wide leading-tight">
                            Stasiun Mesin Fabrikasi &amp; Departemen
                        </h1>
                    </div>
                    <div class="mt-4 md:mt-0 flex items-center space-x-3">
                        <a href="{{ route('admin.departments.create') }}" 
                           class="inline-flex items-center px-4 py-2.5 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 font-bold text-xs tracking-wide shadow-md hover:shadow-lg transition">
                            <i class="fa-solid fa-plus me-2 text-sm"></i>
                            Stasiun Mesin Baru
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. MAIN DEPARTMENTS TABLE CARD -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-slate-900 text-base">Daftar Stasiun Mesin &amp; Departemen Pabrik</h3>
                    <p class="text-xs text-slate-500">
                        Total {{ $departments->count() }} stasiun terdaftar ({{ $departments->where('is_active', true)->count() }} aktif). Perubahan di sini otomatis tersinkronisasi ke Manajemen User &amp; Work Request.
                    </p>
                </div>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200/80 shadow-xs">
                <table class="w-full text-left text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 uppercase tracking-wider text-slate-600 font-extrabold border-b border-slate-200">
                        <tr>
                            <th class="px-5 py-3.5">Kode</th>
                            <th class="px-5 py-3.5">Nama Departemen / Stasiun</th>
                            <th class="px-5 py-3.5">Alias / Fungsi Mesin</th>
                            <th class="px-5 py-3.5 text-center">Jumlah User</th>
                            <th class="px-5 py-3.5 text-center">Status</th>
                            <th class="px-5 py-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                        @forelse($departments as $dept)
                            @php
                                $isSystemGudang = $dept->code === '11';
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition {{ $isSystemGudang ? 'bg-amber-50/30' : '' }}">
                                <td class="px-5 py-3.5">
                                    <span class="font-mono font-black text-slate-900 bg-slate-100 px-2.5 py-1 rounded-lg border border-slate-200">
                                        {{ $dept->code }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <div class="flex items-center gap-2">
                                        <span class="font-bold text-slate-900">{{ $dept->name }}</span>
                                        @if($isSystemGudang)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-200">
                                                Sistem Inti
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-5 py-3.5 text-slate-600">
                                    {{ $dept->alias ?: '-' }}
                                </td>
                                <td class="px-5 py-3.5 text-center">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        {{ $dept->users_count }} User
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-center">
                                    @if($dept->is_active)
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 mr-1.5"></span> Aktif
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-500 border border-slate-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-slate-400 mr-1.5"></span> Nonaktif
                                        </span>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <a href="{{ route('admin.departments.edit', $dept) }}"
                                           class="px-2.5 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1"
                                           title="Edit stasiun mesin / alias">
                                            <i class="fa-solid fa-pen text-[10px]"></i>
                                            <span>Edit</span>
                                        </a>

                                        @if(!$isSystemGudang)
                                            <form action="{{ route('admin.departments.toggle-status', $dept) }}" method="POST" class="inline">
                                                @csrf
                                                <button type="submit"
                                                        class="px-2.5 py-1.5 font-bold text-[11px] rounded-lg border transition inline-flex items-center gap-1 cursor-pointer {{ $dept->is_active ? 'bg-slate-100 hover:bg-slate-200 text-slate-700 border-slate-200' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-200' }}"
                                                        title="{{ $dept->is_active ? 'Nonaktifkan dari pilihan baru' : 'Aktifkan kembali' }}">
                                                    <i class="fa-solid {{ $dept->is_active ? 'fa-eye-slash' : 'fa-eye' }} text-[10px]"></i>
                                                    <span>{{ $dept->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                                </button>
                                            </form>

                                            @if($dept->users_count === 0)
                                                <button type="button"
                                                        @click="$dispatch('open-confirm-modal', {
                                                            title: 'Hapus Stasiun Mesin?',
                                                            message: 'Anda yakin ingin menghapus [{{ $dept->code }}] {{ $dept->name }}? Sistem otomatis menolak jika stasiun masih memiliki riwayat Work Request.',
                                                            confirmText: 'Ya, Hapus',
                                                            cancelText: 'Batal',
                                                            type: 'danger',
                                                            icon: 'fa-solid fa-trash-can',
                                                            actionUrl: '{{ route('admin.departments.destroy', $dept) }}',
                                                            method: 'DELETE'
                                                        })"
                                                        class="px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1 cursor-pointer"
                                                        title="Hapus stasiun mesin">
                                                    <i class="fa-solid fa-trash-can text-[10px]"></i>
                                                </button>
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-10 text-center text-slate-500">
                                    Belum ada data stasiun mesin / departemen.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-admin-layout>
