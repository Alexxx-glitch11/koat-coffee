<?php

namespace Database\Seeders;

use App\Models\Jabatan;
use App\Models\Kriteria;
use Illuminate\Database\Seeder;

/**
 * Bobot di sini adalah USULAN AWAL, bukan keputusan. Manajer kafe yang menetapkan bobot
 * sebenarnya. Aturan yang dijaga: total bobot kriteria AKTIF per jabatan = 1,00.
 * firstOrCreate: menjalankan ulang tidak menimpa bobot yang sudah diubah manajer.
 */
class KriteriaSeeder extends Seeder
{
    public function run(): void
    {
        $barista = Jabatan::where('kode', Jabatan::KODE_BARISTA)->firstOrFail();
        $kasir = Jabatan::where('kode', Jabatan::KODE_KASIR)->firstOrFail();

        foreach ($this->kriteriaBarista() as $data) {
            $this->buat($barista, $data);
        }

        foreach ($this->kriteriaKasir() as $data) {
            $this->buat($kasir, $data);
        }
    }

    private function buat(Jabatan $jabatan, array $data): void
    {
        Kriteria::firstOrCreate(
            ['jabatan_id' => $jabatan->id, 'kode' => $data['kode']],
            $data
        );
    }

    private function kriteriaBarista(): array
    {
        return [
            [
                'kode' => 'C1',
                'nama' => 'Durasi per Item',
                'tipe' => Kriteria::TIPE_COST,
                'sumber' => Kriteria::SUMBER_OTOMATIS,
                'bobot' => 0.3000,
                'deskripsi_rubrik' => 'Rata-rata durasi pengerjaan per item dalam detik, tanpa baris remake. Makin kecil makin baik.',
                'is_active' => true,
            ],
            [
                'kode' => 'C2',
                'nama' => 'Persentase Kehadiran',
                'tipe' => Kriteria::TIPE_BENEFIT,
                'sumber' => Kriteria::SUMBER_OTOMATIS,
                'bobot' => 0.2000,
                'deskripsi_rubrik' => 'Hari hadir dibagi hari terjadwal, di luar izin yang disetujui.',
                'is_active' => true,
            ],
            [
                'kode' => 'C3',
                'nama' => 'Persentase Tepat Waktu',
                'tipe' => Kriteria::TIPE_BENEFIT,
                'sumber' => Kriteria::SUMBER_OTOMATIS,
                'bobot' => 0.1500,
                'deskripsi_rubrik' => 'Hari hadir tanpa keterlambatan dibagi hari hadir.',
                'is_active' => true,
            ],
            [
                'kode' => 'C4',
                'nama' => 'Laju Remake per 100 Item',
                'tipe' => Kriteria::TIPE_COST,
                'sumber' => Kriteria::SUMBER_OTOMATIS,
                'bobot' => 0.1000,
                'deskripsi_rubrik' => 'Remake atas pengerjaan barista ini per 100 item yang ia kerjakan. Makin kecil makin baik.',
                'is_active' => true,
            ],
            [
                'kode' => 'C5',
                'nama' => 'Kualitas Kerja',
                'tipe' => Kriteria::TIPE_BENEFIT,
                'sumber' => Kriteria::SUMBER_MANUAL,
                'bobot' => 0.1500,
                'deskripsi_rubrik' => 'Skala 1-5 dari manajer: 1 = buruk, 2 = kurang, 3 = cukup, 4 = baik, 5 = sangat baik.',
                'is_active' => true,
            ],
            [
                'kode' => 'C6',
                'nama' => 'Kerja Sama Tim',
                'tipe' => Kriteria::TIPE_BENEFIT,
                'sumber' => Kriteria::SUMBER_MANUAL,
                'bobot' => 0.1000,
                'deskripsi_rubrik' => 'Skala 1-5 dari penilaian sejawat dan catatan kejadian. Rumus penggabungan ditetapkan di MetrikService.',
                'is_active' => true,
            ],
        ];
    }

    private function kriteriaKasir(): array
    {
        return [
            [
                'kode' => 'C1',
                'nama' => 'Waktu Konfirmasi Pesanan',
                'tipe' => Kriteria::TIPE_COST,
                'sumber' => Kriteria::SUMBER_OTOMATIS,
                'bobot' => 0.0000,
                'deskripsi_rubrik' => 'NONAKTIF sampai fase QR meja: untuk pesanan yang dibuat kasir langsung, nilainya selalu 0. Aktifkan bersama pengaturan ulang bobot.',
                'is_active' => false,
            ],
            [
                'kode' => 'C2',
                'nama' => 'Persentase Kehadiran',
                'tipe' => Kriteria::TIPE_BENEFIT,
                'sumber' => Kriteria::SUMBER_OTOMATIS,
                'bobot' => 0.2500,
                'deskripsi_rubrik' => 'Hari hadir dibagi hari terjadwal, di luar izin yang disetujui.',
                'is_active' => true,
            ],
            [
                'kode' => 'C3',
                'nama' => 'Persentase Tepat Waktu',
                'tipe' => Kriteria::TIPE_BENEFIT,
                'sumber' => Kriteria::SUMBER_OTOMATIS,
                'bobot' => 0.2000,
                'deskripsi_rubrik' => 'Hari hadir tanpa keterlambatan dibagi hari hadir.',
                'is_active' => true,
            ],
            [
                'kode' => 'C4',
                'nama' => 'Rasio Pesanan Tanpa Void',
                'tipe' => Kriteria::TIPE_BENEFIT,
                'sumber' => Kriteria::SUMBER_OTOMATIS,
                'bobot' => 0.2000,
                'deskripsi_rubrik' => '1 dikurangi (pesanan void dibagi total pesanan) untuk pesanan yang dibuat kasir ini.',
                'is_active' => true,
            ],
            [
                'kode' => 'C5',
                'nama' => 'Kualitas Kerja',
                'tipe' => Kriteria::TIPE_BENEFIT,
                'sumber' => Kriteria::SUMBER_MANUAL,
                'bobot' => 0.2000,
                'deskripsi_rubrik' => 'Skala 1-5 dari manajer: 1 = buruk, 2 = kurang, 3 = cukup, 4 = baik, 5 = sangat baik.',
                'is_active' => true,
            ],
            [
                'kode' => 'C6',
                'nama' => 'Kerja Sama Tim',
                'tipe' => Kriteria::TIPE_BENEFIT,
                'sumber' => Kriteria::SUMBER_MANUAL,
                'bobot' => 0.1500,
                'deskripsi_rubrik' => 'Skala 1-5 dari penilaian sejawat dan catatan kejadian. Rumus penggabungan ditetapkan di MetrikService.',
                'is_active' => true,
            ],
        ];
    }
}