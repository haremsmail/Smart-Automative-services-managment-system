<?php

namespace App\Livewire\Workshop;

use App\Services\WorkOrderService;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** 🏆 ڕاپۆرتی کارایی وەستاکان: کاتی خەمڵێنراو (Flat Rate) لە بەرامبەر کاتی ڕاستەقینە */
#[Layout('components.layouts.app')]
#[Title('کارایی وەستاکان')]
class Efficiency extends Component
{
    #[Url]
    public string $period = 'month';

    public function mount(): void
    {
        $this->authorize('workorders.view');
    }

    public function render(WorkOrderService $service)
    {
        [$from, $to] = match ($this->period) {
            'today' => [today(), now()->endOfDay()],
            'week' => [now()->startOfWeek(Carbon::SATURDAY), now()->endOfDay()],
            default => [now()->startOfMonth(), now()->endOfDay()],
        };

        return view('livewire.workshop.efficiency', ['rows' => $service->efficiencyReport($from, $to)]);
    }
}
