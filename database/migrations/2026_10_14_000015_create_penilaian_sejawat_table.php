<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penilaian_sejawat', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periode_penilaian_id')->constrained('periode_penilaian')->restrictOnDelete();
            $table->foreignId('penilai_id')->constrained('karyawan')->restrictOnDelete();
            $table->foreignId('dinilai_id')->constrained('karyawan')->restrictOnDelete();
            $table->unsignedTinyInteger('skor'); // 1-5, penilai != dinilai: divalidasi di aplikasi
            $table->text('komentar')->nullable();
            $table->timestamps();

            // Nama diberikan manual: nama otomatis melewati batas 64 karakter MySQL.
            $table->unique(
                ['periode_penilaian_id', 'penilai_id', 'dinilai_id'],
                'uq_sejawat_periode_penilai_dinilai'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penilaian_sejawat');
    }
};