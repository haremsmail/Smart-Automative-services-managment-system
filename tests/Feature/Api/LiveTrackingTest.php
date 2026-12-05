<?php

namespace Tests\Feature\Api;

use App\Livewire\RepairRequests\MyJobs;
use App\Livewire\RepairRequests\Show as RepairRequestShow;
use App\Models\Branch;
use App\Models\RepairRequest;
use App\Models\Role;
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
 * 📡 شوێنی ڕاستەوخۆی وەستا:
 * وەستا لە پەڕەی «کاری من» شوێنی دەنێرێت ← کڕیار لە ئەپەکەدا دەیبینێت.
 */
class LiveTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $tech;
    private User $otherTech;
    private User $customer;
    private RepairRequest $request;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-11-16 07:00:00'));

        $branch = Branch::create(['name' => 'سلێمانی', 'code' => 'SUL', 'is_active' => true, 'latitude' => 35.5617, 'longitude' => 45.4329]);
        $shift = Shift::create(['name' => 'تەواو', 'start_time' => '06:00', 'end_time' => '22:00', 'color' => 'emerald']);

        $this->tech = $this->user('technician', 'ئاری کەریم', $branch);
        $this->otherTech = $this->user('technician', 'هێمن', $branch, 'hemn@t.test');
        TechnicianSkill::create(['user_id' => $this->tech->id, 'skill' => 'electrical', 'level' => 5]);
        foreach (range(0, 6) as $wd) {
            TechnicianSchedule::create(['user_id' => $this->tech->id, 'weekday' => $wd, 'shift_id' => $shift->id]);
        }

        // کڕیار لە ئەپەوە داواکاری دەنێرێت
        $this->postJson('/api/v1/register', [
            'full_name' => 'سۆران', 'phone' => '07501112233', 'password' => 'secret123',
            'password_confirmation' => 'secret123', 'device_name' => 'test',
        ])->assertCreated();
        $this->customer = User::where('phone', '07501112233')->firstOrFail();
        $vehicle = Vehicle::factory()->for($this->customer->customer)->create();
        Sanctum::actingAs($this->customer);
        $this->postJson('/api/v1/repair-requests', ['vehicle_id' => $vehicle->id, 'issue_type' => 'battery', 'latitude' => 35.60, 'longitude' => 45.40])
            ->assertCreated();
        $this->request = RepairRequest::firstOrFail();
    }

    private function user(string $role, string $name, Branch $branch, ?string $email = null): User
    {
        $u = User::create(['name' => $name, 'email' => $email ?? "{$role}@t.test", 'phone' => '07700000000', 'password' => 'password123', 'status' => 'active', 'branch_id' => $branch->id]);
        $u->forceFill(['role_id' => Role::where('name', $role)->value('id')])->save();

        return $u;
    }

    private function dispatchTech(): void
    {
        $this->actingAs($this->user('advisor', 'ڕاوێژکار', $this->tech->branch));
        Livewire::test(RepairRequestShow::class, ['repairRequest' => $this->request])->call('dispatchTechnician', 'auto');
        $this->assertSame('dispatched', $this->request->fresh()->status);
    }

    public function test_customer_sees_technician_moving_live(): void
    {
        // پێش ناردن: هیچ شوێنێک نییە
        Sanctum::actingAs($this->customer);
        $this->getJson("/api/v1/repair-requests/{$this->request->id}")->assertJsonPath('data.technician_location', null);

        $this->dispatchTech();

        // 🧰 وەستا پەڕەی «کاری من» دەکاتەوە و شوێنی دەنێرێت
        $this->actingAs($this->tech);
        $this->get(route('my-jobs'))->assertOk()->assertSee('RR-00001')->assertSee('سۆران');
        Livewire::test(MyJobs::class)->call('shareLocation', $this->request->id, 35.5617, 45.4329);

        // 📱 کڕیار شوێن و دووری وەستا دەبینێت
        Sanctum::actingAs($this->customer);
        $loc = $this->getJson("/api/v1/repair-requests/{$this->request->id}")->assertOk()->json('data.technician_location');
        $this->assertEqualsWithDelta(35.5617, $loc['latitude'], 0.0001);
        $this->assertEqualsWithDelta(45.4329, $loc['longitude'], 0.0001);
        $this->assertGreaterThan(3, $loc['distance_km']);
        $this->assertNotNull($loc['updated_at']);

        // وەستا نزیک دەبێتەوە ← دووری کەم دەبێتەوە
        $this->actingAs($this->tech);
        Livewire::test(MyJobs::class)->call('shareLocation', $this->request->id, 35.599, 45.401);
        Sanctum::actingAs($this->customer);
        $this->assertLessThan(0.5, $this->getJson("/api/v1/repair-requests/{$this->request->id}")->json('data.technician_location.distance_km'));

        // وەستا خۆی «گەیشتم» دادەگرێت (بێ مۆڵەتی manage)
        $this->actingAs($this->tech);
        Livewire::test(MyJobs::class)->call('arrived', $this->request->id);
        $this->assertSame('arrived', $this->request->fresh()->status);
    }

    public function test_location_hidden_after_request_is_closed(): void
    {
        $this->dispatchTech();
        $this->actingAs($this->tech);
        Livewire::test(MyJobs::class)->call('shareLocation', $this->request->id, 35.59, 45.41)->call('arrived', $this->request->id);

        $this->request->fresh()->forceFill(['status' => 'resolved'])->save();

        // 🔒 پاش تەواوبوون، کڕیار چیتر شوێنی وەستا نابینێت
        Sanctum::actingAs($this->customer);
        $this->getJson("/api/v1/repair-requests/{$this->request->id}")->assertJsonPath('data.technician_location', null);

        // و وەستاش ناتوانێت شوێن بنێرێت
        $this->actingAs($this->tech);
        Livewire::test(MyJobs::class)->call('shareLocation', $this->request->id, 1.0, 1.0);
        $this->assertNotEquals(1.0, $this->request->fresh()->technician_latitude);
    }

    public function test_other_technician_cannot_send_location_or_mark_arrived(): void
    {
        $this->dispatchTech();

        $this->actingAs($this->otherTech);
        Livewire::test(MyJobs::class)
            ->assertDontSee('RR-00001')                       // کاری ئەو نییە
            ->call('shareLocation', $this->request->id, 1.0, 1.0)
            ->call('arrived', $this->request->id);

        $fresh = $this->request->fresh();
        $this->assertNull($fresh->technician_latitude);
        $this->assertSame('dispatched', $fresh->status);
    }

    public function test_invalid_gps_is_rejected(): void
    {
        $this->dispatchTech();
        $this->actingAs($this->tech);
        Livewire::test(MyJobs::class)->call('shareLocation', $this->request->id, 999.0, 45.0);

        $this->assertNull($this->request->fresh()->technician_latitude);
    }

    public function test_admin_sees_technician_distance(): void
    {
        $this->dispatchTech();
        $this->actingAs($this->tech);
        Livewire::test(MyJobs::class)->call('shareLocation', $this->request->id, 35.5617, 45.4329);

        $this->actingAs($this->user('admin', 'ئەدمین', $this->tech->branch));
        $this->get(route('repair-requests.show', $this->request->id))->assertOk()->assertSee('دوورە لە کڕیار')->assertSee('ئاری کەریم');
    }
}
