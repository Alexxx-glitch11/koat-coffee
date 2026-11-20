@extends('layouts.app')

@section('judul', __('Penilaian & SAW'))

@section('isi')
    <div class="space-y-5" x-data="{ tampilBuatPeriode: {{ $daftarPeriode->isEmpty() ? 'true' : 'false' }} }">
        {{-- Header Bar Atas Full-Width --}}
        <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-[#ff7900]"></span>
                    <h1 class="text-xl font-extrabold tracking-tight text-[#4d3023]">{{ __('Penilaian Kinerja & SAW (Manajer)') }}</h1>
                </div>
                <p class="mt-0.5 pl-5 text-xs text-[#85868a]">
                    {{ __('Kelola periode penilaian, hitung kriteria otomatis, isi C5 & C6, jalankan SAW, dan finalisasi.') }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                @if ($periodeAktif)
                    <a href="{{ route('penilaian.laporan', $periodeAktif) }}"
                       class="rounded-2xl border border-[#e5d8ce] bg-white px-4 py-2 text-xs sm:text-sm font-bold text-[#4d3023] hover:border-[#ff7900] hover:text-[#ff7900] transition">
                        {{ __('Buka Laporan Cetak') }}
                    </a>
                @endif
                <button type="button"
                        @click="tampilBuatPeriode = !tampilBuatPeriode"
                        class="rounded-2xl bg-[#ff7900] px-4 py-2 text-xs sm:text-sm font-bold text-white shadow-sm hover:bg-[#e56d00] transition cursor-pointer">
                    {{ __('+ Buat Periode') }}
                </button>
            </div>
        </div>

        {{-- Bar Pilih Periode + Form Buat Periode Baru --}}
        <div class="koat-card px-6 py-4 border border-[#f5e7dc] space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-4">
                @if ($daftarPeriode->isEmpty())
                    <p class="text-sm text-[#85868a]">{{ __('Belum ada periode penilaian. Silakan buat periode baru di bawah ini.') }}</p>
                @else
                    <form method="GET" action="{{ route('penilaian.index') }}" class="flex flex-wrap items-center gap-2.5 flex-1">
                        <label for="periode_id" class="text-xs font-bold text-[#4d3023]">{{ __('Periode aktif') }}</label>
                        <select id="periode_id" name="periode_id"
                                class="min-w-[240px] flex-1 max-w-md rounded-2xl border border-[#e5d8ce] bg-white px-4 py-2 text-sm font-medium text-[#4d3023] focus:border-[#ff820c] focus:outline-none">
                            @foreach ($daftarPeriode as $per)
                                <option value="{{ $per->id }}" @selected($periodeAktif?->id === $per->id)>
                                    {{ $per->nama }} ({{ $per->tanggal_mulai->format('Y-m-d') }} {{ __('s/d') }} {{ $per->tanggal_selesai->format('Y-m-d') }}) &mdash; [{{ strtoupper($per->status) }}]
                                </option>
                            @endforeach
                        </select>
                        <button type="submit"
                                class="rounded-2xl bg-[#4d3023] px-4 py-2 text-xs sm:text-sm font-bold text-white hover:bg-[#3b2319] transition cursor-pointer">
                            {{ __('Tampilkan') }}
                        </button>
                    </form>

                    @if ($periodeAktif)
                        <div class="flex items-center gap-2.5">
                            <span class="rounded-full bg-[#fde8d7] px-3.5 py-1 text-xs font-extrabold uppercase text-[#b84b0a]">
                                {{ __($periodeAktif->status) }}
                            </span>
                            <span class="text-xs text-[#85868a] hidden sm:inline">{{ __('Perubahan tersimpan per periode') }}</span>
                        </div>
                    @endif
                @endif
            </div>

            {{-- Form Buat Periode Baru --}}
            <div x-show="tampilBuatPeriode" x-cloak class="border-t border-[#f0e2d6] pt-4">
                <h2 class="text-sm font-extrabold text-[#4d3023] mb-3">{{ __('Buat Periode Baru') }}</h2>
                <form method="POST" action="{{ route('penilaian.periode.buat') }}" class="grid gap-3 sm:grid-cols-4">
                    @csrf
                    <div class="sm:col-span-2">
                        <label for="nama" class="block text-xs font-bold text-[#4d3023] mb-1">{{ __('Nama Periode') }}</label>
                        <input id="nama" type="text" name="nama" required placeholder="{{ __('Oktober 2026') }}"
                               class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2 text-sm text-[#4d3023] focus:border-[#ff820c] focus:outline-none">
                    </div>
                    <div>
                        <label for="tanggal_mulai" class="block text-xs font-bold text-[#4d3023] mb-1">{{ __('Tanggal Mulai') }}</label>
                        <input id="tanggal_mulai" type="date" name="tanggal_mulai" required
                               class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2 text-sm text-[#4d3023] focus:border-[#ff820c] focus:outline-none">
                    </div>
                    <div>
                        <label for="tanggal_selesai" class="block text-xs font-bold text-[#4d3023] mb-1">{{ __('Tanggal Selesai') }}</label>
                        <input id="tanggal_selesai" type="date" name="tanggal_selesai" required
                               class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2 text-sm text-[#4d3023] focus:border-[#ff820c] focus:outline-none">
                    </div>
                    <div class="sm:col-span-4 flex justify-end">
                        <button type="submit"
                                class="rounded-2xl bg-[#ff7900] px-5 py-2 text-xs sm:text-sm font-bold text-white hover:bg-[#e56d00] transition cursor-pointer">
                            {{ __('Siapkan Periode') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        @if ($periodeAktif)
            {{-- Alur Penilaian Periode + Tombol Aksi + Hambatan --}}
            <section class="koat-card p-6 border border-[#f5e7dc] space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base sm:text-lg font-extrabold text-[#4d3023]">
                            {{ __('Alur penilaian periode:') }} {{ $periodeAktif->nama }}
                        </h2>
                        <p class="text-xs text-[#85868a]">
                            {{ __('Rentang:') }} {{ $periodeAktif->tanggal_mulai->format('Y-m-d') }} {{ __('s/d') }} {{ $periodeAktif->tanggal_selesai->format('Y-m-d') }}
                        </p>
                    </div>
                    <span class="rounded-full bg-[#fff9f4] border border-[#f0e2d6] px-3.5 py-1 text-xs font-bold uppercase text-[#4d3023]">
                        {{ __('Status:') }} {{ __($periodeAktif->status) }}
                    </span>
                </div>

                {{-- Stepper 4 Langkah --}}
                <div class="grid gap-3 sm:grid-cols-4">
                    <div class="flex items-center gap-3 rounded-2xl border border-[#efe3da] bg-[#fff9f4] p-3">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#ff7900] text-xs font-extrabold text-white">01</span>
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-[#4d3023] truncate">{{ __('Hitung otomatis') }}</p>
                            <p class="text-[11px] text-[#85868a]">C1&ndash;C4</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 rounded-2xl border border-[#efe3da] bg-[#fff9f4] p-3">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-xs font-extrabold text-[#ff7900]">02</span>
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-[#4d3023] truncate">{{ __('Isi nilai manual') }}</p>
                            <p class="text-[11px] text-[#85868a]">C5&ndash;C6</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 rounded-2xl border border-[#efe3da] bg-[#fff9f4] p-3">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-xs font-extrabold text-[#ff7900]">03</span>
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-[#4d3023] truncate">{{ __('Jalankan SAW') }}</p>
                            <p class="text-[11px] text-[#85868a]">{{ __('Skor & predikat') }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 rounded-2xl border border-[#efe3da] bg-[#fff9f4] p-3">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-xs font-extrabold text-[#ff7900]">04</span>
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-[#4d3023] truncate">{{ __('Finalisasi') }}</p>
                            <p class="text-[11px] text-[#85868a]">{{ __('Terbitkan hasil') }}</p>
                        </div>
                    </div>
                </div>

                @if ($periodeAktif->status !== 'selesai')
                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <form method="POST" action="{{ route('penilaian.hitung-otomatis', $periodeAktif) }}">
                            @csrf
                            <button type="submit"
                                    class="rounded-2xl bg-[#4d3023] px-4 py-2 text-xs sm:text-sm font-bold text-white hover:bg-[#3b2319] transition cursor-pointer">
                                {{ __('1. Hitung Nilai Otomatis (C1–C4)') }}
                            </button>
                        </form>

                        <form method="POST" action="{{ route('penilaian.saw', $periodeAktif) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="text" name="alasan_hitung_ulang" placeholder="{{ __('Alasan hitung ulang (jika sudah pernah)') }}"
                                   class="rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2 text-xs text-[#4d3023] focus:border-[#ff820c] focus:outline-none">
                            <button type="submit"
                                    class="rounded-2xl bg-[#ff7900] px-4 py-2 text-xs sm:text-sm font-bold text-white hover:bg-[#e56d00] transition cursor-pointer">
                                {{ __('2. Jalankan Perhitungan SAW') }}
                            </button>
                        </form>

                        <form method="POST" action="{{ route('penilaian.finalisasi', $periodeAktif) }}">
                            @csrf
                            <button type="submit"
                                    class="rounded-2xl bg-emerald-700 px-4 py-2 text-xs sm:text-sm font-bold text-white hover:bg-emerald-600 transition cursor-pointer">
                                {{ __('3. Finalisasi Periode') }}
                            </button>
                        </form>
                    </div>
                @endif

                <div class="grid gap-3 sm:grid-cols-3 pt-1">
                    <div class="rounded-2xl border border-[#efe3da] bg-[#fff9f4] p-3.5 text-xs">
                        <div class="font-bold text-[#85868a]">{{ __('Remake Belum Dikategorikan') }}</div>
                        <div class="mt-1 text-xl font-extrabold text-[#4d3023]">{{ $hambatan['remake_belum_dikategorikan'] ?? 0 }}</div>
                    </div>
                    <div class="rounded-2xl border border-[#efe3da] bg-[#fff9f4] p-3.5 text-xs">
                        <div class="font-bold text-[#85868a]">{{ __('Void Belum Dikategorikan') }}</div>
                        <div class="mt-1 text-xl font-extrabold text-[#4d3023]">{{ $hambatan['void_belum_dikategorikan'] ?? 0 }}</div>
                    </div>
                    <div class="rounded-2xl border border-[#efe3da] bg-[#fff9f4] p-3.5 text-xs">
                        <div class="font-bold text-[#85868a]">{{ __('Izin Pulang Awal Menunggu') }}</div>
                        <div class="mt-1 text-xl font-extrabold text-[#4d3023]">{{ $hambatan['izin_pulang_awal_menunggu'] ?? 0 }}</div>
                    </div>
                </div>
            </section>
        @endif

        {{-- Area Utama 2 Kolom: Kiri (8/12) Daftar Penilaian & SAW | Kanan (4/12) Bobot Kriteria & Catatan Kejadian --}}
        <div class="grid gap-6 lg:grid-cols-12 items-start">
            <div class="lg:col-span-8 space-y-6">
                @if ($periodeAktif)
                    {{-- Daftar Penilaian & Form Input Manual C5/C6 --}}
                    <section class="koat-card p-6 border border-[#f5e7dc]">
                        <h2 class="text-lg font-extrabold text-[#4d3023] mb-4 border-b border-[#f0e2d6] pb-3">
                            {{ __('Daftar Penilaian Karyawan & Input Manual (C5 / C6)') }}
                        </h2>

                        <div class="space-y-4">
                            @foreach ($daftarPenilaian as $p)
                                @php
                                    $detailMap = $p->detail->keyBy(fn ($d) => $d->kriteria?->kode);
                                    $sej = $agregatSejawat[$p->karyawan_id] ?? null;
                                @endphp
                                <div class="rounded-2xl border border-[#efe3da] bg-[#fff9f4]/50 p-4">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-extrabold text-[#4d3023]">{{ $p->karyawan?->nama }}</span>
                                            <span class="rounded-full bg-[#fde8d7] px-2.5 py-0.5 text-[11px] font-bold text-[#b84b0a]">{{ __($p->jabatan?->nama) }}</span>
                                            <span class="rounded-full bg-white border border-[#e5d8ce] px-2.5 py-0.5 text-[11px] font-bold uppercase text-[#85868a]">{{ __($p->status) }}</span>
                                        </div>
                                        <div class="text-xs text-[#85868a]">
                                            {{ __('Sejawat:') }}
                                            @if ($sej && $sej['nilai'] !== null)
                                                <span class="font-bold text-emerald-700">{{ $sej['keterangan'] }}</span>
                                                @if (! empty($sej['anonimitas_terbatas']))
                                                    <span class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800">{{ __('anonimitas terbatas') }}</span>
                                                @endif
                                            @else
                                                <span class="font-medium text-[#b84b0a]">{{ $sej['keterangan'] ?? __('Belum ada penilaian sejawat') }}</span>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="mt-3 grid gap-2 sm:grid-cols-6">
                                        @foreach (['C1', 'C2', 'C3', 'C4', 'C5', 'C6'] as $kodeKrit)
                                            @php $d = $detailMap->get($kodeKrit); @endphp
                                            <div class="rounded-xl border border-[#efe3da] bg-white p-2.5 text-xs">
                                                <div class="font-extrabold text-[#ff7900]">{{ $kodeKrit }}</div>
                                                <div class="mt-0.5 text-sm font-extrabold text-[#4d3023]">
                                                    {{ $d && $d->nilai_mentah !== null ? number_format((float) $d->nilai_mentah, 2) : '-' }}
                                                </div>
                                                @if ($d?->keterangan)
                                                    <div class="mt-0.5 truncate text-[10px] text-[#85868a]" title="{{ $d->keterangan }}">{{ $d->keterangan }}</div>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>

                                    @if ($p->status === 'draft' && $periodeAktif->status !== 'selesai')
                                        <form method="POST" action="{{ route('penilaian.simpan-manual', $p) }}" class="mt-3 grid gap-2.5 border-t border-[#efe3da] pt-3 sm:grid-cols-5">
                                            @csrf
                                            <div>
                                                <label class="block text-[11px] font-bold text-[#4d3023] mb-1">{{ __('Skor C5 (1–5)') }}</label>
                                                <input type="number" name="skor_c5" step="0.01" min="1" max="5" required
                                                       value="{{ old('skor_c5', $detailMap->get('C5')?->nilai_mentah ?? 4) }}"
                                                       class="w-full rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-xs text-[#4d3023]">
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-bold text-[#4d3023] mb-1">{{ __('Catatan C5 (Rubrik)') }}</label>
                                                <input type="text" name="catatan_c5" required
                                                       value="{{ old('catatan_c5', $detailMap->get('C5')?->catatan ?? __('Sesuai SOP dan rapi')) }}"
                                                       class="w-full rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-xs text-[#4d3023]">
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-bold text-[#4d3023] mb-1">{{ __('Skor Manajer C6 (1–5)') }}</label>
                                                <input type="number" name="skor_manajer_c6" step="0.01" min="1" max="5" required
                                                       value="{{ old('skor_manajer_c6', 4) }}"
                                                       class="w-full rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-xs text-[#4d3023]">
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-bold text-[#4d3023] mb-1">{{ __('Catatan C6') }}</label>
                                                <input type="text" name="catatan_c6" required
                                                       value="{{ old('catatan_c6', $detailMap->get('C6')?->catatan ?? __('Kooperatif saat pergantian shift')) }}"
                                                       class="w-full rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-xs text-[#4d3023]">
                                            </div>
                                            <div class="flex items-end">
                                                <button type="submit"
                                                        class="w-full rounded-xl bg-[#ff7900] px-3 py-1.5 text-xs font-bold text-white hover:bg-[#e56d00] transition cursor-pointer">
                                                    {{ __('Simpan C5 & C6') }}
                                                </button>
                                            </div>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </section>

                    {{-- Hasil Perhitungan SAW --}}
                    <section class="koat-card p-6 border border-[#f5e7dc]">
                        <div class="flex items-center justify-between gap-2 mb-4 border-b border-[#f0e2d6] pb-3">
                            <h2 class="text-lg font-extrabold text-[#4d3023]">{{ __('Hasil Perhitungan SAW') }}</h2>
                            @if ($hasilPerJabatan->isEmpty())
                                <span class="rounded-full bg-[#fde8d7] px-3 py-0.5 text-[11px] font-bold uppercase text-[#b84b0a]">{{ __('Belum dihitung') }}</span>
                            @endif
                        </div>

                        @if ($hasilPerJabatan->isEmpty())
                            <p class="text-sm text-[#85868a]">{{ __('Jalankan SAW setelah semua kriteria lengkap untuk melihat skor akhir, predikat, dan rekomendasi per jabatan.') }}</p>
                        @else
                            <div class="space-y-6">
                                @foreach ($jabatanDinilai as $jab)
                                    @php
                                        $daftarHasil = $hasilPerJabatan->get($jab->id, collect());
                                        $tampilkanRanking = $daftarHasil->count() >= $minKelompokPeringkat;
                                    @endphp
                                    <div>
                                        <h3 class="text-xs font-extrabold uppercase tracking-wider text-[#ff7900]">
                                            {{ __('Kelompok Jabatan:') }} {{ __($jab->nama) }} ({{ __(':jumlah dievaluasi', ['jumlah' => $daftarHasil->count()]) }})
                                        </h3>
                                        @if (! $tampilkanRanking)
                                            <p class="mt-1 text-xs text-[#85868a]">{{ __('Kelompok di bawah :min orang: hanya skor dan predikat yang ditampilkan tanpa peringkat.', ['min' => $minKelompokPeringkat]) }}</p>
                                        @endif
                                        <div class="mt-2 overflow-x-auto">
                                            <table class="w-full border-collapse text-left text-sm">
                                                <thead>
                                                    <tr class="border-b border-[#f0e2d6] text-[11px] font-extrabold uppercase tracking-wider text-[#85868a]">
                                                        @if ($tampilkanRanking)
                                                            <th class="px-3 py-2">{{ __('Peringkat') }}</th>
                                                        @endif
                                                        <th class="px-3 py-2">{{ __('Karyawan') }}</th>
                                                        <th class="px-3 py-2">{{ __('Skor Akhir (Patokan)') }}</th>
                                                        <th class="px-3 py-2">{{ __('Predikat') }}</th>
                                                        <th class="px-3 py-2">{{ __('Rekomendasi Sistem') }}</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-[#f0e2d6]">
                                                    @foreach ($daftarHasil as $h)
                                                        <tr class="hover:bg-[#fff9f4]/70 transition">
                                                            @if ($tampilkanRanking)
                                                                <td class="px-3 py-2.5 font-extrabold text-[#ff7900]">#{{ $h->ranking }}</td>
                                                            @endif
                                                            <td class="px-3 py-2.5 font-bold text-[#4d3023]">{{ $h->karyawan?->nama }}</td>
                                                            <td class="px-3 py-2.5 font-mono font-bold text-[#4d3023]">{{ number_format((float) $h->skor_akhir, 4) }}</td>
                                                            <td class="px-3 py-2.5">
                                                                <span class="rounded-full bg-[#fde8d7] px-2.5 py-0.5 text-[11px] font-bold uppercase text-[#b84b0a]">
                                                                    {{ str_replace('_', ' ', strtoupper($h->predikat)) }}
                                                                </span>
                                                            </td>
                                                            <td class="px-3 py-2.5 text-xs text-[#4d3023]">{{ $h->rekomendasi }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </section>
                @endif
            </div>

            {{-- Kolom Kanan (4/12): Bobot Kriteria & Catatan Kejadian --}}
            <aside class="lg:col-span-4 space-y-6">
                <section class="koat-card p-6 border border-[#f5e7dc]">
                    <div class="flex items-center justify-between gap-2 mb-4 border-b border-[#f0e2d6] pb-3">
                        <h2 class="text-base font-extrabold text-[#4d3023]">{{ __('Pengaturan Bobot Kriteria') }}</h2>
                        <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-extrabold text-emerald-800">{{ __('TOTAL 1.00') }}</span>
                    </div>

                    <div class="space-y-5">
                        @foreach ($jabatanDinilai as $jab)
                            @php $kritList = $kriteriaPerJabatan->get($jab->id, collect()); @endphp
                            <form method="POST" action="{{ route('penilaian.bobot', $jab) }}" class="rounded-2xl border border-[#efe3da] bg-[#fff9f4]/60 p-4 space-y-3">
                                @csrf
                                <div class="text-xs font-extrabold uppercase tracking-wider text-[#ff7900]">{{ __($jab->nama) }}</div>
                                <div class="space-y-2.5">
                                    @foreach ($kritList as $kr)
                                        <div>
                                            <div class="flex items-center justify-between text-xs mb-1">
                                                <label class="font-bold text-[#4d3023]">{{ $kr->kode }} ({{ $kr->nama }})</label>
                                                <input type="number" step="0.01" name="bobot[{{ $kr->kode }}]" value="{{ $kr->bobot }}" required
                                                       class="w-24 rounded-xl border border-[#e5d8ce] bg-white px-2 py-0.5 text-right font-mono text-xs font-bold text-[#4d3023]">
                                            </div>
                                            <div class="h-1.5 w-full rounded-full bg-[#efe3da] overflow-hidden">
                                                <div class="h-full rounded-full bg-[#ff7900]" style="width: {{ min(100, max(5, ((float) $kr->bobot) * 100)) }}%"></div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                                <div class="pt-2 space-y-2">
                                    <input type="text" name="alasan" required placeholder="{{ __('Alasan perubahan bobot') }}"
                                           class="w-full rounded-xl border border-[#e5d8ce] bg-white px-3 py-1.5 text-xs text-[#4d3023]">
                                    <button type="submit"
                                            class="w-full rounded-xl bg-[#4d3023] px-3 py-2 text-xs font-bold text-white hover:bg-[#3b2319] transition cursor-pointer">
                                        {{ __('Simpan Bobot :jabatan', ['jabatan' => __($jab->nama)]) }}
                                    </button>
                                </div>
                            </form>
                        @endforeach
                    </div>
                </section>

                <section class="koat-card p-6 border border-[#f5e7dc]">
                    <h2 class="text-base font-extrabold text-[#4d3023] mb-3 border-b border-[#f0e2d6] pb-2.5">
                        {{ __('Catat Kejadian Harian (Kualitas / Kerja Sama)') }}
                    </h2>
                    <form method="POST" action="{{ route('penilaian.kejadian') }}" class="space-y-3">
                        @csrf
                        <div>
                            <label class="block text-xs font-bold text-[#4d3023] mb-1">{{ __('Karyawan') }}</label>
                            <select name="karyawan_id" required
                                    class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2 text-sm text-[#4d3023]">
                                @foreach ($stafOperasional as $st)
                                    <option value="{{ $st->id }}">{{ $st->nama }} ({{ __($st->jabatan?->nama) }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="grid gap-2.5 sm:grid-cols-3">
                            <div>
                                <label class="block text-xs font-bold text-[#4d3023] mb-1">{{ __('Tipe') }}</label>
                                <select name="tipe" required class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-2.5 py-2 text-xs text-[#4d3023]">
                                    <option value="positif">{{ __('Positif') }}</option>
                                    <option value="netral">{{ __('Netral') }}</option>
                                    <option value="negatif">{{ __('Negatif') }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#4d3023] mb-1">{{ __('Skor (1–5)') }}</label>
                                <input type="number" name="skor" min="1" max="5" value="4" required
                                       class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3 py-2 text-xs text-[#4d3023]">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#4d3023] mb-1">{{ __('Tanggal') }}</label>
                                <input type="date" name="tanggal_kejadian" value="{{ now()->toDateString() }}" required
                                       class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-2.5 py-2 text-xs text-[#4d3023]">
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-[#4d3023] mb-1">{{ __('Deskripsi Bukti') }}</label>
                            <input type="text" name="deskripsi" required placeholder="{{ __('Contoh: Menjaga kebersihan bar saat jam sibuk') }}"
                                   class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2 text-sm text-[#4d3023]">
                        </div>
                        <button type="submit"
                                class="w-full rounded-2xl bg-[#ff7900] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#e56d00] transition cursor-pointer">
                            {{ __('Simpan Catatan Kejadian') }}
                        </button>
                    </form>
                </section>
            </aside>
        </div>
    </div>
@endsection
