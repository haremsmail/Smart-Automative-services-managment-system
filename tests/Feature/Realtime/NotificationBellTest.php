<?php

namespace Tests\Feature\Realtime;

use App\Livewire\NotificationBell;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\RepairRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** 🔔 زەنگ خۆی نوێ دەبێتەوە (بێ Refresh)، و تەنها ئاگاداری بەشی مۆڵەتدار پیشان دەدات */
class NotificationBellTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role, string $email): User
    {
        $u = User::create(['name' => $role, 'email' => $email, 'password' => 'password123', 'status' => 'active', 'branch_id' => Branch::first()->id]);
        $u->forceFill(['role_id' => Role::where('name', $role)->value('id')])->save();

        return $u;
    }

    private function newRequest(): void
    {
        $vehicle = Vehicle::factory()->for(Customer::factory())->create();
        RepairRequest::create(['customer_id' => $vehicle->customer_id, 'vehicle_id' => $vehicle->id, 'issue_type' => 'battery', 'description' => 'باتری', 'latitude' => 36.19, 'longitude' => 44.01, 'status' => 'pending']);
    }

    public function test_bell_updates_on_poll_and_shows_toast_for_new_items(): void
    {
        $this->seed(RolePermissionSeeder::class);
        Branch::create(['name' => 'هەولێر', 'code' => 'EBL', 'is_active' => true]);
        $admin = $this->staff('admin', 'a@t.test');

        $bell = Livewire::actingAs($admin)->test(NotificationBell::class)->assertDontSee('داواکاری چاککردنەوەی نوێ');

        $this->newRequest();                         // لە ئەپی کڕیارەوە دێت
        $bell->call('refresh')                       // ⏱️ wire:poll
            ->assertSee('داواکاری چاککردنەوەی نوێ')
            ->assertDispatched('flash');

        $bell->call('refresh')->assertNotDispatched('flash');   // هەمان شت دووجار ئاگادار ناکرێتەوە
    }

    public function test_bell_never_shows_alerts_without_permission(): void
    {
        $this->seed(RolePermissionSeeder::class);
        Branch::create(['name' => 'هەولێر', 'code' => 'EBL', 'is_active' => true]);
        $keeper = $this->staff('storekeeper', 'k@t.test');
        $this->newRequest();

        Livewire::actingAs($keeper)->test(NotificationBell::class)
            ->call('refresh')
            ->assertDontSee('داواکاری چاککردنەوەی نوێ')
            ->assertNotDispatched('flash');
    }
}
