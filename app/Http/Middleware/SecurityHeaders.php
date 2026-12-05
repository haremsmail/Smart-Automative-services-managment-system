<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 🛡️ سەرپەڕەی پاراستن بۆ هەموو وەڵامێک (ماڵپەڕ و API).
 *
 *  X-Frame-Options        ← کەس ناتوانێت ماڵپەڕەکە لە ناو iframe ی ماڵپەڕێکی تر دابنێت (Clickjacking)
 *  X-Content-Type-Options ← وێبگەڕ جۆری فایل نافەرامۆش ناکات (فایلێک وەک وێنە نێردرا ← وەک JavaScript ڕاناکرێت)
 *  Referrer-Policy        ← لینکی تایبەتی ڕاپۆرت/پەسەندکردن بۆ ماڵپەڕی تر ئاشکرا نابێت
 *  Permissions-Policy     ← کامێرا و GPS تەنها بۆ خودی ماڵپەڕەکە؛ مایکرۆفۆن و پارەدان قەدەغەن
 *  Strict-Transport-Security ← تەنها لەسەر HTTPS: وێبگەڕ هەمیشە بە https دەگەڕێتەوە
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=(), payment=()');
        $headers->remove('X-Powered-By');

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
