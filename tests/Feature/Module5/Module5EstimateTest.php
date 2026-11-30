<?php

namespace Tests\Feature\Module5;

use App\Livewire\Estimates\PublicApproval;
use App\Livewire\Estimates\Show as EstimateShow;
use App\Livewire\Inspections\Show as InspectionShow;
use App\Models\Branch;
use App\Models\CustomerNotification;
use App\Models\Estimate;
use App\Models\Role;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\EstimateService;
use App\Services\InspectionService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * M5 💬 ڕاوێژکاری و پەسەندکردنی خێرا:
 * تێبینی ڕاوێژکار (تێچوو + کات) · ناردن بە WhatsApp/SMS/ئەپ · دوگمەی ڕەزامەندی بۆ هەر پارچەیەک
 */
class Module5EstimateTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $advisor;
    private User $customerUser;
    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-11-28 09:00:00'));

        $this->branch = Branch::create(['name' => 'سلێمانی', 'code' => 'SUL', 'is_active' => true]);
        $this->advisor = $this->staff('advisor', 'adv@t.test');

        // کڕیار لە ئەپەوە تۆمار دەبێت
        $this->postJson('/api/v1/register', [
            'full_name' => 'سۆران', 'phone' => '07501234567', 'password' => 'secret123',
            'password_confirmation' => 'secret123', 'device_name' => 'test',
        ])->assertCreated();
        $this->customerUser = User::where('phone', '07501234567')->firstOrFail();
        $this->vehicle = Vehicle::factory()->for($this->customerUser->customer)->create(['plate_number' => '22 A 12345']);
    }

    private function staff(string $role, string $email): User
    {
        $u = User::create(['name' => $role, 'email' => $email, 'password' => 'password123', 'status' => 'active', 'branch_id' => $this->branch->id]);
        $u->forceFill(['role_id' => Role::where('name', $role)->value('id')])->save();

        return $u;
    }

    /** پشکنین: 🔴 ڕۆن، 🟡 پاتی بریک، باقی 🟢 ← ناردن */
    private function sentInspection()
    {
        $tech = $this->staff('technician', 'tech@t.test');
        $s = app(InspectionService::class);
        $inspection = $s->start($tech, $this->vehicle);
        foreach ($inspection->items as $i => $item) {
            $s->setCondition($tech, $item, match ($i) { 0 => 'poor', 1 => 'fair', default => 'good' });
        }
        $s->complete($tech, $inspection);
        $s->send($this->advisor, $inspection->fresh());

        return $inspection->fresh();
    }

    /** خەمڵاندنی ئامادە: دوو دێڕ بە نرخ و کات */
    private function draftEstimate(): Estimate
    {
        $inspection = $this->sentInspection();
        $this->actingAs($this->advisor);
        Livewire::test(InspectionShow::class, ['inspection' => $inspection])->call('createEstimate')->assertRedirect();

        $estimate = Estimate::firstOrFail();
        $lines = $estimate->lines;
        Livewire::test(EstimateShow::class, ['estimate' => $estimate])
            ->set("rows.{$lines[0]->id}.unit_price", 30000)->set("rows.{$lines[0]->id}.estimated_hours", 0.5)->call('saveLine', $lines[0]->id)
            ->set("rows.{$lines[1]->id}.unit_price", 45000)->set("rows.{$lines[1]->id}.estimated_hours", 1.5)->call('saveLine', $lines[1]->id)
            ->set('notes', 'ڕۆن زۆر کەمە، پێویستە ئەمڕۆ بگۆڕدرێت')->call('saveNotes');

        return $estimate->fresh('lines');
    }

    public function test_estimate_created_from_inspection_red_and_yellow_items(): void
    {
        $estimate = $this->draftEstimate();

        $this->assertSame('EST-00001', $estimate->estimate_number);
        $this->assertSame('draft', $estimate->status);
        $this->assertSame(['urgent', 'recommended'], $estimate->lines->pluck('priority')->all()); // 🔴 ← urgent، 🟡 ← recommended
        $this->assertEquals(75000, (float) $estimate->grand_total);
        $this->assertEquals(2.0, $estimate->totalHours());
        $this->assertSame('ڕۆن زۆر کەمە، پێویستە ئەمڕۆ بگۆڕدرێت', $estimate->notes);

        // ڕاوێژکار دەتوانێت دێڕی تر زیاد بکات
        Livewire::test(EstimateShow::class, ['estimate' => $estimate])
            ->set('new', ['description' => 'فلتەری ڕۆن', 'line_type' => 'part', 'quantity' => 1, 'unit_price' => 8000, 'estimated_hours' => null, 'priority' => 'urgent'])
            ->call('addLine')->assertHasNoErrors();
        $this->assertEquals(83000, (float) $estimate->fresh()->grand_total);

        // پەڕەکانی ستاف
        $this->get(route('estimates.index'))->assertOk()->assertSee('EST-00001');
        $this->get(route('estimates.show', $estimate))->assertOk()->assertSee('EST-00001')->assertSee('83,000');
        $this->get(route('inspections.index'))->assertOk()->assertSee('INS-00001');
    }

    public function test_cannot_send_with_zero_prices_and_whatsapp_link_is_built(): void
    {
        $inspection = $this->sentInspection();
        $estimate = app(EstimateService::class)->createFromInspection($this->advisor, $inspection);

        $this->actingAs($this->advisor);
        Livewire::test(EstimateShow::class, ['estimate' => $estimate])->call('send', 'whatsapp')->assertDispatched('flash', type: 'error');
        $this->assertSame('draft', $estimate->fresh()->status);

        $estimate = $this->draftEstimateFrom($estimate);
        Livewire::test(EstimateShow::class, ['estimate' => $estimate])
            ->call('send', 'whatsapp')
            ->assertDispatched('open-link', fn ($name, $params) => str_starts_with($params['url'], 'https://wa.me/9647501234567?text='));

        $fresh = $estimate->fresh();
        $this->assertSame('sent', $fresh->status);
        $this->assertSame('whatsapp', $fresh->sent_via);
        $this->assertTrue($fresh->expires_at->equalTo(now()->addDays(7)));
        $this->assertSame('queued', CustomerNotification::where('channel', 'whatsapp')->value('status'));

        // پاش ناردن ناگۆڕدرێت
        $this->expectException(\DomainException::class);
        app(EstimateService::class)->saveLine($this->advisor, $fresh, ['description' => 'x', 'unit_price' => 1]);
    }

    private function draftEstimateFrom(Estimate $estimate): Estimate
    {
        foreach ($estimate->lines as $line) {
            app(EstimateService::class)->saveLine($this->advisor, $estimate, ['description' => $line->description, 'unit_price' => 20000, 'estimated_hours' => 1, 'priority' => $line->priority], $line);
        }

        return $estimate->fresh('lines');
    }

    public function test_customer_approves_line_by_line_on_public_link(): void
    {
        $estimate = $this->draftEstimate();
        app(EstimateService::class)->send($this->advisor, $estimate, 'sms');
        $estimate->refresh();
        [$oil, $brakes] = $estimate->lines->all();

        auth()->logout();
        $this->get(route('approval.show', $estimate->public_token))->assertOk()->assertSee('سۆران')->assertSee('ڕۆن زۆر کەمە');
        $this->assertNotNull($estimate->fresh()->viewed_at);

        // پێویستە بۆ هەموو دێڕەکان بڕیار بدرێت
        Livewire::test(PublicApproval::class, ['token' => $estimate->public_token])
            ->call('choose', $oil->id, 'approved')
            ->call('submit')
            ->assertHasErrors('decisions');

        Livewire::test(PublicApproval::class, ['token' => $estimate->public_token])
            ->call('choose', $oil->id, 'approved')
            ->call('choose', $brakes->id, 'declined')
            ->assertSee('30,000')
            ->call('submit')
            ->assertHasNoErrors();

        $fresh = $estimate->fresh('lines');
        $this->assertSame('partially_approved', $fresh->status);
        $this->assertEquals(30000, $fresh->approvedTotal());
        $this->assertSame(['approved', 'declined'], $fresh->lines->pluck('approval_status')->all());
        $this->assertNotNull($fresh->decided_at);

        // دووبارە بڕیاردان ڕێگەپێنەدراوە
        $this->expectException(\DomainException::class);
        app(EstimateService::class)->decide($fresh, [$oil->id => 'declined', $brakes->id => 'declined']);
    }

    public function test_customer_app_api_reports_and_approval(): void
    {
        $estimate = $this->draftEstimate();
        Sanctum::actingAs($this->customerUser);

        // ڕەشنووس لە ئەپدا دیار نییە
        $this->getJson('/api/v1/estimates')->assertOk()->assertJsonCount(0, 'data');

        app(EstimateService::class)->send($this->advisor, $estimate, 'app');
        $estimate->refresh();
        [$oil, $brakes] = $estimate->lines->all();

        // 📄 ڕاپۆرتی پشکنین
        $report = $this->getJson('/api/v1/inspections')->assertOk()->json('data.0');
        $this->assertSame(1, $report['counts']['poor']);
        $detail = $this->getJson("/api/v1/inspections/{$report['id']}")->assertOk()->json('data');
        $this->assertCount(22, $detail['items']);
        $this->assertStringContainsString('/r/', $detail['report_url']);

        // ✅ پەسەندکردن
        $this->getJson("/api/v1/estimates/{$estimate->id}")
            ->assertOk()->assertJsonPath('data.awaiting_decision', true)->assertJsonPath('data.grand_total', 75000);

        $this->postJson("/api/v1/estimates/{$estimate->id}/decide", ['decisions' => [$oil->id => 'approved', $brakes->id => 'approved']])
            ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.approved_total', 75000);

        // 🔒 کڕیاری تر نابینێت
        $other = User::factory()->create();
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/estimates/{$estimate->id}")->assertForbidden();
    }

    public function test_expired_estimate_cannot_be_approved(): void
    {
        $estimate = $this->draftEstimate();
        app(EstimateService::class)->send($this->advisor, $estimate, 'app');
        $this->travel(8)->days();

        $estimate->refresh();
        $this->assertSame('expired', $estimate->effectiveStatus());
        $this->expectException(\DomainException::class);
        app(EstimateService::class)->decide($estimate, $estimate->lines->mapWithKeys(fn ($l) => [$l->id => 'approved'])->all());
    }

    public function test_phone_numbers_converted_for_whatsapp(): void
    {
        $this->assertSame('9647501234567', EstimateService::internationalPhone('0750 123 4567'));
        $this->assertSame('9647501234567', EstimateService::internationalPhone('+964 750 123 4567'));
        $this->assertSame('9647501234567', EstimateService::internationalPhone('009647501234567'));
        $this->assertNull(EstimateService::internationalPhone(null));
    }

    public function test_typed_prices_are_saved_without_pressing_save_and_estimate_sends(): void
    {
        $s = app(EstimateService::class);
        $e = $s->create($this->advisor, $this->vehicle);
        $s->saveLine($this->advisor, $e, ['description' => 'ڕۆنی بریک', 'unit_price' => 0]);
        $s->saveLine($this->advisor, $e, ['description' => 'پاتی بریکی پێشەوە', 'unit_price' => 0]);
        [$a, $b] = $e->fresh()->lines->pluck('id')->all();

        // وەک ئەوەی ڕاوێژکار نرخ دەنووسێت و 💾 دانەگرێت، ڕاستەوخۆ «📱 ئەپ» دادەگرێت
        Livewire::actingAs($this->advisor)->test(EstimateShow::class, ['estimate' => $e])
            ->set("rows.$a.unit_price", 11000)
            ->set("rows.$b.unit_price", 10000)
            ->call('send', 'app')
            ->assertHasNoErrors();

        $fresh = $e->fresh();
        $this->assertSame('sent', $fresh->status);
        $this->assertEquals(21000, (float) $fresh->grand_total);
    }
}
