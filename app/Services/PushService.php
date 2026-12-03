<?php

namespace App\Services;

use App\Models\CustomerNotification;
use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * 🔔 ناردنی ئاگادارکردنەوەی Push بە Firebase Cloud Messaging (FCM HTTP v1)
 *
 * چۆن کار دەکات:
 *   ١. بە کلیلی نهێنیی سێرڤەر (Service account) JWT ێک واژۆ دەکات ← Google ← Access token (یەک کاتژمێر، Cache دەکرێت)
 *   ٢. بۆ هەر مۆبایلێکی کڕیار: POST fcm.googleapis.com/v1/projects/{id}/messages:send
 *   ٣. ئەگەر Google گوتی «ئەم مۆبایلە نەماوە» (ئەپ سڕاوەتەوە) ← Token دەسڕێتەوە
 *
 * 🔒 کلیلەکە لە storage/app/private/firebase.json ـە: ناچێتە GitHub و لە وێب نابینرێت.
 * ⚠️ ئەگەر کلیل نەبوو یان Firebase کاری نەکرد، هیچ شتێک تێکناچێت: ئاگادارکردنەوەکە لە ئەپدا هەر دەردەکەوێت.
 */
class PushService
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function enabled(): bool
    {
        return $this->credentials() !== null;
    }

    /** 🔔 ئاگادارکردنەوەیەکی کڕیار بنێرە بۆ هەموو مۆبایلەکانی */
    public function notify(CustomerNotification $n): int
    {
        if (! $this->enabled()) {
            return 0;
        }
        $user = $n->customer?->user;
        if (! $user) {
            return 0; // کڕیار هەژماری ئەپی نییە
        }

        $sent = $this->toUser($user, (string) $n->title, (string) $n->body, array_filter([
            'type' => $n->type,
            'ref_id' => $n->ref_id ? (string) $n->ref_id : null,
            'notification_id' => (string) $n->id,
        ]));
        if ($sent > 0) {
            $n->forceFill(['pushed_at' => now()])->saveQuietly();
        }

        return $sent;
    }

    /** ⬅️ ژمارەی ئەو مۆبایلانەی گەیشتنێ */
    public function toUser(User $user, string $title, string $body, array $data = []): int
    {
        $sent = 0;
        foreach (DeviceToken::where('user_id', $user->id)->get() as $device) {
            if ($this->send($device, $title, $body, $data)) {
                $sent++;
            }
        }

        return $sent;
    }

    public function send(DeviceToken $device, string $title, string $body, array $data = []): bool
    {
        $creds = $this->credentials();
        if (! $creds) {
            return false;
        }

        try {
            $res = Http::timeout(8)->withToken($this->accessToken($creds))
                ->post("https://fcm.googleapis.com/v1/projects/{$creds['project_id']}/messages:send", [
                    'message' => [
                        'token' => $device->token,
                        'notification' => ['title' => mb_substr($title, 0, 120), 'body' => mb_substr(strip_tags($body), 0, 400)],
                        // FCM تەنها دەقی قبووڵ دەکات. (object) بۆ ئەوەی هەرگیز وەک لیستی بەتاڵ [] نەنێردرێت، بەڵکو {}
                        'data' => (object) array_map('strval', $data),
                        'android' => ['priority' => 'high', 'notification' => ['sound' => 'default']],
                    ],
                ]);
        } catch (\Throwable $e) {
            Log::warning('FCM send failed: '.$e->getMessage());

            return false;
        }

        if ($res->successful()) {
            $device->forceFill(['last_seen_at' => now()])->saveQuietly();

            return true;
        }

        // 📴 ئەپ سڕاوەتەوە یان Token بەسەرچووە ← چیتر هەوڵ نادرێت
        $status = $res->json('error.status');
        if ($res->status() === 404 || in_array($status, ['NOT_FOUND', 'UNREGISTERED'], true)
            || ($status === 'INVALID_ARGUMENT' && str_contains((string) $res->json('error.message'), 'token'))) {
            $device->delete();
        } else {
            Log::warning('FCM error '.$res->status().': '.$res->body());
        }

        return false;
    }

    // ------------------------------------------------------------------ 🔐 Google OAuth

    /** کلیلی Service account (لە فایلەوە). null = Firebase ڕێکنەخراوە */
    public function credentials(): ?array
    {
        $path = (string) config('services.firebase.credentials');
        if ($path === '') {
            return null;
        }
        $full = str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) ? $path : base_path($path);
        if (! is_file($full)) {
            return null;
        }
        $json = json_decode((string) file_get_contents($full), true);

        return is_array($json) && ($json['type'] ?? null) === 'service_account' && ! empty($json['private_key']) ? $json : null;
    }

    /** Access token ی Google (یەک کاتژمێر کار دەکات، ٥٥ خولەک Cache دەکرێت) */
    private function accessToken(array $creds): string
    {
        return Cache::remember('fcm.access_token.'.md5($creds['client_email']), now()->addMinutes(55), function () use ($creds) {
            $now = time();
            $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode([
                'iss' => $creds['client_email'],
                'scope' => self::SCOPE,
                'aud' => $creds['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));
            if (! openssl_sign($unsigned, $signature, $creds['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Firebase key could not sign the token.');
            }

            $res = Http::asForm()->timeout(8)->post($creds['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.$b64($signature),
            ]);
            if (! $res->successful() || ! $res->json('access_token')) {
                throw new RuntimeException('Google did not return an access token: '.$res->status());
            }

            return $res->json('access_token');
        });
    }
}
