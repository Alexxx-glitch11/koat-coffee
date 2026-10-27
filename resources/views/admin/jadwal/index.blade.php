@extends('layouts.app')

@section('judul', 'Kelola Shift & Jadwal')

@section('isi')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <div>
            <h1 class="text-xl font-semibold">Kelola Shift, Jadwal Kerja & Koreksi Absensi</h1>
            <p class="text-sm text-stone-600">
                Periode tampilan: {{ $mulaiMinggu->toDateString() }} s/d {{ $akhirMinggu->toDateString() }}
            </p>
        </div>

        <form method="GET" action="{{ route('admin.jadwal.index') }}" class="flex items-center gap-2 text-sm">
            <label for="mulai">Mulai minggu:</label>
            <input id="mulai" name="mulai" type="date" value="{{ $mulaiMinggu->toDateString() }}"
                   class="rounded border border-stone-300 bg-white px-2 py-1">
            <button type="submit" class="rounded bg-stone-900 px-3 py-1 text-white hover:bg-stone-700">Tampilkan</button>
        </form>
    </div>

    {{-- Pengingat privasi kesehatan wajib sesuai AGENTS.md bagian 4 --}}
    <div class="mb-4 rounded border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <strong>Pengingat Privasi:</strong> Jangan pernah menuliskan diagnosis medis atau rincian kesehatan pribadi
        pada kolom alasan. Untuk izin sakit, cukup pilih kategori <code>sakit</code>.
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Bagian 1: Data Master Shift --}}
        <section class="rounded bg-white p-4 shadow">
            <h2 class="mb-3 text-lg font-semibold">Data Master Shift</h2>

            <div class="mb-4 space-y-2">
                @foreach ($daftarShift as $s)
                    <form method="POST" action="{{ route('admin.jadwal.shift.ubah', $s) }}" class="grid grid-cols-5 items-center gap-2 rounded border p-2 text-sm">
                        @csrf
                        <input name="nama" type="text" value="{{ $s->nama }}" required class="rounded border px-2 py-1">
                        <input name="jam_mulai" type="text" value="{{ $s->jam_mulai }}" required class="rounded border px-2 py-1" title="Jam mulai (HH:MM:SS)">
                        <input name="jam_selesai" type="text" value="{{ $s->jam_selesai }}" required class="rounded border px-2 py-1" title="Jam selesai (HH:MM:SS)">
                        <input name="toleransi_terlambat_menit" type="number" min="0" max="180" value="{{ $s->toleransi_terlambat_menit }}" required class="rounded border px-2 py-1" title="Toleransi (menit)">
                        <button type="submit" class="rounded bg-stone-800 px-2 py-1 text-xs text-white hover:bg-stone-700">Simpan</button>
                    </form>
                @endforeach
            </div>

            <h3 class="mb-2 text-sm font-semibold">Tambah Shift Baru</h3>
            <form method="POST" action="{{ route('admin.jadwal.shift.simpan') }}" class="grid grid-cols-5 items-center gap-2 text-sm">
                @csrf
                <input name="nama" type="text" placeholder="Nama" required class="rounded border px-2 py-1">
                <input name="jam_mulai" type="text" placeholder="08:00:00" required class="rounded border px-2 py-1">
                <input name="jam_selesai" type="text" placeholder="16:00:00" required class="rounded border px-2 py-1">
                <input name="toleransi_terlambat_menit" type="number" min="0" max="180" value="15" required class="rounded border px-2 py-1">
                <button type="submit" class="rounded bg-stone-900 px-2 py-1 text-xs text-white hover:bg-stone-700">Tambah</button>
            </form>
        </section>

        {{-- Bagian 2: Buat Jadwal Kerja --}}
        <section class="rounded bg-white p-4 shadow">
            <h2 class="mb-3 text-lg font-semibold">Buat Jadwal Kerja</h2>
            <form method="POST" action="{{ route('admin.jadwal.buat') }}" class="space-y-3 text-sm">
                @csrf
                <div>
                    <label for="jadwal-karyawan" class="block font-medium">Karyawan</label>
                    <select id="jadwal-karyawan" name="karyawan_id" required class="mt-1 w-full rounded border px-3 py-2">
                        <option value="">Pilih karyawan</option>
                        @foreach ($karyawanTerjadwal as $k)
                            <option value="{{ $k->id }}">{{ $k->nama }} ({{ $k->jabatan?->nama }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="jadwal-shift" class="block font-medium">Shift</label>
                        <select id="jadwal-shift" name="shift_id" required class="mt-1 w-full rounded border px-3 py-2">
                            @foreach ($daftarShift as $s)
                                <option value="{{ $s->id }}">{{ $s->nama }} ({{ $s->jam_mulai }} - {{ $s->jam_selesai }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="jadwal-tanggal" class="block font-medium">Tanggal</label>
                        <input id="jadwal-tanggal" name="tanggal" type="date" value="{{ now()->toDateString() }}" required
                               class="mt-1 w-full rounded border px-3 py-2">
                    </div>
                </div>
                <button type="submit" class="rounded bg-stone-900 px-4 py-2 text-white hover:bg-stone-700">Tambah Jadwal</button>
            </form>
        </section>
    </div>

    {{-- Bagian 3: Daftar Jadwal Mingguan & Tindakan --}}
    <section class="mt-6 rounded bg-white p-4 shadow">
        <h2 class="mb-3 text-lg font-semibold">Jadwal Kerja ({{ $daftarJadwal->count() }})</h2>

        @forelse ($daftarJadwal as $j)
            <article class="mb-3 rounded border p-3 text-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <strong>{{ $j->tanggal?->format('Y-m-d') }}</strong> &middot;
                        <strong>{{ $j->karyawan?->nama }}</strong> ({{ $j->karyawan?->jabatan?->nama }}) &middot;
                        Shift {{ $j->shift?->nama }} ({{ $j->shift?->jam_mulai }} - {{ $j->shift?->jam_selesai }})
                    </div>
                    <span class="rounded bg-stone-200 px-2 py-0.5 text-xs uppercase">{{ $j->status }}</span>
                </div>

                @if ($j->status === \App\Models\JadwalKerja::STATUS_DIJADWALKAN && ! $j->absensi)
                    <div class="mt-3 grid gap-3 md:grid-cols-3">
                        {{-- Ganti Shift --}}
                        <form method="POST" action="{{ route('admin.jadwal.ganti-shift', $j) }}" class="flex flex-wrap gap-1">
                            @csrf
                            <select name="shift_id" required class="rounded border px-2 py-1 text-xs">
                                @foreach ($daftarShift as $s)
                                    <option value="{{ $s->id }}" @selected($s->id === $j->shift_id)>{{ $s->nama }}</option>
                                @endforeach
                            </select>
                            <input name="alasan" type="text" required minlength="5" placeholder="Alasan ganti shift"
                                   class="flex-1 rounded border px-2 py-1 text-xs">
                            <button type="submit" class="rounded bg-stone-800 px-2 py-1 text-xs text-white">Ganti Shift</button>
                        </form>

                        {{-- Tandai Izin (hanya kategori, tanpa diagnosis bebas) --}}
                        <form method="POST" action="{{ route('admin.jadwal.izin', $j) }}" class="flex gap-1">
                            @csrf
                            <select name="kategori" required class="flex-1 rounded border px-2 py-1 text-xs">
                                @foreach ($kategoriIzin as $kat)
                                    <option value="{{ $kat }}">Izin: {{ $kat }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="rounded bg-amber-700 px-2 py-1 text-xs text-white">Tandai Izin</button>
                        </form>

                        {{-- Hapus Jadwal --}}
                        <form method="POST" action="{{ route('admin.jadwal.hapus', $j) }}" class="flex gap-1">
                            @csrf
                            <input name="alasan" type="text" required minlength="5" placeholder="Alasan hapus jadwal"
                                   class="flex-1 rounded border px-2 py-1 text-xs">
                            <button type="submit" class="rounded bg-red-700 px-2 py-1 text-xs text-white">Hapus</button>
                        </form>
                    </div>
                @elseif ($j->status === \App\Models\JadwalKerja::STATUS_ALPA && ! $j->absensi)
                    {{-- Koreksi Alpa Menjadi Izin --}}
                    <form method="POST" action="{{ route('admin.jadwal.koreksi-alpa', $j) }}" class="mt-2 flex flex-wrap gap-2">
                        @csrf
                        <select name="kategori" required class="rounded border px-2 py-1 text-xs">
                            @foreach ($kategoriIzin as $kat)
                                <option value="{{ $kat }}">{{ $kat }}</option>
                            @endforeach
                        </select>
                        <input name="alasan" type="text" required minlength="5"
                               placeholder="Alasan koreksi alpa (tanpa diagnosis kesehatan)"
                               class="flex-1 rounded border px-2 py-1 text-xs">
                        <button type="submit" class="rounded bg-amber-700 px-3 py-1 text-xs text-white">
                            Koreksi Alpa &rarr; Izin
                        </button>
                    </form>
                @endif
            </article>
        @empty
            <p class="text-sm text-stone-600">Tidak ada jadwal pada rentang minggu ini.</p>
        @endforelse
    </section>

    {{-- Bagian 4: Koreksi Absen Pulang (untuk absensi yang belum punya waktu_pulang) --}}
    <section class="mt-6 rounded bg-white p-4 shadow">
        <h2 class="mb-3 text-lg font-semibold">Koreksi Absen Pulang ({{ $absensiBelumPulang->count() }})</h2>
        @forelse ($absensiBelumPulang as $a)
            <form method="POST" action="{{ route('admin.jadwal.koreksi-pulang', $a) }}"
                  class="mb-2 flex flex-wrap items-center justify-between gap-2 rounded border p-3 text-sm">
                @csrf
                <div>
                    <strong>{{ $a->karyawan?->nama }}</strong> &middot;
                    Shift {{ $a->jadwalKerja?->shift?->nama }} &middot;
                    Masuk: {{ $a->waktu_masuk?->format('Y-m-d H:i:s') }}
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <input name="waktu_pulang" type="datetime-local" required
                           value="{{ now()->format('Y-m-d\TH:i') }}"
                           class="rounded border px-2 py-1 text-xs">
                    <input name="alasan" type="text" required minlength="5"
                           placeholder="Alasan koreksi pulang (min. 5 huruf)"
                           class="rounded border px-2 py-1 text-xs">
                    <button type="submit" class="rounded bg-stone-900 px-3 py-1 text-xs text-white hover:bg-stone-700">
                        Simpan Pulang
                    </button>
                </div>
            </form>
        @empty
            <p class="text-sm text-stone-600">Tidak ada absensi yang belum tercatat waktu pulangnya.</p>
        @endforelse
    </section>
@endsection
