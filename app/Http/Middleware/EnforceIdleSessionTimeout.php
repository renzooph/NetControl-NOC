<?php

namespace App\Http\Middleware;

use App\Services\Security\AuditLogger;
use App\Services\Settings\NetworkSettingsService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceIdleSessionTimeout
{
    public function __construct(
        protected NetworkSettingsService $settings,
        protected AuditLogger $audit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check() && $request->hasSession()) {
            $timeoutSeconds = $this->settings->idleSessionTimeoutMinutes() * 60;
            $lastActivity = (int) $request->session()->get('noc_last_activity_at', 0);
            $now = time();

            if ($lastActivity > 0 && ($now - $lastActivity) > $timeoutSeconds) {
                $user = $request->user();
                $this->audit->log(
                    'auth.session_timeout',
                    'auth',
                    'Session expired due to inactivity.',
                    $user,
                    null,
                    ['idle_seconds' => $now - $lastActivity],
                    'info',
                    $user
                );

                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Session expired due to inactivity.'], 401);
                }

                return redirect()->route('login')
                    ->with('status', 'Your session expired due to inactivity. Please sign in again.');
            }

            $request->session()->put('noc_last_activity_at', $now);
        }

        return $next($request);
    }
}
