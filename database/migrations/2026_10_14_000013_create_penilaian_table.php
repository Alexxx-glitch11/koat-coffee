<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penilaian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periode_penilaian_id')->constrained('periode_penilaian')->restrictOnDelete();
            $table->foreignId('karyawan_id')->constrained('karyawan')->restrictOnDelete(); // yang dinilai
            $table->foreignId('penilai_id')->constrained('karyawan')->restrictOnDelete();
            $table->enum('status', ['draft', 'final'])->default('draft');
            $table->timestamps();

            $table->unique(['periode_penilaian_id', 'karyawan_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penilaian');
    }
};