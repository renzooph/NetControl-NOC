@props(['status' => 'unknown', 'label' => null])
@php
    $normalized = strtolower((string) $status);
    $styles = match ($normalized) {
        'connected', 'online', 'up', 'active', 'succeeded', 'verified', 'completed', 'sent', 'applied', 'ok', 'implemented' => 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border-emerald-500/25',
        'simulated', 'simulation', 'limited', 'warning', 'acknowledged', 'verifying', 'pending', 'degraded' => 'bg-amber-500/10 text-amber-700 dark:text-amber-400 border-amber-500/25',
        'offline', 'down', 'unreachable', 'disconnected', 'critical', 'failed', 'suspended', 'blocked', 'denied', 'auth_failed' => 'bg-rose-500/10 text-rose-700 dark:text-rose-400 border-rose-500/25',
        'resolved', 'info' => 'bg-sky-500/10 text-sky-700 dark:text-sky-400 border-sky-500/25',
        default => 'bg-slate-500/10 text-slate-600 dark:text-slate-400 border-slate-500/25',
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
<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold border {$styles}"]) }}>
    <span class="h-1.5 w-1.5 rounded-full {{ $dot }}"></span>
    {{ $display }}
</span>
