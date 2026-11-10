@extends('layouts.app')

@section('judul', 'Kelola Data Menu')

@section('isi')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <div>
            <h1 class="text-xl font-semibold">Kelola Data Induk Menu</h1>
            <p class="text-sm text-stone-600">
                Tambah menu baru, ubah nama/kategori/harga (bilangan bulat Rupiah), atur ketersediaan di layar kasir, atau hapus lunak menu.
            </p>
        </div>
        <span class="rounded bg-stone-200 px-2 py-0.5 text-xs font-semibold">
            Total: {{ $daftarMenu->count() }} menu
        </span>
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
            </ul>
        </div>
    @endif

    {{-- Formulir Buat Menu Baru --}}
    <section class="mb-6 rounded bg-white p-4 shadow">
        <h2 class="mb-3 text-lg font-semibold">Tambah Menu Baru</h2>
        <form method="POST" action="{{ route('admin.menu.buat') }}" class="grid gap-3 sm:grid-cols-4 text-sm">
            @csrf
            <div>
                <label for="buat-menu-nama" class="block text-xs font-medium text-stone-700">Nama Menu</label>
                <input id="buat-menu-nama" name="nama" type="text" maxlength="255" required value="{{ old('nama') }}"
                       placeholder="Contoh: Kopi Susu Gula Aren"
                       class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label for="buat-menu-kategori" class="block text-xs font-medium text-stone-700">Kategori</label>
                <input id="buat-menu-kategori" name="kategori" type="text" maxlength="255" required value="{{ old('kategori') }}"
                       placeholder="Contoh: Kopi"
                       class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label for="buat-menu-harga" class="block text-xs font-medium text-stone-700">Harga (Rp, bilangan bulat)</label>
                <input id="buat-menu-harga" name="harga" type="number" min="1" max="99999999" step="1" inputmode="numeric" required value="{{ old('harga') }}"
                       placeholder="18000"
                       class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div class="flex items-end">
                <button type="submit" class="w-full rounded bg-stone-900 px-4 py-2 text-sm font-medium text-white hover:bg-stone-700">
                    Tambah Menu
                </button>
            </div>
        </form>
    </section>

    {{-- Tabel Daftar Menu & Tindakan --}}
    <section class="rounded bg-white p-4 shadow">
        <h2 class="mb-3 text-lg font-semibold">Daftar Menu</h2>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b border-stone-200 bg-stone-50 text-xs uppercase text-stone-600">
                        <th class="px-3 py-2">Kategori</th>
                        <th class="px-3 py-2">Nama Menu</th>
                        <th class="px-3 py-2">Harga</th>
                        <th class="px-3 py-2">Status Tersedia</th>
                        <th class="px-3 py-2">Ubah Menu</th>
                        <th class="px-3 py-2">Tindakan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-200">
                    @forelse ($daftarMenu as $m)
                        <tr>
                            <td class="px-3 py-2">{{ $m->kategori }}</td>
                            <td class="px-3 py-2 font-medium">{{ $m->nama }}</td>
                            <td class="px-3 py-2 font-mono">Rp {{ number_format((float) $m->harga, 0, ',', '.') }}</td>
                            <td class="px-3 py-2">
                                @if ($m->tersedia)
                                    <span class="rounded bg-emerald-100 px-2 py-0.5 text-xs font-bold text-emerald-800">tersedia</span>
                                @else
                                    <span class="rounded bg-stone-200 px-2 py-0.5 text-xs font-bold text-stone-700">tidak tersedia</span>
                                @endif
                            </td>
                            <td class="px-3 py-2">
                                <form method="POST" action="{{ route('admin.menu.ubah', $m) }}" class="flex flex-wrap items-center gap-1 text-xs">
                                    @csrf
                                    <input name="kategori" type="text" maxlength="255" required value="{{ $m->kategori }}"
                                           aria-label="Kategori {{ $m->nama }}"
                                           class="w-28 rounded border px-2 py-1">
                                    <input name="nama" type="text" maxlength="255" required value="{{ $m->nama }}"
                                           aria-label="Nama {{ $m->nama }}"
                                           class="w-40 rounded border px-2 py-1">
                                    <input name="harga" type="number" min="1" max="99999999" step="1" required value="{{ (int) round((float) $m->harga) }}"
                                           aria-label="Harga {{ $m->nama }}"
                                           class="w-24 rounded border px-2 py-1 font-mono">
                                    <button type="submit" class="rounded bg-stone-800 px-2 py-1 text-white hover:bg-stone-700">
                                        Simpan
                                    </button>
                                </form>
                            </td>
                            <td class="px-3 py-2">
                                <div class="flex flex-wrap items-center gap-1">
                                    <form method="POST" action="{{ route('admin.menu.tersedia', $m) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="tersedia" value="{{ $m->tersedia ? '0' : '1' }}">
                                        <button type="submit" class="rounded {{ $m->tersedia ? 'bg-amber-700 hover:bg-amber-600' : 'bg-emerald-700 hover:bg-emerald-600' }} px-2 py-1 text-xs text-white">
                                            {{ $m->tersedia ? 'Tandai Habis' : 'Tandai Tersedia' }}
                                        </button>
                                    </form>

                                    <form method="POST" action="{{ route('admin.menu.hapus', $m) }}" class="inline">
                                        @csrf
                                        <button type="submit"
                                                onclick="return confirm('Hapus menu ini?')"
                                                class="rounded bg-red-700 px-2 py-1 text-xs text-white hover:bg-red-600">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-3 py-4 text-center text-sm text-stone-600">Belum ada data menu.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
