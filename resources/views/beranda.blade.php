@extends('layouts.app')

@section('judul', 'Beranda')

@section('isi')
    <div class="rounded-2xl border border-stone-200 bg-white p-6 md:p-8 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-stone-100 pb-6">
            <div>
                <span class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-orange-600 bg-orange-50 px-2.5 py-1 rounded-full border border-orange-200">
                    <span class="w-1.5 h-1.5 rounded-full bg-orange-600"></span>
                    Sip Happens, Koat Fixes
                </span>
                <h1 class="mt-2 text-2xl font-black tracking-tight text-stone-900">Selamat datang, {{ auth()->user()->nama }}</h1>
                <p class="mt-1 text-sm text-stone-500">
                    Anda masuk sebagai <strong class="text-stone-800">{{ auth()->user()->jabatan?->nama }}</strong>. Gunakan navigasi sidebar di sebelah kiri untuk mengakses modul dan layanan operasional.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <span class="rounded-xl border border-stone-200 bg-stone-50 px-3 py-2 text-xs font-mono text-stone-600">
                    {{ now()->translatedFormat('l, d F Y') }}
                </span>
            </div>
        </div>

        <div class="mt-6">
            <h2 class="text-xs font-bold uppercase tracking-wider text-stone-400 mb-3">Pintasan Cepat</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @if (auth()->user()->punyaPeran('kasir'))
                    <a href="{{ route('kasir.index') }}" class="group block rounded-xl border border-stone-200 bg-stone-50 p-4 transition hover:border-orange-500 hover:bg-orange-50/30 hover:shadow-sm">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-stone-900 group-hover:text-orange-600">Kasir POS</span>
                            <span class="text-orange-600">&rarr;</span>
                        </div>
                        <p class="mt-1 text-xs text-stone-500">Input pesanan baru dan tinjau pesanan hari ini</p>
                    </a>
                @endif

                @if (auth()->user()->punyaPeran('manajer'))
                    <a href="{{ route('penilaian.index') }}" class="group block rounded-xl border border-stone-200 bg-stone-50 p-4 transition hover:border-orange-500 hover:bg-orange-50/30 hover:shadow-sm">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-stone-900 group-hover:text-orange-600">Penilaian Kinerja & SAW</span>
                            <span class="text-orange-600">&rarr;</span>
                        </div>
                        <p class="mt-1 text-xs text-stone-500">Hitung nilai otomatis, input C5/C6, dan finalisasi DSS</p>
                    </a>
                @endif

                @if (auth()->user()->punyaPeran('admin', 'manajer'))
                    <a href="{{ route('kategori.index') }}" class="group block rounded-xl border border-stone-200 bg-stone-50 p-4 transition hover:border-orange-500 hover:bg-orange-50/30 hover:shadow-sm">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-stone-900 group-hover:text-orange-600">Tinjauan Remake & Void</span>
                            <span class="text-orange-600">&rarr;</span>
                        </div>
                        <p class="mt-1 text-xs text-stone-500">Kategorikan alasan remake pengerjaan dan void pesanan</p>
                    </a>
                @endif

                @if (auth()->user()->punyaPeran('admin'))
                    <a href="{{ route('admin.jadwal.index') }}" class="group block rounded-xl border border-stone-200 bg-stone-50 p-4 transition hover:border-orange-500 hover:bg-orange-50/30 hover:shadow-sm">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-stone-900 group-hover:text-orange-600">Kelola Shift & Jadwal</span>
                            <span class="text-orange-600">&rarr;</span>
                        </div>
                        <p class="mt-1 text-xs text-stone-500">Pengaturan jam kerja shift dan penugasan jadwal staf</p>
                    </a>
                    <a href="{{ route('sejawat.audit') }}" class="group block rounded-xl border border-stone-200 bg-stone-50 p-4 transition hover:border-orange-500 hover:bg-orange-50/30 hover:shadow-sm">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-stone-900 group-hover:text-orange-600">Audit Penilaian Sejawat</span>
                            <span class="text-orange-600">&rarr;</span>
                        </div>
                        <p class="mt-1 text-xs text-stone-500">Audit rincian kuesioner siapa menilai siapa</p>
                    </a>
                @endif

                <a href="{{ route('kinerja.index') }}" class="group block rounded-xl border border-stone-200 bg-stone-50 p-4 transition hover:border-orange-500 hover:bg-orange-50/30 hover:shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-stone-900 group-hover:text-orange-600">Dashboard Kinerja</span>
                        <span class="text-orange-600">&rarr;</span>
                    </div>
                    <p class="mt-1 text-xs text-stone-500">Lihat skor evaluasi, predikat, dan rincian kriteria</p>
                </a>
            </div>
        </div>
    </div>
@endsection
