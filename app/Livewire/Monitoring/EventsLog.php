<?php

namespace App\Livewire\Monitoring;

use App\Models\NetworkEvent;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Network Events')]
class EventsLog extends Component
{
    public string $category = 'all';

    public string $severity = 'all';

    public function render()
    {
        $events = NetworkEvent::query()
            ->when($this->category !== 'all', fn ($q) => $q->where('category', $this->category))
            ->when($this->severity !== 'all', fn ($q) => $q->where('severity', $this->severity))
            ->latest('occurred_at')
            ->limit(100)
            ->get();

        return view('livewire.monitoring.events-log', [
            'events' => $events,
        ]);
    }
}
