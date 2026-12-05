<?php

namespace App\Livewire\Finance;

use App\Models\SalaryPayment;
use App\Models\User;
use App\Services\PayrollService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * 💵 مووچەی مانگانە
 *   هەر کارمەندێک مووچەی بنەڕەتی هەیە ← بۆ هەر مانگێک «دان» (پاداشت + / بڕین −)
 *   دانی مووچە ← خەرجی «مووچە» ← لە قازانج و زیان حیساب دەکرێت
 */
#[Layout('components.layouts.app')]
#[Title('مووچەی مانگانە')]
class Payroll extends Component
{
    #[Url]
    public string $period = '';

    /** [userId => salary] */
    public array $salaries = [];

    public ?int $payFor = null;

    public array $pay = ['bonus' => '', 'deduction' => '', 'method' => 'cash', 'notes' => ''];

    public function mount(): void
    {
        $this->authorize('payroll.manage');
        if (! PayrollService::validPeriod($this->period) || $this->period > now()->format('Y-m')) {
            $this->period = now()->format('Y-m');
        }
    }

    private function me(): User
    {
        /** @var User */
        return Auth::user();
    }

    public function updatedPeriod(): void
    {
        if (! PayrollService::validPeriod($this->period) || $this->period > now()->format('Y-m')) {
            $this->period = now()->format('Y-m');
        }
        $this->payFor = null;
    }

    public function saveSalary(int $id, PayrollService $svc): void
    {
        $raw = trim((string) ($this->salaries[$id] ?? ''));
        try {
            if ($raw !== '' && ! is_numeric($raw)) {
                throw new DomainException('مووچە دەبێت ژمارەیەکی دروست بێت.');
            }
            $svc->setSalary($this->me(), User::findOrFail($id), $raw === '' ? null : (float) $raw);
            $this->dispatch('flash', message: __('💾 پاشەکەوت کرا'), type: 'ok');
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function openPay(int $id): void
    {
        $this->payFor = $this->payFor === $id ? null : $id;
        $this->pay = ['bonus' => '', 'deduction' => '', 'method' => 'cash', 'notes' => ''];
        $this->resetErrorBag();
    }

    public function confirmPay(PayrollService $svc): void
    {
        $this->validate([
            'pay.bonus' => 'nullable|numeric|min:0|max:1000000000',
            'pay.deduction' => 'nullable|numeric|min:0|max:1000000000',
            'pay.method' => 'required|in:cash,transfer,card',
            'pay.notes' => 'nullable|string|max:300',
        ]);
        try {
            $p = $svc->pay($this->me(), User::findOrFail($this->payFor), $this->period,
                (float) ($this->pay['bonus'] ?: 0), (float) ($this->pay['deduction'] ?: 0), $this->pay['method'], $this->pay['notes'] ?: null);
            $this->payFor = null;
            $this->dispatch('flash', message: __('💵 :amount د.ع درا بە :name', ['amount' => number_format((float) $p->net_amount), 'name' => $p->user->name]), type: 'ok');
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function render(PayrollService $svc)
    {
        $rows = $svc->sheet($this->period);
        foreach ($rows as $r) {
            $this->salaries[$r['user']->id] ??= $r['user']->monthly_salary !== null ? (string) (float) $r['user']->monthly_salary : '';
        }

        return view('livewire.finance.payroll', [
            'rows' => $rows,
            'totalSalaries' => $rows->sum('salary'),
            'paidTotal' => $rows->sum(fn ($r) => (float) ($r['payment']?->net_amount ?? 0)),
            'unpaidCount' => $rows->filter(fn ($r) => ! $r['payment'] && $r['salary'] > 0)->count(),
            'history' => SalaryPayment::with(['user', 'payer'])->latest('paid_at')->limit(15)->get(),
        ]);
    }
}
