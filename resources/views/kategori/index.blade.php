@extends('layouts.app')

@section('judul', 'Tinjauan Kategori Remake & Void')

@section('isi')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <div>
            <h1 class="text-xl font-semibold">Tinjauan Kategori Remake & Void</h1>
            <p class="text-sm text-stone-600">
                Hanya remake berkategori <code>salah_buat</code> dan void berkategori <code>salah_input</code> yang dihitung sebagai kesalahan.
            </p>
        </div>

        <form method="GET" action="{{ route('kategori.index') }}" class="flex flex-wrap items-center gap-2 text-sm">
            <label for="dari">Dari:</label>
            <input id="dari" name="dari" type="date" value="{{ $dari->toDateString() }}" class="rounded border bg-white px-2 py-1">
            <label for="sampai">Sampai:</label>
            <input id="sampai" name="sampai" type="date" value="{{ $sampai->toDateString() }}" class="rounded border bg-white px-2 py-1">
            <button type="submit" class="rounded bg-stone-900 px-3 py-1 text-white hover:bg-stone-700">Tampilkan</button>
        </form>
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Kolom 1: Remake Belum Dikategorikan --}}
        <section class="rounded bg-white p-4 shadow">
            <h2 class="mb-3 text-lg font-semibold">
                Remake Belum Dikategorikan ({{ $remakeBelum->count() }})
            </h2>

            @forelse ($remakeBelum as $r)
                <article class="mb-3 rounded border p-3 text-sm">
                    <header class="flex items-center justify-between">
                        <strong>{{ $r->pesanan?->kode }}</strong>
                        <span class="text-xs text-stone-500">{{ $r->waktu_mulai?->format('Y-m-d H:i') }}</span>
                    </header>
                    <p class="mt-1 text-xs text-stone-600">
                        Barista asal: <strong>{{ $r->remakeDari?->barista?->nama }}</strong> &middot;
                        Dikerjakan ulang oleh: {{ $r->barista?->nama }}
                    </p>
                    <p class="mt-1 text-xs text-amber-900">Alasan remake: {{ $r->alasan_remake }}</p>

                    <form method="POST" action="{{ route('kategori.remake', $r) }}" class="mt-2 flex gap-2">
                        @csrf
                        <select name="kategori" required class="flex-1 rounded border px-2 py-1 text-xs">
                            @foreach ($opsiRemake as $kode => $label)
                                <option value="{{ $kode }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="rounded bg-stone-900 px-3 py-1 text-xs text-white hover:bg-stone-700">
                            Tetapkan
                        </button>
                    </form>
                </article>
            @empty
                <p class="text-sm text-stone-600">Semua kejadian remake pada rentang ini sudah dikategorikan.</p>
            @endforelse
        </section>

        {{-- Kolom 2: Void Belum Dikategorikan --}}
        <section class="rounded bg-white p-4 shadow">
            <h2 class="mb-3 text-lg font-semibold">
                Void Belum Dikategorikan ({{ $voidBelum->count() }})
            </h2>

            @forelse ($voidBelum as $v)
                <article class="mb-3 rounded border p-3 text-sm">
                    <header class="flex items-center justify-between">
                        <strong>{{ $v->kode }}</strong>
                        <span class="text-xs text-stone-500">{{ $v->void_at?->format('Y-m-d H:i') }}</span>
                    </header>
                    <p class="mt-1 text-xs text-stone-600">
                        Kasir: <strong>{{ $v->kasir?->nama }}</strong> &middot;
                        Di-void oleh: {{ $v->voidOleh?->nama }}
                    </p>
                    <p class="mt-1 text-xs text-red-800">Alasan void: {{ $v->void_alasan }}</p>

                    <form method="POST" action="{{ route('kategori.void', $v) }}" class="mt-2 flex gap-2">
                        @csrf
                        <select name="kategori" required class="flex-1 rounded border px-2 py-1 text-xs">
                            @foreach ($opsiVoid as $kode => $label)
                                <option value="{{ $kode }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="rounded bg-stone-900 px-3 py-1 text-xs text-white hover:bg-stone-700">
                            Tetapkan
                        </button>
                    </form>
                </article>
            @empty
                <p class="text-sm text-stone-600">Semua pesanan void pada rentang ini sudah dikategorikan.</p>
            @endforelse
        </section>
    </div>

    {{-- Riwayat yang sudah dikategorikan (bisa diubah dengan alasan wajib) --}}
    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded bg-white p-4 shadow">
            <h2 class="mb-3 text-base font-semibold">Remake Sudah Dikategorikan</h2>
            @forelse ($remakeSudah as $r)
                <form method="POST" action="{{ route('kategori.remake', $r) }}" class="mb-2 rounded border p-2 text-xs">
                    @csrf
                    <div class="mb-1 flex justify-between">
                        <span><strong>{{ $r->pesanan?->kode }}</strong> (Asal: {{ $r->remakeDari?->barista?->nama }})</span>
                        <span class="font-semibold">{{ $r->kategori_remake }}</span>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <select name="kategori" required class="rounded border px-2 py-1">
                            @foreach ($opsiRemake as $kode => $label)
                                <option value="{{ $kode }}" @selected($r->kategori_remake === $kode)>{{ $kode }}</option>
                            @endforeach
                        </select>
                        <input name="alasan_ubah" type="text" required minlength="5"
                               placeholder="Alasan ubah kategori (wajib)"
                               class="flex-1 rounded border px-2 py-1">
                        <button type="submit" class="rounded bg-stone-800 px-2 py-1 text-white">Ubah</button>
                    </div>
                </form>
            @empty
                <p class="text-xs text-stone-600">Belum ada data.</p>
            @endforelse
        </section>

        <section class="rounded bg-white p-4 shadow">
            <h2 class="mb-3 text-base font-semibold">Void Sudah Dikategorikan</h2>
            @forelse ($voidSudah as $v)
                <form method="POST" action="{{ route('kategori.void', $v) }}" class="mb-2 rounded border p-2 text-xs">
                    @csrf
                    <div class="mb-1 flex justify-between">
                        <span><strong>{{ $v->kode }}</strong> (Void oleh: {{ $v->voidOleh?->nama }})</span>
                        <span class="font-semibold">{{ $v->void_kategori }}</span>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <select name="kategori" required class="rounded border px-2 py-1">
                            @foreach ($opsiVoid as $kode => $label)
                                <option value="{{ $kode }}" @selected($v->void_kategori === $kode)>{{ $kode }}</option>
                            @endforeach
                        </select>
                        <input name="alasan_ubah" type="text" required minlength="5"
                               placeholder="Alasan ubah kategori (wajib)"
                               class="flex-1 rounded border px-2 py-1">
                        <button type="submit" class="rounded bg-stone-800 px-2 py-1 text-white">Ubah</button>
                    </div>
                </form>
            @empty
                <p class="text-xs text-stone-600">Belum ada data.</p>
            @endforelse
        </section>
    </div>
@endsection
