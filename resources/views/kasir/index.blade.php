@extends('layouts.app')

@section('judul', 'Kasir')

@section('isi')
    @php
        $hargaMenu = $menuPerKategori->flatten()->mapWithKeys(fn ($m) => [$m->id => (float) $m->harga]);
    @endphp

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Input pesanan. Total di layar hanya perkiraan; server menghitung ulang dari tabel menu. --}}
        <section class="rounded bg-white p-4 shadow" x-data="{ harga: @js($hargaMenu), jumlah: {}, total() { return Object.entries(this.jumlah).reduce((t, [id, n]) => t + (this.harga[id] || 0) * (parseInt(n) || 0), 0); } }">
            <h1 class="mb-3 text-lg font-semibold">Pesanan baru</h1>

            @if ($errors->any())
                <div role="alert" class="mb-3 rounded border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800">
                    <ul class="list-inside list-disc">
                        @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('kasir.simpan') }}" class="space-y-4">
                @csrf
                @forelse ($menuPerKategori as $kategori => $daftar)
                    <fieldset>
                        <legend class="mb-1 text-sm font-semibold text-stone-600">{{ $kategori }}</legend>
                        <div class="divide-y rounded border">
                            @foreach ($daftar as $m)
                                <div class="flex items-center justify-between gap-3 px-3 py-2">
                                    <label for="menu-{{ $m->id }}" class="flex-1">
                                        {{ $m->nama }}
                                        <span class="text-sm text-stone-500">Rp {{ number_format((float) $m->harga, 0, ',', '.') }}</span>
                                    </label>
                                    <input type="hidden" name="items[{{ $m->id }}][menu_id]" value="{{ $m->id }}">
                                    <input id="menu-{{ $m->id }}" type="number" min="0" max="99" inputmode="numeric"
                                           name="items[{{ $m->id }}][jumlah]" value="{{ old("items.{$m->id}.jumlah", 0) }}"
                                           x-model="jumlah[{{ $m->id }}]"
                                           class="w-20 rounded border border-stone-300 px-2 py-2 text-center">
                                </div>
                            @endforeach
                        </div>
                    </fieldset>
                @empty
                    <p class="text-stone-600">Belum ada menu yang tersedia.</p>
                @endforelse

                <div>
                    <label for="nomor_meja" class="block text-sm font-medium">Nomor meja (opsional)</label>
                    <input id="nomor_meja" name="nomor_meja" type="number" min="1" inputmode="numeric" value="{{ old('nomor_meja') }}"
                           class="mt-1 w-32 rounded border border-stone-300 px-3 py-2">
                </div>

                <div class="flex items-center justify-between">
                    <p class="text-lg">Perkiraan total: <strong x-text="'Rp ' + total().toLocaleString('id-ID')">Rp 0</strong></p>
                    <button type="submit" class="rounded bg-stone-900 px-5 py-3 text-white hover:bg-stone-700">Simpan pesanan</button>
                </div>
            </form>
        </section>

        {{-- Daftar pesanan hari ini. --}}
        <section class="rounded bg-white p-4 shadow">
            <h2 class="mb-3 text-lg font-semibold">Pesanan hari ini</h2>

            @forelse ($pesananHariIni as $p)
                <article class="mb-3 rounded border p-3">
                    <header class="flex items-center justify-between">
                        <strong>{{ $p->kode }}</strong>
                        <span class="rounded bg-stone-200 px-2 py-0.5 text-xs uppercase">{{ str_replace('_', ' ', $p->status) }}</span>
                    </header>
                    <p class="text-sm text-stone-600">
                        {{ $p->created_at->format('H:i') }}
                        @if ($p->nomor_meja) &middot; Meja {{ $p->nomor_meja }} @endif
                        &middot; Rp {{ number_format((float) $p->total, 0, ',', '.') }}
                    </p>
                    <ul class="mt-1 text-sm">
                        @foreach ($p->detail as $d)
                            <li>{{ $d->jumlah }} &times; {{ $d->menu?->nama }}</li>
                        @endforeach
                    </ul>

                    @if ($p->status === \App\Models\Pesanan::STATUS_VOID)
                        <p class="mt-1 text-sm text-red-700">Dibatalkan: {{ $p->void_alasan }}</p>
                    @elseif (in_array($p->status, [\App\Models\Pesanan::STATUS_MENUNGGU_KONFIRMASI, \App\Models\Pesanan::STATUS_ANTRE, \App\Models\Pesanan::STATUS_DIPROSES], true))
                        <form method="POST" action="{{ route('kasir.void', $p) }}" class="mt-2 flex gap-2">
                            @csrf
                            <input name="alasan" type="text" required minlength="5" maxlength="500" placeholder="Alasan void (min. 5 huruf)"
                                   class="flex-1 rounded border border-stone-300 px-2 py-1 text-sm">
                            <button type="submit" class="rounded bg-red-700 px-3 py-1 text-sm text-white hover:bg-red-600"
                                    onclick="return confirm('Batalkan pesanan ini?')">Void</button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="text-stone-600">Belum ada pesanan hari ini.</p>
            @endforelse
        </section>
    </div>
@endsection
