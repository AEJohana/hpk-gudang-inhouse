@props([
    'icon' => 'fa-solid fa-inbox',
    'title' => 'Belum ada data',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center text-center py-10 px-4']) }}>
    <div class="w-12 h-12 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-center justify-center text-slate-400 mb-3 shadow-2xs">
        <i class="{{ $icon }} text-lg"></i>
    </div>
    <p class="text-sm font-medium text-slate-700">{{ $title }}</p>
    @if($description)
        <p class="text-xs text-slate-400 mt-1 max-w-sm leading-relaxed">{{ $description }}</p>
    @endif
    @if(isset($actions))
        <div class="mt-3.5 flex items-center justify-center gap-2">
            {{ $actions }}
        </div>
    @endif
</div>
