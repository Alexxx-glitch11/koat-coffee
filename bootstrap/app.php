<?php

use App\Exceptions\AturanBisnisException;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsureKaryawanAktif;
use App\Http\Middleware\SetKoatLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Support\PemetaanGalat;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Percayai header reverse proxy (X-Forwarded-Proto / Host) agar route() menghasilkan https:// di produksi (Railway).
        $middleware->trustProxies(at: '*');

        // Tamu yang membuka halaman terlindungi diarahkan ke /login
        // (route-nya dibuat pada tahap login).
        $middleware->redirectGuestsTo('/login');

        // Berjalan di SEMUA route web, jadi tidak mungkin lupa dipasang per route.
        $middleware->web(append: [SetKoatLocale::class, EnsureKaryawanAktif::class]);

        $middleware->alias([
            'peran' => CheckRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Pemetaan tunggal aturan bisnis -> respons (kode 403/409/422 atau pesan kilat). Lihat PemetaanGalat.
        $exceptions->render(function (AturanBisnisException $e, Request $request) {
            return PemetaanGalat::respons($e, $request);
        });
    })->create();