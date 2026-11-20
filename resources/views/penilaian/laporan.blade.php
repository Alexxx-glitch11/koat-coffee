@extends('layouts.app')

@section('judul', __('Laporan Kinerja') . ' ' . $periode->nama)

@section('isi')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4 print:hidden">
        <a href="{{ route('penilaian.index', ['periode_id' => $periode->id]) }}" class="rounded border border-stone-300 bg-white px-3 py-1.5 text-sm hover:bg-stone-50">
            &larr; {{ __('Kembali ke Pengelolaan Penilaian') }}
        </a>
        <button type="button" onclick="window.print()" class="rounded bg-stone-900 px-4 py-2 text-sm font-medium text-white hover:bg-stone-700">
            {{ __('Cetak Laporan') }}
        </button>
    </div>

    <div class="rounded-lg border border-stone-200 bg-white p-6 shadow-sm print:border-0 print:p-0 print:shadow-none">
        <div class="border-b border-stone-200 pb-4">
            <h1 class="text-2xl font-bold">{{ __('Laporan Evaluasi Kinerja Karyawan — Koat Cafe') }}</h1>
            <p class="mt-1 text-sm text-stone-600">
                {{ __('Periode:') }} <strong>{{ $periode->nama }}</strong>
                ({{ $periode->tanggal_mulai->format('Y-m-d') }} {{ __('s/d') }} {{ $periode->tanggal_selesai->format('Y-m-d') }})
                &mdash; {{ __('Status:') }} <span class="uppercase font-semibold">{{ __($periode->status) }}</span>
            </p>
        </div>

        <div class="mt-6 space-y-8">
            @foreach ($jabatanDinilai as $jabatanId => $jab)
                @php
                    $daftarHasil = $hasilPerJabatan->get($jabatanId, collect());
                    $tampilkanRanking = $daftarHasil->count() >= $minKelompokPeringkat;
                @endphp
                <section>
                    <h2 class="text-lg font-semibold">{{ __('Jabatan:') }} {{ __($jab->nama) }}</h2>
                    @if ($daftarHasil->isEmpty())
                        <p class="mt-2 text-sm text-stone-600">{{ __('Belum ada hasil evaluasi untuk jabatan ini.') }}</p>
                    @else
                        @if (! $tampilkanRanking)
                            <p class="mt-1 text-xs text-stone-500">
                                {{ __('Kelompok evaluasi kurang dari :min orang (:jumlah orang): hanya skor dan predikat yang ditampilkan tanpa peringkat.', ['min' => $minKelompokPeringkat, 'jumlah' => $daftarHasil->count()]) }}
                            </p>
                        @endif
                        <div class="mt-3 overflow-x-auto">
                            <table class="w-full border-collapse text-left text-sm">
                                <thead>
                                    <tr class="border-b border-stone-300 bg-stone-50 text-xs uppercase text-stone-700">
                                        @if ($tampilkanRanking)
                                            <th class="px-3 py-2">{{ __('Peringkat') }}</th>
                                        @endif
                                        <th class="px-3 py-2">{{ __('Nama Karyawan') }}</th>
                                        <th class="px-3 py-2">{{ __('Skor Akhir') }}</th>
                                        <th class="px-3 py-2">{{ __('Predikat') }}</th>
                                        <th class="px-3 py-2">{{ __('Rekomendasi Sistem') }}</th>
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
        </div>
    </div>
@endsection
