<?php

/**
 * Pembuktian konkurensi dengan proses PHP paralel sungguhan terhadap service asli.
 *
 * Jalankan:  php tests/Konkurensi/jalankan.php [jumlah_putaran] [awalan_skenario]
 *            putaran bawaan 10; awalan_skenario mis. K6 menjalankan hanya skenario itu.
 *
 * Sengaja di luar tests/Feature: PHPUnit membungkus tiap uji dalam transaksi, sehingga proses lain
 * tidak bisa melihat datanya. Di sini data benar-benar di-commit ke database uji (_test).
 */

require_once __DIR__.'/boot.php';

use App\Models\Absensi;
use App\Models\Jabatan;
use App\Models\JadwalKerja;
use App\Models\Karyawan;
use App\Models\PengerjaanPesanan;
use App\Models\PeriodePenilaian;
use App\Models\Pesanan;
use App\Models\Shift;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

// ---------------------------------------------------------------- pembantu data

function bersihkan(): void
{
    Schema::disableForeignKeyConstraints();

    foreach (['audit_log', 'penilaian_sejawat', 'periode_penilaian', 'izin_pulang_awal', 'absensi', 'jadwal_kerja', 'pengerjaan_pesanan', 'detail_pesanan', 'pesanan', 'karyawan'] as $tabel) {
        DB::table($tabel)->truncate();
    }

    Schema::enableForeignKeyConstraints();
}

function jabatanUji(string $kode): Jabatan
{
    return Jabatan::firstOrCreate(['kode' => $kode], ['nama' => ucfirst($kode)]);
}

function karyawanUji(string $kodeJabatan, string $nama, bool $denganPin = false): Karyawan
{
    static $urut = 0;
    $urut++;

    $atribut = [
        'jabatan_id' => jabatanUji($kodeJabatan)->id,
        'nama' => $nama,
        'email' => "konkurensi{$urut}@uji.test",
        'password' => 'rahasia-uji',
        'is_active' => true,
    ];

    if ($denganPin) {
        $atribut += ['pin_hash' => Hash::make(PIN_UJI), 'pin_attempts' => 0, 'pin_locked_until' => null];
    }

    $karyawan = new Karyawan();
    $karyawan->forceFill($atribut)->save();

    return $karyawan;
}

function baristaHadir(string $nama): Karyawan
{
    $barista = karyawanUji('barista', $nama, true);

    $shift = Shift::firstOrCreate(
        ['nama' => 'Uji Konkurensi'],
        ['jam_mulai' => '07:00:00', 'jam_selesai' => '13:00:00', 'toleransi_terlambat_menit' => 15]
    );

    $jadwal = new JadwalKerja();
    $jadwal->fill([
        'karyawan_id' => $barista->id,
        'shift_id' => $shift->id,
        'tanggal' => now()->toDateString(),
    ])->save();

    Absensi::create([
        'jadwal_kerja_id' => $jadwal->id,
        'karyawan_id' => $barista->id,
        'waktu_masuk' => now()->subHour(),
    ]);

    return $barista;
}

function pesananUji(string $kode, string $status, int $umurDetik): Pesanan
{
    $pesanan = new Pesanan();
    $pesanan->fill(['kode' => $kode, 'sumber' => 'kasir', 'total' => 0]);
    $pesanan->forceFill(['status' => $status, 'dikonfirmasi_at' => now()->subSeconds($umurDetik)])->save();

    return $pesanan;
}

/** $selesaiMenitLalu null = masih dikerjakan. */
function pengerjaanUji(Pesanan $pesanan, Karyawan $barista, string $status, ?int $selesaiMenitLalu = null): PengerjaanPesanan
{
    $pengerjaan = new PengerjaanPesanan();
    $pengerjaan->forceFill([
        'pesanan_id' => $pesanan->id,
        'barista_id' => $barista->id,
        'waktu_mulai' => now()->subMinutes(($selesaiMenitLalu ?? 0) + 5),
        'waktu_selesai' => $selesaiMenitLalu === null ? null : now()->subMinutes($selesaiMenitLalu),
        'status' => $status,
        'durasi_detik' => $selesaiMenitLalu === null ? null : 300,
    ])->save();

    return $pengerjaan;
}

// ---------------------------------------------------------------- menjalankan proses paralel

/**
 * @param  array<int, array{0: string, 1: int, 2: int}>  $kerja  [jenis, a, b]
 * @return array<int, array<string, mixed>>
 */
function jalankanParalel(array $kerja): array
{
    // Jeda cukup panjang agar semua proses sempat menyalakan Laravel sebelum titik start.
    $titikStart = microtime(true) + 3.0;
    $lingkungan = array_merge(getenv(), ['DB_DATABASE' => DB_UJI, 'APP_ENV' => 'testing', 'BCRYPT_ROUNDS' => '4']);

    $proses = [];
    $pipa = [];

    foreach ($kerja as $i => [$jenis, $a, $b]) {
        $proses[$i] = proc_open(
            [PHP_BINARY, __DIR__.'/pekerja.php', $jenis, (string) $a, (string) $b, (string) $titikStart],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipa[$i],
            null,
            $lingkungan
        );
    }

    $hasil = [];

    foreach ($proses as $i => $p) {
        $keluar = trim((string) stream_get_contents($pipa[$i][1]));
        $galat = trim((string) stream_get_contents($pipa[$i][2]));
        proc_close($p);

        $baris = array_values(array_filter(array_map('trim', explode("\n", $keluar)), fn ($x) => $x !== ''));
        $json = $baris === [] ? null : json_decode(end($baris), true);

        $hasil[] = is_array($json)
            ? $json
            : ['jenis' => $kerja[$i][0], 'hasil' => 'WORKER_MATI: '.mb_substr($galat !== '' ? $galat : $keluar, 0, 200), 'telat_siap' => false];
    }

    return $hasil;
}

// ---------------------------------------------------------------- pemeriksaan

/**
 * @param  array<int, array<string, mixed>>  $hasil
 * @param  array<string, int|array{0: int, 1: int}>  $harap  kunci "jenis:hasil" => jumlah, atau [min, maks]
 * @return array{0: array<string, int>, 1: array<int, string>}
 */
function periksaHasil(array $hasil, array $harap): array
{
    $tally = [];

    foreach ($hasil as $h) {
        $kunci = $h['jenis'].':'.$h['hasil'];
        $tally[$kunci] = ($tally[$kunci] ?? 0) + 1;
    }

    $masalah = [];

    foreach ($tally as $kunci => $n) {
        if (! array_key_exists($kunci, $harap)) {
            $masalah[] = "hasil tak terduga: {$kunci} (x{$n})";
        }
    }

    foreach ($harap as $kunci => $batas) {
        [$min, $maks] = is_array($batas) ? $batas : [$batas, $batas];
        $n = $tally[$kunci] ?? 0;

        if ($n < $min || $n > $maks) {
            $masalah[] = "{$kunci}: {$n}, diharapkan ".($min === $maks ? (string) $min : "{$min} sampai {$maks}");
        }
    }

    return [$tally, $masalah];
}

/**
 * Hal-hal yang HARUS selalu benar di database, apa pun urutan prosesnya.
 *
 * @param  array<string, int>  $tally
 * @return array<int, string>
 */
function periksaInvarian(array $tally): array
{
    $masalah = [];

    $ganda = DB::table('pengerjaan_pesanan')->where('status', 'dikerjakan')
        ->groupBy('pesanan_id')->havingRaw('COUNT(*) > 1')->pluck('pesanan_id')->count();
    if ($ganda > 0) {
        $masalah[] = "{$ganda} pesanan punya lebih dari satu pengerjaan aktif";
    }

    $ganda = DB::table('pengerjaan_pesanan')->where('status', 'dikerjakan')
        ->groupBy('barista_id')->havingRaw('COUNT(*) > 1')->pluck('barista_id')->count();
    if ($ganda > 0) {
        $masalah[] = "{$ganda} barista punya lebih dari satu pekerjaan aktif";
    }

    $diproses = DB::table('pesanan')->where('status', 'diproses')->count();
    $aktif = DB::table('pengerjaan_pesanan')->where('status', 'dikerjakan')->count();
    if ($diproses !== $aktif) {
        $masalah[] = "pesanan berstatus diproses = {$diproses}, pengerjaan aktif = {$aktif} (harus sama)";
    }

    // Pekerjaan aktif hanya boleh dimiliki karyawan yang absensinya masih terbuka (belum pulang).
    $kerjaTanpaAbsensi = DB::table('pengerjaan_pesanan as p')
        ->where('p.status', 'dikerjakan')
        ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('absensi as a')
            ->whereColumn('a.karyawan_id', 'p.barista_id')->whereNull('a.waktu_pulang'))
        ->count();
    if ($kerjaTanpaAbsensi > 0) {
        $masalah[] = "{$kerjaTanpaAbsensi} pengerjaan aktif milik karyawan yang sudah absen pulang";
    }

    // Audit ditulis di dalam transaksi yang sama: jumlahnya harus persis sama dengan operasi yang sukses.
    foreach (['klaim' => 'antrean.klaim', 'lepas' => 'antrean.lepas', 'remake' => 'pesanan.remake', 'pulang' => 'absensi.pulang', 'sejawat' => 'sejawat.kirim'] as $jenis => $aksi) {
        $sukses = $tally["{$jenis}:sukses"] ?? 0;
        $audit = DB::table('audit_log')->where('aksi', $aksi)->count();

        if ($audit !== $sukses) {
            $masalah[] = "audit [{$aksi}] = {$audit} baris, operasi sukses = {$sukses}";
        }
    }

    return $masalah;
}

// ---------------------------------------------------------------- skenario

$skenario = [
    'K1  6 barista berebut 1 pesanan' => function (): array {
        $kerja = [];
        for ($i = 1; $i <= 6; $i++) {
            $kerja[] = ['klaim', baristaHadir("Barista {$i}")->id, 0];
        }
        pesananUji('K1-1', Pesanan::STATUS_ANTRE, 100);

        return ['kerja' => $kerja, 'harap' => ['klaim:sukses' => 1, 'klaim:aturan:antrean_kosong' => 5]];
    },

    'K2  6 barista, 6 pesanan (semua kebagian)' => function (): array {
        $kerja = [];
        for ($i = 1; $i <= 6; $i++) {
            $kerja[] = ['klaim', baristaHadir("Barista {$i}")->id, 0];
            pesananUji("K2-{$i}", Pesanan::STATUS_ANTRE, 100 - $i);
        }

        return ['kerja' => $kerja, 'harap' => ['klaim:sukses' => 6]];
    },

    'K3  1 barista, 8 klik serentak, 5 pesanan' => function (): array {
        $barista = baristaHadir('Barista Klik Ganda');
        for ($i = 1; $i <= 5; $i++) {
            pesananUji("K3-{$i}", Pesanan::STATUS_ANTRE, 100 - $i);
        }

        return [
            'kerja' => array_fill(0, 8, ['klaim', $barista->id, 0]),
            'harap' => ['klaim:sukses' => 1, 'klaim:aturan:sudah_ada_pekerjaan_aktif' => 7],
        ];
    },

    'K4  6 remake serentak pada 1 pesanan' => function (): array {
        $asal = karyawanUji('barista', 'Barista Asal');
        $pesanan = pesananUji('K4-1', Pesanan::STATUS_SELESAI, 1800);
        pengerjaanUji($pesanan, $asal, PengerjaanPesanan::STATUS_SELESAI, 10);

        $kerja = [];
        foreach (['kasir', 'kasir', 'kasir', 'manajer', 'manajer', 'manajer'] as $i => $kode) {
            $kerja[] = ['remake', karyawanUji($kode, "Pelaku {$i}")->id, $pesanan->id];
        }

        return ['kerja' => $kerja, 'harap' => ['remake:sukses' => 1, 'remake:aturan:status_tidak_valid' => 5]];
    },

    'K5  campuran: lepas + remake + 4 klaim' => function (): array {
        $pemilik = baristaHadir('Barista Pemilik');
        $asal = karyawanUji('barista', 'Barista Asal');
        $kasir = karyawanUji('kasir', 'Kasir Uji');

        $dikerjakan = pesananUji('K5-1', Pesanan::STATUS_DIPROSES, 400);
        $pengerjaan = pengerjaanUji($dikerjakan, $pemilik, PengerjaanPesanan::STATUS_DIKERJAKAN);

        $selesai = pesananUji('K5-2', Pesanan::STATUS_SELESAI, 900);
        pengerjaanUji($selesai, $asal, PengerjaanPesanan::STATUS_SELESAI, 5);

        pesananUji('K5-3', Pesanan::STATUS_ANTRE, 300);
        pesananUji('K5-4', Pesanan::STATUS_ANTRE, 200);

        $kerja = [['lepas', $pemilik->id, $pengerjaan->id], ['remake', $kasir->id, $selesai->id]];
        for ($i = 1; $i <= 4; $i++) {
            $kerja[] = ['klaim', baristaHadir("Barista Klaim {$i}")->id, 0];
        }

        // Antrean yang tersedia: K5-3 dan K5-4 pasti ada; K5-1 dan K5-2 ikut ada bila lepas/remake lebih dulu.
        return ['kerja' => $kerja, 'harap' => [
            'lepas:sukses' => 1,
            'remake:sukses' => 1,
            'klaim:sukses' => [2, 4],
            'klaim:aturan:antrean_kosong' => [0, 2],
        ]];
    },

    'K6  klaim vs pulang, karyawan yang sama' => function (): array {
        $barista = baristaHadir('Barista Pulang');
        pesananUji('K6-1', Pesanan::STATUS_ANTRE, 100);

        $kerja = [];
        for ($i = 0; $i < 3; $i++) {
            $kerja[] = ['klaim', $barista->id, 0];
            $kerja[] = ['pulang', $barista->id, 0];
        }

        // Pemegang kunci karyawan pertama selalu berhasil; sisanya mengikuti keadaan yang ia tinggalkan.
        return ['kerja' => $kerja, 'harap' => [
            ['klaim:sukses' => 1, 'klaim:aturan:sudah_ada_pekerjaan_aktif' => 2, 'pulang:aturan:pekerjaan_masih_aktif' => 3],
            ['pulang:sukses' => 1, 'pulang:aturan:sudah_absen_pulang' => 2, 'klaim:aturan:belum_absen_masuk' => 3],
        ]];
    },

    'K7  6 kiriman penilaian sejawat serentak pada pasangan yang sama' => function (): array {
        $penilai = karyawanUji('barista', 'Penilai K7');
        $dinilai = karyawanUji('barista', 'Dinilai K7');
        $shift = Shift::firstOrCreate(
            ['nama' => 'Uji Konkurensi'],
            ['jam_mulai' => '07:00:00', 'jam_selesai' => '13:00:00', 'toleransi_terlambat_menit' => 15]
        );

        PeriodePenilaian::create([
            'nama' => 'Oktober 2026',
            'tanggal_mulai' => now()->subDays(10)->toDateString(),
            'tanggal_selesai' => now()->toDateString(),
        ]);

        // 5 hari hadir bersama pada tanggal dan shift yang sama.
        for ($h = 1; $h <= 5; $h++) {
            $tgl = now()->subDays($h)->toDateString();
            foreach ([$penilai, $dinilai] as $k) {
                $j = new JadwalKerja(['karyawan_id' => $k->id, 'shift_id' => $shift->id, 'tanggal' => $tgl]);
                $j->forceFill(['status' => JadwalKerja::STATUS_HADIR])->save();
            }
        }

        return [
            'kerja' => array_fill(0, 6, ['sejawat', $penilai->id, $dinilai->id]),
            'harap' => ['sejawat:sukses' => 1, 'sejawat:aturan:penilaian_sejawat_sudah_ada' => 5],
        ];
    },
];

// ---------------------------------------------------------------- jalankan

$putaran = max(1, (int) ($argv[1] ?? 10));
$saring = $argv[2] ?? null;

echo 'Database uji : '.DB::connection()->getDatabaseName()."\n";
echo "Putaran      : {$putaran} per skenario\n";
echo "Menyiapkan skema (migrate:fresh) ...\n";

if (Artisan::call('migrate:fresh', ['--force' => true]) !== 0) {
    echo Artisan::output();
    exit(1);
}

$semuaLulus = true;

foreach ($skenario as $nama => $siapkan) {
    if ($saring !== null && ! str_starts_with($nama, $saring)) {
        continue;
    }

    $total = [];
    $semuaMasalah = [];
    $telat = 0;

    for ($putar = 1; $putar <= $putaran; $putar++) {
        bersihkan();
        ['kerja' => $kerja, 'harap' => $harap] = $siapkan();

        $hasil = jalankanParalel($kerja);
        $telat += count(array_filter($hasil, fn ($h) => ! empty($h['telat_siap'])));

        // $harap berupa satu peta, atau daftar peta bila ada beberapa kemungkinan yang sah.
        $terbaik = null;
        foreach (array_is_list($harap) ? $harap : [$harap] as $kemungkinan) {
            [$tallyCoba, $masalahCoba] = periksaHasil($hasil, $kemungkinan);

            if ($terbaik === null || count($masalahCoba) < count($terbaik[1])) {
                $terbaik = [$tallyCoba, $masalahCoba];
            }
            if ($masalahCoba === []) {
                break;
            }
        }
        [$tally, $masalah] = $terbaik;
        $masalah = array_merge($masalah, periksaInvarian($tally));

        foreach ($tally as $kunci => $n) {
            $total[$kunci] = ($total[$kunci] ?? 0) + $n;
        }
        foreach ($masalah as $m) {
            $semuaMasalah[] = "putaran {$putar}: {$m}";
        }
    }

    ksort($total);
    $lulus = $semuaMasalah === [];
    $semuaLulus = $semuaLulus && $lulus;

    echo "\n".($lulus ? '[LULUS]' : '[GAGAL]')." {$nama}\n";
    echo '   hasil total: '.json_encode($total, JSON_UNESCAPED_UNICODE)."\n";

    if ($telat > 0) {
        echo "   catatan: {$telat} proses baru siap setelah titik start (kurang serempak); bukti jadi lebih lemah.\n";
    }

    foreach (array_slice($semuaMasalah, 0, 6) as $m) {
        echo "   - {$m}\n";
    }
    if (count($semuaMasalah) > 6) {
        echo '   - ... dan '.(count($semuaMasalah) - 6)." masalah lain\n";
    }
}

bersihkan();

echo "\n".($semuaLulus ? 'SEMUA SKENARIO LULUS.' : 'ADA SKENARIO GAGAL.')."\n";
exit($semuaLulus ? 0 : 1);