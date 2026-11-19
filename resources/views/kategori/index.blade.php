@extends('layouts.app')

@section('judul', 'Tinjauan Kategori Remake & Void')

@section('isi')
    <div class="space-y-5">
        {{-- Header Bar Atas Full-Width --}}
        <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-[#ff7900]"></span>
                    <h1 class="text-xl font-extrabold tracking-tight text-[#4d3023]">Tinjauan Kategori Remake &amp; Void</h1>
                </div>
                <p class="mt-0.5 pl-5 text-xs text-[#85868a]">
                    Hanya remake berkategori <code>salah_buat</code> dan void berkategori <code>salah_input</code> yang dihitung sebagai kesalahan.
                </p>
            </div>
        </div>

        {{-- Filter Rentang Tanggal --}}
        <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-4">
            <form method="GET" action="{{ route('kategori.index') }}" class="flex flex-wrap items-center gap-2.5 text-xs sm:text-sm">
                <span class="font-bold text-[#4d3023]">Rentang tanggal</span>
                <label for="dari" class="sr-only">Dari</label>
                <input id="dari" name="dari" type="date" value="{{ $dari->toDateString() }}"
                       class="rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2 text-xs sm:text-sm font-medium text-[#4d3023] focus:border-[#ff820c] focus:outline-none">
                <span class="text-[#85868a] font-medium">s/d</span>
                <label for="sampai" class="sr-only">Sampai</label>
                <input id="sampai" name="sampai" type="date" value="{{ $sampai->toDateString() }}"
                       class="rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2 text-xs sm:text-sm font-medium text-[#4d3023] focus:border-[#ff820c] focus:outline-none">
                <button type="submit"
                        class="rounded-2xl bg-[#ff7900] px-5 py-2 text-xs sm:text-sm font-bold text-white shadow-sm hover:bg-[#e56d00] transition cursor-pointer">
                    Tampilkan
                </button>
            </form>

            <p class="text-xs text-[#85868a]">
                Salah buat / salah input dihitung sebagai kesalahan; kategori lain netral.
            </p>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-red-300 bg-red-50 px-5 py-3.5 text-sm text-red-800">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
                </ul>
            </div>
        @endif

        {{-- Kolom 1 & 2: Belum Dikategorikan --}}
        <div class="grid gap-6 lg:grid-cols-2 items-start">
            {{-- Remake Belum Dikategorikan --}}
            <section class="koat-card p-6 border border-[#f5e7dc]">
                <div class="mb-4 flex items-center justify-between border-b border-[#f0e2d6] pb-3">
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-[#ff7900]"></span>
                        <h2 class="text-base sm:text-lg font-extrabold text-[#4d3023]">Remake Belum Dikategorikan ({{ $remakeBelum->count() }})</h2>
                    </div>
                    <span class="rounded-full bg-[#fde8d7] px-3 py-0.5 text-[11px] font-extrabold uppercase text-[#b84b0a]">
                        {{ $remakeBelum->count() }} menunggu
                    </span>
                </div>

                <div class="space-y-3">
                    @forelse ($remakeBelum as $r)
                        <article class="rounded-2xl border border-[#efe3da] bg-[#fff9f4]/70 p-4 text-sm">
                            <header class="flex items-center justify-between gap-2">
                                <strong class="font-mono text-sm font-extrabold text-[#4d3023]">#{{ $r->pesanan?->kode }}</strong>
                                <span class="text-xs font-mono text-[#85868a]">{{ $r->waktu_mulai?->format('Y-m-d H:i') }}</span>
                            </header>
                            <p class="mt-1 text-xs text-[#85868a]">
                                Barista asal: <strong class="text-[#4d3023]">{{ $r->remakeDari?->barista?->nama }}</strong> &middot;
                                Dikerjakan ulang oleh: <strong class="text-[#4d3023]">{{ $r->barista?->nama }}</strong>
                            </p>
                            <p class="mt-1.5 text-xs font-medium text-[#b84b0a]">Alasan remake: {{ $r->alasan_remake }}</p>

                            <form method="POST" action="{{ route('kategori.remake', $r) }}" class="mt-3 flex gap-2">
                                @csrf
                                <select name="kategori" required
                                        class="flex-1 min-w-0 rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2 text-xs font-medium text-[#4d3023] focus:border-[#ff820c] focus:outline-none">
                                    @foreach ($opsiRemake as $kode => $label)
                                        <option value="{{ $kode }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                <button type="submit"
                                        class="rounded-2xl bg-[#ff7900] px-4 py-2 text-xs font-bold text-white hover:bg-[#e56d00] transition shrink-0 cursor-pointer">
                                    Tetapkan
                                </button>
                            </form>
                        </article>
                    @empty
                        <p class="py-4 text-center text-sm text-[#85868a]">Semua kejadian remake pada rentang ini sudah dikategorikan.</p>
                    @endforelse
                </div>
            </section>

            {{-- Void Belum Dikategorikan --}}
            <section class="koat-card p-6 border border-[#f5e7dc]">
                <div class="mb-4 flex items-center justify-between border-b border-[#f0e2d6] pb-3">
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-[#ff7900]"></span>
                        <h2 class="text-base sm:text-lg font-extrabold text-[#4d3023]">Void Belum Dikategorikan ({{ $voidBelum->count() }})</h2>
                    </div>
                    <span class="rounded-full bg-[#fde8d7] px-3 py-0.5 text-[11px] font-extrabold uppercase text-[#b84b0a]">
                        {{ $voidBelum->count() }} menunggu
                    </span>
                </div>

                <div class="space-y-3">
                    @forelse ($voidBelum as $v)
                        <article class="rounded-2xl border border-[#efe3da] bg-[#fff9f4]/70 p-4 text-sm">
                            <header class="flex items-center justify-between gap-2">
                                <strong class="font-mono text-sm font-extrabold text-[#4d3023]">#{{ $v->kode }}</strong>
                                <span class="text-xs font-mono text-[#85868a]">{{ $v->void_at?->format('Y-m-d H:i') }}</span>
                            </header>
                            <p class="mt-1 text-xs text-[#85868a]">
                                Kasir: <strong class="text-[#4d3023]">{{ $v->kasir?->nama }}</strong> &middot;
                                Di-void oleh: <strong class="text-[#4d3023]">{{ $v->voidOleh?->nama }}</strong>
                            </p>
                            <p class="mt-1.5 text-xs font-medium text-red-700">Alasan void: {{ $v->void_alasan }}</p>

                            <form method="POST" action="{{ route('kategori.void', $v) }}" class="mt-3 flex gap-2">
                                @csrf
                                <select name="kategori" required
                                        class="flex-1 min-w-0 rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2 text-xs font-medium text-[#4d3023] focus:border-[#ff820c] focus:outline-none">
                                    @foreach ($opsiVoid as $kode => $label)
                                        <option value="{{ $kode }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                <button type="submit"
                                        class="rounded-2xl bg-[#ff7900] px-4 py-2 text-xs font-bold text-white hover:bg-[#e56d00] transition shrink-0 cursor-pointer">
                                    Tetapkan
                                </button>
                            </form>
                        </article>
                    @empty
                        <p class="py-4 text-center text-sm text-[#85868a]">Semua pesanan void pada rentang ini sudah dikategorikan.</p>
                    @endforelse
                </div>
            </section>
        </div>

        {{-- Riwayat yang sudah dikategorikan (bisa diubah dengan alasan wajib) --}}
        <div class="grid gap-6 lg:grid-cols-2 items-start">
            <section class="koat-card p-6 border border-[#f5e7dc]">
                <h2 class="mb-4 text-base font-extrabold text-[#4d3023] border-b border-[#f0e2d6] pb-3">Remake Sudah Dikategorikan</h2>
                <div class="space-y-3">
                    @forelse ($remakeSudah as $r)
                        <form method="POST" action="{{ route('kategori.remake', $r) }}" class="rounded-2xl border border-[#efe3da] bg-[#fff9f4]/50 p-3.5 text-xs space-y-2">
                            @csrf
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-[#4d3023]"><strong>#{{ $r->pesanan?->kode }}</strong> (Asal: {{ $r->remakeDari?->barista?->nama }})</span>
                                <span class="rounded-full bg-[#fde8d7] px-2.5 py-0.5 text-[11px] font-bold uppercase text-[#b84b0a]">{{ $r->kategori_remake }}</span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <select name="kategori" required class="rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-xs text-[#4d3023]">
                                    @foreach ($opsiRemake as $kode => $label)
                                        <option value="{{ $kode }}" @selected($r->kategori_remake === $kode)>{{ $kode }}</option>
                                    @endforeach
                                </select>
                                <input name="alasan_ubah" type="text" required minlength="5"
                                       placeholder="Alasan ubah kategori (wajib)"
                                       class="flex-1 min-w-[160px] rounded-xl border border-[#e5d8ce] bg-white px-3 py-1.5 text-xs text-[#4d3023]">
                                <button type="submit" class="rounded-xl border border-[#e5d8ce] bg-white px-3.5 py-1.5 font-bold text-[#4d3023] hover:border-[#ff7900] hover:text-[#ff7900] transition cursor-pointer">
                                    Ubah
                                </button>
                            </div>
                        </form>
                    @empty
                        <p class="text-xs text-[#85868a]">Belum ada data.</p>
                    @endforelse
                </div>
            </section>

            <section class="koat-card p-6 border border-[#f5e7dc]">
                <h2 class="mb-4 text-base font-extrabold text-[#4d3023] border-b border-[#f0e2d6] pb-3">Void Sudah Dikategorikan</h2>
                <div class="space-y-3">
                    @forelse ($voidSudah as $v)
                        <form method="POST" action="{{ route('kategori.void', $v) }}" class="rounded-2xl border border-[#efe3da] bg-[#fff9f4]/50 p-3.5 text-xs space-y-2">
                            @csrf
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-[#4d3023]"><strong>#{{ $v->kode }}</strong> (Void oleh: {{ $v->voidOleh?->nama }})</span>
                                <span class="rounded-full bg-[#fde8d7] px-2.5 py-0.5 text-[11px] font-bold uppercase text-[#b84b0a]">{{ $v->void_kategori }}</span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <select name="kategori" required class="rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-xs text-[#4d3023]">
                                    @foreach ($opsiVoid as $kode => $label)
                                        <option value="{{ $kode }}" @selected($v->void_kategori === $kode)>{{ $kode }}</option>
                                    @endforeach
                                </select>
                                <input name="alasan_ubah" type="text" required minlength="5"
                                       placeholder="Alasan ubah kategori (wajib)"
                                       class="flex-1 min-w-[160px] rounded-xl border border-[#e5d8ce] bg-white px-3 py-1.5 text-xs text-[#4d3023]">
                                <button type="submit" class="rounded-xl border border-[#e5d8ce] bg-white px-3.5 py-1.5 font-bold text-[#4d3023] hover:border-[#ff7900] hover:text-[#ff7900] transition cursor-pointer">
                                    Ubah
                                </button>
                            </div>
                        </form>
                    @empty
                        <p class="text-xs text-[#85868a]">Belum ada data.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
@endsection
