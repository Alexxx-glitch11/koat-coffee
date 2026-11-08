@extends('layouts.app')

@section('judul', 'Catat Remake Pesanan')

@section('isi')
    <section class="rounded-2xl border border-stone-200 bg-white p-6 shadow-sm">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-stone-100 pb-3">
            <div>
                <h1 class="text-xl font-bold tracking-tight text-stone-900">Catat Remake Pesanan</h1>
                <p class="text-xs text-stone-500">
                    Pesanan berstatus selesai dalam {{ $batasMenit }} menit terakhir yang dapat dikembalikan ke antrean bar untuk dibuat ulang.
                </p>
            </div>
            <span class="rounded-full bg-orange-50 px-2.5 py-1 text-xs font-bold text-orange-600 border border-orange-200">
                Total: {{ $pesananSelesai->count() }}
            </span>
        </div>

        @if ($errors->any())
            <div role="alert" class="mb-4 rounded-xl border border-red-300 bg-red-50 p-3 text-sm text-red-800">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
                </ul>
            </div>
        @endif

        <div class="space-y-4">
            @forelse ($pesananSelesai as $p)
                @php
                    $pengerjaanTerakhir = $p->pengerjaan->first();
                @endphp
                <article class="rounded-xl border border-stone-200 bg-stone-50/30 p-4 transition hover:border-stone-300">
                    <header class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <strong class="font-mono text-base font-bold text-stone-900">{{ $p->kode }}</strong>
                            @if ($p->nomor_meja)
                                <span class="rounded-md bg-stone-200 px-2 py-0.5 text-xs font-bold text-stone-700">
                                    Meja {{ $p->nomor_meja }}
                                </span>
                            @endif
                        </div>
                        <span class="font-mono text-xs text-stone-500">
                            Selesai pukul {{ $pengerjaanTerakhir?->waktu_selesai?->format('H:i:s') ?? '-' }}
                        </span>
                    </header>

                    <ul class="mt-2 space-y-0.5 text-xs text-stone-700">
                        @foreach ($p->detail as $d)
                            <li>
                                <strong class="text-orange-600">{{ $d->jumlah }} &times;</strong> {{ $d->menu?->nama }}
                            </li>
                        @endforeach
                    </ul>

                    <form method="POST" action="{{ route('remake.catat', $p) }}" class="mt-3 space-y-2 border-t border-stone-200 pt-3">
                        @csrf
                        <div>
                            <label for="alasan-{{ $p->id }}" class="block text-xs font-bold uppercase tracking-wider text-stone-600">
                                Alasan Remake
                            </label>
                            <textarea id="alasan-{{ $p->id }}"
                                      name="alasan"
                                      rows="2"
                                      required
                                      maxlength="500"
                                      placeholder="Tulis alasan pembuatan ulang pesanan (minimal 5 karakter)"
                                      class="mt-1 w-full rounded-lg border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900 focus:border-orange-600 focus:outline-none focus:ring-1 focus:ring-orange-600"></textarea>
                        </div>
                        <div class="flex justify-end">
                            <button type="submit"
                                    class="rounded-xl bg-orange-600 px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-orange-500 active:scale-95">
                                Catat Remake
                            </button>
                        </div>
                    </form>
                </article>
            @empty
                <p class="py-8 text-center text-sm text-stone-500">
                    Tidak ada pesanan selesai dalam {{ $batasMenit }} menit terakhir.
                </p>
            @endforelse
        </div>
    </section>
@endsection
