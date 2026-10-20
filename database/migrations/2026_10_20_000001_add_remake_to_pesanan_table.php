<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pesanan', function (Blueprint $table) {
            // Data permintaan remake TERAKHIR. Riwayat lengkap ada di pengerjaan_pesanan
            // (remake_dari_id, alasan_remake) dan audit_log.
            $table->dateTime('remake_at')->nullable()->after('void_alasan');
            $table->foreignId('remake_oleh')->nullable()->after('remake_at')
                ->constrained('karyawan')->restrictOnDelete();
            $table->text('remake_alasan')->nullable()->after('remake_oleh');
        });
    }

    public function down(): void
    {
        Schema::table('pesanan', function (Blueprint $table) {
            $table->dropConstrainedForeignId('remake_oleh');
            $table->dropColumn(['remake_at', 'remake_alasan']);
        });
    }
};