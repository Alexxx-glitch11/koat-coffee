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

        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="text-xl font-semibold">Antrean Bar (Kiosk)</h1>
                <p class="text-sm text-stone-600">
                    Antrean diurutkan FIFO (pesanan terlama di depan). Penyegaran otomatis tiap {{ $pollingDetik }} detik.
                </p>
            </div>
            <a href="{{ route('antrean.index') }}" class="rounded border border-stone-300 bg-white px-3 py-1.5 text-sm hover:bg-stone-50">
                Segarkan sekarang
            </a>
        </div>

        @if ($errors->any())
            <div role="alert" class="mb-4 rounded border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Kolom 1: Panel Ambil Pesanan Berikutnya (PIN Kiosk) --}}
            <section class="rounded bg-white p-4 shadow">
                <h2 class="mb-2 text-lg font-semibold">Ambil pesanan berikutnya</h2>
                <p class="mb-3 text-sm text-stone-600">
                    Hanya barista yang sudah absen masuk dan tidak sedang mengerjakan pesanan yang muncul di daftar.
                </p>

                @if ($antreanFifo->isEmpty())
                    <p class="rounded bg-stone-100 p-3 text-sm text-stone-600">Tidak ada pesanan dalam antrean saat ini.</p>
                @elseif ($baristaSiap->isEmpty())
                    <p class="rounded bg-amber-50 p-3 text-sm text-amber-800">
                        Belum ada barista yang siap mengambil pesanan (pastikan sudah absen masuk dan tidak sedang mengerjakan pesanan lain).
                    </p>
                @else
                    <x-kiosk-pin :karyawan="$baristaSiap" :aksi="route('antrean.klaim')" tombol="Ambil Pesanan" />
                @endif
            </section>

            {{-- Kolom 2: Daftar Antrean Menunggu (FIFO) --}}
            <section class="rounded bg-white p-4 shadow">
                <h2 class="mb-3 text-lg font-semibold">
                    Menunggu dikerjakan ({{ $antreanFifo->count() }})
                </h2>

                @forelse ($antreanFifo as $idx => $p)
                    <article class="mb-3 rounded border p-3 {{ $idx === 0 ? 'border-stone-900 bg-stone-50' : '' }}">
                        <header class="flex items-center justify-between">
                            <div>
                                <span class="mr-1 rounded bg-stone-900 px-2 py-0.5 text-xs text-white">#{{ $idx + 1 }}</span>
                                <strong>{{ $p->kode }}</strong>
                            </div>
                            <span class="text-xs text-stone-500">
                                {{ $p->dikonfirmasi_at?->format('H:i:s') }}
                            </span>
                        </header>

                        @if ($p->nomor_meja)
                            <p class="mt-1 text-xs text-stone-600">Meja {{ $p->nomor_meja }}</p>
                        @endif

                        @if ($p->remake_at)
                            <p class="mt-1 rounded bg-amber-100 px-2 py-1 text-xs font-medium text-amber-900">
                                REMAKE: {{ $p->remake_alasan }}
                            </p>
                        @endif

                        <ul class="mt-2 text-sm">
                            @foreach ($p->detail as $d)
                                <li>
                                    <strong>{{ $d->jumlah }} &times;</strong> {{ $d->menu?->nama }}
                                    @if ($d->catatan)
                                        <span class="text-xs text-stone-500">({{ $d->catatan }})</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </article>
                @empty
                    <p class="text-sm text-stone-600">Antrean kosong.</p>
                @endforelse
            </section>

            {{-- Kolom 3: Sedang Dikerjakan (Selesai / Lepas) --}}
            <section class="rounded bg-white p-4 shadow">
                <h2 class="mb-3 text-lg font-semibold">
                    Sedang dikerjakan ({{ $sedangDikerjakan->count() }})
                </h2>

                @forelse ($sedangDikerjakan as $kerja)
                    <article class="mb-3 rounded border p-3">
                        <header class="flex items-center justify-between">
                            <strong>{{ $kerja->pesanan?->kode }}</strong>
                            <span class="rounded bg-blue-100 px-2 py-0.5 text-xs font-medium text-blue-900">
                                {{ $kerja->barista?->nama }}
                            </span>
                        </header>

                        <p class="mt-1 text-xs text-stone-500">
                            Mulai {{ $kerja->waktu_mulai?->format('H:i:s') }}
                            @if ($kerja->pesanan?->nomor_meja)
                                &middot; Meja {{ $kerja->pesanan->nomor_meja }}
                            @endif
                        </p>

                        @if ($kerja->remake_dari_id)
                            <p class="mt-1 rounded bg-amber-100 px-2 py-1 text-xs font-medium text-amber-900">
                                REMAKE: {{ $kerja->alasan_remake }}
                            </p>
                        @endif

                        <ul class="mt-2 text-sm">
                            @foreach ($kerja->pesanan?->detail ?? [] as $d)
                                <li>
                                    <strong>{{ $d->jumlah }} &times;</strong> {{ $d->menu?->nama }}
                                    @if ($d->catatan)
                                        <span class="text-xs text-stone-500">({{ $d->catatan }})</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>

                        {{-- Tombol Selesai (tanpa PIN sesuai keputusan final bagian 2) --}}
                        <form method="POST" action="{{ route('antrean.selesai', $kerja) }}" class="mt-3">
                            @csrf
                            <button type="submit" class="w-full rounded bg-green-700 px-3 py-2 text-sm font-medium text-white hover:bg-green-600">
                                Selesai
                            </button>
                        </form>

                        {{-- Form Lepas dengan alasan --}}
                        <form method="POST" action="{{ route('antrean.lepas', $kerja) }}" class="mt-2 flex gap-2">
                            @csrf
                            <input name="alasan" type="text" required minlength="5" maxlength="500"
                                   placeholder="Alasan lepas (min. 5 huruf)"
                                   class="flex-1 rounded border border-stone-300 px-2 py-1 text-sm">
                            <button type="submit" class="rounded bg-amber-700 px-3 py-1 text-sm text-white hover:bg-amber-600">
                                Lepas
                            </button>
                        </form>
                    </article>
                @empty
                    <p class="text-sm text-stone-600">Belum ada pesanan yang sedang dikerjakan.</p>
                @endforelse
            </section>
        </div>
    </div>
@endsection
