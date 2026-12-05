<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 📱 تۆمارکردنی ناونیشانی Firebase ی مۆبایل (FCM Token)
 *
 *   POST   /api/v1/device-token  {token, platform}  ← دوای چوونەژوورەوە، و هەر کاتێک Firebase Token ی نوێ دەدات
 *   DELETE /api/v1/device-token  {token}            ← پێش دەرچوون، تا ئاگادارکردنەوەی کڕیاری پێشوو نەیەتە ئەم مۆبایلە
 *
 * 🔒 ئەگەر هەمان مۆبایل پێشتر بۆ کەسێکی تر بووبێت (کەسێکی تر لەسەر هەمان مۆبایل چووە ژوورەوە)،
 *    Token ـەکە دەدرێتە بەکارهێنەری ئێستا، بۆیە هەرگیز ئاگادارکردنەوەی کەسێک ناچێتە مۆبایلی کەسێکی تر.
 */
class DeviceTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:255'],
            'platform' => ['nullable', 'in:android,ios'],
        ]);

        DeviceToken::updateOrCreate(
            ['token' => $data['token']],
            ['user_id' => $request->user()->id, 'platform' => $data['platform'] ?? 'android', 'last_seen_at' => now()],
        );

        return response()->json(['message' => 'ok']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:255']]);
        DeviceToken::where('user_id', $request->user()->id)->where('token', $data['token'])->delete();

        return response()->json(['message' => 'ok']);
    }
}
