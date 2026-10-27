@extends('layouts.app')

@section('judul', 'Beranda')

@section('isi')
    <h1 class="text-xl font-semibold">Selamat datang, {{ auth()->user()->nama }}</h1>
    <p class="mt-2 text-stone-600">Menu untuk peran Anda akan muncul di sini seiring tahap berikutnya.</p>
    @if (auth()->user()->punyaPeran('kasir'))
        <a href="{{ route('kasir.index') }}" class="mt-4 inline-block rounded bg-stone-900 px-4 py-2 text-white hover:bg-stone-700">Buka halaman kasir</a>
    @endif
@endsection
