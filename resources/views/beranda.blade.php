@extends('layouts.app')

@section('judul', __('Beranda'))

@section('isi')
    <div class="space-y-7">
        {{-- Hero Greeting + "Good Coffee Good Mood" --}}
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 pt-2">
            <div>
                <h1 class="text-3xl sm:text-4xl md:text-[44px] font-extrabold tracking-tight text-[#4d3023] leading-tight">
                    {{ __('Halo') }}, {{ auth()->user()->nama }}!
                </h1>
                <p class="mt-1.5 text-base sm:text-xl font-normal text-[#85868a]">
                    {{ __('Selamat datang di KOAT Coffee System') }}
                    <span class="mx-1.5 text-[#d5c5b8]">&bull;</span>
                    <span class="font-semibold text-[#b84b0a]">{{ __(auth()->user()->jabatan?->nama ?? 'Staf') }}</span>
                </p>
            </div>

            <div class="relative hidden sm:flex items-center justify-center px-8 py-2 select-none">
                <img src="{{ asset('images/koat/mood-rays-swoosh.svg') }}"
                     alt=""
                     aria-hidden="true"
                     class="pointer-events-none absolute inset-0 h-full w-full object-contain" />
                <div class="relative font-handwriting text-3xl lg:text-4xl leading-tight text-[#f56a00] text-center">
                    <p>Good Coffee</p>
                    <p>Good Mood</p>
                </div>
            </div>
        </div>

        {{-- Pintasan Akses Cepat Sesuai Peran --}}
        <div>
            <h2 class="mb-3 text-sm font-bold uppercase tracking-wider text-[#4d3023]">{{ __('Akses Cepat') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @if (auth()->user()->bisaAksesKasir())
                    <a href="{{ route('kasir.index') }}"
                       class="koat-card group flex items-center justify-between gap-3 p-5 border border-transparent hover:border-[#ff820c]/40 transition">
                        <div class="flex items-center gap-4 min-w-0">
                            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-[#ff820c] text-white shadow-sm">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <span class="block text-base font-semibold text-[#2f2d2c] group-hover:text-[#b84b0a] transition leading-snug">{{ __('Kasir POS') }}</span>
                                <span class="block text-xs text-[#85868a] truncate">{{ __('Transaksi baru') }}</span>
                            </div>
                        </div>
                        <span class="text-xl font-bold text-[#85868a] group-hover:text-[#ff820c] transition">&rsaquo;</span>
                    </a>

                    <a href="{{ route('remake.index') }}"
                       class="koat-card group flex items-center justify-between gap-3 p-5 border border-transparent hover:border-[#ff820c]/40 transition">
                        <div class="flex items-center gap-4 min-w-0">
                            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-[#ff820c] text-white shadow-sm">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <span class="block text-base font-semibold text-[#2f2d2c] group-hover:text-[#b84b0a] transition leading-snug">{{ __('Catat Remake') }}</span>
                                <span class="block text-xs text-[#85868a] truncate">{{ __('Pengulangan pesanan') }}</span>
                            </div>
                        </div>
                        <span class="text-xl font-bold text-[#85868a] group-hover:text-[#ff820c] transition">&rsaquo;</span>
                    </a>
                @endif

                @if (auth()->user()->punyaPeran('manajer'))
                    <a href="{{ route('penilaian.index') }}"
                       class="koat-card group flex items-center justify-between gap-3 p-5 border border-transparent hover:border-[#ff820c]/40 transition">
                        <div class="flex items-center gap-4 min-w-0">
                            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-[#ff820c] text-white shadow-sm">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <span class="block text-base font-semibold text-[#2f2d2c] group-hover:text-[#b84b0a] transition leading-snug">{{ __('Penilaian & SAW') }}</span>
                                <span class="block text-xs text-[#85868a] truncate">{{ __('Evaluasi & DSS') }}</span>
                            </div>
                        </div>
                        <span class="text-xl font-bold text-[#85868a] group-hover:text-[#ff820c] transition">&rsaquo;</span>
                    </a>
                @endif

                @if (auth()->user()->punyaPeran('admin', 'manajer'))
                    <a href="{{ route('kategori.index') }}"
                       class="koat-card group flex items-center justify-between gap-3 p-5 border border-transparent hover:border-[#ff820c]/40 transition">
                        <div class="flex items-center gap-4 min-w-0">
                            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-[#ff820c] text-white shadow-sm">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <span class="block text-base font-semibold text-[#2f2d2c] group-hover:text-[#b84b0a] transition leading-snug">{{ __('Kategori Remake/Void') }}</span>
                                <span class="block text-xs text-[#85868a] truncate">{{ __('Tinjauan alasan') }}</span>
                            </div>
                        </div>
                        <span class="text-xl font-bold text-[#85868a] group-hover:text-[#ff820c] transition">&rsaquo;</span>
                    </a>
                @endif

                @if (auth()->user()->punyaPeran('admin', 'manajer'))
                    <a href="{{ route('admin.karyawan.index') }}"
                       class="koat-card group flex items-center justify-between gap-3 p-5 border border-transparent hover:border-[#ff820c]/40 transition">
                        <div class="flex items-center gap-4 min-w-0">
                            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-[#ff820c] text-white shadow-sm">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <span class="block text-base font-semibold text-[#2f2d2c] group-hover:text-[#b84b0a] transition leading-snug">{{ __('Data Karyawan') }}</span>
                                <span class="block text-xs text-[#85868a] truncate">{{ __('Akun, sandi & PIN') }}</span>
                            </div>
                        </div>
                        <span class="text-xl font-bold text-[#85868a] group-hover:text-[#ff820c] transition">&rsaquo;</span>
                    </a>
                @endif

                @if (auth()->user()->punyaPeran('admin'))
                    <a href="{{ route('admin.jadwal.index') }}"
                       class="koat-card group flex items-center justify-between gap-3 p-5 border border-transparent hover:border-[#ff820c]/40 transition">
                        <div class="flex items-center gap-4 min-w-0">
                            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-[#ff820c] text-white shadow-sm">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <span class="block text-base font-semibold text-[#2f2d2c] group-hover:text-[#b84b0a] transition leading-snug">{{ __('Shift & Jadwal') }}</span>
                                <span class="block text-xs text-[#85868a] truncate">{{ __('Jadwal kerja staf') }}</span>
                            </div>
                        </div>
                        <span class="text-xl font-bold text-[#85868a] group-hover:text-[#ff820c] transition">&rsaquo;</span>
                    </a>

                    <a href="{{ route('admin.menu.index') }}"
                       class="koat-card group flex items-center justify-between gap-3 p-5 border border-transparent hover:border-[#ff820c]/40 transition">
                        <div class="flex items-center gap-4 min-w-0">
                            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-[#ff820c] text-white shadow-sm">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <span class="block text-base font-semibold text-[#2f2d2c] group-hover:text-[#b84b0a] transition leading-snug">{{ __('Data Menu') }}</span>
                                <span class="block text-xs text-[#85868a] truncate">{{ __('Katalog & harga') }}</span>
                            </div>
                        </div>
                        <span class="text-xl font-bold text-[#85868a] group-hover:text-[#ff820c] transition">&rsaquo;</span>
                    </a>

                    <a href="{{ route('sejawat.audit') }}"
                       class="koat-card group flex items-center justify-between gap-3 p-5 border border-transparent hover:border-[#ff820c]/40 transition">
                        <div class="flex items-center gap-4 min-w-0">
                            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-[#ff820c] text-white shadow-sm">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <span class="block text-base font-semibold text-[#2f2d2c] group-hover:text-[#b84b0a] transition leading-snug">{{ __('Audit Sejawat') }}</span>
                                <span class="block text-xs text-[#85868a] truncate">{{ __('Rincian 360°') }}</span>
                            </div>
                        </div>
                        <span class="text-xl font-bold text-[#85868a] group-hover:text-[#ff820c] transition">&rsaquo;</span>
                    </a>
                @endif

                <a href="{{ route('kinerja.index') }}"
                   class="koat-card group flex items-center justify-between gap-3 p-5 border border-transparent hover:border-[#ff820c]/40 transition">
                    <div class="flex items-center gap-4 min-w-0">
                        <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-[#ff820c] text-white shadow-sm">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <span class="block text-base font-semibold text-[#2f2d2c] group-hover:text-[#b84b0a] transition leading-snug">{{ __('Dashboard Kinerja') }}</span>
                            <span class="block text-xs text-[#85868a] truncate">{{ __('Skor & peringkat') }}</span>
                        </div>
                    </div>
                    <span class="text-xl font-bold text-[#85868a] group-hover:text-[#ff820c] transition">&rsaquo;</span>
                </a>
            </div>
        </div>

        {{-- Panel Ringkasan Hari Ini --}}
        <div class="koat-card p-6 sm:p-8">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="h-7 w-2 rounded-full bg-[#ff820c]"></span>
                    <h2 class="text-xl font-bold text-[#4d3023]">{{ __('Ringkasan Hari Ini') }}</h2>
                </div>

                <div class="inline-flex items-center gap-2 rounded-full bg-[#fff9f5] border border-[#f5e7dc] px-4 py-1.5 text-xs sm:text-sm font-medium text-[#373432]">
                    <svg class="h-4 w-4 text-[#85868a]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                    <span>{{ now()->translatedFormat('D, d M Y') }}</span>
                </div>
            </div>

            <div class="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3 lg:divide-x lg:divide-[#e8e0dc]">
                @foreach ($ringkasan as $item)
                    <div class="flex items-center gap-4 min-w-0 {{ $loop->first ? '' : 'lg:pl-6' }}">
                        <span class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-[#ff820c]">
                            @if ($item['ikon'] === 'bag')
                                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
                                </svg>
                            @elseif ($item['ikon'] === 'wallet')
                                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                                </svg>
                            @else
                                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                            @endif
                        </span>
                        <div>
                            <p class="text-sm font-medium text-[#85868a]">{{ __($item['label']) }}</p>
                            <p class="mt-0.5 text-2xl sm:text-3xl font-bold text-[#4d3023]">{{ $item['nilai'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-6 flex items-center justify-center gap-3 text-xs sm:text-sm font-medium text-[#8a8a8d]">
                <span class="h-[3px] w-5 rounded-full bg-[#ff820c]"></span>
                <span>{{ __('Tetap semangat') }}, {{ auth()->user()->nama }}!</span>
                <span class="h-[3px] w-5 rounded-full bg-[#ff820c]"></span>
            </div>
        </div>
    </div>
@endsection
