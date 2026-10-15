<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('detail_penilaian', function (Blueprint $table) {
            // NULL = data tidak cukup (bukan 0). SAW mengecualikannya, tidak menghitungnya sebagai nol.
            $table->decimal('nilai_mentah', 10, 4)->nullable()->change();

            // Banyaknya data di balik nilai otomatis (pesanan, hari terjadwal, dst.).
            // NULL untuk kriteria manual.
            $table->unsignedInteger('jumlah_sampel')->nullable()->after('nilai_normalisasi');
        });
    }

    public function down(): void
    {
        Schema::table('detail_penilaian', function (Blueprint $table) {
            $table->dropColumn('jumlah_sampel');
            // Gagal jika sudah ada baris dengan nilai_mentah NULL: bersihkan dulu.
            $table->decimal('nilai_mentah', 10, 4)->nullable(false)->change();
        });
    }
};