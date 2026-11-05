@extends('layouts.app')

@section('judul', 'Penilaian & SAW')

@section('isi')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">Penilaian Kinerja & SAW (Manajer)</h1>
            <p class="text-sm text-stone-600">Kelola periode penilaian, hitung kriteria otomatis, isi C5 & C6, jalankan SAW, dan finalisasi.</p>
        </div>
        @if ($periodeAktif)
            <div class="flex items-center gap-2">
                <a href="{{ route('penilaian.laporan', $periodeAktif) }}" class="rounded border border-stone-900 bg-white px-4 py-2 text-sm font-medium text-stone-900 hover:bg-stone-50">
                    Buka Laporan Cetak
                </a>
            </div>
        @endif
    </div>

    <div class="grid gap-6 md:grid-cols-2">
        {{-- Pilih Periode --}}
        <section class="rounded-lg border border-stone-200 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-semibold">Pilih Periode Penilaian</h2>
            @if ($daftarPeriode->isEmpty())
                <p class="mt-2 text-sm text-stone-600">Belum ada periode penilaian. Silakan buat periode baru di samping.</p>
            @else
                <form method="GET" action="{{ route('penilaian.index') }}" class="mt-3 flex flex-wrap items-end gap-3">
                    <div class="flex-1">
                        <label for="periode_id" class="block text-xs font-medium text-stone-700">Periode</label>
                        <select id="periode_id" name="periode_id" class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
                            @foreach ($daftarPeriode as $per)
                                <option value="{{ $per->id }}" @selected($periodeAktif?->id === $per->id)>
                                    {{ $per->nama }} ({{ $per->tanggal_mulai->format('Y-m-d') }} s/d {{ $per->tanggal_selesai->format('Y-m-d') }}) — [{{ strtoupper($per->status) }}]
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="rounded bg-stone-900 px-4 py-2 text-sm font-medium text-white hover:bg-stone-700">
                        Tampilkan
                    </button>
                </form>
            @endif
        </section>

        {{-- Buat Periode Baru --}}
        <section class="rounded-lg border border-stone-200 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-semibold">Buat Periode Baru</h2>
            <form method="POST" action="{{ route('penilaian.periode.buat') }}" class="mt-3 grid gap-3 sm:grid-cols-3">
                @csrf
                <div class="sm:col-span-3">
                    <label for="nama" class="block text-xs font-medium text-stone-700">Nama Periode</label>
                    <input id="nama" type="text" name="nama" required placeholder="Oktober 2026" class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label for="tanggal_mulai" class="block text-xs font-medium text-stone-700">Tanggal Mulai</label>
                    <input id="tanggal_mulai" type="date" name="tanggal_mulai" required class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label for="tanggal_selesai" class="block text-xs font-medium text-stone-700">Tanggal Selesai</label>
                    <input id="tanggal_selesai" type="date" name="tanggal_selesai" required class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="w-full rounded bg-stone-900 px-4 py-2 text-sm font-medium text-white hover:bg-stone-700">
                        Siapkan Periode
                    </button>
                </div>
            </form>
        </section>
    </div>

    @if ($periodeAktif)
        {{-- Status Hambatan & Tombol Aksi Periode --}}
        <section class="mt-6 rounded-lg border border-stone-200 bg-white p-4 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-lg font-semibold">
                        Periode Aktif: {{ $periodeAktif->nama }}
                        <span class="ml-2 rounded bg-stone-200 px-2 py-0.5 text-xs font-semibold uppercase">{{ $periodeAktif->status }}</span>
                    </h2>
                    <p class="text-xs text-stone-600">
                        Rentang: {{ $periodeAktif->tanggal_mulai->format('Y-m-d') }} s/d {{ $periodeAktif->tanggal_selesai->format('Y-m-d') }}
                    </p>
                </div>
                @if ($periodeAktif->status !== 'selesai')
                    <div class="flex flex-wrap items-center gap-3">
                        <form method="POST" action="{{ route('penilaian.hitung-otomatis', $periodeAktif) }}">
                            @csrf
                            <button type="submit" class="rounded bg-stone-800 px-4 py-2 text-sm font-medium text-white hover:bg-stone-700">
                                1. Hitung Nilai Otomatis (C1–C4)
                            </button>
                        </form>

                        <form method="POST" action="{{ route('penilaian.saw', $periodeAktif) }}" class="flex items-center gap-2">
                            @csrf
                            <input type="text" name="alasan_hitung_ulang" placeholder="Alasan hitung ulang (jika sudah pernah)" class="rounded border border-stone-300 px-3 py-2 text-xs">
                            <button type="submit" class="rounded bg-amber-700 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600">
                                2. Jalankan Perhitungan SAW
                            </button>
                        </form>

                        <form method="POST" action="{{ route('penilaian.finalisasi', $periodeAktif) }}">
                            @csrf
                            <button type="submit" class="rounded bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-600">
                                3. Finalisasi Periode
                            </button>
                        </form>
                    </div>
                @endif
            </div>

            <div class="mt-4 grid gap-3 sm:grid-cols-3">
                <div class="rounded border border-stone-200 p-3 text-xs">
                    <div class="font-semibold text-stone-700">Remake Belum Dikategorikan</div>
                    <div class="mt-1 text-lg font-bold">{{ $hambatan['remake_belum_dikategorikan'] ?? 0 }}</div>
                </div>
                <div class="rounded border border-stone-200 p-3 text-xs">
                    <div class="font-semibold text-stone-700">Void Belum Dikategorikan</div>
                    <div class="mt-1 text-lg font-bold">{{ $hambatan['void_belum_dikategorikan'] ?? 0 }}</div>
                </div>
                <div class="rounded border border-stone-200 p-3 text-xs">
                    <div class="font-semibold text-stone-700">Izin Pulang Awal Menunggu</div>
                    <div class="mt-1 text-lg font-bold">{{ $hambatan['izin_pulang_awal_menunggu'] ?? 0 }}</div>
                </div>
            </div>
        </section>

        {{-- Daftar Penilaian & Form Input Manual C5/C6 --}}
        <section class="mt-6 rounded-lg border border-stone-200 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-semibold">Daftar Penilaian Karyawan & Input Manual (C5 / C6)</h2>
            <div class="mt-4 space-y-4">
                @foreach ($daftarPenilaian as $p)
                    @php
                        $detailMap = $p->detail->keyBy(fn ($d) => $d->kriteria?->kode);
                        $sej = $agregatSejawat[$p->karyawan_id] ?? null;
                    @endphp
                    <div class="rounded border border-stone-200 p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="font-semibold">{{ $p->karyawan?->nama }}</span>
                                <span class="ml-2 rounded bg-stone-100 px-2 py-0.5 text-xs text-stone-700">{{ $p->jabatan?->nama }}</span>
                                <span class="ml-1 rounded bg-stone-100 px-2 py-0.5 text-xs uppercase text-stone-600">{{ $p->status }}</span>
                            </div>
                            <div class="text-xs text-stone-600">
                                Sejawat:
                                @if ($sej && $sej['nilai'] !== null)
                                    <span class="font-semibold text-emerald-700">{{ $sej['keterangan'] }}</span>
                                    @if (! empty($sej['anonimitas_terbatas']))
                                        <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-800">anonimitas terbatas</span>
                                    @endif
                                @else
                                    <span class="text-amber-700">{{ $sej['keterangan'] ?? 'Belum ada penilaian sejawat' }}</span>
                                @endif
                            </div>
                        </div>

                        <div class="mt-3 grid gap-2 sm:grid-cols-6">
                            @foreach (['C1', 'C2', 'C3', 'C4', 'C5', 'C6'] as $kodeKrit)
                                @php $d = $detailMap->get($kodeKrit); @endphp
                                <div class="rounded bg-stone-50 p-2 text-xs">
                                    <div class="font-semibold text-stone-700">{{ $kodeKrit }}</div>
                                    <div class="mt-0.5 text-sm font-bold">
                                        {{ $d && $d->nilai_mentah !== null ? number_format((float) $d->nilai_mentah, 2) : '-' }}
                                    </div>
                                    @if ($d?->keterangan)
                                        <div class="mt-0.5 truncate text-[11px] text-stone-500" title="{{ $d->keterangan }}">{{ $d->keterangan }}</div>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        @if ($p->status === 'draft' && $periodeAktif->status !== 'selesai')
                            <form method="POST" action="{{ route('penilaian.simpan-manual', $p) }}" class="mt-3 grid gap-3 border-t border-stone-100 pt-3 sm:grid-cols-5">
                                @csrf
                                <div>
                                    <label class="block text-xs font-medium text-stone-700">Skor C5 (1–5)</label>
                                    <input type="number" name="skor_c5" step="0.01" min="1" max="5" required value="{{ old('skor_c5', $detailMap->get('C5')?->nilai_mentah ?? 4) }}" class="mt-1 w-full rounded border border-stone-300 px-2 py-1.5 text-xs">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-stone-700">Catatan C5 (Rubrik)</label>
                                    <input type="text" name="catatan_c5" required value="{{ old('catatan_c5', $detailMap->get('C5')?->catatan ?? 'Sesuai SOP dan rapi') }}" class="mt-1 w-full rounded border border-stone-300 px-2 py-1.5 text-xs">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-stone-700">Skor Manajer C6 (1–5)</label>
                                    <input type="number" name="skor_manajer_c6" step="0.01" min="1" max="5" required value="{{ old('skor_manajer_c6', 4) }}" class="mt-1 w-full rounded border border-stone-300 px-2 py-1.5 text-xs">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-stone-700">Catatan C6</label>
                                    <input type="text" name="catatan_c6" required value="{{ old('catatan_c6', $detailMap->get('C6')?->catatan ?? 'Kooperatif saat pergantian shift') }}" class="mt-1 w-full rounded border border-stone-300 px-2 py-1.5 text-xs">
                                </div>
                                <div class="flex items-end">
                                    <button type="submit" class="w-full rounded bg-stone-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-stone-700">
                                        Simpan C5 & C6
                                    </button>
                                </div>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Hasil Perhitungan SAW --}}
        <section class="mt-6 rounded-lg border border-stone-200 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-semibold">Hasil Perhitungan SAW</h2>
            @if ($hasilPerJabatan->isEmpty())
                <p class="mt-2 text-sm text-stone-600">Belum ada hasil SAW untuk periode ini.</p>
            @else
                <div class="mt-4 space-y-6">
                    @foreach ($jabatanDinilai as $jab)
                        @php
                            $daftarHasil = $hasilPerJabatan->get($jab->id, collect());
                            $tampilkanRanking = $daftarHasil->count() >= $minKelompokPeringkat;
                        @endphp
                        <div>
                            <h3 class="text-sm font-semibold uppercase text-stone-700">
                                Kelompok Jabatan: {{ $jab->nama }} ({{ $daftarHasil->count() }} dievaluasi)
                            </h3>
                            @if (! $tampilkanRanking)
                                <p class="text-xs text-stone-500">Kelompok di bawah {{ $minKelompokPeringkat }} orang: hanya skor dan predikat yang ditampilkan tanpa peringkat.</p>
                            @endif
                            <div class="mt-2 overflow-x-auto">
                                <table class="w-full border-collapse text-left text-sm">
                                    <thead>
                                        <tr class="border-b border-stone-200 bg-stone-50 text-xs uppercase text-stone-600">
                                            @if ($tampilkanRanking)
                                                <th class="px-3 py-2">Peringkat</th>
                                            @endif
                                            <th class="px-3 py-2">Karyawan</th>
                                            <th class="px-3 py-2">Skor Akhir (Patokan)</th>
                                            <th class="px-3 py-2">Predikat</th>
                                            <th class="px-3 py-2">Rekomendasi Sistem</th>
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
                                                <td class="px-3 py-2 text-xs text-stone-700">{{ $h->rekomendasi }}</td>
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

    {{-- Catatan Kejadian & Bobot Kriteria --}}
    <div class="mt-6 grid gap-6 md:grid-cols-2">
        <section class="rounded-lg border border-stone-200 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-semibold">Catat Kejadian Harian (Kualitas / Kerja Sama)</h2>
            <form method="POST" action="{{ route('penilaian.kejadian') }}" class="mt-3 space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-stone-700">Karyawan</label>
                    <select name="karyawan_id" required class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
                        @foreach ($stafOperasional as $st)
                            <option value="{{ $st->id }}">{{ $st->nama }} ({{ $st->jabatan?->nama }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div>
                        <label class="block text-xs font-medium text-stone-700">Tipe</label>
                        <select name="tipe" required class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
                            <option value="positif">Positif</option>
                            <option value="netral">Netral</option>
                            <option value="negatif">Negatif</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-stone-700">Skor (1–5)</label>
                        <input type="number" name="skor" min="1" max="5" value="4" required class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-stone-700">Tanggal</label>
                        <input type="date" name="tanggal_kejadian" value="{{ now()->toDateString() }}" required class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-stone-700">Deskripsi Bukti</label>
                    <input type="text" name="deskripsi" required placeholder="Contoh: Menjaga kebersihan bar saat jam sibuk" class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
                </div>
                <button type="submit" class="rounded bg-stone-900 px-4 py-2 text-sm font-medium text-white hover:bg-stone-700">
                    Simpan Catatan Kejadian
                </button>
            </form>
        </section>

        <section class="rounded-lg border border-stone-200 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-semibold">Pengaturan Bobot Kriteria (Total 1.00)</h2>
            <div class="mt-3 space-y-4">
                @foreach ($jabatanDinilai as $jab)
                    @php $kritList = $kriteriaPerJabatan->get($jab->id, collect()); @endphp
                    <form method="POST" action="{{ route('penilaian.bobot', $jab) }}" class="rounded border border-stone-200 p-3">
                        @csrf
                        <div class="font-semibold text-sm">{{ $jab->nama }}</div>
                        <div class="mt-2 grid gap-2 sm:grid-cols-3">
                            @foreach ($kritList as $kr)
                                <div>
                                    <label class="block text-[11px] font-medium text-stone-700">{{ $kr->kode }} ({{ $kr->nama }})</label>
                                    <input type="number" step="0.01" name="bobot[{{ $kr->kode }}]" value="{{ $kr->bobot }}" required class="mt-0.5 w-full rounded border border-stone-300 px-2 py-1 text-xs">
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-2 flex items-center gap-2">
                            <input type="text" name="alasan" required placeholder="Alasan perubahan bobot" class="flex-1 rounded border border-stone-300 px-2 py-1 text-xs">
                            <button type="submit" class="rounded bg-stone-800 px-3 py-1 text-xs font-medium text-white hover:bg-stone-700">
                                Simpan Bobot {{ $jab->nama }}
                            </button>
                        </div>
                    </form>
                @endforeach
            </div>
        </section>
    </div>
@endsection
