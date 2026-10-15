<?php

namespace App\Http\Middleware;

use App\Models\Karyawan;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dipasang di grup "web" (lihat bootstrap/app.php): karyawan yang dinonaktifkan
 * kehilangan akses seketika, walau sesinya masih berjalan.
 */
class EnsureKaryawanAktif
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof Karyawan && ! $user->is_active) {
            Auth::guard()->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            abort(403, 'Akun dinonaktifkan.');
        }

        return $next($request);
    }
}