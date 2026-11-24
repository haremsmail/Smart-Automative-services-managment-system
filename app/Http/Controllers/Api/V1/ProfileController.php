<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerProfileResource;
use App\Services\AuditService;
use App\Support\Normalize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** 👤 پرۆفایل، ناونیشان، 📍 شوێن و پاسوۆردی کڕیار */
class ProfileController extends Controller
{
    public function __construct(private AuditService $audit) {}

    /** GET /api/v1/me */
    public function show(Request $request): CustomerProfileResource
    {
        return new CustomerProfileResource($request->user()->customer()->withCount('vehicles')->first());
    }

    /** PUT /api/v1/me */
    public function update(Request $request): CustomerProfileResource
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['nullable', 'email', 'max:150'],
            'whatsapp' => ['nullable', 'string', 'regex:/^[\d\s\+\-\(\)]{7,30}$/'],
            'address' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = $request->user();
        $customer = $user->customer;
        $old = $customer->only(['full_name', 'email', 'whatsapp', 'address']);

        $customer->update([
            'full_name' => trim($data['full_name']),
            'email' => ($data['email'] ?? '') ?: null,
            'whatsapp' => Normalize::phone($data['whatsapp'] ?? null),
            'address' => ($data['address'] ?? '') ?: null,
        ]);
        $user->update(['name' => $customer->full_name, 'email' => $customer->email]);

        $this->audit->record($user, 'customer.app_updated', $customer, $old, $customer->only(array_keys($old)));

        return new CustomerProfileResource($customer->loadCount('vehicles'));
    }

    /** PUT /api/v1/me/location ← 📍 GPS ی مۆبایل */
    public function updateLocation(Request $request): CustomerProfileResource
    {
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'address' => ['nullable', 'string', 'max:1000'],
        ]);

        $customer = $request->user()->customer;
        $customer->update(array_filter([
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'address' => $data['address'] ?? null,
        ], fn ($v) => $v !== null));

        return new CustomerProfileResource($customer->loadCount('vehicles'));
    }

    /** PUT /api/v1/me/password */
    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'پاسوۆردی ئێستا هەڵەیە.']);
        }

        $user->update(['password' => $data['password']]);

        // هەموو ئامێرەکانی تر دەردەکرێن، تەنها ئەم ئامێرە دەمێنێتەوە
        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();
        $this->audit->record($user, 'customer.app_password');

        return response()->json(['message' => 'پاسوۆرد گۆڕدرا.']);
    }
}
