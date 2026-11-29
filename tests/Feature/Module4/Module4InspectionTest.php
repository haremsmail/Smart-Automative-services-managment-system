<?php

namespace Tests\Feature\Module4;

use App\Livewire\Inspections\Index as InspectionsIndex;
use App\Livewire\Inspections\Show as InspectionShow;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Inspection;
use App\Models\InspectionMedia;
use App\Models\Role;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AiDamageAnalyzer;
use App\Services\InspectionService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * M4 🔍 پشکنینی دیجیتاڵی و ژیریی دەستکرد:
 * Checklist (🟢🟡🔴) · وێنە/ڤیدیۆ · 🤖 AI · ڕاپۆرتی تەندروستی بۆ کڕیار
 */
class Module4InspectionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');

        $this->branch = Branch::create(['name' => 'سلێمانی', 'code' => 'SUL', 'is_active' => true]);
        $customer = Customer::factory()->create(['full_name' => 'سۆران', 'phone' => '07501234567']);
        $this->vehicle = Vehicle::factory()->for($customer)->create(['plate_number' => '22 A 12345']);
    }

    private function staff(string $role, string $email): User
    {
        $u = User::create(['name' => $role, 'email' => $email, 'password' => 'password123', 'status' => 'active', 'branch_id' => $this->branch->id]);
        $u->forceFill(['role_id' => Role::where('name', $role)->value('id')])->save();

        return $u;
    }

    /** هەموو خاڵەکان 🟢 جگە لە دووان */
    private function inspect(User $tech): Inspection
    {
        $service = app(InspectionService::class);
        $inspection = $service->start($tech, $this->vehicle, 85000);
        foreach ($inspection->items as $i => $item) {
            $service->setCondition($tech, $item, match ($i) { 0 => 'poor', 1 => 'fair', default => 'good' }, $i === 0 ? 'ڕۆن زۆر کەمە' : null);
        }

        return $inspection->fresh();
    }

    public function test_technician_starts_inspection_from_default_22_point_checklist(): void
    {
        $tech = $this->staff('technician', 'tech@t.test');
        $this->actingAs($tech);

        Livewire::test(InspectionsIndex::class)
            ->set('plate', '22 A')
            ->call('pickVehicle', $this->vehicle->id)
            ->call('start')
            ->assertRedirect();

        $inspection = Inspection::firstOrFail();
        $this->assertSame('INS-00001', $inspection->reference);
        $this->assertSame(22, $inspection->items()->count());
        $this->assertSame(22, $inspection->items()->where('condition', 'pending')->count());
        $this->assertSame($this->vehicle->customer_id, $inspection->customer_id);

        $this->get(route('inspections.show', $inspection))->assertOk()->assertSee('ڕۆنی بزوێنەر');
    }

    public function test_tablet_checklist_colors_and_health_score(): void
    {
        $tech = $this->staff('technician', 'tech@t.test');
        $this->actingAs($tech);
        $inspection = app(InspectionService::class)->start($tech, $this->vehicle);
        $items = $inspection->items;

        // ناتوانرێت تەواو بکرێت تا هەموو خاڵەکان نەپشکنرێن
        Livewire::test(InspectionShow::class, ['inspection' => $inspection])
            ->call('setCondition', $items[0]->id, 'poor')
            ->call('complete')
            ->assertDispatched('flash', type: 'error');
        $this->assertSame('in_progress', $inspection->fresh()->status);

        $component = Livewire::test(InspectionShow::class, ['inspection' => $inspection]);
        foreach ($items->skip(1) as $i => $item) {
            $component->call('setCondition', $item->id, $i === 1 ? 'fair' : 'good');
        }
        $component->set('summary', 'ڕۆن بگۆڕە')->call('complete');

        $fresh = $inspection->fresh();
        $this->assertSame('completed', $fresh->status);
        // (1×10 + 1×60 + 20×100) / 22 = 94
        $this->assertSame(94, $fresh->health_score);
        $this->assertSame(['pending' => 0, 'good' => 20, 'fair' => 1, 'poor' => 1], $fresh->counts());

        // پاش تەواوبوون ناگۆڕدرێت
        $this->expectException(\DomainException::class);
        app(InspectionService::class)->setCondition($tech, $items[2], 'poor');
    }

    public function test_photo_and_video_upload_and_ai_without_key(): void
    {
        config(['services.anthropic.key' => null]);
        $tech = $this->staff('technician', 'tech@t.test');
        $this->actingAs($tech);
        $inspection = app(InspectionService::class)->start($tech, $this->vehicle);
        $item = $inspection->items->first();

        Livewire::test(InspectionShow::class, ['inspection' => $inspection])
            ->set("uploads.{$item->id}", UploadedFile::fake()->image('dent.jpg', 800, 600))
            ->set("uploads.{$item->id}", UploadedFile::fake()->create('walkaround.mp4', 2048, 'video/mp4'))
            ->assertHasNoErrors();

        $media = InspectionMedia::orderBy('id')->get();
        $this->assertSame(['photo', 'video'], $media->pluck('media_type')->all());
        Storage::disk('local')->assertExists($media[0]->file_path);

        // 📸 ستاف دەتوانێت ببینێت
        $this->get(route('inspections.media', $media[0]))->assertOk();

        // 🤖 بەبێ کلیل ← سیستەم بەبێ AI کار دەکات
        $this->assertFalse(app(AiDamageAnalyzer::class)->isConfigured());
        Livewire::test(InspectionShow::class, ['inspection' => $inspection])->call('analyze', $media[0]->id);
        $this->assertSame('not_configured', $media[0]->fresh()->ai_status);

        // ڤیدیۆ بە AI ناپشکنرێت
        app(AiDamageAnalyzer::class)->analyze($media[1]);
        $this->assertSame('skipped', $media[1]->fresh()->ai_status);

        // فایلی نەگونجاو ڕەتدەکرێتەوە
        Livewire::test(InspectionShow::class, ['inspection' => $inspection])
            ->set("uploads.{$item->id}", UploadedFile::fake()->create('virus.exe', 10))
            ->assertHasErrors("uploads.{$item->id}");
    }

    public function test_health_report_sent_to_customer_with_private_link(): void
    {
        $tech = $this->staff('technician', 'tech@t.test');
        $advisor = $this->staff('advisor', 'adv@t.test');
        $inspection = $this->inspect($tech);
        app(InspectionService::class)->complete($tech, $inspection, 'ڕۆن پێویستە');

        // وەستا ناتوانێت بینێرێت (inspections.send تەنها بۆ ڕاوێژکار)
        $this->actingAs($tech);
        Livewire::test(InspectionShow::class, ['inspection' => $inspection])->call('send')->assertDispatched('flash', type: 'error');
        $this->assertNull($inspection->fresh()->public_token);

        $this->actingAs($advisor);
        Livewire::test(InspectionShow::class, ['inspection' => $inspection])->call('send')->assertSet('reportUrl', fn ($url) => str_contains($url, '/r/'));

        $fresh = $inspection->fresh();
        $this->assertSame('sent', $fresh->status);
        $this->assertSame(1, CustomerNotification::where('customer_id', $this->vehicle->customer_id)->count());

        // 📄 کڕیار بەبێ چوونەژوورەوە دەیبینێت
        auth()->logout();
        $this->get(route('report.show', $fresh->public_token))
            ->assertOk()->assertSee('22 A 12345')->assertSee('ڕۆن زۆر کەمە')->assertSee('نمرەی تەندروستی');
        $this->assertNotNull($fresh->fresh()->viewed_at);

        // 🔒 لینکی هەڵە ← 404
        $this->get('/r/'.str_repeat('x', 40))->assertNotFound();
    }

    /** 📤 دوو ڕێگای ناردن: 📱 ئەپ و 💬 WhatsApp */
    public function test_report_sent_to_app_or_whatsapp_and_shows_as_new_in_app(): void
    {
        $tech = $this->staff('technician', 'tech@t.test');
        $advisor = $this->staff('advisor', 'adv@t.test');
        $inspection = $this->inspect($tech);
        app(InspectionService::class)->complete($tech, $inspection);

        // کڕیار ئەپی نییە ← ئاگاداری بۆ ڕاوێژکار
        $this->actingAs($advisor);
        Livewire::test(InspectionShow::class, ['inspection' => $inspection])->assertSee('هێشتا ئەپی دانەبەزاندووە');

        // 💬 WhatsApp: نامەی ئامادە بە ژمارەی نێودەوڵەتی
        Livewire::test(InspectionShow::class, ['inspection' => $inspection])
            ->call('send', 'whatsapp')
            ->assertDispatched('open-link', fn ($name, $p) => str_starts_with($p['url'], 'https://wa.me/9647501234567?text=') && str_contains(urldecode($p['url']), '/r/'));
        $this->assertSame('queued', CustomerNotification::where('channel', 'whatsapp')->value('status'));

        // 📱 کڕیار ئەپەکە دادەبەزێنێت و بە هەمان ژمارە تۆمار دەبێت ← هەمان کڕیار
        auth()->logout();
        $this->postJson('/api/v1/register', [
            'full_name' => 'سۆران', 'phone' => '07501234567', 'password' => 'secret123', 'password_confirmation' => 'secret123',
            'device_name' => 'test', 'plate_number' => '22 A 12345',
        ])->assertCreated();
        $customerUser = User::where('phone', '07501234567')->firstOrFail();
        $this->assertSame($this->vehicle->customer_id, $customerUser->customer->id);

        // 📱 ناردن بۆ ئەپ ← لە ئەپدا «نوێ»
        $this->actingAs($advisor);
        Livewire::test(InspectionShow::class, ['inspection' => $inspection])->assertSee('ئەپی AutoMasterی هەیە')->call('send', 'app');
        \Laravel\Sanctum\Sanctum::actingAs($customerUser);
        $this->getJson('/api/v1/inspections')->assertOk()->assertJsonPath('data.0.is_new', true);

        // کڕیار دەیکاتەوە ← چیتر نوێ نییە
        $this->getJson("/api/v1/inspections/{$inspection->id}")->assertOk();
        $this->getJson('/api/v1/inspections')->assertJsonPath('data.0.is_new', false);
    }

    /** 🐞 وێنەی خاڵێکی 🟢 ـیش دەبێت بگاتە کڕیار (پێشتر شاردرابووەوە) */
    public function test_photo_on_good_item_reaches_customer(): void
    {
        $tech = $this->staff('technician', 'tech@t.test');
        $advisor = $this->staff('advisor', 'adv@t.test');
        $s = app(InspectionService::class);
        $inspection = $this->inspect($tech);
        $good = $inspection->items->firstWhere('condition', 'good');
        $media = $s->addMedia($tech, $good, UploadedFile::fake()->image('filter.jpg'));
        $s->complete($tech, $inspection);
        $s->send($advisor, $inspection->fresh());
        $token = $inspection->fresh()->public_token;

        // 📄 لینکی ڕاپۆرت
        auth()->logout();
        $this->get(route('report.show', $token))->assertOk()
            ->assertSee('📸 وێنە و ڤیدیۆکانی تر')
            ->assertSee(route('report.media', [$token, $media]), false);
        $this->get(route('report.media', [$token, $media]))->assertOk();

        // 📱 ئەپ: وێنەکە لە API دا هەیە
        \Laravel\Sanctum\Sanctum::actingAs($this->customerAppUser());
        $items = collect($this->getJson("/api/v1/inspections/{$inspection->id}")->assertOk()->json('data.items'));
        $this->assertNotEmpty($items->firstWhere('name', $good->name)['media']);
    }

    private function customerAppUser(): User
    {
        $this->postJson('/api/v1/register', [
            'full_name' => 'سۆران', 'phone' => '07501234567', 'password' => 'secret123', 'password_confirmation' => 'secret123',
            'device_name' => 'test', 'plate_number' => '22 A 12345',
        ])->assertCreated();

        return User::where('phone', '07501234567')->firstOrFail();
    }

    public function test_cashier_cannot_access_inspections(): void
    {
        $this->actingAs($this->staff('cashier', 'cash@t.test'));
        $this->get(route('inspections.index'))->assertForbidden();
    }
}
