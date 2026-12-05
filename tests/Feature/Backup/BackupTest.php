<?php

namespace Tests\Feature\Backup;

use App\Livewire\Admin\Backups;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Services\BackupService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** 💾 پاشەکەوت و گەڕاندنەوە: داتا (تەنانەت تێکستی ; و هێڵی نوێ) و فایلەکان وەک خۆیان دەگەڕێنەوە */
class BackupTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'am-backup-test-'.uniqid();
        config(['backup.path' => $this->dir, 'backup.copy_to' => $this->dir.'-copy ; '.$this->dir.'-cloud', 'backup.keep' => 3]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        File::deleteDirectory($this->dir.'-copy');
        File::deleteDirectory($this->dir.'-cloud');
        parent::tearDown();
    }

    public function test_backup_and_restore_round_trip_with_tricky_text(): void
    {
        $tricky = "تێبینی; سەیرە\nINSERT INTO x ; 'quote' \"double\" \ back";
        Branch::create(['name' => 'هەولێر', 'code' => 'EBL', 'is_active' => true]);
        $c = Customer::factory()->create(['full_name' => 'سۆران', 'notes' => $tricky]);

        $backup = app(BackupService::class);
        $m = $backup->run();
        $this->assertSame(1, $m['tables']['customers']);
        $this->assertFileExists($this->dir.'/'.$m['name'].'/database.sql.gz');
        $this->assertCount(2, $m['copied_to']);                           // 📁 کۆپی بۆ دوو شوێن (وەک D: و OneDrive)
        $this->assertFileExists($this->dir.'-cloud/'.$m['name'].'/database.sql.gz');
        $this->assertTrue($backup->list()->first()['healthy']);

        // 💥 کارەسات: داتا دەسڕێتەوە و دەگۆڕێت
        $c->update(['full_name' => 'هەڵە']);
        Customer::factory()->create();

        Carbon::setTestNow(now()->addSecond());                          // ناوی پاشەکەوتی سەلامەتی جیاواز بێت
        $r = $backup->restore($m['name']);

        $this->assertSame(1, Customer::count());
        $this->assertSame('سۆران', Customer::first()->full_name);
        $this->assertSame($tricky, Customer::first()->notes);             // تێکستی سەخت وەک خۆی
        $this->assertNotSame($m['name'], $r['safety_backup']);           // پێش گەڕاندنەوە پاشەکەوتی سەلامەتی کرا
    }

    public function test_damaged_backup_is_refused_and_old_ones_are_pruned(): void
    {
        $backup = app(BackupService::class);
        $names = [];
        for ($i = 0; $i < 5; $i++) {
            Carbon::setTestNow(now()->addMinute());
            $names[] = $backup->run()['name'];
        }
        $this->assertCount(3, $backup->list());                           // BACKUP_KEEP = 3

        $last = end($names);
        file_put_contents($this->dir.'/'.$last.'/database.sql.gz', 'corrupted');
        $this->assertFalse($backup->list()->first()['healthy']);
        $this->expectException(\RuntimeException::class);
        $backup->restore($last);
    }

    public function test_daily_mode_skips_when_recent_backup_exists(): void
    {
        $backup = app(BackupService::class);
        $this->assertNotNull($backup->runIfDue(24));
        $this->assertNull($backup->runIfDue(24));
        $this->artisan('backup:run --daily')->assertSuccessful();
    }

    public function test_backup_page_is_admin_only(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $branch = Branch::create(['name' => 'هەولێر', 'code' => 'EBL', 'is_active' => true]);
        $make = function (string $role, string $email) use ($branch) {
            $u = User::create(['name' => $role, 'email' => $email, 'password' => 'password123', 'status' => 'active', 'branch_id' => $branch->id]);
            $u->forceFill(['role_id' => Role::where('name', $role)->value('id')])->save();

            return $u;
        };
        $this->actingAs($make('cashier', 'c@t.test'))->get(route('backups.index'))->assertForbidden();

        $admin = $make('admin', 'a@t.test');
        Livewire::actingAs($admin)->test(Backups::class)
            ->call('backupNow')->assertDispatched('flash');
        $name = app(BackupService::class)->list()->first()['name'];
        $this->actingAs($admin)->get(route('backups.download', $name))->assertOk()->assertHeader('content-disposition');
        $this->actingAs($admin)->get('/admin/backups/..%2F..%2Fetc/download')->assertNotFound();
    }
}
