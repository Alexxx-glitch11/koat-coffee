<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penilaian_sejawat', function (Blueprint $table) {
            // Putaran tiap 2 minggu di dalam satu periode bulanan (mis. putaran 1 dan 2).
            $table->unsignedTinyInteger('putaran_ke')->default(1)->after('periode_penilaian_id');
            $table->date('tanggal_mulai_putaran')->nullable()->after('putaran_ke');
            $table->date('tanggal_selesai_putaran')->nullable()->after('tanggal_mulai_putaran');

            // Skor per butir pertanyaan (JSON kode => 1..5) dan rata-rata antar pertanyaan per penilai.
            $table->json('skor_pertanyaan')->nullable()->after('skor');
            $table->decimal('skor_rata', 6, 4)->nullable()->after('skor_pertanyaan');

            // Buat unique index baru lebih dulu sebelum menghapus yang lama agar FK periode_penilaian_id
            // tetap punya indeks pendamping di MySQL.
            $table->unique(
                ['periode_penilaian_id', 'putaran_ke', 'penilai_id', 'dinilai_id'],
                'uq_sejawat_periode_putaran_penilai_dinilai'
            );
            $table->dropUnique('uq_sejawat_periode_penilai_dinilai');
        });

        Schema::table('catatan_kejadian', function (Blueprint $table) {
            // Skor perilaku 1-5 dari manajer pada catatan kejadian (D6).
            $table->unsignedTinyInteger('skor')->nullable()->after('tipe');
        });
    }

    public function down(): void
    {
        Schema::table('catatan_kejadian', function (Blueprint $table) {
            $table->dropColumn('skor');
        });

        Schema::table('penilaian_sejawat', function (Blueprint $table) {
            $table->unique(
                ['periode_penilaian_id', 'penilai_id', 'dinilai_id'],
                'uq_sejawat_periode_penilai_dinilai'
            );
            $table->dropUnique('uq_sejawat_periode_putaran_penilai_dinilai');
            $table->dropColumn([
                'putaran_ke',
                'tanggal_mulai_putaran',
                'tanggal_selesai_putaran',
                'skor_pertanyaan',
                'skor_rata',
            ]);
        });
    }
};
