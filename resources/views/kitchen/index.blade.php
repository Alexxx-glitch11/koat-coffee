@extends('layouts.app')

@section('judul', __('Antrean Dapur (Kitchen)'))

@section('isi')
    <div class="space-y-5"
         x-data="{ detik: {{ $pollingDetik }} }"
         x-init="if (detik > 0) { setInterval(() => window.location.reload(), detik * 1000); }">

        <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-[#ff7900] animate-pulse"></span>
                    <h1 class="text-xl font-extrabold tracking-tight text-[#4d3023]">{{ __('Antrean Dapur (Kitchen)') }}</h1>
                </div>
                <p class="mt-0.5 pl-5 text-xs text-[#85868a]">
                    {{ __('Menampilkan pesanan aktif yang memiliki item makanan. Penyegaran otomatis tiap :detik detik.', ['detik' => $pollingDetik]) }}
                </p>
            </div>
            <a href="{{ route('kitchen.index') }}"
               class="rounded-2xl border border-[#e5d8ce] bg-[#fff9f4] px-4 py-2 text-xs font-bold text-[#4d3023] hover:border-[#ff7900] transition">
                {{ __('Segarkan Sekarang') }}
            </a>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($pesananKitchen as $p)
                @php
                    $itemsKitchen = $p->detail->filter(fn ($d) => ($d->menu?->stasiun ?? 'bar') === 'kitchen');
                @endphp
                <article class="koat-card p-5 border border-[#f5e7dc] space-y-2.5">
                    <header class="flex items-center justify-between border-b border-[#f0e2d6] pb-2">
                        <div>
                            <strong class="font-mono text-base font-extrabold text-[#4d3023]">{{ $p->kode }}</strong>
                            @if ($p->nama_pembeli)
                                <span class="ml-1 text-xs font-bold text-[#ff7900]">&middot; {{ $p->nama_pembeli }}</span>
                            @endif
                        </div>
                        <span class="font-mono text-xs text-[#85868a]">{{ $p->created_at?->format('H:i') }}</span>
                    </header>

                    @if ($p->nomor_meja)
                        <p class="text-xs font-bold text-[#4d3023]">{{ __('Meja') }} {{ $p->nomor_meja }}</p>
                    @endif

                    <ul class="space-y-1.5 text-sm text-[#4d3023]">
                        @foreach ($itemsKitchen as $d)
                            <li>
                                <strong class="text-[#ff7900]">{{ $d->jumlah }} &times;</strong> {{ $d->menu?->nama }}
                                @if ($d->catatan)
                                    <span class="block pl-5 text-xs italic text-[#85868a]">* {{ $d->catatan }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </article>
            @empty
                <div class="sm:col-span-2 lg:col-span-3 koat-card p-10 text-center text-sm text-[#85868a]">
                    {{ __('Tidak ada pesanan makanan yang sedang menunggu di dapur.') }}
                </div>
            @endforelse
        </div>
    </div>
@endsection
