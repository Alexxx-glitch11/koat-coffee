@extends('layouts.app')

@section('judul', 'Masuk')

@section('isi')
    <div class="mx-auto mt-10 max-w-sm rounded bg-white p-6 shadow">
        <h1 class="mb-1 text-xl font-semibold">Masuk</h1>
        <p class="mb-4 text-sm text-stone-600">Untuk admin dan manajer. Absen dan antrean memakai nama dan PIN.</p>

        <form method="POST" action="{{ route('login.proses') }}" class="space-y-4">
            @csrf
            <div>
                <label for="email" class="block text-sm font-medium">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                       class="mt-1 w-full rounded border border-stone-300 px-3 py-2">
                @error('email')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="password" class="block text-sm font-medium">Kata sandi</label>
                <input id="password" name="password" type="password" required
                       class="mt-1 w-full rounded border border-stone-300 px-3 py-2">
                @error('password')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="w-full rounded bg-stone-900 px-3 py-2 text-white hover:bg-stone-700">Masuk</button>
        </form>
    </div>
@endsection
