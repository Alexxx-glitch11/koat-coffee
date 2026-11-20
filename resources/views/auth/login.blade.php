@extends('layouts.app')

@section('judul', __('Masuk Staf'))
@section('full_canvas', true)

@section('isi')
    <div x-data="{ tampilSandi: false }"
         class="relative h-dvh w-full overflow-hidden bg-[#fff0e3] flex items-center justify-center px-4 py-3 sm:px-6">

        {{-- Latar belakang gelombang oranye organik --}}
        <img src="{{ asset('images/koat/login-waves-bg.svg') }}"
             alt=""
             aria-hidden="true"
             class="pointer-events-none select-none absolute inset-0 h-full w-full object-cover" />

        {{-- Ilustrasi gelas KOAT Coffee di sisi kiri (desktop) --}}
        <div class="pointer-events-none select-none hidden lg:block absolute -left-16 -bottom-8 w-[280px] xl:w-[340px] z-10">
            <img src="{{ asset('images/koat/koat-iced-coffee-cup.png') }}"
                 alt="KOAT Iced Coffee"
                 class="w-full h-auto object-contain drop-shadow-xl" />
        </div>

        {{-- Ilustrasi doodle & aksen gerak di sisi kanan (desktop) --}}
        <div class="pointer-events-none select-none hidden lg:block absolute right-8 top-12 w-[130px] xl:w-[160px] z-10">
            <img src="{{ asset('images/koat/doodle-upper-right.png') }}"
                 alt=""
                 class="w-full h-auto object-contain" />
        </div>
        <div class="pointer-events-none select-none hidden lg:block absolute right-28 xl:right-36 bottom-14 w-[140px] xl:w-[175px] z-10">
            <img src="{{ asset('images/koat/doodle-lower-right.png') }}"
                 alt=""
                 class="w-full h-auto object-contain" />
        </div>
        <div class="pointer-events-none select-none hidden xl:block absolute right-8 bottom-36 w-14 z-10">
            <img src="{{ asset('images/koat/side-motion-accent.svg') }}"
                 alt=""
                 class="w-full h-auto object-contain" />
        </div>

        {{-- Kartu Login Utama --}}
        <div class="relative z-20 w-full max-w-[430px]">
            {{-- Aksen sinar oranye tangan di pojok kiri atas kartu --}}
            <img src="{{ asset('images/koat/rays-accent.svg') }}"
                 alt=""
                 aria-hidden="true"
                 class="pointer-events-none select-none hidden sm:block absolute -left-11 -top-9 w-20 h-20 object-contain" />

            <div class="rounded-[34px] bg-[#fbfbfb] px-6 py-5 sm:px-9 sm:py-6 shadow-[0_10px_28px_rgba(99,56,31,0.15)]">
                {{-- Logo KOAT --}}
                <div class="flex flex-col items-center text-center">
                    <img src="{{ asset('images/koat/koat-logo-mark.png') }}"
                         alt="KOAT Coffee"
                         class="h-14 sm:h-16 w-auto object-contain" />

                    <h1 class="mt-2.5 text-2xl sm:text-[28px] font-extrabold tracking-tight text-[#4b2716] leading-tight">
                        {{ __('Selamat Datang Kembali!') }}
                    </h1>
                    <p class="mt-1 text-xs sm:text-sm font-normal text-[#85888c]">
                        {{ __('Masuk untuk melanjutkan pengalaman KOAT Anda') }}
                    </p>
                </div>

                {{-- Pesan Status / Error Global --}}
                <div class="mt-3">
                    <x-pesan-kilat />
                </div>

                {{-- Form Login --}}
                <form method="POST" action="{{ route('login.proses') }}" class="mt-4 space-y-3">
                    @csrf

                    {{-- Input Email --}}
                    <div>
                        <label for="email" class="sr-only">{{ __('Email') }}</label>
                        <div class="relative flex items-center">
                            <span class="pointer-events-none absolute left-4 text-[#85888c]">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                </svg>
                            </span>
                            <input id="email"
                                   name="email"
                                   type="email"
                                   value="{{ old('email') }}"
                                   autocomplete="username"
                                   spellcheck="false"
                                   required
                                   autofocus
                                   placeholder="{{ __('Email (contoh: nama@koat.test)') }}"
                                   class="w-full rounded-[33px] border-[1.5px] border-[#dddddc] bg-white py-2.5 pl-11 pr-4 text-sm font-medium text-[#4b2716] placeholder-[#85888c] transition focus:border-[#ff7900] focus:outline-none focus:ring-2 focus:ring-[#ff7900]/20" />
                        </div>
                        @error('email')
                            <p class="mt-1 pl-4 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Input Password + Toggle Lihat Sandi --}}
                    <div>
                        <label for="password" class="sr-only">{{ __('Kata sandi') }}</label>
                        <div class="relative flex items-center">
                            <span class="pointer-events-none absolute left-4 text-[#85888c]">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                </svg>
                            </span>
                            <input id="password"
                                   name="password"
                                   :type="tampilSandi ? 'text' : 'password'"
                                   autocomplete="current-password"
                                   required
                                   placeholder="{{ __('Kata sandi') }}"
                                   class="w-full rounded-[33px] border-[1.5px] border-[#dddddc] bg-white py-2.5 pl-11 pr-11 text-sm font-medium text-[#4b2716] placeholder-[#85888c] transition focus:border-[#ff7900] focus:outline-none focus:ring-2 focus:ring-[#ff7900]/20" />
                            <button type="button"
                                    @click="tampilSandi = !tampilSandi"
                                    :aria-label="tampilSandi ? '{{ __('Sembunyikan kata sandi') }}' : '{{ __('Tampilkan kata sandi') }}'"
                                    class="absolute right-3.5 rounded-full p-1 text-[#85888c] hover:bg-[#fff0e6] hover:text-[#ff7900] transition">
                                <svg x-show="!tampilSandi" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                                </svg>
                                <svg x-show="tampilSandi" x-cloak class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                            </button>
                        </div>
                        @error('password')
                            <p class="mt-1 pl-4 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Tombol Login --}}
                    <div class="pt-1">
                        <button type="submit"
                                class="w-full rounded-[33px] bg-[#ff7900] py-2.5 text-sm sm:text-base font-bold text-white shadow-[0_6px_18px_rgba(255,121,0,0.3)] transition hover:bg-[#e56d00] focus:outline-none focus:ring-2 focus:ring-[#ff7900]/50 cursor-pointer">
                            {{ __('Masuk') }}
                        </button>
                    </div>
                </form>

                {{-- Pemisah & Akses Cepat Layar Kiosk --}}
                <div class="mt-4">
                    <div class="flex items-center gap-3">
                        <div class="h-px flex-1 bg-[#d5d3d3]"></div>
                        <span class="text-[11px] font-medium text-[#85888c]">{{ __('atau akses layar kiosk') }}</span>
                        <div class="h-px flex-1 bg-[#d5d3d3]"></div>
                    </div>

                    <div class="mt-2.5 grid grid-cols-2 gap-2 text-xs font-semibold">
                        <a href="{{ route('antrean.index') }}"
                           class="flex items-center justify-center gap-1.5 rounded-full border border-[#e8dcd3] bg-white px-3 py-1.5 text-[#4b2716] transition hover:border-[#ff7900] hover:bg-[#fff0e6] hover:text-[#ff7900]">
                            <span>{{ __('Antrean Bar') }}</span>
                        </a>
                        <a href="{{ route('absen.index') }}"
                           class="flex items-center justify-center gap-1.5 rounded-full border border-[#e8dcd3] bg-white px-3 py-1.5 text-[#4b2716] transition hover:border-[#ff7900] hover:bg-[#fff0e6] hover:text-[#ff7900]">
                            <span>{{ __('Absen Kiosk') }}</span>
                        </a>
                        <a href="{{ route('izin.index') }}"
                           class="flex items-center justify-center gap-1.5 rounded-full border border-[#e8dcd3] bg-white px-3 py-1.5 text-[#4b2716] transition hover:border-[#ff7900] hover:bg-[#fff0e6] hover:text-[#ff7900]">
                            <span>{{ __('Izin Pulang Awal') }}</span>
                        </a>
                        <a href="{{ route('sejawat.index') }}"
                           class="flex items-center justify-center gap-1.5 rounded-full border border-[#e8dcd3] bg-white px-3 py-1.5 text-[#4b2716] transition hover:border-[#ff7900] hover:bg-[#fff0e6] hover:text-[#ff7900]">
                            <span>{{ __('Penilaian Sejawat') }}</span>
                        </a>
                    </div>

                    <p class="mt-2.5 text-center text-[10px] leading-relaxed text-[#85888c]">
                        {{ __('Untuk admin, manajer, dan kasir. Absen, antrean, izin, dan penilaian rekan memakai nama dan PIN.') }}
                    </p>
                </div>
            </div>
        </div>
    </div>
@endsection
