<?php

namespace App\Livewire\Router;

use App\Models\ConfigurationChange;
use App\Models\RemoteAction;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Remote Actions & Change History')]
class RemoteActionsHistory extends Component
{
    public string $tab = 'actions'; // actions | changes

    public function render()
    {
        return view('livewire.router.remote-actions-history', [
            'actions' => RemoteAction::query()->with(['user', 'router', 'logs'])->latest('executed_at')->limit(50)->get(),
            'changes' => ConfigurationChange::query()->with(['user', 'router'])->latest('applied_at')->limit(50)->get(),
        ]);
    }
}
