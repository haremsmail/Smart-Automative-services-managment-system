<?php

namespace Tests\Feature\Module9;

use App\Livewire\Procurement\OrderForm;
use App\Livewire\Procurement\Receive;
use App\Livewire\Procurement\SupplierPortal;
use App\Models\Branch;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\ProcurementService;
use Database\Seeders\RolePermissionSeeder;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * M9 🚚 کڕین و دابینکەران:
 * فەرمانی دەستی/خۆکار · لینکی دابینکەر · وەرگرتنی بار بە پشکنین · هەڵسەنگاندن · پارەدان
 */
class Module9ProcurementTest extends TestCase
{
    use RefreshDatabase;

    private User $keeper;

    private User $admin;

    private ProcurementService $proc;

    private InventoryService $inv;

    private Supplier $supplier;

    private Part $pads;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-11-30 09:00:00'));
        $branch = Branch::create(['name' => 'دهۆک', 'code' => 'DHK', 'is_active' => true]);
        $this->keeper = $this->staff('storekeeper', 'k@t.test', $branch);
        $this->admin = $this->staff('admin', 'a@t.test', $branch);
        $this->proc = app(ProcurementService::class);
        $this->inv = app(InventoryService::class);
        $this->supplier = Supplier::create(['name' => 'Dubai Auto Parts', 'phone' => '+971500000000', 'lead_time_days' => 5, 'is_active' => true]);
        $this->pads = Part::create(['sku' => 'PAD-01', 'name' => 'پاتی بریک', 'unit' => 'piece', 'cost_price' => 10000, 'selling_price' => 18000, 'min_stock_level' => 4, 'reorder_quantity' => 10, 'preferred_supplier_id' => $this->supplier->id]);
    }

    private function staff(string $role, string $email, Branch $branch): User
    {
        $u = User::create(['name' => $role, 'email' => $email, 'password' => 'password123', 'status' => 'active', 'branch_id' => $branch->id]);
        $u->forceFill(['role_id' => Role::where('name', $role)->value('id')])->save();

        return $u;
    }

    private function sentOrder(float $qty = 10, float $cost = 10000): PurchaseOrder
    {
        $po = $this->proc->createOrder($this->keeper, $this->supplier, [$this->pads->id => ['qty' => $qty, 'cost' => $cost]]);

        return $this->proc->send($this->keeper, $po);
    }

    public function test_manual_order_send_creates_supplier_link_and_whatsapp_text(): void
    {
        $po = $this->proc->createOrder($this->keeper, $this->supplier, [$this->pads->id => ['qty' => 10, 'cost' => 9500]], 'بە پەلە');
        $this->assertSame('PO-00001', $po->po_number);
        $this->assertEquals(95000, (float) $po->total_amount);

        $po = $this->proc->updateDraft($this->keeper, $po, [$this->pads->id => ['qty' => 12, 'cost' => 9500]]);
        $this->assertEquals(114000, (float) $po->total_amount);

        $po = $this->proc->send($this->keeper, $po);
        $this->assertSame('ordered', $po->status);
        $this->assertSame(40, strlen($po->public_token));
        $this->assertSame('2026-12-05', $po->expected_at->toDateString());
        $this->assertStringContainsString(route('po.public', $po->public_token), $this->proc->whatsappText($po));

        $this->expectException(DomainException::class);   // نێردراو ناگۆڕدرێت
        $this->proc->updateDraft($this->keeper, $po, [$this->pads->id => ['qty' => 1]]);
    }

    public function test_supplier_opens_public_link_and_confirms_delivery_date(): void
    {
        $po = $this->sentOrder();

        $this->get('/po/'.$po->public_token)->assertOk()->assertSee('PO-00001')->assertSee('پاتی بریک');
        $this->assertNotNull($po->fresh()->supplier_viewed_at);
        $this->get('/po/'.str_repeat('a', 40))->assertNotFound();

        Livewire::test(SupplierPortal::class, ['token' => $po->public_token])
            ->set('deliveryDate', '2026-12-03')
            ->set('note', 'سێشەممە دەگات')
            ->call('confirm')
            ->assertHasNoErrors();

        $fresh = $po->fresh();
        $this->assertNotNull($fresh->supplier_confirmed_at);
        $this->assertSame('2026-12-03', $fresh->expected_at->toDateString());
        $this->assertSame('سێشەممە دەگات', $fresh->supplier_note);
    }

    public function test_goods_receiving_accepts_rejects_and_updates_average_cost(): void
    {
        $this->inv->receive($this->keeper, $this->pads, $this->inv->defaultWarehouse($this->keeper->branch_id), 10, 10000);
        $po = $this->sentOrder(10, 10000);
        $line = $po->lines->first();

        try {   // ڕەتکراوە بێ هۆکار
            $this->proc->receive($this->keeper, $po, [$line->id => ['received' => 6, 'rejected' => 1]]);
            $this->fail('reason required');
        } catch (DomainException) {
        }

        // 6 گەیشت، 1 شکاو، بە نرخی 13000 (گرانتر)
        $grn = $this->proc->receive($this->keeper, $po->fresh(), [$line->id => ['received' => 6, 'rejected' => 1, 'reason' => 'damaged', 'cost' => 13000]], 'SUP-INV-77', 4);

        $this->assertSame('GRN-00001', $grn->grn_number);
        $this->assertEquals(65000, (float) $grn->total_value);                   // 5 × 13000
        $this->assertSame('partial', $po->fresh()->status);
        $this->assertEquals(5, (float) $line->fresh()->received_quantity);       // تەنها قبووڵکراو
        $this->assertSame(15.0, $this->inv->stock($this->pads, $this->inv->defaultWarehouse($this->keeper->branch_id)));
        $this->assertEquals(11000, (float) $this->pads->fresh()->cost_price);    // (10×10000 + 5×13000) ÷ 15

        $this->proc->receive($this->keeper, $po->fresh(), [$line->id => ['received' => 5]]);
        $this->assertSame('received', $po->fresh()->status);

        $this->expectException(DomainException::class);                          // زیاتر لە داواکراو
        $this->proc->receive($this->keeper, $po->fresh(), [$line->id => ['received' => 1]]);
    }

    public function test_scorecard_grades_supplier_from_real_deliveries(): void
    {
        $po = $this->sentOrder(10);
        $this->travel(3)->days();                                                 // لە کاتی خۆیدا
        $this->proc->receive($this->keeper, $po, [$po->lines[0]->id => ['received' => 10, 'rejected' => 2, 'reason' => 'counterfeit']], null, 3);

        $po2 = $this->sentOrder(10);
        $this->travel(9)->days();                                                 // دواکەوت (5 ڕۆژ بەڵێن)
        $this->proc->receive($this->keeper, $po2, [$po2->lines[0]->id => ['received' => 10]], null, 5);

        $card = $this->proc->scorecard($this->supplier->fresh());
        $this->assertSame(2, $card['receipts']);
        $this->assertEquals(50, $card['on_time']);
        $this->assertEquals(90.0, $card['quality']);          // 18 ÷ 20
        $this->assertEquals(4.0, $card['rating']);
        $this->assertEquals(2, $card['rejected_qty']);
        $this->assertEquals(6, $card['lead_days']);           // (3 + 9) ÷ 2
        $this->assertNotNull($card['grade']);
        $this->assertEquals(180000, $card['spend']);           // 18 × 10000
        $this->assertEquals(180000, $card['balance']);
    }

    public function test_auto_reorder_creates_drafts_once_and_counts_on_order(): void
    {
        $this->assertCount(1, $this->inv->reorderSuggestions());          // 0 لە کۆگا < 4

        $pos = $this->proc->autoReorder();                                 // سیستەم (Scheduler)
        $this->assertCount(1, $pos);
        $this->assertTrue($pos[0]->is_auto);
        $this->assertEquals(10, (float) $pos[0]->lines[0]->ordered_quantity);

        // 🚚 ئێستا لە ڕێگادایە ← پێشنیار نامێنێت و دووجار داوا ناکرێت
        $this->assertCount(0, $this->inv->reorderSuggestions());
        $this->assertCount(0, $this->proc->autoReorder());

        SystemSetting::put('procurement.auto_reorder', '1', 'procurement');
        $this->artisan('procurement:auto-reorder')->assertSuccessful();
        $this->assertSame(1, PurchaseOrder::count());
    }

    public function test_supplier_payments_reduce_balance_and_need_permission(): void
    {
        $po = $this->sentOrder(10);
        $this->proc->receive($this->keeper, $po, [$po->lines[0]->id => ['received' => 10]]);

        try {
            $this->proc->paySupplier($this->keeper, $this->supplier, 50000, 'cash');
            $this->fail('permission');
        } catch (AuthorizationException) {
        }
        try {
            $this->proc->paySupplier($this->admin, $this->supplier, 150000, 'cash');
            $this->fail('more than owed');
        } catch (DomainException) {
        }

        $this->proc->paySupplier($this->admin, $this->supplier, 60000, 'transfer', 'TRX-1');
        $this->assertEquals(40000, $this->supplier->fresh()->balance());
    }

    public function test_cancel_and_price_comparison(): void
    {
        $cheap = Supplier::create(['name' => 'کۆمپانیای هەولێر', 'phone' => '0750', 'lead_time_days' => 2, 'is_active' => true]);
        $po1 = $this->sentOrder(5, 10000);
        $this->proc->receive($this->keeper, $po1, [$po1->lines[0]->id => ['received' => 5]]);
        $po2 = $this->proc->send($this->keeper, $this->proc->createOrder($this->keeper, $cheap, [$this->pads->id => ['qty' => 5, 'cost' => 8500]]));
        $this->proc->receive($this->keeper, $po2, [$po2->lines[0]->id => ['received' => 5]]);

        $cmp = $this->proc->priceComparison($this->pads);
        $this->assertSame('کۆمپانیای هەولێر', $cmp[0]['supplier']->name);
        $this->assertEquals(8500, $cmp[0]['last_cost']);

        $po3 = $this->sentOrder(3);
        $this->proc->cancel($this->keeper, $po3, 'نرخی گران');
        $this->assertSame('cancelled', $po3->fresh()->status);
        $this->assertSame(0, StockMovement::where('reference_id', $po3->id)->count());
    }

    public function test_pages_render(): void
    {
        $po = $this->sentOrder();
        $this->actingAs($this->keeper);
        $this->get(route('procurement.dashboard'))->assertOk();
        $this->get(route('procurement.orders.create'))->assertOk();
        $this->get(route('procurement.orders.receive', $po))->assertOk()->assertSee('PO-00001');
        $this->get(route('procurement.suppliers.show', $this->supplier))->assertOk()->assertSee('Dubai Auto Parts');
        $this->get(route('inventory.purchase-orders'))->assertOk();
    }

    public function test_order_form_and_receive_screens(): void
    {
        $this->actingAs($this->keeper);

        Livewire::test(OrderForm::class)
            ->set('supplierId', $this->supplier->id)
            ->call('addLowStock')                                         // پاتی بریک کەمە
            ->assertSet('lines.'.$this->pads->id.'.qty', '10')
            ->set('lines.'.$this->pads->id.'.cost', '9000')
            ->call('save', true)
            ->assertRedirect(route('inventory.purchase-orders', ['open' => 1]));

        $po = PurchaseOrder::first();
        $this->assertSame('ordered', $po->status);
        $line = $po->lines->first();

        Livewire::test(Receive::class, ['purchaseOrder' => $po])
            ->set('lines.'.$line->id.'.received', '10')
            ->set('lines.'.$line->id.'.rejected', '2')
            ->set('lines.'.$line->id.'.reason', 'wrong_part')
            ->call('rate', 4)
            ->set('supplierInvoiceNo', 'DXB-1001')
            ->call('submit')
            ->assertRedirect();

        $grn = $po->receipts()->first();
        $this->assertSame('DXB-1001', $grn->supplier_invoice_no);
        $this->assertSame('پارچەی هەڵە', $grn->lines->first()->reject_reason);
        $this->assertEquals(8, (float) $line->fresh()->received_quantity);
        $this->assertSame('partial', $po->fresh()->status);
    }
}
