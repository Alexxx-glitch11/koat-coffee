@extends('layouts.app')

@section('judul', __('Dashboard Kinerja'))

@section('isi')
    <div class="space-y-5">
        {{-- Header Bar Atas Full-Width --}}
        <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-[#ff7900]"></span>
                    <h1 class="text-xl font-extrabold tracking-tight text-[#4d3023]">{{ __('Dashboard Kinerja') }}</h1>
                </div>
                @if ($adalahManajer)
                    <p class="mt-0.5 pl-5 text-xs text-[#85868a]">{{ __('Ringkasan evaluasi seluruh karyawan per kelompok jabatan.') }}</p>
                @else
                    <p class="mt-0.5 pl-5 text-xs text-[#85868a]">{{ __('Rincian nilai dan evaluasi kinerja pribadi Anda (:nama).', ['nama' => auth()->user()->nama]) }}</p>
                @endif
            </div>

            @if ($adalahManajer)
                <a href="{{ route('penilaian.index') }}"
                   class="rounded-2xl bg-[#ff7900] px-5 py-2 text-xs sm:text-sm font-bold text-white shadow-sm hover:bg-[#e56d00] transition">
                    {{ __('Kelola Penilaian & SAW') }}
                </a>
            @endif
        </div>

        {{-- Bar Pemilih Periode --}}
        @if ($daftarPeriode->isNotEmpty())
            <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-3">
                <form method="GET" action="{{ route('kinerja.index') }}" class="flex flex-wrap items-center gap-2.5 flex-1">
                    <label for="periode_id" class="text-xs font-bold text-[#4d3023]">{{ __('Periode penilaian') }}</label>
                    <select id="periode_id" name="periode_id"
                            class="min-w-[220px] flex-1 max-w-md rounded-2xl border border-[#e5d8ce] bg-white px-4 py-2 text-sm font-medium text-[#4d3023] focus:border-[#ff820c] focus:outline-none">
                        @foreach ($daftarPeriode as $per)
                            <option value="{{ $per->id }}" @selected($periodeAktif?->id === $per->id)>{{ $per->nama }} ({{ strtoupper($per->status) }})</option>
                        @endforeach
                    </select>
                    <button type="submit"
                            class="rounded-2xl bg-[#ff7900] px-5 py-2 text-xs sm:text-sm font-bold text-white hover:bg-[#e56d00] transition cursor-pointer">
                        {{ __('Pilih Periode') }}
                    </button>
                </form>

                @if ($periodeAktif)
                    <span class="rounded-full bg-emerald-100 px-3.5 py-1 text-xs font-extrabold uppercase text-emerald-800">
                        {{ __($periodeAktif->status) }}
                    </span>
                @endif
            </div>
        @endif

        @if (! $periodeAktif)
            <div class="koat-card p-6 border border-[#f5e7dc] text-sm text-[#85868a]">
                {{ __('Belum ada periode penilaian yang tersedia.') }}
            </div>
        @elseif ($adalahManajer)
            {{-- Tampilan Manajer: Semua Karyawan per Jabatan + Ringkasan Sejawat --}}
            <div class="grid gap-6 lg:grid-cols-12 items-start">
                <div class="lg:col-span-8 space-y-5">
                    @foreach ($jabatanMap as $jabatanId => $jab)
                        @php
                            $daftarHasil = $hasilPerJabatan->get($jabatanId, collect());
                            $tampilkanRanking = $daftarHasil->count() >= $minKelompokPeringkat;
                        @endphp
                        <section class="koat-card p-6 border border-[#f5e7dc]">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-[#f0e2d6] pb-3">
                                <h2 class="text-base sm:text-lg font-extrabold text-[#4d3023]">{{ __('Kelompok Jabatan:') }} {{ __($jab->nama) }}</h2>
                                <span class="rounded-full bg-[#fde8d7] px-3 py-0.5 text-xs font-bold text-[#b84b0a]">
                                    {{ __(':jumlah orang', ['jumlah' => $daftarHasil->count()]) }} {{ $tampilkanRanking ? __('• berperingkat') : __('• skor saja') }}
                                </span>
                            </div>

                            @if ($daftarHasil->isEmpty())
                                <p class="text-sm text-[#85868a]">{{ __('Belum ada hasil SAW untuk kelompok jabatan ini.') }}</p>
                            @else
                                @if (! $tampilkanRanking)
                                    <p class="mb-3 text-xs text-[#85868a]">
                                        {{ __('Kelompok evaluasi kurang dari :min orang (:jumlah orang): hanya skor tanpa peringkat yang ditampilkan.', ['min' => $minKelompokPeringkat, 'jumlah' => $daftarHasil->count()]) }}
                                    </p>
                                @endif
                                <div class="overflow-x-auto">
                                    <table class="w-full border-collapse text-left text-sm">
                                        <thead>
                                            <tr class="border-b border-[#f0e2d6] text-[11px] font-extrabold uppercase tracking-wider text-[#85868a]">
                                                @if ($tampilkanRanking)
                                                    <th class="px-3 py-2.5">{{ __('Peringkat') }}</th>
                                                @endif
                                                <th class="px-3 py-2.5">{{ __('Nama Karyawan') }}</th>
                                                <th class="px-3 py-2.5">{{ __('Skor Akhir') }}</th>
                                                <th class="px-3 py-2.5">{{ __('Predikat') }}</th>
                                                <th class="px-3 py-2.5">{{ __('Rekomendasi') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-[#f0e2d6]">
                                            @foreach ($daftarHasil as $h)
                                                <tr class="hover:bg-[#fff9f4]/70 transition">
                                                    @if ($tampilkanRanking)
                                                        <td class="px-3 py-3 font-extrabold text-[#ff7900]">#{{ $h->ranking }}</td>
                                                    @endif
                                                    <td class="px-3 py-3 font-bold text-[#4d3023]">{{ $h->karyawan?->nama }}</td>
                                                    <td class="px-3 py-3 font-mono font-bold text-[#4d3023]">{{ number_format((float) $h->skor_akhir, 4) }}</td>
                                                    <td class="px-3 py-3">
                                                        <span class="rounded-full bg-[#fde8d7] px-2.5 py-0.5 text-[11px] font-bold uppercase text-[#b84b0a]">
                                                            {{ str_replace('_', ' ', strtoupper($h->predikat)) }}
                                                        </span>
                                                    </td>
                                                    <td class="px-3 py-3 text-xs text-[#4d3023]">
                                                        <div>{{ $h->rekomendasi }}</div>
                                                        @if (! empty($keteranganC6PerKaryawan[$h->karyawan_id]))
                                                            <div class="mt-0.5 text-[#85868a]">{{ $keteranganC6PerKaryawan[$h->karyawan_id] }}</div>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </section>
                    @endforeach
                </div>

                <aside class="lg:col-span-4 space-y-5">
                    @if (isset($daftarPenilaian) && $daftarPenilaian->isNotEmpty())
                        <section class="koat-card p-6 border border-[#f5e7dc]">
                            <h2 class="text-base font-extrabold text-[#4d3023] mb-3 border-b border-[#f0e2d6] pb-2.5">
                                {{ __('Ringkasan Penilaian Sejawat & Kriteria C6') }}
                            </h2>
                            <div class="divide-y divide-[#f0e2d6] text-xs sm:text-sm">
                                @foreach ($daftarPenilaian as $p)
                                    @php
                                        $sej = $sejawatPerKaryawan[$p->karyawan_id] ?? null;
                                        $ketC6 = $keteranganC6PerKaryawan[$p->karyawan_id] ?? null;
                                    @endphp
                                    <div class="py-2.5 space-y-1">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-bold text-[#4d3023]">{{ $p->karyawan?->nama }}</span>
                                            <span class="text-[11px] text-[#85868a]">{{ __($p->jabatan?->nama) }}</span>
                                        </div>
                                        <div class="text-xs text-[#4d3023]">
                                            @if ($sej)
                                                <span>{{ $sej['keterangan'] }}</span>
                                                @if (! empty($sej['anonimitas_terbatas']))
                                                    <span class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">{{ __('anonimitas terbatas') }}</span>
                                                @endif
                                            @endif
                                            @if ($ketC6)
                                                <div class="text-[#85868a] mt-0.5">{{ $ketC6 }}</div>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endif

                    <section class="koat-card p-6 border border-[#f5e7dc]">
                        <h2 class="text-base font-extrabold text-[#4d3023] mb-4">{{ __('Cara membaca hasil') }}</h2>
                        <div class="space-y-3.5 text-xs">
                            <div class="flex items-start gap-3">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] font-extrabold text-[#ff7900]">01</span>
                                <div>
                                    <p class="font-bold text-[#4d3023]">{{ __('Peringkat mulai dari :min orang', ['min' => $minKelompokPeringkat]) }}</p>
                                    <p class="text-[#85868a]">{{ __('Kelompok kecil hanya menampilkan skor dan predikat.') }}</p>
                                </div>
                            </div>
                            <div class="flex items-start gap-3">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] font-extrabold text-[#ff7900]">02</span>
                                <div>
                                    <p class="font-bold text-[#4d3023]">{{ __('Skor sama berbagi peringkat') }}</p>
                                    <p class="text-[#85868a]">{{ __('Hasil seri akan mengikuti peringkat bersama.') }}</p>
                                </div>
                            </div>
                            <div class="flex items-start gap-3">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] font-extrabold text-[#ff7900]">03</span>
                                <div>
                                    <p class="font-bold text-[#4d3023]">{{ __('Data tidak lengkap dikecualikan') }}</p>
                                    <p class="text-[#85868a]">{{ __('Nilai kosong tidak dihitung sebagai nol.') }}</p>
                                </div>
                            </div>
                        </div>
                    </section>
                </aside>
            </div>
        @else
            {{-- Tampilan Karyawan (Barista / Kasir): HANYA skor dan rincian milik sendiri --}}
            <div class="space-y-6">
                <section class="koat-card p-6 border border-[#f5e7dc]">
                    <h2 class="text-lg font-extrabold text-[#4d3023]">{{ __('Ringkasan Hasil Evaluasi Anda (:periode)', ['periode' => $periodeAktif->nama]) }}</h2>
                    @if (! $hasilSendiri)
                        <p class="mt-2 text-sm text-[#85868a]">{{ __('Hasil akhir SAW untuk periode ini belum diterbitkan oleh manajer.') }}</p>
                    @else
                        <div class="mt-4 grid gap-4 sm:grid-cols-3">
                            <div class="rounded-2xl border border-[#efe3da] bg-[#fff9f4] p-4">
                                <div class="text-xs font-bold uppercase tracking-wider text-[#85868a]">{{ __('Skor Akhir Anda') }}</div>
                                <div class="mt-1 font-mono text-2xl font-extrabold text-[#4d3023]">{{ number_format((float) $hasilSendiri->skor_akhir, 4) }}</div>
                            </div>
                            <div class="rounded-2xl border border-[#efe3da] bg-[#fff9f4] p-4">
                                <div class="text-xs font-bold uppercase tracking-wider text-[#85868a]">{{ __('Predikat Kinerja') }}</div>
                                <div class="mt-1 text-xl font-extrabold text-[#ff7900]">{{ str_replace('_', ' ', strtoupper($hasilSendiri->predikat)) }}</div>
                            </div>
                            <div class="rounded-2xl border border-[#efe3da] bg-[#fff9f4] p-4">
                                <div class="text-xs font-bold uppercase tracking-wider text-[#85868a]">{{ __('Catatan Evaluasi') }}</div>
                                <div class="mt-1 text-xs font-medium text-[#4d3023]">{{ $hasilSendiri->rekomendasi }}</div>
                            </div>
                        </div>
                    @endif
                </section>

                <section class="koat-card p-6 border border-[#f5e7dc]">
                    <h2 class="text-lg font-extrabold text-[#4d3023]">{{ __('Rincian Nilai Kriteria Anda (C1–C6)') }}</h2>
                    @if (! $penilaianSendiri || $penilaianSendiri->detail->isEmpty())
                        <p class="mt-2 text-sm text-[#85868a]">{{ __('Belum ada rincian kriteria yang dihitung untuk periode ini.') }}</p>
                    @else
                        <div class="mt-3 overflow-x-auto">
                            <table class="w-full border-collapse text-left text-sm">
                                <thead>
                                    <tr class="border-b border-[#f0e2d6] text-[11px] font-extrabold uppercase tracking-wider text-[#85868a]">
                                        <th class="px-3 py-2.5">{{ __('Kode') }}</th>
                                        <th class="px-3 py-2.5">{{ __('Kriteria') }}</th>
                                        <th class="px-3 py-2.5">{{ __('Nilai Mentah') }}</th>
                                        <th class="px-3 py-2.5">{{ __('Nilai Normalisasi (Patokan)') }}</th>
                                        <th class="px-3 py-2.5">{{ __('Keterangan') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#f0e2d6]">
                                    @foreach ($penilaianSendiri->detail->sortBy(fn ($d) => $d->kriteria?->kode) as $d)
                                        @php
                                            $sembunyikanRincianSejawatC6 = $d->kriteria?->kode === 'C6'
                                                && $sejawatSendiri !== null
                                                && $sejawatSendiri['nilai'] === null
                                                && ! str_contains((string) $d->keterangan, 'Tanpa penilaian rekan');
                                        @endphp
                                        <tr class="hover:bg-[#fff9f4]/70 transition">
                                            <td class="px-3 py-2.5 font-extrabold text-[#ff7900]">{{ $d->kriteria?->kode }}</td>
                                            <td class="px-3 py-2.5 font-semibold text-[#4d3023]">{{ $d->kriteria?->nama }}</td>
                                            <td class="px-3 py-2.5 font-mono text-[#4d3023]">{{ $d->nilai_mentah !== null ? number_format((float) $d->nilai_mentah, 2) : '-' }}</td>
                                            <td class="px-3 py-2.5 font-mono text-[#4d3023]">{{ $d->nilai_normalisasi !== null ? number_format((float) $d->nilai_normalisasi, 4) : '-' }}</td>
                                            <td class="px-3 py-2.5 text-xs text-[#85868a]">
                                                {{ $sembunyikanRincianSejawatC6 ? __('Penilaian rekan belum cukup untuk ditampilkan') : $d->keterangan }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>

                @if ($sejawatSendiri !== null)
                    <section class="koat-card p-6 border border-[#f5e7dc]">
                        <h2 class="text-lg font-extrabold text-[#4d3023]">{{ __('Ringkasan Penilaian Sejawat Anonim') }}</h2>
                        @if ($sejawatSendiri['nilai'] !== null)
                            <p class="mt-2 text-sm text-[#4d3023]">
                                {{ __('Rata-rata penilaian dari') }} <strong>{{ $sejawatSendiri['jumlah_penilai'] }}</strong> {{ __('rekan kerja:') }}
                                <span class="font-mono text-lg font-extrabold text-[#ff7900]">{{ number_format((float) $sejawatSendiri['nilai'], 2) }}</span> / 5.00
                            </p>
                        @else
                            <p class="mt-2 text-sm text-[#85868a]">{{ $sejawatSendiri['keterangan'] }}</p>
                        @endif
                    </section>
                @endif
            </div>
        @endif
    </div>
@endsection
