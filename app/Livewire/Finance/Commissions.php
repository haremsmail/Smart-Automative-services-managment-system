<?php

namespace App\Livewire\Finance;

use App\Models\CommissionPayout;
use App\Models\User;
use App\Services\FinanceService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 💵 M12 کۆمسیۆنی وەستاکان
 *   کۆمسیۆن = ڕێژە% × کرێی دەستی ئەو کارانەی وەستاکە تەواوی کردوون و پسوولەیان بۆ دەرچووە
 *   «دان» ← خەرجی تۆمار دەکرێت و کارەکان وەک «دراو» نیشان دەکرێن (دووبارە نادرێت)
 */
#[Layout('components.layouts.app')]
#[Title('کۆمسیۆنی وەستاکان')]
class Commissions extends Component
{
    public string $defaultRate = '';

    public string $hourRate = '';

    /** [technicianId => rate] */
    public array $rates = [];

    public ?int $detailsFor = null;

    public function mount(FinanceService $fin): void
    {
        $this->authorize('commissions.manage');
        $this->defaultRate = (string) $fin->defaultCommissionRate();
        $this->hourRate = (string) $fin->laborHourRate();
    }

    private function me(): User
    {
        /** @var User */
        return Auth::user();
    }

    public function saveRates(FinanceService $fin): void
    {
        $this->validate(['defaultRate' => 'required|numeric|min:0|max:100', 'hourRate' => 'required|numeric|min:0']);
        try {
            $fin->setRates($this->me(), (float) $this->defaultRate, (float) $this->hourRate);
            $this->dispatch('flash', message: __('💾 پاشەکەوت کرا'), type: 'ok');
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function saveTechRate(int $id, FinanceService $fin): void
    {
        $raw = trim((string) ($this->rates[$id] ?? ''));
        try {
            if ($raw !== '' && ! is_numeric($raw)) {
                throw new DomainException('ڕێژە دەبێت لە نێوان ٠ و ١٠٠ بێت.');
            }
            $fin->setTechnicianRate($this->me(), User::findOrFail($id), $raw === '' ? null : (float) $raw);
            $this->dispatch('flash', message: __('💾 پاشەکەوت کرا'), type: 'ok');
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function pay(int $technicianId, FinanceService $fin): void
    {
        try {
            $p = $fin->payCommission($this->me(), User::findOrFail($technicianId));
            $this->detailsFor = null;
            $this->dispatch('flash', message: __('💵 :amount د.ع درا بە :name', ['amount' => number_format((float) $p->amount), 'name' => $p->technician->name]), type: 'ok');
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function render(FinanceService $fin)
    {
        $pending = $fin->pendingCommissions();
        foreach ($pending as $row) {
            $this->rates[$row['technician']->id] ??= $row['technician']->commission_rate !== null ? (string) (float) $row['technician']->commission_rate : '';
        }

        return view('livewire.finance.commissions', [
            'pending' => $pending,
            'total' => $pending->sum('amount'),
            'payouts' => CommissionPayout::with(['technician', 'payer'])->latest('paid_at')->limit(15)->get(),
            'fin' => $fin,
        ]);
    }
}
