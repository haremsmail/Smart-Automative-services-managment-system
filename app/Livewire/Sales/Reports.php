<?php

namespace App\Livewire\Sales;

use App\Models\PosSession;
use App\Services\SalesService;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** 📊 ڕاپۆرتی فرۆشتن: ئەمڕۆ/هەفتە/مانگ، قازانج، شێوازی پارەدان، باشترین کاڵا، و داخستنی سندوقەکان (Z-Report) */
#[Layout('components.layouts.app')]
#[Title('ڕاپۆرتی فرۆشتن')]
class Reports extends Component
{
    #[Url]
    public string $period = 'today';

    #[Url]
    public ?int $session = null;

    public function mount(): void
    {
        $this->authorize('sales.reports');
    }

    private function range(): array
    {
        return match ($this->period) {
            'week' => [now()->startOfWeek(Carbon::SATURDAY), now()->endOfDay()],
            'month' => [now()->startOfMonth(), now()->endOfDay()],
            'yesterday' => [today()->subDay(), today()->subDay()->endOfDay()],
            default => [today(), now()->endOfDay()],
        };
    }

    public function render(SalesService $sales)
    {
        [$from, $to] = $this->range();

        return view('livewire.sales.reports', [
            'r' => $sales->report($from, $to),
            'from' => $from,
            'to' => $to,
            'sessions' => PosSession::with('cashier')->withCount(['invoices' => fn ($q) => $q->whereNull('voided_at')])
                ->withSum(['invoices' => fn ($q) => $q->whereNull('voided_at')], 'grand_total')
                ->latest('opened_at')->limit(15)->get(),
            'focus' => $this->session ? PosSession::with('cashier')->find($this->session) : null,
        ]);
    }
}
