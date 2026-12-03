<?php

namespace Tests\Feature\Push;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\PushService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** 🔔 Firebase Push: تۆمارکردنی مۆبایل، ناردنی ئاگادارکردنەوە، و سڕینەوەی مۆبایلی نەماو */
class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    private string $keyFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->withoutDefer();   // لە تاقیکردنەوەدا ناردن یەکسەر بێت
    }

    protected function tearDown(): void
    {
        if (isset($this->keyFile) && is_file($this->keyFile)) {
            unlink($this->keyFile);
        }
        parent::tearDown();
    }

    /** کلیلێکی تاقیکردنەوە (ساختە، نەک کلیلی ڕاستەقینە) */
    private function fakeFirebase(?\Closure $fcm = null): void
    {
        $opts = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $cnf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (is_file($cnf)) {
            $opts['config'] = $cnf;
        }
        $key = openssl_pkey_new($opts);
        if (! $key) {
            $this->markTestSkipped('OpenSSL cannot create a test key on this machine.');
        }
        openssl_pkey_export($key, $pem, null, $opts);
        $this->keyFile = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($this->keyFile, json_encode([
            'type' => 'service_account', 'project_id' => 'automaster-test',
            'client_email' => 'push@automaster-test.iam.gserviceaccount.com',
            'private_key' => $pem, 'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));
        config(['services.firebase.credentials' => $this->keyFile]);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'test-access-token', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => $fcm ?? Http::response(['name' => 'projects/automaster-test/messages/1']),
        ]);
    }

    private function appCustomer(string $phone = '07501234567'): User
    {
        $this->postJson('/api/v1/register', ['full_name' => 'سۆران', 'phone' => $phone, 'password' => 'secret123', 'password_confirmation' => 'secret123', 'device_name' => 't'])->assertCreated();

        return User::where('phone', $phone)->firstOrFail();
    }

    public function test_app_registers_and_removes_its_device_token(): void
    {
        $user = $this->appCustomer();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/device-token', ['token' => str_repeat('a', 40), 'platform' => 'android'])->assertOk();
        $this->postJson('/api/v1/device-token', ['token' => str_repeat('a', 40)])->assertOk();   // دووبارە نابێت
        $this->assertSame(1, DeviceToken::count());

        $this->postJson('/api/v1/device-token', ['token' => 'short'])->assertUnprocessable();

        $this->deleteJson('/api/v1/device-token', ['token' => str_repeat('a', 40)])->assertOk();
        $this->assertSame(0, DeviceToken::count());
    }

    public function test_same_phone_moves_to_the_new_user_so_nobody_gets_another_persons_alerts(): void
    {
        $soran = $this->appCustomer('07501111111');
        $ari = $this->appCustomer('07502222222');
        $token = str_repeat('b', 40);

        Sanctum::actingAs($soran);
        $this->postJson('/api/v1/device-token', ['token' => $token])->assertOk();
        Sanctum::actingAs($ari);   // ئاری لەسەر هەمان مۆبایل دەچێتە ژوورەوە
        $this->postJson('/api/v1/device-token', ['token' => $token])->assertOk();

        $this->assertSame($ari->id, DeviceToken::where('token', $token)->value('user_id'));
    }

    public function test_new_customer_notification_is_pushed_to_the_phone(): void
    {
        $this->fakeFirebase();
        $user = $this->appCustomer();
        DeviceToken::create(['user_id' => $user->id, 'token' => str_repeat('c', 40), 'platform' => 'android']);

        $n = CustomerNotification::create([
            'customer_id' => $user->customer->id, 'channel' => 'system', 'type' => 'work_order', 'ref_id' => 7,
            'title' => 'ئۆتۆمبێلەکەت ئامادەیە ✅', 'body' => '22 A 12345', 'status' => 'sent', 'sent_at' => now(),
        ]);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'fcm.googleapis.com/v1/projects/automaster-test/messages:send')
            && $r['message']['token'] === str_repeat('c', 40)
            && $r['message']['notification']['title'] === 'ئۆتۆمبێلەکەت ئامادەیە ✅'
            && json_decode($r->body(), true)['message']['data']['type'] === 'work_order'
            && json_decode($r->body(), true)['message']['data']['ref_id'] === '7');
        $this->assertNotNull($n->fresh()->pushed_at);
    }

    public function test_message_without_extra_data_sends_data_as_an_object_not_a_list(): void
    {
        $this->fakeFirebase();
        $user = $this->appCustomer();
        DeviceToken::create(['user_id' => $user->id, 'token' => str_repeat('e', 40)]);

        $this->assertSame(1, app(PushService::class)->toUser($user, 'تاقیکردنەوە', 'سڵاو'));   // وەک php artisan push:test

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'messages:send') && str_contains($r->body(), '"data":{}'));
    }

    public function test_uninstalled_app_token_is_removed(): void
    {
        $this->fakeFirebase(fn () => Http::response(['error' => ['status' => 'NOT_FOUND', 'message' => 'Requested entity was not found.']], 404));
        $user = $this->appCustomer();
        DeviceToken::create(['user_id' => $user->id, 'token' => str_repeat('d', 40)]);

        $this->assertSame(0, app(PushService::class)->toUser($user, 'سڵاو', 'تاقیکردنەوە'));
        $this->assertSame(0, DeviceToken::count());
    }

    public function test_without_firebase_key_nothing_is_sent_and_nothing_breaks(): void
    {
        config(['services.firebase.credentials' => '']);
        Http::fake();
        $customer = Customer::factory()->create();

        CustomerNotification::create(['customer_id' => $customer->id, 'channel' => 'system', 'title' => 'x', 'body' => 'y', 'status' => 'sent']);

        Http::assertNothingSent();
        $this->assertFalse(app(PushService::class)->enabled());
    }
}
