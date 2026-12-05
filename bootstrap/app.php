<?php

use App\Http\Middleware\EnsureCustomer;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',          // 📱 API ی ئەپی کڕیار ← /api/...
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [EnsureUserIsActive::class, SetLocale::class]);
        $middleware->api(append: [SetLocale::class]);            // 🌍 ئەپ: Accept-Language
        $middleware->encryptCookies(except: ['locale']);          // کوکی زمان کۆد ناکرێت
        $middleware->append(SecurityHeaders::class);              // 🛡️ سەرپەڕەی پاراستن بۆ هەموو وەڵامێک
        $middleware->redirectGuestsTo('/login');

        // پاسەوانی API: تەنها هەژماری کڕیار
        $middleware->alias(['customer' => EnsureCustomer::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // هەڵەی یاسای کار (مەسەلەن: ناتوانیت خۆت ڕۆڵت بگۆڕیت) وەک نامە پیشان بدرێت
        $exceptions->render(function (\DomainException $e, Request $request) {
            // API (ئەپی مۆبایل) ← JSON بە کۆدی 422، نەک هەڵەی 500
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        });
    })->create();
