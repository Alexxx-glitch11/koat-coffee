@extends('layouts.app')

@section('judul', __('Catat Remake Pesanan'))

@section('isi')
    <div class="space-y-5">
        {{-- Header Bar Atas Full-Width --}}
        <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-[#ff7900]"></span>
                    <h1 class="text-xl font-extrabold tracking-tight text-[#4d3023]">{{ __('Catat Remake Pesanan') }}</h1>
                </div>
                <p class="mt-0.5 pl-5 text-xs text-[#85868a]">
                    {{ __('Pesanan berstatus selesai dalam :menit menit terakhir yang dapat dikembalikan ke antrean bar untuk dibuat ulang.', ['menit' => $batasMenit]) }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-[#fff9f4] border border-[#f0e2d6] px-3.5 py-1.5 text-xs font-bold text-[#4d3023]">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    {{ __('Operator:') }} {{ $operatorAktif->nama }}
                </span>
                <span class="rounded-full bg-[#fde8d7] px-4 py-1.5 text-xs font-extrabold text-[#b84b0a]">
                    {{ __('Total:') }} {{ $pesananSelesai->count() }}
                </span>
            </div>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-red-300 bg-red-50 px-5 py-3.5 text-sm text-red-800">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
                </ul>
            </div>
        @endif

        <section class="koat-card p-6 border border-[#f5e7dc]">
            <div class="space-y-4">
                @forelse ($pesananSelesai as $p)
                    @php
                        $pengerjaanTerakhir = $p->pengerjaan->first();
                    @endphp
                    <article class="rounded-2xl border border-[#efe3da] bg-[#fff9f4]/70 p-4 transition hover:border-[#ff820c]/40">
                        <header class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <strong class="font-mono text-base font-extrabold text-[#4d3023]">{{ $p->kode }}</strong>
                                @if ($p->nomor_meja)
                                    <span class="rounded-full bg-[#fde8d7] px-2.5 py-0.5 text-xs font-bold text-[#b84b0a]">
                                        {{ __('Meja') }} {{ $p->nomor_meja }}
                                    </span>
                                @endif
                            </div>
                            <span class="font-mono text-xs text-[#85868a]">
                                {{ __('Selesai pukul') }} {{ $pengerjaanTerakhir?->waktu_selesai?->format('H:i:s') ?? '-' }}
                            </span>
                        </header>

                        <ul class="mt-2 space-y-0.5 text-xs text-[#4d3023]">
                            @foreach ($p->detail as $d)
                                <li>
                                    <strong class="text-[#ff7900]">{{ $d->jumlah }} &times;</strong> {{ $d->menu?->nama }}
                                </li>
                            @endforeach
                        </ul>

                        <form method="POST" action="{{ route('remake.catat', $p) }}" class="mt-3 space-y-2.5 border-t border-[#efe3da] pt-3">
                            @csrf
                            <div>
                                <label for="alasan-{{ $p->id }}" class="block text-xs font-extrabold uppercase tracking-wider text-[#85868a]">
                                    {{ __('Alasan Remake') }}
                                </label>
                                <textarea id="alasan-{{ $p->id }}"
                                          name="alasan"
                                          rows="2"
                                          required
                                          maxlength="500"
                                          placeholder="{{ __('Tulis alasan pembuatan ulang pesanan (minimal 5 karakter)') }}"
                                          class="mt-1.5 w-full rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2 text-xs text-[#4d3023] placeholder-[#85868a] focus:border-[#ff820c] focus:outline-none focus:ring-2 focus:ring-[#ff820c]/20"></textarea>
                            </div>
                            <div class="flex justify-end">
                                <button type="submit"
                                        class="rounded-2xl bg-[#ff7900] px-5 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-[#e56d00] active:scale-95 cursor-pointer">
                                    {{ __('Catat Remake') }}
                                </button>
                            </div>
                        </form>
                    </article>
                @empty
                    <p class="py-10 text-center text-sm text-[#85868a]">
                        {{ __('Tidak ada pesanan selesai dalam :menit menit terakhir.', ['menit' => $batasMenit]) }}
                    </p>
                @endforelse
            </div>
        </section>
    </div>
@endsection
