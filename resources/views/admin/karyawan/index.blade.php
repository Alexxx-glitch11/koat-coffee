@extends('layouts.app')

@section('judul', 'Kelola Data Karyawan')

@section('isi')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <div>
            <h1 class="text-xl font-semibold">Kelola Data Induk Karyawan</h1>
            <p class="text-sm text-stone-600">
                Tambah karyawan baru, perbarui nama/email/jabatan, atur kata sandi login, atur atau buka kunci PIN kiosk, serta aktifkan/nonaktifkan akun.
            </p>
        </div>
        <span class="rounded bg-stone-200 px-2 py-0.5 text-xs font-semibold">
            Total: {{ $daftarKaryawan->count() }} karyawan
        </span>
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
            </ul>
        </div>
    @endif

    {{-- Formulir Buat Karyawan Baru --}}
    <section class="mb-6 rounded bg-white p-4 shadow">
        <h2 class="mb-3 text-lg font-semibold">Tambah Karyawan Baru</h2>
        <form method="POST" action="{{ route('admin.karyawan.buat') }}" class="grid gap-3 sm:grid-cols-5 text-sm" autocomplete="off">
            @csrf
            <div>
                <label for="buat-nama" class="block text-xs font-medium text-stone-700">Nama Lengkap</label>
                <input id="buat-nama" name="nama" type="text" maxlength="255" required value="{{ old('nama') }}"
                       placeholder="Nama karyawan"
                       class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label for="buat-email" class="block text-xs font-medium text-stone-700">Email</label>
                <input id="buat-email" name="email" type="email" maxlength="255" required value="{{ old('email') }}"
                       placeholder="nama@koat.local"
                       class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label for="buat-jabatan" class="block text-xs font-medium text-stone-700">Jabatan</label>
                <select id="buat-jabatan" name="jabatan_kode" required class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
                    @foreach ($daftarJabatan as $jab)
                        <option value="{{ $jab->kode }}" @selected(old('jabatan_kode') === $jab->kode)>{{ $jab->nama }} ({{ $jab->kode }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="buat-password" class="block text-xs font-medium text-stone-700">Kata Sandi Awal</label>
                <input id="buat-password" name="password" type="password" required autocomplete="new-password"
                       placeholder="Minimal {{ config('koat.karyawan.sandi_min', 8) }} karakter"
                       class="mt-1 w-full rounded border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div class="flex items-end">
                <button type="submit" class="w-full rounded bg-stone-900 px-4 py-2 text-sm font-medium text-white hover:bg-stone-700">
                    Tambah Karyawan
                </button>
            </div>
        </form>
    </section>

    {{-- Tabel Daftar Karyawan & Tindakan --}}
    <section class="rounded bg-white p-4 shadow">
        <h2 class="mb-3 text-lg font-semibold">Daftar Karyawan (Aktif Lebih Dulu)</h2>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b border-stone-200 bg-stone-50 text-xs uppercase text-stone-600">
                        <th class="px-3 py-2">Nama</th>
                        <th class="px-3 py-2">Email</th>
                        <th class="px-3 py-2">Jabatan</th>
                        <th class="px-3 py-2">Status Akun</th>
                        <th class="px-3 py-2">Status PIN</th>
                        <th class="px-3 py-2">Tindakan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-200">
                    @forelse ($daftarKaryawan as $k)
                        <tr>
                            <td class="px-3 py-2 font-medium">{{ $k->nama }}</td>
                            <td class="px-3 py-2 font-mono text-xs">{{ $k->email }}</td>
                            <td class="px-3 py-2">{{ $k->jabatan?->nama }} ({{ $k->jabatan?->kode }})</td>
                            <td class="px-3 py-2">
                                @if ($k->is_active)
                                    <span class="rounded bg-emerald-100 px-2 py-0.5 text-xs font-bold text-emerald-800">aktif</span>
                                @else
                                    <span class="rounded bg-stone-200 px-2 py-0.5 text-xs font-bold text-stone-700">nonaktif</span>
                                @endif
                            </td>
                            <td class="px-3 py-2">
                                @if ($k->pin_hash !== null)
                                    <span class="rounded bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">sudah diatur</span>
                                    @if ($k->pin_locked_until !== null && $k->pin_locked_until->isFuture())
                                        <span class="ml-1 rounded bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">terkunci</span>
                                    @endif
                                @else
                                    <span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">belum diatur</span>
                                @endif
                            </td>
                            <td class="px-3 py-2">
                                @if ($k->is_active)
                                    <form method="POST" action="{{ route('admin.karyawan.nonaktifkan', $k) }}" class="inline">
                                        @csrf
                                        <button type="submit"
                                                onclick="return confirm('Nonaktifkan karyawan ini?')"
                                                class="rounded bg-red-700 px-2 py-1 text-xs text-white hover:bg-red-600">
                                            Nonaktifkan
                                        </button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('admin.karyawan.aktifkan', $k) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="rounded bg-emerald-700 px-2 py-1 text-xs text-white hover:bg-emerald-600">
                                            Aktifkan
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                        <tr class="bg-stone-50">
                            <td colspan="6" class="px-3 py-2">
                                <div class="grid gap-3 md:grid-cols-3 text-xs">
                                    {{-- Formulir Ubah Data Karyawan --}}
                                    <form method="POST" action="{{ route('admin.karyawan.ubah', $k) }}" class="flex flex-wrap items-center gap-1 rounded border border-stone-200 bg-white p-2">
                                        @csrf
                                        <input name="nama" type="text" maxlength="255" required value="{{ $k->nama }}"
                                               aria-label="Nama {{ $k->nama }}"
                                               class="flex-1 rounded border px-2 py-1">
                                        <input name="email" type="email" maxlength="255" required value="{{ $k->email }}"
                                               aria-label="Email {{ $k->nama }}"
                                               class="flex-1 rounded border px-2 py-1">
                                        <select name="jabatan_kode" required aria-label="Jabatan {{ $k->nama }}" class="rounded border px-2 py-1">
                                            @foreach ($daftarJabatan as $jab)
                                                <option value="{{ $jab->kode }}" @selected($k->jabatan?->kode === $jab->kode)>{{ $jab->nama }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="rounded bg-stone-800 px-2 py-1 text-white hover:bg-stone-700">
                                            Simpan Ubah
                                        </button>
                                    </form>

                                    {{-- Formulir Atur Kata Sandi (TANPA old() dan TANPA value) --}}
                                    <form method="POST" action="{{ route('admin.karyawan.sandi', $k) }}" class="flex items-center gap-1 rounded border border-stone-200 bg-white p-2" autocomplete="off">
                                        @csrf
                                        <input name="password" type="password" required autocomplete="new-password"
                                               placeholder="Sandi baru (min. {{ config('koat.karyawan.sandi_min', 8) }})"
                                               class="flex-1 rounded border px-2 py-1">
                                        <button type="submit" class="rounded bg-stone-900 px-2 py-1 text-white hover:bg-stone-700">
                                            Atur Sandi
                                        </button>
                                    </form>

                                    {{-- Formulir Atur / Buka Kunci PIN (TANPA old() dan TANPA value) --}}
                                    <form method="POST" action="{{ route('admin.karyawan.pin', $k) }}" class="flex items-center gap-1 rounded border border-stone-200 bg-white p-2" autocomplete="off">
                                        @csrf
                                        <input name="pin" type="password" inputmode="numeric" maxlength="6" required autocomplete="off"
                                               placeholder="PIN 4–6 digit (atur / buka kunci)"
                                               class="flex-1 rounded border px-2 py-1">
                                        <button type="submit" class="rounded bg-amber-700 px-2 py-1 text-white hover:bg-amber-600">
                                            Atur PIN
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-3 py-4 text-center text-sm text-stone-600">Belum ada data karyawan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
