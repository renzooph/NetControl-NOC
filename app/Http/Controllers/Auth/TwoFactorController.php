<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Security\AuditLogger;
use App\Services\Security\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class TwoFactorController extends Controller
{
    public function __construct(
        protected TotpService $totp,
        protected AuditLogger $audit,
    ) {}

    public function showChallenge(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('2fa:user_id') || time() > (int) $request->session()->get('2fa:expires_at', 0)) {
            $request->session()->forget(['2fa:user_id', '2fa:remember', '2fa:expires_at']);

            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function verify(Request $request): RedirectResponse
    {
        $userId = $request->session()->get('2fa:user_id');
        if (! $userId || time() > (int) $request->session()->get('2fa:expires_at', 0)) {
            $request->session()->forget(['2fa:user_id', '2fa:remember', '2fa:expires_at']);

            return redirect()->route('login')->withErrors(['email' => 'Authentication challenge expired. Please sign in again.']);
        }

        $rateKey = "2fa:{$userId}|".$request->ip();
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $request->session()->forget(['2fa:user_id', '2fa:remember', '2fa:expires_at']);

            return redirect()->route('login')->withErrors(['email' => 'Too many invalid verification codes. Please sign in again later.']);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        /** @var User|null $user */
        $user = User::query()->find($userId);
        if (! $user || ! $user->hasTwoFactorEnabled() || ! $user->is_active) {
            return redirect()->route('login');
        }

        $input = strtoupper(trim($validated['code']));
        $verified = false;
        $usedRecovery = false;

        if ($this->totp->verifyCode((string) $user->two_factor_secret, $input)) {
            $verified = true;
        } else {
            // Check single-use hashed recovery codes
            $recoveryHashes = $user->two_factor_recovery_codes ?? [];
            foreach ($recoveryHashes as $idx => $hashed) {
                if (Hash::check($input, $hashed)) {
                    unset($recoveryHashes[$idx]);
                    $user->forceFill(['two_factor_recovery_codes' => array_values($recoveryHashes)])->save();
                    $verified = true;
                    $usedRecovery = true;
                    break;
                }
            }
        }

        if (! $verified) {
            RateLimiter::hit($rateKey, 900);
            $this->audit->log('auth.2fa_failed', 'auth', "Invalid 2FA code for {$user->email}.", $user, null, ['ip' => $request->ip()], 'failed', $user);

            return back()->withErrors(['code' => 'Invalid authenticator or recovery code.']);
        }

        RateLimiter::clear($rateKey);
        $remember = (bool) $request->session()->pull('2fa:remember', false);
        $request->session()->forget(['2fa:user_id', '2fa:expires_at']);

        Auth::login($user, $remember);
        $request->session()->regenerate();
        $request->session()->put('noc_last_activity_at', time());

        $user->forceFill([
            'last_login_at' => now()->utc(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $this->audit->logLogin($user->email, 'success', $user);
        $this->audit->log(
            'auth.login',
            'auth',
            "User {$user->email} signed in with 2FA".($usedRecovery ? ' (recovery code)' : '').'.',
            $user,
            null,
            ['ip' => $request->ip(), 'used_recovery_code' => $usedRecovery],
            'success',
            $user
        );

        return redirect()->intended(route('dashboard'));
    }
}
