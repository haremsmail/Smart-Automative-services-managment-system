<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\SalaryPayment;
use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 💵 مووچەی مانگانەی کارمەندان (کاشێر، ڕاوێژکار، کۆگادار، وەستا...)
 *
 *   سافی = مووچەی بنەڕەتی + پاداشت − بڕین
 *   هەر کارمەندێک بۆ هەر مانگێک تەنها یەک جار مووچە وەردەگرێت.
 *   هەر پارەدانێک ← خەرجی «مووچە» ← لە قازانج و زیاندا حیساب دەکرێت.
 *   کۆمسیۆنی وەستا جیایە (FinanceService) و لێرە تەنها بۆ زانیاری پیشان دەدرێت.
 */
class PayrollService
{
    public function __construct(private AuditService $audit, private FinanceService $finance) {}

    /** کارمەندە چالاکەکان (کڕیار نا) */
    public function staff(): Collection
    {
        return User::with(['role', 'branch'])->where('status', 'active')
            ->whereHas('role', fn ($q) => $q->where('name', '!=', 'customer'))
            ->orderBy('name')->get();
    }

    public static function validPeriod(string $period): bool
    {
        return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period);
    }

    /** 📋 خشتەی مووچەی مانگێک: هەر کارمەندێک + ئایا دراوە + کۆمسیۆنی نەدراو */
    public function sheet(string $period): Collection
    {
        $payments = SalaryPayment::with('payer')->where('period', $period)->get()->keyBy('user_id');
        $commissions = $this->finance->pendingCommissions()->keyBy(fn ($r) => $r['technician']->id);

        return $this->staff()->map(fn (User $u) => [
            'user' => $u,
            'salary' => (float) ($u->monthly_salary ?? 0),
            'payment' => $payments->get($u->id),
            'commission' => (float) ($commissions->get($u->id)['amount'] ?? 0),
        ]);
    }

    public function setSalary(User $actor, User $user, ?float $amount): void
    {
        $this->authorize($actor);
        if ($amount !== null && ($amount < 0 || $amount > 1_000_000_000)) {
            throw new DomainException('مووچە دەبێت ژمارەیەکی دروست بێت.');
        }
        if ($user->role?->name === 'customer') {
            throw new DomainException('کڕیار مووچەی نییە.');
        }
        $old = $user->monthly_salary;
        $user->forceFill(['monthly_salary' => $amount])->save();
        $this->audit->record($actor, 'payroll.salary_set', $user, ['monthly_salary' => $old], ['monthly_salary' => $amount]);
    }

    /** ✅ دانی مووچەی مانگێک ← خەرجی «مووچە» + تۆماری پارەدان */
    public function pay(User $actor, User $user, string $period, float $bonus = 0, float $deduction = 0, string $method = 'cash', ?string $notes = null): SalaryPayment
    {
        $this->authorize($actor);
        if (! self::validPeriod($period)) {
            throw new DomainException('مانگ هەڵەیە.');
        }
        if ($period > now()->format('Y-m')) {
            throw new DomainException('ناتوانرێت مووچەی مانگێکی داهاتوو بدرێت.');
        }
        if (! in_array($method, ['cash', 'transfer', 'card'], true)) {
            throw new DomainException('شێوازی پارەدان نەناسراوە.');
        }
        if ($user->role?->name === 'customer' || $user->status !== 'active') {
            throw new DomainException('ئەم کەسە کارمەندی چالاک نییە.');
        }
        $base = (float) ($user->monthly_salary ?? 0);
        if ($base <= 0) {
            throw new DomainException('سەرەتا مووچەی مانگانە بۆ ئەم کارمەندە دابنێ.');
        }
        if ($bonus < 0 || $deduction < 0) {
            throw new DomainException('پاداشت و بڕین نابێت سالب بن.');
        }
        $net = round($base + $bonus - $deduction, 2);
        if ($net <= 0) {
            throw new DomainException('بڕین لە مووچە زیاترە.');
        }

        try {
            return DB::transaction(function () use ($actor, $user, $period, $base, $bonus, $deduction, $net, $method, $notes) {
                if (SalaryPayment::where('user_id', $user->id)->where('period', $period)->lockForUpdate()->exists()) {
                    throw new DomainException(__('مووچەی :period بۆ :name پێشتر دراوە.', ['period' => $period, 'name' => $user->name]));
                }
                $expense = Expense::create([
                    'branch_id' => $user->branch_id ?? $actor->branch_id, 'category' => 'salaries', 'amount' => $net,
                    'payment_method' => $method, 'vendor' => $user->name,
                    'notes' => __('مووچەی مانگی :period', ['period' => $period]).($notes ? ' · '.$notes : ''),
                    'expense_date' => today()->toDateString(), 'recorded_by' => $actor->id,
                ]);
                $payment = SalaryPayment::create([
                    'user_id' => $user->id, 'period' => $period, 'base_salary' => $base, 'bonus' => round($bonus, 2),
                    'deduction' => round($deduction, 2), 'net_amount' => $net, 'payment_method' => $method,
                    'expense_id' => $expense->id, 'paid_by' => $actor->id, 'paid_at' => now(), 'notes' => $notes,
                ]);
                $this->audit->record($actor, 'payroll.paid', $payment, [], ['employee' => $user->name, 'period' => $period, 'net' => $net]);

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainException(__('مووچەی :period بۆ :name پێشتر دراوە.', ['period' => $period, 'name' => $user->name]));
        }
    }

    private function authorize(User $actor): void
    {
        if (! $actor->hasPermission('payroll.manage')) {
            throw new AuthorizationException('مۆڵەتت نییە.');
        }
    }
}
