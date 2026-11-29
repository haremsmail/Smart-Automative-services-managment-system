<?php

namespace Tests\Feature;

use App\Livewire\Estimates\Show as EstimateShow;
use App\Models\Branch;
use App\Models\Estimate;
use App\Models\Role;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\EstimateService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/** 🛡️ پشکنینی پاراستن: سەرپەڕەکان، Token، دەستکاریکردنی ID، دەسەڵات */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_on_web_and_api(): void
    {
        foreach (['/login', '/api/v1/branches'] as $url) {
            $this->get($url)
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeaderMissing('X-Powered-By');
        }
    }

    public function test_app_tokens_expire_after_30_days(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $token = $this->postJson('/api/v1/register', [
            'full_name' => 'سۆران', 'phone' => '07501234567', 'password' => 'secret123',
            'password_confirmation' => 'secret123', 'device_name' => 'test',
        ])->assertCreated()->json('token');

        $this->withToken($token)->getJson('/api/v1/me')->assertOk();

        $this->travel(31)->days();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_hidden_ids_cannot_be_changed_from_the_browser(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $branch = Branch::create(['name' => 'SUL', 'code' => 'SUL', 'is_active' => true]);
        $advisor = User::create(['name' => 'adv', 'email' => 'adv@t.test', 'password' => 'password123', 'status' => 'active', 'branch_id' => $branch->id]);
        $advisor->forceFill(['role_id' => Role::where('name', 'advisor')->value('id')])->save();
        $this->actingAs($advisor);

        $mine = app(EstimateService::class)->create($advisor, Vehicle::factory()->create());
        $other = app(EstimateService::class)->create($advisor, Vehicle::factory()->create());

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(EstimateShow::class, ['estimate' => $mine])->set('estimateId', $other->id);
    }

    public function test_customer_cannot_read_another_customers_estimate(): void
    {
        $this->seed(RolePermissionSeeder::class);
        foreach (['07501111111', '07502222222'] as $phone) {
            $this->postJson('/api/v1/register', ['full_name' => 'Aras Ali', 'phone' => $phone, 'password' => 'secret123', 'password_confirmation' => 'secret123', 'device_name' => 't'])->assertCreated();
        }
        [$a, $b] = [User::where('phone', '07501111111')->first(), User::where('phone', '07502222222')->first()];
        $estimate = Estimate::create(['estimate_number' => 'EST-X', 'customer_id' => $a->customer->id, 'vehicle_id' => Vehicle::factory()->for($a->customer)->create()->id, 'status' => 'sent']);

        Sanctum::actingAs($b);
        $this->getJson("/api/v1/estimates/{$estimate->id}")->assertNotFound();
        $this->postJson("/api/v1/estimates/{$estimate->id}/decide", ['decisions' => [1 => 'approved']])->assertNotFound();
    }

    public function test_login_is_rate_limited_after_5_wrong_passwords(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/login', ['phone' => '07500000000', 'password' => 'wrong-pass', 'device_name' => 't']);
        }
        $this->postJson('/api/v1/login', ['phone' => '07500000000', 'password' => 'wrong-pass', 'device_name' => 't'])->assertStatus(429);
    }
}
