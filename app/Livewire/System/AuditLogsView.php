<?php

namespace App\Livewire\System;

use App\Models\AuditLog;
use App\Models\LoginLog;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Audit & Login Logs')]
class AuditLogsView extends Component
{
    public string $tab = 'audit'; // audit | logins

    public string $moduleFilter = 'all';

    public function render()
    {
        return view('livewire.system.audit-logs-view', [
            'auditLogs' => AuditLog::query()
                ->with('user')
                ->when($this->moduleFilter !== 'all', fn ($q) => $q->where('module', $this->moduleFilter))
                ->latest('occurred_at')
                ->limit(100)
                ->get(),
            'loginLogs' => LoginLog::query()->with('user')->latest('logged_at')->limit(80)->get(),
        ]);
    }
}
