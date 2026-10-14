<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detail_penilaian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('penilaian_id')->constrained('penilaian')->cascadeOnDelete(); // anak langsung
            $table->foreignId('kriteria_id')->constrained('kriteria')->restrictOnDelete();
            $table->decimal('nilai_mentah', 10, 4);
            $table->decimal('nilai_normalisasi', 10, 6)->nullable();
            $table->text('keterangan')->nullable();
            $table->timestamps();

            // satu kriteria hanya sekali per penilaian
            $table->unique(['penilaian_id', 'kriteria_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_penilaian');
    }
};