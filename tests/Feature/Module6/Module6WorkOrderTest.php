<?php

namespace Tests\Feature\Module6;

use App\Models\Branch;
use App\Models\CustomerNotification;
use App\Models\Estimate;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\Role;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\EstimateService;
use App\Services\InventoryService;
use App\Services\TechnicianCopilot;
use App\Services\WorkOrderService;
use Database\Seeders\RolePermissionSeeder;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * M6 🔧 فەرمانی کار و چاودێری وەستاکان:
 * Job Card · Flat Rate لە بەرامبەر کاتی ڕاستەقینە · QC · یاریدەدەری AI · پارچە (M7)
 */
class Module6WorkOrderTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $advisor;
    private User $ari;
    private User $hemn;
    private WorkOrderService $wo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-11-29 09:00:00'));
        $this->branch = Branch::create(['name' => 'سلێمانی', 'code' => 'SUL', 'is_active' => true]);
        $this->advisor = $this->staff('advisor', 'adv@t.test', 'ڕاوێژکار');
        $this->ari = $this->staff('technician', 'ari@t.test', 'ئاری');
        $this->hemn = $this->staff('technician', 'hemn@t.test', 'هێمن');
        $this->wo = app(WorkOrderService::class);
    }

    private function staff(string $role, string $email, string $name): User
    {
        $u = User::create(['name' => $name, 'email' => $email, 'password' => 'password123', 'status' => 'active', 'branch_id' => $this->branch->id]);
        $u->forceFill(['role_id' => Role::where('name', $role)->value('id')])->save();

        return $u;
    }

    /** خەمڵاندنی پەسەندکراو: ٣ دێڕ، ٢ پەسەند، ١ ڕەت */
    private function approvedEstimate(): Estimate
    {
        $s = app(EstimateService::class);
        $e = $s->create($this->advisor, Vehicle::factory()->create(['make' => 'Toyota', 'model' => 'Camry', 'year' => 2018]));
        $s->saveLine($this->advisor, $e, ['description' => 'گۆڕینی پاتی بریکی پێشەوە', 'unit_price' => 45000, 'estimated_hours' => 1.5, 'priority' => 'urgent']);
        $s->saveLine($this->advisor, $e, ['description' => 'گۆڕینی ڕۆن', 'unit_price' => 30000, 'estimated_hours' => 0.5]);
        $s->saveLine($this->advisor, $e, ['description' => 'پاککردنەوەی AC', 'unit_price' => 20000, 'estimated_hours' => 1]);
        $s->send($this->advisor, $e->fresh(), 'app');
        $lines = $e->fresh()->lines;

        return $s->decide($e->fresh(), [$lines[0]->id => 'approved', $lines[1]->id => 'approved', $lines[2]->id => 'declined']);
    }

    public function test_work_order_created_from_approved_estimate_lines_only(): void
    {
        $wo = $this->wo->createFromEstimate($this->advisor, $this->approvedEstimate());

        $this->assertSame('WO-00001', $wo->wo_number);
        $this->assertSame('open', $wo->status);
        $this->assertCount(2, $wo->jobCards);                       // دێڕی ڕەتکراوە نییە
        $this->assertEquals(1.5, (float) $wo->jobCards[0]->flat_rate_hours);
        $this->assertStringContainsString('🔴', (string) $wo->jobCards[0]->instructions);

        // دووجار دروست ناکرێت
        $this->expectException(DomainException::class);
        $this->wo->createFromEstimate($this->advisor, Estimate::first());
    }

    public function test_flat_rate_vs_actual_time_and_efficiency(): void
    {
        $wo = $this->wo->createFromEstimate($this->advisor, $this->approvedEstimate());
        [$brakes, $oil] = $wo->jobCards->all();
        $this->wo->assign($this->advisor, $brakes, $this->ari->id);

        $this->wo->start($this->ari, $brakes);
        $this->assertSame('in_progress', $wo->fresh()->status);

        // ٤٠ خولەک کار ← ⏸️ چاوەڕێی پارچە ← ٣٠ خولەک دواتر بەردەوام ← ٣٠ خولەکی تر
        $this->travel(40)->minutes();
        $this->wo->pause($this->ari, $brakes->fresh(), 'part');
        $this->travel(30)->minutes();
        $this->wo->start($this->ari, $brakes->fresh());
        $this->travel(30)->minutes();
        $this->wo->finish($this->ari, $brakes->fresh());

        $brakes = $brakes->fresh();
        $this->assertSame('done', $brakes->status);
        $this->assertSame(70, $brakes->actual_minutes);               // پشووەکە ناژمێردرێت
        $this->assertSame(129, $brakes->efficiency());               // 90 ÷ 70 = 129% 🟢
        $this->assertSame('part', $brakes->timeLogs[0]->pause_reason);

        // تەنها کاتێک هەموو کارەکان تەواو بوون ← QC
        $this->assertSame('in_progress', $wo->fresh()->status);
        $this->wo->start($this->hemn, $oil);
        $this->travel(20)->minutes();
        $this->wo->finish($this->hemn, $oil->fresh());
        $this->assertSame('qc', $wo->fresh()->status);

        $report = $this->wo->efficiencyReport(now()->startOfDay(), now()->endOfDay());
        $this->assertSame(['هێمن', 'ئاری'], $report->pluck('technician.name')->all()); // هێمن: 30/20 = 150%
        $this->assertSame(150, $report[0]['efficiency']);
    }

    public function test_technician_rules(): void
    {
        $wo = $this->wo->createFromEstimate($this->advisor, $this->approvedEstimate());
        [$brakes, $oil] = $wo->jobCards->all();
        $this->wo->assign($this->advisor, $brakes, $this->ari->id);

        // وەستایەکی تر ناتوانێت کاری ئاری بکات
        try {
            $this->wo->start($this->hemn, $brakes);
            $this->fail('should not start');
        } catch (AuthorizationException) {
        }

        // یەک کار لە یەک کاتدا
        $this->wo->start($this->ari, $brakes);
        $this->expectException(DomainException::class);
        $this->wo->start($this->ari, $oil);
    }

    public function test_qc_fail_returns_to_mechanic_and_pass_notifies_customer(): void
    {
        $wo = $this->wo->createFromEstimate($this->advisor, $this->approvedEstimate());
        foreach ($wo->jobCards as $job) {
            $this->wo->start($this->ari, $job);
            $this->travel(10)->minutes();
            $this->wo->finish($this->ari, $job->fresh());
        }
        $this->assertSame('qc', $wo->fresh()->status);
        $all = array_fill_keys(array_keys(\App\Models\QcCheck::CHECKLIST), true);

        // ❌ دڵۆپە هەیە ← بێ نووسینی کێشە ڕەت دەکرێتەوە
        try {
            $this->wo->submitQc($this->advisor, $wo->fresh(), ['no_leaks' => false] + $all);
            $this->fail('findings required');
        } catch (DomainException) {
        }
        $this->wo->submitQc($this->advisor, $wo->fresh(), ['no_leaks' => false] + $all, 'ڕۆن دەتکێت');
        $this->assertSame('in_progress', $wo->fresh()->status);
        $this->assertFalse($wo->fresh()->qcCheck->passed);

        // 🔁 وەستا چاکی دەکات ← دووبارە QC ← ✅
        $job = $wo->jobCards()->first();
        $this->wo->reopenJob($this->advisor, $job);
        $this->wo->start($this->ari, $job->fresh());
        $this->wo->finish($this->ari, $job->fresh());
        $this->wo->submitQc($this->advisor, $wo->fresh(), $all);

        $fresh = $wo->fresh();
        $this->assertSame('ready', $fresh->status);
        $this->assertNotNull($fresh->ready_at);
        $this->assertSame(1, CustomerNotification::where('title', 'ئۆتۆمبێلەکەت ئامادەیە ✅')->count());

        $this->wo->deliver($this->advisor, $fresh);
        $this->assertSame('delivered', $wo->fresh()->status);
    }

    public function test_using_parts_reduces_stock(): void
    {
        $wo = $this->wo->createFromEstimate($this->advisor, $this->approvedEstimate());
        $job = $wo->jobCards->first();
        $this->wo->assign($this->advisor, $job, $this->ari->id);

        $admin = $this->staff('admin', 'admin@t.test', 'Admin');
        $part = Part::create(['sku' => 'BP-01', 'name' => 'پاتی بریک', 'unit' => 'set', 'cost_price' => 25000, 'selling_price' => 40000, 'min_stock_level' => 2, 'reorder_quantity' => 10]);
        $inv = app(InventoryService::class);
        $warehouse = $inv->defaultWarehouse($this->branch->id);
        $inv->receive($admin, $part, $warehouse, 3);

        $this->wo->usePart($this->ari, $job, $part, 1);
        $this->assertSame(2.0, $inv->stock($part, $warehouse));
        $this->assertSame(1, $job->parts()->count());

        // زیاتر لەوەی هەیە ← هەڵە
        $this->expectException(DomainException::class);
        $this->wo->usePart($this->ari, $job, $part, 5);
    }

    public function test_copilot_without_key_answers_clearly(): void
    {
        config(['services.anthropic.key' => null]);
        $wo = $this->wo->createFromEstimate($this->advisor, $this->approvedEstimate());
        $job = $wo->jobCards->first();

        $reply = app(TechnicianCopilot::class)->ask($this->ari, $job, 'چۆن پاتی بریک بگۆڕم؟');

        $this->assertSame('assistant', $reply->role);
        $this->assertStringContainsString('ANTHROPIC_API_KEY', $reply->content);
        $this->assertSame(['user', 'assistant'], $job->copilotMessages()->pluck('role')->all());
    }

    /** 📱 کڕیار لە ئەپدا پێشکەوتنی چاککردنەوە دەبینێت */
    public function test_customer_app_sees_repair_progress(): void
    {
        $this->postJson('/api/v1/register', ['full_name' => 'Soran Ali', 'phone' => '07501234567', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'device_name' => 't'])->assertCreated();
        $customer = User::where('phone', '07501234567')->firstOrFail();

        $s = app(EstimateService::class);
        $e = $s->create($this->advisor, Vehicle::factory()->for($customer->customer)->create(['plate_number' => '22 A 12345']));
        $s->saveLine($this->advisor, $e, ['description' => 'گۆڕینی ڕۆن', 'unit_price' => 30000, 'estimated_hours' => 0.5]);
        $s->saveLine($this->advisor, $e, ['description' => 'پاتی بریک', 'unit_price' => 45000, 'estimated_hours' => 1]);
        $s->send($this->advisor, $e->fresh(), 'app');
        $s->decide($e->fresh(), $e->fresh()->lines->mapWithKeys(fn ($l) => [$l->id => 'approved'])->all());
        $wo = $this->wo->createFromEstimate($this->advisor, $e->fresh());
        $this->wo->assign($this->advisor, $wo->jobCards[0], $this->ari->id);
        $this->wo->start($this->ari, $wo->jobCards[0]);
        $this->wo->finish($this->ari, $wo->jobCards[0]->fresh());

        \Laravel\Sanctum\Sanctum::actingAs($customer);
        $this->getJson('/api/v1/work-orders', ['Accept-Language' => 'en'])->assertOk()
            ->assertJsonPath('data.0.number', 'WO-00001')
            ->assertJsonPath('data.0.progress.done', 1)
            ->assertJsonPath('data.0.progress.total', 2)
            ->assertJsonPath('data.0.jobs.0.technician', 'ئاری');

        // 🔒 کڕیارێکی تر هیچ نابینێت
        $this->postJson('/api/v1/register', ['full_name' => 'Other Person', 'phone' => '07509999999', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'device_name' => 't'])->assertCreated();
        \Laravel\Sanctum\Sanctum::actingAs(User::where('phone', '07509999999')->first());
        $this->getJson('/api/v1/work-orders')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_pages_render_for_staff(): void
    {
        $wo = $this->wo->createFromEstimate($this->advisor, $this->approvedEstimate());
        $this->actingAs($this->advisor);
        $this->get(route('work-orders.index'))->assertOk()->assertSee('WO-00001');
        $this->get(route('work-orders.show', $wo))->assertOk()->assertSee('گۆڕینی پاتی بریکی پێشەوە');
        $this->get(route('workshop.efficiency'))->assertOk();

        $this->wo->assign($this->advisor, $wo->jobCards->first(), $this->ari->id);
        $this->actingAs($this->ari);
        $this->get(route('my-tasks'))->assertOk()->assertSee('گۆڕینی پاتی بریکی پێشەوە');

        $this->actingAs($this->staff('cashier', 'c@t.test', 'Cashier'));
        $this->get(route('work-orders.index'))->assertForbidden();
    }
}
