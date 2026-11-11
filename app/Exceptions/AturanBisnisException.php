<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Pelanggaran aturan bisnis yang bisa diprediksi (bukan bug): peran salah, status tidak valid,
 * PIN terkunci, dan sebagainya. Controller memetakannya ke respons 4xx; kesalahan lain tetap 500.
 * Cocokkan lewat $kode, bukan lewat teks pesan.
 */
class AturanBisnisException extends RuntimeException
{
    public const PERAN_TIDAK_SESUAI = 'peran_tidak_sesuai';
    public const KARYAWAN_TIDAK_AKTIF = 'karyawan_tidak_aktif';
    public const STATUS_TIDAK_VALID = 'status_tidak_valid';
    public const ALASAN_WAJIB = 'alasan_wajib';

    public const PESANAN_KOSONG = 'pesanan_kosong';
    public const JUMLAH_TIDAK_VALID = 'jumlah_tidak_valid';
    public const MENU_TIDAK_DITEMUKAN = 'menu_tidak_ditemukan';
    public const MENU_TIDAK_TERSEDIA = 'menu_tidak_tersedia';
    public const NOMOR_MEJA_TIDAK_VALID = 'nomor_meja_tidak_valid';

    public const PIN_TIDAK_VALID = 'pin_tidak_valid';
    public const PIN_BELUM_DIATUR = 'pin_belum_diatur';
    public const PIN_TERKUNCI = 'pin_terkunci';
    public const PIN_SALAH = 'pin_salah';

    public const BELUM_ABSEN_MASUK = 'belum_absen_masuk';
    public const SUDAH_ADA_PEKERJAAN_AKTIF = 'sudah_ada_pekerjaan_aktif';
    public const ANTREAN_KOSONG = 'antrean_kosong';
    public const BUKAN_PEMILIK_PENGERJAAN = 'bukan_pemilik_pengerjaan';
    public const PESANAN_SUDAH_DIAMBIL = 'pesanan_sudah_diambil';

    public const REMAKE_LEWAT_BATAS = 'remake_lewat_batas';

    public const TIDAK_ADA_JADWAL = 'tidak_ada_jadwal';
    public const DI_LUAR_JENDELA_ABSEN = 'di_luar_jendela_absen';
    public const SUDAH_ABSEN_MASUK = 'sudah_absen_masuk';
    public const SUDAH_ABSEN_PULANG = 'sudah_absen_pulang';
    public const PEKERJAAN_MASIH_AKTIF = 'pekerjaan_masih_aktif';
    public const JARINGAN_TIDAK_DIIZINKAN = 'jaringan_tidak_diizinkan';
    public const WAKTU_TIDAK_VALID = 'waktu_tidak_valid';

    public const JADWAL_SUDAH_ADA = 'jadwal_sudah_ada';
    public const JADWAL_TIDAK_BISA_DIUBAH = 'jadwal_tidak_bisa_diubah';
    public const TANGGAL_TIDAK_VALID = 'tanggal_tidak_valid';
    public const KATEGORI_TIDAK_VALID = 'kategori_tidak_valid';

    public const BUKAN_PEMILIK_JADWAL = 'bukan_pemilik_jadwal';
    public const IZIN_TIDAK_BISA_DIAJUKAN = 'izin_tidak_bisa_diajukan';
    public const IZIN_SUDAH_ADA = 'izin_sudah_ada';
    public const IZIN_SUDAH_DIPROSES = 'izin_sudah_diproses';
    public const PERSETUJUAN_DIRI_SENDIRI = 'persetujuan_diri_sendiri';
    public const BATAS_RETROAKTIF_LEWAT = 'batas_retroaktif_lewat';
    public const KETERANGAN_TERLALU_PANJANG = 'keterangan_terlalu_panjang';

    public const MENILAI_DIRI_SENDIRI = 'menilai_diri_sendiri';
    public const SHIFT_BERSAMA_TIDAK_CUKUP = 'shift_bersama_tidak_cukup';
    public const PENILAIAN_SEJAWAT_SUDAH_ADA = 'penilaian_sejawat_sudah_ada';
    public const SKOR_TIDAK_VALID = 'skor_tidak_valid';
    public const PUTARAN_TIDAK_VALID = 'putaran_tidak_valid';
    public const PUTARAN_BELUM_DIMULAI = 'putaran_belum_dimulai';
    public const PERIODE_TERTUTUP = 'periode_tertutup';

    public const BOBOT_TIDAK_VALID = 'bobot_tidak_valid';
    public const KONFIGURASI_TIDAK_VALID = 'konfigurasi_tidak_valid';
    public const PERIODE_SUDAH_FINAL = 'periode_sudah_final';
    public const HAMBATAN_BELUM_SELESAI = 'hambatan_belum_selesai';
    public const DATA_PENILAIAN_BELUM_LENGKAP = 'data_penilaian_belum_lengkap';
    public const SAW_BELUM_DIJALANKAN = 'saw_belum_dijalankan';
    public const SAW_USANG = 'saw_usang';
    public const NILAI_MANUAL_KOSONG = 'nilai_manual_kosong';
    public const TIDAK_ADA_YANG_DIPERINGKAT = 'tidak_ada_yang_diperingkat';

    public const EMAIL_SUDAH_DIPAKAI = 'email_sudah_dipakai';
    public const EMAIL_TIDAK_VALID = 'email_tidak_valid';
    public const JABATAN_TIDAK_VALID = 'jabatan_tidak_valid';
    public const SANDI_TIDAK_VALID = 'sandi_tidak_valid';
    public const TIDAK_BOLEH_NONAKTIFKAN_DIRI_SENDIRI = 'tidak_boleh_nonaktifkan_diri_sendiri';
    public const ADMIN_AKTIF_TERAKHIR = 'admin_aktif_terakhir';
    public const NAMA_TIDAK_VALID = 'nama_tidak_valid';
    public const HARGA_TIDAK_VALID = 'harga_tidak_valid';

    public const ADMIN_SUDAH_ADA = 'admin_sudah_ada';
    public const REFERENSI_BELUM_ADA = 'referensi_belum_ada';
    public const KARYAWAN_TIDAK_DITEMUKAN = 'karyawan_tidak_ditemukan';

    public function __construct(
        public readonly string $kode,
        string $pesan,
        public readonly array $konteks = [],
    ) {
        parent::__construct($pesan);
    }
}