-- Uji batasan Tahap 4a. Aman dijalankan ulang: semua data dibatalkan (ROLLBACK).
-- Harapan: TEPAT 3 error -> 1048 (T1), 1452 (T6), 1451 (T7).
START TRANSACTION;

INSERT INTO jabatan (kode, nama, created_at, updated_at) VALUES
  ('uji_kasir', 'Uji Kasir', NOW(), NOW()),
  ('uji_barista', 'Uji Barista', NOW(), NOW());
SET @jk = (SELECT id FROM jabatan WHERE kode = 'uji_kasir');
SET @jb = (SELECT id FROM jabatan WHERE kode = 'uji_barista');

INSERT INTO karyawan (jabatan_id, nama, email, password, created_at, updated_at) VALUES
  (@jb, 'Barista A', 'a@uji.test', 'x', NOW(), NOW()),
  (@jb, 'Barista B', 'b@uji.test', 'x', NOW(), NOW()),
  (@jk, 'Kasir Uji', 'k@uji.test', 'x', NOW(), NOW());
SET @a = (SELECT id FROM karyawan WHERE email = 'a@uji.test');
SET @b = (SELECT id FROM karyawan WHERE email = 'b@uji.test');
SET @k = (SELECT id FROM karyawan WHERE email = 'k@uji.test');

INSERT INTO periode_penilaian (nama, tanggal_mulai, tanggal_selesai, created_at, updated_at)
VALUES ('Uji 4a', '2026-10-01', '2026-10-31', NOW(), NOW());
SET @per = (SELECT id FROM periode_penilaian WHERE nama = 'Uji 4a');

INSERT INTO kriteria (jabatan_id, kode, nama, tipe, sumber, bobot, created_at, updated_at)
VALUES (@jb, 'C1', 'Durasi', 'cost', 'otomatis', 0.3000, NOW(), NOW());
SET @k1 = (SELECT id FROM kriteria WHERE jabatan_id = @jb AND kode = 'C1');

INSERT INTO pesanan (kode, kasir_id, sumber, status, dikonfirmasi_at, dikonfirmasi_oleh, created_at, updated_at)
VALUES ('UJI4A-1', @k, 'kasir', 'antre', NOW(), @k, NOW(), NOW());
SET @p1 = (SELECT id FROM pesanan WHERE kode = 'UJI4A-1');

SELECT 'T1 penilaian dengan jabatan_id NULL -> HARUS DITOLAK (1048)' AS uji;
INSERT INTO penilaian (periode_penilaian_id, karyawan_id, penilai_id, jabatan_id, created_at, updated_at)
VALUES (@per, @a, @k, NULL, NOW(), NOW());

SELECT 'T2 penilaian dengan jabatan_id -> HARUS BERHASIL' AS uji;
INSERT INTO penilaian (periode_penilaian_id, karyawan_id, penilai_id, jabatan_id, created_at, updated_at)
VALUES (@per, @a, @k, @jb, NOW(), NOW());
SET @pen = (SELECT id FROM penilaian WHERE periode_penilaian_id = @per AND karyawan_id = @a);

SELECT 'T3 detail penilaian dengan nilai_mentah NULL + jumlah_sampel 0 -> HARUS BERHASIL' AS uji;
INSERT INTO detail_penilaian (penilaian_id, kriteria_id, nilai_mentah, jumlah_sampel, created_at, updated_at)
VALUES (@pen, @k1, NULL, 0, NOW(), NOW());

SELECT 'T4 pengerjaan asal (selesai) oleh barista A -> HARUS BERHASIL' AS uji;
INSERT INTO pengerjaan_pesanan (pesanan_id, barista_id, waktu_mulai, waktu_selesai, status, durasi_detik, created_at, updated_at)
VALUES (@p1, @a, NOW(), NOW(), 'selesai', 120, NOW(), NOW());
SET @orig = LAST_INSERT_ID();

SELECT 'T5 remake oleh barista B menunjuk ke pengerjaan asal A -> HARUS BERHASIL' AS uji;
INSERT INTO pengerjaan_pesanan (pesanan_id, barista_id, waktu_mulai, status, remake_dari_id, alasan_remake, created_at, updated_at)
VALUES (@p1, @b, NOW(), 'dikerjakan', @orig, 'Salah rasa', NOW(), NOW());

SELECT 'T6 remake menunjuk ke id yang tidak ada -> HARUS DITOLAK (1452)' AS uji;
INSERT INTO pengerjaan_pesanan (pesanan_id, barista_id, waktu_mulai, waktu_selesai, status, remake_dari_id, created_at, updated_at)
VALUES (@p1, @a, NOW(), NOW(), 'selesai', 999999999, NOW(), NOW());

SELECT 'T7 hapus pengerjaan asal yang punya remake -> HARUS DITOLAK (1451, RESTRICT)' AS uji;
DELETE FROM pengerjaan_pesanan WHERE id = @orig;

SELECT 'T8 remake dihitung untuk barista ASAL -> harapan: 1 baris, barista_asal = id_barista_a, jumlah_remake = 1' AS uji;
SELECT o.barista_id AS barista_asal, COUNT(*) AS jumlah_remake
FROM pengerjaan_pesanan r
JOIN pengerjaan_pesanan o ON o.id = r.remake_dari_id
GROUP BY o.barista_id;
SELECT @a AS id_barista_a;

ROLLBACK;
SELECT
  (SELECT COUNT(*) FROM penilaian)          AS penilaian_sisa,
  (SELECT COUNT(*) FROM detail_penilaian)   AS detail_sisa,
  (SELECT COUNT(*) FROM pengerjaan_pesanan) AS pengerjaan_sisa;