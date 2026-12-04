<?php

namespace Tests\Feature\Module12;

use App\Livewire\Finance\Commissions;
use App\Livewire\Finance\Dashboard;
use App\Livewire\Finance\Expenses;
use App\Models\CommissionPayout;
use App\Models\Expense;
use App\Models\JobCard;
use App\Models\ServiceCatalog;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\FinanceService;
use App\Services\SalesService;
use Database\Seeders\RolePermissionSeeder;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\BuildsWorkshopJobs;
use Tests\TestCase;

/**
 * M12 📊 حسابات و شیکاری دارایی:
 * قازانج و زەرەر (P&L) · خەرجی · کۆمسیۆنی وەستا (تەنها کاری پسوولەدار، یەک جار) · داشبۆرد
 */
class Module12FinanceTest extends TestCase
{
    use BuildsWorkshopJobs, RefreshDatabase;

    private User $admin;

    private User $advisor;

    private User $tech;

    private FinanceService $fin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-04 10:00:00'));
        $this->makeBranch();
        $this->admin = $this->staff('admin', 'admin@t.test');
        $this->advisor = $this->staff('advisor', 'adv@t.test');
        $this->tech = $this->staff('technician', 'tech@t.test');
        $this->fin = app(FinanceService::class);
    }

    public function test_profit_and_loss_subtracts_cost_and_expenses(): void
    {
        $this->finishedJob($this->advisor, $this->tech, Vehicle::factory()->create(), [['گۆڕینی کلەچ', 200000], ['Alignment', 50000]]);
        $this->fin->recordExpense($this->admin, ['category' => 'rent', 'amount' => 100000, 'expense_date' => today()->toDateString()]);
        $this->fin->recordExpense($this->admin, ['category' => 'utilities', 'amount' => 30000, 'expense_date' => today()->toDateString()]);

        $pl = $this->fin->profitAndLoss(now()->startOfMonth(), now()->endOfDay());
        $this->assertSame(1, $pl['invoices']);
        $this->assertSame(250000.0, $pl['revenue']);
        $this->assertSame(250000.0, $pl['gross_profit']);         // هیچ پارچەیەک نییە
        $this->assertSame(130000.0, $pl['expense_total']);
        $this->assertSame(120000.0, $pl['net']);
        $this->assertSame(48.0, $pl['net_margin']);

        $trend = $this->fin->monthlyTrend(3);
        $this->assertCount(3, $trend);
        $this->assertSame('2026-12', $trend->last()['month']);
        $this->assertSame(120000.0, $trend->last()['net']);
    }

    public function test_expense_rules(): void
    {
        foreach ([
            ['category' => 'commissions', 'amount' => 1000, 'expense_date' => today()->toDateString()],   // تەنها لە پەڕەی کۆمسیۆن
            ['category' => 'rent', 'amount' => 0, 'expense_date' => today()->toDateString()],
            ['category' => 'rent', 'amount' => 1000, 'expense_date' => today()->addDay()->toDateString()],
        ] as $bad) {
            try {
                $this->fin->recordExpense($this->admin, $bad);
                $this->fail('should be refused');
            } catch (DomainException) {
            }
        }
        $this->expectException(AuthorizationException::class);
        $this->fin->recordExpense($this->tech, ['category' => 'rent', 'amount' => 1000, 'expense_date' => today()->toDateString()]);
    }

    public function test_commission_only_for_invoiced_jobs_and_paid_once(): void
    {
        $svc = ServiceCatalog::create(['name' => 'Alignment', 'category' => 'Tires', 'standard_hours' => 1, 'base_price' => 50000]);
        $this->finishedJob($this->advisor, $this->tech, Vehicle::factory()->create(), [['گۆڕینی کلەچ', 200000]]);
        $this->finishedJob($this->advisor, $this->tech, Vehicle::factory()->create(), [['Alignment', 60000, ['service_id' => $svc->id]]], false);   // پسوولەی نییە

        $rows = $this->fin->pendingCommissions();
        $this->assertCount(1, $rows);
        $this->assertSame(200000.0, $rows[0]['labor']);
        $this->assertSame(10.0, $rows[0]['rate']);              // ڕێژەی گشتی
        $this->assertEquals(20000, $rows[0]['amount']);

        // ڕێژەی تایبەت بۆ ئەم وەستایە
        $this->fin->setTechnicianRate($this->admin, $this->tech, 15);
        $payout = $this->fin->payCommission($this->admin, $this->tech->fresh());
        $this->assertEquals(30000, (float) $payout->amount);
        $this->assertSame(1, $payout->jobs_count);
        $this->assertEquals(30000, (float) Expense::where('category', 'commissions')->value('amount'));
        $this->assertSame($payout->id, JobCard::whereNotNull('commission_payout_id')->value('commission_payout_id'));

        // دووجار نادرێت
        try {
            $this->fin->payCommission($this->admin, $this->tech->fresh());
            $this->fail('paid twice');
        } catch (DomainException) {
        }

        // پسوولەی کاری دووەم دروست بوو ← ئێستا کۆمسیۆنی هەیە
        $wo2 = JobCard::whereNull('commission_payout_id')->first()->workOrder;
        app(SalesService::class)->invoiceFromWorkOrder($this->advisor, $wo2);
        $this->assertEquals(9000, $this->fin->pendingCommissions()[0]['amount']);   // 60000 × 15%

        // خەرجی کۆمسیۆن ناسڕێتەوە
        $this->expectException(DomainException::class);
        $this->fin->deleteExpense($this->admin, Expense::where('category', 'commissions')->first());
    }

    public function test_finance_pages(): void
    {
        $this->finishedJob($this->advisor, $this->tech, Vehicle::factory()->create(), [['گۆڕینی کلەچ', 200000]]);

        Livewire::actingAs($this->admin)->test(Dashboard::class)->assertSee('200,000')->set('period', 'year')->assertOk();
        Livewire::actingAs($this->admin)->test(Expenses::class)
            ->set('form.category', 'salaries')->set('form.amount', 500000)->set('form.vendor', 'مووچەی مانگ')
            ->call('save')->assertHasNoErrors()->assertSee('مووچەی مانگ');
        Livewire::actingAs($this->admin)->test(Commissions::class)
            ->assertSee($this->tech->name)->call('pay', $this->tech->id)->assertDontSee('20,000 د.ع درا');
        $this->assertSame(1, CommissionPayout::count());

        $this->actingAs($this->advisor)->get('/finance')->assertForbidden();
        $this->actingAs($this->staff('cashier', 'c@t.test'))->get('/finance/expenses')->assertOk();
        $this->actingAs($this->tech)->get('/finance/commissions')->assertForbidden();
    }
}
