<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function showForgotForm(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $email = Str::lower((string) $request->input('email'));
        $pairKey = "pwreset:{$email}|".$request->ip();
        $ipKey = 'pwreset:ip:'.$request->ip();

        if (RateLimiter::tooManyAttempts($pairKey, 3) || RateLimiter::tooManyAttempts($ipKey, 10)) {
            return back()->withErrors(['email' => 'Too many password reset requests. Please try again later.']);
        }

        RateLimiter::hit($pairKey, 900);
        RateLimiter::hit($ipKey, 900);

        Password::sendResetLink(['email' => $email]);

        $this->auditLogger->log(
            'auth.password_reset_requested',
            'auth',
            "Password reset requested for {$email}."
        );

        // Generic response prevents email enumeration
        return back()->with('status', 'If that email address matches an active account, a password reset link has been sent.');
    }

    public function showResetForm(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)->mixedCase()->numbers()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                $this->auditLogger->log(
                    'auth.password_reset_completed',
                    'auth',
                    "Password reset completed for {$user->email}.",
                    $user,
                    null,
                    null,
                    'success',
                    $user
                );
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', __($status))
            : back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
    }
}
