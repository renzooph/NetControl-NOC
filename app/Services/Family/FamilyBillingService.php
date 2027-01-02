<?php

namespace App\Services\Family;

use App\Models\FamilyInvoice;
use App\Models\FamilyMember;
use App\Models\PaymentGateway;
use App\Models\Router;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Notification\NotificationCenterService;
use App\Services\Payment\Clients\MeldaPayApiClient;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;
use App\Support\Formatters;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FamilyBillingService
{
    public function __construct(
        protected RouterProviderManager $routerManager,
        protected AuditLogger $audit,
        protected NotificationCenterService $notifications,
        protected PaymentGatewayManager $gateways,
    ) {}

    /**
     * Sync a FamilyMember's Hotspot/PPPoE profile & user account to MikroTik RouterOS v7.
     */
    public function syncMemberToRouter(FamilyMember $member, ?User $actor = null): array
    {
        $member->loadMissing(['package', 'router']);
        $router = $member->router ?? $this->routerManager->primaryRouter();
        if (! $router) {
            return ['success' => false, 'message' => 'Tidak ada router yang dikonfigurasi.'];
        }

        $provider = $this->routerManager->forRouter($router);
        $profileName = $member->effectiveProfileName();
        $dlMbps = $member->status === 'isolated' && $member->isolation_mode === 'soft_throttle'
            ? 1.0
            : $member->effectiveDownloadMbps();
        $ulMbps = $member->status === 'isolated' && $member->isolation_mode === 'soft_throttle'
            ? 1.0
            : $member->effectiveUploadMbps();

        $dlKbps = (int) round($dlMbps * 1000);
        $ulKbps = (int) round($ulMbps * 1000);

        $burstDl = ($member->status !== 'isolated' && ! $member->custom_download_mbps && $member->package?->burst_download_mbps)
            ? (int) round($member->package->burst_download_mbps * 1000)
            : null;
        $burstUl = ($member->status !== 'isolated' && ! $member->custom_upload_mbps && $member->package?->burst_upload_mbps)
            ? (int) round($member->package->burst_upload_mbps * 1000)
            : null;

        $rateLimit = $this->buildRouterOsRateLimit($ulKbps, $dlKbps, $burstUl, $burstDl);
        $disabled = ($member->status === 'suspended')
            || ($member->status === 'isolated' && $member->isolation_mode === 'hard_block');

        if ($member->connection_mode === 'pppoe') {
            $res = $provider->syncPppSecret($router, [
                'name' => $member->access_code,
                'username' => $member->access_code,
                'password' => $member->getPlainPassword(),
                'profile' => $profileName,
                'comment' => "trinet_fam:{$member->id}:{$member->family_name}",
                'disabled' => $disabled,
            ], $member->mikrotik_user_id);
        } else {
            // Ensure profile exists with proper shared-users & mac-cookie
            $provider->syncHotspotProfile($router, [
                'name' => $profileName,
                'rate-limit' => $rateLimit,
                'shared-users' => $member->max_devices,
                'keepalive-timeout' => '2m',
                'mac-cookie-timeout' => $member->mac_cookie_enabled ? '30d' : null,
            ]);

            $userSpec = [
                'name' => $member->access_code,
                'username' => $member->access_code,
                'password' => $member->getPlainPassword(),
                'profile' => $profileName,
                'comment' => "trinet_fam:{$member->id}:{$member->family_name} ({$member->max_devices} dev)",
                'disabled' => $disabled,
            ];

            $res = $member->mikrotik_user_id
                ? $provider->updateHotspotUser($router, $member->mikrotik_user_id, [
                    'profile' => $profileName,
                    'disabled' => $disabled ? 'true' : 'false',
                    'comment' => $userSpec['comment'],
                ])
                : $provider->createHotspotUser($router, $userSpec);
        }

        if ($res->success) {
            $member->forceFill([
                'router_id' => $router->id,
                'mikrotik_user_id' => $res->payload['mikrotik_id'] ?? $member->mikrotik_user_id,
                'last_synced_at' => now()->utc(),
            ])->save();
        }

        $this->audit->log(
            action: 'family.router_synced',
            module: 'family_billing',
            description: "Synced {$member->family_name} ({$member->access_code}, {$dlMbps} Mbps, profile={$profileName}) to {$router->name}: {$res->message}",
            target: $member,
            status: $res->success ? 'success' : 'failed',
            actor: $actor
        );

        return ['success' => $res->success, 'message' => $res->message];
    }

    /**
     * Generate monthly invoice for a FamilyMember (idempotent per billing_period YYYY-MM).
     */
    public function generateInvoice(FamilyMember $member, ?string $period = null): FamilyInvoice
    {
        $period = $period ?: ($member->next_due_date?->format('Y-m') ?? now('Asia/Jakarta')->format('Y-m'));

        return FamilyInvoice::query()->firstOrCreate(
            ['family_member_id' => $member->id, 'billing_period' => $period],
            [
                'invoice_number' => 'TRN-INV-'.str_replace('-', '', $period).'-'.str_pad((string) $member->id, 3, '0', STR_PAD_LEFT).'-'.strtoupper(Str::random(4)),
                'amount_idr' => (int) $member->monthly_price_idr,
                'due_date' => $member->next_due_date?->toDateString() ?? now('Asia/Jakarta')->toDateString(),
                'status' => 'unpaid',
            ]
        );
    }

    /**
     * Mark a FamilyInvoice as PAID (Cash/Transfer OR Payment Gateway Webhook),
     * advance next_due_date by +1 month respecting billing_day, and restore normal Mbps on MikroTik immediately.
     */
    public function markInvoicePaid(
        FamilyInvoice $invoice,
        string $paymentMethod = 'cash',
        ?User $actor = null,
        ?string $gatewayRef = null,
        ?string $notes = null
    ): FamilyInvoice {
        $settledMember = DB::transaction(function () use ($invoice, $paymentMethod, $actor, $gatewayRef, $notes) {
            /** @var FamilyInvoice $locked */
            $locked = FamilyInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'paid') {
                return null;
            }

            $locked->forceFill([
                'status' => 'paid',
                'payment_method' => $paymentMethod,
                'gateway_reference' => $gatewayRef ?? $locked->gateway_reference,
                'paid_at' => now()->utc(),
                'recorded_by' => $actor?->id,
                'notes' => $notes ?? $locked->notes,
            ])->save();

            /** @var FamilyMember $member */
            $member = FamilyMember::query()->whereKey($locked->family_member_id)->lockForUpdate()->firstOrFail();

            $baseDate = ($member->next_due_date && $member->next_due_date->isFuture())
                ? $member->next_due_date->copy()
                : Carbon::parse($locked->due_date ?? now('Asia/Jakarta'));

            $nextMonth = $baseDate->addMonthNoOverflow();
            $targetDay = min((int) $member->billing_day, $nextMonth->daysInMonth);
            $newDueDate = $nextMonth->day($targetDay);

            $member->forceFill([
                'next_due_date' => $newDueDate->toDateString(),
                'status' => 'active',
                'isolated_at' => null,
            ])->save();

            return $member;
        });

        // Idempotent guard: if invoice was already paid, do not re-sync or re-notify
        if (! $settledMember) {
            return $invoice->fresh('member');
        }

        // Immediately restore normal Mbps profile on MikroTik & send Telegram receipt to linked member!
        $this->syncMemberToRouter($settledMember, $actor);

        try {
            app(\App\Services\Telegram\Handlers\FamilyMemberHandler::class)->sendPaidReceipt($invoice->fresh('member'));
        } catch (\Throwable) {
            // Safe ignore if Telegram bot unconfigured
        }

        $this->notifications->notify('qris_paid', [
            'order_code' => $invoice->invoice_number,
            'package_name' => "Member Keluarga {$settledMember->family_name}",
            'amount' => Formatters::rupiah($invoice->amount_idr),
            'voucher_code' => $settledMember->access_code,
        ]);

        $this->audit->log(
            action: 'family.invoice_paid',
            module: 'family_billing',
            description: "Invoice {$invoice->invoice_number} ({$settledMember->family_name}) lunas via {$paymentMethod} (".Formatters::rupiah($invoice->amount_idr).'). Profil MikroTik dipulihkan.',
            target: $invoice,
            actor: $actor
        );

        return $invoice->fresh('member');
    }

    /**
     * Isolate a family member (soft_throttle 1 Mbps or hard_block) and push to MikroTik.
     */
    public function isolateMember(FamilyMember $member, ?User $actor = null): array
    {
        $member->forceFill([
            'status' => 'isolated',
            'isolated_at' => now()->utc(),
        ])->save();

        $res = $this->syncMemberToRouter($member, $actor);

        // Kick active sessions so new 1M/1M profile or block applies immediately
        $router = $member->router ?? $this->routerManager->primaryRouter();
        if ($router && $member->connection_mode !== 'pppoe') {
            $provider = $this->routerManager->forRouter($router);
            foreach ($provider->getHotspotActiveUsers($router) as $active) {
                if (($active['user'] ?? $active['username'] ?? '') === $member->access_code && ! empty($active['id'])) {
                    $provider->kickHotspotActiveUser($router, (string) $active['id']);
                }
            }
        }

        return $res;
    }

    /**
     * Daily automated scheduler engine:
     * - H-5: auto-generate invoice
     * - H-3..0: mark due_soon + Telegram reminder to Admin NOC
     * - Past due within grace_period_days: mark grace_period
     * - Past due + grace_period_days: apply Soft-Isolir (1 Mbps) / Hard-Block on MikroTik
     */
    public function runDailyBillingCycle(): array
    {
        $today = now('Asia/Jakarta')->startOfDay();
        $members = FamilyMember::query()->where('status', '!=', 'suspended')->get();

        $invoicesGenerated = 0;
        $dueSoonNotified = 0;
        $graceMarked = 0;
        $isolated = 0;

        foreach ($members as $member) {
            if (! $member->next_due_date) {
                continue;
            }

            $due = $member->next_due_date->copy()->startOfDay();
            $daysLeft = (int) $today->diffInDays($due, false); // negative means overdue
            $grace = max(0, (int) $member->grace_period_days);

            // H-5 or earlier: generate monthly invoice
            if ($daysLeft <= 5) {
                $existing = FamilyInvoice::query()
                    ->where('family_member_id', $member->id)
                    ->where('billing_period', $due->format('Y-m'))
                    ->first();

                if (! $existing) {
                    $this->generateInvoice($member, $due->format('Y-m'));
                    $invoicesGenerated++;
                }
            }

            // Past grace period -> Isolate!
            if ($daysLeft < -$grace) {
                FamilyInvoice::query()
                    ->where('family_member_id', $member->id)
                    ->where('status', 'unpaid')
                    ->whereDate('due_date', '<', $today->toDateString())
                    ->update(['status' => 'overdue']);

                if ($member->status !== 'isolated') {
                    $this->isolateMember($member);
                    $isolated++;
                    try {
                        app(\App\Services\Telegram\Handlers\FamilyMemberHandler::class)->sendDueReminder($member, 'isolated');
                    } catch (\Throwable) {
                    }
                    $this->notifications->notify('router_offline', [
                        'router_name' => "ISOLIR OTOMATIS: {$member->family_name}",
                        'error' => "Lewat jatuh tempo {$due->format('d M Y')} (+{$grace} hari masa tenggang). Mode: {$member->isolation_mode}.",
                    ]);
                }

                continue;
            }

            // Overdue within grace period
            if ($daysLeft < 0) {
                if ($member->status !== 'grace_period') {
                    $member->forceFill(['status' => 'grace_period'])->save();
                    $graceMarked++;
                    try {
                        app(\App\Services\Telegram\Handlers\FamilyMemberHandler::class)->sendDueReminder($member, 'grace_period');
                    } catch (\Throwable) {
                    }
                }

                continue;
            }

            // H-3 to H-0 -> Due Soon + Telegram Alert to Admin + Interactive Reminder to Linked Telegram Member
            if ($daysLeft <= 3) {
                if ($member->status === 'active') {
                    $member->forceFill(['status' => 'due_soon'])->save();
                }

                $alreadyRemindedToday = $member->last_reminder_at && $member->last_reminder_at->timezone('Asia/Jakarta')->isToday();
                if (! $alreadyRemindedToday) {
                    $member->forceFill(['last_reminder_at' => now()->utc()])->save();
                    $label = $daysLeft === 0 ? 'Hari ini jatuh tempo' : "H-{$daysLeft} jatuh tempo";
                    $this->notifications->sendTelegram(
                        'family_due_reminder',
                        "[TRINET TAGIHAN] {$label}: {$member->family_name} ({$member->access_code}) — ".Formatters::rupiah($member->monthly_price_idr)." (Tempo: {$due->format('d M Y')})"
                    );
                    try {
                        app(\App\Services\Telegram\Handlers\FamilyMemberHandler::class)->sendDueReminder($member, $daysLeft === 0 ? 'due_today' : 'due_soon');
                    } catch (\Throwable) {
                    }
                    $dueSoonNotified++;
                }
            }
        }

        return [
            'invoices_generated' => $invoicesGenerated,
            'due_soon_notified' => $dueSoonNotified,
            'grace_marked' => $graceMarked,
            'isolated' => $isolated,
        ];
    }

    /**
     * Build a pre-filled 1-click WhatsApp reminder link for Admin to send to the family.
     */
    public function buildWhatsappReminderUrl(FamilyMember $member, ?FamilyInvoice $invoice = null): string
    {
        $phone = preg_replace('/\D+/', '', (string) $member->phone_wa) ?? '';
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }

        $dueStr = $member->next_due_date?->format('d M Y') ?? '-';
        $amountStr = Formatters::rupiah($invoice?->amount_idr ?? $member->monthly_price_idr);
        $portalUrl = 'https://'.config('netcontrol.hotspot.app_domain', 'trinet.web.id').'/member';

        $msg = "Halo {$member->family_name},\n\n"
            ."Pengingat tagihan bulanan *TRINET Wi-Fi*:\n"
            ."• Kode Akses: *{$member->access_code}*\n"
            ."• Nominal: *{$amountStr}*\n"
            ."• Jatuh Tempo: *{$dueStr}*\n\n"
            ."Cek status & bayar mudah melalui Portal Member:\n{$portalUrl}\n\n"
            ."Terima kasih telah menggunakan TRINET.";

        return "https://wa.me/{$phone}?text=".urlencode($msg);
    }

    /**
     * Create a payment session for a FamilyInvoice via Duitku/DOKU/Sandbox (if configured).
     */
    public function createInvoicePaymentSession(FamilyInvoice $invoice, ?string $preferredProvider = null): array
    {
        if ($invoice->status === 'paid') {
            return ['success' => true, 'status' => 'paid', 'message' => 'Tagihan sudah lunas.'];
        }

        $gateway = $preferredProvider
            ? PaymentGateway::query()->where('provider', $preferredProvider)->first()
            : $this->gateways->resolveDefaultGateway(allowSandboxFallback: false);

        if (! $gateway || ! $this->gateways->adapter($gateway->provider)->isConfigured($gateway)) {
            $supportWa = (string) SystemSetting::getValue('brand.support_whatsapp', config('netcontrol.hotspot.support_whatsapp', '6281234567890'));

            return [
                'success' => false,
                'status' => 'manual_fallback',
                'message' => 'Pembayaran otomatis sedang proses aktivasi. Silakan transfer / konfirmasi ke Admin via WhatsApp.',
                'whatsapp_url' => 'https://wa.me/'.preg_replace('/\D+/', '', $supportWa).'?text='.urlencode("Halo Admin TRINET, saya ingin membayar tagihan {$invoice->invoice_number} sebesar ".Formatters::rupiah($invoice->amount_idr)),
            ];
        }

        // Reuse adapter invoice creation with a virtual order wrapper
        $virtualOrder = new \App\Models\VoucherOrder([
            'order_code' => $invoice->invoice_number,
            'amount_idr' => (int) $invoice->amount_idr,
            'customer_whatsapp' => $invoice->member?->phone_wa,
            'expires_at' => now()->utc()->addHours(24),
        ]);

        $res = $this->gateways->adapter($gateway->provider)->createQrisInvoice($gateway, $virtualOrder);
        if (! $res->success) {
            return ['success' => false, 'status' => 'error', 'message' => $res->errorMessage ?: 'Gagal membuat sesi pembayaran.'];
        }

        $feeIdr = $res->feeIdr ?? 0;
        $totalPaidIdr = $res->totalPaidIdr ?? (int) $invoice->amount_idr;
        $netAmountIdr = $res->netAmountIdr ?? max(0, $totalPaidIdr - $feeIdr);
        $expiresAt = null;
        if (! empty($res->expiresAtIso)) {
            try {
                $expiresAt = Carbon::parse($res->expiresAtIso)->utc();
            } catch (\Throwable) {
                $expiresAt = now()->utc()->addMinutes(15);
            }
        } elseif ($gateway->provider === 'meldapay') {
            $expiresAt = now()->utc()->addMinutes(15);
        }

        $invoice->forceFill([
            'payment_gateway' => $gateway->provider,
            'gateway_reference' => $res->gatewayReference,
            'fee_idr' => $feeIdr,
            'total_paid_idr' => $totalPaidIdr,
            'net_amount_idr' => $netAmountIdr,
            'qris_payload' => $res->qrisPayload,
            'qris_image_url' => $res->qrisImageUrl,
            'payment_link' => $res->paymentLink,
            'payment_url' => $res->paymentLink ?: $res->qrisImageUrl,
            'payment_expires_at' => $expiresAt,
        ])->save();

        $isMeldaPay = $gateway->provider === 'meldapay';

        return [
            'success' => true,
            'status' => 'pending',
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'provider' => $gateway->provider,
            'gateway_reference' => $res->gatewayReference,
            'amount_idr' => (int) $invoice->amount_idr,
            'fee_idr' => $feeIdr,
            'total_paid_idr' => $totalPaidIdr,
            'net_amount_idr' => $netAmountIdr,
            'qris_payload' => $res->qrisPayload,
            'qris_image_url' => $res->qrisImageUrl,
            // Never expose MeldaPay's external checkout URL to customer UI
            'payment_link' => $isMeldaPay ? null : $res->paymentLink,
            'payment_url' => $isMeldaPay ? null : ($res->paymentLink ?: $res->qrisImageUrl),
            'expires_at' => $expiresAt?->toIso8601String(),
        ];
    }

    /**
     * Atomically & idempotently settle a FamilyInvoice from an external gateway (MeldaPay webhook or checkQris sync).
     * Guarantees next_due_date advances at most ONCE even under concurrent retries.
     *
     * @param  array<string, mixed>  $paymentData
     * @return array{settled: bool, already_paid: bool, invoice: FamilyInvoice}
     */
    public function settleExternalPayment(FamilyInvoice $invoice, array $paymentData = [], string $provider = 'meldapay'): array
    {
        $settledMember = DB::transaction(function () use ($invoice, $paymentData, $provider) {
            /** @var FamilyInvoice $locked */
            $locked = FamilyInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'paid') {
                return null;
            }

            $fee = isset($paymentData['fee']) ? (int) round((float) $paymentData['fee']) : (int) $locked->fee_idr;
            $total = isset($paymentData['total']) ? (int) round((float) $paymentData['total']) : (int) ($locked->total_paid_idr ?: $locked->amount_idr);
            $net = isset($paymentData['net_amount']) ? (int) round((float) $paymentData['net_amount']) : max(0, $total - $fee);
            $ref = isset($paymentData['invoice_id']) ? (string) $paymentData['invoice_id'] : $locked->gateway_reference;

            $locked->forceFill([
                'status' => 'paid',
                'payment_method' => $provider,
                'payment_gateway' => $provider,
                'gateway_reference' => $ref,
                'fee_idr' => $fee,
                'total_paid_idr' => $total,
                'net_amount_idr' => $net,
                'paid_at' => now()->utc(),
                'notes' => "Auto-settled via {$provider}",
            ])->save();

            /** @var FamilyMember $member */
            $member = FamilyMember::query()->whereKey($locked->family_member_id)->lockForUpdate()->firstOrFail();

            $baseDate = ($member->next_due_date && $member->next_due_date->isFuture())
                ? $member->next_due_date->copy()
                : Carbon::parse($locked->due_date ?? now('Asia/Jakarta'));

            $nextMonth = $baseDate->addMonthNoOverflow();
            $targetDay = min((int) $member->billing_day, $nextMonth->daysInMonth);
            $newDueDate = $nextMonth->day($targetDay);

            $member->forceFill([
                'next_due_date' => $newDueDate->toDateString(),
                'status' => 'active',
                'isolated_at' => null,
            ])->save();

            return $member;
        });

        $freshInvoice = $invoice->fresh('member');

        if (! $settledMember) {
            return ['settled' => false, 'already_paid' => true, 'invoice' => $freshInvoice];
        }

        // Restore MikroTik profile immediately & deliver paid receipt + admin summary
        $this->syncMemberToRouter($settledMember);

        try {
            $famHandler = app(\App\Services\Telegram\Handlers\FamilyMemberHandler::class);
            $famHandler->sendPaidReceipt($freshInvoice);
            if ($provider === 'meldapay') {
                $famHandler->notifyAdminsMeldaPayPaid($freshInvoice);
            }
        } catch (\Throwable) {
            // Safe ignore if Telegram bot unconfigured
        }

        $this->notifications->notify('qris_paid', [
            'order_code' => $freshInvoice->invoice_number,
            'package_name' => "Member Keluarga {$settledMember->family_name}",
            'amount' => Formatters::rupiah($freshInvoice->effectiveTotalPayableIdr()),
            'voucher_code' => $settledMember->access_code,
        ]);

        $this->audit->log(
            action: 'family.invoice_paid',
            module: 'family_billing',
            description: "Invoice {$freshInvoice->invoice_number} ({$settledMember->family_name}) lunas otomatis via {$provider} (".Formatters::rupiah($freshInvoice->effectiveTotalPayableIdr()).'). Profil MikroTik dipulihkan.',
            target: $freshInvoice,
        );

        return ['settled' => true, 'already_paid' => false, 'invoice' => $freshInvoice];
    }

    /**
     * Synchronize FamilyInvoice payment status directly with MeldaPay check/qris.
     *
     * @return array{status: string, invoice: FamilyInvoice, message: string}
     */
    public function syncPaymentStatus(FamilyInvoice $invoice, bool $bypassCooldown = false): array
    {
        $invoice = $invoice->fresh('member');

        if ($invoice->status === 'paid') {
            return [
                'status' => 'paid',
                'invoice' => $invoice,
                'message' => 'Pembayaran tagihan sudah lunas! Status akun aktif normal.',
            ];
        }

        if ($invoice->payment_gateway === 'meldapay' && ! empty($invoice->gateway_reference)) {
            $remote = app(MeldaPayApiClient::class)->checkQris((string) $invoice->gateway_reference, null, $bypassCooldown);

            if ($remote['success']) {
                $remoteStatus = (string) ($remote['status'] ?? 'pending');

                if ($remoteStatus === 'paid') {
                    $res = $this->settleExternalPayment($invoice, $remote, 'meldapay');

                    return [
                        'status' => 'paid',
                        'invoice' => $res['invoice'],
                        'message' => 'Pembayaran tagihan terverifikasi lunas oleh MeldaPay!',
                    ];
                }

                if ($remoteStatus === 'expired') {
                    return [
                        'status' => 'expired',
                        'invoice' => $invoice,
                        'message' => 'QRIS pembayaran telah kedaluwarsa. Silakan klik Bayar Tagihan lagi untuk membuat QRIS baru.',
                    ];
                }

                return [
                    'status' => 'pending',
                    'invoice' => $invoice,
                    'message' => 'Menunggu pembayaran QRIS Anda...',
                ];
            }

            return [
                'status' => 'pending',
                'invoice' => $invoice,
                'message' => (string) ($remote['error'] ?? 'Gagal mengecek status pembayaran MeldaPay.'),
            ];
        }

        return [
            'status' => $invoice->status,
            'invoice' => $invoice,
            'message' => 'Status tagihan saat ini: '.strtoupper($invoice->status),
        ];
    }

    /**
     * Handle Duitku / DOKU webhook callback specifically for FamilyInvoice (TRN-INV-*).
     */
    public function handleGatewayWebhook(string $provider, Request $request): array
    {
        $gateway = PaymentGateway::query()->where('provider', $provider)->first();
        if (! $gateway) {
            return ['http_status' => 404, 'status' => 'rejected', 'message' => 'Unknown gateway provider.'];
        }

        $verification = $this->gateways->adapter($provider)->verifyWebhook($gateway, $request);
        if (! $verification->signatureValid) {
            return ['http_status' => 401, 'status' => 'rejected', 'message' => $verification->errorMessage ?: 'Invalid signature.'];
        }

        $invoice = FamilyInvoice::query()->where('invoice_number', $verification->orderCode)->first();
        if (! $invoice) {
            return ['http_status' => 404, 'status' => 'rejected', 'message' => 'Family invoice not found.'];
        }

        if ($verification->amountIdr === null || $verification->amountIdr !== (int) $invoice->amount_idr) {
            return ['http_status' => 422, 'status' => 'rejected', 'message' => 'Amount mismatch.'];
        }

        if ($verification->normalizedStatus === 'paid') {
            $this->markInvoicePaid($invoice, $provider, null, $verification->gatewayReference, "Auto-settled via {$provider} webhook");

            return ['http_status' => 200, 'status' => 'processed', 'message' => 'Family invoice settled and MikroTik access restored.'];
        }

        return ['http_status' => 200, 'status' => 'ignored', 'message' => "Status {$verification->normalizedStatus} recorded."];
    }

    protected function buildRouterOsRateLimit(int $ulKbps, int $dlKbps, ?int $burstUl, ?int $burstDl): string
    {
        $fmt = fn (int $k) => ($k >= 1000 && $k % 1000 === 0) ? ($k / 1000).'M' : $k.'k';
        $base = $fmt($ulKbps).'/'.$fmt($dlKbps);
        if ($burstUl && $burstDl) {
            return $base.' '.$fmt($burstUl).'/'.$fmt($burstDl).' '.$fmt((int) round($ulKbps * 0.8)).'/'.$fmt((int) round($dlKbps * 0.8)).' 10/10 5';
        }

        return $base;
    }
}
