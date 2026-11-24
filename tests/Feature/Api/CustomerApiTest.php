<?php

namespace Tests\Feature\Api;

use App\Livewire\RepairRequests\Show as RepairRequestShow;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\RepairRequest;
use App\Models\Role;
use App\Models\ServiceBay;
use App\Models\ServiceCatalog;
use App\Models\Shift;
use App\Models\TechnicianSchedule;
use App\Models\TechnicianSkill;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 📱 API ی ئەپی کڕیار. کات: دووشەممە 2026-11-16 07:00.
 * لقی سلێمانی (35.56, 45.43) و لقی هەولێر (36.19, 44.01).
 */
class CustomerApiTest extends TestCase
{
    use RefreshDatabase;

    private Branch $sulaymaniyah;
    private Branch $erbil;
    private ServiceCatalog $oil;
    private User $tech;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-11-16 07:00:00'));

        $this->sulaymaniyah = Branch::create(['name' => 'سلێمانی', 'code' => 'SUL', 'is_active' => true, 'latitude' => 35.5617, 'longitude' => 45.4329]);
        $this->erbil = Branch::create(['name' => 'هەولێر', 'code' => 'EBL', 'is_active' => true, 'latitude' => 36.1911, 'longitude' => 44.0092]);

        ServiceBay::create(['branch_id' => $this->sulaymaniyah->id, 'name' => 'لیفتی ١', 'bay_type' => 'general', 'status' => 'available']);
        $this->oil = ServiceCatalog::create(['category' => 'خولی', 'skill' => 'maintenance', 'required_bay_type' => 'general', 'name' => 'گۆڕینی ڕۆن', 'standard_hours' => 0.5, 'base_price' => 25000]);

        // وەستایەک لە سلێمانی، شەفتی تەواو (06:00–22:00) هەموو ڕۆژێک
        $shift = Shift::create(['name' => 'تەواو', 'start_time' => '06:00', 'end_time' => '22:00', 'color' => 'emerald']);
        $this->tech = User::create(['name' => 'کاروان', 'email' => 'karwan@t.test', 'phone' => '07701234567', 'password' => 'password123', 'status' => 'active', 'branch_id' => $this->sulaymaniyah->id]);
        $this->tech->forceFill(['role_id' => Role::where('name', 'technician')->value('id')])->save();
        TechnicianSkill::create(['user_id' => $this->tech->id, 'skill' => 'electrical', 'level' => 5]);
        foreach (range(0, 6) as $wd) {
            TechnicianSchedule::create(['user_id' => $this->tech->id, 'weekday' => $wd, 'shift_id' => $shift->id]);
        }
    }

    private function register(array $overrides = []): array
    {
        return $this->postJson('/api/v1/register', $overrides + [
            'full_name' => 'ئاراس محەمەد',
            'phone' => '+964 750 111 2233',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'device_name' => 'test',
        ])->assertCreated()->json();
    }

    private function customerUser(): User
    {
        $this->register();

        return User::where('phone', '07501112233')->firstOrFail();
    }

    private function staff(string $role): User
    {
        $u = User::create(['name' => $role, 'email' => "{$role}@t.test", 'password' => 'password123', 'status' => 'active', 'branch_id' => $this->sulaymaniyah->id]);
        $u->forceFill(['role_id' => Role::where('name', $role)->value('id')])->save();

        return $u;
    }

    // ================================================================ 🔐 تۆمارکردن و چوونەژوورەوە

    public function test_customer_registers_and_gets_token(): void
    {
        $json = $this->register();

        $this->assertNotEmpty($json['token']);
        $this->assertSame('07501112233', $json['customer']['phone']); // یەکسانکراو
        $user = User::where('phone', '07501112233')->firstOrFail();
        $this->assertTrue($user->isCustomer());
        $this->assertNull($user->email);
        $this->assertSame($user->id, Customer::firstOrFail()->user_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.app_registered']);
    }

    public function test_existing_garage_customer_must_prove_ownership_with_plate(): void
    {
        $customer = Customer::factory()->create(['phone' => '07501112233']);
        Vehicle::factory()->for($customer)->create(['plate_number' => '22 أ 45871']);

        // بەبێ تابلۆ ← ڕەتدەکرێتەوە (پاراستن: کەسێکی تر نەتوانێت مێژووی ئەم کڕیارە ببینێت)
        $this->postJson('/api/v1/register', [
            'full_name' => 'هاوڕێ', 'phone' => '0750 111 2233', 'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertStatus(422)->assertJsonValidationErrors('plate_number');

        // بە تابلۆی دروست ← بە کڕیارە کۆنەکەوە دەبەسترێتەوە
        $this->register(['plate_number' => '22أ45871']);

        $this->assertSame(1, Customer::count());
        $this->assertNotNull($customer->fresh()->user_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.app_linked']);
    }

    public function test_cannot_register_same_phone_twice(): void
    {
        $this->register();

        $this->postJson('/api/v1/register', [
            'full_name' => 'هاوڕێ', 'phone' => '07501112233', 'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertStatus(422)->assertJsonValidationErrors('phone');
    }

    public function test_login_and_logout(): void
    {
        $this->register();

        $this->postJson('/api/v1/login', ['phone' => '0750 111 2233', 'password' => 'wrong'])->assertStatus(422);

        $token = $this->postJson('/api/v1/login', ['phone' => '0750 111 2233', 'password' => 'secret123'])->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.full_name', 'ئاراس محەمەد');
        $this->withToken($token)->postJson('/api/v1/logout')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 1); // تەنها Token ی تۆمارکردن ماوە
    }

    public function test_guest_and_staff_cannot_use_customer_api(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();

        Sanctum::actingAs($this->staff('admin'));
        $this->getJson('/api/v1/me')->assertForbidden();
    }

    public function test_inactive_customer_is_blocked(): void
    {
        $user = $this->customerUser();
        $user->update(['status' => 'inactive']);

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/me')->assertForbidden();
    }

    // ================================================================ 👤 پرۆفایل و 📍 شوێن

    public function test_profile_and_location_update(): void
    {
        Sanctum::actingAs($this->customerUser());

        $this->putJson('/api/v1/me', ['full_name' => 'ئاراس م.', 'address' => 'سلێمانی، سالم'])
            ->assertOk()->assertJsonPath('data.address', 'سلێمانی، سالم');

        $this->putJson('/api/v1/me/location', ['latitude' => 35.56, 'longitude' => 45.43])
            ->assertOk()->assertJsonPath('data.location.latitude', 35.56);

        $this->putJson('/api/v1/me/location', ['latitude' => 200, 'longitude' => 45])->assertStatus(422);
    }

    // ================================================================ 🚗 ئۆتۆمبێلەکانم

    public function test_customer_manages_only_own_vehicles(): void
    {
        Sanctum::actingAs($this->customerUser());
        $other = Vehicle::factory()->create();

        $id = $this->postJson('/api/v1/vehicles', ['plate_number' => '22 ب 100', 'make' => 'Toyota', 'model' => 'Camry', 'vin' => 'jtmhv05j604123456', 'current_mileage' => 50000])
            ->assertCreated()->assertJsonPath('data.vin', 'JTMHV05J604123456')->json('data.id');

        $this->getJson('/api/v1/vehicles')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/vehicles/{$other->id}")->assertNotFound();   // 🛡️ هی خەڵکی تر
        $this->putJson("/api/v1/vehicles/{$id}", ['current_mileage' => 40000])->assertStatus(422); // کیلۆمەتر کەم نابێتەوە
        $this->putJson("/api/v1/vehicles/{$id}", ['current_mileage' => 51000])->assertOk()->assertJsonPath('data.current_mileage', 51000);
    }

    // ================================================================ 📅 نۆرە

    public function test_customer_sees_slots_and_books_appointment(): void
    {
        $user = $this->customerUser();
        Sanctum::actingAs($user);
        $vehicle = Vehicle::factory()->for($user->customer)->create();

        $slots = $this->getJson("/api/v1/slots?branch_id={$this->sulaymaniyah->id}&date=2026-11-16&service_ids[]={$this->oil->id}")
            ->assertOk()->json('data');
        $this->assertContains('09:00', array_column($slots, 'time'));

        $id = $this->postJson('/api/v1/appointments', [
            'vehicle_id' => $vehicle->id, 'branch_id' => $this->sulaymaniyah->id,
            'service_ids' => [$this->oil->id], 'scheduled_at' => '2026-11-16 09:00',
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');

        $this->assertSame('app', Appointment::findOrFail($id)->source);

        // ئۆتۆمبێلی خەڵکی تر ← 404
        $this->postJson('/api/v1/appointments', [
            'vehicle_id' => Vehicle::factory()->create()->id, 'branch_id' => $this->sulaymaniyah->id,
            'service_ids' => [$this->oil->id], 'scheduled_at' => '2026-11-16 10:00',
        ])->assertNotFound();

        $this->postJson("/api/v1/appointments/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    }

    // ================================================================ 🚨 داواکاری چاککردنەوە

    public function test_repair_request_full_flow(): void
    {
        $user = $this->customerUser();
        $vehicle = Vehicle::factory()->for($user->customer)->create();
        Sanctum::actingAs($user);

        // کڕیار لە نزیک سلێمانی تێکچووە
        $json = $this->postJson('/api/v1/repair-requests', [
            'vehicle_id' => $vehicle->id, 'issue_type' => 'battery', 'description' => 'باتری مردووە',
            'latitude' => 35.60, 'longitude' => 45.40, 'location_note' => 'نزیک پردی سەرچنار',
        ])->assertCreated()->json('data');

        $this->assertSame('RR-00001', $json['reference']);
        $this->assertSame('pending', $json['status']);
        $this->assertSame('سلێمانی', $json['branch']['name']);   // نزیکترین لق، نەک هەولێر
        $this->assertLessThan(10, $json['distance_km']);
        $this->assertNull($json['technician']);                 // هێشتا نێردراو نییە

        // هەمان ئۆتۆمبێل دوو داواکاری کراوە نابێت
        $this->postJson('/api/v1/repair-requests', ['vehicle_id' => $vehicle->id, 'issue_type' => 'other', 'latitude' => 35.6, 'longitude' => 45.4])
            ->assertStatus(422);

        // 🖥️ ڕاوێژکار لە ماڵپەڕ: وەرگرتن ← 🤖 ناردنی باشترین وەستا ← گەیشت ← چاککرا
        $this->actingAs($this->staff('advisor'));
        $request = RepairRequest::firstOrFail();
        Livewire::test(RepairRequestShow::class, ['repairRequest' => $request])
            ->call('accept')
            ->call('dispatchTechnician', 'auto');

        $this->assertSame($this->tech->id, $request->fresh()->technician_id);

        // 📱 کڕیار ناو و تەلەفۆنی وەستا دەبینێت
        Sanctum::actingAs($user);
        $this->getJson("/api/v1/repair-requests/{$request->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'dispatched')
            ->assertJsonPath('data.technician.name', 'کاروان')
            ->assertJsonPath('data.can_cancel', false);

        $this->actingAs($this->staff('admin'));
        Livewire::test(RepairRequestShow::class, ['repairRequest' => $request])
            ->call('arrived')
            ->set('notes', 'باتری گۆڕدرا')
            ->call('close', 'resolved');

        $this->assertSame('resolved', $request->fresh()->status);

        // لە مێژووی ئۆتۆمبێلەکەدا دەردەکەوێت
        Sanctum::actingAs($user);
        $types = array_column($this->getJson("/api/v1/vehicles/{$vehicle->id}/history")->assertOk()->json('data'), 'type');
        $this->assertContains('repair_request', $types);
    }

    public function test_customer_cancels_pending_repair_request(): void
    {
        $user = $this->customerUser();
        Sanctum::actingAs($user);
        $vehicle = Vehicle::factory()->for($user->customer)->create();

        $id = $this->postJson('/api/v1/repair-requests', ['vehicle_id' => $vehicle->id, 'issue_type' => 'flat_tire', 'latitude' => 36.2, 'longitude' => 44.0])
            ->assertCreated()->assertJsonPath('data.branch.name', 'هەولێر')->json('data.id');

        $this->postJson("/api/v1/repair-requests/{$id}/cancel", ['reason' => 'خۆم چاکم کرد'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled');
    }

    public function test_staff_repair_request_pages_and_permissions(): void
    {
        $user = $this->customerUser();
        Sanctum::actingAs($user);
        $vehicle = Vehicle::factory()->for($user->customer)->create();
        $id = $this->postJson('/api/v1/repair-requests', ['vehicle_id' => $vehicle->id, 'issue_type' => 'battery', 'latitude' => 35.6, 'longitude' => 45.4])->json('data.id');

        $this->actingAs($this->staff('advisor'));
        $this->get(route('repair-requests.index'))->assertOk()->assertSee('RR-00001');
        $this->get(route('repair-requests.show', $id))->assertOk()->assertSee('کاروان');

        $this->actingAs($this->staff('cashier'));
        $this->get(route('repair-requests.index'))->assertForbidden();
    }

    public function test_public_catalog_endpoints(): void
    {
        $this->getJson('/api/v1/branches')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/services')->assertOk()->assertJsonPath('data.0.name', 'گۆڕینی ڕۆن');
        $this->getJson('/api/v1/issue-types')->assertOk()->assertJsonFragment(['key' => 'battery']);
    }
}
