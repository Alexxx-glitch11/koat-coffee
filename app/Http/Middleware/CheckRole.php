<?php

namespace App\Http\Middleware;

use App\Models\Jabatan;
use App\Models\Karyawan;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemakaian: ->middleware(['auth', 'peran:admin,manajer'])
 * Peran dicocokkan dengan jabatan.kode, bukan jabatan.nama.
 * Tanpa daftar peran, semua orang ditolak.
 */
class CheckRole
{
    public function handle(Request $request, Closure $next, string ...$peran): Response
    {
        $user = $request->user();

        if (! $user instanceof Karyawan) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        $lolos = $user->punyaPeran(...$peran)
            || (in_array(Jabatan::KODE_KASIR, $peran, true) && $user->bisaAksesKasir());

        if (! $lolos) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }
}