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
        <label for="kiosk-karyawan" class="block text-xs font-bold uppercase tracking-wider text-stone-500 mb-1">Nama Karyawan</label>
        <select id="kiosk-karyawan" name="karyawan_id" required class="w-full rounded-xl border border-stone-300 bg-stone-50 px-3 py-2.5 text-base font-medium text-stone-900 focus:border-orange-600 focus:bg-white focus:outline-none focus:ring-1 focus:ring-orange-600">
            <option value="">-- Pilih nama Anda --</option>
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
        <label for="kiosk-pin" class="block text-xs font-bold uppercase tracking-wider text-stone-500 mb-1">PIN Keamanan</label>
        <input id="kiosk-pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]*" maxlength="8" required
               x-model="pin" placeholder="••••"
               class="w-full rounded-xl border border-stone-300 bg-stone-50 px-3 py-2.5 text-center font-mono text-2xl font-bold tracking-widest text-stone-900 focus:border-orange-600 focus:bg-white focus:outline-none focus:ring-1 focus:ring-orange-600">
        <div class="mt-2.5 grid grid-cols-3 gap-1.5" aria-hidden="true">
            @foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $angka)
                <button type="button" class="rounded-lg border border-stone-200 bg-stone-100 py-2.5 font-mono text-lg font-semibold text-stone-800 transition hover:bg-orange-50 hover:border-orange-300 active:scale-95"
                        x-on:click="if (pin.length < 8) pin += '{{ $angka }}'">{{ $angka }}</button>
            @endforeach
            <button type="button" class="rounded-lg border border-stone-200 bg-stone-100 py-2.5 text-xs font-bold uppercase text-stone-600 transition hover:bg-stone-200 active:scale-95" x-on:click="pin = ''">Hapus</button>
            <button type="button" class="rounded-lg border border-stone-200 bg-stone-100 py-2.5 font-mono text-lg font-semibold text-stone-800 transition hover:bg-orange-50 hover:border-orange-300 active:scale-95"
                    x-on:click="if (pin.length < 8) pin += '0'">0</button>
            <button type="button" class="rounded-lg border border-stone-200 bg-stone-100 py-2.5 text-base font-bold text-stone-600 transition hover:bg-stone-200 active:scale-95" x-on:click="pin = pin.slice(0, -1)">&larr;</button>
        </div>
    </div>

    <button type="submit" class="w-full rounded-xl bg-orange-600 py-3 text-base font-bold text-white shadow-sm transition hover:bg-orange-500 active:scale-[0.99]">
        {{ $tombol }}
    </button>
</form>
