<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengerjaan_pesanan', function (Blueprint $table) {
            // Baris remake menunjuk ke pengerjaan ASAL. Remake dihitung untuk barista yang
            // mengerjakan pengerjaan asal, bukan yang membuat ulang. Baris remake juga
            // dikecualikan dari rata-rata durasi (itu kerja ulang) -> diatur di MetrikService.
            $table->foreignId('remake_dari_id')->nullable()
                ->constrained('pengerjaan_pesanan')->restrictOnDelete();

            // Wajib saat remake_dari_id terisi: divalidasi di aplikasi.
            $table->text('alasan_remake')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pengerjaan_pesanan', function (Blueprint $table) {
            $table->dropConstrainedForeignId('remake_dari_id');
            $table->dropColumn('alasan_remake');
        });
    }
};