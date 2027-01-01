<?php

namespace App\Livewire\Settings;

use App\Models\SystemSetting;
use App\Models\TelegramLog;
use App\Models\TelegramUser;
use App\Services\Security\AuditLogger;
use App\Services\Telegram\TelegramApiClient;
use App\Services\Telegram\TelegramBotService;
use App\Services\Telegram\TelegramConfigService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Telegram Bot Management')]
class TelegramBotManager extends Component
{
    public string $tab = 'config'; // config, users, logs

    public string $botToken = '';

    public string $adminChatIds = '';

    public string $webhookSecret = '';

    public bool $botEnabled = true;

    public bool $voucherEnabled = true;

    public bool $memberEnabled = true;

    public bool $adminAlertsEnabled = true;

    public bool $memberRemindersEnabled = true;

    public ?string $generatedPairingCode = null;

    public ?array $webhookInfo = null;

    public function mount(TelegramConfigService $config): void
    {
        $this->adminChatIds = (string) SystemSetting::getValue('telegram.admin_chat_ids', implode(',', $config->adminChatIds()));
        $this->botEnabled = $config->isBotEnabled();
        $this->voucherEnabled = $config->isVoucherEnabled();
        $this->memberEnabled = $config->isMemberEnabled();
        $this->adminAlertsEnabled = $config->isAdminAlertsEnabled();
        $this->memberRemindersEnabled = $config->isMemberRemindersEnabled();
        // SECURITY: Never send encrypted botToken or webhookSecret back into form inputs
        $this->botToken = '';
        $this->webhookSecret = '';
    }

    public function saveSettings(TelegramConfigService $config, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);

        $config->saveSettings([
            'bot_token' => $this->botToken,
            'webhook_secret' => $this->webhookSecret,
            'admin_chat_ids' => $this->adminChatIds,
            'bot_enabled' => $this->botEnabled,
            'voucher_enabled' => $this->voucherEnabled,
            'member_enabled' => $this->memberEnabled,
            'admin_alerts_enabled' => $this->adminAlertsEnabled,
            'member_reminders_enabled' => $this->memberRemindersEnabled,
        ], auth()->id());

        $this->botToken = '';
        $this->webhookSecret = '';

        $audit->log('telegram.settings_updated', 'telegram', 'Updated TRINET Telegram Bot settings.');
        $this->dispatch('noc-toast', message: 'Pengaturan Telegram Bot berhasil disimpan (token terenkripsi).', type: 'success');
    }

    public function generatePairingCode(TelegramConfigService $config, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);

        $this->generatedPairingCode = $config->generateAdminPairingCode((int) auth()->id());
        $audit->log('telegram.pairing_code_generated', 'telegram', 'Generated one-time Telegram Admin pairing code.');
        $this->dispatch('noc-toast', message: 'Kode pairing Admin berlaku 10 menit — kirim /pair ke bot.', type: 'info');
    }

    public function setupWebhook(TelegramBotService $bot, TelegramConfigService $config, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);

        if (! $config->hasBotToken()) {
            $this->dispatch('noc-toast', message: 'Simpan Telegram Bot Token terlebih dahulu sebelum setup webhook.', type: 'error');

            return;
        }

        $res = $bot->setupWebhookAndCommands();
        $audit->log('telegram.webhook_setup', 'telegram', 'Executed Telegram setWebhook & setMyCommands.', status: $res['ok'] ? 'success' : 'failed');

        if ($res['ok']) {
            $this->dispatch('noc-toast', message: 'Webhook, slash commands & tombol Mini App berhasil disinkronkan!', type: 'success');
        } else {
            $this->dispatch('noc-toast', message: 'Gagal setup webhook: '.($res['webhook']['description'] ?? 'Unknown error'), type: 'error');
        }
    }

    public function checkWebhookStatus(TelegramApiClient $api, TelegramConfigService $config): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);

        if (! $config->hasBotToken()) {
            $this->dispatch('noc-toast', message: 'Bot Token belum dikonfigurasi.', type: 'warning');

            return;
        }

        $res = $api->getWebhookInfo();
        $this->webhookInfo = $res['result'] ?? ['error' => $res['description'] ?? 'Gagal menghubungi Telegram API'];
        $this->dispatch('noc-toast', message: ! empty($res['ok']) ? 'Status webhook live berhasil dimuat.' : 'Gagal memeriksa webhook.', type: ! empty($res['ok']) ? 'success' : 'error');
    }

    public function sendTestToAdmins(TelegramApiClient $api, TelegramConfigService $config): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);

        $admins = $config->adminChatIds();
        if (empty($admins)) {
            $this->dispatch('noc-toast', message: 'Belum ada Admin Chat ID yang terdaftar. Gunakan Generate Kode Pairing atau isi manual.', type: 'warning');

            return;
        }

        $sent = 0;
        foreach ($admins as $cid) {
            $res = $api->sendMessage($cid, "✅ <b>Test Koneksi TRINET Telegram Bot</b>\n\nPesan tes berhasil dikirim dari Dashboard NOC.\nWaktu: <code>".now('Asia/Jakarta')->format('d M Y H:i:s').' WIB</code>');
            if (! empty($res['ok'])) {
                $sent++;
            }
        }

        $this->dispatch('noc-toast', message: "Pesan tes terkirim ke {$sent}/".count($admins).' Admin Telegram.', type: $sent > 0 ? 'success' : 'error');
    }

    public function unlinkUser(int $id): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        TelegramUser::query()->findOrFail($id)->forceFill(['family_member_id' => null])->save();
        $this->dispatch('noc-toast', message: 'Tautan member keluarga dilepas.', type: 'info');
    }

    public function toggleUserRole(int $id): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $u = TelegramUser::query()->findOrFail($id);
        $u->forceFill(['role' => $u->role === 'admin' ? 'customer' : 'admin'])->save();
        $this->dispatch('noc-toast', message: "Role user Telegram diubah menjadi {$u->role}.", type: 'success');
    }

    public function render(TelegramConfigService $config)
    {
        return view('livewire.settings.telegram-bot-manager', [
            'hasBotToken' => $config->hasBotToken(),
            'hasSecret' => $config->webhookSecret() !== '',
            'webhookUrl' => $config->webhookUrl(),
            'botUsername' => $config->botUsername(),
            'users' => TelegramUser::query()->with('familyMember')->latest('last_interaction_at')->limit(50)->get(),
            'logs' => TelegramLog::query()->latest('id')->limit(40)->get(),
        ]);
    }
}
