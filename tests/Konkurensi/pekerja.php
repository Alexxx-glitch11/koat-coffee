<?php

/**
 * Satu proses pekerja: menjalankan SATU operasi service asli, lalu mencetak hasilnya sebagai JSON.
 * Dipanggil oleh jalankan.php, bukan untuk dijalankan manual.
 *
 * Argumen: jenis a b titikStart
 *   klaim : a = id barista
 *   lepas : a = id barista pemilik, b = id pengerjaan
 *   remake: a = id pelaku (kasir/manajer), b = id pesanan
 *   pulang: a = id karyawan yang absen pulang
 */

require_once __DIR__.'/boot.php';

use App\Exceptions\AturanBisnisException;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use App\Models\PeriodePenilaian;
use App\Models\Pesanan;
use App\Services\AbsensiService;
use App\Services\AntreanService;
use App\Services\PenilaianSejawatService;
use App\Services\RemakeService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

// Uji tidak boleh bergantung pada .env: pembatasan IP absen dimatikan.
config(['koat.absensi.ip_diizinkan' => []]);

[, $jenis, $a, $b, $titikStart] = $argv;

$hasil = [
    'jenis' => $jenis,
    'hasil' => 'belum_selesai',
    // Benar bila proses ini baru siap SETELAH titik start: uji menjadi kurang serempak.
    'telat_siap' => microtime(true) > (float) $titikStart,
];

while (microtime(true) < (float) $titikStart) {
    // Menunggu: semua proses dilepas pada saat yang sama.
}

if ($jenis === 'pulang') {
    // Klaim melewati verifikasi PIN dulu sebelum sampai ke kunci, jadi tanpa jeda "pulang" hampir selalu
    // lebih dulu. Jeda acak 0-80 ms membuat kedua urutan (klaim dulu / pulang dulu) benar-benar terjadi.
    usleep(random_int(0, 80000));
}

try {
    switch ($jenis) {
        case 'klaim':
            $barista = Karyawan::with('jabatan')->findOrFail((int) $a);
            app(AntreanService::class)->klaimBerikutnya($barista, PIN_UJI);
            break;

        case 'lepas':
            $pelaku = Karyawan::with('jabatan')->findOrFail((int) $a);
            $pengerjaan = PengerjaanPesanan::findOrFail((int) $b);
            app(AntreanService::class)->lepas($pelaku, $pengerjaan, 'Uji konkurensi: lepas');
            break;

        case 'remake':
            $pelaku = Karyawan::with('jabatan')->findOrFail((int) $a);
            $pesanan = Pesanan::findOrFail((int) $b);
            app(RemakeService::class)->catat($pesanan, $pelaku, 'Uji konkurensi: remake');
            break;

        case 'pulang':
            $karyawan = Karyawan::with('jabatan')->findOrFail((int) $a);
            app(AbsensiService::class)->pulang($karyawan, null);
            break;

        case 'sejawat':
            $penilai = Karyawan::with('jabatan')->findOrFail((int) $a);
            $dinilai = Karyawan::with('jabatan')->findOrFail((int) $b);
            $periode = PeriodePenilaian::firstOrFail();
            app(PenilaianSejawatService::class)->kirim(
                $penilai,
                $dinilai,
                $periode,
                1,
                Carbon::parse($periode->tanggal_mulai),
                Carbon::parse($periode->tanggal_selesai),
                [
                    'membantu_rekan' => 4,
                    'serah_terima_rapi' => 5,
                    'komunikatif' => 4,
                    'suasana_kerja' => 5,
                ]
            );
            break;

        default:
            throw new InvalidArgumentException("Jenis operasi tidak dikenal: {$jenis}");
    }

    $hasil['hasil'] = 'sukses';
} catch (AturanBisnisException $e) {
    // Dua kode ini hanya muncul lewat jaring pengaman unique index (catch UniqueConstraintViolationException
    // di AntreanService), artinya penguncian baris tidak berhasil menyerialisasi permintaan.
    // SUDAH_ADA_PEKERJAAN_AKTIF dari pemeriksaan biasa punya pesan yang lebih panjang.
    $lewatJaring = $e->kode === AturanBisnisException::PESANAN_SUDAH_DIAMBIL
        || ($e->kode === AturanBisnisException::SUDAH_ADA_PEKERJAAN_AKTIF
            && $e->getMessage() === 'Anda masih mengerjakan pesanan lain.')
        || ($e->kode === AturanBisnisException::PENILAIAN_SEJAWAT_SUDAH_ADA
            && $e->getMessage() === 'Penilaian sejawat ganda terdeteksi.');

    $hasil['hasil'] = $lewatJaring ? 'JARING_PENGAMAN' : 'aturan:'.$e->kode;
} catch (QueryException $e) {
    $kode = (int) ($e->errorInfo[1] ?? ($e->getPrevious()->errorInfo[1] ?? 0));

    $hasil['hasil'] = match (true) {
        $kode === 1213 || str_contains($e->getMessage(), 'Deadlock') => 'DEADLOCK',
        $kode === 1205 => 'LOCK_TIMEOUT',
        default => 'ERROR_SQL_'.$kode.': '.mb_substr($e->getMessage(), 0, 160),
    };
} catch (Throwable $e) {
    $hasil['hasil'] = 'ERROR: '.$e::class.': '.mb_substr($e->getMessage(), 0, 160);
}

echo "\n".json_encode($hasil, JSON_UNESCAPED_UNICODE)."\n";