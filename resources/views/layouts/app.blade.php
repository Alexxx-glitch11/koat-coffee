<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('judul', 'Koat Coffee') - Sip Happens, Koat Fixes</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        /* Pengaman mutlak agar SVG tidak pernah melar melebihi ukuran yang ditentukan */
        svg.nav-icon {
            width: 20px !important;
            height: 20px !important;
            min-width: 20px !important;
            min-height: 20px !important;
            max-width: 20px !important;
            max-height: 20px !important;
            flex-shrink: 0 !important;
        }
    </style>
</head>
<body class="min-h-screen bg-stone-100 text-stone-900 font-sans antialiased" x-data="{ sidebarBuka: true, mobileSidebarBuka: false }">

@auth
    <div class="flex min-h-screen">
        {{-- SIDEBAR KIRI --}}
        <aside class="fixed inset-y-0 left-0 z-40 flex flex-col bg-white border-r border-stone-200 transition-all duration-300 shadow-sm"
               :class="sidebarBuka ? 'w-64' : 'w-20'"
               class="w-64">

            {{-- Header Sidebar: Logo Brand --}}
            <div class="flex items-center justify-between px-4 h-16 border-b border-stone-100">
                <a href="{{ route('beranda') }}" class="flex items-center gap-2 overflow-hidden">
                    <span class="flex items-center justify-center w-9 h-9 rounded-xl bg-orange-600 text-white font-black text-lg shrink-0 shadow-sm">
                        K
                    </span>
                    <div class="flex flex-col transition-opacity duration-200" x-show="sidebarBuka" x-transition>
                        <span class="text-base font-black tracking-tight text-stone-900 leading-none">KOAT<span class="text-orange-600">.</span></span>
                        <span class="text-[10px] font-bold text-stone-400 tracking-wider uppercase mt-0.5">Coffee System</span>
                    </div>
                </a>
            </div>

            {{-- Navigasi Menu Sidebar --}}
            <div class="flex-1 overflow-y-auto px-3 py-4 space-y-6">
                {{-- Bagian Menu Utama --}}
                <div>
                    <div class="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-stone-400" x-show="sidebarBuka" x-transition>
                        Menu Utama
                    </div>

                    <nav class="space-y-1">
                        {{-- Beranda --}}
                        <a href="{{ route('beranda') }}"
                           title="Beranda"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('beranda') ? 'bg-orange-600 text-white shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                            <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                            </svg>
                            <span x-show="sidebarBuka" x-transition class="truncate">Beranda</span>
                        </a>

                        {{-- Kasir POS (Khusus Kasir) --}}
                        @if (auth()->user()->punyaPeran('kasir'))
                            <a href="{{ route('kasir.index') }}"
                               title="Kasir POS"
                               class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('kasir.*') ? 'bg-orange-600 text-white shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                                <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                                </svg>
                                <span x-show="sidebarBuka" x-transition class="truncate">Kasir POS</span>
                            </a>
                        @endif

                        {{-- Catat Remake (Khusus Kasir & Manajer) --}}
                        @if (auth()->user()->punyaPeran('kasir', 'manajer'))
                            <a href="{{ route('remake.index') }}"
                               title="Remake"
                               class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('remake.*') ? 'bg-orange-600 text-white shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                                <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                </svg>
                                <span x-show="sidebarBuka" x-transition class="truncate">Remake</span>
                            </a>
                        @endif

                        {{-- Menu Manajerial: Penilaian & SAW (Khusus Manajer) --}}
                        @if (auth()->user()->punyaPeran('manajer'))
                            <a href="{{ route('penilaian.index') }}"
                               title="Penilaian & SAW"
                               class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('penilaian.*') ? 'bg-orange-600 text-white shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                                <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                                </svg>
                                <span x-show="sidebarBuka" x-transition class="truncate">Penilaian & SAW</span>
                            </a>
                        @endif

                        {{-- Menu Admin & Manajer: Kategori Remake/Void --}}
                        @if (auth()->user()->punyaPeran('admin', 'manajer'))
                            <a href="{{ route('kategori.index') }}"
                               title="Kategori Remake/Void"
                               class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('kategori.*') ? 'bg-orange-600 text-white shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                                <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                                </svg>
                                <span x-show="sidebarBuka" x-transition class="truncate">Kategori Remake/Void</span>
                            </a>
                        @endif

                        {{-- Menu Khusus Admin: Shift & Jadwal, Karyawan, Menu, dan Audit Sejawat --}}
                        @if (auth()->user()->punyaPeran('admin'))
                            <a href="{{ route('admin.jadwal.index') }}"
                               title="Shift & Jadwal"
                               class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('admin.jadwal.*') ? 'bg-orange-600 text-white shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                                <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                                <span x-show="sidebarBuka" x-transition class="truncate">Shift & Jadwal</span>
                            </a>
                            <a href="{{ route('admin.karyawan.index') }}"
                               title="Karyawan"
                               class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('admin.karyawan.*') ? 'bg-orange-600 text-white shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                                <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                                <span x-show="sidebarBuka" x-transition class="truncate">Karyawan</span>
                            </a>
                            <a href="{{ route('admin.menu.index') }}"
                               title="Menu"
                               class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('admin.menu.*') ? 'bg-orange-600 text-white shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                                <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                                </svg>
                                <span x-show="sidebarBuka" x-transition class="truncate">Menu</span>
                            </a>
                            <a href="{{ route('sejawat.audit') }}"
                               title="Audit Sejawat"
                               class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('sejawat.audit') ? 'bg-orange-600 text-white shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                                <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                                </svg>
                                <span x-show="sidebarBuka" x-transition class="truncate">Audit Sejawat</span>
                            </a>
                        @endif
                    </nav>
                </div>

                {{-- Bagian Menu Layanan Kiosk & Kinerja --}}
                <div>
                    <div class="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-stone-400" x-show="sidebarBuka" x-transition>
                        Layanan Kiosk
                    </div>

                    <nav class="space-y-1">
                        {{-- Antrean Bar (Tersedia untuk semua staf termasuk Kasir) --}}
                        <a href="{{ route('antrean.index') }}"
                           title="Antrean Bar"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('antrean.*') ? 'bg-orange-600 text-white shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                            <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                            </svg>
                            <span x-show="sidebarBuka" x-transition class="truncate">Antrean Bar</span>
                        </a>

                        {{-- Absen Kiosk --}}
                        <a href="{{ route('absen.index') }}"
                           title="Absen Kiosk"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('absen.*') ? 'bg-orange-600 text-white shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                            <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span x-show="sidebarBuka" x-transition class="truncate">Absen Kiosk</span>
                        </a>

                        {{-- Izin Pulang Awal --}}
                        <a href="{{ route('izin.index') }}"
                           title="Izin Pulang Awal"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('izin.*') ? 'bg-orange-600 text-white shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                            <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                            </svg>
                            <span x-show="sidebarBuka" x-transition class="truncate">Izin Pulang Awal</span>
                        </a>

                        {{-- Penilaian Sejawat --}}
                        <a href="{{ route('sejawat.index') }}"
                           title="Penilaian Sejawat"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('sejawat.index') ? 'bg-orange-600 text-white shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                            <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                            <span x-show="sidebarBuka" x-transition class="truncate">Penilaian Sejawat</span>
                        </a>

                        {{-- Dashboard Kinerja --}}
                        <a href="{{ route('kinerja.index') }}"
                           title="Dashboard Kinerja"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('kinerja.*') ? 'bg-orange-600 text-white shadow-sm' : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900' }}">
                            <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                            </svg>
                            <span x-show="sidebarBuka" x-transition class="truncate">Dashboard Kinerja</span>
                        </a>
                    </nav>
                </div>
            </div>

            {{-- Footer Sidebar: Tombol Keluar --}}
            <div class="p-3 border-t border-stone-100">
                <form method="POST" action="{{ route('keluar') }}">
                    @csrf
                    <button type="submit"
                            title="Keluar"
                            class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-red-600 hover:bg-red-50 transition">
                        <svg class="nav-icon text-red-600" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                        </svg>
                        <span x-show="sidebarBuka" x-transition class="truncate">Keluar</span>
                    </button>
                </form>
            </div>
        </aside>

        {{-- AREA KANAN: TOP BAR + MAIN CONTENT --}}
        <div class="flex-1 flex flex-col transition-all duration-300"
             :class="sidebarBuka ? 'md:ml-64' : 'md:ml-20'">

            @if (\App\Models\Karyawan::query()->where('nama', 'like', '% [SIMULASI]')->exists())
                <div role="status" class="bg-amber-500 text-stone-950 px-4 py-2 text-center text-xs font-extrabold tracking-wide border-b border-amber-600 shadow-sm">
                    {{ 'DATA SIMULASI: data pada sistem ini adalah contoh, bukan data kafe.' }}
                </div>
            @endif

            {{-- Top Bar Header --}}
            <header class="sticky top-0 z-30 h-16 bg-white border-b border-stone-200 px-4 md:px-6 flex items-center justify-between shadow-sm">
                <div class="flex items-center gap-3">
                    {{-- Tombol Toggle Sidebar --}}
                    <button type="button"
                            @click="sidebarBuka = !sidebarBuka"
                            class="flex items-center justify-center w-9 h-9 rounded-xl border border-stone-200 bg-stone-50 text-stone-600 hover:bg-stone-100 transition shadow-sm"
                            title="Buka/Tutup Sidebar">
                        <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                        </svg>
                    </button>

                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        <span class="text-xs font-bold uppercase tracking-wider text-stone-500 hidden sm:inline">Portal Operasional</span>
                        <span class="text-stone-300 hidden sm:inline">&middot;</span>
                        <h1 class="text-sm font-bold text-stone-900">@yield('judul', 'Koat Coffee')</h1>
                    </div>
                </div>

                {{-- Info Profil Staf --}}
                <div class="flex items-center gap-3">
                    <div class="flex items-center gap-2.5 bg-stone-50 border border-stone-200 rounded-xl px-3 py-1.5">
                        <span class="flex items-center justify-center w-7 h-7 rounded-lg bg-orange-600 text-xs font-black text-white">
                            {{ strtoupper(substr(auth()->user()->nama, 0, 1)) }}
                        </span>
                        <div class="text-left text-xs">
                            <strong class="text-stone-900 font-bold block leading-none">{{ auth()->user()->nama }}</strong>
                            <span class="text-[11px] text-orange-600 font-semibold uppercase tracking-wider">{{ auth()->user()->jabatan?->nama }}</span>
                        </div>
                    </div>
                </div>
            </header>

            {{-- Main Content Area --}}
            <main class="flex-1 p-4 md:p-6 lg:p-8">
                <div class="mx-auto max-w-6xl">
                    <x-pesan-kilat />
                    @yield('isi')
                </div>
            </main>
        </div>
    </div>
@else
    {{-- LAYOUT UNTUK GUEST / KIOSK PUBLIK TANPA LOGIN --}}
    @if (\App\Models\Karyawan::query()->where('nama', 'like', '% [SIMULASI]')->exists())
        <div role="status" class="bg-amber-500 text-stone-950 px-4 py-2 text-center text-xs font-extrabold tracking-wide border-b border-amber-600 shadow-sm">
            {{ 'DATA SIMULASI: data pada sistem ini adalah contoh, bukan data kafe.' }}
        </div>
    @endif

    <header class="sticky top-0 z-30 bg-stone-900 text-stone-100 shadow-md">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
            <a href="{{ route('antrean.index') }}" class="flex items-center gap-2 text-lg font-black tracking-tight text-white">
                <span>KOAT</span>
                <span class="w-2.5 h-2.5 rounded-full bg-orange-600"></span>
                <span class="text-xs font-normal text-stone-400 border-l border-stone-700 pl-2">Sip Happens, Koat Fixes</span>
            </a>

            <div class="flex items-center gap-3 text-sm">
                <a href="{{ route('antrean.index') }}" class="rounded-lg px-2.5 py-1.5 transition {{ request()->routeIs('antrean.*') ? 'bg-orange-600 text-white font-medium shadow-sm' : 'text-stone-300 hover:bg-stone-800 hover:text-white' }}">Antrean Bar</a>
                <a href="{{ route('absen.index') }}" class="rounded-lg px-2.5 py-1.5 transition {{ request()->routeIs('absen.*') ? 'bg-orange-600 text-white font-medium shadow-sm' : 'text-stone-300 hover:bg-stone-800 hover:text-white' }}">Absen Kiosk</a>
                <a href="{{ route('izin.index') }}" class="rounded-lg px-2.5 py-1.5 transition {{ request()->routeIs('izin.*') ? 'bg-orange-600 text-white font-medium shadow-sm' : 'text-stone-300 hover:bg-stone-800 hover:text-white' }}">Izin Pulang Awal</a>
                <a href="{{ route('sejawat.index') }}" class="rounded-lg px-2.5 py-1.5 transition {{ request()->routeIs('sejawat.index') ? 'bg-orange-600 text-white font-medium shadow-sm' : 'text-stone-300 hover:bg-stone-800 hover:text-white' }}">Penilaian Sejawat</a>
                <a href="{{ route('login') }}" class="rounded-lg bg-orange-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-orange-500 shadow-sm transition">Masuk Staf</a>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 py-6">
        <x-pesan-kilat />
        @yield('isi')
    </main>
@endauth

</body>
</html>
