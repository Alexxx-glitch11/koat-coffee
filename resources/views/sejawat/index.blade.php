@extends('layouts.app')

@section('judul', __('Penilaian Sejawat'))

@section('isi')
    <div class="space-y-5">
        {{-- Header Bar Atas Full-Width --}}
        <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-[#ff7900]"></span>
                    <h1 class="text-xl font-extrabold tracking-tight text-[#4d3023]">{{ __('Penilaian Sejawat Dua Mingguan') }}</h1>
                </div>
                <p class="mt-0.5 pl-5 text-xs text-[#85868a]">
                    {{ __('Nilai rekan yang bekerja bersama minimal :min shift. Skor individual bersifat rahasia; tanpa kolom komentar bebas.', ['min' => config('koat.sejawat.min_shift_bersama', 5)]) }}
                </p>
            </div>

            <span class="inline-flex items-center gap-2 rounded-full bg-[#fff9f4] px-4 py-1.5 text-xs font-bold text-[#4d3023] border border-[#f0e2d6]">
                <span class="w-2 h-2 rounded-full bg-[#ff7900]"></span>
                {{ __(':jumlah pertanyaan', ['jumlah' => count($pertanyaan)]) }}
            </span>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-red-300 bg-red-50 px-5 py-3.5 text-sm text-red-800">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-12 items-start">
            {{-- Kolom Kiri (8/12): Data dan Penilaian --}}
            <section class="lg:col-span-8 koat-card p-6 border border-[#f5e7dc]">
                <div class="mb-4 border-b border-[#f0e2d6] pb-3">
                    <h2 class="text-lg font-extrabold tracking-tight text-[#4d3023]">{{ __('Data dan Penilaian') }}</h2>
                    <p class="text-xs text-[#85868a]">{{ __('Lengkapi data, lalu beri satu skor untuk setiap pertanyaan.') }}</p>
                </div>

                <form method="POST" action="{{ route('sejawat.kirim') }}" class="space-y-5">
                    @csrf

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="periode_penilaian_id" class="block text-xs font-bold text-[#4d3023] mb-1.5">{{ __('Periode Penilaian') }}</label>
                            <select id="periode_penilaian_id" name="periode_penilaian_id" required
                                    class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-4 py-2.5 text-sm font-medium text-[#4d3023] focus:border-[#ff820c] focus:outline-none focus:ring-2 focus:ring-[#ff820c]/20">
                                @foreach ($daftarPeriode as $per)
                                    <option value="{{ $per->id }}" @selected((string) old('periode_penilaian_id') === (string) $per->id)>
                                        {{ $per->nama }} ({{ $per->tanggal_mulai->format('Y-m-d') }} {{ __('s/d') }} {{ $per->tanggal_selesai->format('Y-m-d') }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="putaran_ke" class="block text-xs font-bold text-[#4d3023] mb-1.5">{{ __('Putaran Dua Mingguan Ke-') }}</label>
                            <select id="putaran_ke" name="putaran_ke" required
                                    class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-4 py-2.5 text-sm font-medium text-[#4d3023] focus:border-[#ff820c] focus:outline-none focus:ring-2 focus:ring-[#ff820c]/20">
                                <option value="1" @selected((int) old('putaran_ke', $putaranBawaan ?? 1) === 1)>{{ __('Putaran 1 • Hari 1–14') }}</option>
                                <option value="2" @selected((int) old('putaran_ke', $putaranBawaan ?? 1) === 2)>{{ __('Putaran 2 • Hari 15–Akhir Periode') }}</option>
                            </select>
                        </div>

                        <div>
                            <label for="penilai_id" class="block text-xs font-bold text-[#4d3023] mb-1.5">{{ __('Nama Anda (Penilai)') }}</label>
                            <select id="penilai_id" name="penilai_id" required
                                    class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-4 py-2.5 text-sm font-medium text-[#4d3023] focus:border-[#ff820c] focus:outline-none focus:ring-2 focus:ring-[#ff820c]/20">
                                @foreach ($staf as $s)
                                    <option value="{{ $s->id }}" @selected((string) old('penilai_id', auth()->id()) === (string) $s->id)>
                                        {{ $s->nama }} ({{ __($s->jabatan?->nama) }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="dinilai_id" class="block text-xs font-bold text-[#4d3023] mb-1.5">{{ __('Rekan yang Dinilai') }}</label>
                            <select id="dinilai_id" name="dinilai_id" required
                                    class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-4 py-2.5 text-sm font-medium text-[#4d3023] focus:border-[#ff820c] focus:outline-none focus:ring-2 focus:ring-[#ff820c]/20">
                                @foreach ($staf as $s)
                                    @if (in_array($s->jabatan?->kode, ['barista', 'kasir'], true))
                                        <option value="{{ $s->id }}" @selected((string) old('dinilai_id') === (string) $s->id)>
                                            {{ $s->nama }} ({{ __($s->jabatan?->nama) }})
                                        </option>
                                    @endif
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="pin" class="block text-xs font-bold text-[#4d3023] mb-1.5">{{ __('PIN Penilai (wajib)') }}</label>
                            <input id="pin" type="password" inputmode="numeric" maxlength="6" name="pin"
                                   placeholder="{{ __('Masukkan PIN penilai (6 digit)') }}" required autocomplete="off"
                                   class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-4 py-2.5 text-sm font-medium text-[#4d3023] placeholder-[#85868a] focus:border-[#ff820c] focus:outline-none focus:ring-2 focus:ring-[#ff820c]/20">
                        </div>
                    </div>

                    {{-- Pertanyaan Penilaian --}}
                    <div class="pt-3 border-t border-[#f0e2d6]">
                        <h3 class="text-base font-extrabold text-[#4d3023]">{{ __('Pertanyaan Penilaian') }}</h3>
                        <p class="text-xs text-[#85868a] mb-3">{{ __('Skala 1 = Sangat Kurang sampai 5 = Sangat Baik') }}</p>

                        <div class="space-y-2.5">
                            @foreach ($pertanyaan as $kode => $teks)
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-2xl border border-[#efe3da] bg-white px-4 py-3">
                                    <span class="text-sm font-semibold text-[#4d3023]">{{ __($teks) }}</span>
                                    <div class="flex items-center gap-2 shrink-0">
                                        @for ($nilai = 1; $nilai <= 5; $nilai++)
                                            <label class="relative cursor-pointer">
                                                <input type="radio"
                                                       name="skor[{{ $kode }}]"
                                                       value="{{ $nilai }}"
                                                       @checked((int) old("skor.{$kode}", 4) === $nilai)
                                                       required
                                                       class="peer sr-only">
                                                <span class="flex h-8 w-8 items-center justify-center rounded-full border border-[#e5d8ce] bg-[#fff9f4] text-xs font-bold text-[#4d3023] transition peer-checked:border-[#ff7900] peer-checked:bg-[#ff7900] peer-checked:text-white hover:border-[#ff7900]">
                                                    {{ $nilai }}
                                                </span>
                                            </label>
                                        @endfor
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="pt-1">
                        <button type="submit"
                                class="w-full rounded-2xl bg-[#ff7900] py-3.5 text-sm sm:text-base font-bold text-white shadow-[0_6px_16px_rgba(255,121,0,0.28)] transition hover:bg-[#e56d00] active:scale-[0.99] cursor-pointer">
                            {{ __('Kirim Penilaian Sejawat') }}
                        </button>
                    </div>
                </form>
            </section>

            {{-- Kolom Kanan (4/12): Panduan Penilaian & Skala Penilaian --}}
            <aside class="lg:col-span-4 space-y-5">
                <section class="koat-card p-6 border border-[#f5e7dc]">
                    <h2 class="text-lg font-extrabold tracking-tight text-[#4d3023] mb-4">{{ __('Panduan Penilaian') }}</h2>

                    <div class="space-y-4">
                        <div class="flex items-start gap-3">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-[11px] font-extrabold text-[#ff7900]">01</span>
                            <div>
                                <p class="text-sm font-bold text-[#4d3023]">{{ __('Minimal :min shift bersama', ['min' => config('koat.sejawat.min_shift_bersama', 5)]) }}</p>
                                <p class="text-xs text-[#85868a]">{{ __('Nilai rekan yang bekerja bersama pada setidaknya :min shift.', ['min' => config('koat.sejawat.min_shift_bersama', 5)]) }}</p>
                            </div>
                        </div>

                        <div class="flex items-start gap-3">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-[11px] font-extrabold text-[#ff7900]">02</span>
                            <div>
                                <p class="text-sm font-bold text-[#4d3023]">{{ __('Skor individual rahasia') }}</p>
                                <p class="text-xs text-[#85868a]">{{ __('Penilaian setiap orang bersifat rahasia.') }}</p>
                            </div>
                        </div>

                        <div class="flex items-start gap-3">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-[11px] font-extrabold text-[#ff7900]">03</span>
                            <div>
                                <p class="text-sm font-bold text-[#4d3023]">{{ __('Tanpa komentar bebas') }}</p>
                                <p class="text-xs text-[#85868a]">{{ __('Gunakan empat kriteria yang tersedia.') }}</p>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="koat-card p-6 border border-[#f5e7dc]">
                    <h2 class="text-lg font-extrabold tracking-tight text-[#4d3023]">{{ __('Skala Penilaian') }}</h2>
                    <p class="text-xs text-[#85868a] mt-0.5">{{ __('Pilih satu angka untuk setiap kriteria.') }}</p>

                    <div class="mt-5 flex items-center justify-between gap-2 px-1">
                        @for ($i = 1; $i <= 5; $i++)
                            <span class="flex h-9 w-9 items-center justify-center rounded-full border border-[#e5d8ce] bg-white text-sm font-bold text-[#4d3023]">
                                {{ $i }}
                            </span>
                            @if ($i < 5)
                                <span class="h-px flex-1 bg-[#e5d8ce]"></span>
                            @endif
                        @endfor
                    </div>

                    <div class="mt-2.5 flex items-center justify-between text-[11px] text-[#85868a]">
                        <span>{{ __('1 • Sangat Kurang') }}</span>
                        <span>{{ __('5 • Sangat Baik') }}</span>
                    </div>

                    <div class="mt-4 border-t border-[#f0e2d6] pt-3">
                        <p class="text-xs text-[#85868a]">{{ __('Berikan penilaian berdasarkan pengalaman bekerja bersama.') }}</p>
                    </div>
                </section>
            </aside>
        </div>
    </div>
@endsection
