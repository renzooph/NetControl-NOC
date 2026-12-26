<?php

namespace App\Livewire\System;

use App\Services\Security\AuditLogger;
use App\Services\Security\TotpService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Profile & Security')]
class ProfileSecurity extends Component
{
    // 2FA Setup state
    public ?string $pendingSecret = null;

    public ?string $provisioningUri = null;

    public string $confirmationCode = '';

    /** @var array<int, string> */
    public array $freshRecoveryCodes = [];

    // Disable 2FA password check
    public string $disablePassword = '';

    // Change password
    public string $currentPassword = '';

    public string $newPassword = '';

    public string $newPasswordConfirmation = '';

    public function startTwoFactorSetup(TotpService $totp): void
    {
        $user = auth()->user();
        $secret = $totp->generateSecret(32);

        $this->pendingSecret = $secret;
        $this->provisioningUri = $totp->provisioningUri($user->email, $secret);
        $this->confirmationCode = '';
        $this->freshRecoveryCodes = [];
    }

    public function confirmTwoFactor(TotpService $totp, AuditLogger $audit): void
    {
        $this->validate([
            'confirmationCode' => ['required', 'string', 'size:6'],
        ]);

        if (! $this->pendingSecret || ! $totp->verifyCode($this->pendingSecret, $this->confirmationCode)) {
            $this->addError('confirmationCode', 'Invalid 6-digit authenticator code. Ensure your device clock is synchronized.');

            return;
        }

        $plainCodes = $totp->generateRecoveryCodes(8);
        $hashedCodes = array_map(fn (string $c) => Hash::make($c), $plainCodes);

        $user = auth()->user();
        $user->forceFill([
            'two_factor_secret' => $this->pendingSecret,
            'two_factor_recovery_codes' => $hashedCodes,
            'two_factor_confirmed_at' => now()->utc(),
        ])->save();

        $this->freshRecoveryCodes = $plainCodes;
        $this->pendingSecret = null;
        $this->provisioningUri = null;
        $this->confirmationCode = '';

        $audit->log('auth.2fa_enabled', 'security', "Enabled TOTP 2FA for {$user->email}.", $user);
        $this->dispatch('noc-toast', message: 'Two-Factor Authentication enabled. Save your recovery codes securely.', type: 'success');
    }

    public function disableTwoFactor(AuditLogger $audit): void
    {
        $this->validate([
            'disablePassword' => ['required', 'string'],
        ]);

        $user = auth()->user();
        if (! Hash::check($this->disablePassword, $user->password)) {
            $this->addError('disablePassword', 'Current password is incorrect.');

            return;
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->disablePassword = '';
        $this->freshRecoveryCodes = [];

        $audit->log('auth.2fa_disabled', 'security', "Disabled TOTP 2FA for {$user->email}.", $user);
        $this->dispatch('noc-toast', message: 'Two-Factor Authentication disabled.', type: 'warning');
    }

    public function updatePassword(AuditLogger $audit): void
    {
        $this->validate([
            'currentPassword' => ['required', 'string'],
            'newPassword' => ['required', 'same:newPasswordConfirmation', Password::min(12)->mixedCase()->numbers()],
        ]);

        $user = auth()->user();
        if (! Hash::check($this->currentPassword, $user->password)) {
            $this->addError('currentPassword', 'Current password is incorrect.');

            return;
        }

        $user->forceFill(['password' => Hash::make($this->newPassword)])->save();
        $this->reset(['currentPassword', 'newPassword', 'newPasswordConfirmation']);

        $audit->log('auth.password_changed', 'security', "Password updated by {$user->email}.", $user);
        $this->dispatch('noc-toast', message: 'Password updated successfully.', type: 'success');
    }

    public function revokeOtherSessions(AuditLogger $audit): void
    {
        $user = auth()->user();
        $currentId = session()->getId();

        $revoked = 0;
        if (config('session.driver') === 'database') {
            $revoked = DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->where('id', '!=', $currentId)
                ->delete();
        }

        $audit->log('auth.sessions_revoked', 'security', "Revoked {$revoked} other active session(s) for {$user->email}.", $user);
        $this->dispatch('noc-toast', message: "Revoked {$revoked} other session(s).", type: 'success');
    }

    public function render()
    {
        $user = auth()->user();
        $sessions = collect();

        if (config('session.driver') === 'database') {
            $currentId = session()->getId();
            $sessions = DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->orderByDesc('last_activity')
                ->get()
                ->map(fn ($s) => [
                    'id' => $s->id,
                    'ip_address' => $s->ip_address,
                    'user_agent' => (string) $s->user_agent,
                    'is_current' => $s->id === $currentId,
                    'last_active' => Carbon::createFromTimestamp($s->last_activity),
                ]);
        }

        return view('livewire.system.profile-security', [
            'user' => $user,
            'sessions' => $sessions,
            'sessionDriver' => config('session.driver'),
        ]);
    }
}
