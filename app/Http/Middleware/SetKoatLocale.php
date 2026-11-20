<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mengatur bahasa antarmuka aplikasi berdasarkan pilihan pengguna di sesi/cookie (id, en, ja).
 */
class SetKoatLocale
{
    public const BAHASA_DIDUKUNG = ['id', 'en', 'ja'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('koat_locale')
            ?? $request->cookie('koat_locale')
            ?? 'id';

        if (! in_array($locale, self::BAHASA_DIDUKUNG, true)) {
            $locale = 'id';
        }

        App::setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
