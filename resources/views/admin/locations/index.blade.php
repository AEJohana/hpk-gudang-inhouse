@if($isAdminRoute ?? false)
<x-admin-layout>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-4 pb-12 space-y-6">
        <!-- 1. HERO SECTION WITH CURVED WAVE HEADER -->
        <div class="relative -mt-4 -mx-4 sm:-mx-6 lg:-mx-8 mb-6 overflow-hidden">
            <div class="wave-header" style="height: 220px;">
                <div class="wave-shape-2"></div>
            </div>

            <div class="relative z-10 pt-6 pb-10 px-4 sm:px-6 lg:px-8">
                <div class="flex items-center space-x-2.5 mb-3">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-black bg-amber-400 text-slate-950 uppercase tracking-widest shadow-xs">
                        <i class="fa-solid fa-boxes-stacked me-1 text-[9px]"></i> SATU PINTU MASTER RAK
                    </span>
                    <span class="text-xs font-semibold text-teal-300 uppercase tracking-wider">
                        Gudang, Zona, Lantai &amp; Slot
                    </span>
                </div>

                <div class="flex flex-col items-start gap-1.5">
                    <a href="{{ route('admin.dashboard') }}"
                       class="inline-flex items-center space-x-1.5 px-2.5 py-1 bg-white/10 hover:bg-white/20 text-white border border-white/20 rounded-lg text-xs font-bold transition shadow-2xs cursor-pointer shrink-0"
                       title="Kembali ke Pusat Kendali Administrator">
                        <i class="fa-solid fa-arrow-left text-[11px] text-amber-300"></i>
                        <span>Kembali</span>
                    </a>
                    <h1 class="font-black text-xl sm:text-3xl text-white tracking-wide leading-tight">
                        Gudang &amp; Lokasi Rak
                    </h1>
                </div>
            </div>
        </div>

        @include('admin.locations.partials._master_content')
    </div>
</x-admin-layout>
@else
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 w-full">
            <div class="flex items-center space-x-3">
                <a href="{{ route('dashboard') }}"
                   class="w-9 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200/80 flex items-center justify-center text-slate-700 transition shadow-2xs shrink-0"
                   title="Kembali ke Beranda">
                    <i class="fa-solid fa-arrow-left text-sm text-slate-600"></i>
                </a>
                <div>
                    <h2 class="font-extrabold text-base sm:text-xl text-[#0a2342] tracking-tight leading-tight">
                        Gudang &amp; Lokasi Rak
                    </h2>
                    <p class="text-[11px] text-slate-500">Pusat pengelolaan master rak, jumlah lantai/slot, dan detail isi per rak</p>
                </div>
            </div>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
        @include('admin.locations.partials._master_content')
    </div>
</x-app-layout>
@endif
