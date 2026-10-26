<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengerjaan_pesanan', function (Blueprint $table) {
            // Kategori satu kejadian remake (baris yang remake_dari_id-nya terisi). Ditetapkan manajer saat
            // tinjauan. NULL = belum dikategorikan dan TIDAK dihitung sebagai kesalahan barista.
            $table->enum('kategori_remake', ['salah_buat', 'permintaan_pelanggan', 'bahan_bermasalah'])
                ->nullable()->after('alasan_remake');
        });

        Schema::table('pesanan', function (Blueprint $table) {
            // Kategori void. Ditetapkan manajer saat tinjauan. NULL = belum dikategorikan dan TIDAK dihitung
            // sebagai kesalahan kasir.
            $table->enum('void_kategori', ['salah_input', 'pelanggan_batal', 'lainnya'])
                ->nullable()->after('void_alasan');
        });
    }

    public function down(): void
    {
        Schema::table('pesanan', function (Blueprint $table) {
            $table->dropColumn('void_kategori');
        });

        Schema::table('pengerjaan_pesanan', function (Blueprint $table) {
            $table->dropColumn('kategori_remake');
        });
    }
};