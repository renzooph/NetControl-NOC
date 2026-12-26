<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Alerts\AlertEvaluationService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Security\AuditLogger;
use App\Services\Settings\NetworkSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(
        protected AuditLogger $auditLogger,
        protected AlertEvaluationService $alerts,
        protected NetworkSettingsService $settings,
    ) {}

    public function showLogin(): View
    {
        $ts = time();
        $sig = hash_hmac('sha256', (string) $ts, (string) config('app.key'));

        return view('auth.login', [
            'formToken' => "{$ts}.{$sig}",
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        // 1. Invisible honeypot + timing check against automated credential-stuffing bots
        if ($request->filled('website')) {
            $this->auditLogger->log(
                'auth.bot_blocked',
                'security',
                'Blocked automated login attempt (honeypot triggered).',
                null,
                null,
                ['ip' => $request->ip()],
                'denied'
            );

            return back()->withErrors(['email' => 'Invalid email or password.']);
        }

        if ($request->filled('_form_token')) {
            $parts = explode('.', (string) $request->input('_form_token'), 2);
            if (count($parts) === 2) {
                [$ts, $sig] = $parts;
                $expected = hash_hmac('sha256', $ts, (string) config('app.key'));
                $elapsed = time() - (int) $ts;
                if (! hash_equals($expected, $sig) || $elapsed < 1) {
                    $this->auditLogger->log(
                        'auth.bot_blocked',
                        'security',
                        'Blocked login submission failing timing/integrity check.',
                        null,
                        null,
                        ['ip' => $request->ip(), 'elapsed_sec' => $elapsed],
                        'denied'
                    );

                    return back()->withErrors(['email' => 'Invalid email or password.']);
                }
            }
        }

        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $email = Str::lower(trim($validated['email']));
        $ip = (string) $request->ip();
        $pairKey = "login:pair:{$email}|{$ip}";
        $ipKey = "login:ip:{$ip}";
        $strikeKey = "login:strikes:{$email}|{$ip}";

        $maxPairAttempts = (int) config('netcontrol.security.login_rate_limit_per_minute', 5);
        $maxIpAttempts = $maxPairAttempts * 3; // 15 per IP across different emails

        // 2. Dual Rate Limiting (per IP+Email AND per IP) with progressive lockout
        if (RateLimiter::tooManyAttempts($pairKey, $maxPairAttempts) || RateLimiter::tooManyAttempts($ipKey, $maxIpAttempts)) {
            $seconds = max(RateLimiter::availableIn($pairKey), RateLimiter::availableIn($ipKey));
            $minutes = max(1, (int) ceil($seconds / 60));

            $this->auditLogger->logLogin($email, 'locked', null, "Rate limited ({$seconds}s remaining)");
            $this->auditLogger->log(
                'auth.lockout',
                'security',
                "Brute-force lockout enforced for {$email} from IP {$ip} ({$minutes}m remaining).",
                null,
                null,
                ['email' => $email, 'ip' => $ip, 'lockout_seconds' => $seconds],
                'denied'
            );

            $this->notifyBruteForce($email, $ip, $minutes);

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => "Too many failed sign-in attempts. Please wait {$minutes} minute(s) before trying again."]);
        }

        $user = User::query()->where('email', $email)->first();

        // Generic error message prevents account/email enumeration (even when inactive!)
        $validPassword = $user && Hash::check($validated['password'], $user->password);
        if (! $user || ! $validPassword || ! $user->is_active) {
            $strikes = (int) Cache::get($strikeKey, 0);
            $attemptsAfterHit = RateLimiter::attempts($pairKey) + 1;

            // Escalate lockout duration progressively: 15m -> 30m -> 60m
            $lockoutSeconds = 900;
            if ($attemptsAfterHit >= $maxPairAttempts) {
                $strikes++;
                Cache::put($strikeKey, $strikes, now()->addHours(6));
                $lockoutSeconds = match (true) {
                    $strikes >= 3 => 3600,
                    $strikes === 2 => 1800,
                    default => 900,
                };
            }

            RateLimiter::hit($pairKey, $lockoutSeconds);
            RateLimiter::hit($ipKey, 900);

            $reason = (! $user) ? 'Unknown account' : (! $user->is_active ? 'Account deactivated' : 'Invalid password');
            $this->auditLogger->logLogin($email, 'failed', $user, $reason);
            $this->auditLogger->log(
                'auth.login_failed',
                'auth',
                "Failed sign-in attempt for {$email} from {$ip}.",
                $user,
                null,
                ['ip' => $ip, 'attempt' => $attemptsAfterHit],
                'failed',
                $user
            );

            if ($attemptsAfterHit >= $maxPairAttempts) {
                $this->notifyBruteForce($email, $ip, (int) ceil($lockoutSeconds / 60));
            }

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Invalid email or password.']);
        }

        // Credentials verified — clear rate limiters
        RateLimiter::clear($pairKey);
        Cache::forget($strikeKey);

        // 3. Enforce TOTP 2FA Challenge if enabled on account
        if ($user->hasTwoFactorEnabled()) {
            $request->session()->put('2fa:user_id', $user->id);
            $request->session()->put('2fa:remember', (bool) ($validated['remember'] ?? false));
            $request->session()->put('2fa:expires_at', time() + 300);

            return redirect()->route('two-factor.challenge');
        }

        Auth::login($user, (bool) ($validated['remember'] ?? false));
        $request->session()->regenerate();
        $request->session()->put('noc_last_activity_at', time());

        $user->forceFill([
            'last_login_at' => now()->utc(),
            'last_login_ip' => $ip,
        ])->save();

        $this->auditLogger->logLogin($user->email, 'success', $user);
        $this->auditLogger->log('auth.login', 'auth', "User {$user->email} signed in.", $user, null, ['ip' => $ip], 'success', $user);

        $defaultRoute = match (true) {
            $user->hasPermission('dashboard.view') => route('dashboard'),
            $user->hasRole('reseller') => route('reseller.portal'),
            $user->hasPermission('voucher.sell') => route('pos.index'),
            default => route('profile.security'),
        };

        return redirect()->intended($defaultRoute);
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

    protected function notifyBruteForce(string $email, string $ip, int $lockoutMinutes): void
    {
        if (! $this->settings->bruteForceTelegramEnabled()) {
            return;
        }

        $this->alerts->trigger(
            eventType: 'brute_force_detected',
            dedupKey: "brute-force:{$ip}",
            title: "Brute-Force Login Lockout ({$ip})",
            message: "Repeated failed login attempts targeting {$email} from IP {$ip}. Account locked for {$lockoutMinutes} minutes.",
            severity: 'critical',
            router: null,
            clientId: null,
            context: ['email' => $email, 'ip' => $ip, 'lockout_minutes' => $lockoutMinutes],
            isSimulated: false
        );
    }
}
