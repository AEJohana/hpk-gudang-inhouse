<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-2.5 sm:gap-4 w-full">
            <div class="flex items-center space-x-2 sm:space-x-3 min-w-0">
                <a href="{{ route('ecrs.show', $ecr) }}"
                   class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200/80 flex items-center justify-center text-slate-700 transition shrink-0 cursor-pointer"
                   title="Kembali ke Detail ECR">
                    <i class="fa-solid fa-arrow-left text-xs text-slate-600"></i>
                </a>
                <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-purple-50 border border-purple-200/80 flex items-center justify-center text-purple-700 shrink-0">
                    <i class="fa-solid fa-file-pen text-sm"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="font-semibold text-sm sm:text-lg text-[#0a2342] tracking-tight leading-tight truncate">
                        Edit Pengajuan {{ $ecr->ecr_number }}
                    </h2>
                    <p class="text-[11px] text-slate-500 hidden sm:block truncate">
                        Perbarui rincian pengajuan ECR sebelum disetujui
                    </p>
                </div>
            </div>
        </div>
    </x-slot>

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-4 space-y-4">
        @include('ecrs.partials._form', ['ecr' => $ecr])
    </div>
</x-app-layout>
