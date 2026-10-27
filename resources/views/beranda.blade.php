@extends('layouts.app')

@section('judul', 'Beranda')

@section('isi')
    <h1 class="text-xl font-semibold">Selamat datang, {{ auth()->user()->nama }}</h1>
    <p class="mt-2 text-stone-600">Menu untuk peran Anda akan muncul di sini seiring tahap berikutnya.</p>
@endsection
