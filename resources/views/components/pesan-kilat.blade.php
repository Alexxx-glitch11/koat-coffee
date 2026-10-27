{{-- Pesan kilat: "galat" dari PemetaanGalat (aturan bisnis), "sukses" dari controller. --}}
@if (session('galat'))
    <div role="alert" class="mb-4 rounded border border-red-300 bg-red-50 px-4 py-3 text-red-800">{{ session('galat') }}</div>
@endif
@if (session('sukses'))
    <div role="status" class="mb-4 rounded border border-green-300 bg-green-50 px-4 py-3 text-green-800">{{ session('sukses') }}</div>
@endif
