<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('izin_pulang_awal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('karyawan_id')->constrained('karyawan')->restrictOnDelete();
            $table->foreignId('jadwal_kerja_id')->constrained('jadwal_kerja')->restrictOnDelete();
            $table->enum('kategori_alasan', ['sakit', 'keluarga', 'lainnya']);
            $table->text('keterangan')->nullable(); // cukup kategori; jangan paksa detail kesehatan
            $table->enum('status', ['menunggu', 'disetujui', 'ditolak'])->default('menunggu');
            $table->foreignId('disetujui_oleh')->nullable()->constrained('karyawan')->restrictOnDelete();
            $table->dateTime('waktu_disetujui')->nullable();
            $table->boolean('retroaktif')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('izin_pulang_awal');
    }
};