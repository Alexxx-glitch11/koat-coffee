<?php

namespace App\Http\Middleware;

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

        if (! $user instanceof Karyawan || ! $user->punyaPeran(...$peran)) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }
}