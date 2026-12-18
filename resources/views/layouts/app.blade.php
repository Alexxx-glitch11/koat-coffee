<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <script>
    (function () {
        try {
            var cs = localStorage.getItem('color-scheme');
            if (cs === 'light' || cs === 'dark') {
                document.querySelector('meta[name="color-scheme"]').content = cs;
            }
        } catch (e) {}
    })();
    </script>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('judul', 'Koat Coffee') - KOAT Coffee System</title>
    <link rel="icon" type="image/png" href="{{ asset('images/koat/koat-logo-mark.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/koat/koat-logo-mark.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Caveat+Brush&family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak] { display: none !important; }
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
<body class="min-h-dvh bg-[#fff0e6] text-[#4d3023] font-sans antialiased" x-data="{ sidebarBuka: true, mobileSidebarBuka: false }">

@hasSection('full_canvas')
    <div class="fixed top-4 right-4 z-50">
        <x-pengaturan-tampilan id-suffix="login" />
    </div>
    @if (\App\Models\Karyawan::query()->where('nama', 'like', '% [SIMULASI]')->exists())
        <div role="status" class="relative z-50 bg-amber-500 text-stone-950 px-4 py-2 text-center text-xs font-extrabold tracking-wide border-b border-amber-600 shadow-sm">
            {{ 'DATA SIMULASI: data pada sistem ini adalah contoh, bukan data kafe.' }}
        </div>
    @endif
    @yield('isi')
@else
    @auth
        <div class="relative flex min-h-dvh bg-[#fff0e6] overflow-x-clip">
            {{-- Latar belakang gelombang oranye organik --}}
            <img src="{{ asset('images/koat/dashboard-waves-bg.svg') }}"
                 alt=""
                 aria-hidden="true"
                 class="pointer-events-none select-none fixed inset-0 h-full w-full object-cover z-0" />

            {{-- Backdrop mobile --}}
            <div x-show="mobileSidebarBuka"
                 x-cloak
                 @click="mobileSidebarBuka = false"
                 class="fixed inset-0 z-30 bg-[#4d3023]/30 backdrop-blur-xs lg:hidden"></div>

            {{-- SIDEBAR KIRI --}}
            <aside class="fixed inset-y-0 left-0 z-40 flex flex-col w-[274px] -translate-x-full lg:translate-x-0 bg-[#fffcf9] border-r border-[#efe3da] transition-all duration-300 shadow-[4px_0_24px_rgba(99,56,31,0.06)] overflow-hidden"
                   :class="[
                       sidebarBuka ? 'lg:w-[274px]' : 'lg:w-20',
                       mobileSidebarBuka ? '!translate-x-0' : ''
                   ]">

                {{-- Gelombang oranye di puncak sidebar --}}
                <img src="{{ asset('images/koat/sidebar-top-wave.svg') }}"
                     alt=""
                     aria-hidden="true"
                     class="pointer-events-none select-none absolute left-0 top-0 w-[274px] h-[262px] max-w-none z-0" />

                {{-- Header Sidebar: Logo Brand KOAT --}}
                <div class="relative z-10 flex flex-col items-center justify-center px-4 pb-3 transition-all duration-200"
                     :class="sidebarBuka ? 'pt-20' : 'pt-14'">
                    <a href="{{ route('beranda') }}" class="flex flex-col items-center text-center group">
                        <img src="{{ asset('images/koat/koat-logo-mark.png') }}"
                             alt="KOAT Coffee"
                             class="transition-all duration-200 object-contain"
                             :class="sidebarBuka ? 'h-16 w-auto' : 'h-10 w-auto'" />
                        <div class="mt-1.5 flex flex-col items-center transition-opacity duration-200" x-show="sidebarBuka" x-transition>
                            <span class="text-2xl font-extrabold tracking-tight text-[#b84b0a] leading-none">KOAT</span>
                            <span class="text-[11px] font-bold text-[#777a80] tracking-widest uppercase mt-1">Coffee System</span>
                        </div>
                    </a>
                </div>

                <div class="relative z-10 mx-6 h-px bg-[#eae2dd]" x-show="sidebarBuka"></div>

                {{-- Navigasi Menu Sidebar --}}
                <div class="relative z-10 flex-1 overflow-y-auto px-4 pt-4 pb-8 space-y-5">
                    {{-- Bagian Menu Utama --}}
                    <div>
                        <div class="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-[#85868a]" x-show="sidebarBuka" x-transition>
                            {{ __('Menu Utama') }}
                        </div>

                        <nav class="space-y-1">
                            {{-- Beranda --}}
                            <a href="{{ route('beranda') }}"
                               title="{{ __('Beranda') }}"
                               class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('beranda') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                                </svg>
                                <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Beranda') }}</span>
                            </a>

                            {{-- Kasir POS (Kasir atau Barista Rolling) --}}
                            @if (auth()->user()->bisaAksesKasir())
                                <a href="{{ route('kasir.index') }}"
                                   title="{{ __('Kasir POS') }}"
                                   class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('kasir.*') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                    <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                                    </svg>
                                    <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Kasir POS') }}</span>
                                </a>
                            @endif

                            {{-- Catat Remake (Kasir atau Barista Rolling) --}}
                            @if (auth()->user()->bisaAksesKasir())
                                <a href="{{ route('remake.index') }}"
                                   title="{{ __('Remake') }}"
                                   class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('remake.*') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                    <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                    </svg>
                                    <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Remake') }}</span>
                                </a>
                            @endif

                            {{-- Menu Manajerial: Penilaian & SAW (Khusus Manajer) --}}
                            @if (auth()->user()->punyaPeran('manajer'))
                                <a href="{{ route('penilaian.index') }}"
                                   title="{{ __('Penilaian & SAW') }}"
                                   class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('penilaian.*') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                    <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                                    </svg>
                                    <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Penilaian & SAW') }}</span>
                                </a>
                            @endif

                            {{-- Menu Admin & Manajer: Kategori Remake/Void --}}
                            @if (auth()->user()->punyaPeran('admin', 'manajer'))
                                <a href="{{ route('kategori.index') }}"
                                   title="{{ __('Kategori Remake/Void') }}"
                                   class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('kategori.*') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                    <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                                    </svg>
                                    <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Kategori Remake/Void') }}</span>
                                </a>
                            @endif

                            {{-- Menu Admin & Manajer: Kelola Karyawan (Manajer terbatas Kasir & Barista) --}}
                            @if (auth()->user()->punyaPeran('admin', 'manajer'))
                                <a href="{{ route('admin.karyawan.index') }}"
                                   title="{{ __('Karyawan') }}"
                                   class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('admin.karyawan.*') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                    <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    </svg>
                                    <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Karyawan') }}</span>
                                </a>
                            @endif

                            {{-- Menu Khusus Admin: Shift & Jadwal, Menu, dan Audit Sejawat --}}
                            @if (auth()->user()->punyaPeran('admin'))
                                <a href="{{ route('admin.jadwal.index') }}"
                                   title="{{ __('Shift & Jadwal') }}"
                                   class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('admin.jadwal.*') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                    <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    </svg>
                                    <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Shift & Jadwal') }}</span>
                                </a>
                                <a href="{{ route('admin.menu.index') }}"
                                   title="{{ __('Menu') }}"
                                   class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('admin.menu.*') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                    <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                                    </svg>
                                    <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Menu') }}</span>
                                </a>
                                <a href="{{ route('sejawat.audit') }}"
                                   title="{{ __('Audit Sejawat') }}"
                                   class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('sejawat.audit') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                    <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                                    </svg>
                                    <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Audit Sejawat') }}</span>
                                </a>
                            @endif
                            {{-- Menu Admin & Manajer: Verifikasi Izin Pulang Awal --}}
                            @if (auth()->user()->punyaPeran('admin', 'manajer'))
                                <a href="{{ route('izin.index') }}"
                                   title="{{ __('Verifikasi Izin') }}"
                                   class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('izin.*') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                    <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Verifikasi Izin') }}</span>
                                </a>
                            @endif

                            {{-- Dashboard Kinerja untuk Manajer --}}
                            @if (auth()->user()->punyaPeran('manajer'))
                                <a href="{{ route('kinerja.index') }}"
                                   title="{{ __('Dashboard Kinerja') }}"
                                   class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('kinerja.*') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                    <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                                    </svg>
                                    <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Dashboard Kinerja') }}</span>
                                </a>
                            @endif
                        </nav>
                    </div>

                    {{-- Bagian Menu Layanan Kiosk & Kinerja (Hanya Barista & Kasir) --}}
                    @if (auth()->user()->punyaPeran('barista', 'kasir'))
                        <div>
                            <div class="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-[#85868a]" x-show="sidebarBuka" x-transition>
                                {{ __('Layanan Kiosk') }}
                            </div>

                            <nav class="space-y-1">
                                {{-- Antrean Bar --}}
                                <a href="{{ route('antrean.index') }}"
                                   title="{{ __('Antrean Bar') }}"
                                   class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('antrean.*') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                    <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                                    </svg>
                                    <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Antrean Bar') }}</span>
                                </a>

                                {{-- Absen Kiosk --}}
                                <a href="{{ route('absen.index') }}"
                                   title="{{ __('Absen Kiosk') }}"
                                   class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('absen.*') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                    <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Absen Kiosk') }}</span>
                                </a>

                                {{-- Izin Pulang Awal --}}
                                <a href="{{ route('izin.index') }}"
                                   title="{{ __('Izin Pulang Awal') }}"
                                   class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('izin.*') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                    <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                                    </svg>
                                    <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Izin Pulang Awal') }}</span>
                                </a>

                                {{-- Penilaian Sejawat --}}
                                <a href="{{ route('sejawat.index') }}"
                                   title="{{ __('Penilaian Sejawat') }}"
                                   class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('sejawat.index') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                    <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                                    </svg>
                                    <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Penilaian Sejawat') }}</span>
                                </a>

                                {{-- Dashboard Kinerja --}}
                                <a href="{{ route('kinerja.index') }}"
                                   title="{{ __('Dashboard Kinerja') }}"
                                   class="flex items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold transition {{ request()->routeIs('kinerja.*') ? 'bg-[#ff820c] text-white shadow-[0_4px_12px_rgba(255,130,12,0.3)]' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">
                                    <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                                    </svg>
                                    <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Dashboard Kinerja') }}</span>
                                </a>
                            </nav>
                        </div>
                    @endif
                </div>

                {{-- Watermark gelas KOAT lembut di bagian bawah sidebar --}}
                <img src="{{ asset('images/koat/koat-iced-coffee-cup.png') }}"
                     alt=""
                     aria-hidden="true"
                     x-show="sidebarBuka"
                     class="pointer-events-none select-none absolute -bottom-2 left-8 w-56 opacity-25 z-0" />

                {{-- Footer Sidebar: Tombol Keluar --}}
                <div class="relative z-10 p-4 bg-[#fffcf9]/90 border-t border-[#f3e8df]">
                    <form method="POST" action="{{ route('keluar') }}">
                        @csrf
                        <button type="submit"
                                title="{{ __('Keluar') }}"
                                class="flex w-full items-center gap-3 rounded-[26px] px-3.5 py-2.5 text-sm font-semibold text-[#e52828] hover:bg-red-50 transition cursor-pointer">
                            <svg class="nav-icon text-[#e52828]" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                            </svg>
                            <span x-show="sidebarBuka" x-transition class="truncate">{{ __('Keluar') }}</span>
                        </button>
                    </form>
                </div>
            </aside>

            {{-- AREA KANAN: FLOATING PILL TOP BAR + MAIN CONTENT --}}
            <div class="relative z-10 flex-1 flex flex-col min-w-0 transition-all duration-300"
                 :class="sidebarBuka ? 'lg:ml-[274px]' : 'lg:ml-20'">

                @if (\App\Models\Karyawan::query()->where('nama', 'like', '% [SIMULASI]')->exists())
                    <div role="status" class="bg-amber-500 text-stone-950 px-4 py-2 text-center text-xs font-extrabold tracking-wide border-b border-amber-600 shadow-sm">
                        {{ 'DATA SIMULASI: data pada sistem ini adalah contoh, bukan data kafe.' }}
                    </div>
                @endif

                {{-- Floating Pill Top Bar Header --}}
                <header class="sticky top-0 z-30 px-3 sm:px-4 md:px-7 pt-3 sm:pt-4 pb-2 min-w-0">
                    <div class="mx-auto max-w-6xl min-w-0 w-full rounded-[42px] bg-[#fffdfb] px-3 sm:px-4 py-2 sm:py-2.5 flex items-center justify-between gap-2 sm:gap-3 shadow-[0_6px_20px_rgba(239,216,199,0.55)] border border-[#f5e7dc]">
                        <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                            {{-- Tombol Toggle Sidebar Mobile --}}
                            <button type="button"
                                    @click="mobileSidebarBuka = !mobileSidebarBuka"
                                    class="lg:hidden flex items-center justify-center w-9 h-9 rounded-full bg-[#fff9f4] text-[#4d3023] hover:bg-[#fff0e6] transition"
                                    title="Buka Menu">
                                <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                                </svg>
                            </button>

                            {{-- Tombol Toggle Sidebar Desktop --}}
                            <button type="button"
                                    @click="sidebarBuka = !sidebarBuka"
                                    class="hidden lg:flex items-center justify-center w-9 h-9 rounded-full bg-[#fff9f4] text-[#4d3023] hover:bg-[#fff0e6] transition cursor-pointer"
                                    title="Buka/Tutup Sidebar">
                                <svg class="nav-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                                </svg>
                            </button>

                            <div class="flex items-center gap-2 min-w-0 pl-1">
                                <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                                <span class="text-[11px] font-bold uppercase tracking-wider text-[#85868a] hidden sm:inline shrink-0">{{ __('Portal Operasional') }}</span>
                                <span class="text-[#d5c5b8] hidden sm:inline">&middot;</span>
                                <h1 class="text-xs sm:text-sm font-bold text-[#4d3023] truncate">@yield('judul', 'Koat Coffee')</h1>
                            </div>
                        </div>

                        {{-- Tanggal, Pengaturan Tampilan & Info Profil Staf --}}
                        <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                            <x-pengaturan-tampilan id-suffix="portal" />

                            <div class="hidden xl:flex items-center gap-2 text-xs font-medium text-[#5f5f62]">
                                <svg class="h-4 w-4 text-[#85868a]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                                <span>{{ now()->translatedFormat('D, d M Y • H:i') }}</span>
                            </div>

                            <div class="hidden xl:block h-5 w-px bg-[#e8d8cc]"></div>

                            <div class="flex items-center gap-2 bg-[#fff9f4] border border-[#f5e7dc] rounded-full px-2.5 sm:px-3 py-1 min-w-0">
                                <span class="flex items-center justify-center w-7 h-7 shrink-0 rounded-full bg-[#ff820c] text-xs font-extrabold text-white">
                                    {{ strtoupper(substr(auth()->user()->nama, 0, 1)) }}
                                </span>
                                <div class="text-left text-xs pr-0.5 sm:pr-1 min-w-0">
                                    <strong class="text-[#4d3023] font-bold block leading-none max-w-[96px] sm:max-w-none truncate">{{ auth()->user()->nama }}</strong>
                                    <span class="text-[10px] text-[#f56a00] font-bold uppercase tracking-wider block max-w-[96px] sm:max-w-none truncate">{{ auth()->user()->jabatan?->nama }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </header>

                {{-- Main Content Area --}}
                <main class="flex-1 min-w-0 px-3 sm:px-4 pb-8 pt-3 md:px-7">
                    <div class="mx-auto max-w-6xl min-w-0 w-full">
                        <x-pesan-kilat />
                        @yield('isi')
                    </div>
                </main>
            </div>
        </div>
    @else
        {{-- LAYOUT UNTUK GUEST / KIOSK PUBLIK TANPA LOGIN --}}
        <div class="relative min-h-dvh bg-[#fff0e6] overflow-x-clip">
            <img src="{{ asset('images/koat/dashboard-waves-bg.svg') }}"
                 alt=""
                 aria-hidden="true"
                 class="pointer-events-none select-none fixed inset-0 h-full w-full object-cover z-0" />

            @if (\App\Models\Karyawan::query()->where('nama', 'like', '% [SIMULASI]')->exists())
                <div role="status" class="relative z-40 bg-amber-500 text-stone-950 px-4 py-2 text-center text-xs font-extrabold tracking-wide border-b border-amber-600 shadow-sm">
                    {{ 'DATA SIMULASI: data pada sistem ini adalah contoh, bukan data kafe.' }}
                </div>
            @endif

            <header class="sticky top-0 z-30 px-4 pt-4 pb-2">
                <div class="mx-auto max-w-6xl rounded-[42px] bg-[#fffdfb] px-5 py-2.5 flex flex-wrap items-center justify-between gap-3 shadow-[0_6px_20px_rgba(239,216,199,0.55)] border border-[#f5e7dc]">
                    <a href="{{ route('antrean.index') }}" class="flex items-center gap-2.5">
                        <img src="{{ asset('images/koat/koat-logo-mark.png') }}" alt="KOAT Coffee" class="h-9 w-auto object-contain" />
                        <div class="flex flex-col">
                            <span class="text-base font-extrabold tracking-tight text-[#b84b0a] leading-none">KOAT</span>
                            <span class="text-[10px] font-bold text-[#777a80] uppercase tracking-wider">Coffee System</span>
                        </div>
                    </a>

                    <div class="flex flex-wrap items-center gap-1.5 sm:gap-2 text-xs sm:text-sm font-semibold">
                        <a href="{{ route('antrean.index') }}" class="rounded-full px-3.5 py-1.5 transition {{ request()->routeIs('antrean.*') ? 'bg-[#ff820c] text-white shadow-sm' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">{{ __('Antrean Bar') }}</a>
                        <a href="{{ route('absen.index') }}" class="rounded-full px-3.5 py-1.5 transition {{ request()->routeIs('absen.*') ? 'bg-[#ff820c] text-white shadow-sm' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">{{ __('Absen Kiosk') }}</a>
                        <a href="{{ route('izin.index') }}" class="rounded-full px-3.5 py-1.5 transition {{ request()->routeIs('izin.*') ? 'bg-[#ff820c] text-white shadow-sm' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">{{ __('Izin Pulang Awal') }}</a>
                        <a href="{{ route('sejawat.index') }}" class="rounded-full px-3.5 py-1.5 transition {{ request()->routeIs('sejawat.index') ? 'bg-[#ff820c] text-white shadow-sm' : 'text-[#343233] hover:bg-[#fff0e6] hover:text-[#b84b0a]' }}">{{ __('Penilaian Sejawat') }}</a>
                        <a href="{{ route('login') }}" class="rounded-full bg-[#ff7900] px-4 py-1.5 text-xs font-bold text-white hover:bg-[#e56d00] shadow-sm transition">{{ __('Masuk Staf') }}</a>
                        <x-pengaturan-tampilan id-suffix="kiosk" />
                    </div>
                </div>
            </header>

            <main class="relative z-10 mx-auto max-w-6xl px-4 py-5">
                <x-pesan-kilat />
                @yield('isi')
            </main>
        </div>
    @endauth
@endif

<script>
window.koatToggleTheme = function () {
    var meta = document.querySelector('meta[name="color-scheme"]');
    if (!meta) return;
    var sysDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
    var stored = null;
    try { stored = localStorage.getItem('color-scheme'); } catch (e) {}
    var current = (stored === 'light' || stored === 'dark') ? stored : (sysDark ? 'dark' : 'light');
    var target = current === 'dark' ? 'light' : 'dark';
    var sys = sysDark ? 'dark' : 'light';
    try {
        if (target === sys) {
            localStorage.removeItem('color-scheme');
            meta.content = 'light dark';
        } else {
            localStorage.setItem('color-scheme', target);
            meta.content = target;
        }
    } catch (e) {
        meta.content = target;
    }
};
window.addEventListener('storage', function (e) {
    if (e.key !== 'color-scheme') return;
    var meta = document.querySelector('meta[name="color-scheme"]');
    if (!meta) return;
    meta.content = (e.newValue === 'light' || e.newValue === 'dark') ? e.newValue : 'light dark';
});
</script>
</body>
</html>
