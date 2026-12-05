<?php

namespace App\Livewire\Finance;

use App\Services\FinanceService;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** 📊 M12 داشبۆردی دارایی: قازانج و زەرەر (P&L)، ڕەوتی مانگانە، پارەی هاتوو و ڕۆیشتوو، قەرزەکان و باشترینەکان */
#[Layout('components.layouts.app')]
#[Title('حسابات و شیکاری دارایی')]
class Dashboard extends Component
{
    #[Url]
    public string $period = 'month';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(): void
    {
        $this->authorize('finance.view');
    }

    private function range(): array
    {
        if ($this->period === 'custom' && $this->from && $this->to) {
            try {
                $f = Carbon::parse($this->from)->startOfDay();
                $t = Carbon::parse($this->to)->endOfDay();

                return $f->lte($t) ? [$f, $t] : [$t->copy()->startOfDay(), $f->copy()->endOfDay()];
            } catch (\Throwable) {
                // ڕێکەوتی هەڵە ← ئەم مانگە
            }
        }

        return match ($this->period) {
            'today' => [today(), now()->endOfDay()],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            'quarter' => [now()->startOfQuarter(), now()->endOfDay()],
            'year' => [now()->startOfYear(), now()->endOfDay()],
            default => [now()->startOfMonth(), now()->endOfDay()],
        };
    }

    public function render(FinanceService $fin)
    {
        [$from, $to] = $this->range();

        return view('livewire.finance.dashboard', [
            'pl' => $fin->profitAndLoss($from, $to),
            'cash' => $fin->cashFlow($from, $to),
            'balances' => $fin->balances(),
            'trend' => $fin->monthlyTrend(6),
            'leaders' => $fin->leaders($from, $to),
            'rangeFrom' => $from,
            'rangeTo' => $to,
        ]);
    }
}
