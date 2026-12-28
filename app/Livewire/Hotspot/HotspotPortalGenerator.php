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
    public string $theme = 'trinet-minimal-light';

    public string $networkName = '';

    public string $ssid = '';

    public string $accentColor = '#0284C7';

    public string $contactInfo = '';

    public string $buyUrl = '';

    public string $logoUrl = '';

    public function mount(): void
    {
        $this->networkName = (string) \App\Models\SystemSetting::getValue('brand.name', 'TRINET');
        $this->ssid = (string) \App\Models\SystemSetting::getValue('hotspot.wifi_ssid', config('netcontrol.hotspot.wifi_ssid', 'TRINET-Hotspot'));
        $this->contactInfo = (string) \App\Models\SystemSetting::getValue('brand.support_email', 'support@trinet.web.id');
        $this->buyUrl = (string) config('netcontrol.hotspot.portal_url', 'https://trinet.web.id/voucher');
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
