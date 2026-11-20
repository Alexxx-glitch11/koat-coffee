@props([
    // Collection/array karyawan (objek dengan id dan nama) yang boleh dipilih di layar ini.
    'karyawan',
    // URL tujuan form (POST). Pemanggil menentukan tindakannya: absen masuk, pulang, ambil pesanan, dan sebagainya.
    'aksi',
    'tombol' => 'Lanjut',
    'terpilihId' => null,
])

{{--
    Komponen kiosk: pilih nama lalu masukkan PIN. Dipakai ulang untuk absen dan antrean.
    Mengirim field "karyawan_id" dan "pin". Verifikasi PIN dan aturan bisnis tetap di service,
    bukan di sini. PIN dikosongkan setelah kirim dan tidak pernah dikembalikan lewat old().
--}}
<form method="POST" action="{{ $aksi }}" {{ $attributes->merge(['class' => 'space-y-4']) }}
      x-data="{ pin: '' }" autocomplete="off">
    @csrf
    <div>
        <label for="kiosk-karyawan" class="block text-xs font-bold uppercase tracking-wider text-[#85868a] mb-1.5">{{ __('Nama Karyawan') }}</label>
        <select id="kiosk-karyawan" name="karyawan_id" required class="w-full rounded-2xl border border-[#e5d8ce] bg-[#fff9f4] px-3.5 py-2.5 text-base font-medium text-[#4d3023] focus:border-[#ff820c] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#ff820c]/20">
            <option value="">{{ __('-- Pilih nama Anda --') }}</option>
            @foreach ($karyawan as $k)
                <option value="{{ $k->id }}" @selected((string) old('karyawan_id', $terpilihId) === (string) $k->id)>{{ $k->nama }}</option>
            @endforeach
        </select>
    </div>

    @if (isset($slot) && trim((string) $slot) !== '')
        <div>
            {{ $slot }}
        </div>
    @endif

    <div>
        <label for="kiosk-pin" class="block text-xs font-bold uppercase tracking-wider text-[#85868a] mb-1.5">{{ __('PIN Keamanan') }}</label>
        <input id="kiosk-pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]*" maxlength="8" required
               x-model="pin" placeholder="••••"
               class="w-full rounded-2xl border border-[#e5d8ce] bg-[#fff9f4] px-3.5 py-2.5 text-center font-mono text-2xl font-bold tracking-widest text-[#4d3023] focus:border-[#ff820c] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#ff820c]/20">
        <div class="mt-3 grid grid-cols-3 gap-2" aria-hidden="true">
            @foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $angka)
                <button type="button" class="rounded-xl border border-[#ede2d9] bg-[#f7f2ee] py-2.5 font-mono text-lg font-semibold text-[#4d3023] transition hover:bg-[#fde8d7] hover:border-[#ff820c]/50 active:scale-95 cursor-pointer"
                        x-on:click="if (pin.length < 8) pin += '{{ $angka }}'">{{ $angka }}</button>
            @endforeach
            <button type="button" class="rounded-xl border border-[#ede2d9] bg-[#f7f2ee] py-2.5 text-xs font-bold uppercase text-[#85868a] transition hover:bg-[#efe4dc] active:scale-95 cursor-pointer" x-on:click="pin = ''">{{ __('Hapus') }}</button>
            <button type="button" class="rounded-xl border border-[#ede2d9] bg-[#f7f2ee] py-2.5 font-mono text-lg font-semibold text-[#4d3023] transition hover:bg-[#fde8d7] hover:border-[#ff820c]/50 active:scale-95 cursor-pointer"
                    x-on:click="if (pin.length < 8) pin += '0'">0</button>
            <button type="button" class="rounded-xl border border-[#ede2d9] bg-[#f7f2ee] py-2.5 text-base font-bold text-[#85868a] transition hover:bg-[#efe4dc] active:scale-95 cursor-pointer" x-on:click="pin = pin.slice(0, -1)">&larr;</button>
        </div>
    </div>

    <button type="submit" class="w-full rounded-full bg-[#ff7900] py-3.5 text-base font-bold text-white shadow-[0_6px_16px_rgba(255,121,0,0.28)] transition hover:bg-[#e56d00] active:scale-[0.99] cursor-pointer">
        {{ $tombol }}
    </button>
</form>
