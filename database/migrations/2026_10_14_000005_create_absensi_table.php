<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('absensi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jadwal_kerja_id')->constrained('jadwal_kerja')->restrictOnDelete();
            $table->foreignId('karyawan_id')->constrained('karyawan')->restrictOnDelete();
            $table->dateTime('waktu_masuk');
            $table->dateTime('waktu_pulang')->nullable();
            $table->boolean('terlambat')->default(false);
            $table->unsignedSmallInteger('keterlambatan_menit')->default(0);
            $table->boolean('pulang_awal')->default(false);
            $table->enum('metode', ['tombol_wifi', 'qr'])->default('tombol_wifi');
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            // satu absensi per jadwal
            $table->unique('jadwal_kerja_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absensi');
    }
};