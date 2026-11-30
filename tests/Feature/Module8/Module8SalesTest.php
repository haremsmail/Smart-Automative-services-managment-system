<?php

namespace Tests\Feature\Module8;

use App\Livewire\Sales\InvoiceShow;
use App\Livewire\Sales\Pos;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\QcCheck;
use App\Models\Role;
use App\Models\ServiceCatalog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\EstimateService;
use App\Services\InventoryService;
use App\Services\SalesService;
use App\Services\WorkOrderService;
use Database\Seeders\RolePermissionSeeder;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * M8 💰 فرۆشتنی ڕاستەوخۆ و سندوق:
 * فرۆشتنی خێرا · کۆمەڵ (Wholesale) · کاش/کارت/ئەلیکترۆنی · قەرز · داخستنی سندوق · پسوولەی کارگە
 */
class Module8SalesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $cashier;

    private User $admin;

    private SalesService $sales;

    private InventoryService $inv;

    private Part $oil;

    private Part $filter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-11-30 10:00:00'));
        $this->branch = Branch::create(['name' => 'هەولێر', 'code' => 'EBL', 'is_active' => true]);
        $this->cashier = $this->staff('cashier', 'cash@t.test');
        $this->admin = $this->staff('admin', 'admin@t.test');
        $this->sales = app(SalesService::class);
        $this->inv = app(InventoryService::class);

        $this->oil = Part::create(['sku' => 'OIL-5W30', 'name' => 'ڕۆنی 5W-30', 'unit' => 'piece', 'cost_price' => 30000, 'selling_price' => 45000, 'wholesale_price' => 38000, 'min_stock_level' => 1, 'reorder_quantity' => 10]);
        $this->filter = Part::create(['sku' => 'FLT-01', 'name' => 'فلتەری ڕۆن', 'unit' => 'piece', 'cost_price' => 6000, 'selling_price' => 10000, 'min_stock_level' => 1, 'reorder_quantity' => 10]);
        $w = $this->inv->defaultWarehouse($this->branch->id);
        $this->inv->receive($this->admin, $this->oil, $w, 20);
        $this->inv->receive($this->admin, $this->filter, $w, 5);
    }

    private function staff(string $role, string $email): User
    {
        $u = User::create(['name' => $role, 'email' => $email, 'password' => 'password123', 'status' => 'active', 'branch_id' => $this->branch->id]);
        $u->forceFill(['role_id' => Role::where('name', $role)->value('id')])->save();

        return $u;
    }

    private function stock(Part $p): float
    {
        return $this->inv->stock($p, $this->inv->defaultWarehouse($this->branch->id));
    }

    public function test_quick_cash_sale_gives_change_and_reduces_stock(): void
    {
        $session = $this->sales->openSession($this->cashier, 100000);

        $invoice = $this->sales->checkout($this->cashier, $session,
            [['type' => 'part', 'id' => $this->oil->id, 'qty' => 2], ['type' => 'part', 'id' => $this->filter->id, 'qty' => 1]],
            null, [['method' => 'cash', 'amount' => 100000, 'tendered' => 100000]]);

        $this->assertSame('INV-000001', $invoice->invoice_number);
        $this->assertSame('paid', $invoice->status);
        $this->assertEquals(100000, (float) $invoice->grand_total);           // 2×45000 + 10000
        $this->assertEquals(34000, $invoice->profit());                          // 100000 − (2×30000 + 6000)
        $this->assertSame(18.0, $this->stock($this->oil));
        $this->assertSame(4.0, $this->stock($this->filter));
        $this->assertSame(40, strlen($invoice->public_token));
    }

    public function test_change_is_recorded_and_price_comes_from_server(): void
    {
        $session = $this->sales->openSession($this->cashier, 0);
        $invoice = $this->sales->checkout($this->cashier, $session,
            [['type' => 'part', 'id' => $this->filter->id, 'qty' => 1, 'price' => 1]],   // 🔒 نرخی وێبگەڕ پشتگوێ دەخرێت
            null, [['method' => 'cash', 'amount' => 10000, 'tendered' => 25000]]);

        $this->assertEquals(10000, (float) $invoice->grand_total);
        $this->assertEquals(15000, (float) $invoice->payments->first()->change_given);
    }

    public function test_wholesale_customer_gets_wholesale_price_discount_and_credit(): void
    {
        $garage = Customer::factory()->create(['customer_type' => 'wholesale', 'full_name' => 'گەراجی ئازاد', 'credit_limit' => 200000, 'discount_percent' => 5, 'payment_terms_days' => 15]);
        $session = $this->sales->openSession($this->cashier, 0);

        // 38000 نرخی کۆمەڵ − 5% = 36100 ← 36000 (نزیکترین ٢٥٠) × 4 = 144000 (هەمووی بە قەرز)
        $invoice = $this->sales->checkout($this->cashier, $session, [['type' => 'part', 'id' => $this->oil->id, 'qty' => 4]], $garage, []);

        $this->assertSame('wholesale', $invoice->price_tier);
        $this->assertEquals(144000, (float) $invoice->grand_total);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame('2026-12-15', $invoice->due_date->toDateString());
        $this->assertEquals(144000, $garage->balance());
        $this->assertEquals(56000, $garage->availableCredit());

        // ❌ سنووری قەرز تێدەپەڕێت
        $this->expectException(DomainException::class);
        $this->sales->checkout($this->cashier, $session, [['type' => 'part', 'id' => $this->oil->id, 'qty' => 2]], $garage, []);
    }

    public function test_walk_in_cannot_buy_on_credit_and_failed_sale_keeps_stock(): void
    {
        $session = $this->sales->openSession($this->cashier, 0);
        try {
            $this->sales->checkout($this->cashier, $session, [['type' => 'part', 'id' => $this->oil->id, 'qty' => 1]], null, [['method' => 'cash', 'amount' => 10000]]);
            $this->fail('walk-in credit');
        } catch (DomainException) {
        }

        try {   // 📦 بڕی پێویست نییە ← هیچ شتێک تۆمار ناکرێت
            $this->sales->checkout($this->cashier, $session, [['type' => 'part', 'id' => $this->filter->id, 'qty' => 9]], null, [['method' => 'cash', 'amount' => 90000]]);
            $this->fail('stock');
        } catch (DomainException) {
        }
        $this->assertSame(0, Invoice::count());
        $this->assertSame(5.0, $this->stock($this->filter));
    }

    public function test_split_payment_card_needs_reference_and_e_wallet(): void
    {
        $session = $this->sales->openSession($this->cashier, 0);
        try {
            $this->sales->checkout($this->cashier, $session, [['type' => 'part', 'id' => $this->oil->id, 'qty' => 1]], null, [['method' => 'card', 'amount' => 45000]]);
            $this->fail('ref required');
        } catch (DomainException) {
        }

        $invoice = $this->sales->checkout($this->cashier, $session, [['type' => 'part', 'id' => $this->oil->id, 'qty' => 1]], null, [
            ['method' => 'cash', 'amount' => 20000],
            ['method' => 'card', 'amount' => 15000, 'ref' => 'POS-7781'],
            ['method' => 'fib', 'amount' => 10000, 'ref' => 'FIB-55'],
        ]);
        $this->assertSame('paid', $invoice->status);
        $this->assertCount(3, $invoice->payments);
    }

    public function test_services_tax_and_discount_permission(): void
    {
        SystemSetting::put('tax_rate', 10, 'sales');
        $wash = ServiceCatalog::create(['category' => 'wash', 'name' => 'شووشتن', 'standard_hours' => 0.5, 'base_price' => 20000, 'is_active' => true]);
        $session = $this->sales->openSession($this->cashier, 0);

        try {   // کاشێر مۆڵەتی داشکاندنی نییە
            $this->sales->checkout($this->cashier, $session, [['type' => 'service', 'id' => $wash->id, 'qty' => 1]], null, [], 5000);
            $this->fail('discount permission');
        } catch (AuthorizationException) {
        }

        $adminSession = $this->sales->openSession($this->admin, 0);
        $invoice = $this->sales->checkout($this->admin, $adminSession, [['type' => 'service', 'id' => $wash->id, 'qty' => 1]], null, [['method' => 'cash', 'amount' => 16500]], 5000);
        $this->assertEquals(1500, (float) $invoice->tax_amount);      // (20000 − 5000) × 10%
        $this->assertEquals(16500, (float) $invoice->grand_total);
    }

    public function test_collect_debt_later_and_void_restores_stock_and_cash(): void
    {
        $garage = Customer::factory()->create(['customer_type' => 'wholesale', 'credit_limit' => 1000000]);
        $session = $this->sales->openSession($this->cashier, 50000);
        $invoice = $this->sales->checkout($this->cashier, $session, [['type' => 'part', 'id' => $this->oil->id, 'qty' => 2]], $garage, [['method' => 'cash', 'amount' => 26000]]);
        $this->assertSame('partial', $invoice->status);                         // 76000 − 26000 = 50000 قەرز

        $this->sales->receivePayment($this->cashier, $invoice, 'cash', 50000);
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertEquals(126000, $this->sales->expectedCash($session));        // 50000 + 26000 + 50000

        try {   // کاشێر ناتوانێت هەڵیبوەشێنێتەوە
            $this->sales->void($this->cashier, $invoice->fresh(), 'هەڵە');
            $this->fail('void permission');
        } catch (AuthorizationException) {
        }

        $this->sales->void($this->admin, $invoice->fresh(), 'کڕیار پارچەکەی گەڕاندەوە');
        $fresh = $invoice->fresh();
        $this->assertSame('void', $fresh->status);
        $this->assertSame(20.0, $this->stock($this->oil));
        $this->assertEquals(0, $garage->balance());
    }

    public function test_close_session_z_report_requires_reason_for_difference(): void
    {
        $session = $this->sales->openSession($this->cashier, 20000);
        $this->sales->checkout($this->cashier, $session, [['type' => 'part', 'id' => $this->filter->id, 'qty' => 1]], null, [['method' => 'cash', 'amount' => 10000]]);

        try {
            $this->sales->closeSession($this->cashier, $session, 29000);
            $this->fail('reason required');
        } catch (DomainException) {
        }
        $closed = $this->sales->closeSession($this->cashier, $session->fresh(), 29000, 'هەزار دینار کەمە');
        $this->assertEquals(30000, (float) $closed->expected_cash);
        $this->assertEquals(-1000, (float) $closed->cash_difference);
        $this->assertNull($this->sales->currentSession($this->cashier));
    }

    public function test_workshop_invoice_from_work_order_bills_approved_lines_and_extra_parts(): void
    {
        $advisor = $this->staff('advisor', 'adv@t.test');
        $tech = $this->staff('technician', 'tech@t.test');
        $es = app(EstimateService::class);
        $e = $es->create($advisor, Vehicle::factory()->create());
        $es->saveLine($advisor, $e, ['description' => 'گۆڕینی ڕۆن', 'unit_price' => 30000, 'estimated_hours' => 0.5]);
        $es->saveLine($advisor, $e, ['description' => 'AC', 'unit_price' => 20000, 'estimated_hours' => 1]);
        $es->send($advisor, $e->fresh(), 'app');
        $lines = $e->fresh()->lines;
        $e = $es->decide($e->fresh(), [$lines[0]->id => 'approved', $lines[1]->id => 'declined']);

        $wos = app(WorkOrderService::class);
        $wo = $wos->createFromEstimate($advisor, $e);
        try {
            $this->sales->invoiceFromWorkOrder($advisor, $wo);
            $this->fail('qc first');
        } catch (DomainException) {
        }

        $job = $wo->jobCards->first();
        $wos->start($tech, $job);
        $wos->usePart($tech, $job->fresh(), $this->oil, 1);   // پارچەی زیادە
        $wos->finish($tech, $job->fresh());
        $wos->submitQc($advisor, $wo->fresh(), array_fill_keys(array_keys(QcCheck::CHECKLIST), true));

        $invoice = $this->sales->invoiceFromWorkOrder($advisor, $wo->fresh());
        $this->assertSame('workshop', $invoice->invoice_type);
        $this->assertEquals(75000, (float) $invoice->grand_total);   // 30000 + 45000 (ڕۆن)
        $this->assertCount(2, $invoice->lines);
        $this->assertSame(19.0, $this->stock($this->oil));            // دووجار کەم نەکراوەتەوە
        $this->assertSame(1, CustomerNotification::where('title', 'پسوولەی چاککردنەوە 🧾')->count());

        $this->expectException(DomainException::class);              // دووجار نابێت
        $this->sales->invoiceFromWorkOrder($advisor, $wo->fresh());
    }

    public function test_report_and_receivables_aging(): void
    {
        $garage = Customer::factory()->create(['customer_type' => 'wholesale', 'credit_limit' => 1000000]);
        $session = $this->sales->openSession($this->cashier, 0);
        $this->sales->checkout($this->cashier, $session, [['type' => 'part', 'id' => $this->oil->id, 'qty' => 1]], null, [['method' => 'cash', 'amount' => 45000]]);
        $this->travel(-40)->days();
        $this->sales->checkout($this->cashier, $session, [['type' => 'part', 'id' => $this->oil->id, 'qty' => 2]], $garage, []);
        $this->travelBack();
        $this->travelTo(Carbon::parse('2026-11-30 18:00:00'));

        $r = $this->sales->report(today()->startOfDay(), today()->endOfDay());
        $this->assertSame(1, $r['count']);
        $this->assertEquals(45000, $r['sales']);
        $this->assertEquals(15000, $r['profit']);
        $this->assertEquals(45000, $r['payments']['cash']['total']);

        $rec = $this->sales->receivables();
        $this->assertCount(1, $rec);
        $this->assertEquals(76000, $rec[0]['balance']);
        $this->assertEquals(76000, $rec[0]['buckets']['31_60']);
    }

    public function test_public_receipt_page_and_pages_render(): void
    {
        $session = $this->sales->openSession($this->cashier, 0);
        $invoice = $this->sales->checkout($this->cashier, $session, [['type' => 'part', 'id' => $this->filter->id, 'qty' => 1]], null, [['method' => 'cash', 'amount' => 10000]]);

        $this->get('/receipt/'.$invoice->public_token)->assertOk()->assertSee('INV-000001')->assertDontSee('30000');
        $this->get('/receipt/'.str_repeat('x', 40))->assertNotFound();

        $this->actingAs($this->cashier);
        $this->get(route('pos'))->assertOk();
        $this->get(route('sales.invoices'))->assertOk()->assertSee('INV-000001');
        $this->get(route('sales.invoices.show', $invoice))->assertOk();
        $this->get(route('sales.receivables'))->assertForbidden();

        $this->actingAs($this->admin);
        $this->get(route('sales.receivables'))->assertOk();
        $this->get(route('sales.reports'))->assertOk();
    }

    public function test_pos_screen_full_flow_scan_pay_change_and_close(): void
    {
        $this->actingAs($this->cashier);

        Livewire::test(Pos::class)
            ->assertSee('سندوق داخراوە')
            ->set('openingCash', '50000')->call('openSession')
            ->set('search', 'OIL-5W30')->call('scan')                       // 🔫 سکانی بارکۆد
            ->assertSet('search', '')
            ->call('add', 'part', $this->filter->id)
            ->call('inc', 'part-'.$this->oil->id, 1)                       // 2 × ڕۆن
            ->assertSee('100,000')
            ->call('openPay')
            ->call('tender', 100000)
            ->call('checkout')
            ->assertHasNoErrors()
            ->assertSet('cart', [])
            ->assertSee('INV-000001');

        $this->assertSame('paid', Invoice::first()->status);
        $this->assertSame(18.0, $this->stock($this->oil));

        Livewire::test(Pos::class)
            ->set('counted', '150000')->call('closeSession')
            ->assertRedirect(route('sales.reports', ['session' => 1]));
        $this->assertNull($this->sales->currentSession($this->cashier));
    }

    public function test_invoice_page_collects_debt(): void
    {
        $garage = Customer::factory()->create(['customer_type' => 'wholesale', 'credit_limit' => 500000]);
        $session = $this->sales->openSession($this->cashier, 0);
        $invoice = $this->sales->checkout($this->cashier, $session, [['type' => 'part', 'id' => $this->filter->id, 'qty' => 2]], $garage, []);

        $this->actingAs($this->cashier);
        Livewire::test(InvoiceShow::class, ['invoice' => $invoice])
            ->assertSet('amount', '20000')
            ->set('method', 'fastpay')->set('ref', 'FP-991')
            ->call('receive')
            ->assertHasNoErrors();

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('fastpay', $invoice->payments()->first()->payment_method);
    }

    public function test_customer_app_lists_own_invoices_without_costs(): void
    {
        $this->postJson('/api/v1/register', ['full_name' => 'Soran Ali', 'phone' => '07501234567', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'device_name' => 't'])->assertCreated();
        $user = User::where('phone', '07501234567')->firstOrFail();
        $user->customer->update(['credit_limit' => 500000]);

        $session = $this->sales->openSession($this->cashier, 0);
        $invoice = $this->sales->checkout($this->cashier, $session, [['type' => 'part', 'id' => $this->oil->id, 'qty' => 1]], $user->customer->fresh(), [['method' => 'cash', 'amount' => 15000]]);

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/invoices', ['Accept-Language' => 'en'])->assertOk()
            ->assertJsonPath('data.0.number', 'INV-000001')
            ->assertJsonPath('data.0.balance', 30000)
            ->assertJsonPath('data.0.status_label', 'Partially paid')
            ->assertJsonPath('data.0.receipt_url', route('receipt.show', $invoice->public_token))
            ->assertJsonPath('balance', 30000)
            ->assertJsonMissingPath('data.0.cost_total')
            ->assertDontSee('30000.00"cost');

        $this->postJson('/api/v1/register', ['full_name' => 'Other', 'phone' => '07509999999', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'device_name' => 't'])->assertCreated();
        Sanctum::actingAs(User::where('phone', '07509999999')->first());
        $this->getJson('/api/v1/invoices')->assertOk()->assertJsonCount(0, 'data');   // 🔒 هی کەسی تر نابینێت
    }
}
