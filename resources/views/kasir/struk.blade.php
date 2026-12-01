@extends('layouts.app')

@section('judul', $bagian === 'dapur' ? __('Tiket Dapur (Kitchen)') : __('Struk Pembelian'))

@section('isi')
    @php
        $adalahDapur = $bagian === 'dapur';
        $detailTampil = $adalahDapur
            ? $pesanan->detail->filter(fn ($d) => ($d->menu?->stasiun ?? 'bar') === 'kitchen')
            : $pesanan->detail;
    @endphp

    <div class="mx-auto max-w-md space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 print:hidden">
            <a href="{{ route('kasir.index') }}"
               class="rounded-2xl border border-[#e5d8ce] bg-white px-4 py-2 text-xs font-bold text-[#4d3023] hover:border-[#ff7900] hover:text-[#ff7900] transition">
                &larr; {{ __('Kembali ke Kasir') }}
            </a>
            <div class="flex items-center gap-2">
                <a href="{{ route('kasir.struk', ['pesanan' => $pesanan, 'bagian' => $adalahDapur ? 'pembeli' : 'dapur']) }}"
                   class="rounded-2xl border border-[#e5d8ce] bg-[#fff9f4] px-3.5 py-2 text-xs font-bold text-[#4d3023] hover:border-[#ff7900] transition">
                    {{ $adalahDapur ? __('Lihat Struk Pembeli') : __('Tiket Dapur (Kitchen)') }}
                </a>
                <button type="button" onclick="window.print()"
                        class="rounded-2xl bg-[#ff7900] px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-[#e56d00] transition cursor-pointer">
                    {{ __('Cetak') }}
                </button>
            </div>
        </div>

        <div class="koat-card mx-auto w-full max-w-[320px] rounded-2xl border border-[#e5d8ce] bg-white p-5 font-mono text-xs text-[#2f2d2c] print:max-w-full print:rounded-none print:border-0 print:p-0 print:shadow-none">
            <div class="border-b border-dashed border-stone-400 pb-3 text-center">
                <div class="text-base font-extrabold tracking-wider">KOAT COFFEE</div>
                <div class="text-[11px] text-stone-600">Yogyakarta &middot; {{ $adalahDapur ? __('TIKET DAPUR (KITCHEN)') : __('STRUK PEMBELIAN') }}</div>
            </div>

            <div class="space-y-1 border-b border-dashed border-stone-400 py-2.5 text-[11px]">
                <div class="flex justify-between">
                    <span>{{ __('Kode') }}</span>
                    <strong>{{ $pesanan->kode }}</strong>
                </div>
                <div class="flex justify-between">
                    <span>{{ __('Waktu') }}</span>
                    <span>{{ $pesanan->created_at?->format('d/m/Y H:i') }}</span>
                </div>
                <div class="flex justify-between">
                    <span>{{ __('Kasir') }}</span>
                    <strong>{{ $pesanan->kasir?->nama ?? '-' }}</strong>
                </div>
                @if ($pesanan->nama_pembeli)
                    <div class="flex justify-between">
                        <span>{{ __('Pembeli') }}</span>
                        <strong>{{ $pesanan->nama_pembeli }}</strong>
                    </div>
                @endif
                @if ($pesanan->nomor_meja)
                    <div class="flex justify-between">
                        <span>{{ __('Meja') }}</span>
                        <strong>{{ $pesanan->nomor_meja }}</strong>
                    </div>
                @endif
            </div>

            <div class="space-y-2 border-b border-dashed border-stone-400 py-3">
                @forelse ($detailTampil as $d)
                    <div>
                        <div class="flex justify-between gap-2">
                            <span class="font-bold">{{ $d->jumlah }}x {{ $d->menu?->nama }}</span>
                            @if (! $adalahDapur)
                                <span class="shrink-0">Rp {{ number_format((float) $d->subtotal, 0, ',', '.') }}</span>
                            @endif
                        </div>
                        @if ($d->catatan)
                            <div class="pl-3 text-[10px] italic text-stone-600">* {{ $d->catatan }}</div>
                        @endif
                    </div>
                @empty
                    <p class="py-2 text-center text-[11px] text-stone-500">
                        {{ __('Tidak ada item untuk stasiun dapur pada pesanan ini.') }}
                    </p>
                @endforelse
            </div>

            @if (! $adalahDapur)
                <div class="flex items-center justify-between border-b border-dashed border-stone-400 py-2.5 text-sm font-extrabold">
                    <span>{{ __('TOTAL') }}</span>
                    <span>Rp {{ number_format((float) $pesanan->total, 0, ',', '.') }}</span>
                </div>
            @endif

            <div class="pt-3 text-center text-[10px] text-stone-500">
                <div>Sip Happens Koat Fixes</div>
                <div>{{ __('Terima kasih atas kunjungan Anda') }}</div>
            </div>
        </div>
    </div>
@endsection
