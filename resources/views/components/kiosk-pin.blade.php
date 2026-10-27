@props([
    // Collection/array karyawan (objek dengan id dan nama) yang boleh dipilih di layar ini.
    'karyawan',
    // URL tujuan form (POST). Pemanggil menentukan tindakannya: absen masuk, pulang, ambil pesanan, dan sebagainya.
    'aksi',
    'tombol' => 'Lanjut',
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
        <label for="kiosk-karyawan" class="block text-sm font-medium">Nama</label>
        <select id="kiosk-karyawan" name="karyawan_id" required class="mt-1 w-full rounded border border-stone-300 px-3 py-3 text-lg">
            <option value="">Pilih nama</option>
            @foreach ($karyawan as $k)
                <option value="{{ $k->id }}" @selected((string) old('karyawan_id') === (string) $k->id)>{{ $k->nama }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="kiosk-pin" class="block text-sm font-medium">PIN</label>
        <input id="kiosk-pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]*" maxlength="8" required
               x-model="pin" class="mt-1 w-full rounded border border-stone-300 px-3 py-3 text-center text-2xl tracking-widest">
        <div class="mt-2 grid grid-cols-3 gap-2" aria-hidden="true">
            @foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $angka)
                <button type="button" class="rounded bg-stone-200 py-3 text-xl hover:bg-stone-300"
                        x-on:click="if (pin.length < 8) pin += '{{ $angka }}'">{{ $angka }}</button>
            @endforeach
            <button type="button" class="rounded bg-stone-200 py-3 hover:bg-stone-300" x-on:click="pin = ''">Hapus</button>
            <button type="button" class="rounded bg-stone-200 py-3 text-xl hover:bg-stone-300"
                    x-on:click="if (pin.length < 8) pin += '0'">0</button>
            <button type="button" class="rounded bg-stone-200 py-3 hover:bg-stone-300" x-on:click="pin = pin.slice(0, -1)">&larr;</button>
        </div>
    </div>

    <button type="submit" class="w-full rounded bg-stone-900 px-3 py-3 text-lg text-white hover:bg-stone-700">{{ $tombol }}</button>
</form>
