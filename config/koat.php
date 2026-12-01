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

        // Auto-Split Batch: batas maksimal item minuman (stasiun Bar) per tiket pengerjaan barista.
        // Pesanan dengan item bar melebihi angka ini otomatis dipecah ke beberapa batch paralel.
        'maks_item_per_batch' => (int) env('KOAT_ANTREAN_MAKS_ITEM_PER_BATCH', 4),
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

    'sejawat' => [
        // ASUMSI (D5): penilai dan dinilai wajib sama-sama hadir pada tanggal & shift_id yang sama
        // minimal sekian hari dalam rentang putaran 2 mingguan.
        'min_hari_shift_bersama' => (int) env('KOAT_SEJAWAT_MIN_HARI_SHIFT_BERSAMA', 5),

        // F-21: minimal 2 penilai unik agar skor sejawat dipakai; bila 5 atau lebih, tertinggi & terendah dibuang.
        'min_penilai' => (int) env('KOAT_SEJAWAT_MIN_PENILAI', 2),

        // F-22 (SEMENTARA): kepada karyawan yang dinilai, rata-rata rekan hanya ditampilkan bila penilai >= angka ini.
        'min_penilai_tampil' => (int) env('KOAT_SEJAWAT_MIN_PENILAI_TAMPIL', 3),

        'batas_penilai_buang_ekstrem' => (int) env('KOAT_SEJAWAT_BATAS_BUANG_EKSTREM', 5),

        // F-40: perilaku C6 bila penilai sejawat < min_penilai: 'manajer_saja' (skor C6 = skor manajer) atau 'kosong' (NULL).
        'fallback_c6' => (string) env('KOAT_SEJAWAT_FALLBACK_C6', 'manajer_saja'),

        // Bobot penggabungan C6 (Kerja Sama Tim): 50% sejawat + 50% penilaian/catatan manajer.
        'bobot_sejawat_c6' => (float) env('KOAT_SEJAWAT_BOBOT_C6', 0.5),
        'bobot_manajer_c6' => (float) env('KOAT_MANAJER_BOBOT_C6', 0.5),

        // ASUMSI (D6): draf 4 pertanyaan penilaian sejawat (skala 1-5).
        'pertanyaan' => [
            'membantu_rekan' => 'Membantu rekan saat kafe sedang ramai',
            'serah_terima_rapi' => 'Menjaga kerapian dan kebersihan saat serah terima shift',
            'komunikatif' => 'Komunikatif dan menyampaikan informasi pesanan/stok dengan jelas',
            'suasana_kerja' => 'Menjaga suasana kerja yang saling menghargai',
        ],
    ],

    'saw' => [
        // D10: peringkat hanya ditampilkan untuk kelompok dengan minimal sekian alternatif yang lolos.
        'min_kelompok_peringkat' => (int) env('KOAT_SAW_MIN_KELOMPOK_PERINGKAT', 3),

        // ASUMSI (D1 - Opsi B): angka patokan tetap terbaik dan terburuk yang bisa diterima per kriteria.
        // Skala linier dibatasi 0 sampai 1; membuat skor bermakna walau kelompok hanya 1 orang (kasir)
        // dan bisa dibandingkan antarbulan.
        'patokan' => [
            'barista' => [
                'C1' => ['terbaik' => (float) env('KOAT_PATOKAN_BARISTA_C1_TERBAIK', 45.0), 'terburuk' => (float) env('KOAT_PATOKAN_BARISTA_C1_TERBURUK', 240.0)],
                'C2' => ['terbaik' => (float) env('KOAT_PATOKAN_BARISTA_C2_TERBAIK', 1.0), 'terburuk' => (float) env('KOAT_PATOKAN_BARISTA_C2_TERBURUK', 0.70)],
                'C3' => ['terbaik' => (float) env('KOAT_PATOKAN_BARISTA_C3_TERBAIK', 1.0), 'terburuk' => (float) env('KOAT_PATOKAN_BARISTA_C3_TERBURUK', 0.60)],
                'C4' => ['terbaik' => (float) env('KOAT_PATOKAN_BARISTA_C4_TERBAIK', 0.0), 'terburuk' => (float) env('KOAT_PATOKAN_BARISTA_C4_TERBURUK', 10.0)],
                'C5' => ['terbaik' => (float) env('KOAT_PATOKAN_BARISTA_C5_TERBAIK', 5.0), 'terburuk' => (float) env('KOAT_PATOKAN_BARISTA_C5_TERBURUK', 1.0)],
                'C6' => ['terbaik' => (float) env('KOAT_PATOKAN_BARISTA_C6_TERBAIK', 5.0), 'terburuk' => (float) env('KOAT_PATOKAN_BARISTA_C6_TERBURUK', 1.0)],
            ],
            'kasir' => [
                'C1' => ['terbaik' => (float) env('KOAT_PATOKAN_KASIR_C1_TERBAIK', 15.0), 'terburuk' => (float) env('KOAT_PATOKAN_KASIR_C1_TERBURUK', 180.0)],
                'C2' => ['terbaik' => (float) env('KOAT_PATOKAN_KASIR_C2_TERBAIK', 1.0), 'terburuk' => (float) env('KOAT_PATOKAN_KASIR_C2_TERBURUK', 0.70)],
                'C3' => ['terbaik' => (float) env('KOAT_PATOKAN_KASIR_C3_TERBAIK', 1.0), 'terburuk' => (float) env('KOAT_PATOKAN_KASIR_C3_TERBURUK', 0.60)],
                'C4' => ['terbaik' => (float) env('KOAT_PATOKAN_KASIR_C4_TERBAIK', 1.0), 'terburuk' => (float) env('KOAT_PATOKAN_KASIR_C4_TERBURUK', 0.85)],
                'C5' => ['terbaik' => (float) env('KOAT_PATOKAN_KASIR_C5_TERBAIK', 5.0), 'terburuk' => (float) env('KOAT_PATOKAN_KASIR_C5_TERBURUK', 1.0)],
                'C6' => ['terbaik' => (float) env('KOAT_PATOKAN_KASIR_C6_TERBAIK', 5.0), 'terburuk' => (float) env('KOAT_PATOKAN_KASIR_C6_TERBURUK', 1.0)],
            ],
        ],

        // ASUMSI (D7): ambang predikat dan teks rekomendasi berlabel saran.
        'ambang_predikat' => [
            'sangat_baik' => (float) env('KOAT_SAW_AMBANG_SANGAT_BAIK', 0.85),
            'baik' => (float) env('KOAT_SAW_AMBANG_BAIK', 0.70),
            'cukup' => (float) env('KOAT_SAW_AMBANG_CUKUP', 0.50),
        ],
    ],

    'backup' => [
        // F-C4 (R13C-4): jaring pengaman backup per jam di Laravel Scheduler (-LewatiBilaHariIniAda).
        // Bawaan false agar tidak berjalan di lingkungan pengembangan maupun pengujian.
        'aktif' => (bool) env('KOAT_BACKUP_AKTIF', false),
        'folder' => (string) env('KOAT_BACKUP_FOLDER', 'D:\\BackupKoatCafe'),
        'opsi' => (string) env('KOAT_BACKUP_OPSI', 'C:\\ProgramData\\KoatCafe\\backup.cnf'),
    ],

    'karyawan' => [
        // ASUMSI A-BARU-2: batas panjang kata sandi karyawan (minimal 8 karakter sesuai R11-1, maksimal 72 batas bcrypt).
        'sandi_min' => (int) env('KOAT_KARYAWAN_SANDI_MIN', 8),
        'sandi_maks' => (int) env('KOAT_KARYAWAN_SANDI_MAKS', 72),
    ],

];