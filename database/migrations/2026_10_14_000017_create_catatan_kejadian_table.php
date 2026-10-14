<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catatan_kejadian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('karyawan_id')->constrained('karyawan')->restrictOnDelete();
            $table->foreignId('pencatat_id')->constrained('karyawan')->restrictOnDelete();
            $table->enum('tipe', ['positif', 'negatif', 'netral']);
            $table->text('deskripsi');
            $table->date('tanggal_kejadian');
            $table->timestamps();

            $table->index(['karyawan_id', 'tanggal_kejadian'], 'idx_catatan_karyawan_tanggal');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catatan_kejadian');
    }
};