<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kriteria', function (Blueprint $table) {
            $table->id();
            // Bobot dijumlahkan per jabatan, jadi kriteria selalu milik satu jabatan.
            $table->foreignId('jabatan_id')->constrained('jabatan')->restrictOnDelete();
            $table->string('kode', 30);
            $table->string('nama');
            $table->enum('tipe', ['benefit', 'cost']);
            $table->enum('sumber', ['otomatis', 'manual']);
            $table->decimal('bobot', 5, 4); // pecahan 0-1; total per jabatan = 1 divalidasi di aplikasi
            $table->text('deskripsi_rubrik')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['jabatan_id', 'kode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kriteria');
    }
};