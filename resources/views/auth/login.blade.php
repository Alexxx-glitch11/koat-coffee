@extends('layouts.app')

@section('judul', 'Masuk Staf')

@section('isi')
    <div class="mx-auto mt-6 sm:mt-12 max-w-md rounded-2xl border border-stone-200 bg-white p-8 shadow-sm">
        <div class="mb-6 text-center">
            <div class="inline-flex items-center gap-1.5 text-2xl font-black tracking-tight text-stone-900">
                <span>KOAT</span>
                <span class="inline-block w-3 h-3 rounded-full bg-orange-600"></span>
            </div>
            <p class="text-xs uppercase font-semibold tracking-wider text-orange-600 mt-0.5">Sip Happens, Koat Fixes</p>
            <h1 class="mt-4 text-xl font-bold text-stone-900">Masuk ke Sistem</h1>
            <p class="mt-1 text-xs text-stone-500">Untuk admin, manajer, dan kasir. Absen, antrean, izin, dan penilaian rekan memakai nama dan PIN.</p>
        </div>

        <form method="POST" action="{{ route('login.proses') }}" class="space-y-4">
            @csrf
            <div>
                <label for="email" class="block text-xs font-semibold text-stone-700 uppercase tracking-wider">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                       placeholder="nama@koat.test"
                       class="mt-1 w-full rounded-lg border border-stone-300 px-3 py-2.5 text-sm focus:border-orange-600 focus:outline-none focus:ring-1 focus:ring-orange-600">
                @error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="password" class="block text-xs font-semibold text-stone-700 uppercase tracking-wider">Kata sandi</label>
                <input id="password" name="password" type="password" required
                       placeholder="••••••••"
                       class="mt-1 w-full rounded-lg border border-stone-300 px-3 py-2.5 text-sm focus:border-orange-600 focus:outline-none focus:ring-1 focus:ring-orange-600">
                @error('password')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="w-full rounded-lg bg-orange-600 py-3 text-sm font-bold text-white hover:bg-orange-500 shadow-sm transition">
                Masuk
            </button>
        </form>

        <div class="mt-6 border-t border-stone-100 pt-4 text-center">
            <p class="text-xs text-stone-500">
                Layar bersama di kasir/bar (Antrean Bar & Absen Kiosk) dapat langsung diakses melalui menu navigasi di atas tanpa login.
            </p>
        </div>
    </div>
@endsection
