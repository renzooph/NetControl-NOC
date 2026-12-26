<?php

namespace App\Livewire\Hotspot;

use App\Services\Hotspot\CaptivePortalGeneratorService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Hotspot Captive Portal Generator')]
class HotspotPortalGenerator extends Component
{
    public string $theme = 'modern-dark';

    public string $networkName = '';

    public string $ssid = '';

    public string $accentColor = '#4F46E5';

    public string $contactInfo = '';

    public string $buyUrl = '';

    public string $logoUrl = '';

    public function mount(): void
    {
        $this->networkName = (string) config('netcontrol.hotspot.wifi_name', '3Bersaudara WiFi');
        $this->ssid = (string) config('netcontrol.hotspot.wifi_ssid', '3Bersaudara-Hotspot');
        $this->contactInfo = (string) config('netcontrol.hotspot.support_contact', 'WhatsApp Admin');
        $this->buyUrl = (string) config('netcontrol.hotspot.portal_url', 'https://noc.3bersaudaraa.web.id/buy');
    }

    public function render(CaptivePortalGeneratorService $generator)
    {
        $files = $generator->generateFiles([
            'theme' => $this->theme,
            'network_name' => $this->networkName,
            'ssid' => $this->ssid,
            'accent_color' => $this->accentColor,
            'contact_info' => $this->contactInfo,
            'buy_url' => $this->buyUrl,
            'logo_url' => $this->logoUrl,
        ]);

        return view('livewire.hotspot.hotspot-portal-generator', [
            'themes' => CaptivePortalGeneratorService::THEMES,
            'fileList' => array_keys($files),
            'downloadUrl' => route('hotspot.portal.download-zip', [
                'theme' => $this->theme,
                'network_name' => $this->networkName,
                'ssid' => $this->ssid,
                'accent_color' => $this->accentColor,
                'contact_info' => $this->contactInfo,
                'buy_url' => $this->buyUrl,
                'logo_url' => $this->logoUrl,
            ]),
        ]);
    }
}
