@props([
    'label',
    'value',
    'subtext' => null,
    'icon' => 'activity',
    'badge' => null,
    'badgeStatus' => 'info',
])
<div class="noc-card p-4 flex flex-col justify-between gap-2">
    <div class="flex items-start justify-between gap-2">
        <span class="text-[11px] font-medium uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ $label }}</span>
        <div class="p-1.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">
            <i data-lucide="{{ $icon }}" class="w-3.5 h-3.5"></i>
        </div>
    </div>
    <div class="flex items-baseline justify-between gap-2">
        <div class="text-xl font-bold font-mono tracking-tight text-slate-900 dark:text-white">{{ $value }}</div>
        @if ($badge)
            <x-noc.status-badge :status="$badgeStatus" :label="$badge" />
        @endif
    </div>
    @if ($subtext)
        <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ $subtext }}</div>
    @endif
</div>
