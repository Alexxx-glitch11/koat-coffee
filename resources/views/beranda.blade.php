@extends('layouts.app')

@section('judul', 'Beranda')

@section('isi')
    <h1 class="text-xl font-semibold">Selamat datang, {{ auth()->user()->nama }}</h1>
    <p class="mt-2 text-stone-600">Menu untuk peran Anda akan muncul di sini seiring tahap berikutnya.</p>
    <div class="mt-4 flex flex-wrap gap-3">
        @if (auth()->user()->punyaPeran('kasir'))
            <a href="{{ route('kasir.index') }}" class="inline-block rounded bg-stone-900 px-4 py-2 text-white hover:bg-stone-700">Buka halaman kasir</a>
        @endif
        <a href="{{ route('antrean.index') }}" class="inline-block rounded border border-stone-900 bg-white px-4 py-2 text-stone-900 hover:bg-stone-50">Buka layar antrean bar</a>
        <a href="{{ route('absen.index') }}" class="inline-block rounded border border-stone-900 bg-white px-4 py-2 text-stone-900 hover:bg-stone-50">Buka kiosk absensi</a>
        <a href="{{ route('izin.index') }}" class="inline-block rounded border border-stone-900 bg-white px-4 py-2 text-stone-900 hover:bg-stone-50">Izin pulang awal</a>
        <a href="{{ route('sejawat.index') }}" class="inline-block rounded border border-stone-900 bg-white px-4 py-2 text-stone-900 hover:bg-stone-50">Penilaian sejawat</a>
        <a href="{{ route('kinerja.index') }}" class="inline-block rounded border border-stone-900 bg-white px-4 py-2 text-stone-900 hover:bg-stone-50">Dashboard kinerja</a>
        @if (auth()->user()->punyaPeran('manajer'))
            <a href="{{ route('penilaian.index') }}" class="inline-block rounded bg-stone-900 px-4 py-2 text-white hover:bg-stone-700">Penilaian & SAW</a>
        @endif
        @if (auth()->user()->punyaPeran('admin', 'manajer'))
            <a href="{{ route('kategori.index') }}" class="inline-block rounded bg-stone-900 px-4 py-2 text-white hover:bg-stone-700">Tinjauan kategori remake & void</a>
        @endif
        @if (auth()->user()->punyaPeran('admin'))
            <a href="{{ route('admin.jadwal.index') }}" class="inline-block rounded bg-stone-900 px-4 py-2 text-white hover:bg-stone-700">Kelola shift & jadwal</a>
            <a href="{{ route('sejawat.audit') }}" class="inline-block rounded bg-stone-900 px-4 py-2 text-white hover:bg-stone-700">Audit sejawat</a>
        @endif
    </div>
@endsection
