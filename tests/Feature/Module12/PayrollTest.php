<?php

namespace Tests\Feature\Module12;

use App\Livewire\Finance\Payroll;
use App\Models\Expense;
use App\Models\SalaryPayment;
use App\Models\User;
use App\Services\FinanceService;
use App\Services\PayrollService;
use Database\Seeders\RolePermissionSeeder;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\BuildsWorkshopJobs;
use Tests\TestCase;

/**
 * 💵 مووچەی مانگانە: مووچە + پاداشت − بڕین ← خەرجی «مووچە» · مانگی یەک جار · تەنها بەڕێوەبەر
 */
class PayrollTest extends TestCase
{
    use BuildsWorkshopJobs, RefreshDatabase;

    private User $admin;

    private User $cashier;

    private PayrollService $pay;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-05 10:00:00'));
        $this->makeBranch();
        $this->admin = $this->staff('admin', 'admin@t.test');
        $this->cashier = $this->staff('cashier', 'cash@t.test');
        $this->pay = app(PayrollService::class);
    }

    public function test_paying_a_salary_creates_a_salary_expense_with_bonus_and_deduction(): void
    {
        $this->pay->setSalary($this->admin, $this->cashier, 600000);
        $p = $this->pay->pay($this->admin, $this->cashier->fresh(), '2026-12', 50000, 20000, 'cash', 'غیاب');

        $this->assertSame(630000.0, (float) $p->net_amount);
        $e = Expense::find($p->expense_id);
        $this->assertSame('salaries', $e->category);
        $this->assertSame(630000.0, (float) $e->amount);
        $this->assertSame($this->cashier->name, $e->vendor);

        // لە قازانج و زیاندا حیساب دەکرێت
        $pl = app(FinanceService::class)->profitAndLoss(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));
        $this->assertSame(630000.0, (float) $pl['expenses']['salaries']);
    }

    public function test_salary_is_paid_only_once_per_month(): void
    {
        $this->pay->setSalary($this->admin, $this->cashier, 600000);
        $this->pay->pay($this->admin, $this->cashier->fresh(), '2026-11');
        $this->pay->pay($this->admin, $this->cashier->fresh(), '2026-12'); // مانگێکی تر ← باشە

        $this->expectException(DomainException::class);
        $this->pay->pay($this->admin, $this->cashier->fresh(), '2026-12');
    }

    public function test_rules_future_month_no_salary_and_large_deduction_are_rejected(): void
    {
        foreach ([
            fn () => $this->pay->pay($this->admin, $this->cashier->fresh(), '2026-12'),          // مووچە دانەنراوە
            fn () => $this->pay->setSalary($this->admin, $this->cashier, -5),
        ] as $bad) {
            try {
                $bad();
                $this->fail('should throw');
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->pay->setSalary($this->admin, $this->cashier, 500000);
        foreach ([
            fn () => $this->pay->pay($this->admin, $this->cashier->fresh(), '2027-01'),          // داهاتوو
            fn () => $this->pay->pay($this->admin, $this->cashier->fresh(), '2026-13'),          // مانگی هەڵە
            fn () => $this->pay->pay($this->admin, $this->cashier->fresh(), '2026-12', 0, 500000), // سافی = 0
        ] as $bad) {
            try {
                $bad();
                $this->fail('should throw');
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, SalaryPayment::count());
    }

    public function test_only_payroll_permission_can_pay_and_salary_expense_cannot_be_deleted(): void
    {
        $this->pay->setSalary($this->admin, $this->cashier, 400000);
        try {
            $this->pay->pay($this->cashier, $this->cashier->fresh(), '2026-12');
            $this->fail('cashier must not pay salaries');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $p = $this->pay->pay($this->admin, $this->cashier->fresh(), '2026-12');

        $this->expectException(DomainException::class);
        app(FinanceService::class)->deleteExpense($this->admin, Expense::find($p->expense_id));
    }

    public function test_payroll_page_sets_and_pays(): void
    {
        $this->actingAs($this->cashier)->get('/finance/payroll')->assertForbidden();

        Livewire::actingAs($this->admin)->test(Payroll::class)
            ->assertSee($this->cashier->name)
            ->set("salaries.{$this->cashier->id}", '700000')
            ->call('saveSalary', $this->cashier->id)
            ->call('openPay', $this->cashier->id)
            ->set('pay.bonus', '25000')
            ->call('confirmPay')
            ->assertSee('725,000');

        $this->assertSame(725000.0, (float) SalaryPayment::sole()->net_amount);
    }
}
