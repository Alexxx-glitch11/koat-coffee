@extends('layouts.app')

@section('judul', 'Dashboard Kinerja')

@section('isi')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">Dashboard Kinerja</h1>
            @if ($adalahManajer)
                <p class="text-sm text-stone-600">Ringkasan evaluasi seluruh karyawan per kelompok jabatan.</p>
            @else
                <p class="text-sm text-stone-600">Rincian nilai dan evaluasi kinerja pribadi Anda ({{ auth()->user()->nama }}).</p>
            @endif
        </div>

        @if ($daftarPeriode->isNotEmpty())
            <form method="GET" action="{{ route('kinerja.index') }}" class="flex items-center gap-2">
                <select name="periode_id" class="rounded border border-stone-300 px-3 py-2 text-sm">
                    @foreach ($daftarPeriode as $per)
                        <option value="{{ $per->id }}" @selected($periodeAktif?->id === $per->id)>{{ $per->nama }} ({{ strtoupper($per->status) }})</option>
                    @endforeach
                </select>
                <button type="submit" class="rounded bg-stone-900 px-4 py-2 text-sm font-medium text-white hover:bg-stone-700">Pilih Periode</button>
            </form>
        @endif
    </div>

    @if (! $periodeAktif)
        <div class="rounded-lg border border-stone-200 bg-white p-6 text-sm text-stone-600">
            Belum ada periode penilaian yang tersedia.
        </div>
    @elseif ($adalahManajer)
        {{-- Tampilan Manajer: Semua Karyawan per Jabatan --}}
        <div class="space-y-6">
            @foreach ($jabatanMap as $jabatanId => $jab)
                @php
                    $daftarHasil = $hasilPerJabatan->get($jabatanId, collect());
                    $tampilkanRanking = $daftarHasil->count() >= $minKelompokPeringkat;
                @endphp
                <section class="rounded-lg border border-stone-200 bg-white p-4 shadow-sm">
                    <h2 class="text-lg font-semibold">Kelompok Jabatan: {{ $jab->nama }}</h2>
                    @if ($daftarHasil->isEmpty())
                        <p class="mt-2 text-sm text-stone-600">Belum ada hasil SAW untuk kelompok jabatan ini.</p>
                    @else
                        @if (! $tampilkanRanking)
                            <p class="mt-1 text-xs text-stone-500">
                                Kelompok evaluasi kurang dari {{ $minKelompokPeringkat }} orang ({{ $daftarHasil->count() }} orang): hanya skor tanpa peringkat yang ditampilkan.
                            </p>
                        @endif
                        <div class="mt-3 overflow-x-auto">
                            <table class="w-full border-collapse text-left text-sm">
                                <thead>
                                    <tr class="border-b border-stone-200 bg-stone-50 text-xs uppercase text-stone-600">
                                        @if ($tampilkanRanking)
                                            <th class="px-3 py-2">Peringkat</th>
                                        @endif
                                        <th class="px-3 py-2">Nama Karyawan</th>
                                        <th class="px-3 py-2">Skor Akhir</th>
                                        <th class="px-3 py-2">Predikat</th>
                                        <th class="px-3 py-2">Rekomendasi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-stone-200">
                                    @foreach ($daftarHasil as $h)
                                        <tr>
                                            @if ($tampilkanRanking)
                                                <td class="px-3 py-2 font-bold">#{{ $h->ranking }}</td>
                                            @endif
                                            <td class="px-3 py-2 font-medium">{{ $h->karyawan?->nama }}</td>
                                            <td class="px-3 py-2 font-mono">{{ number_format((float) $h->skor_akhir, 4) }}</td>
                                            <td class="px-3 py-2">{{ str_replace('_', ' ', strtoupper($h->predikat)) }}</td>
                                            <td class="px-3 py-2 text-xs text-stone-700">
                                                <div>{{ $h->rekomendasi }}</div>
                                                @if (! empty($keteranganC6PerKaryawan[$h->karyawan_id]))
                                                    <div class="mt-0.5 text-stone-500">{{ $keteranganC6PerKaryawan[$h->karyawan_id] }}</div>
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

            @if (isset($daftarPenilaian) && $daftarPenilaian->isNotEmpty())
                <section class="rounded-lg border border-stone-200 bg-white p-4 shadow-sm">
                    <h2 class="text-lg font-semibold">Ringkasan Penilaian Sejawat &amp; Kriteria C6</h2>
                    <div class="mt-3 divide-y divide-stone-200 text-sm">
                        @foreach ($daftarPenilaian as $p)
                            @php
                                $sej = $sejawatPerKaryawan[$p->karyawan_id] ?? null;
                                $ketC6 = $keteranganC6PerKaryawan[$p->karyawan_id] ?? null;
                            @endphp
                            <div class="py-2 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <span class="font-medium">{{ $p->karyawan?->nama }}</span>
                                    <span class="text-xs text-stone-500">({{ $p->jabatan?->nama }})</span>
                                </div>
                                <div class="text-xs text-stone-700">
                                    @if ($sej)
                                        <span>{{ $sej['keterangan'] }}</span>
                                        @if (! empty($sej['anonimitas_terbatas']))
                                            <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-800">anonimitas terbatas</span>
                                        @endif
                                    @endif
                                    @if ($ketC6)
                                        <div class="text-stone-500">{{ $ketC6 }}</div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    @else
        {{-- Tampilan Karyawan (Barista / Kasir): HANYA skor dan rincian milik sendiri --}}
        <div class="space-y-6">
            <section class="rounded-lg border border-stone-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-semibold">Ringkasan Hasil Evaluasi Anda ({{ $periodeAktif->nama }})</h2>
                @if (! $hasilSendiri)
                    <p class="mt-2 text-sm text-stone-600">Hasil akhir SAW untuk periode ini belum diterbitkan oleh manajer.</p>
                @else
                    <div class="mt-4 grid gap-4 sm:grid-cols-3">
                        <div class="rounded border border-stone-200 bg-stone-50 p-4">
                            <div class="text-xs font-medium text-stone-600">Skor Akhir Anda</div>
                            <div class="mt-1 font-mono text-2xl font-bold">{{ number_format((float) $hasilSendiri->skor_akhir, 4) }}</div>
                        </div>
                        <div class="rounded border border-stone-200 bg-stone-50 p-4">
                            <div class="text-xs font-medium text-stone-600">Predikat Kinerja</div>
                            <div class="mt-1 text-xl font-bold">{{ str_replace('_', ' ', strtoupper($hasilSendiri->predikat)) }}</div>
                        </div>
                        <div class="rounded border border-stone-200 bg-stone-50 p-4">
                            <div class="text-xs font-medium text-stone-600">Catatan Evaluasi</div>
                            <div class="mt-1 text-xs text-stone-800">{{ $hasilSendiri->rekomendasi }}</div>
                        </div>
                    </div>
                @endif
            </section>

            <section class="rounded-lg border border-stone-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-semibold">Rincian Nilai Kriteria Anda (C1–C6)</h2>
                @if (! $penilaianSendiri || $penilaianSendiri->detail->isEmpty())
                    <p class="mt-2 text-sm text-stone-600">Belum ada rincian kriteria yang dihitung untuk periode ini.</p>
                @else
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full border-collapse text-left text-sm">
                            <thead>
                                <tr class="border-b border-stone-200 bg-stone-50 text-xs uppercase text-stone-600">
                                    <th class="px-3 py-2">Kode</th>
                                    <th class="px-3 py-2">Kriteria</th>
                                    <th class="px-3 py-2">Nilai Mentah</th>
                                    <th class="px-3 py-2">Nilai Normalisasi (Patokan)</th>
                                    <th class="px-3 py-2">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-stone-200">
                                @foreach ($penilaianSendiri->detail->sortBy(fn ($d) => $d->kriteria?->kode) as $d)
                                    @php
                                        $sembunyikanRincianSejawatC6 = $d->kriteria?->kode === 'C6'
                                            && $sejawatSendiri !== null
                                            && $sejawatSendiri['nilai'] === null
                                            && ! str_contains((string) $d->keterangan, 'Tanpa penilaian rekan');
                                    @endphp
                                    <tr>
                                        <td class="px-3 py-2 font-semibold">{{ $d->kriteria?->kode }}</td>
                                        <td class="px-3 py-2">{{ $d->kriteria?->nama }}</td>
                                        <td class="px-3 py-2 font-mono">{{ $d->nilai_mentah !== null ? number_format((float) $d->nilai_mentah, 2) : '-' }}</td>
                                        <td class="px-3 py-2 font-mono">{{ $d->nilai_normalisasi !== null ? number_format((float) $d->nilai_normalisasi, 4) : '-' }}</td>
                                        <td class="px-3 py-2 text-xs text-stone-600">
                                            {{ $sembunyikanRincianSejawatC6 ? 'Penilaian rekan belum cukup untuk ditampilkan' : $d->keterangan }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            @if ($sejawatSendiri !== null)
                <section class="rounded-lg border border-stone-200 bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-semibold">Ringkasan Penilaian Sejawat Anonim</h2>
                    @if ($sejawatSendiri['nilai'] !== null)
                        <p class="mt-2 text-sm text-stone-700">
                            Rata-rata penilaian dari <strong>{{ $sejawatSendiri['jumlah_penilai'] }}</strong> rekan kerja:
                            <span class="font-mono text-lg font-bold">{{ number_format((float) $sejawatSendiri['nilai'], 2) }}</span> / 5.00
                        </p>
                    @else
                        <p class="mt-2 text-sm text-stone-600">{{ $sejawatSendiri['keterangan'] }}</p>
                    @endif
                </section>
            @endif
        </div>
    @endif
@endsection
