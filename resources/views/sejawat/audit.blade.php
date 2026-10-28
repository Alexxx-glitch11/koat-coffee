@extends('layouts.app')

@section('judul', 'Audit Penilaian Sejawat (Admin)')

@section('isi')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">Audit Rincian Penilaian Sejawat (Khusus Admin)</h1>
            <p class="text-sm text-stone-600">Sesuai keputusan D11, hanya admin yang dapat mengaudit siapa menilai siapa beserta rincian skor per pertanyaan.</p>
        </div>

        @if ($daftarPeriode->isNotEmpty())
            <form method="GET" action="{{ route('sejawat.audit') }}" class="flex items-center gap-2">
                <select name="periode_id" class="rounded border border-stone-300 px-3 py-2 text-sm">
                    @foreach ($daftarPeriode as $per)
                        <option value="{{ $per->id }}" @selected($periodeAktif?->id === $per->id)>{{ $per->nama }}</option>
                    @endforeach
                </select>
                <button type="submit" class="rounded bg-stone-900 px-4 py-2 text-sm font-medium text-white hover:bg-stone-700">Tampilkan</button>
            </form>
        @endif
    </div>

    <div class="rounded-lg border border-stone-200 bg-white p-4 shadow-sm">
        @if ($barisAudit->isEmpty())
            <p class="text-sm text-stone-600">Belum ada data penilaian sejawat pada periode ini.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead>
                        <tr class="border-b border-stone-200 bg-stone-50 text-xs uppercase text-stone-600">
                            <th class="px-3 py-2">Putaran</th>
                            <th class="px-3 py-2">Penilai</th>
                            <th class="px-3 py-2">Dinilai</th>
                            <th class="px-3 py-2">Rata-rata</th>
                            <th class="px-3 py-2">Rincian Skor</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-200">
                        @foreach ($barisAudit as $b)
                            <tr>
                                <td class="px-3 py-2">Putaran #{{ $b->putaran_ke }}</td>
                                <td class="px-3 py-2 font-medium">{{ $b->penilai?->nama }}</td>
                                <td class="px-3 py-2 font-medium">{{ $b->dinilai?->nama }}</td>
                                <td class="px-3 py-2 font-mono font-bold">{{ number_format((float) $b->skor_rata, 2) }}</td>
                                <td class="px-3 py-2 text-xs text-stone-600">
                                    @if (is_array($b->skor_pertanyaan))
                                        @foreach ($b->skor_pertanyaan as $k => $v)
                                            <span class="mr-2 inline-block rounded bg-stone-100 px-2 py-0.5">{{ $k }}: {{ $v }}</span>
                                        @endforeach
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
