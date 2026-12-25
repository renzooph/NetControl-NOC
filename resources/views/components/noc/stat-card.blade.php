@props([
    'label',
    'value',
    'subtext' => null,
    'icon' => 'activity',
    'accent' => 'indigo', // sky | emerald | violet | amber | rose | indigo
    'badge' => null,
    'badgeStatus' => 'info',
    'progress' => null, // 0..100 optional mini bar
])
@php
    $accentMap = [
        'sky' => ['box' => 'bg-sky-500/12 text-sky-600 dark:text-sky-400 ring-1 ring-sky-500/20', 'bar' => 'from-sky-500 to-cyan-400'],
        'emerald' => ['box' => 'bg-emerald-500/12 text-emerald-600 dark:text-emerald-400 ring-1 ring-emerald-500/20', 'bar' => 'from-emerald-500 to-teal-400'],
        'violet' => ['box' => 'bg-violet-500/12 text-violet-600 dark:text-violet-400 ring-1 ring-violet-500/20', 'bar' => 'from-violet-500 to-purple-400'],
        'amber' => ['box' => 'bg-amber-500/12 text-amber-600 dark:text-amber-400 ring-1 ring-amber-500/20', 'bar' => 'from-amber-500 to-orange-400'],
        'rose' => ['box' => 'bg-rose-500/12 text-rose-600 dark:text-rose-400 ring-1 ring-rose-500/20', 'bar' => 'from-rose-500 to-pink-400'],
        'indigo' => ['box' => 'bg-indigo-500/12 text-indigo-600 dark:text-indigo-400 ring-1 ring-indigo-500/20', 'bar' => 'from-indigo-600 to-blue-500'],
    ];
    $tone = $accentMap[$accent] ?? $accentMap['indigo'];
@endphp
<div class="noc-card p-5 flex flex-col justify-between gap-3.5 hover:border-slate-300/90 dark:hover:border-white/[0.12] transition-all">
    <div class="flex items-start justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <div class="h-10 w-10 rounded-xl flex items-center justify-center shrink-0 {{ $tone['box'] }}">
                <i data-lucide="{{ $icon }}" class="w-4.5 h-4.5"></i>
            </div>
            <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 truncate">{{ $label }}</span>
        </div>
        @if ($badge)
            <x-noc.status-badge :status="$badgeStatus" :label="$badge" />
        @endif
    </div>

    <div class="space-y-2">
        <div class="text-2xl font-extrabold font-mono tabular-nums tracking-tight text-slate-900 dark:text-white leading-none">
            {{ $value }}
        </div>

        @if ($progress !== null)
            @php $pct = max(0, min(100, (float) $progress)); @endphp
            <div class="h-1.5 w-full rounded-full bg-slate-100 dark:bg-white/[0.06] overflow-hidden">
                <div class="h-full rounded-full bg-gradient-to-r {{ $tone['bar'] }} transition-all duration-500" style="width: {{ $pct }}%"></div>
            </div>
        @endif

        @if ($subtext)
            <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ $subtext }}</div>
        @endif
    </div>
</div>
