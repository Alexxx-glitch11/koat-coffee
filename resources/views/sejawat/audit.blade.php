@extends('layouts.app')

@section('judul', 'Audit Penilaian Sejawat (Admin)')

@section('isi')
    <div class="space-y-5" x-data="{ cari: '' }">
        {{-- Header Bar Atas Full-Width --}}
        <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-[#ff7900]"></span>
                    <h1 class="text-xl font-extrabold tracking-tight text-[#4d3023]">Audit Rincian Penilaian Sejawat (Khusus Admin)</h1>
                </div>
                <p class="mt-0.5 pl-5 text-xs text-[#85868a]">
                    Sesuai keputusan D11, hanya admin yang dapat mengaudit siapa menilai siapa beserta rincian skor per pertanyaan.
                </p>
            </div>

            <span class="inline-flex items-center gap-2 rounded-full bg-[#fde8d7] px-4 py-1.5 text-xs font-extrabold text-[#b84b0a]">
                <span class="w-2 h-2 rounded-full bg-[#ff7900]"></span>
                Khusus Admin
            </span>
        </div>

        {{-- Bar Pemilih Periode & Pencarian --}}
        <div class="koat-card px-6 py-4 border border-[#f5e7dc] flex flex-wrap items-center justify-between gap-3">
            @if ($daftarPeriode->isNotEmpty())
                <form method="GET" action="{{ route('sejawat.audit') }}" class="flex flex-wrap items-center gap-2.5 flex-1">
                    <label for="periode_id" class="text-xs font-bold text-[#4d3023]">Periode</label>
                    <select id="periode_id" name="periode_id"
                            class="min-w-[220px] flex-1 max-w-md rounded-2xl border border-[#e5d8ce] bg-white px-4 py-2 text-sm font-medium text-[#4d3023] focus:border-[#ff820c] focus:outline-none">
                        @foreach ($daftarPeriode as $per)
                            <option value="{{ $per->id }}" @selected($periodeAktif?->id === $per->id)>{{ $per->nama }}</option>
                        @endforeach
                    </select>
                    <button type="submit"
                            class="rounded-2xl bg-[#ff7900] px-5 py-2 text-xs sm:text-sm font-bold text-white shadow-sm hover:bg-[#e56d00] transition cursor-pointer">
                        Tampilkan
                    </button>
                </form>
            @else
                <span class="text-xs text-[#85868a]">Belum ada periode penilaian.</span>
            @endif

            <div class="flex items-center gap-3">
                <input type="search" x-model="cari" placeholder="Cari penilai atau dinilai..."
                       class="w-56 rounded-2xl border border-[#e5d8ce] bg-white px-4 py-1.5 text-xs sm:text-sm text-[#4d3023] placeholder-[#85868a] focus:border-[#ff820c] focus:outline-none">
                <span class="rounded-full bg-[#fff9f4] border border-[#f0e2d6] px-3.5 py-1 text-xs font-bold text-[#4d3023]">
                    {{ $barisAudit->count() }} entri
                </span>
            </div>
        </div>

        {{-- Tabel Audit Rincian Sejawat --}}
        <section class="koat-card p-6 border border-[#f5e7dc]">
            @if ($barisAudit->isEmpty())
                <div class="py-10 text-center">
                    <p class="text-sm font-bold text-[#4d3023]">Belum ada data penilaian sejawat pada periode ini.</p>
                    <p class="mt-1 text-xs text-[#85868a]">Data audit akan muncul setelah staf mengirim penilaian sejawat.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead>
                            <tr class="border-b border-[#f0e2d6] text-[11px] font-extrabold uppercase tracking-wider text-[#85868a]">
                                <th class="px-3 py-2.5">Putaran</th>
                                <th class="px-3 py-2.5">Penilai</th>
                                <th class="px-3 py-2.5">Dinilai</th>
                                <th class="px-3 py-2.5">Rata-rata</th>
                                <th class="px-3 py-2.5">Rincian Skor</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#f0e2d6]">
                            @foreach ($barisAudit as $b)
                                <tr x-show="cari === '' || '{{ strtolower(($b->penilai?->nama ?? '').' '.($b->dinilai?->nama ?? '')) }}'.includes(cari.toLowerCase())"
                                    class="hover:bg-[#fff9f4]/70 transition">
                                    <td class="px-3 py-3">
                                        <span class="rounded-full bg-[#fde8d7] px-2.5 py-0.5 text-xs font-bold text-[#b84b0a]">
                                            Putaran #{{ $b->putaran_ke }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-3 font-bold text-[#4d3023]">{{ $b->penilai?->nama }}</td>
                                    <td class="px-3 py-3 font-bold text-[#4d3023]">{{ $b->dinilai?->nama }}</td>
                                    <td class="px-3 py-3 font-mono font-extrabold text-[#ff7900]">{{ number_format((float) $b->skor_rata, 2) }}</td>
                                    <td class="px-3 py-3 text-xs">
                                        @if (is_array($b->skor_pertanyaan))
                                            <div class="flex flex-wrap gap-1.5">
                                                @foreach ($b->skor_pertanyaan as $k => $v)
                                                    <span class="rounded-xl border border-[#e5d8ce] bg-[#fff9f4] px-2.5 py-0.5 font-medium text-[#4d3023]">
                                                        <strong class="text-[#ff7900]">{{ $k }}:</strong> {{ $v }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
