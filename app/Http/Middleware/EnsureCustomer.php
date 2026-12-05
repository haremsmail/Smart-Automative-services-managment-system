<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * پاسەوانی API ی کڕیار: تەنها هەژماری کڕیاری چالاک کە پرۆفایلی کڕیاری هەیە.
 * ستاف (بەڕێوەبەر، وەستا...) ناتوانن ئەم API یە بەکاربهێنن.
 */
class EnsureCustomer
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user || ! $user->isCustomer() || ! $user->customer) {
            return response()->json(['message' => 'ئەم بەشە تەنها بۆ هەژماری کڕیارە.'], 403);
        }

        if (! $user->isActive()) {
            $user->currentAccessToken()?->delete();

            return response()->json(['message' => 'ئەم هەژمارە ناچالاک کراوە. پەیوەندی بە گەراجەوە بکە.'], 403);
        }

        return $next($request);
    }
}
