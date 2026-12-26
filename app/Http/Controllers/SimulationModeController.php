<?php

namespace App\Http\Controllers;

use App\Services\Security\AuditLogger;
use App\Services\Settings\NetworkSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SimulationModeController extends Controller
{
    public function toggle(Request $request, NetworkSettingsService $settings, AuditLogger $audit): RedirectResponse
    {
        $enabled = $request->boolean('enabled');
        $settings->setSimulationMode($enabled, $request->user()?->id);

        $audit->log(
            'settings.simulation_toggled',
            'system',
            'Switched Simulation Mode to '.($enabled ? 'ON (Demo Mode)' : 'OFF (Production Mode)').'.',
            null,
            null,
            ['simulation_mode' => $enabled]
        );

        return back();
    }
}
