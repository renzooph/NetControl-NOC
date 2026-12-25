<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $throttleKey = Str::lower($validated['email']).'|'.$request->ip();
        $maxAttempts = (int) config('netcontrol.security.login_rate_limit_per_minute', 5);

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $this->auditLogger->logLogin($validated['email'], 'locked', null, "Rate limited for {$seconds}s");

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => "Too many login attempts. Please try again in {$seconds} seconds."]);
        }

        $user = User::query()->where('email', $validated['email'])->first();

        if ($user && ! $user->is_active) {
            $this->auditLogger->logLogin($validated['email'], 'failed', $user, 'Account deactivated');

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'This account is currently deactivated.']);
        }

        if (! Auth::attempt(['email' => $validated['email'], 'password' => $validated['password']], (bool) ($validated['remember'] ?? false))) {
            RateLimiter::hit($throttleKey, 60);
            $this->auditLogger->logLogin($validated['email'], 'failed', $user, 'Invalid credentials');

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Invalid email address or password.']);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        /** @var User $authenticated */
        $authenticated = Auth::user();
        $authenticated->forceFill([
            'last_login_at' => now()->utc(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $this->auditLogger->logLogin($authenticated->email, 'success', $authenticated);
        $this->auditLogger->log('auth.login', 'auth', "User {$authenticated->email} signed in.", $authenticated, null, null, 'success', $authenticated);

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            $this->auditLogger->logLogin($user->email, 'logout', $user);
            $this->auditLogger->log('auth.logout', 'auth', "User {$user->email} signed out.", $user, null, null, 'success', $user);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been signed out safely.');
    }
}
