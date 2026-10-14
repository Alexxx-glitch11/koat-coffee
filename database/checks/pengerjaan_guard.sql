-- Uji penjaga "satu pekerjaan aktif". Aman dijalankan ulang: semua data dibatalkan (ROLLBACK).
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

INSERT INTO pesanan (kode, kasir_id, sumber, status, dikonfirmasi_at, dikonfirmasi_oleh, created_at, updated_at) VALUES
  ('UJI-1', @k, 'kasir', 'antre', NOW(), @k, NOW(), NOW()),
  ('UJI-2', @k, 'kasir', 'antre', NOW(), @k, NOW(), NOW());
SET @p1 = (SELECT id FROM pesanan WHERE kode = 'UJI-1');
SET @p2 = (SELECT id FROM pesanan WHERE kode = 'UJI-2');

SELECT 'T1 A ambil pesanan 1 -> HARUS BERHASIL' AS uji;
INSERT INTO pengerjaan_pesanan (pesanan_id, barista_id, waktu_mulai, status, created_at, updated_at)
VALUES (@p1, @a, NOW(), 'dikerjakan', NOW(), NOW());

SELECT 'T2 A ambil pesanan 2 saat masih aktif -> HARUS DITOLAK (error 1062)' AS uji;
INSERT INTO pengerjaan_pesanan (pesanan_id, barista_id, waktu_mulai, status, created_at, updated_at)
VALUES (@p2, @a, NOW(), 'dikerjakan', NOW(), NOW());

SELECT 'T3 B ambil pesanan 1 yang sedang dikerjakan A -> HARUS DITOLAK (error 1062)' AS uji;
INSERT INTO pengerjaan_pesanan (pesanan_id, barista_id, waktu_mulai, status, created_at, updated_at)
VALUES (@p1, @b, NOW(), 'dikerjakan', NOW(), NOW());

SELECT 'T4 A melepas pesanan 1 -> HARUS BERHASIL' AS uji;
UPDATE pengerjaan_pesanan SET status = 'dilepas' WHERE pesanan_id = @p1 AND barista_id = @a;

SELECT 'T5 B ambil pesanan 1 setelah dilepas -> HARUS BERHASIL' AS uji;
INSERT INTO pengerjaan_pesanan (pesanan_id, barista_id, waktu_mulai, status, created_at, updated_at)
VALUES (@p1, @b, NOW(), 'dikerjakan', NOW(), NOW());

SELECT 'T6 A ambil pesanan 2 setelah melepas -> HARUS BERHASIL' AS uji;
INSERT INTO pengerjaan_pesanan (pesanan_id, barista_id, waktu_mulai, status, created_at, updated_at)
VALUES (@p2, @a, NOW(), 'dikerjakan', NOW(), NOW());

SELECT 'T7 riwayat selesai boleh banyak untuk barista yang sama -> HARUS BERHASIL' AS uji;
UPDATE pengerjaan_pesanan SET status = 'selesai' WHERE pesanan_id = @p2 AND barista_id = @a;
INSERT INTO pengerjaan_pesanan (pesanan_id, barista_id, waktu_mulai, status, created_at, updated_at)
VALUES (@p1, @a, NOW(), 'selesai', NOW(), NOW());

SELECT 'KEADAAN AKHIR (id boleh melompat karena insert yang ditolak)' AS uji;
SELECT id, pesanan_id, barista_id, status, barista_aktif, pesanan_aktif
FROM pengerjaan_pesanan ORDER BY id;

ROLLBACK;
SELECT COUNT(*) AS sisa_baris_pengerjaan_setelah_rollback FROM pengerjaan_pesanan;