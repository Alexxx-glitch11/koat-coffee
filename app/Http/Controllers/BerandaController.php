<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class BerandaController extends Controller
{
    /**
     * Halaman awal setelah login. Isinya sengaja minimal; menu per peran ditambah per tahap UI.
     */
    public function __invoke(): View
    {
        return view('beranda');
    }
}
