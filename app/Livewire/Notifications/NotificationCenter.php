<?php

namespace App\Livewire\Notifications;

use App\Models\CustomerNotification;
use App\Models\NotificationTemplate;
use App\Services\Notification\NotificationCenterService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Notification Center')]
class NotificationCenter extends Component
{
    public ?int $editingId = null;

    public string $bodyTemplate = '';

    public string $channel = 'telegram';

    public bool $isEnabled = true;

    public function editTemplate(int $id): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $t = NotificationTemplate::query()->findOrFail($id);
        $this->editingId = $t->id;
        $this->bodyTemplate = $t->body_template;
        $this->channel = $t->channel;
        $this->isEnabled = $t->is_enabled;
    }

    public function saveTemplate(): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $this->validate([
            'bodyTemplate' => ['required', 'string', 'max:2000'],
            'channel' => ['required', 'in:telegram,whatsapp,both'],
        ]);

        NotificationTemplate::query()->findOrFail($this->editingId)->update([
            'body_template' => $this->bodyTemplate,
            'channel' => $this->channel,
            'is_enabled' => $this->isEnabled,
        ]);

        $this->editingId = null;
        $this->dispatch('noc-toast', message: 'Template notifikasi berhasil disimpan.', type: 'success');
    }

    public function sendTest(NotificationCenterService $service): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $log = $service->sendTelegram('test_center', '[TEST] Notification Center NetControl NOC aktif.');
        $this->dispatch('noc-toast', message: "Status kirim Telegram: {$log->status}".($log->error_message ? " ({$log->error_message})" : ''), type: $log->status === 'sent' ? 'success' : 'warning');
    }

    public function render(NotificationCenterService $service)
    {
        return view('livewire.notifications.notification-center', [
            'templates' => NotificationTemplate::query()->orderBy('event_key')->get(),
            'logs' => CustomerNotification::query()->latest('id')->limit(25)->get(),
            'telegramReady' => $service->isTelegramConfigured(),
            'whatsappReady' => $service->isWhatsAppConfigured(),
        ]);
    }
}
