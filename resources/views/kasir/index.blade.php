@extends('layouts.app')

@section('judul', __('Kasir POS'))

@section('isi')
    @php
        $hargaMenu = $menuPerKategori->flatten()->mapWithKeys(fn ($m) => [$m->id => (float) $m->harga]);
        $jumlahAwal = $menuPerKategori->flatten()->mapWithKeys(fn ($m) => [$m->id => (int) old("items.{$m->id}.jumlah", 0)]);
        $teksPerKategori = $menuPerKategori->map(fn ($daftar, $kategori) => $daftar->map(
            fn ($m) => strtolower($m->nama.' '.$kategori.' '.($m->stasiun ?? 'bar'))
        )->values()->all());
        $semuaTeksMenu = $teksPerKategori->flatten()->values()->all();
    @endphp

    <div class="space-y-5 min-w-0" x-data="{ bukaGantiOperator: false }">
        {{-- Header Bar Atas Full-Width + Pengalih Operator Kasir --}}
        <div class="koat-card px-4 sm:px-6 py-4 border border-[#f5e7dc] space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2.5">
                        <span class="inline-block w-2.5 h-2.5 shrink-0 rounded-full bg-[#ff7900]"></span>
                        <h1 class="text-lg sm:text-xl font-extrabold tracking-tight text-[#4d3023]">{{ __('Pesanan Baru') }}</h1>
                    </div>
                    <p class="mt-0.5 pl-5 text-xs text-[#85868a]">{{ __('Pilih menu untuk dimasukkan ke antrean bar.') }}</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-2 rounded-full bg-[#fff9f4] px-3.5 py-1.5 text-xs font-bold text-[#4d3023] border border-[#f0e2d6]">
                        <span class="w-2 h-2 shrink-0 rounded-full bg-emerald-500"></span>
                        <span>{{ __('Operator:') }} {{ $operatorAktif->nama }}</span>
                        @if ($operatorAktif->jabatan?->kode === \App\Models\Jabatan::KODE_BARISTA)
                            <span class="rounded-full bg-[#fde8d7] px-2 py-0.5 text-[10px] font-extrabold uppercase text-[#b84b0a]">{{ __('Rolling') }}</span>
                        @endif
                    </span>

                    <button type="button"
                            @click="bukaGantiOperator = !bukaGantiOperator"
                            class="inline-flex items-center gap-1.5 rounded-full border border-[#ff820c]/40 bg-white px-3.5 py-1.5 text-xs font-bold text-[#b84b0a] hover:bg-[#fff9f4] hover:border-[#ff7900] transition cursor-pointer">
                        <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                        </svg>
                        <span>{{ __('Ganti Operator') }}</span>
                    </button>
                </div>
            </div>

            {{-- Panel Ganti Cepat Operator Kasir dengan PIN (untuk Kasir <-> Barista Rolling) --}}
            <div x-show="bukaGantiOperator" x-cloak class="border-t border-[#f0e2d6] pt-4">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-extrabold text-[#4d3023]">{{ __('Ganti Operator Kasir (PIN)') }}</h2>
                        <p class="text-xs text-[#85868a]">{{ __('Gunakan saat kasir dan barista bertukar posisi sementara tanpa keluar akun.') }}</p>
                    </div>
                    <button type="button" @click="bukaGantiOperator = false" class="text-xs font-bold text-[#85868a] hover:text-[#4d3023] cursor-pointer">
                        {{ __('Tutup') }} &times;
                    </button>
                </div>

                <div class="max-w-md">
                    <x-kiosk-pin :karyawan="$daftarOperator"
                                 :terpilihId="$operatorAktif->id"
                                 :aksi="route('kasir.operator.ganti')"
                                 :tombol="__('Aktifkan Operator Kasir')" />
                </div>
            </div>
        </div>

        {{-- Peringatan bila operator kasir aktif saat ini sedang memegang batch di antrean Bar --}}
        @if ($operatorSedangDiBar)
            <div role="status" class="koat-card px-4 sm:px-6 py-3.5 border border-amber-300 bg-amber-50 flex flex-wrap items-center justify-between gap-3">
                <div class="text-xs sm:text-sm font-bold text-amber-900">
                    {{ __(':nama saat ini masih mengerjakan batch di Antrean Bar. Jika staf lain yang melayani kasir, silakan klik Ganti Operator.', ['nama' => $operatorAktif->nama]) }}
                </div>
                <button type="button"
                        @click="bukaGantiOperator = true"
                        class="rounded-xl bg-amber-600 px-3.5 py-1.5 text-xs font-bold text-white hover:bg-amber-500 transition shrink-0 cursor-pointer">
                    {{ __('Ganti Operator') }}
                </button>
            </div>
        @endif

        @if (session('pesanan_terakhir_id'))
            <div class="koat-card px-4 sm:px-6 py-3.5 border border-[#ff820c]/40 bg-[#fff9f4] flex flex-wrap items-center justify-between gap-3">
                <span class="text-xs sm:text-sm font-bold text-[#4d3023]">
                    {{ __('Pesanan terbaru siap dicetak untuk pembeli atau dapur.') }}
                </span>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('kasir.struk', session('pesanan_terakhir_id')) }}"
                       class="rounded-xl bg-[#ff7900] px-4 py-1.5 text-xs font-bold text-white hover:bg-[#e56d00] transition">
                        {{ __('Cetak Struk') }}
                    </a>
                    <a href="{{ route('kasir.struk', ['pesanan' => session('pesanan_terakhir_id'), 'bagian' => 'dapur']) }}"
                       class="rounded-xl border border-[#e5d8ce] bg-white px-4 py-1.5 text-xs font-bold text-[#4d3023] hover:border-[#ff7900] transition">
                        {{ __('Tiket Dapur') }}
                    </a>
                </div>
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-12 items-start min-w-0">
            {{-- Kolom Kiri (8/12): Katalog Menu. Total di layar hanya perkiraan; server menghitung ulang dari tabel menu. --}}
            <section class="lg:col-span-8 min-w-0 w-full koat-card p-4 sm:p-6 border border-[#f5e7dc]"
                     x-data="{
                         cari: '',
                         harga: @js($hargaMenu),
                         jumlah: @js($jumlahAwal),
                         semuaTeks: @js($semuaTeksMenu),
                         ubah(id, delta) {
                             const sekarang = parseInt(this.jumlah[id]) || 0;
                             this.jumlah[id] = Math.min(99, Math.max(0, sekarang + delta));
                         },
                         cocok(teks) {
                             const q = this.cari.trim().toLowerCase();
                             return q === '' || teks.includes(q);
                         },
                         adaDiKategori(daftarTeks) {
                             return daftarTeks.some((t) => this.cocok(t));
                         },
                         adaHasil() {
                             return this.semuaTeks.some((t) => this.cocok(t));
                         },
                         total() {
                             return Object.entries(this.jumlah).reduce((t, [id, n]) => t + (this.harga[id] || 0) * (parseInt(n) || 0), 0);
                         }
                     }">
                <div class="mb-4 border-b border-[#f0e2d6] pb-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-lg font-extrabold tracking-tight text-[#4d3023]">{{ __('Katalog Menu') }}</h2>
                        <p class="text-xs text-[#85868a]">{{ __('Pilih jumlah untuk setiap menu') }}</p>
                    </div>

                    {{-- Kolom Pencarian Menu + Tombol Search & Reset --}}
                    <div class="flex items-center gap-1.5 rounded-2xl border border-[#e5d8ce] bg-[#fff9f4] px-3 py-1.5 focus-within:border-[#ff820c] focus-within:bg-white transition w-full sm:w-72 min-w-0">
                        <button type="button"
                                @click="$refs.inputCari.focus()"
                                aria-label="{{ __('Cari menu') }}"
                                class="flex items-center justify-center text-[#ff7900] hover:text-[#e56d00] shrink-0 cursor-pointer">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                        </button>
                        <input x-ref="inputCari"
                               type="search"
                               x-model="cari"
                               placeholder="{{ __('Cari menu atau kategori...') }}"
                               aria-label="{{ __('Cari menu atau kategori') }}"
                               class="w-full min-w-0 border-0 bg-transparent p-0 text-xs sm:text-sm font-medium text-[#4d3023] placeholder-[#85868a] focus:outline-none focus:ring-0">
                        <button type="button"
                                x-show="cari.trim() !== ''"
                                x-cloak
                                @click="cari = ''; $refs.inputCari.focus()"
                                aria-label="{{ __('Hapus pencarian') }}"
                                class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-xs font-extrabold text-[#b84b0a] hover:bg-[#ff7900] hover:text-white transition cursor-pointer">
                            &times;
                        </button>
                    </div>
                </div>

                @if ($errors->any())
                    <div role="alert" class="mb-4 rounded-2xl border border-red-300 bg-red-50 p-3.5 text-sm text-red-800">
                        <ul class="list-inside list-disc">
                            @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('kasir.simpan') }}" class="space-y-5 min-w-0">
                    @csrf

                    @forelse ($menuPerKategori as $kategori => $daftar)
                        @php $daftarTeksKategori = $teksPerKategori->get($kategori, []); @endphp
                        <div class="min-w-0" x-show="adaDiKategori(@js($daftarTeksKategori))">
                            <h3 class="mb-2 text-[11px] font-extrabold uppercase tracking-wider text-[#ff7900]">{{ $kategori }}</h3>
                            <div class="grid gap-2.5 sm:grid-cols-2 min-w-0">
                                @foreach ($daftar as $m)
                                    @php $teksMenu = strtolower($m->nama.' '.$kategori.' '.($m->stasiun ?? 'bar')); @endphp
                                    <div x-show="cocok(@js($teksMenu))"
                                         :class="cari.trim() === '' && {{ $loop->last && $loop->count % 2 === 1 ? 'true' : 'false' }} ? 'sm:col-span-2' : ''"
                                         class="min-w-0 rounded-2xl border border-[#efe3da] bg-white px-3 py-2.5 sm:px-4 sm:py-3 transition hover:border-[#ff820c]/50">
                                        <div class="flex items-center justify-between gap-2 sm:gap-3 min-w-0">
                                            <label for="menu-{{ $m->id }}" class="min-w-0 flex-1 cursor-pointer">
                                                <span class="flex flex-wrap items-center gap-1.5 text-sm font-bold text-[#4d3023] leading-snug">
                                                    <span class="break-words">{{ $m->nama }}</span>
                                                    @if (($m->stasiun ?? 'bar') === 'kitchen')
                                                        <span class="shrink-0 rounded-full bg-[#fde8d7] px-2 py-0.5 text-[10px] font-extrabold uppercase text-[#b84b0a]">Kitchen</span>
                                                    @endif
                                                </span>
                                                <span class="block text-xs font-medium text-[#85868a]">Rp {{ number_format((float) $m->harga, 0, ',', '.') }}</span>
                                            </label>

                                            <input type="hidden" name="items[{{ $m->id }}][menu_id]" value="{{ $m->id }}">

                                            <div class="inline-flex items-center rounded-xl border border-[#e8dcd3] bg-[#fff9f4] px-0.5 sm:px-1 py-0.5 shrink-0">
                                                <button type="button"
                                                        @click="ubah({{ $m->id }}, -1)"
                                                        aria-label="{{ __('Kurangi :nama', ['nama' => $m->nama]) }}"
                                                        class="flex h-7 w-7 items-center justify-center rounded-lg text-sm font-bold text-[#85868a] hover:bg-[#fde8d7] hover:text-[#4d3023] transition cursor-pointer">
                                                    &minus;
                                                </button>
                                                <input id="menu-{{ $m->id }}"
                                                       type="number"
                                                       min="0"
                                                       max="99"
                                                       inputmode="numeric"
                                                       name="items[{{ $m->id }}][jumlah]"
                                                       x-model.number="jumlah[{{ $m->id }}]"
                                                       class="w-8 sm:w-10 border-0 bg-transparent p-0 text-center font-mono text-sm font-bold text-[#4d3023] focus:outline-none focus:ring-0 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                                                <button type="button"
                                                        @click="ubah({{ $m->id }}, 1)"
                                                        aria-label="{{ __('Tambah :nama', ['nama' => $m->nama]) }}"
                                                        class="flex h-7 w-7 items-center justify-center rounded-lg text-sm font-bold text-[#ff7900] hover:bg-[#fde8d7] transition cursor-pointer">
                                                    +
                                                </button>
                                            </div>
                                        </div>

                                        <div x-show="(parseInt(jumlah[{{ $m->id }}]) || 0) > 0" x-cloak class="mt-2 pt-2 border-t border-[#f0e2d6]">
                                            <input type="text"
                                                   name="items[{{ $m->id }}][catatan]"
                                                   value="{{ old("items.{$m->id}.catatan") }}"
                                                   maxlength="500"
                                                   placeholder="{{ __('Catatan (Level 1-3, Less Sugar, Less Ice...)') }}"
                                                   class="w-full rounded-xl border border-[#e5d8ce] bg-[#fff9f4] px-3 py-1.5 text-xs text-[#4d3023] placeholder-[#85868a] focus:border-[#ff820c] focus:bg-white focus:outline-none">
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-[#85868a]">{{ __('Belum ada menu yang tersedia.') }}</p>
                    @endforelse

                    @if ($menuPerKategori->isNotEmpty())
                        <div x-show="!adaHasil()" x-cloak class="rounded-2xl border border-[#efe3da] bg-[#fff9f4] p-6 text-center space-y-2">
                            <p class="text-sm font-bold text-[#4d3023]">{{ __('Tidak ada menu yang cocok dengan pencarian.') }}</p>
                            <button type="button"
                                    @click="cari = ''; $refs.inputCari.focus()"
                                    class="rounded-xl bg-[#ff7900] px-4 py-1.5 text-xs font-bold text-white hover:bg-[#e56d00] transition cursor-pointer">
                                {{ __('Reset Pencarian') }}
                            </button>
                        </div>
                    @endif

                    {{-- Baris Nama Pembeli, Nomor Meja & Perkiraan Total --}}
                    <div class="grid gap-3 sm:grid-cols-12 items-end pt-2 border-t border-[#f0e2d6]">
                        <div class="sm:col-span-4">
                            <label for="nama_pembeli" class="block text-[11px] font-extrabold uppercase tracking-wider text-[#85868a] mb-1.5">
                                {{ __('Nama Pembeli (Opsional)') }}
                            </label>
                            <input id="nama_pembeli"
                                   name="nama_pembeli"
                                   type="text"
                                   maxlength="100"
                                   value="{{ old('nama_pembeli') }}"
                                   placeholder="{{ __('Contoh: Budi') }}"
                                   class="w-full rounded-2xl border border-[#e5d8ce] bg-[#f7f3f0] px-4 py-2.5 text-sm font-medium text-[#4d3023] placeholder-[#85868a] focus:border-[#ff820c] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#ff820c]/20">
                        </div>

                        <div class="sm:col-span-3">
                            <label for="nomor_meja" class="block text-[11px] font-extrabold uppercase tracking-wider text-[#85868a] mb-1.5">
                                {{ __('Nomor Meja (Opsional)') }}
                            </label>
                            <input id="nomor_meja"
                                   name="nomor_meja"
                                   type="number"
                                   min="1"
                                   inputmode="numeric"
                                   value="{{ old('nomor_meja') }}"
                                   placeholder="{{ __('Contoh: 05') }}"
                                   class="w-full rounded-2xl border border-[#e5d8ce] bg-[#f7f3f0] px-4 py-2.5 text-sm font-medium text-[#4d3023] placeholder-[#85868a] focus:border-[#ff820c] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#ff820c]/20">
                        </div>

                        <div class="sm:col-span-5 rounded-2xl bg-[#fde8d7]/70 px-5 py-2.5">
                            <span class="block text-[10px] font-extrabold uppercase tracking-wider text-[#85868a]">{{ __('Perkiraan Total') }}</span>
                            <strong class="text-xl sm:text-2xl font-extrabold font-mono text-[#4d3023]" x-text="'Rp ' + total().toLocaleString('id-ID')">Rp 0</strong>
                        </div>
                    </div>

                    {{-- Tombol Simpan Pesanan Full-Width --}}
                    <button type="submit"
                            class="flex w-full items-center justify-center gap-2 rounded-2xl bg-[#ff7900] py-3.5 text-base font-bold text-white shadow-[0_6px_16px_rgba(255,121,0,0.28)] transition hover:bg-[#e56d00] active:scale-[0.99] cursor-pointer">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
                        </svg>
                        <span>{{ __('Simpan Pesanan') }} &rarr;</span>
                    </button>
                </form>
            </section>

            {{-- Kolom Kanan (4/12): Daftar Pesanan Hari Ini --}}
            <section class="lg:col-span-4 min-w-0 w-full koat-card p-4 sm:p-6 border border-[#f5e7dc]">
                <div class="mb-4 flex items-center justify-between gap-2 border-b border-[#f0e2d6] pb-3">
                    <h2 class="text-lg font-extrabold tracking-tight text-[#4d3023]">{{ __('Pesanan Hari Ini') }}</h2>
                    <span class="rounded-full bg-emerald-100 px-3 py-0.5 text-xs font-mono font-bold text-emerald-800 shrink-0">
                        {{ __('Total:') }} {{ $pesananHariIni->count() }}
                    </span>
                </div>

                <div class="space-y-3 min-w-0">
                    @forelse ($pesananHariIni as $p)
                        <article class="min-w-0 rounded-2xl border border-[#efe3da] bg-[#fff9f4]/60 p-4 transition hover:border-[#ff820c]/40">
                            <header class="flex items-center justify-between gap-2 flex-wrap">
                                <strong class="font-mono text-base font-bold text-[#4d3023]">{{ $p->kode }}</strong>
                                @php
                                    $badgeColor = match($p->status) {
                                        \App\Models\Pesanan::STATUS_SELESAI => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                        \App\Models\Pesanan::STATUS_VOID => 'bg-red-100 text-red-800 border-red-200',
                                        \App\Models\Pesanan::STATUS_DIPROSES => 'bg-orange-100 text-orange-800 border-orange-200',
                                        default => 'bg-stone-200 text-stone-800 border-stone-300'
                                    };
                                @endphp
                                <span class="rounded-full border px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider {{ $badgeColor }}">
                                    {{ __(str_replace('_', ' ', $p->status)) }}
                                </span>
                            </header>
                            <p class="mt-1 text-xs text-[#85868a] font-mono break-words">
                                {{ $p->created_at->format('H:i') }}
                                @if ($p->kasir?->nama) &middot; {{ __('Kasir:') }} <span class="font-bold text-[#4d3023]">{{ $p->kasir->nama }}</span> @endif
                                @if ($p->nama_pembeli) &middot; <span class="font-bold text-[#4d3023]">{{ $p->nama_pembeli }}</span> @endif
                                @if ($p->nomor_meja) &middot; <span class="font-bold text-[#4d3023]">{{ __('Meja') }} {{ $p->nomor_meja }}</span> @endif
                                &middot; <span class="font-bold text-[#4d3023]">Rp {{ number_format((float) $p->total, 0, ',', '.') }}</span>
                            </p>
                            <ul class="mt-2 space-y-0.5 text-xs text-[#4d3023]">
                                @foreach ($p->detail as $d)
                                    <li>
                                        <strong class="text-[#ff7900]">{{ $d->jumlah }} &times;</strong> {{ $d->menu?->nama }}
                                        @if ($d->catatan)
                                            <span class="text-[#85868a] italic">({{ $d->catatan }})</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <a href="{{ route('kasir.struk', $p) }}"
                                   class="rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1 text-[11px] font-bold text-[#4d3023] hover:border-[#ff7900] hover:text-[#ff7900] transition">
                                    {{ __('Cetak Struk') }}
                                </a>
                            </div>

                            @if ($p->status === \App\Models\Pesanan::STATUS_VOID)
                                <p class="mt-2 text-xs font-medium text-red-700 bg-red-50 p-2 rounded-xl border border-red-200">
                                    {{ __('Dibatalkan:') }} {{ $p->void_alasan }}
                                </p>
                            @elseif (in_array($p->status, [\App\Models\Pesanan::STATUS_MENUNGGU_KONFIRMASI, \App\Models\Pesanan::STATUS_ANTRE, \App\Models\Pesanan::STATUS_DIPROSES], true))
                                <form method="POST" action="{{ route('kasir.void', $p) }}" class="mt-3 flex flex-wrap sm:flex-nowrap gap-2 border-t border-[#efe3da] pt-2.5">
                                    @csrf
                                    <input name="alasan" type="text" required minlength="5" maxlength="500" placeholder="{{ __('Alasan void (min. 5 huruf)') }}"
                                           class="flex-1 min-w-0 rounded-xl border border-[#e5d8ce] bg-white px-3 py-1.5 text-xs focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                                    <button type="submit" class="rounded-xl bg-red-700 px-3.5 py-1.5 text-xs font-bold text-white hover:bg-red-600 transition shrink-0 cursor-pointer"
                                            onclick="return confirm(@js(__('Batalkan pesanan ini?')))">{{ __('Void') }}</button>
                                </form>
                            @endif
                        </article>
                    @empty
                        <div class="flex flex-col items-center justify-center py-12 text-center">
                            <span class="flex h-14 w-14 items-center justify-center rounded-full bg-[#fde8d7]/70 text-[#ff7900]">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                            </span>
                            <p class="mt-3 text-sm font-bold text-[#4d3023]">{{ __('Belum ada pesanan hari ini') }}</p>
                            <p class="mt-1 text-xs text-[#85868a]">{{ __('Pesanan yang sudah disimpan akan muncul di sini.') }}</p>
                        </div>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
@endsection
