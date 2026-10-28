<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('judul', 'Koat Cafe') - Koat Cafe</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-stone-100 text-stone-900">
    <header class="bg-stone-900 text-stone-100">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3">
            <div class="flex items-center gap-4 text-sm">
                <a href="{{ auth()->check() ? route('beranda') : route('antrean.index') }}" class="text-base font-semibold">Koat Cafe</a>
                <a href="{{ route('antrean.index') }}" class="rounded px-2 py-1 hover:bg-stone-700">Antrean Bar</a>
                <a href="{{ route('absen.index') }}" class="rounded px-2 py-1 hover:bg-stone-700">Absen Kiosk</a>
                <a href="{{ route('izin.index') }}" class="rounded px-2 py-1 hover:bg-stone-700">Izin Pulang Awal</a>
                <a href="{{ route('sejawat.index') }}" class="rounded px-2 py-1 hover:bg-stone-700">Penilaian Sejawat</a>
                @auth
                    <a href="{{ route('kinerja.index') }}" class="rounded px-2 py-1 hover:bg-stone-700">Dashboard Kinerja</a>
                    @if (auth()->user()->punyaPeran('kasir'))
                        <a href="{{ route('kasir.index') }}" class="rounded px-2 py-1 hover:bg-stone-700">Kasir</a>
                    @endif
                    @if (auth()->user()->punyaPeran('manajer'))
                        <a href="{{ route('penilaian.index') }}" class="rounded px-2 py-1 hover:bg-stone-700">Penilaian & SAW</a>
                    @endif
                    @if (auth()->user()->punyaPeran('admin', 'manajer'))
                        <a href="{{ route('kategori.index') }}" class="rounded px-2 py-1 hover:bg-stone-700">Kategori Remake/Void</a>
                    @endif
                    @if (auth()->user()->punyaPeran('admin'))
                        <a href="{{ route('admin.jadwal.index') }}" class="rounded px-2 py-1 hover:bg-stone-700">Shift & Jadwal</a>
                        <a href="{{ route('sejawat.audit') }}" class="rounded px-2 py-1 hover:bg-stone-700">Audit Sejawat</a>
                    @endif
                @endauth
            </div>
            <div class="flex items-center gap-4 text-sm">
                @auth
                    <span>{{ auth()->user()->nama }} ({{ auth()->user()->jabatan?->nama }})</span>
                    <form method="POST" action="{{ route('keluar') }}">
                        @csrf
                        <button type="submit" class="rounded bg-stone-700 px-3 py-1 hover:bg-stone-600">Keluar</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="rounded bg-stone-700 px-3 py-1 hover:bg-stone-600">Masuk</a>
                @endauth
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 py-6">
        <x-pesan-kilat />
        @yield('isi')
    </main>
</body>
</html>
