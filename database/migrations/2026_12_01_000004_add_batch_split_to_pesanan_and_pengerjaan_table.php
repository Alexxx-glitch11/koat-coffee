<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pesanan', function (Blueprint $table) {
            $table->unsignedTinyInteger('total_batch')->default(1)->after('total');
        });

        Schema::table('pengerjaan_pesanan', function (Blueprint $table) {
            $table->unsignedTinyInteger('batch_ke')->default(1)->after('pesanan_id');
            $table->unsignedSmallInteger('jumlah_item_batch')->nullable()->after('batch_ke');
            $table->dropUnique('uq_pengerjaan_pesanan_aktif');
            $table->unique(['pesanan_aktif', 'batch_ke'], 'uq_pengerjaan_pesanan_aktif');
        });
    }

    public function down(): void
    {
        Schema::table('pengerjaan_pesanan', function (Blueprint $table) {
            $table->dropUnique('uq_pengerjaan_pesanan_aktif');
            $table->unique('pesanan_aktif', 'uq_pengerjaan_pesanan_aktif');
            $table->dropColumn(['batch_ke', 'jumlah_item_batch']);
        });

        Schema::table('pesanan', function (Blueprint $table) {
            $table->dropColumn('total_batch');
        });
    }
};
