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
    </div>
@endsection
