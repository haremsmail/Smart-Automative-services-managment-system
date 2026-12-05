<?php

namespace App\Services;

use App\Models\CommissionPayout;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\JobCard;
use App\Models\Payment;
use App\Models\SalaryPayment;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WarrantyClaim;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M12 📊 حسابات و شیکاری دارایی (Billing & Advanced Analytics)
 *
 *  🧾 پسوولە: لە M8 دروست دەبێت (سندوق + کارگە). ئێرە تەنها حیسابی دەکەین.
 *  📈 قازانج و زەرەر (P&L):
 *        داهات (بێ باج) − تێچووی پارچە (COGS) = قازانجی سەرەتایی
 *        + پارەی گەرەنتی لە کۆمپانیا − خەرجییەکان = قازانجی کۆتایی (Net)
 *  💸 خەرجی: کرێ، مووچە، کارەبا... (+ خۆکار: کۆمسیۆن، چاککردنەوەی ئامێر)
 *  💵 کۆمسیۆنی وەستا: ڕێژەیەک لە کرێی دەستی ئەو کارانەی تەواوی کردوون و پسوولەیان بۆ دەرچووە.
 *      هەر کارێک تەنها یەک جار پارەی بۆ دەدرێت (job_cards.commission_payout_id).
 */
class FinanceService
{
    public function __construct(private AuditService $audit) {}

    // ------------------------------------------------------------------ 📈 قازانج و زەرەر

    public function profitAndLoss(CarbonInterface $from, CarbonInterface $to, ?int $branchId = null): array
    {
        $inv = Invoice::query()->whereNull('voided_at')->whereBetween('created_at', [$from, $to])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId));

        $gross = round((float) (clone $inv)->sum('grand_total'), 2);
        $tax = round((float) (clone $inv)->sum('tax_amount'), 2);
        $revenue = round($gross - $tax, 2);
        $cogs = round((float) (clone $inv)->sum('cost_total'), 2);

        // داهات بە پێی جۆر: کرێی دەست (خزمەتگوزاری) / پارچە
        $byLine = InvoiceLine::query()->whereIn('invoice_id', (clone $inv)->select('id'))
            ->selectRaw('line_type, SUM(subtotal) as total')->groupBy('line_type')->pluck('total', 'line_type');

        $expenses = Expense::query()->whereDate('expense_date', '>=', $from->toDateString())->whereDate('expense_date', '<=', $to->toDateString())
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->selectRaw('category, SUM(amount) as total')->groupBy('category')->orderByDesc('total')->pluck('total', 'category')
            ->map(fn ($v) => round((float) $v, 2));
        $expenseTotal = round((float) $expenses->sum(), 2);

        $warrantyIncome = $branchId ? 0.0 : round((float) WarrantyClaim::where('status', 'paid')->whereBetween('paid_at', [$from, $to])->sum('reimbursement_amount'), 2);
        $grossProfit = round($revenue - $cogs, 2);
        $net = round($grossProfit + $warrantyIncome - $expenseTotal, 2);

        return [
            'invoices' => (clone $inv)->count(),
            'revenue' => $revenue,
            'tax' => $tax,
            'labor' => round((float) ($byLine['service'] ?? 0), 2),
            'parts' => round((float) ($byLine['part'] ?? 0), 2),
            'cogs' => $cogs,
            'gross_profit' => $grossProfit,
            'gross_margin' => $revenue > 0 ? round($grossProfit / $revenue * 100, 1) : 0,
            'warranty_income' => $warrantyIncome,
            'expenses' => $expenses,
            'expense_total' => $expenseTotal,
            'net' => $net,
            'net_margin' => $revenue > 0 ? round($net / $revenue * 100, 1) : 0,
            'avg_ticket' => ($n = (clone $inv)->count()) ? round($gross / $n) : 0,
        ];
    }

    /** 📅 ڕەوتی مانگانە (بۆ هێڵکاری) ⬅️ [['month' => '2026-11', 'revenue', 'cogs', 'expenses', 'net'], ...] */
    public function monthlyTrend(int $months = 6): Collection
    {
        return collect(range($months - 1, 0))->map(function (int $back) {
            $start = now()->startOfMonth()->subMonthsNoOverflow($back);
            $pl = $this->profitAndLoss($start, $start->copy()->endOfMonth());

            return ['month' => $start->format('Y-m'), 'revenue' => $pl['revenue'], 'cogs' => $pl['cogs'], 'expenses' => $pl['expense_total'], 'net' => $pl['net']];
        });
    }

    /** 💧 پارەی هاتوو و ڕۆیشتوو (Cash flow) لە ماوەیەکدا */
    public function cashFlow(CarbonInterface $from, CarbonInterface $to): array
    {
        $in = round((float) Payment::whereBetween('paid_at', [$from, $to])->sum('amount'), 2);
        $warranty = round((float) WarrantyClaim::where('status', 'paid')->whereBetween('paid_at', [$from, $to])->sum('reimbursement_amount'), 2);
        $suppliers = round((float) SupplierPayment::whereDate('paid_on', '>=', $from->toDateString())->whereDate('paid_on', '<=', $to->toDateString())->sum('amount'), 2);
        $expenses = round((float) Expense::whereDate('expense_date', '>=', $from->toDateString())->whereDate('expense_date', '<=', $to->toDateString())->sum('amount'), 2);

        return [
            'in' => round($in + $warranty, 2), 'customers' => $in, 'warranty' => $warranty,
            'out' => round($suppliers + $expenses, 2), 'suppliers' => $suppliers, 'expenses' => $expenses,
            'net' => round($in + $warranty - $suppliers - $expenses, 2),
        ];
    }

    /** ⚖️ قەرزەکان: کڕیاران قەرزاری ئێمەن (Receivables) / ئێمە قەرزاری دابینکەرانین (Payables) */
    public function balances(): array
    {
        $receivable = round((float) Invoice::outstanding()->selectRaw('COALESCE(SUM(grand_total - paid_amount),0) as b')->value('b'), 2);
        $payable = round(Supplier::all()->sum(fn (Supplier $s) => max(0, $s->balance())), 2);

        return ['receivable' => $receivable, 'payable' => $payable];
    }

    /** 🏆 شیکاری: باشترین وەستاکان (کرێی دەست) و باشترین کڕیاران لە ماوەیەکدا */
    public function leaders(CarbonInterface $from, CarbonInterface $to): array
    {
        $jobs = JobCard::with(['technician:id,name', 'estimateLine', 'service'])->where('status', 'done')
            ->whereNotNull('technician_id')->whereBetween('completed_at', [$from, $to])->get();
        $techs = $jobs->groupBy('technician_id')->map(fn ($g) => [
            'name' => $g->first()->technician?->name, 'jobs' => $g->count(), 'labor' => round($g->sum(fn ($j) => $this->laborValue($j)), 2),
        ])->sortByDesc('labor')->take(5)->values();

        $customers = Invoice::whereNull('voided_at')->whereNotNull('customer_id')->whereBetween('created_at', [$from, $to])
            ->selectRaw('customer_id, SUM(grand_total) as total, COUNT(*) as n')->groupBy('customer_id')->orderByDesc('total')->limit(5)
            ->with('customer:id,full_name')->get()
            ->map(fn ($r) => ['name' => $r->customer?->full_name, 'total' => round((float) $r->total, 2), 'invoices' => (int) $r->n]);

        return ['technicians' => $techs, 'customers' => $customers];
    }

    // ------------------------------------------------------------------ 💸 خەرجی

    public function recordExpense(User $actor, array $data): Expense
    {
        $this->authorize($actor, 'expenses.manage');
        if (! array_key_exists($data['category'] ?? '', Expense::CATEGORIES) || $data['category'] === 'commissions') {
            throw new DomainException('جۆری خەرجی هەڵەیە.'); // کۆمسیۆن تەنها لە پەڕەی کۆمسیۆن دەدرێت
        }
        if ((float) ($data['amount'] ?? 0) <= 0) {
            throw new DomainException('بڕی خەرجی دەبێت لە سفر زیاتر بێت.');
        }
        if (Carbon::parse($data['expense_date'])->gt(today())) {
            throw new DomainException('ڕێکەوت نابێت لە داهاتوودا بێت.');
        }
        $e = Expense::create([
            'branch_id' => $data['branch_id'] ?? $actor->branch_id, 'category' => $data['category'], 'amount' => round((float) $data['amount'], 2),
            'payment_method' => $data['payment_method'] ?? 'cash', 'vendor' => $data['vendor'] ?? null, 'notes' => $data['notes'] ?? null,
            'expense_date' => $data['expense_date'], 'recorded_by' => $actor->id,
        ]);
        $this->audit->record($actor, 'expense.created', $e, [], ['category' => $e->category, 'amount' => (float) $e->amount]);

        return $e;
    }

    public function deleteExpense(User $actor, Expense $expense): void
    {
        $this->authorize($actor, 'expenses.manage');
        if (CommissionPayout::where('expense_id', $expense->id)->exists()) {
            throw new DomainException('ئەم خەرجییە پارەدانی کۆمسیۆنە و ناسڕێتەوە.');
        }
        if (SalaryPayment::where('expense_id', $expense->id)->exists()) {
            throw new DomainException('ئەم خەرجییە پارەدانی مووچەیە و ناسڕێتەوە.');
        }
        $this->audit->record($actor, 'expense.deleted', $expense, $expense->only(['category', 'amount', 'expense_date']));
        $expense->delete();
    }

    // ------------------------------------------------------------------ 💵 کۆمسیۆنی وەستاکان

    public function defaultCommissionRate(): float
    {
        return max(0, min(100, (float) SystemSetting::get('commission_rate', 10)));
    }

    public function laborHourRate(): float
    {
        return max(0, (float) SystemSetting::get('labor_hour_rate', 25000));
    }

    public function rateFor(User $tech): float
    {
        return $tech->commission_rate !== null ? (float) $tech->commission_rate : $this->defaultCommissionRate();
    }

    /** 💰 بەهای کرێی دەستی کارێک: نرخی خەمڵاندن ← نرخی خزمەتگوزاری ← کاتژمێر × نرخی کاتژمێر */
    public function laborValue(JobCard $job): float
    {
        $line = $job->estimateLine;
        if ($line && ! $line->part_id) {
            return max(0, round((float) $line->quantity * (float) $line->unit_price - (float) $line->discount, 2));
        }
        if ($job->service) {
            return round((float) $job->service->base_price, 2);
        }

        return round((float) $job->flat_rate_hours * $this->laborHourRate(), 2);
    }

    /** کارە تەواوبووەکانی وەستا کە پسوولەیان بۆ دەرچووە و هێشتا کۆمسیۆنیان نەدراوە */
    private function unpaidJobs(?int $technicianId = null, ?CarbonInterface $from = null, ?CarbonInterface $to = null)
    {
        return JobCard::query()->where('status', 'done')->whereNotNull('technician_id')->whereNull('commission_payout_id')
            ->whereHas('workOrder.invoices', fn ($q) => $q->whereNull('voided_at'))
            ->when($technicianId, fn ($q) => $q->where('technician_id', $technicianId))
            ->when($from, fn ($q) => $q->where('completed_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('completed_at', '<=', $to))
            ->with(['estimateLine', 'service', 'workOrder:id,wo_number']);
    }

    /** 📋 کۆمسیۆنی نەدراو بۆ هەموو وەستاکان ⬅️ [[technician, jobs, labor, rate, amount], ...] */
    public function pendingCommissions(?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection
    {
        return $this->unpaidJobs(null, $from, $to)->get()->groupBy('technician_id')
            ->map(function (Collection $jobs, $techId) {
                $tech = User::find($techId);
                $labor = round($jobs->sum(fn ($j) => $this->laborValue($j)), 2);
                $rate = $this->rateFor($tech);

                return ['technician' => $tech, 'jobs' => $jobs, 'count' => $jobs->count(), 'labor' => $labor, 'rate' => $rate,
                    'amount' => round($labor * $rate / 100)];
            })
            ->filter(fn ($r) => $r['technician'])->sortByDesc('amount')->values();
    }

    /** ✅ دانی کۆمسیۆن ← خەرجی (commissions) + نیشانکردنی کارەکان وەک دراو */
    public function payCommission(User $actor, User $tech, ?CarbonInterface $from = null, ?CarbonInterface $to = null, ?string $notes = null): CommissionPayout
    {
        $this->authorize($actor, 'commissions.manage');

        return DB::transaction(function () use ($actor, $tech, $from, $to, $notes) {
            $jobs = $this->unpaidJobs($tech->id, $from, $to)->lockForUpdate()->get();
            if ($jobs->isEmpty()) {
                throw new DomainException('هیچ کارێکی نەدراو بۆ ئەم وەستایە نییە.');
            }
            $labor = round($jobs->sum(fn ($j) => $this->laborValue($j)), 2);
            $amount = round($labor * $this->rateFor($tech) / 100);
            if ($amount <= 0) {
                throw new DomainException('بڕی کۆمسیۆن سفرە.');
            }
            $expense = Expense::create([
                'branch_id' => $tech->branch_id, 'category' => 'commissions', 'amount' => $amount, 'payment_method' => 'cash',
                'vendor' => $tech->name, 'notes' => __('کۆمسیۆنی :n کار', ['n' => $jobs->count()]), 'expense_date' => today()->toDateString(),
                'recorded_by' => $actor->id,
            ]);
            $payout = CommissionPayout::create([
                'technician_id' => $tech->id, 'labor_total' => $labor, 'amount' => $amount, 'jobs_count' => $jobs->count(),
                'period_from' => ($from ?? $jobs->min('completed_at'))?->toDateString(), 'period_to' => ($to ?? $jobs->max('completed_at'))?->toDateString(),
                'expense_id' => $expense->id, 'paid_by' => $actor->id, 'paid_at' => now(), 'notes' => $notes,
            ]);
            JobCard::whereIn('id', $jobs->pluck('id'))->update(['commission_payout_id' => $payout->id]);
            $this->audit->record($actor, 'commission.paid', $payout, [], ['technician' => $tech->name, 'amount' => $amount, 'jobs' => $jobs->count()]);

            return $payout;
        });
    }

    public function setRates(User $actor, float $defaultRate, float $hourRate): void
    {
        $this->authorize($actor, 'commissions.manage');
        if ($defaultRate < 0 || $defaultRate > 100 || $hourRate < 0) {
            throw new DomainException('ڕێژە دەبێت لە نێوان ٠ و ١٠٠ بێت.');
        }
        SystemSetting::put('commission_rate', $defaultRate, 'finance');
        SystemSetting::put('labor_hour_rate', $hourRate, 'finance');
        $this->audit->record($actor, 'commission.rates', null, [], ['rate' => $defaultRate, 'hour' => $hourRate]);
    }

    public function setTechnicianRate(User $actor, User $tech, ?float $rate): void
    {
        $this->authorize($actor, 'commissions.manage');
        if ($rate !== null && ($rate < 0 || $rate > 100)) {
            throw new DomainException('ڕێژە دەبێت لە نێوان ٠ و ١٠٠ بێت.');
        }
        $tech->update(['commission_rate' => $rate]);
        $this->audit->record($actor, 'commission.technician_rate', $tech, [], ['rate' => $rate]);
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('مۆڵەتت نییە.');
        }
    }
}
