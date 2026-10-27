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
    @auth
        <header class="bg-stone-900 text-stone-100">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
                <a href="{{ route('beranda') }}" class="font-semibold">Koat Cafe</a>
                <div class="flex items-center gap-4 text-sm">
                    <span>{{ auth()->user()->nama }} ({{ auth()->user()->jabatan?->nama }})</span>
                    <form method="POST" action="{{ route('keluar') }}">
                        @csrf
                        <button type="submit" class="rounded bg-stone-700 px-3 py-1 hover:bg-stone-600">Keluar</button>
                    </form>
                </div>
            </div>
        </header>
    @endauth

    <main class="mx-auto max-w-6xl px-4 py-6">
        <x-pesan-kilat />
        @yield('isi')
    </main>
</body>
</html>
