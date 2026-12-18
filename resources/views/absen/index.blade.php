@extends('layouts.app')

@section('judul', __('Absensi Kiosk'))

@section('isi')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3 koat-card p-5 border border-[#f5e7dc]">
        <div>
            <div class="flex items-center gap-2.5">
                <span class="inline-block w-2.5 h-2.5 rounded-full bg-[#ff7900]"></span>
                <h1 class="text-xl font-extrabold tracking-tight text-[#4d3023]">{{ __('Kiosk Absensi Karyawan') }}</h1>
            </div>
            <p class="mt-0.5 text-xs text-[#85868a]">
                {{ __('Pilih nama dan masukkan PIN untuk mencatat waktu masuk atau pulang shift Anda di perangkat kafe.') }}
            </p>
        </div>
        <div class="inline-flex items-center gap-1.5 rounded-full bg-[#fff9f4] border border-[#f0e2d6] px-3.5 py-1.5 text-xs font-bold text-[#4d3023]">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            <span>{{ __('Shift Aktif') }}</span>
        </div>
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded-2xl border border-red-300 bg-red-50 p-4 text-sm text-red-800">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Kolom 1: Absen Masuk --}}
        <section class="koat-card p-6 border border-[#f5e7dc]">
            <div class="mb-4 border-b border-[#f0e2d6] pb-3">
                <h2 class="text-lg font-extrabold tracking-tight text-[#ff7900]">{{ __('Absen Masuk') }}</h2>
                <p class="text-xs text-[#85868a]">
                    {{ __('Dibuka :menit menit sebelum jam shift dimulai.', ['menit' => config('koat.absensi.jendela_masuk_sebelum_menit')]) }}
                </p>
            </div>
            <x-kiosk-pin :karyawan="$karyawan" :aksi="route('absen.masuk')" :tombol="__('Catat Absen Masuk')" />
        </section>

        {{-- Kolom 2: Absen Pulang --}}
        <section class="koat-card p-6 border border-[#f5e7dc]">
            <div class="mb-4 border-b border-[#f0e2d6] pb-3">
                <h2 class="text-lg font-extrabold tracking-tight text-[#4d3023]">{{ __('Absen Pulang') }}</h2>
                <p class="text-xs text-[#85868a]">
                    {{ __('Pastikan seluruh pesanan di bar telah selesai sebelum mencatat kepulangan.') }}
                </p>
            </div>
            <x-kiosk-pin :karyawan="$karyawan" :aksi="route('absen.pulang')" :tombol="__('Catat Absen Pulang')" />
        </section>

        {{-- Kolom 3: Status Kehadiran & Jadwal Aktif --}}
        <section class="space-y-4">
            <div class="koat-card p-5 border border-[#f5e7dc]">
                <div class="mb-3 flex items-center justify-between border-b border-[#f0e2d6] pb-2.5">
                    <h2 class="text-sm font-extrabold uppercase tracking-wider text-[#4d3023]">{{ __('Sedang Hadir') }}</h2>
                    <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-mono font-bold text-emerald-800">
                        {{ __(':jumlah orang', ['jumlah' => $absensiTerbuka->count()]) }}
                    </span>
                </div>
                <div class="space-y-2">
                    @forelse ($absensiTerbuka as $a)
                        <div class="flex items-center justify-between rounded-2xl bg-[#fff9f4] p-3 text-xs border border-[#efe3da]">
                            <div>
                                <strong class="text-[#4d3023] font-bold block">{{ $a->karyawan?->nama }}</strong>
                                <span class="text-[#85868a] font-mono">
                                    {{ __('Shift') }} {{ $a->jadwalKerja?->shift?->nama }} &middot; {{ __('Masuk') }} {{ $a->waktu_masuk?->format('H:i') }}
                                </span>
                            </div>
                            @if ($a->terlambat)
                                <span class="rounded-full bg-amber-100 border border-amber-200 px-2.5 py-0.5 text-[11px] font-bold text-amber-800">
                                    +{{ $a->keterlambatan_menit }}m
                                </span>
                            @else
                                <span class="rounded-full bg-emerald-100 border border-emerald-200 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800">{{ __('Tepat Waktu') }}</span>
                            @endif
                        </div>
                    @empty
                        <p class="text-center text-xs text-[#85868a] py-3">{{ __('Belum ada karyawan yang sedang hadir.') }}</p>
                    @endforelse
                </div>
            </div>

            <div class="koat-card p-5 border border-[#f5e7dc]">
                <div class="mb-3 flex items-center justify-between border-b border-[#f0e2d6] pb-2.5">
                    <h2 class="text-sm font-extrabold uppercase tracking-wider text-[#4d3023]">{{ __('Jadwal Shift') }}</h2>
                    <span class="text-xs font-mono text-[#85868a]">{{ __(':jumlah jadwal', ['jumlah' => $jadwalHariIni->count()]) }}</span>
                </div>
                <div class="space-y-2 max-h-60 overflow-y-auto">
                    @forelse ($jadwalHariIni as $j)
                        <div class="flex items-center justify-between gap-2 rounded-2xl bg-[#fff9f4] p-2.5 text-xs border border-[#efe3da]">
                            <div class="min-w-0">
                                <strong class="text-[#4d3023] block">{{ $j->karyawan?->nama }}</strong>
                                <span class="text-[#85868a] text-[11px] font-mono block">
                                    {{ $j->tanggal?->format('d/m') }} &middot; {{ $j->shift?->nama }} ({{ substr($j->shift?->jam_mulai, 0, 5) }}-{{ substr($j->shift?->jam_selesai, 0, 5) }})
                                </span>
                                @if ($j->absensi)
                                    <span class="mt-0.5 block text-[11px] font-mono text-[#85868a]">
                                        {{ __('Masuk') }} {{ $j->absensi->waktu_masuk?->format('H:i') }}
                                        &middot;
                                        @if ($j->absensi->waktu_pulang)
                                            <strong class="text-[#4d3023]">{{ __('Pulang') }} {{ $j->absensi->waktu_pulang->format('H:i') }}</strong>
                                            @if ($j->absensi->pulang_awal)
                                                <span class="text-amber-700 font-semibold">({{ __('Pulang Awal') }})</span>
                                            @endif
                                        @else
                                            <span>{{ __('Belum pulang') }}</span>
                                        @endif
                                    </span>
                                @endif
                            </div>
                            @php
                                $statusColor = match($j->status) {
                                    \App\Models\JadwalKerja::STATUS_HADIR => 'bg-emerald-100 text-emerald-800',
                                    \App\Models\JadwalKerja::STATUS_ALPA => 'bg-red-100 text-red-800',
                                    \App\Models\JadwalKerja::STATUS_IZIN => 'bg-blue-100 text-blue-800',
                                    default => 'bg-[#fde8d7] text-[#b84b0a]'
                                };
                            @endphp
                            <span class="shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider {{ $statusColor }}">
                                {{ __($j->status) }}
                            </span>
                        </div>
                    @empty
                        <p class="text-center text-xs text-[#85868a] py-3">{{ __('Belum ada jadwal terdaftar.') }}</p>
                    @endforelse
                </div>
            </div>
        </section>
    </div>
@endsection
