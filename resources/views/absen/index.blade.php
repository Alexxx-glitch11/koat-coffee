@extends('layouts.app')

@section('judul', 'Absensi Kiosk')

@section('isi')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3 border-b border-stone-200 bg-white p-4 rounded-2xl shadow-sm">
        <div>
            <div class="flex items-center gap-2">
                <span class="inline-block w-2.5 h-2.5 rounded-full bg-orange-600"></span>
                <h1 class="text-xl font-black tracking-tight text-stone-900">Kiosk Absensi Karyawan</h1>
            </div>
            <p class="mt-0.5 text-xs text-stone-500">
                Pilih nama dan masukkan PIN untuk mencatat waktu masuk atau pulang shift Anda di perangkat kafe.
            </p>
        </div>
        <div class="rounded-xl bg-stone-100 border border-stone-200 px-3 py-1.5 text-xs font-mono font-bold text-stone-700">
            Shift Aktif
        </div>
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-800">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Kolom 1: Absen Masuk --}}
        <section class="rounded-2xl border border-stone-200 bg-white p-6 shadow-sm">
            <div class="mb-3 border-b border-stone-100 pb-2">
                <h2 class="text-lg font-bold tracking-tight text-orange-600">Absen Masuk</h2>
                <p class="text-xs text-stone-500">
                    Dibuka {{ config('koat.absensi.jendela_masuk_sebelum_menit') }} menit sebelum jam shift dimulai.
                </p>
            </div>
            <x-kiosk-pin :karyawan="$karyawan" :aksi="route('absen.masuk')" tombol="Catat Absen Masuk" />
        </section>

        {{-- Kolom 2: Absen Pulang --}}
        <section class="rounded-2xl border border-stone-200 bg-white p-6 shadow-sm">
            <div class="mb-3 border-b border-stone-100 pb-2">
                <h2 class="text-lg font-bold tracking-tight text-stone-900">Absen Pulang</h2>
                <p class="text-xs text-stone-500">
                    Pastikan seluruh pesanan di bar telah selesai sebelum mencatat kepulangan.
                </p>
            </div>
            <x-kiosk-pin :karyawan="$karyawan" :aksi="route('absen.pulang')" tombol="Catat Absen Pulang" />
        </section>

        {{-- Kolom 3: Status Kehadiran & Jadwal Aktif --}}
        <section class="space-y-4">
            <div class="rounded-2xl border border-stone-200 bg-white p-5 shadow-sm">
                <div class="mb-3 flex items-center justify-between border-b border-stone-100 pb-2">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-stone-900">Sedang Hadir</h2>
                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-mono font-bold text-emerald-800">
                        {{ $absensiTerbuka->count() }} orang
                    </span>
                </div>
                <div class="space-y-2">
                    @forelse ($absensiTerbuka as $a)
                        <div class="flex items-center justify-between rounded-lg bg-stone-50 p-2.5 text-xs border border-stone-100">
                            <div>
                                <strong class="text-stone-900 font-semibold block">{{ $a->karyawan?->nama }}</strong>
                                <span class="text-stone-500 font-mono">
                                    Shift {{ $a->jadwalKerja?->shift?->nama }} &middot; Masuk {{ $a->waktu_masuk?->format('H:i') }}
                                </span>
                            </div>
                            @if ($a->terlambat)
                                <span class="rounded bg-amber-100 border border-amber-200 px-2 py-0.5 text-[11px] font-bold text-amber-800">
                                    +{{ $a->keterlambatan_menit }}m
                                </span>
                            @else
                                <span class="rounded bg-emerald-100 border border-emerald-200 px-2 py-0.5 text-[11px] font-bold text-emerald-800">Tepat Waktu</span>
                            @endif
                        </div>
                    @empty
                        <p class="text-center text-xs text-stone-400 py-3">Belum ada karyawan yang sedang hadir.</p>
                    @endforelse
                </div>
            </div>

            <div class="rounded-2xl border border-stone-200 bg-white p-5 shadow-sm">
                <div class="mb-3 flex items-center justify-between border-b border-stone-100 pb-2">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-stone-900">Jadwal Shift</h2>
                    <span class="text-xs font-mono text-stone-400">{{ $jadwalHariIni->count() }} jadwal</span>
                </div>
                <div class="space-y-2 max-h-60 overflow-y-auto">
                    @forelse ($jadwalHariIni as $j)
                        <div class="flex items-center justify-between rounded-lg bg-stone-50 p-2 text-xs border border-stone-100">
                            <div>
                                <strong class="text-stone-800 block">{{ $j->karyawan?->nama }}</strong>
                                <span class="text-stone-500 text-[11px] font-mono">
                                    {{ $j->tanggal?->format('d/m') }} &middot; {{ $j->shift?->nama }} ({{ substr($j->shift?->jam_mulai, 0, 5) }}-{{ substr($j->shift?->jam_selesai, 0, 5) }})
                                </span>
                            </div>
                            @php
                                $statusColor = match($j->status) {
                                    \App\Models\JadwalKerja::STATUS_HADIR => 'bg-emerald-100 text-emerald-800',
                                    \App\Models\JadwalKerja::STATUS_ALPA => 'bg-red-100 text-red-800',
                                    \App\Models\JadwalKerja::STATUS_IZIN => 'bg-blue-100 text-blue-800',
                                    default => 'bg-stone-200 text-stone-700'
                                };
                            @endphp
                            <span class="rounded px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider {{ $statusColor }}">
                                {{ $j->status }}
                            </span>
                        </div>
                    @empty
                        <p class="text-center text-xs text-stone-400 py-3">Belum ada jadwal terdaftar.</p>
                    @endforelse
                </div>
            </div>
        </section>
    </div>
@endsection
