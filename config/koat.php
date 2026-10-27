<?php

return [

    'pin' => [
        // Salah PIN sebanyak ini berturut-turut mengunci PIN karyawan itu selama kunci_menit.
        'maks_percobaan' => (int) env('KOAT_PIN_MAKS_PERCOBAAN', 5),
        'kunci_menit' => (int) env('KOAT_PIN_KUNCI_MENIT', 5),
    ],

    'antrean' => [
        // Durasi pengerjaan satu pesanan di luar rentang ini ditandai outlier untuk ditinjau manajer.
        // Angka awal adalah asumsi, belum diukur di kafe.
        'durasi_min_detik' => (int) env('KOAT_DURASI_MIN_DETIK', 20),
        'durasi_maks_detik' => (int) env('KOAT_DURASI_MAKS_DETIK', 1200),

        // Absensi terbuka yang lebih tua dari ini tidak dianggap hadir (kemungkinan lupa absen pulang).
        'maks_jam_sejak_masuk' => (int) env('KOAT_MAKS_JAM_SEJAK_MASUK', 16),

        // ASUMSI: interval penyegaran berkala sederhana (polling) untuk layar antrean bar dalam detik.
        'polling_detik' => (int) env('KOAT_ANTREAN_POLLING_DETIK', 10),
    ],

    'remake' => [
        // Remake boleh dicatat paling lama sekian menit setelah pengerjaan terakhir pesanan selesai.
        'batas_menit' => (int) env('KOAT_REMAKE_BATAS_MENIT', 60),
    ],

    'absensi' => [
        // Absen masuk dibuka sekian menit sebelum jam mulai shift dan ditutup saat shift berakhir.
        // Angka awal adalah asumsi, belum dibicarakan dengan kafe.
        'jendela_masuk_sebelum_menit' => (int) env('KOAT_ABSEN_JENDELA_SEBELUM_MENIT', 30),

        // Pulang lebih awal dari jam selesai shift dihitung pulang awal bila selisihnya melebihi ini.
        'pulang_awal_toleransi_menit' => (int) env('KOAT_ABSEN_PULANG_AWAL_TOLERANSI_MENIT', 0),

        // Tombol absen hanya berlaku dari jaringan kafe. Daftar IP atau CIDR dipisah koma,
        // misalnya "192.168.1.0/24". KOSONG = tidak dibatasi (aman untuk pengembangan, SET di produksi).
        // Server lokal di kafe melihat IP LAN klien, jadi pembatasan ini andal; di hosting publik
        // yang terlihat hanya IP publik kafe, dan itu tidak stabil bila ISP memakai CGNAT.
        'ip_diizinkan' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('KOAT_ABSEN_IP_DIIZINKAN', ''))
        ))),
    ],

    'shift' => [
        // ASUMSI (D3): toleransi terlambat bawaan untuk shift baru dari seeder, belum dikonfirmasi kafe.
        'toleransi_terlambat_menit' => (int) env('KOAT_SHIFT_TOLERANSI_TERLAMBAT_MENIT', 15),
    ],

    'izin' => [
        // Izin pulang awal boleh diajukan paling lama sekian hari setelah tanggal jadwal (retroaktif).
        'maks_retroaktif_hari' => (int) env('KOAT_IZIN_MAKS_RETROAKTIF_HARI', 2),

        // Izin pulang awal disetujui sekian kali atau lebih dalam sebulan: ditandai untuk ditinjau manajer.
        'batas_sering_per_bulan' => (int) env('KOAT_IZIN_BATAS_SERING_PER_BULAN', 3),
    ],

    'penilaian' => [
        // Syarat data minimum agar nilai otomatis dihitung; di bawahnya nilainya NULL ("data tidak cukup"), bukan 0.
        // min_shift berlaku untuk kehadiran (hari hadir + alpa) dan tepat waktu (hari hadir); min_item untuk durasi,
        // remake (item yang dikerjakan), dan void (pesanan yang dibuat kasir).
        'min_shift' => (int) env('KOAT_PENILAIAN_MIN_SHIFT', 8),
        'min_item' => (int) env('KOAT_PENILAIAN_MIN_ITEM', 30),

        // Pengerjaan yang ditandai outlier tidak ikut rata-rata durasi. Datanya tetap tersimpan dan jumlahnya
        // selalu ditampilkan di keterangan nilai, supaya tidak ada yang hilang diam-diam.
        'kecualikan_outlier' => (bool) env('KOAT_PENILAIAN_KECUALIKAN_OUTLIER', true),

        // Kredit kehadiran untuk satu hari hadir yang diakhiri pulang awal tanpa izin yang disetujui
        // (hari hadir normal bernilai 1). Disepakati 0,5.
        'kredit_pulang_awal_tanpa_izin' => (float) env('KOAT_PENILAIAN_KREDIT_PULANG_AWAL', 0.5),
    ],

];