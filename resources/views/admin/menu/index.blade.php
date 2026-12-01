@extends('layouts.app')

@section('judul', __('Kelola Data Menu'))

@section('isi')
    <div class="space-y-5" x-data="{ cari: '' }">
        {{-- Header Bar Atas Full-Width --}}
        <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-[#ff7900]"></span>
                    <h1 class="text-xl font-extrabold tracking-tight text-[#4d3023]">{{ __('Kelola Menu') }}</h1>
                </div>
                <p class="mt-0.5 pl-5 text-xs text-[#85868a]">
                    {{ __('Atur katalog produk, kategori, harga (bilangan bulat Rupiah), dan ketersediaan di layar kasir.') }}
                </p>
            </div>
            <span class="rounded-full bg-[#fff9f4] border border-[#f0e2d6] px-4 py-1.5 text-xs font-bold text-[#4d3023]">
                {{ __('Total: :jumlah menu', ['jumlah' => $daftarMenu->count()]) }}
            </span>
        </div>

        {{-- 3 Kartu Ringkasan --}}
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="koat-card p-4 border border-[#f5e7dc] flex items-center gap-3.5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-[#ff7900]">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                    </svg>
                </span>
                <div>
                    <p class="text-[11px] font-bold text-[#85868a]">{{ __('Total menu') }}</p>
                    <p class="text-xl font-extrabold text-[#4d3023]">{{ $daftarMenu->count() }}</p>
                </div>
            </div>

            <div class="koat-card p-4 border border-[#f5e7dc] flex items-center gap-3.5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                </span>
                <div>
                    <p class="text-[11px] font-bold text-[#85868a]">{{ __('Tersedia') }}</p>
                    <p class="text-xl font-extrabold text-[#4d3023]">{{ $daftarMenu->where('tersedia', true)->count() }}</p>
                </div>
            </div>

            <div class="koat-card p-4 border border-[#f5e7dc] flex items-center gap-3.5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </span>
                <div>
                    <p class="text-[11px] font-bold text-[#85868a]">{{ __('Habis') }}</p>
                    <p class="text-xl font-extrabold text-[#4d3023]">{{ $daftarMenu->where('tersedia', false)->count() }}</p>
                </div>
            </div>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-red-300 bg-red-50 px-5 py-3.5 text-sm text-red-800">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-12 items-start">
            {{-- Kolom Kiri (8/12): Daftar Menu --}}
            <section class="lg:col-span-8 koat-card p-6 border border-[#f5e7dc]">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-[#f0e2d6] pb-3">
                    <div>
                        <h2 class="text-lg font-extrabold text-[#4d3023]">{{ __('Daftar Menu') }}</h2>
                        <p class="text-xs text-[#85868a]">{{ __('Kelola nama, harga, dan status menu.') }}</p>
                    </div>
                    <input type="search" x-model="cari" placeholder="{{ __('Cari nama atau kategori...') }}"
                           class="w-full sm:w-64 rounded-2xl border border-[#e5d8ce] bg-white px-4 py-1.5 text-xs sm:text-sm text-[#4d3023] placeholder-[#85868a] focus:border-[#ff820c] focus:outline-none">
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead>
                            <tr class="border-b border-[#f0e2d6] text-[11px] font-extrabold uppercase tracking-wider text-[#85868a]">
                                <th class="px-3 py-2.5">{{ __('Menu') }}</th>
                                <th class="px-3 py-2.5">{{ __('Kategori') }}</th>
                                <th class="px-3 py-2.5">{{ __('Harga') }}</th>
                                <th class="px-3 py-2.5">{{ __('Status') }}</th>
                                <th class="px-3 py-2.5">{{ __('Ubah Menu & Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#f0e2d6]">
                            @forelse ($daftarMenu as $m)
                                <tr x-show="cari === '' || '{{ strtolower($m->nama.' '.$m->kategori) }}'.includes(cari.toLowerCase())"
                                    class="hover:bg-[#fff9f4]/70 transition">
                                    <td class="px-3 py-3 font-bold text-[#4d3023]">
                                        {{ $m->nama }}
                                        <span class="ml-1 inline-block rounded-full px-2 py-0.5 text-[10px] font-extrabold uppercase {{ ($m->stasiun ?? 'bar') === 'kitchen' ? 'bg-[#fde8d7] text-[#b84b0a]' : 'bg-stone-100 text-stone-700' }}">
                                            {{ ($m->stasiun ?? 'bar') === 'kitchen' ? 'Kitchen' : 'Bar' }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-3">
                                        <span class="rounded-full bg-[#fff9f4] border border-[#e5d8ce] px-2.5 py-0.5 text-xs font-bold text-[#4d3023]">
                                            {{ $m->kategori }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-3 font-mono font-bold text-[#4d3023]">Rp {{ number_format((float) $m->harga, 0, ',', '.') }}</td>
                                    <td class="px-3 py-3">
                                        @if ($m->tersedia)
                                            <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-800">{{ __('tersedia') }}</span>
                                        @else
                                            <span class="rounded-full bg-stone-200 px-2.5 py-0.5 text-xs font-bold text-stone-700">{{ __('tidak tersedia') }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 space-y-2">
                                        <form method="POST" action="{{ route('admin.menu.ubah', $m) }}" class="flex flex-wrap items-center gap-1.5 text-xs">
                                            @csrf
                                            <input name="kategori" type="text" maxlength="255" required value="{{ $m->kategori }}"
                                                   aria-label="{{ __('Kategori :nama', ['nama' => $m->nama]) }}"
                                                   class="w-24 rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1 text-[#4d3023]">
                                            <input name="nama" type="text" maxlength="255" required value="{{ $m->nama }}"
                                                   aria-label="{{ __('Nama :nama', ['nama' => $m->nama]) }}"
                                                   class="w-36 rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1 text-[#4d3023]">
                                            <input name="harga" type="number" min="1" max="99999999" step="1" required value="{{ (int) round((float) $m->harga) }}"
                                                   aria-label="{{ __('Harga :nama', ['nama' => $m->nama]) }}"
                                                   class="w-24 rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1 font-mono text-[#4d3023]">
                                            <select name="stasiun" aria-label="{{ __('Stasiun :nama', ['nama' => $m->nama]) }}"
                                                    class="rounded-xl border border-[#e5d8ce] bg-white px-2 py-1 text-[#4d3023]">
                                                <option value="bar" @selected(($m->stasiun ?? 'bar') === 'bar')>Bar</option>
                                                <option value="kitchen" @selected(($m->stasiun ?? 'bar') === 'kitchen')>Kitchen</option>
                                            </select>
                                            <button type="submit" class="rounded-xl bg-[#4d3023] px-3 py-1 font-bold text-white hover:bg-[#3b2319] transition cursor-pointer">
                                                {{ __('Simpan') }}
                                            </button>
                                        </form>

                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <form method="POST" action="{{ route('admin.menu.tersedia', $m) }}" class="inline">
                                                @csrf
                                                <input type="hidden" name="tersedia" value="{{ $m->tersedia ? '0' : '1' }}">
                                                <button type="submit" class="rounded-xl {{ $m->tersedia ? 'bg-amber-700 hover:bg-amber-600' : 'bg-emerald-700 hover:bg-emerald-600' }} px-3 py-1 text-xs font-bold text-white transition cursor-pointer">
                                                    {{ $m->tersedia ? __('Tandai Habis') : __('Tandai Tersedia') }}
                                                </button>
                                            </form>

                                            <form method="POST" action="{{ route('admin.menu.hapus', $m) }}" class="inline">
                                                @csrf
                                                <button type="submit"
                                                        onclick="return confirm(@js(__('Hapus menu ini?')))"
                                                        class="rounded-xl bg-red-700 px-3 py-1 text-xs font-bold text-white hover:bg-red-600 transition cursor-pointer">
                                                    {{ __('Hapus') }}
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-3 py-6 text-center text-sm text-[#85868a]">{{ __('Belum ada data menu.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- Kolom Kanan (4/12): Tambah Menu Baru --}}
            <aside class="lg:col-span-4 koat-card p-6 border border-[#f5e7dc]">
                <h2 class="text-base font-extrabold text-[#4d3023] mb-1">{{ __('+ Tambah Menu Baru') }}</h2>
                <p class="text-xs text-[#85868a] mb-4 border-b border-[#f0e2d6] pb-3">{{ __('Tambahkan produk ke daftar kasir.') }}</p>

                <form method="POST" action="{{ route('admin.menu.buat') }}" class="space-y-3.5 text-sm">
                    @csrf
                    <div>
                        <label for="buat-menu-nama" class="block text-[11px] font-extrabold uppercase tracking-wider text-[#85868a] mb-1">{{ __('Nama Menu') }}</label>
                        <input id="buat-menu-nama" name="nama" type="text" maxlength="255" required value="{{ old('nama') }}"
                               placeholder="{{ __('Contoh: Kopi Susu Gula Aren') }}"
                               class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2.5 text-sm text-[#4d3023]">
                    </div>
                    <div>
                        <label for="buat-menu-kategori" class="block text-[11px] font-extrabold uppercase tracking-wider text-[#85868a] mb-1">{{ __('Kategori') }}</label>
                        <input id="buat-menu-kategori" name="kategori" type="text" maxlength="255" required value="{{ old('kategori') }}"
                               placeholder="{{ __('Contoh: Kopi') }}"
                               class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2.5 text-sm text-[#4d3023]">
                    </div>
                    <div>
                        <label for="buat-menu-harga" class="block text-[11px] font-extrabold uppercase tracking-wider text-[#85868a] mb-1">{{ __('Harga (Rp, bilangan bulat)') }}</label>
                        <input id="buat-menu-harga" name="harga" type="number" min="1" max="99999999" step="1" inputmode="numeric" required value="{{ old('harga') }}"
                               placeholder="18000"
                               class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2.5 text-sm text-[#4d3023]">
                    </div>
                    <div>
                        <label for="buat-menu-stasiun" class="block text-[11px] font-extrabold uppercase tracking-wider text-[#85868a] mb-1">{{ __('Stasiun Produksi') }}</label>
                        <select id="buat-menu-stasiun" name="stasiun"
                                class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-3.5 py-2.5 text-sm text-[#4d3023]">
                            <option value="bar" @selected(old('stasiun', 'bar') === 'bar')>Bar (Minuman)</option>
                            <option value="kitchen" @selected(old('stasiun') === 'kitchen')>Kitchen (Makanan)</option>
                        </select>
                    </div>
                    <button type="submit"
                            class="w-full rounded-2xl bg-[#ff7900] py-3 text-sm font-bold text-white shadow-[0_6px_16px_rgba(255,121,0,0.28)] hover:bg-[#e56d00] transition cursor-pointer">
                        {{ __('Tambah Menu') }}
                    </button>
                </form>
            </aside>
        </div>
    </div>
@endsection
