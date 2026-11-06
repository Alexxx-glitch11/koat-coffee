@extends('layouts.app')

@section('judul', 'Izin Pulang Awal')

@section('isi')
    <div class="mb-4">
        <h1 class="text-xl font-semibold">Izin Pulang Awal</h1>
        <p class="text-sm text-stone-600">
            Pengajuan izin pulang awal untuk jadwal yang sudah absen masuk (maksimal {{ config('koat.izin.maks_retroaktif_hari') }} hari retroaktif).
        </p>
    </div>

    {{-- Pengingat privasi kesehatan wajib sesuai AGENTS.md bagian 4 --}}
    <div class="mb-4 rounded border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <strong>Pengingat Privasi:</strong> Cukup pilih kategori alasan (<code>sakit</code>, <code>keluarga</code>, atau <code>lainnya</code>).
        Jangan menuliskan diagnosis medis atau detail kesehatan pribadi pada kolom keterangan.
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Form Pengajuan Izin Pulang Awal --}}
        <section class="rounded bg-white p-4 shadow">
            <h2 class="mb-3 text-lg font-semibold">Ajukan Izin Pulang Awal</h2>

            <form method="POST" action="{{ route('izin.ajukan') }}" class="space-y-3 text-sm" autocomplete="off">
                @csrf
                <div>
                    <label for="jadwal_kerja_id" class="block font-medium">Jadwal Kerja (yang sudah absen masuk)</label>
                    <select id="jadwal_kerja_id" name="jadwal_kerja_id" required class="mt-1 w-full rounded border px-3 py-2">
                        <option value="">Pilih jadwal</option>
                        @foreach ($jadwalBisaAjukan as $j)
                            <option value="{{ $j->id }}" @selected((string) old('jadwal_kerja_id') === (string) $j->id)>
                                {{ $j->tanggal?->format('Y-m-d') }} &middot; {{ $j->karyawan?->nama }} ({{ $j->shift?->nama }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="kategori" class="block font-medium">Kategori Alasan</label>
                    <select id="kategori" name="kategori" required class="mt-1 w-full rounded border px-3 py-2">
                        @foreach ($kategoriValid as $kat)
                            <option value="{{ $kat }}" @selected(old('kategori') === $kat)>{{ ucfirst($kat) }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="keterangan" class="block font-medium">Keterangan Singkat (opsional, maks. 200 karakter, tanpa diagnosis)</label>
                    <input id="keterangan" name="keterangan" type="text" maxlength="200" value="{{ old('keterangan') }}"
                           class="mt-1 w-full rounded border px-3 py-2">
                </div>

                <div>
                    <label for="pin" class="block font-medium">PIN Pemilik Jadwal (wajib)</label>
                    <input id="pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]*" maxlength="8"
                           placeholder="Masukkan PIN 4-6 digit" required autocomplete="off"
                           class="mt-1 w-full rounded border px-3 py-2">
                </div>

                <button type="submit" class="rounded bg-stone-900 px-4 py-2 text-white hover:bg-stone-700">
                    Kirim Pengajuan
                </button>
            </form>
        </section>

        {{-- Ringkasan Bulanan (Hanya untuk Admin / Manajer) --}}
        @if ($adalahPenyelia)
            <section class="rounded bg-white p-4 shadow">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-lg font-semibold">Ringkasan Bulanan ({{ $bulan->format('Y-m') }})</h2>
                    <form method="GET" action="{{ route('izin.index') }}" class="flex items-center gap-2 text-xs">
                        <input name="bulan" type="month" value="{{ $bulan->format('Y-m') }}" class="rounded border px-2 py-1">
                        <button type="submit" class="rounded bg-stone-800 px-2 py-1 text-white">Filter</button>
                    </form>
                </div>
                <p class="mb-3 text-xs text-stone-600">
                    Ditandai bila izin pulang awal disetujui {{ config('koat.izin.batas_sering_per_bulan') }} kali atau lebih dalam sebulan.
                </p>

                <div class="divide-y rounded border text-sm">
                    @foreach ($ringkasanBulanan as $baris)
                        <div class="flex items-center justify-between px-3 py-2">
                            <div>
                                <strong>{{ $baris['karyawan']->nama }}</strong>
                                <span class="text-xs text-stone-500">({{ $baris['karyawan']->jabatan?->nama }})</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <span>{{ $baris['ringkasan']['jumlah'] }} disetujui</span>
                                @if ($baris['ringkasan']['terlalu_sering'])
                                    <span class="rounded bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">
                                        &ge; {{ $baris['ringkasan']['batas'] }} kali (Perlu Tinjauan)
                                    </span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
    </div>

    {{-- R13A-2 (P3): Tamu tanpa login tidak menerima daftar pengajuan izin sama sekali --}}
    @auth
        <section class="mt-6 rounded bg-white p-4 shadow">
            <h2 class="mb-3 text-lg font-semibold">Daftar Pengajuan Izin Pulang Awal</h2>

            @forelse ($daftarIzin as $item)
                <article class="mb-3 rounded border p-3 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <strong>{{ $item->karyawan?->nama }}</strong> &middot;
                            Jadwal {{ $item->jadwalKerja?->tanggal?->format('Y-m-d') }}
                            ({{ $item->jadwalKerja?->shift?->nama }}) &middot;
                            Kategori: <strong>{{ $item->kategori_alasan }}</strong>
                            @if ($item->retroaktif)
                                <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs text-amber-900">Retroaktif</span>
                            @endif
                        </div>
                        <span class="rounded bg-stone-200 px-2 py-0.5 text-xs uppercase">{{ $item->status }}</span>
                    </div>

                    @if ($item->keterangan && ($adalahPenyelia || (int) auth()->id() === (int) $item->karyawan_id))
                        <p class="mt-1 text-xs text-stone-600">Keterangan: {{ $item->keterangan }}</p>
                    @endif

                    @if ($item->penyetuju)
                        <p class="mt-1 text-xs text-stone-500">Diproses oleh: {{ $item->penyetuju->nama }}</p>
                    @endif

                    @if ($adalahPenyelia && $item->status === \App\Models\IzinPulangAwal::STATUS_MENUNGGU)
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <form method="POST" action="{{ route('izin.setujui', $item) }}">
                                @csrf
                                <button type="submit" class="rounded bg-green-700 px-3 py-1 text-xs text-white hover:bg-green-600">
                                    Setujui
                                </button>
                            </form>

                            <form method="POST" action="{{ route('izin.tolak', $item) }}" class="flex flex-1 gap-2">
                                @csrf
                                <input name="alasan" type="text" required minlength="5"
                                       placeholder="Alasan penolakan (min. 5 karakter, tanpa diagnosis)"
                                       class="flex-1 rounded border px-2 py-1 text-xs">
                                <button type="submit" class="rounded bg-red-700 px-3 py-1 text-xs text-white hover:bg-red-600">
                                    Tolak
                                </button>
                            </form>
                        </div>
                    @endif
                </article>
            @empty
                <p class="text-sm text-stone-600">Belum ada pengajuan izin pulang awal.</p>
            @endforelse
        </section>
    @endauth
@endsection
