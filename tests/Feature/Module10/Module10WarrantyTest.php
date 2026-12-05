<?php

namespace Tests\Feature\Module10;

use App\Livewire\Warranty\Index as WarrantyIndex;
use App\Models\CustomerNotification;
use App\Models\Part;
use App\Models\ServiceCatalog;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Services\FinanceService;
use App\Services\SalesService;
use App\Services\WarrantyService;
use Database\Seeders\RolePermissionSeeder;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\BuildsWorkshopJobs;
use Tests\TestCase;

/**
 * M10 🛡️ گەرەنتی و دەستەبەرکردن:
 * گەرەنتی خۆکار لە پسوولە · بەسەرچوون بە ڕێکەوت/کیلۆمەتر · داواکاری ناوخۆیی · داواکاری کۆمپانیای دایک
 */
class Module10WarrantyTest extends TestCase
{
    use BuildsWorkshopJobs, RefreshDatabase;

    private User $advisor;

    private User $tech;

    private WarrantyService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-04 10:00:00'));
        $this->makeBranch();
        $this->advisor = $this->staff('advisor', 'adv@t.test');
        $this->tech = $this->staff('technician', 'tech@t.test');
        $this->svc = app(WarrantyService::class);
    }

    private function brakeJob(Vehicle $vehicle): array
    {
        $service = ServiceCatalog::create(['name' => 'گۆڕینی پادی بریک', 'category' => 'Brakes', 'standard_hours' => 1, 'base_price' => 40000, 'warranty_months' => 6, 'warranty_km' => 10000]);

        return $this->finishedJob($this->advisor, $this->tech, $vehicle, [
            ['گۆڕینی پادی بریک', 40000, ['service_id' => $service->id]],
            ['شتنی ئۆتۆمبێل', 5000],                      // گەرەنتی نییە
        ], true, 50000);
    }

    public function test_workshop_invoice_creates_warranty_only_for_lines_with_a_warranty_period(): void
    {
        [, $invoice] = $this->brakeJob($vehicle = Vehicle::factory()->create(['current_mileage' => 50000]));

        $this->assertSame(1, Warranty::count());
        $w = Warranty::first();
        $this->assertSame('WAR-000001', $w->warranty_number);
        $this->assertSame($vehicle->id, $w->vehicle_id);
        $this->assertSame('2027-06-04', $w->end_date->toDateString());
        $this->assertSame(60000, $w->endMileage());   // 50000 + 10000
        $this->assertTrue($w->isValid());

        // پسوولە هەڵبوەشێتەوە ← گەرەنتیش
        $admin = $this->staff('admin', 'admin@t.test');
        app(SalesService::class)->void($admin, $invoice, 'هەڵە بوو');
        $this->assertSame('void', $w->fresh()->status);
    }

    public function test_warranty_expires_by_date_or_by_mileage_whichever_comes_first(): void
    {
        $this->brakeJob(Vehicle::factory()->create(['current_mileage' => 50000]));
        $w = Warranty::first();

        $this->assertTrue($w->isValid(59000));
        $this->assertFalse($w->isValid(61000));     // کیلۆمەتر تێپەڕی

        $this->travel(7)->months();
        $this->assertFalse($w->fresh()->isValid(51000)); // ڕێکەوت تێپەڕی
    }

    public function test_internal_claim_is_decided_and_customer_is_notified(): void
    {
        $this->brakeJob(Vehicle::factory()->create(['current_mileage' => 50000]));
        $w = Warranty::first();

        $claim = $this->svc->openInternalClaim($this->advisor, $w, 'دەنگی بریک دێت', 53000);
        $this->assertSame('CLM-000001', $claim->claim_number);
        $this->assertSame(53000, (int) $w->vehicle->fresh()->current_mileage);

        // دوو داواکاری کراوە بۆ هەمان گەرەنتی نابێت
        try {
            $this->svc->openInternalClaim($this->advisor, $w, 'دووبارە', 53000);
            $this->fail('one open claim');
        } catch (DomainException) {
        }

        $this->svc->decideInternal($this->advisor, $claim, true, 15000, 'پادەکان گۆڕدران');
        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertEquals(15000, (float) $claim->fresh()->cost_amount);
        $this->assertSame(1, CustomerNotification::where('type', 'warranty')->where('ref_id', $claim->id)->count());
        $this->assertSame(15000.0, $this->svc->stats()['internal_cost']);
    }

    public function test_claim_is_refused_when_warranty_no_longer_covers_the_car(): void
    {
        $this->brakeJob(Vehicle::factory()->create(['current_mileage' => 50000]));

        $this->expectException(DomainException::class);
        $this->svc->openInternalClaim($this->advisor, Warranty::first(), 'دەنگی بریک', 75000);   // 75000 > 60000
    }

    public function test_manufacturer_claim_full_flow_counts_as_income_in_profit_and_loss(): void
    {
        $supplier = Supplier::create(['name' => 'Toyota Iraq', 'phone' => '07500000001']);
        $part = Part::create(['sku' => 'ALT-1', 'name' => 'دینەمۆ', 'unit' => 'piece', 'cost_price' => 100000, 'selling_price' => 150000]);
        $claim = $this->svc->openManufacturerClaim($this->advisor, $supplier->id, 'دینەمۆ لە مانگی یەکەمدا سووتا', 100000, null, $part->id);

        try {
            $this->svc->decideManufacturer($this->advisor, $claim, true, 90000);
            $this->fail('submit first');
        } catch (DomainException) {
        }
        $this->svc->submit($this->advisor, $claim);
        try {
            $this->svc->decideManufacturer($this->advisor, $claim->fresh(), true, 120000);   // زیاتر لە داواکراو
            $this->fail('more than claimed');
        } catch (DomainException) {
        }
        $this->svc->decideManufacturer($this->advisor, $claim->fresh(), true, 90000);
        $this->assertSame(90000.0, $this->svc->stats()['awaiting_money']);
        $this->svc->markPaid($this->advisor, $claim->fresh());

        $this->assertSame('paid', $claim->fresh()->status);
        $pl = app(FinanceService::class)->profitAndLoss(today(), now()->endOfDay());
        $this->assertSame(90000.0, $pl['warranty_income']);
        $this->assertSame(90000.0, $pl['net']);
    }

    public function test_cashier_can_view_but_not_manage_warranties(): void
    {
        $cashier = $this->staff('cashier', 'cash@t.test');
        $vehicle = Vehicle::factory()->create();

        $this->expectException(AuthorizationException::class);
        $this->svc->createManual($cashier, $vehicle, 'گێڕبۆکس', 12);
    }

    public function test_warranty_page_lookup_and_manual_warranty(): void
    {
        $vehicle = Vehicle::factory()->create(['plate_number' => '22 A 55555', 'current_mileage' => 80000]);

        Livewire::actingAs($this->advisor)->test(WarrantyIndex::class)
            ->set('q', '55555')->assertSee('22 A 55555')
            ->call('startManual', $vehicle->id)
            ->set('manual.description', 'گۆڕینی گێڕبۆکس')->set('manual.months', 12)->set('manual.km', 20000)
            ->call('saveManual')->assertHasNoErrors()
            ->assertSee('گۆڕینی گێڕبۆکس');

        $w = Warranty::first();
        $this->assertSame('manual', $w->source);
        $this->assertSame(100000, $w->endMileage());

        $this->actingAs($this->staff('storekeeper', 'store@t.test'))->get('/warranties')->assertOk();
        $this->actingAs($this->staff('customer', 'cust@t.test'))->get('/warranties')->assertForbidden();
    }
}
