<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('judul', 'Koat Coffee') - Sip Happens, Koat Fixes</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-stone-100 text-stone-900 flex flex-col font-sans antialiased">
    {{-- Header Navigasi Atas --}}
    <header class="sticky top-0 z-30 bg-stone-900 text-stone-100 shadow-md">
        <div class="mx-auto flex flex-wrap items-center justify-between gap-3 px-4 py-3 {{ auth()->check() ? 'w-full' : 'max-w-6xl' }}">
            <div class="flex items-center gap-3 md:gap-4 text-sm flex-wrap">
                <a href="{{ auth()->check() ? route('beranda') : route('antrean.index') }}" class="text-lg font-black tracking-tight text-white flex items-center gap-1.5 group">
                    <span class="text-white">KOAT</span>
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-orange-500"></span>
                    <span class="hidden lg:inline-block ml-2 text-xs font-normal text-stone-400 border-l border-stone-700 pl-2">Sip Happens, Koat Fixes</span>
                </a>

                @guest
                    {{-- Navigasi Publik untuk Mode Kiosk PC Kasir --}}
                    <a href="{{ route('antrean.index') }}" class="rounded-lg px-2.5 py-1.5 transition {{ request()->routeIs('antrean.*') ? 'bg-orange-600 text-white font-medium shadow-sm' : 'text-stone-300 hover:bg-stone-800 hover:text-white' }}">Antrean Bar</a>
                    <a href="{{ route('absen.index') }}" class="rounded-lg px-2.5 py-1.5 transition {{ request()->routeIs('absen.*') ? 'bg-orange-600 text-white font-medium shadow-sm' : 'text-stone-300 hover:bg-stone-800 hover:text-white' }}">Absen Kiosk</a>
                    <a href="{{ route('izin.index') }}" class="rounded-lg px-2.5 py-1.5 transition {{ request()->routeIs('izin.*') ? 'bg-orange-600 text-white font-medium shadow-sm' : 'text-stone-300 hover:bg-stone-800 hover:text-white' }}">Izin Pulang Awal</a>
                    <a href="{{ route('sejawat.index') }}" class="rounded-lg px-2.5 py-1.5 transition {{ request()->routeIs('sejawat.index') ? 'bg-orange-600 text-white font-medium shadow-sm' : 'text-stone-300 hover:bg-stone-800 hover:text-white' }}">Penilaian Sejawat</a>
                @else
                    {{-- Menu Navigasi Utama di Header sesuai Peran --}}
                    @if (auth()->user()->punyaPeran('kasir'))
                        <a href="{{ route('kasir.index') }}" class="rounded-lg px-3 py-1.5 transition {{ request()->routeIs('kasir.*') ? 'bg-orange-600 text-white font-semibold shadow-sm' : 'text-stone-300 hover:bg-stone-800 hover:text-white' }}">
                            Kasir POS
                        </a>
                    @endif

                    @if (auth()->user()->punyaPeran('manajer'))
                        <a href="{{ route('penilaian.index') }}" class="rounded-lg px-3 py-1.5 transition {{ request()->routeIs('penilaian.*') ? 'bg-orange-600 text-white font-semibold shadow-sm' : 'text-stone-300 hover:bg-stone-800 hover:text-white' }}">
                            Penilaian & SAW
                        </a>
                        <a href="{{ route('kategori.index') }}" class="rounded-lg px-3 py-1.5 transition {{ request()->routeIs('kategori.*') ? 'bg-orange-600 text-white font-semibold shadow-sm' : 'text-stone-300 hover:bg-stone-800 hover:text-white' }}">
                            Kategori Remake/Void
                        </a>
                    @endif

                    @if (auth()->user()->punyaPeran('admin'))
                        <a href="{{ route('admin.jadwal.index') }}" class="rounded-lg px-3 py-1.5 transition {{ request()->routeIs('admin.jadwal.*') ? 'bg-orange-600 text-white font-semibold shadow-sm' : 'text-stone-300 hover:bg-stone-800 hover:text-white' }}">
                            Shift & Jadwal
                        </a>
                        <a href="{{ route('sejawat.audit') }}" class="rounded-lg px-3 py-1.5 transition {{ request()->routeIs('sejawat.audit') ? 'bg-orange-600 text-white font-semibold shadow-sm' : 'text-stone-300 hover:bg-stone-800 hover:text-white' }}">
                            Audit Sejawat
                        </a>
                        <a href="{{ route('kategori.index') }}" class="rounded-lg px-3 py-1.5 transition {{ request()->routeIs('kategori.*') ? 'bg-orange-600 text-white font-semibold shadow-sm' : 'text-stone-300 hover:bg-stone-800 hover:text-white' }}">
                            Kategori Remake/Void
                        </a>
                    @endif
                @endguest
            </div>

            <div class="flex items-center gap-3 text-sm">
                @auth
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-orange-600 text-xs font-bold text-white shadow-sm">
                            {{ strtoupper(substr(auth()->user()->nama, 0, 1)) }}
                        </span>
                        <span class="text-stone-300 text-xs hidden sm:inline">
                            <strong class="text-white">{{ auth()->user()->nama }}</strong>
                            <span class="text-stone-400">({{ auth()->user()->jabatan?->nama }})</span>
                        </span>
                    </div>
                    <form method="POST" action="{{ route('keluar') }}" class="inline">
                        @csrf
                        <button type="submit" class="rounded-lg bg-stone-800 border border-stone-700 px-3 py-1.5 text-xs text-stone-200 hover:bg-stone-700 transition">Keluar</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="rounded-lg bg-orange-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-orange-500 shadow-sm transition">Masuk Staf</a>
                @endauth
            </div>
        </div>
    </header>

    {{-- Struktur Konten: Sidebar + Main Area saat Login, atau Full Width saat Guest --}}
    @auth
        <div class="flex flex-col md:flex-row flex-1">
            {{-- Sidebar Navigasi Pendukung --}}
            <aside class="w-full md:w-64 bg-white border-b md:border-b-0 md:border-r border-stone-200 p-4 shrink-0 shadow-sm">
                <div class="mb-3 px-2 text-xs font-bold uppercase tracking-wider text-stone-400 flex items-center justify-between">
                    <span>Menu Layanan</span>
                    <span class="w-1.5 h-1.5 rounded-full bg-orange-500"></span>
                </div>
                <nav class="space-y-1 text-sm">
                    {{-- Antrean Bar: tampil di sidebar untuk Admin, Manajer, dan Barista (kasir fokus di kasir) --}}
                    @if (!auth()->user()->punyaPeran('kasir'))
                        <a href="{{ route('antrean.index') }}"
                           class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('antrean.*') ? 'bg-orange-600 text-white font-medium shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                            </svg>
                            <span>Antrean Bar</span>
                        </a>
                    @endif

                    {{-- Absen Kiosk --}}
                    <a href="{{ route('absen.index') }}"
                       class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('absen.*') ? 'bg-orange-600 text-white font-medium shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <span>Absen Kiosk</span>
                    </a>

                    {{-- Izin Pulang Awal --}}
                    <a href="{{ route('izin.index') }}"
                       class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('izin.*') ? 'bg-orange-600 text-white font-medium shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                        </svg>
                        <span>Izin Pulang Awal</span>
                    </a>

                    {{-- Penilaian Sejawat --}}
                    <a href="{{ route('sejawat.index') }}"
                       class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('sejawat.index') ? 'bg-orange-600 text-white font-medium shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                        </svg>
                        <span>Penilaian Sejawat</span>
                    </a>

                    {{-- Dashboard Kinerja --}}
                    <a href="{{ route('kinerja.index') }}"
                       class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('kinerja.*') ? 'bg-orange-600 text-white font-medium shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                        </svg>
                        <span>Dashboard Kinerja</span>
                    </a>
                </nav>
            </aside>

            {{-- Area Konten Utama --}}
            <main class="flex-1 min-w-0 p-4 md:p-6 lg:p-8">
                <div class="mx-auto max-w-6xl">
                    <x-pesan-kilat />
                    @yield('isi')
                </div>
            </main>
        </div>
    @else
        {{-- Area Konten untuk Tamu / Mode Publik --}}
        <main class="mx-auto max-w-6xl px-4 py-6 w-full flex-1">
            <x-pesan-kilat />
            @yield('isi')
        </main>
    @endauth
</body>
</html>
