@extends('layouts.app')

@section('judul', __('Kelola Shift & Jadwal'))

@section('isi')
    <div class="space-y-5">
        {{-- Header Bar Atas Full-Width --}}
        <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-[#ff7900]"></span>
                    <h1 class="text-xl font-extrabold tracking-tight text-[#4d3023]">{{ __('Shift & Jadwal') }}</h1>
                </div>
                <p class="mt-0.5 pl-5 text-xs text-[#85868a]">
                    {{ __('Atur pembagian shift dan jadwal kerja mingguan karyawan (:mulai s/d :akhir).', ['mulai' => $mulaiMinggu->toDateString(), 'akhir' => $akhirMinggu->toDateString()]) }}
                </p>
            </div>

            <span class="inline-flex items-center gap-2 rounded-full bg-[#fff9f4] px-4 py-1.5 text-xs font-bold text-[#4d3023] border border-[#f0e2d6]">
                {{ __(':karyawan karyawan • :jadwal jadwal', ['karyawan' => $karyawanTerjadwal->count(), 'jadwal' => $daftarJadwal->count()]) }}
            </span>
        </div>

        {{-- Bar Filter Minggu --}}
        <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-3">
            <form method="GET" action="{{ route('admin.jadwal.index') }}" class="flex flex-wrap items-center gap-2.5 text-xs sm:text-sm">
                <label for="mulai" class="font-bold text-[#4d3023]">{{ __('Mulai minggu:') }}</label>
                <input id="mulai" name="mulai" type="date" value="{{ $mulaiMinggu->toDateString() }}"
                       class="rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2 text-xs sm:text-sm font-medium text-[#4d3023] focus:border-[#ff820c] focus:outline-none">
                <button type="submit"
                        class="rounded-2xl bg-[#ff7900] px-5 py-2 text-xs sm:text-sm font-bold text-white shadow-sm hover:bg-[#e56d00] transition cursor-pointer">
                    {{ __('Tampilkan') }}
                </button>
            </form>

            {{-- Pengingat privasi kesehatan wajib sesuai AGENTS.md bagian 4 --}}
            <div class="text-xs text-[#85868a]">
                <strong class="text-[#b84b0a]">{{ __('Pengingat Privasi:') }}</strong> {{ __('Jangan menuliskan diagnosis medis; untuk sakit pilih kategori sakit.') }}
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
            {{-- Kolom Kiri (8/12): Jadwal Minggu Ini & Koreksi Absen Pulang --}}
            <div class="lg:col-span-8 space-y-6">
                {{-- Daftar Jadwal Mingguan & Tindakan --}}
                <section class="koat-card p-6 border border-[#f5e7dc]">
                    <div class="mb-4 flex items-center justify-between border-b border-[#f0e2d6] pb-3">
                        <h2 class="text-lg font-extrabold text-[#4d3023]">{{ __('Jadwal Kerja (:jumlah)', ['jumlah' => $daftarJadwal->count()]) }}</h2>
                        <span class="rounded-full bg-[#fde8d7] px-3 py-0.5 text-[11px] font-extrabold uppercase text-[#b84b0a]">{{ __('Mingguan') }}</span>
                    </div>

                    <div class="space-y-3">
                        @forelse ($daftarJadwal as $j)
                            <article class="rounded-2xl border border-[#efe3da] bg-[#fff9f4]/70 p-4 text-sm">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="text-[#4d3023]">
                                        <strong class="font-mono">{{ $j->tanggal?->format('Y-m-d') }}</strong> &middot;
                                        <strong>{{ $j->karyawan?->nama }}</strong>
                                        <span class="text-xs text-[#85868a]">({{ __($j->karyawan?->jabatan?->nama) }})</span> &middot;
                                        <span class="font-semibold text-[#b84b0a]">{{ __('Shift') }} {{ $j->shift?->nama }}</span>
                                        <span class="text-xs font-mono text-[#85868a]">({{ $j->shift?->jam_mulai }} - {{ $j->shift?->jam_selesai }})</span>
                                    </div>
                                    <span class="rounded-full bg-[#fde8d7] px-3 py-0.5 text-[11px] font-extrabold uppercase text-[#b84b0a]">{{ __($j->status) }}</span>
                                </div>

                                @if ($j->absensi)
                                    <div class="mt-2 text-xs font-mono text-[#85868a]">
                                        {{ __('Masuk:') }} <strong class="text-[#4d3023]">{{ $j->absensi->waktu_masuk?->format('H:i') }}</strong>
                                        &middot;
                                        @if ($j->absensi->waktu_pulang)
                                            {{ __('Pulang:') }} <strong class="text-[#4d3023]">{{ $j->absensi->waktu_pulang->format('H:i') }}</strong>
                                            @if ($j->absensi->pulang_awal)
                                                <span class="text-amber-700 font-semibold">({{ __('Pulang Awal') }})</span>
                                            @endif
                                        @else
                                            <span>{{ __('Belum absen pulang') }}</span>
                                        @endif
                                    </div>
                                @endif

                                @if ($j->status === \App\Models\JadwalKerja::STATUS_DIJADWALKAN && ! $j->absensi)
                                    <div class="mt-3 grid gap-2.5 md:grid-cols-3 pt-3 border-t border-[#efe3da]">
                                        {{-- Ganti Shift --}}
                                        <form method="POST" action="{{ route('admin.jadwal.ganti-shift', $j) }}" class="flex flex-wrap gap-1.5">
                                            @csrf
                                            <select name="shift_id" required class="rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-xs text-[#4d3023]">
                                                @foreach ($daftarShift as $s)
                                                    <option value="{{ $s->id }}" @selected($s->id === $j->shift_id)>{{ $s->nama }}</option>
                                                @endforeach
                                            </select>
                                            <input name="alasan" type="text" required minlength="5" placeholder="{{ __('Alasan ganti shift') }}"
                                                   class="flex-1 min-w-[100px] rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-xs text-[#4d3023]">
                                            <button type="submit" class="rounded-xl bg-[#4d3023] px-3 py-1.5 text-xs font-bold text-white hover:bg-[#3b2319] transition cursor-pointer">
                                                {{ __('Ganti Shift') }}
                                            </button>
                                        </form>

                                        {{-- Tandai Izin (hanya kategori, tanpa diagnosis bebas) --}}
                                        <form method="POST" action="{{ route('admin.jadwal.izin', $j) }}" class="flex gap-1.5">
                                            @csrf
                                            <select name="kategori" required class="flex-1 rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-xs text-[#4d3023]">
                                                @foreach ($kategoriIzin as $kat)
                                                    <option value="{{ $kat }}">{{ __('Izin:') }} {{ __($kat) }}</option>
                                                @endforeach
                                            </select>
                                            <button type="submit" class="rounded-xl bg-[#ff7900] px-3 py-1.5 text-xs font-bold text-white hover:bg-[#e56d00] transition cursor-pointer">
                                                {{ __('Tandai Izin') }}
                                            </button>
                                        </form>

                                        {{-- Hapus Jadwal --}}
                                        <form method="POST" action="{{ route('admin.jadwal.hapus', $j) }}" class="flex gap-1.5">
                                            @csrf
                                            <input name="alasan" type="text" required minlength="5" placeholder="{{ __('Alasan hapus jadwal') }}"
                                                   class="flex-1 min-w-[100px] rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-xs text-[#4d3023]">
                                            <button type="submit" class="rounded-xl bg-red-700 px-3 py-1.5 text-xs font-bold text-white hover:bg-red-600 transition cursor-pointer">
                                                {{ __('Hapus') }}
                                            </button>
                                        </form>
                                    </div>
                                @elseif ($j->status === \App\Models\JadwalKerja::STATUS_ALPA && ! $j->absensi)
                                    {{-- Koreksi Alpa Menjadi Izin --}}
                                    <form method="POST" action="{{ route('admin.jadwal.koreksi-alpa', $j) }}" class="mt-3 flex flex-wrap gap-2 pt-3 border-t border-[#efe3da]">
                                        @csrf
                                        <select name="kategori" required class="rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-xs text-[#4d3023]">
                                            @foreach ($kategoriIzin as $kat)
                                                <option value="{{ $kat }}">{{ __($kat) }}</option>
                                            @endforeach
                                        </select>
                                        <input name="alasan" type="text" required minlength="5"
                                               placeholder="{{ __('Alasan koreksi alpa (tanpa diagnosis kesehatan)') }}"
                                               class="flex-1 rounded-xl border border-[#e5d8ce] bg-white px-3 py-1.5 text-xs text-[#4d3023]">
                                        <button type="submit" class="rounded-xl bg-[#ff7900] px-3.5 py-1.5 text-xs font-bold text-white hover:bg-[#e56d00] transition cursor-pointer">
                                            {{ __('Koreksi Alpa → Izin') }}
                                        </button>
                                    </form>
                                @endif
                            </article>
                        @empty
                            <p class="py-4 text-center text-sm text-[#85868a]">{{ __('Tidak ada jadwal pada rentang minggu ini.') }}</p>
                        @endforelse
                    </div>
                </section>

                {{-- Koreksi Absen Pulang --}}
                <section class="koat-card p-6 border border-[#f5e7dc]">
                    <div class="mb-4 flex items-center justify-between border-b border-[#f0e2d6] pb-3">
                        <div>
                            <h2 class="text-lg font-extrabold text-[#4d3023]">{{ __('Koreksi Absen Pulang (:jumlah)', ['jumlah' => $absensiBelumPulang->count()]) }}</h2>
                            <p class="text-xs text-[#85868a]">{{ __('Absensi terbuka yang belum memiliki waktu pulang.') }}</p>
                        </div>
                    </div>

                    <div class="space-y-3">
                        @forelse ($absensiBelumPulang as $a)
                            <form method="POST" action="{{ route('admin.jadwal.koreksi-pulang', $a) }}"
                                  class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#efe3da] bg-[#fff9f4]/70 p-4 text-sm">
                                @csrf
                                <div class="text-[#4d3023]">
                                    <strong>{{ $a->karyawan?->nama }}</strong> &middot;
                                    {{ __('Shift') }} {{ $a->jadwalKerja?->shift?->nama }} &middot;
                                    <span class="text-xs font-mono text-[#85868a]">{{ __('Masuk:') }} {{ $a->waktu_masuk?->format('Y-m-d H:i:s') }}</span>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <input name="waktu_pulang" type="datetime-local" required
                                           value="{{ now()->format('Y-m-d\TH:i') }}"
                                           class="rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-xs text-[#4d3023]">
                                    <input name="alasan" type="text" required minlength="5"
                                           placeholder="{{ __('Alasan koreksi pulang (min. 5 huruf)') }}"
                                           class="rounded-xl border border-[#e5d8ce] bg-white px-3 py-1.5 text-xs text-[#4d3023]">
                                    <button type="submit" class="rounded-xl bg-[#ff7900] px-3.5 py-1.5 text-xs font-bold text-white hover:bg-[#e56d00] transition cursor-pointer">
                                        {{ __('Simpan Pulang') }}
                                    </button>
                                </div>
                            </form>
                        @empty
                            <p class="py-3 text-center text-sm text-[#85868a]">{{ __('Tidak ada absensi yang belum tercatat waktu pulangnya.') }}</p>
                        @endforelse
                    </div>
                </section>
            </div>

            {{-- Kolom Kanan (4/12): Buat Jadwal Kerja & Master Shift --}}
            <aside class="lg:col-span-4 space-y-6">
                {{-- Buat Jadwal Kerja --}}
                <section class="koat-card p-6 border border-[#f5e7dc]">
                    <h2 class="text-base font-extrabold text-[#4d3023] mb-4 border-b border-[#f0e2d6] pb-2.5">{{ __('Buat Jadwal Kerja') }}</h2>
                    <form method="POST" action="{{ route('admin.jadwal.buat') }}" class="space-y-3.5 text-sm">
                        @csrf
                        <div>
                            <label for="jadwal-karyawan" class="block text-[11px] font-extrabold uppercase tracking-wider text-[#85868a] mb-1">{{ __('Karyawan') }}</label>
                            <select id="jadwal-karyawan" name="karyawan_id" required
                                    class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2.5 text-sm font-medium text-[#4d3023]">
                                <option value="">{{ __('Pilih karyawan') }}</option>
                                @foreach ($karyawanTerjadwal as $k)
                                    <option value="{{ $k->id }}">{{ $k->nama }} ({{ __($k->jabatan?->nama) }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="jadwal-shift" class="block text-[11px] font-extrabold uppercase tracking-wider text-[#85868a] mb-1">{{ __('Shift') }}</label>
                                <select id="jadwal-shift" name="shift_id" required
                                        class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3 py-2.5 text-xs font-medium text-[#4d3023]">
                                    @foreach ($daftarShift as $s)
                                        <option value="{{ $s->id }}">{{ $s->nama }} ({{ substr($s->jam_mulai, 0, 5) }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="jadwal-tanggal" class="block text-[11px] font-extrabold uppercase tracking-wider text-[#85868a] mb-1">{{ __('Tanggal') }}</label>
                                <input id="jadwal-tanggal" name="tanggal" type="date" value="{{ now()->toDateString() }}" required
                                       class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3 py-2.5 text-xs font-medium text-[#4d3023]">
                            </div>
                        </div>

                        <button type="submit"
                                class="w-full rounded-2xl bg-[#ff7900] py-3 text-sm font-bold text-white shadow-[0_6px_16px_rgba(255,121,0,0.28)] hover:bg-[#e56d00] transition cursor-pointer">
                            {{ __('Tambah Jadwal') }}
                        </button>
                    </form>
                </section>

                {{-- Data Master Shift --}}
                <section class="koat-card p-6 border border-[#f5e7dc]">
                    <h2 class="text-base font-extrabold text-[#4d3023] mb-4 border-b border-[#f0e2d6] pb-2.5">{{ __('Master Shift') }}</h2>

                    <div class="space-y-2.5 mb-5">
                        @foreach ($daftarShift as $s)
                            <form method="POST" action="{{ route('admin.jadwal.shift.ubah', $s) }}" class="rounded-2xl border border-[#efe3da] bg-[#fff9f4]/70 p-3 space-y-2 text-xs">
                                @csrf
                                <div class="grid grid-cols-2 gap-2">
                                    <input name="nama" type="text" value="{{ $s->nama }}" required
                                           class="rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 font-bold text-[#4d3023]">
                                    <input name="toleransi_terlambat_menit" type="number" min="0" max="180" value="{{ $s->toleransi_terlambat_menit }}" required
                                           title="{{ __('Toleransi (menit)') }}"
                                           class="rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-right font-mono text-[#4d3023]">
                                </div>
                                <div class="flex items-center gap-2">
                                    <input name="jam_mulai" type="text" value="{{ $s->jam_mulai }}" required title="{{ __('Jam mulai (HH:MM:SS)') }}"
                                           class="w-24 rounded-xl border border-[#e5d8ce] bg-white px-2 py-1 font-mono text-[#4d3023]">
                                    <input name="jam_selesai" type="text" value="{{ $s->jam_selesai }}" required title="{{ __('Jam selesai (HH:MM:SS)') }}"
                                           class="w-24 rounded-xl border border-[#e5d8ce] bg-white px-2 py-1 font-mono text-[#4d3023]">
                                    <button type="submit" class="ml-auto rounded-xl bg-[#4d3023] px-3 py-1 font-bold text-white hover:bg-[#3b2319] transition cursor-pointer">
                                        {{ __('Simpan') }}
                                    </button>
                                </div>
                            </form>
                        @endforeach
                    </div>

                    <div class="border-t border-[#f0e2d6] pt-4">
                        <h3 class="text-xs font-extrabold uppercase tracking-wider text-[#ff7900] mb-2.5">{{ __('+ Tambah Shift Baru') }}</h3>
                        <form method="POST" action="{{ route('admin.jadwal.shift.simpan') }}" class="space-y-2 text-xs">
                            @csrf
                            <div class="grid grid-cols-2 gap-2">
                                <input name="nama" type="text" placeholder="{{ __('Nama shift') }}" required
                                       class="rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-[#4d3023]">
                                <input name="toleransi_terlambat_menit" type="number" min="0" max="180" value="15" required
                                       class="rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-[#4d3023]">
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <input name="jam_mulai" type="text" placeholder="08:00:00" required
                                       class="rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 font-mono text-[#4d3023]">
                                <input name="jam_selesai" type="text" placeholder="16:00:00" required
                                       class="rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 font-mono text-[#4d3023]">
                            </div>
                            <button type="submit"
                                    class="w-full rounded-xl bg-[#fde8d7] py-2 font-bold text-[#b84b0a] hover:bg-[#ff7900] hover:text-white transition cursor-pointer">
                                {{ __('Tambah Shift') }}
                            </button>
                        </form>
                    </div>
                </section>
            </aside>
        </div>
    </div>
@endsection
