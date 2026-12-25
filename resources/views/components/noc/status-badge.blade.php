@props(['status' => 'unknown', 'label' => null, 'pulse' => false])
@php
    $normalized = strtolower((string) $status);
    $isPositive = in_array($normalized, ['connected', 'online', 'up', 'active', 'succeeded', 'verified', 'completed', 'sent', 'applied', 'ok', 'implemented'], true);
    $styles = match ($normalized) {
        'connected', 'online', 'up', 'active', 'succeeded', 'verified', 'completed', 'sent', 'applied', 'ok', 'implemented' => 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 ring-1 ring-emerald-500/20',
        'simulated', 'simulation', 'limited', 'warning', 'acknowledged', 'verifying', 'pending', 'degraded' => 'bg-amber-500/10 text-amber-700 dark:text-amber-300 ring-1 ring-amber-500/20',
        'offline', 'down', 'unreachable', 'disconnected', 'critical', 'failed', 'suspended', 'blocked', 'denied', 'auth_failed' => 'bg-rose-500/10 text-rose-700 dark:text-rose-300 ring-1 ring-rose-500/20',
        'resolved', 'info' => 'bg-sky-500/10 text-sky-700 dark:text-sky-300 ring-1 ring-sky-500/20',
        default => 'bg-slate-500/10 text-slate-600 dark:text-slate-400 ring-1 ring-slate-500/20',
    };
    $dot = match ($normalized) {
        'connected', 'online', 'up', 'active', 'succeeded', 'verified', 'completed', 'sent', 'applied', 'ok', 'implemented' => 'bg-emerald-500',
        'simulated', 'simulation', 'limited', 'warning', 'acknowledged', 'verifying', 'pending', 'degraded' => 'bg-amber-500',
        'offline', 'down', 'unreachable', 'disconnected', 'critical', 'failed', 'suspended', 'blocked', 'denied', 'auth_failed' => 'bg-rose-500',
        'resolved', 'info' => 'bg-sky-500',
        default => 'bg-slate-400',
    };
    $display = $label ?? strtoupper(str_replace('_', ' ', (string) $status));
@endphp
<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-mono font-semibold tracking-wide {$styles}"]) }}>
    <span class="relative flex h-1.5 w-1.5">
        @if ($pulse && $isPositive)
            <span class="animate-ping absolute inline-flex h-full w-full rounded-full {{ $dot }} opacity-75"></span>
        @endif
        <span class="relative inline-flex rounded-full h-1.5 w-1.5 {{ $dot }}"></span>
    </span>
    {{ $display }}
</span>
