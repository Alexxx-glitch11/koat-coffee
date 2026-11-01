@extends('layouts.app')

@section('judul', 'Kasir POS')

@section('isi')
    @php
        $hargaMenu = $menuPerKategori->flatten()->mapWithKeys(fn ($m) => [$m->id => (float) $m->harga]);
    @endphp

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Input pesanan. Total di layar hanya perkiraan; server menghitung ulang dari tabel menu. --}}
        <section class="rounded-2xl border border-stone-200 bg-white p-6 shadow-sm" x-data="{ harga: @js($hargaMenu), jumlah: {}, total() { return Object.entries(this.jumlah).reduce((t, [id, n]) => t + (this.harga[id] || 0) * (parseInt(n) || 0), 0); } }">
            <div class="mb-4 flex items-center justify-between border-b border-stone-100 pb-3">
                <div>
                    <h1 class="text-xl font-bold tracking-tight text-stone-900">Pesanan Baru</h1>
                    <p class="text-xs text-stone-500">Pilih menu untuk dimasukkan ke antrean bar.</p>
                </div>
                <span class="rounded-full bg-orange-50 px-2.5 py-1 text-xs font-bold text-orange-600 border border-orange-200">Kasir Aktif</span>
            </div>

            @if ($errors->any())
                <div role="alert" class="mb-4 rounded-xl border border-red-300 bg-red-50 p-3 text-sm text-red-800">
                    <ul class="list-inside list-disc">
                        @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('kasir.simpan') }}" class="space-y-5">
                @csrf
                @forelse ($menuPerKategori as $kategori => $daftar)
                    <fieldset class="rounded-xl border border-stone-200 p-3 bg-stone-50/50">
                        <legend class="px-2 text-xs font-bold uppercase tracking-wider text-orange-600">{{ $kategori }}</legend>
                        <div class="mt-1 divide-y divide-stone-200 rounded-lg bg-white border border-stone-200">
                            @foreach ($daftar as $m)
                                <div class="flex items-center justify-between gap-3 p-3">
                                    <label for="menu-{{ $m->id }}" class="flex-1 cursor-pointer">
                                        <span class="font-semibold text-stone-900 block">{{ $m->nama }}</span>
                                        <span class="text-xs font-mono font-medium text-stone-500">Rp {{ number_format((float) $m->harga, 0, ',', '.') }}</span>
                                    </label>
                                    <input type="hidden" name="items[{{ $m->id }}][menu_id]" value="{{ $m->id }}">
                                    <input id="menu-{{ $m->id }}" type="number" min="0" max="99" inputmode="numeric"
                                           name="items[{{ $m->id }}][jumlah]" value="{{ old("items.{$m->id}.jumlah", 0) }}"
                                           x-model="jumlah[{{ $m->id }}]"
                                           class="w-16 rounded-lg border border-stone-300 px-2 py-1.5 text-center font-mono text-sm focus:border-orange-600 focus:outline-none focus:ring-1 focus:ring-orange-600">
                                </div>
                            @endforeach
                        </div>
                    </fieldset>
                @empty
                    <p class="text-sm text-stone-500">Belum ada menu yang tersedia.</p>
                @endforelse

                <div class="rounded-xl border border-stone-200 bg-stone-50 p-3.5">
                    <label for="nomor_meja" class="block text-xs font-bold uppercase tracking-wider text-stone-600">Nomor Meja (opsional)</label>
                    <input id="nomor_meja" name="nomor_meja" type="number" min="1" inputmode="numeric" value="{{ old('nomor_meja') }}"
                           placeholder="Kosongkan jika take-away"
                           class="mt-1 w-full sm:w-48 rounded-lg border border-stone-300 px-3 py-2 text-sm focus:border-orange-600 focus:outline-none focus:ring-1 focus:ring-orange-600">
                </div>

                <div class="flex flex-wrap items-center justify-between gap-4 border-t border-stone-100 pt-4">
                    <div>
                        <span class="text-xs text-stone-500 block uppercase font-bold tracking-wider">Perkiraan Total</span>
                        <strong class="text-2xl font-black font-mono text-stone-900" x-text="'Rp ' + total().toLocaleString('id-ID')">Rp 0</strong>
                    </div>
                    <button type="submit" class="rounded-xl bg-orange-600 px-6 py-3 font-bold text-white shadow-sm transition hover:bg-orange-500 active:scale-95">
                        Simpan Pesanan &rarr;
                    </button>
                </div>
            </form>
        </section>

        {{-- Daftar pesanan hari ini. --}}
        <section class="rounded-2xl border border-stone-200 bg-white p-6 shadow-sm">
            <div class="mb-4 flex items-center justify-between border-b border-stone-100 pb-3">
                <h2 class="text-xl font-bold tracking-tight text-stone-900">Pesanan Hari Ini</h2>
                <span class="text-xs font-mono text-stone-400">Total: {{ $pesananHariIni->count() }}</span>
            </div>

            <div class="space-y-3">
                @forelse ($pesananHariIni as $p)
                    <article class="rounded-xl border border-stone-200 p-4 transition hover:border-stone-300 bg-stone-50/30">
                        <header class="flex items-center justify-between">
                            <strong class="font-mono text-base font-bold text-stone-900">{{ $p->kode }}</strong>
                            @php
                                $badgeColor = match($p->status) {
                                    \App\Models\Pesanan::STATUS_SELESAI => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                    \App\Models\Pesanan::STATUS_VOID => 'bg-red-100 text-red-800 border-red-200',
                                    \App\Models\Pesanan::STATUS_DIPROSES => 'bg-orange-100 text-orange-800 border-orange-200',
                                    default => 'bg-stone-200 text-stone-800 border-stone-300'
                                };
                            @endphp
                            <span class="rounded-md border px-2 py-0.5 text-xs font-bold uppercase tracking-wider {{ $badgeColor }}">
                                {{ str_replace('_', ' ', $p->status) }}
                            </span>
                        </header>
                        <p class="mt-1 text-xs text-stone-500 font-mono">
                            {{ $p->created_at->format('H:i') }}
                            @if ($p->nomor_meja) &middot; <span class="font-bold text-stone-700">Meja {{ $p->nomor_meja }}</span> @endif
                            &middot; <span class="font-bold text-stone-900">Rp {{ number_format((float) $p->total, 0, ',', '.') }}</span>
                        </p>
                        <ul class="mt-2 space-y-0.5 text-xs text-stone-700">
                            @foreach ($p->detail as $d)
                                <li><strong class="text-orange-600">{{ $d->jumlah }} &times;</strong> {{ $d->menu?->nama }}</li>
                            @endforeach
                        </ul>

                        @if ($p->status === \App\Models\Pesanan::STATUS_VOID)
                            <p class="mt-2 text-xs font-medium text-red-700 bg-red-50 p-2 rounded-lg border border-red-200">
                                Dibatalkan: {{ $p->void_alasan }}
                            </p>
                        @elseif (in_array($p->status, [\App\Models\Pesanan::STATUS_MENUNGGU_KONFIRMASI, \App\Models\Pesanan::STATUS_ANTRE, \App\Models\Pesanan::STATUS_DIPROSES], true))
                            <form method="POST" action="{{ route('kasir.void', $p) }}" class="mt-3 flex gap-2 border-t border-stone-200 pt-2.5">
                                @csrf
                                <input name="alasan" type="text" required minlength="5" maxlength="500" placeholder="Alasan void (min. 5 huruf)"
                                       class="flex-1 rounded-lg border border-stone-300 px-3 py-1.5 text-xs focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                                <button type="submit" class="rounded-lg bg-red-700 px-3.5 py-1.5 text-xs font-bold text-white hover:bg-red-600 transition"
                                        onclick="return confirm('Batalkan pesanan ini?')">Void</button>
                            </form>
                        @endif
                    </article>
                @empty
                    <p class="text-center text-sm text-stone-500 py-8">Belum ada pesanan hari ini.</p>
                @endforelse
            </div>
        </section>
    </div>
@endsection
