@extends('layouts.app')

@section('judul', __('Antrean Bar'))

@section('isi')
    {{--
        Penyegaran berkala sederhana (polling tanpa websocket). Hanya menyegarkan halaman bila
        pengguna tidak sedang mengetik PIN atau alasan lepas (agar input tidak hilang di tengah jalan).
    --}}
    <div class="space-y-5"
         x-data="{
            detik: {{ $pollingDetik }},
            sedangKetik() {
                const el = document.activeElement;
                return el && ['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName);
            }
         }"
         x-init="if (detik > 0) { setInterval(() => { if (!sedangKetik()) { window.location.reload(); } }, detik * 1000); }">

        {{-- Header Bar Atas Full-Width --}}
        <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-[#ff7900] animate-pulse"></span>
                    <h1 class="text-xl font-extrabold tracking-tight text-[#4d3023]">{{ __('Antrean Bar (Kiosk)') }}</h1>
                </div>
                <p class="mt-0.5 pl-5 text-xs text-[#85868a]">
                    {{ __('Antrean diurutkan FIFO (pesanan terlama di depan). Penyegaran otomatis tiap :detik detik.', ['detik' => $pollingDetik]) }}
                </p>
            </div>
            <a href="{{ route('antrean.index') }}"
               class="rounded-2xl border border-[#e5d8ce] bg-[#fff9f4] px-4 py-2 text-xs font-bold text-[#4d3023] hover:border-[#ff7900] hover:text-[#ff7900] transition">
                {{ __('Segarkan Sekarang') }}
            </a>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-red-300 bg-red-50 px-5 py-3.5 text-sm text-red-800">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-3 items-start">
            {{-- Kolom 1: Panel Ambil Pesanan Berikutnya (PIN Kiosk) --}}
            <section class="koat-card p-6 border border-[#f5e7dc]">
                <div class="mb-4 border-b border-[#f0e2d6] pb-3">
                    <h2 class="text-lg font-extrabold tracking-tight text-[#ff7900]">{{ __('Ambil Pesanan') }}</h2>
                    <p class="text-xs text-[#85868a]">
                        {{ __('Hanya barista yang sudah absen masuk dan tidak sedang memegang pesanan yang dapat mengambil giliran.') }}
                    </p>
                </div>

                @if ($antreanFifo->isEmpty())
                    <div class="rounded-2xl bg-[#fff9f4] border border-[#efe3da] p-6 text-center text-sm text-[#85868a]">
                        {{ __('Tidak ada antrean pesanan saat ini.') }}
                    </div>
                @elseif ($baristaSiap->isEmpty())
                    <div class="rounded-2xl bg-[#fde8d7]/60 border border-[#f5d5bb] p-4 text-xs text-[#b84b0a] leading-relaxed">
                        {{ __('Belum ada barista yang siap mengambil pesanan (pastikan sudah absen masuk dan tidak sedang mengerjakan pesanan lain).') }}
                    </div>
                @else
                    <x-kiosk-pin :karyawan="$baristaSiap" :aksi="route('antrean.klaim')" :tombol="__('Ambil Pesanan Terdepan')" />
                @endif
            </section>

            {{-- Kolom 2: Daftar Antrean Menunggu (FIFO) --}}
            <section class="koat-card p-6 border border-[#f5e7dc]">
                <div class="mb-4 flex items-center justify-between border-b border-[#f0e2d6] pb-3">
                    <h2 class="text-lg font-extrabold tracking-tight text-[#4d3023]">
                        {{ __('Antrean Menunggu') }}
                    </h2>
                    <span class="rounded-full bg-[#fde8d7] text-[#b84b0a] px-3 py-0.5 text-xs font-mono font-extrabold">
                        {{ $antreanFifo->count() }}
                    </span>
                </div>

                <div class="space-y-3">
                    @forelse ($antreanFifo as $idx => $p)
                        @php
                            $batchBerikut = (int) ($batchBerikutPerPesanan[$p->id] ?? 1);
                            $jumlahItemBatchBerikut = ($p->total_batch ?? 1) > 1 && $p->remake_at === null
                                ? $p->jumlahItemUntukBatch($batchBerikut)
                                : null;
                            $rincianBatchBerikut = $p->rincianItemUntukBatch($batchBerikut, $p->remake_at !== null);
                        @endphp
                        <article class="rounded-2xl border p-4 transition {{ $idx === 0 ? 'border-[#ff7900] bg-[#fff9f4] shadow-sm' : 'border-[#efe3da] bg-white' }}">
                            <header class="flex items-center justify-between gap-2 flex-wrap">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-mono font-extrabold {{ $idx === 0 ? 'bg-[#ff7900] text-white' : 'bg-[#fde8d7] text-[#b84b0a]' }}">
                                        #{{ $idx + 1 }}
                                    </span>
                                    <strong class="font-mono text-sm font-extrabold text-[#4d3023]">{{ $p->kode }}</strong>
                                    @if (($p->total_batch ?? 1) > 1 && isset($batchBerikutPerPesanan[$p->id]) && $p->remake_at === null)
                                        <span class="rounded-full bg-[#4d3023] px-2 py-0.5 text-[10px] font-bold text-white">
                                            Batch {{ $batchBerikut }}/{{ $p->total_batch }}@if ($jumlahItemBatchBerikut) &middot; {{ $jumlahItemBatchBerikut }} item @endif
                                        </span>
                                    @endif
                                </div>
                                <span class="font-mono text-xs text-[#85868a]">
                                    {{ $p->dikonfirmasi_at?->format('H:i:s') }}
                                </span>
                            </header>

                            @if ($p->nomor_meja)
                                <p class="mt-1.5 text-xs font-bold text-[#4d3023]">{{ __('Meja') }} {{ $p->nomor_meja }}</p>
                            @endif

                            @if ($p->remake_at)
                                <p class="mt-2 rounded-xl bg-amber-100 border border-amber-300 p-2.5 text-xs font-bold text-amber-900">
                                    REMAKE: {{ $p->remake_alasan }}
                                </p>
                            @endif

                            <ul class="mt-2.5 divide-y divide-[#f0e2d6] text-xs text-[#4d3023]">
                                @foreach ($rincianBatchBerikut as $item)
                                    <li class="py-1.5">
                                        <strong class="text-[#ff7900]">{{ $item['jumlah'] }} &times;</strong> {{ $item['nama'] }}
                                        @if ($item['catatan'])
                                            <span class="text-[#85868a] italic">({{ $item['catatan'] }})</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </article>
                    @empty
                        <p class="text-center text-sm text-[#85868a] py-8">{{ __('Antrean kosong.') }}</p>
                    @endforelse
                </div>
            </section>

            {{-- Kolom 3: Sedang Dikerjakan --}}
            <section class="koat-card p-6 border border-[#f5e7dc]">
                <div class="mb-4 flex items-center justify-between border-b border-[#f0e2d6] pb-3">
                    <h2 class="text-lg font-extrabold tracking-tight text-[#4d3023]">{{ __('Sedang Dikerjakan') }}</h2>
                    <span class="rounded-full bg-emerald-100 text-emerald-800 px-3 py-0.5 text-xs font-mono font-extrabold">
                        {{ $sedangDikerjakan->count() }}
                    </span>
                </div>

                <div class="space-y-3">
                    @forelse ($sedangDikerjakan as $p)
                        <article class="rounded-2xl border border-emerald-200 bg-emerald-50/40 p-4">
                            <header class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <strong class="font-mono text-sm font-extrabold text-[#4d3023]">{{ $p->pesanan?->kode }}</strong>
                                    @if (($p->pesanan?->total_batch ?? 1) > 1)
                                        <span class="rounded-full bg-[#4d3023] px-2 py-0.5 text-[10px] font-bold text-white">
                                            Batch {{ $p->batch_ke }}/{{ $p->pesanan->total_batch }}
                                            @if ($p->jumlah_item_batch) &middot; {{ $p->jumlah_item_batch }} item @endif
                                        </span>
                                    @endif
                                </div>
                                <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-800">{{ __('Proses') }}</span>
                            </header>

                            <p class="mt-1 text-xs text-[#85868a]">
                                {{ __('Barista:') }} <strong class="text-[#4d3023]">{{ $p->barista?->nama }}</strong> &middot; {{ __('Mulai') }} {{ $p->waktu_mulai?->format('H:i:s') }}
                            </p>

                            @if ($p->pesanan?->nomor_meja)
                                <p class="text-xs font-bold text-[#4d3023]">{{ __('Meja') }} {{ $p->pesanan->nomor_meja }}</p>
                            @endif

                            @php
                                $rincianSedangDikerjakan = $p->pesanan
                                    ? $p->pesanan->rincianItemUntukBatch((int) ($p->batch_ke ?? 1), $p->remake_dari_id !== null)
                                    : [];
                            @endphp
                            <ul class="mt-2 text-xs text-[#4d3023]">
                                @foreach ($rincianSedangDikerjakan as $item)
                                    <li>
                                        <strong class="text-emerald-700">{{ $item['jumlah'] }} &times;</strong> {{ $item['nama'] }}
                                        @if ($item['catatan'])
                                            <span class="text-[#85868a] italic">({{ $item['catatan'] }})</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>

                            @php
                                $daftarBaristaPengerjaan = collect([$p->barista])->filter()->merge($baristaSiap)->unique('id')->values();
                                $penyeliaLogin = auth()->check() && auth()->user()->punyaPeran('manajer', 'admin');
                            @endphp

                            <div x-data="{ modePin: null }" class="mt-3 space-y-2.5">
                                <div class="flex gap-2">
                                    <button type="button"
                                            x-on:click="modePin = (modePin === 'selesai' ? null : 'selesai')"
                                            class="flex-1 rounded-2xl bg-emerald-600 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-500 cursor-pointer">
                                        {{ __('Selesai Pengerjaan') }} &check;
                                    </button>
                                    <button type="button"
                                            x-on:click="modePin = (modePin === 'lepas' ? null : 'lepas')"
                                            class="rounded-2xl bg-[#ff7900] px-3.5 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-[#e56d00] cursor-pointer">
                                        {{ __('Lepas') }}
                                    </button>
                                </div>

                                {{-- Panel Selesai dengan komponen PIN Kiosk yang sama dengan Klaim (F-39) --}}
                                <div x-show="modePin === 'selesai'" x-cloak class="rounded-2xl border border-emerald-200 bg-white p-3.5">
                                    <x-kiosk-pin :karyawan="$daftarBaristaPengerjaan"
                                                 :terpilihId="$p->barista_id"
                                                 :aksi="route('antrean.selesai', $p)"
                                                 :tombol="__('Konfirmasi Selesai')" />
                                </div>

                                {{-- Panel Lepas dengan komponen PIN Kiosk yang sama dengan Klaim (F-31) --}}
                                <div x-show="modePin === 'lepas'" x-cloak class="rounded-2xl border border-[#f5d5bb] bg-white p-3.5 space-y-3">
                                    <x-kiosk-pin :karyawan="$daftarBaristaPengerjaan"
                                                 :terpilihId="$p->barista_id"
                                                 :aksi="route('antrean.lepas', $p)"
                                                 :tombol="__('Konfirmasi Lepas')">
                                        <label class="block text-xs font-bold uppercase tracking-wider text-[#85868a] mb-1">{{ __('Alasan Lepas') }}</label>
                                        <input name="alasan" type="text" required minlength="5" maxlength="500"
                                               placeholder="{{ __('Alasan lepas (min. 5 huruf)') }}"
                                               class="w-full rounded-2xl border border-[#e5d8ce] bg-[#fff9f4] px-3.5 py-2 text-xs text-[#4d3023] focus:border-[#ff820c] focus:bg-white focus:outline-none">
                                    </x-kiosk-pin>

                                    @if ($penyeliaLogin)
                                        <form method="POST" action="{{ route('antrean.lepas', $p) }}" class="border-t border-[#f0e2d6] pt-2.5 flex gap-1.5">
                                            @csrf
                                            <input name="alasan" type="text" required minlength="5" maxlength="500"
                                                   placeholder="{{ __('Alasan lepas penyelia (min. 5 huruf)') }}"
                                                   class="flex-1 rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1.5 text-xs text-[#4d3023]">
                                            <button type="submit" class="rounded-xl bg-[#4d3023] px-3 py-1.5 text-xs font-bold text-white hover:bg-[#3b2319] transition cursor-pointer">
                                                {{ __('Lepas (Penyelia)') }}
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @empty
                        <p class="text-center text-sm text-[#85868a] py-8">{{ __('Belum ada pesanan yang sedang diproses.') }}</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
@endsection
