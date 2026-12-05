<?php

namespace Tests\Feature\Module7;

use App\Models\Branch;
use App\Models\Part;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\PartOcrService;
use Database\Seeders\RolePermissionSeeder;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * M7 📦 کۆگای زیرەک و بەڕێوەبردنی پارچەکان:
 * Bin Locations · OCR · Predictive Reordering · فەرمانی کڕین
 */
class Module7InventoryTest extends TestCase
{
    use RefreshDatabase;

    private User $keeper;
    private InventoryService $inv;
    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-11-29 09:00:00'));
        $branch = Branch::create(['name' => 'سلێمانی', 'code' => 'SUL', 'is_active' => true]);
        $this->keeper = User::create(['name' => 'کۆگادار', 'email' => 'k@t.test', 'password' => 'password123', 'status' => 'active', 'branch_id' => $branch->id]);
        $this->keeper->forceFill(['role_id' => Role::where('name', 'storekeeper')->value('id')])->save();
        $this->inv = app(InventoryService::class);
        $this->supplier = Supplier::create(['name' => 'کۆمپانیای پارچەی هەولێر', 'phone' => '07501112233', 'lead_time_days' => 5, 'is_active' => true]);
    }

    private function part(string $sku, array $extra = []): Part
    {
        return Part::create($extra + ['sku' => $sku, 'name' => "پارچە $sku", 'unit' => 'piece', 'cost_price' => 10000, 'selling_price' => 15000, 'min_stock_level' => 2, 'reorder_quantity' => 10, 'preferred_supplier_id' => $this->supplier->id]);
    }

    public function test_receive_issue_adjust_and_history(): void
    {
        $part = $this->part('OF-01');
        $w = $this->inv->defaultWarehouse();

        $this->inv->receive($this->keeper, $part, $w, 10, 9000);
        $this->inv->issue($this->keeper, $part, $w, 3, 'JobCard', 1);
        $this->inv->adjust($this->keeper, $part, $w, 6, 'ژماردنی مانگانە: یەکێک شکاوە');

        $this->assertSame(6.0, $this->inv->stock($part, $w));
        $this->assertSame(['adjust', 'out', 'in'], $part->stockMovements()->pluck('movement_type')->all());
        $this->assertEquals([-1, -3, 10], $part->stockMovements()->pluck('quantity')->map(fn ($q) => (float) $q)->all());

        $this->expectException(DomainException::class);
        $this->inv->issue($this->keeper, $part, $w, 100);
    }

    public function test_bin_location_format(): void
    {
        $part = $this->part('BP-01');
        $w = $this->inv->defaultWarehouse();

        $this->inv->setBin($this->keeper, $part, $w, 'a-03-2');
        $this->assertSame('A-03-2', $part->stockLevels()->value('bin_location'));

        $this->expectException(DomainException::class);
        $this->inv->setBin($this->keeper, $part, $w, 'shelf 3');
    }

    public function test_predictive_reordering_from_real_usage(): void
    {
        $w = $this->inv->defaultWarehouse();
        $fast = $this->part('FAST');   // ڕۆژانە ٢ دانە
        $slow = $this->part('SLOW');   // زۆر کەم بەکاردێت
        $this->inv->receive($this->keeper, $fast, $w, 200);
        $this->inv->receive($this->keeper, $slow, $w, 50);

        // ٩٠ ڕۆژ: FAST ← ١٨٠ دانە بەکارهات (٢/ڕۆژ)
        $this->travelTo(now()->subDays(80));
        $this->inv->issue($this->keeper, $fast, $w, 180);
        $this->inv->issue($this->keeper, $slow, $w, 1);
        $this->travelBack();
        $this->travelTo(Carbon::parse('2026-11-29 09:00:00'));

        $this->assertSame(2.0, $this->inv->dailyUsage($fast));
        $suggestions = $this->inv->reorderSuggestions();

        // FAST: ماوە ٢٠، خاڵی داواکردن = ٢ × (٥ + ٧) = ٢٤ ← داوا بکە
        $s = $suggestions->firstWhere('part.sku', 'FAST');
        $this->assertNotNull($s);
        $this->assertSame(24.0, (float) $s['reorder_point']);
        $this->assertSame(10, $s['days_left']);
        $this->assertSame(64.0, (float) $s['suggested_qty']);          // ٢×٣٠ + ٢٤ − ٢٠
        $this->assertNull($suggestions->firstWhere('part.sku', 'SLOW')); // ٤٩ ماوە ← پێویست نییە

        // 🛒 فەرمانی کڕین ← 📥 وەرگرتن (بەشێک، ئینجا هەمووی)
        $po = $this->inv->createPurchaseOrders($this->keeper, [$fast->id => $s['suggested_qty']])->first();
        $this->assertSame('PO-00001', $po->po_number);
        $this->assertSame('draft', $po->status);
        $this->assertEquals(640000, (float) $po->total_amount);

        $this->inv->markOrdered($this->keeper, $po);
        $line = $po->lines()->first();
        $this->inv->receivePurchaseOrder($this->keeper, $po->fresh(), [$line->id => 40]);
        $this->assertSame('partial', $po->fresh()->status);
        $this->inv->receivePurchaseOrder($this->keeper, $po->fresh(), [$line->id => 24]);
        $this->assertSame('received', $po->fresh()->status);
        $this->assertSame(84.0, $this->inv->stock($fast, $w));
    }

    public function test_low_stock_scope_and_stock_value(): void
    {
        $w = $this->inv->defaultWarehouse();
        $low = $this->part('LOW', ['min_stock_level' => 5]);
        $ok = $this->part('OK', ['min_stock_level' => 1]);
        $this->inv->receive($this->keeper, $low, $w, 2);
        $this->inv->receive($this->keeper, $ok, $w, 8);

        $this->assertSame(['LOW'], Part::lowStock()->pluck('sku')->all());
        $this->assertEquals(100000, $this->inv->stockValue()); // (2 + 8) × 10,000
    }

    public function test_ocr_matches_existing_part_by_any_number(): void
    {
        $part = $this->part('04465-33480', ['oem_number' => 'TOY-0446533480', 'barcode' => '4987654321098']);
        $ocr = app(PartOcrService::class);

        $this->assertSame($part->id, $ocr->match(['part_number' => '04465 33480'])?->id);       // بۆشایی جیاوازە
        $this->assertSame($part->id, $ocr->match(['oem_number' => 'toy0446533480'])?->id);      // پیتی بچووک
        $this->assertSame($part->id, $ocr->match(['barcode' => '4987654321098'])?->id);
        $this->assertNull($ocr->match(['part_number' => 'XX']));

        config(['services.anthropic.key' => null]);
        $this->assertFalse($ocr->read(UploadedFile::fake()->image('box.jpg'))['ok']);
    }

    public function test_permissions(): void
    {
        $tech = User::create(['name' => 't', 'email' => 't@t.test', 'password' => 'password123', 'status' => 'active']);
        $tech->forceFill(['role_id' => Role::where('name', 'technician')->value('id')])->save();

        $this->expectException(AuthorizationException::class);
        $this->inv->receive($tech, $this->part('X'), $this->inv->defaultWarehouse(), 5);
    }

    public function test_pages_render(): void
    {
        $part = $this->part('OF-01');
        $this->inv->receive($this->keeper, $part, $this->inv->defaultWarehouse(), 1);
        $this->actingAs($this->keeper);

        $this->get(route('inventory.parts'))->assertOk()->assertSee('OF-01');
        $this->get(route('inventory.parts.show', $part))->assertOk()->assertSee('پارچە OF-01');
        $this->get(route('inventory.bins'))->assertOk();
        $this->get(route('inventory.reorder'))->assertOk()->assertSee('OF-01');
        $this->get(route('inventory.purchase-orders'))->assertOk();
        $this->get(route('inventory.suppliers'))->assertOk()->assertSee('کۆمپانیای پارچەی هەولێر');
    }

    public function test_supplier_phone_can_be_edited(): void
    {
        $this->actingAs($this->keeper);

        \Livewire\Livewire::test(\App\Livewire\Inventory\Suppliers::class)
            ->call('edit', $this->supplier->id)
            ->assertSet('form.phone', '07501112233')
            ->set('form.phone', '07709998877')
            ->set('form.lead_time_days', 2)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('editingId', null);

        $this->assertSame('07709998877', $this->supplier->fresh()->phone);
        $this->assertSame(2, $this->supplier->fresh()->lead_time_days);
    }
}
