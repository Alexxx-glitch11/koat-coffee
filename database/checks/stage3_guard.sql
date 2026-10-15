-- Uji batasan Tahap 3. Aman dijalankan ulang: semua data dibatalkan (ROLLBACK).
-- Harapan: TEPAT 7 error -> 1062 x5, 1048 x1, 1451 x1.
START TRANSACTION;

INSERT INTO jabatan (kode, nama, created_at, updated_at) VALUES
  ('uji_a', 'Uji A', NOW(), NOW()),
  ('uji_b', 'Uji B', NOW(), NOW());
SET @ja = (SELECT id FROM jabatan WHERE kode = 'uji_a');
SET @jb = (SELECT id FROM jabatan WHERE kode = 'uji_b');

INSERT INTO karyawan (jabatan_id, nama, email, password, created_at, updated_at) VALUES
  (@ja, 'Penilai', 'p@uji.test', 'x', NOW(), NOW()),
  (@ja, 'Dinilai', 'd@uji.test', 'x', NOW(), NOW());
SET @p = (SELECT id FROM karyawan WHERE email = 'p@uji.test');
SET @d = (SELECT id FROM karyawan WHERE email = 'd@uji.test');

INSERT INTO periode_penilaian (nama, tanggal_mulai, tanggal_selesai, created_at, updated_at)
VALUES ('Uji', '2026-10-01', '2026-10-31', NOW(), NOW());
SET @per = (SELECT id FROM periode_penilaian WHERE nama = 'Uji');

INSERT INTO kriteria (jabatan_id, kode, nama, tipe, sumber, bobot, created_at, updated_at)
VALUES (@ja, 'C1', 'Durasi', 'cost', 'otomatis', 0.3000, NOW(), NOW());
SET @k1 = (SELECT id FROM kriteria WHERE jabatan_id = @ja AND kode = 'C1');

SELECT 'T1 kriteria dengan kode sama di jabatan yang sama -> HARUS DITOLAK (1062)' AS uji;
INSERT INTO kriteria (jabatan_id, kode, nama, tipe, sumber, bobot, created_at, updated_at)
VALUES (@ja, 'C1', 'Duplikat', 'benefit', 'manual', 0.1000, NOW(), NOW());

SELECT 'T2 kode sama di jabatan lain -> HARUS BERHASIL' AS uji;
INSERT INTO kriteria (jabatan_id, kode, nama, tipe, sumber, bobot, created_at, updated_at)
VALUES (@jb, 'C1', 'Durasi B', 'cost', 'otomatis', 0.3000, NOW(), NOW());

SELECT 'T3 kriteria tanpa jabatan -> HARUS DITOLAK (1048)' AS uji;
INSERT INTO kriteria (jabatan_id, kode, nama, tipe, sumber, bobot, created_at, updated_at)
VALUES (NULL, 'CX', 'Tanpa jabatan', 'benefit', 'manual', 0.1000, NOW(), NOW());

SELECT 'T4 penilaian pertama -> HARUS BERHASIL' AS uji;
INSERT INTO penilaian (periode_penilaian_id, karyawan_id, penilai_id, jabatan_id, created_at, updated_at)
VALUES (@per, @d, @p, @ja, NOW(), NOW());
SET @pen = (SELECT id FROM penilaian WHERE periode_penilaian_id = @per AND karyawan_id = @d);

SELECT 'T5 penilaian kedua untuk karyawan+periode yang sama -> HARUS DITOLAK (1062)' AS uji;
INSERT INTO penilaian (periode_penilaian_id, karyawan_id, penilai_id, jabatan_id, created_at, updated_at)
VALUES (@per, @d, @p, @ja, NOW(), NOW());

SELECT 'T6 detail penilaian pertama -> HARUS BERHASIL' AS uji;
INSERT INTO detail_penilaian (penilaian_id, kriteria_id, nilai_mentah, created_at, updated_at)
VALUES (@pen, @k1, 80, NOW(), NOW());

SELECT 'T7 kriteria yang sama dua kali di satu penilaian -> HARUS DITOLAK (1062)' AS uji;
INSERT INTO detail_penilaian (penilaian_id, kriteria_id, nilai_mentah, created_at, updated_at)
VALUES (@pen, @k1, 90, NOW(), NOW());

SELECT 'T8 hasil_dss pertama (dengan snapshot jabatan) -> HARUS BERHASIL' AS uji;
INSERT INTO hasil_dss (periode_penilaian_id, karyawan_id, jabatan_id, snapshot_bobot, snapshot_nilai,
                       skor_akhir, ranking, predikat, created_at, updated_at)
VALUES (@per, @d, @ja, '{"C1":0.3}', '{"C1":80}', 0.950000, 1, 'Sangat Baik', NOW(), NOW());

SELECT 'T9 hasil_dss kedua untuk karyawan+periode yang sama -> HARUS DITOLAK (1062)' AS uji;
INSERT INTO hasil_dss (periode_penilaian_id, karyawan_id, jabatan_id, snapshot_bobot, snapshot_nilai,
                       skor_akhir, ranking, predikat, created_at, updated_at)
VALUES (@per, @d, @ja, '{"C1":0.3}', '{"C1":80}', 0.900000, 2, 'Baik', NOW(), NOW());

SELECT 'T10 penilaian sejawat pertama -> HARUS BERHASIL' AS uji;
INSERT INTO penilaian_sejawat (periode_penilaian_id, penilai_id, dinilai_id, skor, created_at, updated_at)
VALUES (@per, @p, @d, 4, NOW(), NOW());

SELECT 'T11 penilaian sejawat ganda (periode+penilai+dinilai) -> HARUS DITOLAK (1062)' AS uji;
INSERT INTO penilaian_sejawat (periode_penilaian_id, penilai_id, dinilai_id, skor, created_at, updated_at)
VALUES (@per, @p, @d, 5, NOW(), NOW());

SELECT 'T12 catatan kejadian dan audit log -> HARUS BERHASIL' AS uji;
INSERT INTO catatan_kejadian (karyawan_id, pencatat_id, tipe, deskripsi, tanggal_kejadian, created_at, updated_at)
VALUES (@d, @p, 'positif', 'Membantu menutup shift', '2026-10-10', NOW(), NOW());
INSERT INTO audit_log (karyawan_id, aksi, created_at) VALUES (NULL, 'uji.aksi_sistem', NOW());

SELECT 'T13 hapus karyawan yang punya riwayat -> HARUS DITOLAK (1451, RESTRICT)' AS uji;
DELETE FROM karyawan WHERE id = @d;

SELECT 'T14 hapus penilaian -> detailnya ikut terhapus (CASCADE), harapan: 0' AS uji;
DELETE FROM penilaian WHERE id = @pen;
SELECT COUNT(*) AS detail_tersisa FROM detail_penilaian WHERE penilaian_id = @pen;

ROLLBACK;
SELECT
  (SELECT COUNT(*) FROM kriteria)          AS kriteria_sisa,
  (SELECT COUNT(*) FROM penilaian)         AS penilaian_sisa,
  (SELECT COUNT(*) FROM hasil_dss)         AS hasil_sisa,
  (SELECT COUNT(*) FROM penilaian_sejawat) AS sejawat_sisa,
  (SELECT COUNT(*) FROM audit_log)         AS audit_sisa;