@extends('layouts.app')

@section('judul', 'Absensi Kiosk')

@section('isi')
    <div class="mb-4">
        <h1 class="text-xl font-semibold">Absensi Kiosk</h1>
        <p class="text-sm text-stone-600">
            Pilih nama lalu masukkan PIN untuk absen masuk atau pulang di perangkat kafe.
        </p>
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Kolom 1: Absen Masuk --}}
        <section class="rounded bg-white p-4 shadow">
            <h2 class="mb-2 text-lg font-semibold text-green-900">Absen Masuk</h2>
            <p class="mb-3 text-xs text-stone-600">
                Jendela absen masuk dibuka {{ config('koat.absensi.jendela_masuk_sebelum_menit') }} menit sebelum shift dimulai.
            </p>
            <x-kiosk-pin :karyawan="$karyawan" :aksi="route('absen.masuk')" tombol="Absen Masuk" />
        </section>

        {{-- Kolom 2: Absen Pulang --}}
        <section class="rounded bg-white p-4 shadow">
            <h2 class="mb-2 text-lg font-semibold text-stone-900">Absen Pulang</h2>
            <p class="mb-3 text-xs text-stone-600">
                Pastikan tidak ada pesanan yang sedang dikerjakan sebelum absen pulang.
            </p>
            <x-kiosk-pin :karyawan="$karyawan" :aksi="route('absen.pulang')" tombol="Absen Pulang" />
        </section>

        {{-- Kolom 3: Status Kehadiran & Jadwal Aktif --}}
        <section class="space-y-4">
            <div class="rounded bg-white p-4 shadow">
                <h2 class="mb-2 text-base font-semibold">Sedang Hadir ({{ $absensiTerbuka->count() }})</h2>
                @forelse ($absensiTerbuka as $a)
                    <div class="mb-2 flex items-center justify-between border-b pb-2 text-sm last:border-b-0 last:pb-0">
                        <div>
                            <strong>{{ $a->karyawan?->nama }}</strong>
                            <span class="block text-xs text-stone-500">
                                Shift {{ $a->jadwalKerja?->shift?->nama }} &middot; Masuk {{ $a->waktu_masuk?->format('H:i') }}
                            </span>
                        </div>
                        @if ($a->terlambat)
                            <span class="rounded bg-amber-100 px-2 py-0.5 text-xs text-amber-900">
                                +{{ $a->keterlambatan_menit }}m
                            </span>
                        @else
                            <span class="rounded bg-green-100 px-2 py-0.5 text-xs text-green-900">Tepat</span>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-stone-600">Belum ada karyawan yang sedang hadir.</p>
                @endforelse
            </div>

            <div class="rounded bg-white p-4 shadow">
                <h2 class="mb-2 text-base font-semibold">Jadwal Hari Ini & Kemarin</h2>
                @forelse ($jadwalHariIni as $j)
                    <div class="mb-2 flex items-center justify-between border-b pb-2 text-sm last:border-b-0 last:pb-0">
                        <div>
                            <strong>{{ $j->karyawan?->nama }}</strong>
                            <span class="block text-xs text-stone-500">
                                {{ $j->tanggal?->format('Y-m-d') }} &middot; {{ $j->shift?->nama }}
                                ({{ $j->shift?->jam_mulai }} - {{ $j->shift?->jam_selesai }})
                            </span>
                        </div>
                        <span class="rounded bg-stone-200 px-2 py-0.5 text-xs uppercase">{{ $j->status }}</span>
                    </div>
                @empty
                    <p class="text-sm text-stone-600">Belum ada jadwal terdaftar.</p>
                @endforelse
            </div>
        </section>
    </div>
@endsection
