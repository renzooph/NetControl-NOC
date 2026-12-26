@php use App\Support\Formatters; @endphp
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Profile &amp; Account Security</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Manage Two-Factor Authentication (TOTP), active browser sessions, and your account password.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {{-- TOTP 2FA Panel --}}
        <div class="noc-card p-6 space-y-5">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-indigo-500/12 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                        <i data-lucide="shield-check" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Authenticator App 2FA (TOTP)</h3>
                        <p class="text-xs text-slate-500">Protect your admin account with Google Authenticator, 1Password, or Authy.</p>
                    </div>
                </div>
                <x-noc.status-badge :status="$user->hasTwoFactorEnabled() ? 'connected' : 'warning'" :label="$user->hasTwoFactorEnabled() ? 'ENABLED' : 'NOT ENABLED'" />
            </div>

            @if (! empty($freshRecoveryCodes))
                <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/[0.06] p-4 space-y-2.5">
                    <div class="text-xs font-bold text-emerald-700 dark:text-emerald-300">Save Your One-Time Recovery Codes Now</div>
                    <p class="text-[11px] text-slate-600 dark:text-slate-300">Each code can be used once if you lose access to your authenticator app. They will not be shown again.</p>
                    <div class="grid grid-cols-2 gap-2 font-mono text-xs bg-white dark:bg-[#0B101B] p-3 rounded-xl border border-slate-200/70 dark:border-white/[0.06]">
                        @foreach ($freshRecoveryCodes as $rc)
                            <div class="text-slate-800 dark:text-slate-200">{{ $rc }}</div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($user->hasTwoFactorEnabled())
                <div class="noc-card-subtle p-4 space-y-3">
                    <div class="text-xs text-slate-600 dark:text-slate-300">
                        2FA has been active since <span class="num-mono font-semibold">{{ Formatters::jakartaTime($user->two_factor_confirmed_at, 'd M Y H:i') }}</span>.
                        Remaining recovery codes: <strong class="num-mono">{{ count($user->two_factor_recovery_codes ?? []) }}</strong>.
                    </div>
                    <form wire:submit="disableTwoFactor" class="flex flex-col sm:flex-row gap-2.5 pt-1">
                        <input type="password" wire:model="disablePassword" class="noc-input flex-1" placeholder="Confirm current password to disable 2FA" required>
                        <button type="submit" class="noc-btn-danger shrink-0">Disable 2FA</button>
                    </form>
                    @error('disablePassword') <span class="text-[11px] text-rose-500 block">{{ $message }}</span> @enderror
                </div>
            @elseif ($pendingSecret && $provisioningUri)
                <div class="noc-card-subtle p-4 space-y-4">
                    <div class="flex flex-col sm:flex-row items-center gap-4">
                        <div
                            class="p-2.5 rounded-xl bg-white border border-slate-200 shrink-0"
                            wire:ignore
                            x-data="{ uri: @js($provisioningUri) }"
                            x-init="$nextTick(() => window.renderQrCanvas && window.renderQrCanvas($refs.qr, uri))"
                        >
                            <canvas x-ref="qr" class="h-36 w-36"></canvas>
                        </div>
                        <div class="space-y-2 text-xs">
                            <div class="font-bold text-slate-900 dark:text-white">Scan QR Code in Authenticator App</div>
                            <p class="text-[11px] text-slate-500 leading-relaxed">Generated locally in your browser — your secret never leaves this server.</p>
                            <div>
                                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Manual Setup Key</div>
                                <code class="block mt-0.5 px-2.5 py-1.5 rounded-lg bg-white dark:bg-[#0B101B] border border-slate-200/70 dark:border-white/[0.06] font-mono text-[11px] break-all select-all">{{ $pendingSecret }}</code>
                            </div>
                        </div>
                    </div>

                    <form wire:submit="confirmTwoFactor" class="flex flex-col sm:flex-row gap-2.5">
                        <input type="text" wire:model="confirmationCode" maxlength="6" class="noc-input font-mono text-center tracking-[0.25em] sm:w-44" placeholder="123456" required>
                        <button type="submit" class="noc-btn-primary">Verify &amp; Enable 2FA</button>
                        <button type="button" wire:click="$set('pendingSecret', null)" class="noc-btn-secondary">Cancel</button>
                    </form>
                    @error('confirmationCode') <span class="text-[11px] text-rose-500 block">{{ $message }}</span> @enderror
                </div>
            @else
                <div>
                    <button wire:click="startTwoFactorSetup" class="noc-btn-primary">
                        <i data-lucide="qr-code" class="w-4 h-4"></i>
                        <span>Set Up Authenticator 2FA</span>
                    </button>
                </div>
            @endif
        </div>

        {{-- Change Password --}}
        <div class="noc-card p-6 space-y-5">
            <div class="flex items-center gap-3">
                <div class="h-10 w-10 rounded-xl bg-amber-500/12 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                    <i data-lucide="key-round" class="w-5 h-5"></i>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Update Account Password</h3>
                    <p class="text-xs text-slate-500">Minimum 12 characters with mixed case and numbers.</p>
                </div>
            </div>

            <form wire:submit="updatePassword" class="space-y-3.5">
                <div>
                    <label class="block text-xs font-semibold mb-1.5">Current Password</label>
                    <input type="password" wire:model="currentPassword" class="noc-input" required>
                    @error('currentPassword') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1.5">New Password</label>
                    <input type="password" wire:model="newPassword" class="noc-input" required>
                    @error('newPassword') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1.5">Confirm New Password</label>
                    <input type="password" wire:model="newPasswordConfirmation" class="noc-input" required>
                </div>
                <button type="submit" class="noc-btn-primary">Update Password</button>
            </form>
        </div>
    </div>

    {{-- Active Browser Sessions --}}
    <div class="noc-card overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200/70 dark:border-white/[0.06] flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Active Sessions</h3>
                <p class="text-xs text-slate-500 mt-0.5">Inspect browsers currently signed in to your account and revoke other sessions anytime.</p>
            </div>
            @if ($sessionDriver === 'database')
                <button wire:click="revokeOtherSessions" class="noc-btn-secondary">
                    <i data-lucide="log-out" class="w-3.5 h-3.5 text-rose-500"></i>
                    <span>Revoke All Other Sessions</span>
                </button>
            @endif
        </div>

        @if ($sessionDriver !== 'database')
            <div class="p-6 text-xs text-slate-500">
                Active session listing requires <code class="font-mono">SESSION_DRIVER=database</code>. Current session driver: <code class="font-mono font-semibold">{{ $sessionDriver }}</code>.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr>
                            <th class="noc-table-th">Device / Browser</th>
                            <th class="noc-table-th">IP Address</th>
                            <th class="noc-table-th">Last Active (WIB)</th>
                            <th class="noc-table-th text-right">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($sessions as $sess)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025]">
                                <td class="noc-table-td max-w-md truncate">{{ $sess['user_agent'] ?: 'Unknown Browser' }}</td>
                                <td class="noc-table-td num-mono">{{ $sess['ip_address'] ?? '—' }}</td>
                                <td class="noc-table-td num-mono text-[11px] text-slate-500">{{ Formatters::jakartaTime($sess['last_active'], 'd M Y H:i:s') }}</td>
                                <td class="noc-table-td text-right">
                                    @if ($sess['is_current'])
                                        <x-noc.status-badge status="connected" label="THIS DEVICE" :pulse="true" />
                                    @else
                                        <x-noc.status-badge status="info" label="ACTIVE" />
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="noc-table-td text-center text-slate-400">No tracked database sessions yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
