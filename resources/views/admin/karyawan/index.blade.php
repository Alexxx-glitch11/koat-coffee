@extends('layouts.app')

@section('judul', __('Kelola Data Karyawan'))

@section('isi')
    <div class="space-y-5" x-data="{ cari: '' }">
        {{-- Header Bar Atas Full-Width --}}
        <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-[#ff7900]"></span>
                    <h1 class="text-xl font-extrabold tracking-tight text-[#4d3023]">{{ __('Kelola Karyawan') }}</h1>
                </div>
                <p class="mt-0.5 pl-5 text-xs text-[#85868a]">
                    {{ __('Kelola data akun, jabatan, status aktif, kata sandi, dan akses PIN kiosk.') }}
                </p>
            </div>
            <span class="rounded-full bg-[#fff9f4] border border-[#f0e2d6] px-4 py-1.5 text-xs font-bold text-[#4d3023]">
                {{ __('Total: :jumlah karyawan', ['jumlah' => $daftarKaryawan->count()]) }}
            </span>
        </div>

        {{-- 4 Kartu Ringkasan --}}
        <div class="grid gap-4 grid-cols-2 lg:grid-cols-4">
            <div class="koat-card p-4 border border-[#f5e7dc] flex items-center gap-3.5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-[#ff7900]">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                </span>
                <div>
                    <p class="text-[11px] font-bold text-[#85868a]">{{ __('Total karyawan') }}</p>
                    <p class="text-xl font-extrabold text-[#4d3023]">{{ $daftarKaryawan->count() }}</p>
                </div>
            </div>

            <div class="koat-card p-4 border border-[#f5e7dc] flex items-center gap-3.5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                </span>
                <div>
                    <p class="text-[11px] font-bold text-[#85868a]">{{ __('Aktif') }}</p>
                    <p class="text-xl font-extrabold text-[#4d3023]">{{ $daftarKaryawan->where('is_active', true)->count() }}</p>
                </div>
            </div>

            <div class="koat-card p-4 border border-[#f5e7dc] flex items-center gap-3.5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                    </svg>
                </span>
                <div>
                    <p class="text-[11px] font-bold text-[#85868a]">{{ __('Nonaktif') }}</p>
                    <p class="text-xl font-extrabold text-[#4d3023]">{{ $daftarKaryawan->where('is_active', false)->count() }}</p>
                </div>
            </div>

            <div class="koat-card p-4 border border-[#f5e7dc] flex items-center gap-3.5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                    </svg>
                </span>
                <div>
                    <p class="text-[11px] font-bold text-[#85868a]">{{ __('PIN perlu diatur') }}</p>
                    <p class="text-xl font-extrabold text-[#4d3023]">{{ $daftarKaryawan->whereNull('pin_hash')->count() }}</p>
                </div>
            </div>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-red-300 bg-red-50 px-5 py-3.5 text-sm text-red-800">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-12 items-start">
            {{-- Kolom Kiri (8/12): Daftar Karyawan --}}
            <section class="lg:col-span-8 min-w-0 koat-card p-6 border border-[#f5e7dc]">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-[#f0e2d6] pb-3">
                    <h2 class="text-lg font-extrabold text-[#4d3023]">{{ __('Daftar Karyawan (Aktif Lebih Dulu)') }}</h2>
                    <input type="search" x-model="cari" placeholder="{{ __('Cari nama atau email...') }}"
                           class="w-full sm:w-64 rounded-2xl border border-[#e5d8ce] bg-white px-4 py-1.5 text-xs sm:text-sm text-[#4d3023] placeholder-[#85868a] focus:border-[#ff820c] focus:outline-none">
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead>
                            <tr class="border-b border-[#f0e2d6] text-[11px] font-extrabold uppercase tracking-wider text-[#85868a]">
                                <th class="px-3 py-2.5">{{ __('Karyawan') }}</th>
                                <th class="px-3 py-2.5">{{ __('Jabatan') }}</th>
                                <th class="px-3 py-2.5">{{ __('Status Akun') }}</th>
                                <th class="px-3 py-2.5">{{ __('Status PIN') }}</th>
                                <th class="px-3 py-2.5">{{ __('Tindakan') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#f0e2d6]">
                            @forelse ($daftarKaryawan as $k)
                                @php
                                    $bolehKelolaBaris = ($adalahAdmin ?? false) || in_array($k->jabatan?->kode, \App\Services\KaryawanService::JABATAN_KELOLA_MANAJER, true);
                                @endphp
                                <tr x-show="cari === '' || '{{ strtolower($k->nama.' '.$k->email) }}'.includes(cari.toLowerCase())"
                                    class="hover:bg-[#fff9f4]/70 transition">
                                    <td class="px-3 py-3">
                                        <div class="flex items-center gap-3">
                                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-xs font-extrabold text-[#b84b0a]">
                                                {{ strtoupper(substr($k->nama, 0, 2)) }}
                                            </span>
                                            <div>
                                                <div class="font-bold text-[#4d3023]">{{ $k->nama }}</div>
                                                <div class="font-mono text-[11px] text-[#85868a]">{{ $k->email }}</div>
                                                @if ($k->google_id !== null)
                                                    <span class="mt-0.5 inline-block rounded-full bg-blue-50 border border-blue-200 px-2 py-0.5 text-[10px] font-bold text-blue-700">
                                                        {{ __('Google tertaut') }}
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-3 py-3">
                                        <span class="rounded-full bg-[#fff9f4] border border-[#e5d8ce] px-2.5 py-0.5 text-xs font-bold text-[#4d3023]">
                                            {{ __($k->jabatan?->nama) }} ({{ $k->jabatan?->kode }})
                                        </span>
                                        @if (($k->jabatan?->kode === 'barista' && $k->bisa_kasir) || ($k->jabatan?->kode === 'kasir' && $k->bisa_bar))
                                            <span class="mt-1 inline-block rounded-full bg-[#fde8d7] px-2 py-0.5 text-[10px] font-bold text-[#b84b0a]">
                                                {{ __('Rolling: Kasir + Bar') }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3">
                                        @if ($k->is_active)
                                            <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-800">{{ __('aktif') }}</span>
                                        @else
                                            <span class="rounded-full bg-stone-200 px-2.5 py-0.5 text-xs font-bold text-stone-700">{{ __('nonaktif') }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3">
                                        @if ($k->pin_hash !== null)
                                            <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">{{ __('sudah diatur') }}</span>
                                            @if ($k->pin_locked_until !== null && $k->pin_locked_until->isFuture())
                                                <span class="ml-1 rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800">{{ __('terkunci') }}</span>
                                            @endif
                                        @else
                                            <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">{{ __('belum diatur') }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3">
                                        @if (! $bolehKelolaBaris)
                                            <span class="rounded-full bg-[#fff9f4] border border-[#e5d8ce] px-2.5 py-0.5 text-[11px] font-semibold text-[#85868a]">
                                                {{ __('Dikelola Admin') }}
                                            </span>
                                        @elseif ($k->is_active)
                                            <form method="POST" action="{{ route('admin.karyawan.nonaktifkan', $k) }}" class="inline">
                                                @csrf
                                                <button type="submit"
                                                        onclick="return confirm(@js(__('Nonaktifkan karyawan ini?')))"
                                                        class="rounded-xl bg-red-700 px-3 py-1 text-xs font-bold text-white hover:bg-red-600 transition cursor-pointer">
                                                    {{ __('Nonaktifkan') }}
                                                </button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('admin.karyawan.aktifkan', $k) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="rounded-xl bg-emerald-700 px-3 py-1 text-xs font-bold text-white hover:bg-emerald-600 transition cursor-pointer">
                                                    {{ __('Aktifkan') }}
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                                @if ($bolehKelolaBaris)
                                <tr x-show="cari === '' || '{{ strtolower($k->nama.' '.$k->email) }}'.includes(cari.toLowerCase())"
                                    class="bg-[#fff9f4]/60">
                                    <td colspan="5" class="px-3 py-2.5">
                                        <div class="grid gap-2.5 md:grid-cols-3 text-xs">
                                            {{-- Formulir Ubah Data Karyawan --}}
                                            <form method="POST" action="{{ route('admin.karyawan.ubah', $k) }}" class="flex flex-wrap items-center gap-1.5 rounded-xl border border-[#efe3da] bg-white p-2">
                                                @csrf
                                                <input name="nama" type="text" maxlength="255" required value="{{ $k->nama }}"
                                                       aria-label="{{ __('Nama :nama', ['nama' => $k->nama]) }}"
                                                       class="flex-1 min-w-[90px] rounded-lg border border-[#e5d8ce] px-2 py-1 text-[#4d3023]">
                                                <input name="email" type="email" maxlength="255" required value="{{ $k->email }}"
                                                       aria-label="Email {{ $k->nama }}"
                                                       class="flex-1 min-w-[110px] rounded-lg border border-[#e5d8ce] px-2 py-1 text-[#4d3023]">
                                                <select name="jabatan_kode" required aria-label="{{ __('Jabatan :nama', ['nama' => $k->nama]) }}" class="rounded-lg border border-[#e5d8ce] px-2 py-1 text-[#4d3023]">
                                                    @foreach ($daftarJabatan as $jab)
                                                        <option value="{{ $jab->kode }}" @selected($k->jabatan?->kode === $jab->kode)>{{ __($jab->nama) }}</option>
                                                    @endforeach
                                                </select>
                                                <label class="inline-flex items-center gap-1 text-[11px] font-medium text-[#4d3023]">
                                                    <input type="checkbox" name="bisa_kasir" value="1" @checked($k->bisa_kasir) class="rounded border-[#e5d8ce]">
                                                    <span>{{ __('Bisa Kasir') }}</span>
                                                </label>
                                                <label class="inline-flex items-center gap-1 text-[11px] font-medium text-[#4d3023]">
                                                    <input type="checkbox" name="bisa_bar" value="1" @checked($k->bisa_bar) class="rounded border-[#e5d8ce]">
                                                    <span>{{ __('Bisa Bar') }}</span>
                                                </label>
                                                <button type="submit" class="rounded-lg bg-[#4d3023] px-2.5 py-1 font-bold text-white hover:bg-[#3b2319] transition cursor-pointer">
                                                    {{ __('Simpan Ubah') }}
                                                </button>
                                            </form>

                                            {{-- Formulir Atur Kata Sandi (TANPA old() dan TANPA value) --}}
                                            <form method="POST" action="{{ route('admin.karyawan.sandi', $k) }}" class="flex items-center gap-1.5 rounded-xl border border-[#efe3da] bg-white p-2" autocomplete="off">
                                                @csrf
                                                <input name="password" type="password" required autocomplete="new-password"
                                                       placeholder="{{ __('Sandi baru (min. :min)', ['min' => config('koat.karyawan.sandi_min', 8)]) }}"
                                                       class="flex-1 min-w-0 rounded-lg border border-[#e5d8ce] px-2 py-1 text-[#4d3023]">
                                                <button type="submit" class="rounded-lg bg-[#4d3023] px-2.5 py-1 font-bold text-white hover:bg-[#3b2319] transition shrink-0 cursor-pointer">
                                                    {{ __('Atur Sandi') }}
                                                </button>
                                            </form>

                                            {{-- Formulir Atur / Buka Kunci PIN (TANPA old() dan TANPA value) --}}
                                            <form method="POST" action="{{ route('admin.karyawan.pin', $k) }}" class="flex items-center gap-1.5 rounded-xl border border-[#efe3da] bg-white p-2" autocomplete="off">
                                                @csrf
                                                <input name="pin" type="password" inputmode="numeric" maxlength="6" required autocomplete="off"
                                                       placeholder="{{ __('PIN 4–6 digit (atur / buka kunci)') }}"
                                                       class="flex-1 min-w-0 rounded-lg border border-[#e5d8ce] px-2 py-1 text-[#4d3023]">
                                                <button type="submit" class="rounded-lg bg-[#ff7900] px-2.5 py-1 font-bold text-white hover:bg-[#e56d00] transition shrink-0 cursor-pointer">
                                                    {{ __('Atur PIN') }}
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                @endif
                            @empty
                                <tr>
                                    <td colspan="5" class="px-3 py-6 text-center text-sm text-[#85868a]">{{ __('Belum ada data karyawan.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- Kolom Kanan (4/12): Tambah Karyawan Baru --}}
            <aside class="lg:col-span-4 koat-card p-6 border border-[#f5e7dc]">
                <h2 class="text-base font-extrabold text-[#4d3023] mb-1">{{ __('+ Tambah Karyawan Baru') }}</h2>
                <p class="text-xs text-[#85868a] mb-4 border-b border-[#f0e2d6] pb-3">{{ __('Buat akun staf baru untuk KOAT Coffee System.') }}</p>

                <form method="POST" action="{{ route('admin.karyawan.buat') }}" class="space-y-3.5 text-sm" autocomplete="off">
                    @csrf
                    <div>
                        <label for="buat-nama" class="block text-[11px] font-extrabold uppercase tracking-wider text-[#85868a] mb-1">{{ __('Nama Lengkap') }}</label>
                        <input id="buat-nama" name="nama" type="text" maxlength="255" required value="{{ old('nama') }}"
                               placeholder="{{ __('Nama karyawan') }}"
                               class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2.5 text-sm text-[#4d3023]">
                    </div>
                    <div>
                        <label for="buat-email" class="block text-[11px] font-extrabold uppercase tracking-wider text-[#85868a] mb-1">{{ __('Email') }}</label>
                        <input id="buat-email" name="email" type="email" maxlength="255" required value="{{ old('email') }}"
                               placeholder="nama@gmail.com"
                               class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2.5 text-sm text-[#4d3023]">
                        <p class="mt-1 text-[11px] text-[#85868a]">{{ __('Email yang didaftarkan dapat langsung digunakan untuk Masuk dengan Google.') }}</p>
                    </div>
                    <div>
                        <label for="buat-jabatan" class="block text-[11px] font-extrabold uppercase tracking-wider text-[#85868a] mb-1">{{ __('Jabatan') }}</label>
                        <select id="buat-jabatan" name="jabatan_kode" required
                                class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2.5 text-sm text-[#4d3023]">
                            @foreach ($daftarJabatan as $jab)
                                <option value="{{ $jab->kode }}" @selected(old('jabatan_kode') === $jab->kode)>{{ __($jab->nama) }} ({{ $jab->kode }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="buat-password" class="block text-[11px] font-extrabold uppercase tracking-wider text-[#85868a] mb-1">{{ __('Kata Sandi Awal') }}</label>
                        <input id="buat-password" name="password" type="password" required autocomplete="new-password"
                               placeholder="{{ __('Minimal :min karakter', ['min' => config('koat.karyawan.sandi_min', 8)]) }}"
                               class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2.5 text-sm text-[#4d3023]">
                    </div>
                    <button type="submit"
                            class="w-full rounded-2xl bg-[#ff7900] py-3 text-sm font-bold text-white shadow-[0_6px_16px_rgba(255,121,0,0.28)] hover:bg-[#e56d00] transition cursor-pointer">
                        {{ __('Tambah Karyawan') }}
                    </button>
                </form>
            </aside>
        </div>
    </div>
@endsection
