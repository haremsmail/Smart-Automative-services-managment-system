<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\RepairRequest;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * 🌍 سێ زمان: کوردی (بنەڕەت) · العربية · English
 */
class LanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_kurdish_is_default_and_right_to_left(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('lang="ku"', false)
            ->assertSee('dir="rtl"', false)
            ->assertSee('چوونەژوورەوە');
    }

    public function test_switch_to_english_changes_text_and_direction(): void
    {
        $this->get('/login');
        $this->from('/login')->get('/lang/en')->assertRedirect('/login')->assertCookie('locale', 'en', false);

        $this->get('/login')->assertOk()
            ->assertSee('lang="en"', false)
            ->assertSee('dir="ltr"', false)
            ->assertSee('Sign in to the workshop management system')
            ->assertDontSee('چوونەژوورەوە بۆ سیستەمی بەڕێوەبردنی وۆرکشۆپ');
    }

    public function test_switch_to_arabic(): void
    {
        $this->get('/lang/ar');
        $this->get('/login')->assertOk()
            ->assertSee('lang="ar"', false)
            ->assertSee('dir="rtl"', false)
            ->assertSee('تسجيل الدخول إلى نظام إدارة الورشة');
    }

    /** 🧭 مینیوی سەرەوە: گرووپەکان، زمان، ئاگادارییەکان، و هەموو زمانەکان */
    public function test_top_menu_in_every_language(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::create(['name' => 'Admin', 'email' => 'a@t.test', 'password' => 'password123', 'status' => 'active']);
        $admin->forceFill(['role_id' => \App\Models\Role::where('name', 'admin')->value('id')])->save();
        $this->actingAs($admin);

        $expect = [
            'ku' => ['کڕیاران', 'وۆرکشۆپ', 'پشکنین و نرخ', 'بەڕێوەبردن', 'ئاگادارییەکان'],
            'ar' => ['العملاء', 'الورشة', 'الفحص والتسعير', 'الإدارة', 'الإشعارات'],
            'en' => ['Customers', 'Workshop', 'Inspection &amp; pricing', 'Administration', 'Notifications'],
        ];
        foreach ($expect as $lang => $words) {
            $this->get("/lang/{$lang}");
            $html = $this->get('/users')->assertOk()->getContent();
            foreach ($words as $w) {
                $this->assertStringContainsString($w, $html, "[$lang] missing: $w");
            }
            $this->assertStringContainsString(route('locale.switch', 'en'), $html);   // 🌐 زمان
            $this->assertStringContainsString(route('inspections.index'), $html);      // M4
            $this->assertStringContainsString(route('estimates.index'), $html);        // M5
        }
    }

    /** 🔒 وەستا تەنها ئەو بەشانە دەبینێت کە دەسەڵاتی هەیە */
    public function test_menu_hides_groups_without_permission(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $tech = User::create(['name' => 'Tech', 'email' => 't@t.test', 'password' => 'password123', 'status' => 'active']);
        $tech->forceFill(['role_id' => \App\Models\Role::where('name', 'technician')->value('id')])->save();
        $this->actingAs($tech);

        $html = $this->get(route('my-jobs'))->assertOk()->getContent();
        $this->assertStringContainsString(route('inspections.index'), $html);
        $this->assertStringNotContainsString(route('users.index'), $html);     // بەڕێوەبردن نییە
        $this->assertStringNotContainsString(route('estimates.index'), $html); // M5 نییە
    }

    public function test_unknown_language_is_rejected(): void
    {
        $this->get('/lang/fr')->assertNotFound();
    }

    public function test_public_booking_page_in_english(): void
    {
        Branch::create(['name' => 'سلێمانی', 'code' => 'SUL', 'is_active' => true]);
        $this->get('/lang/en');
        $this->get('/book')->assertOk()->assertSee('What do you need?')->assertSee('Choose one or more services');
    }

    public function test_mobile_api_answers_in_the_requested_language(): void
    {
        $this->seed(RolePermissionSeeder::class);
        Branch::create(['name' => 'سلێمانی', 'code' => 'SUL', 'is_active' => true, 'latitude' => 35.56, 'longitude' => 45.43]);
        $this->postJson('/api/v1/register', [
            'full_name' => 'Soran', 'phone' => '07501234567', 'password' => 'secret123',
            'password_confirmation' => 'secret123', 'device_name' => 'test',
        ])->assertCreated();
        $user = User::where('phone', '07501234567')->firstOrFail();
        $vehicle = Vehicle::factory()->for($user->customer)->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/repair-requests', ['vehicle_id' => $vehicle->id, 'issue_type' => 'battery', 'latitude' => 35.6, 'longitude' => 45.4])->assertCreated();
        $id = RepairRequest::firstOrFail()->id;

        $this->getJson("/api/v1/repair-requests/{$id}", ['Accept-Language' => 'en'])
            ->assertJsonPath('data.issue_label', 'Battery')
            ->assertJsonPath('data.status_label', 'Sent, awaiting reply');
        $this->getJson("/api/v1/repair-requests/{$id}", ['Accept-Language' => 'ar'])
            ->assertJsonPath('data.issue_label', 'البطارية');
        $this->getJson("/api/v1/repair-requests/{$id}", ['Accept-Language' => 'ku'])
            ->assertJsonPath('data.issue_label', 'باتری');
    }
}
