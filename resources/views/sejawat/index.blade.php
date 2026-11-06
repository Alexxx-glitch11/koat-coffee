@extends('layouts.app')

@section('judul', 'Penilaian Sejawat')

@section('isi')
    <div class="mx-auto max-w-3xl">
        <div class="mb-6">
            <h1 class="text-2xl font-bold">Penilaian Sejawat Dua Mingguan</h1>
            <p class="mt-1 text-sm text-stone-600">
                Berikan penilaian objektif untuk rekan kerja yang bekerja bersama Anda minimal {{ config('koat.sejawat.min_shift_bersama', 5) }} shift pada putaran ini.
                Skor individual bersifat rahasia dan tidak memiliki kolom komentar bebas.
            </p>
        </div>

        <form method="POST" action="{{ route('sejawat.kirim') }}" class="rounded-lg border border-stone-200 bg-white p-6 shadow-sm space-y-4">
            @csrf

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="periode_penilaian_id" class="block text-xs font-medium text-stone-700">Periode Penilaian</label>
                    <select id="periode_penilaian_id" name="periode_penilaian_id" required class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
                        @foreach ($daftarPeriode as $per)
                            <option value="{{ $per->id }}">{{ $per->nama }} ({{ $per->tanggal_mulai->format('Y-m-d') }} s/d {{ $per->tanggal_selesai->format('Y-m-d') }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="putaran_ke" class="block text-xs font-medium text-stone-700">Putaran Dua Mingguan Ke-</label>
                    <select id="putaran_ke" name="putaran_ke" required class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
                        <option value="1" @selected((int) old('putaran_ke', $putaranBawaan ?? 1) === 1)>Putaran 1 (Hari 1–14)</option>
                        <option value="2" @selected((int) old('putaran_ke', $putaranBawaan ?? 1) === 2)>Putaran 2 (Hari 15–Akhir Periode)</option>
                    </select>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label for="penilai_id" class="block text-xs font-medium text-stone-700">Nama Anda (Penilai)</label>
                    <select id="penilai_id" name="penilai_id" required class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
                        @foreach ($staf as $s)
                            <option value="{{ $s->id }}" @selected(auth()->id() === $s->id)>{{ $s->nama }} ({{ $s->jabatan?->nama }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="dinilai_id" class="block text-xs font-medium text-stone-700">Rekan yang Dinilai</label>
                    <select id="dinilai_id" name="dinilai_id" required class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
                        @foreach ($staf as $s)
                            @if (in_array($s->jabatan?->kode, ['barista', 'kasir'], true))
                                <option value="{{ $s->id }}">{{ $s->nama }} ({{ $s->jabatan?->nama }})</option>
                            @endif
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="pin" class="block text-xs font-medium text-stone-700">PIN Penilai (wajib)</label>
                    <input id="pin" type="password" inputmode="numeric" maxlength="6" name="pin" placeholder="6 digit PIN" required autocomplete="off" class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
                </div>
            </div>

            <div class="border-t border-stone-200 pt-4 space-y-4">
                <h2 class="text-sm font-semibold text-stone-800">Pertanyaan Penilaian (Skala 1 = Sangat Kurang s/d 5 = Sangat Baik)</h2>
                @foreach ($pertanyaan as $kode => $teks)
                    <div class="rounded border border-stone-200 p-3">
                        <label class="block text-sm font-medium text-stone-800">{{ $teks }}</label>
                        <div class="mt-2 flex flex-wrap gap-4 text-sm">
                            @for ($nilai = 1; $nilai <= 5; $nilai++)
                                <label class="inline-flex items-center gap-1.5">
                                    <input type="radio" name="skor[{{ $kode }}]" value="{{ $nilai }}" @checked($nilai === 4) required>
                                    <span>{{ $nilai }}</span>
                                </label>
                            @endfor
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="pt-2">
                <button type="submit" class="w-full rounded bg-stone-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-stone-700">
                    Kirim Penilaian Sejawat
                </button>
            </div>
        </form>
    </div>
@endsection
