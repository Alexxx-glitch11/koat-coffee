<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hasil_dss', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periode_penilaian_id')->constrained('periode_penilaian')->restrictOnDelete();
            $table->foreignId('karyawan_id')->constrained('karyawan')->restrictOnDelete();
            // Snapshot jabatan saat perhitungan: ranking dipisah per jabatan dan karyawan bisa pindah jabatan.
            $table->foreignId('jabatan_id')->constrained('jabatan')->restrictOnDelete();
            $table->json('snapshot_bobot');
            $table->json('snapshot_nilai');
            $table->decimal('skor_akhir', 10, 6);
            $table->unsignedSmallInteger('ranking');
            $table->string('predikat');
            $table->text('rekomendasi')->nullable();
            $table->timestamps();

            $table->unique(['periode_penilaian_id', 'karyawan_id']);
            $table->index(['periode_penilaian_id', 'jabatan_id', 'ranking'], 'idx_hasil_periode_jabatan_rank');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hasil_dss');
    }
};