@extends('layouts.app')

@section('judul', __('Izin Pulang Awal'))

@section('isi')
    <div class="space-y-5">
        {{-- Header Bar Atas Full-Width --}}
        <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-[#ff7900]"></span>
                    <h1 class="text-xl font-extrabold tracking-tight text-[#4d3023]">{{ __('Izin Pulang Awal') }}</h1>
                </div>
                <p class="mt-0.5 pl-5 text-xs text-[#85868a]">
                    {{ __('Pengajuan untuk jadwal yang sudah absen masuk • maksimal :hari hari retroaktif.', ['hari' => config('koat.izin.maks_retroaktif_hari')]) }}
                </p>
            </div>

            <span class="inline-flex items-center gap-2 rounded-full bg-[#fff9f4] px-4 py-1.5 text-xs font-bold text-[#4d3023] border border-[#f0e2d6]">
                <span class="w-2 h-2 rounded-full bg-[#ff7900]"></span>
                {{ __('Maks. :hari hari', ['hari' => config('koat.izin.maks_retroaktif_hari')]) }}
            </span>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-red-300 bg-red-50 px-5 py-3.5 text-sm text-red-800">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-12 items-start">
            {{-- Kolom Kiri (8/12): Form Pengajuan Izin Pulang Awal --}}
            <section class="lg:col-span-8 koat-card p-6 border border-[#f5e7dc]">
                <div class="mb-4 border-b border-[#f0e2d6] pb-3">
                    <h2 class="text-lg font-extrabold tracking-tight text-[#4d3023]">{{ __('Ajukan Izin Pulang Awal') }}</h2>
                    <p class="text-xs text-[#85868a]">{{ __('Pilih jadwal kerja, kategori alasan, lalu kirim pengajuan.') }}</p>
                </div>

                {{-- Pengingat privasi kesehatan wajib sesuai AGENTS.md bagian 4 --}}
                <div class="mb-5 flex items-center gap-3 rounded-2xl border border-[#f0e2d6] bg-[#fff9f4] px-4 py-3 text-xs sm:text-sm text-[#4d3023]">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-[#ff7900]">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                        </svg>
                    </span>
                    <p>
                        <strong>{{ __('Pengingat Privasi:') }}</strong> {{ __('Cukup pilih kategori alasan (sakit, keluarga, atau lainnya). Jangan menuliskan diagnosis medis atau detail kesehatan pribadi pada kolom keterangan.') }}
                    </p>
                </div>

                <form method="POST" action="{{ route('izin.ajukan') }}" class="space-y-4 text-sm" autocomplete="off">
                    @csrf
                    <div>
                        <label for="jadwal_kerja_id" class="block text-xs font-bold text-[#4d3023] mb-1.5">
                            {{ __('Jadwal Kerja (yang sudah absen masuk)') }}
                        </label>
                        <select id="jadwal_kerja_id" name="jadwal_kerja_id" required
                                class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-4 py-2.5 text-sm font-medium text-[#4d3023] focus:border-[#ff820c] focus:outline-none focus:ring-2 focus:ring-[#ff820c]/20">
                            <option value="">{{ __('Pilih jadwal kerja') }}</option>
                            @foreach ($jadwalBisaAjukan as $j)
                                <option value="{{ $j->id }}" @selected((string) old('jadwal_kerja_id') === (string) $j->id)>
                                    {{ $j->tanggal?->format('Y-m-d') }} &middot; {{ $j->karyawan?->nama }} ({{ $j->shift?->nama }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="kategori" class="block text-xs font-bold text-[#4d3023] mb-1.5">{{ __('Kategori Alasan') }}</label>
                        <select id="kategori" name="kategori" required
                                class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-4 py-2.5 text-sm font-medium text-[#4d3023] focus:border-[#ff820c] focus:outline-none focus:ring-2 focus:ring-[#ff820c]/20">
                            @foreach ($kategoriValid as $kat)
                                <option value="{{ $kat }}" @selected(old('kategori') === $kat)>{{ __(ucfirst($kat)) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="keterangan" class="block text-xs font-bold text-[#4d3023] mb-1.5">
                            {{ __('Keterangan Singkat (opsional)') }}
                        </label>
                        <input id="keterangan" name="keterangan" type="text" maxlength="200" value="{{ old('keterangan') }}"
                               placeholder="{{ __('Tambahkan keterangan singkat') }}"
                               class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-4 py-2.5 text-sm font-medium text-[#4d3023] placeholder-[#85868a] focus:border-[#ff820c] focus:outline-none focus:ring-2 focus:ring-[#ff820c]/20">
                        <p class="mt-1 text-[11px] text-[#85868a]">{{ __('Maks. 200 karakter • tanpa diagnosis atau detail kesehatan pribadi.') }}</p>
                    </div>

                    <div>
                        <label for="pin" class="block text-xs font-bold text-[#4d3023] mb-1.5">{{ __('PIN Pemilik Jadwal (wajib)') }}</label>
                        <input id="pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]*" maxlength="8"
                               placeholder="{{ __('Masukkan PIN pemilik jadwal') }}" required autocomplete="off"
                               class="w-full rounded-2xl border border-[#e5d8ce] bg-white px-4 py-2.5 text-sm font-medium text-[#4d3023] placeholder-[#85868a] focus:border-[#ff820c] focus:outline-none focus:ring-2 focus:ring-[#ff820c]/20">
                        <p class="mt-1 text-[11px] text-[#85868a]">{{ __('Gunakan PIN pemilik jadwal yang dipilih (4-6 digit).') }}</p>
                    </div>

                    <div class="pt-1">
                        <button type="submit"
                                class="w-full rounded-2xl bg-[#ff7900] py-3.5 text-sm sm:text-base font-bold text-white shadow-[0_6px_16px_rgba(255,121,0,0.28)] transition hover:bg-[#e56d00] active:scale-[0.99] cursor-pointer">
                            {{ __('Kirim Pengajuan') }}
                        </button>
                    </div>
                </form>
            </section>

            {{-- Kolom Kanan (4/12): Ketentuan Pengajuan + Ringkasan Bulanan (untuk Penyelia) --}}
            <aside class="lg:col-span-4 space-y-5">
                <section class="koat-card p-6 border border-[#f5e7dc]">
                    <h2 class="text-lg font-extrabold tracking-tight text-[#4d3023] mb-4">{{ __('Ketentuan Pengajuan') }}</h2>

                    <div class="space-y-4">
                        <div class="flex items-start gap-3">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-xs font-extrabold text-[#ff7900]">1</span>
                            <div>
                                <p class="text-sm font-bold text-[#4d3023]">{{ __('Jadwal sudah absen masuk') }}</p>
                                <p class="text-xs text-[#85868a]">{{ __('Pilih jadwal kerja yang telah mencatat absen masuk.') }}</p>
                            </div>
                        </div>

                        <div class="flex items-start gap-3">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-xs font-extrabold text-[#ff7900]">2</span>
                            <div>
                                <p class="text-sm font-bold text-[#4d3023]">{{ __('Maksimal :hari hari retroaktif', ['hari' => config('koat.izin.maks_retroaktif_hari')]) }}</p>
                                <p class="text-xs text-[#85868a]">{{ __('Pengajuan berlaku untuk jadwal hingga :hari hari ke belakang.', ['hari' => config('koat.izin.maks_retroaktif_hari')]) }}</p>
                            </div>
                        </div>

                        <div class="flex items-start gap-3">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-xs font-extrabold text-[#ff7900]">3</span>
                            <div>
                                <p class="text-sm font-bold text-[#4d3023]">{{ __('Kategori alasan') }}</p>
                                <p class="text-xs text-[#85868a]">{{ __('Sakit, Keluarga, atau Lainnya.') }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="mt-5 flex items-start gap-3 rounded-2xl border border-[#f0e2d6] bg-[#fff9f4] p-3.5">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#fde8d7] text-[#ff7900]">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            </svg>
                        </span>
                        <div>
                            <p class="text-xs font-bold text-[#4d3023]">{{ __('Jaga privasi') }}</p>
                            <p class="text-[11px] text-[#85868a]">{{ __('Keterangan tidak perlu memuat diagnosis.') }}</p>
                        </div>
                    </div>
                </section>

                {{-- Ringkasan Bulanan (Hanya untuk Admin / Manajer) --}}
                @if ($adalahPenyelia)
                    <section class="koat-card p-6 border border-[#f5e7dc]">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="text-base font-extrabold text-[#4d3023]">{{ __('Ringkasan Bulanan') }} ({{ $bulan->format('Y-m') }})</h2>
                            <form method="GET" action="{{ route('izin.index') }}" class="flex items-center gap-1.5 text-xs">
                                <input name="bulan" type="month" value="{{ $bulan->format('Y-m') }}"
                                       class="rounded-xl border border-[#e5d8ce] bg-white px-2.5 py-1 text-xs text-[#4d3023]">
                                <button type="submit" class="rounded-xl bg-[#ff7900] px-3 py-1 font-bold text-white hover:bg-[#e56d00] transition cursor-pointer">
                                    {{ __('Filter') }}
                                </button>
                            </form>
                        </div>
                        <p class="mb-3 text-xs text-[#85868a]">
                            {{ __('Ditandai bila izin pulang awal disetujui :batas kali atau lebih dalam sebulan.', ['batas' => config('koat.izin.batas_sering_per_bulan')]) }}
                        </p>

                        <div class="divide-y divide-[#f0e2d6] rounded-2xl border border-[#efe3da] bg-white text-xs sm:text-sm">
                            @foreach ($ringkasanBulanan as $baris)
                                <div class="flex items-center justify-between px-3.5 py-2.5">
                                    <div>
                                        <strong class="text-[#4d3023]">{{ $baris['karyawan']->nama }}</strong>
                                        <span class="text-xs text-[#85868a]">({{ __($baris['karyawan']->jabatan?->nama) }})</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="font-medium text-[#4d3023]">{{ __(':jumlah disetujui', ['jumlah' => $baris['ringkasan']['jumlah']]) }}</span>
                                        @if ($baris['ringkasan']['terlalu_sering'])
                                            <span class="rounded-full bg-red-100 px-2.5 py-0.5 text-[11px] font-bold text-red-800">
                                                {{ __('≥ :batas kali (Perlu Tinjauan)', ['batas' => $baris['ringkasan']['batas']]) }}
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif
            </aside>
        </div>

        {{-- R13A-2 (P3): Tamu tanpa login tidak menerima daftar pengajuan izin sama sekali --}}
        @auth
            <section class="koat-card p-6 border border-[#f5e7dc]">
                <h2 class="mb-4 text-lg font-extrabold tracking-tight text-[#4d3023]">{{ __('Daftar Pengajuan Izin Pulang Awal') }}</h2>

                <div class="space-y-3">
                    @forelse ($daftarIzin as $item)
                        <article class="rounded-2xl border border-[#efe3da] bg-[#fff9f4]/60 p-4 text-sm">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="text-[#4d3023]">
                                    <strong>{{ $item->karyawan?->nama }}</strong> &middot;
                                    {{ __('Jadwal') }} {{ $item->jadwalKerja?->tanggal?->format('Y-m-d') }}
                                    ({{ $item->jadwalKerja?->shift?->nama }}) &middot;
                                    {{ __('Kategori:') }} <strong class="text-[#ff7900]">{{ __(ucfirst($item->kategori_alasan)) }}</strong>
                                    @if ($item->retroaktif)
                                        <span class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">{{ __('Retroaktif') }}</span>
                                    @endif
                                </div>
                                <span class="rounded-full bg-[#fde8d7] px-3 py-0.5 text-xs font-bold uppercase text-[#4d3023]">{{ __($item->status) }}</span>
                            </div>

                            @if ($item->keterangan && ($adalahPenyelia || (int) auth()->id() === (int) $item->karyawan_id))
                                <p class="mt-1.5 text-xs text-[#85868a]">{{ __('Keterangan:') }} {{ $item->keterangan }}</p>
                            @endif

                            @if ($item->penyetuju)
                                <p class="mt-1 text-xs text-[#85868a]">{{ __('Diproses oleh:') }} {{ $item->penyetuju->nama }}</p>
                            @endif

                            @if ($adalahPenyelia && $item->status === \App\Models\IzinPulangAwal::STATUS_MENUNGGU)
                                <div class="mt-3 flex flex-wrap items-center gap-3 pt-2 border-t border-[#efe3da]">
                                    <form method="POST" action="{{ route('izin.setujui', $item) }}">
                                        @csrf
                                        <button type="submit" class="rounded-xl bg-emerald-700 px-4 py-1.5 text-xs font-bold text-white hover:bg-emerald-600 transition cursor-pointer">
                                            {{ __('Setujui') }}
                                        </button>
                                    </form>

                                    <form method="POST" action="{{ route('izin.tolak', $item) }}" class="flex flex-1 gap-2">
                                        @csrf
                                        <input name="alasan" type="text" required minlength="5"
                                               placeholder="{{ __('Alasan penolakan (min. 5 karakter, tanpa diagnosis)') }}"
                                               class="flex-1 rounded-xl border border-[#e5d8ce] bg-white px-3 py-1.5 text-xs focus:border-red-600 focus:outline-none">
                                        <button type="submit" class="rounded-xl bg-red-700 px-4 py-1.5 text-xs font-bold text-white hover:bg-red-600 transition cursor-pointer">
                                            {{ __('Tolak') }}
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </article>
                    @empty
                        <p class="text-sm text-[#85868a]">{{ __('Belum ada pengajuan izin pulang awal.') }}</p>
                    @endforelse
                </div>
            </section>
        @endauth
    </div>
@endsection
