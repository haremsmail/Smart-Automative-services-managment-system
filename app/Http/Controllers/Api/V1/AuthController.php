<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerProfileResource;
use App\Services\AuditService;
use App\Services\CustomerAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 🔐 تۆمارکردن، چوونەژوورەوە و دەرچوونی کڕیار لە ئەپی مۆبایلەوە.
 * پاش سەرکەوتن، Token ێک دەدرێت کە ئەپەکە لە هەموو داواکارییەکی دواتردا دەینێرێت:
 *   Authorization: Bearer {token}
 */
class AuthController extends Controller
{
    public function __construct(private CustomerAccountService $accounts, private AuditService $audit) {}

    /** POST /api/v1/register */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'min:2', 'max:150'],
            'phone' => ['required', 'string', 'regex:/^[\d\s\+\-\(\)]{7,30}$/'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'email' => ['nullable', 'email', 'max:150'],
            'plate_number' => ['nullable', 'string', 'max:30'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ], [
            'phone.regex' => 'ژمارەی تەلەفۆن دروست نییە.',
            'password.min' => 'پاسوۆرد دەبێت لانیکەم ٨ پیت بێت.',
            'password.confirmed' => 'پاسوۆردەکان وەک یەک نین.',
        ]);

        $user = $this->accounts->register($data);
        $token = $user->createToken($data['device_name'] ?? 'mobile')->plainTextToken;

        return response()->json([
            'message' => 'هەژمارەکەت دروستکرا. بەخێربێیت!',
            'token' => $token,
            'customer' => new CustomerProfileResource($user->customer()->withCount('vehicles')->first()),
        ], 201);
    }

    /** POST /api/v1/login */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = $this->accounts->attemptLogin($data['phone'], $data['password']);
        $token = $user->createToken($data['device_name'] ?? 'mobile')->plainTextToken;
        $this->audit->record($user, 'login.app');

        return response()->json([
            'message' => 'بەخێربێیتەوە!',
            'token' => $token,
            'customer' => new CustomerProfileResource($user->customer()->withCount('vehicles')->first()),
        ]);
    }

    /** POST /api/v1/logout ← تەنها ئەم ئامێرە دەردەکات */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'دەرچوویت.']);
    }
}
