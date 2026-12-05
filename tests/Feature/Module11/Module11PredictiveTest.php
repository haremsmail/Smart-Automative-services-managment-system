<?php

namespace Tests\Feature\Module11;

use App\Livewire\Iot\Equipment as EquipmentPage;
use App\Livewire\Iot\Predictive;
use App\Models\CustomerNotification;
use App\Models\Equipment;
use App\Models\Expense;
use App\Models\MaintenanceReminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleDiagnostic;
use App\Services\MaintenanceService;
use Database\Seeders\RolePermissionSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Support\BuildsWorkshopJobs;
use Tests\TestCase;

/**
 * M11 📡 چاککردنەوەی پێشبینیکراو و ئامێرەکان:
 * کۆدی OBD-II (دەستی + IoT API) · ئاگادارکردنەوەی کڕیار · بیرخستنەوەی پێشوەختە · ئامێرەکانی وۆرکشۆپ
 */
class Module11PredictiveTest extends TestCase
{
    use BuildsWorkshopJobs, RefreshDatabase;

    private User $advisor;

    private User $tech;

    private MaintenanceService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-06-01 10:00:00'));
        $this->makeBranch();
        $this->advisor = $this->staff('advisor', 'adv@t.test');
        $this->tech = $this->staff('technician', 'tech@t.test');
        $this->svc = app(MaintenanceService::class);
    }

    public function test_urgent_code_notifies_customer_once_and_duplicates_are_merged(): void
    {
        $vehicle = Vehicle::factory()->create(['current_mileage' => 40000]);

        $d = $this->svc->recordCode($vehicle, 'p0300', 'manual', 41000, null, $this->tech);
        $this->assertSame('P0300', $d->dtc_code);
        $this->assertSame('high', $d->severity);
        $this->assertNotNull($d->notified_at);
        $this->assertSame(41000, (int) $vehicle->fresh()->current_mileage);

        $this->svc->recordCode($vehicle, 'P0300', 'obd');               // هەمان کۆد دووبارە نابێت
        $this->svc->recordCode($vehicle, 'P0442', 'obd');               // کەم ← ئاگادارکردنەوە نییە
        $this->assertSame(2, VehicleDiagnostic::count());
        $this->assertSame(1, CustomerNotification::where('type', 'diagnostic')->count());

        $this->expectException(DomainException::class);
        $this->svc->recordCode($vehicle, 'HELLO');
    }

    public function test_iot_device_sends_codes_with_a_valid_key_only(): void
    {
        $vehicle = Vehicle::factory()->create(['vin' => '1HGCM82633A004352', 'current_mileage' => 80000]);
        $admin = $this->staff('admin', 'admin@t.test');
        $key = $this->svc->generateDeviceKey($admin);
        $body = ['vin' => '1HGCM82633A004352', 'mileage' => 90500, 'codes' => ['P0217', 'P0171'], 'device' => 'OBD-7'];

        $this->postJson('/api/v1/iot/diagnostics', $body)->assertUnauthorized();
        $this->postJson('/api/v1/iot/diagnostics', $body, ['X-Device-Key' => 'wrong'])->assertUnauthorized();
        $this->postJson('/api/v1/iot/diagnostics', $body, ['X-Device-Key' => $key])
            ->assertCreated()->assertJsonPath('data.recorded', 2)->assertJsonPath('data.urgent', 1);

        $this->assertSame(90500, (int) $vehicle->fresh()->current_mileage);
        $this->assertSame('obd', VehicleDiagnostic::where('dtc_code', 'P0217')->value('source'));
        $this->postJson('/api/v1/iot/diagnostics', ['vin' => 'XXXXXXXXXXXXXXXXX', 'codes' => []], ['X-Device-Key' => $key])->assertNotFound();

        // تەکنیسیەن ناتوانێت کلیل دروست بکات
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $this->svc->generateDeviceKey($this->tech);
    }

    public function test_oil_change_history_predicts_next_service_and_sends_reminder(): void
    {
        $vehicle = Vehicle::factory()->create(['current_mileage' => 30000]);
        $this->finishedJob($this->advisor, $this->tech, $vehicle, [['گۆڕینی زەیتی ماتۆڕ', 30000]], false, 30000);

        $this->assertSame(1, $this->svc->generateReminders());
        $r = MaintenanceReminder::first();
        $this->assertSame('oil', $r->rule_key);
        $this->assertSame('2026-12-01', $r->due_date->toDateString());   // ٦ مانگ دواتر
        $this->assertSame(35000, $r->due_mileage);                          // + 5000 کم
        $this->assertSame(0, $this->svc->generateReminders());              // دووبارە دروست نابێت

        $this->assertSame(0, $this->svc->sendDueReminders());               // هێشتا زووە

        // کڕیار زۆر دەڕوات ← کیلۆمەتر گەیشت پێش ڕێکەوت
        $vehicle->update(['current_mileage' => 35200]);
        $this->assertSame(1, $this->svc->sendDueReminders());
        $this->assertSame('sent', $r->fresh()->status);
        $this->assertSame(1, CustomerNotification::where('type', 'reminder')->count());
    }

    public function test_daily_km_moves_due_date_earlier(): void
    {
        $vehicle = Vehicle::factory()->create(['current_mileage' => 20000]);
        $this->finishedJob($this->advisor, $this->tech, $vehicle, [['پشکنینی گشتی', 10000]], false, 20000);
        $this->travel(30)->days();
        $vehicle->update(['current_mileage' => 23000]);  // 100 کم لە ڕۆژێکدا
        $this->finishedJob($this->advisor, $this->tech, $vehicle->fresh(), [['Oil change', 30000]], false, 23000);

        $this->assertEqualsWithDelta(100.0, $this->svc->dailyKm($vehicle->fresh()), 0.1);
        $this->svc->generateReminders();
        $r = MaintenanceReminder::where('rule_key', 'oil')->first();
        // 5000 کم ÷ 100 = 50 ڕۆژ (زووترە لە ٦ مانگ)
        $this->assertSame(now()->addDays(50)->toDateString(), $r->due_date->toDateString());
        $this->assertFalse(MaintenanceService::matches('brake pads replacement', ['ac']));   // «ac» وشەی تەواوە
    }

    public function test_equipment_service_log_moves_next_due_and_records_expense(): void
    {
        $eq = $this->svc->saveEquipment($this->tech, ['name' => 'لیفتی ١', 'equipment_type' => 'lift', 'service_interval_days' => 90]);
        $this->assertSame('2026-08-30', $eq->next_service_due->toDateString());

        $this->travel(100)->days();
        $this->assertTrue($eq->fresh()->isOverdue());
        $this->assertSame(1, Equipment::needsService()->count());

        $this->svc->logMaintenance($this->tech, $eq->fresh(), 'calibration', 'کالیبریشنی هایدرۆلیک', today()->toDateString(), 75000, 'کۆمپانیای ئاسۆ');
        $eq->refresh();
        $this->assertSame(today()->addDays(90)->toDateString(), $eq->next_service_due->toDateString());
        $this->assertFalse($eq->isOverdue());
        $this->assertEquals(75000, (float) Expense::where('category', 'equipment')->value('amount'));
    }

    public function test_pages_and_customer_app_care_endpoint(): void
    {
        $vehicle = Vehicle::factory()->create(['plate_number' => '22 B 777']);
        Livewire::actingAs($this->tech)->test(Predictive::class)
            ->set('scan.plate', '22 B 777')->set('scan.codes', 'P0420, X1')->call('record')->assertHasErrors('scan.codes')
            ->set('scan.codes', 'P0420 P0130')->call('record')->assertHasNoErrors()
            ->assertSee('P0420')->assertSee('P0130');
        $this->assertSame(2, VehicleDiagnostic::count());

        Livewire::actingAs($this->tech)->test(EquipmentPage::class)
            ->call('create')->set('form.name', 'تەرازووی تایە')->set('form.equipment_type', 'balancer')
            ->call('save')->assertHasNoErrors()->assertSee('تەرازووی تایە');

        $this->actingAs($this->staff('cashier', 'c@t.test'))->get('/predictive')->assertForbidden();

        // 📱 ئەپی کڕیار
        $owner = $vehicle->customer;
        $user = User::create(['name' => $owner->full_name, 'phone' => '07501239999', 'password' => 'secret123', 'status' => 'active']);
        $user->forceFill(['role_id' => \App\Models\Role::where('name', 'customer')->value('id')])->save();
        $owner->update(['user_id' => $user->id]);
        Sanctum::actingAs($user->fresh());
        $this->getJson("/api/v1/vehicles/{$vehicle->id}/care")->assertOk()->assertJsonCount(2, 'data.codes');
        $other = Vehicle::factory()->create();
        $this->getJson("/api/v1/vehicles/{$other->id}/care")->assertNotFound();
    }
}
