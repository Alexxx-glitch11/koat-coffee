@extends('layouts.app')

@section('judul', 'Antrean Bar')

@section('isi')
    {{--
        Penyegaran berkala sederhana (polling tanpa websocket). Hanya menyegarkan halaman bila
        pengguna tidak sedang mengetik PIN atau alasan lepas (agar input tidak hilang di tengah jalan).
    --}}
    <div x-data="{
            detik: {{ $pollingDetik }},
            sedangKetik() {
                const el = document.activeElement;
                return el && ['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName);
            }
        }"
        x-init="if (detik > 0) { setInterval(() => { if (!sedangKetik()) { window.location.reload(); } }, detik * 1000); }">

        <div class="mb-6 flex flex-wrap items-center justify-between gap-3 border-b border-stone-200 bg-white p-4 rounded-2xl shadow-sm">
            <div>
                <div class="flex items-center gap-2">
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-orange-600 animate-pulse"></span>
                    <h1 class="text-xl font-black tracking-tight text-stone-900">Antrean Bar (Kiosk)</h1>
                </div>
                <p class="mt-0.5 text-xs text-stone-500">
                    Antrean diurutkan FIFO (pesanan terlama di depan). Penyegaran otomatis tiap {{ $pollingDetik }} detik.
                </p>
            </div>
            <a href="{{ route('antrean.index') }}" class="rounded-xl border border-stone-300 bg-stone-50 px-3.5 py-2 text-xs font-bold text-stone-700 hover:bg-stone-100 transition shadow-sm">
                Segarkan Sekarang
            </a>
        </div>

        @if ($errors->any())
            <div role="alert" class="mb-4 rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-800">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Kolom 1: Panel Ambil Pesanan Berikutnya (PIN Kiosk) --}}
            <section class="rounded-2xl border border-stone-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-bold tracking-tight text-stone-900">Ambil Pesanan</h2>
                <p class="mb-4 text-xs text-stone-500">
                    Hanya barista yang sudah absen masuk dan tidak sedang memegang pesanan yang dapat mengambil giliran.
                </p>

                @if ($antreanFifo->isEmpty())
                    <div class="rounded-xl bg-stone-50 border border-stone-200 p-6 text-center text-sm text-stone-500">
                        Tidak ada antrean pesanan saat ini.
                    </div>
                @elseif ($baristaSiap->isEmpty())
                    <div class="rounded-xl bg-amber-50 border border-amber-200 p-4 text-xs text-amber-800 leading-relaxed">
                        Belum ada barista yang siap mengambil pesanan (pastikan sudah absen masuk dan tidak sedang mengerjakan pesanan lain).
                    </div>
                @else
                    <x-kiosk-pin :karyawan="$baristaSiap" :aksi="route('antrean.klaim')" tombol="Ambil Pesanan Terdepan" />
                @endif
            </section>

            {{-- Kolom 2: Daftar Antrean Menunggu (FIFO) --}}
            <section class="rounded-2xl border border-stone-200 bg-white p-6 shadow-sm">
                <div class="mb-3 flex items-center justify-between border-b border-stone-100 pb-2">
                    <h2 class="text-lg font-bold tracking-tight text-stone-900">
                        Antrean Menunggu
                    </h2>
                    <span class="rounded-full bg-orange-100 text-orange-800 px-2 py-0.5 text-xs font-mono font-bold">
                        {{ $antreanFifo->count() }}
                    </span>
                </div>

                <div class="space-y-3">
                    @forelse ($antreanFifo as $idx => $p)
                        <article class="rounded-xl border p-4 transition {{ $idx === 0 ? 'border-orange-500 bg-orange-50/20 shadow-sm' : 'border-stone-200 bg-white' }}">
                            <header class="flex items-center justify-between">
                                <div class="flex items-center gap-1.5">
                                    <span class="rounded-md px-2 py-0.5 text-xs font-mono font-bold {{ $idx === 0 ? 'bg-orange-600 text-white' : 'bg-stone-200 text-stone-700' }}">
                                        #{{ $idx + 1 }}
                                    </span>
                                    <strong class="font-mono text-sm font-bold text-stone-900">{{ $p->kode }}</strong>
                                </div>
                                <span class="font-mono text-xs text-stone-400">
                                    {{ $p->dikonfirmasi_at?->format('H:i:s') }}
                                </span>
                            </header>

                            @if ($p->nomor_meja)
                                <p class="mt-1 text-xs font-bold text-stone-700">Meja {{ $p->nomor_meja }}</p>
                            @endif

                            @if ($p->remake_at)
                                <p class="mt-1.5 rounded-lg bg-amber-100 border border-amber-300 p-2 text-xs font-bold text-amber-900">
                                    REMAKE: {{ $p->remake_alasan }}
                                </p>
                            @endif

                            <ul class="mt-2.5 divide-y divide-stone-100 text-xs text-stone-800">
                                @foreach ($p->detail as $d)
                                    <li class="py-1">
                                        <strong class="text-orange-600">{{ $d->jumlah }} &times;</strong> {{ $d->menu?->nama }}
                                        @if ($d->catatan)
                                            <span class="text-stone-500 italic">({{ $d->catatan }})</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </article>
                    @empty
                        <p class="text-center text-sm text-stone-400 py-8">Antrean kosong.</p>
                    @endforelse
                </div>
            </section>

            {{-- Kolom 3: Sedang Dikerjakan --}}
            <section class="rounded-2xl border border-stone-200 bg-white p-6 shadow-sm">
                <div class="mb-3 flex items-center justify-between border-b border-stone-100 pb-2">
                    <h2 class="text-lg font-bold tracking-tight text-stone-900">Sedang Dikerjakan</h2>
                    <span class="rounded-full bg-emerald-100 text-emerald-800 px-2 py-0.5 text-xs font-mono font-bold">
                        {{ $sedangDikerjakan->count() }}
                    </span>
                </div>

                <div class="space-y-3">
                    @forelse ($sedangDikerjakan as $p)
                        <article class="rounded-xl border border-emerald-200 bg-emerald-50/20 p-4 shadow-sm">
                            <header class="flex items-center justify-between">
                                <strong class="font-mono text-sm font-bold text-stone-900">{{ $p->pesanan?->kode }}</strong>
                                <span class="rounded bg-emerald-100 px-2 py-0.5 text-xs font-bold text-emerald-800">Proses</span>
                            </header>

                            <p class="mt-1 text-xs text-stone-600">
                                Barista: <strong class="text-stone-900">{{ $p->barista?->nama }}</strong> &middot; Mulai {{ $p->waktu_mulai?->format('H:i:s') }}
                            </p>

                            @if ($p->pesanan?->nomor_meja)
                                <p class="text-xs font-bold text-stone-700">Meja {{ $p->pesanan->nomor_meja }}</p>
                            @endif

                            <ul class="mt-2 text-xs text-stone-800">
                                @foreach ($p->pesanan?->detail ?? [] as $d)
                                    <li><strong class="text-emerald-700">{{ $d->jumlah }} &times;</strong> {{ $d->menu?->nama }}</li>
                                @endforeach
                            </ul>

                            @php
                                $daftarBaristaPengerjaan = collect([$p->barista])->filter()->merge($baristaSiap)->unique('id')->values();
                                $penyeliaLogin = auth()->check() && auth()->user()->punyaPeran('manajer', 'admin');
                            @endphp

                            <div x-data="{ modePin: null }" class="mt-3 space-y-2">
                                <div class="flex gap-2">
                                    <button type="button"
                                            x-on:click="modePin = (modePin === 'selesai' ? null : 'selesai')"
                                            class="flex-1 rounded-xl bg-emerald-600 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-500">
                                        Selesai Pengerjaan &check;
                                    </button>
                                    <button type="button"
                                            x-on:click="modePin = (modePin === 'lepas' ? null : 'lepas')"
                                            class="rounded-xl bg-amber-600 px-3 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-amber-500">
                                        Lepas
                                    </button>
                                </div>

                                {{-- Panel Selesai dengan komponen PIN Kiosk yang sama dengan Klaim (F-39) --}}
                                <div x-show="modePin === 'selesai'" x-cloak class="rounded-xl border border-emerald-200 bg-white p-3">
                                    <x-kiosk-pin :karyawan="$daftarBaristaPengerjaan"
                                                 :terpilihId="$p->barista_id"
                                                 :aksi="route('antrean.selesai', $p)"
                                                 tombol="Konfirmasi Selesai" />
                                </div>

                                {{-- Panel Lepas dengan komponen PIN Kiosk yang sama dengan Klaim (F-31) --}}
                                <div x-show="modePin === 'lepas'" x-cloak class="rounded-xl border border-amber-200 bg-white p-3 space-y-3">
                                    <x-kiosk-pin :karyawan="$daftarBaristaPengerjaan"
                                                 :terpilihId="$p->barista_id"
                                                 :aksi="route('antrean.lepas', $p)"
                                                 tombol="Konfirmasi Lepas">
                                        <label class="block text-xs font-bold uppercase tracking-wider text-stone-500 mb-1">Alasan Lepas</label>
                                        <input name="alasan" type="text" required minlength="5" maxlength="500"
                                               placeholder="Alasan lepas (min. 5 huruf)"
                                               class="w-full rounded-xl border border-stone-300 bg-stone-50 px-3 py-2 text-xs focus:border-orange-600 focus:bg-white focus:outline-none">
                                    </x-kiosk-pin>

                                    @if ($penyeliaLogin)
                                        <form method="POST" action="{{ route('antrean.lepas', $p) }}" class="border-t border-stone-200 pt-2 flex gap-1.5">
                                            @csrf
                                            <input name="alasan" type="text" required minlength="5" maxlength="500"
                                                   placeholder="Alasan lepas penyelia (min. 5 huruf)"
                                                   class="flex-1 rounded-lg border border-stone-300 px-2.5 py-1 text-xs">
                                            <button type="submit" class="rounded-lg bg-stone-800 px-3 py-1 text-xs font-bold text-white hover:bg-stone-700">
                                                Lepas (Penyelia)
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @empty
                        <p class="text-center text-sm text-stone-400 py-8">Belum ada pesanan yang sedang diproses.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
@endsection
