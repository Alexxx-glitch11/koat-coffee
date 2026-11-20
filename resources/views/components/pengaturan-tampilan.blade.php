@php
    $localeAktif = app()->getLocale();
@endphp

<div class="flex items-center gap-1.5 shrink-0">
    {{-- Tombol Pengubah Tema Light / Dark (mengikuti panduan modern-web-guidance: 2-state meta color-scheme) --}}
    <button type="button"
            onclick="window.koatToggleTheme && window.koatToggleTheme()"
            class="koat-theme-toggle inline-flex items-center justify-center h-8 px-2.5 rounded-full border border-[#e5d8ce] bg-[#fff9f4] text-xs font-bold text-[#4d3023] hover:bg-[#fff0e6] transition cursor-pointer"
            title="{{ __('Ganti Tema Tampilan') }}"
            aria-label="{{ __('Ganti Tema Tampilan') }}">
        <span class="koat-icon-sun items-center gap-1">
            <svg class="h-3.5 w-3.5 text-[#ff820c]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/>
            </svg>
            <span class="hidden sm:inline">{{ __('Terang') }}</span>
        </span>
        <span class="koat-icon-moon items-center gap-1">
            <svg class="h-3.5 w-3.5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/>
            </svg>
            <span class="hidden sm:inline">{{ __('Gelap') }}</span>
        </span>
    </button>

    {{-- Pemilih Bahasa: Indonesia, English, 日本語 --}}
    <form method="POST" action="{{ route('bahasa.ubah', [], false) }}" class="inline-flex items-center">
        @csrf
        <label for="koat-locale-{{ $idSuffix ?? 'main' }}" class="sr-only">{{ __('Pilih Bahasa') }}</label>
        <select id="koat-locale-{{ $idSuffix ?? 'main' }}"
                name="locale"
                onchange="this.form.submit()"
                class="h-8 rounded-full border border-[#e5d8ce] bg-[#fff9f4] px-2.5 text-xs font-bold text-[#4d3023] focus:border-[#ff820c] focus:outline-none cursor-pointer">
            <option value="id" @selected($localeAktif === 'id')>ID</option>
            <option value="en" @selected($localeAktif === 'en')>EN</option>
            <option value="ja" @selected($localeAktif === 'ja')>JA</option>
        </select>
    </form>
</div>
