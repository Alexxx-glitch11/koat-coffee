<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengerjaan_pesanan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pesanan_id')->constrained('pesanan')->restrictOnDelete();
            $table->foreignId('barista_id')->constrained('karyawan')->restrictOnDelete();
            $table->dateTime('waktu_mulai');
            $table->dateTime('waktu_selesai')->nullable();
            $table->enum('status', ['dikerjakan', 'selesai', 'dilepas'])->default('dikerjakan');
            $table->unsignedInteger('durasi_detik')->nullable();
            $table->boolean('is_outlier')->default(false);
            $table->text('catatan_outlier')->nullable();
            $table->timestamps();

            // Penjaga di level database. Kolom virtual: JANGAN diisi dari aplikasi.
            // Nilainya NULL kecuali status 'dikerjakan', sehingga unique index
            // hanya membatasi pengerjaan yang sedang aktif.
            $table->unsignedBigInteger('barista_aktif')->nullable()
                ->virtualAs("IF(status = 'dikerjakan', barista_id, NULL)");
            $table->unsignedBigInteger('pesanan_aktif')->nullable()
                ->virtualAs("IF(status = 'dikerjakan', pesanan_id, NULL)");

            $table->unique('barista_aktif', 'uq_pengerjaan_barista_aktif');
            $table->unique('pesanan_aktif', 'uq_pengerjaan_pesanan_aktif');
            $table->index(['barista_id', 'waktu_mulai']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengerjaan_pesanan');
    }
};