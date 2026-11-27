<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 🌍 زمانی ماڵپەڕ و API: کوردی (بنەڕەت)، عەرەبی، ئینگلیزی
 *
 * ماڵپەڕ: زمانی هەڵبژێردراو لە session + cookie (یەک ساڵ) هەڵدەگیرێت.
 * API (ئەپ): ئەپەکە سەری Accept-Language دەنێرێت (ku / ar / en).
 */
class SetLocale
{
    public const LOCALES = [
        'ku' => ['name' => 'کوردی', 'dir' => 'rtl', 'short' => 'KU'],
        'ar' => ['name' => 'العربية', 'dir' => 'rtl', 'short' => 'ع'],
        'en' => ['name' => 'English', 'dir' => 'ltr', 'short' => 'EN'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale($this->detect($request));

        return $next($request);
    }

    private function detect(Request $request): string
    {
        if ($request->is('api/*')) {
            $header = strtolower(substr((string) $request->header('Accept-Language'), 0, 2));

            return array_key_exists($header, self::LOCALES) ? $header : 'ku';
        }

        $chosen = $request->hasSession() ? $request->session()->get('locale') : null;
        $chosen ??= $request->cookie('locale');

        return is_string($chosen) && array_key_exists($chosen, self::LOCALES) ? $chosen : 'ku';
    }

    public static function dir(): string
    {
        return self::LOCALES[app()->getLocale()]['dir'] ?? 'rtl';
    }
}
