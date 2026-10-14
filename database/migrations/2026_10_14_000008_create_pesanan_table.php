<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pesanan', function (Blueprint $table) {
            $table->id();
            $table->string('kode')->unique();
            $table->foreignId('kasir_id')->nullable()->constrained('karyawan')->restrictOnDelete();
            $table->enum('sumber', ['kasir', 'qr_meja', 'gofood', 'shopee'])->default('kasir');
            $table->string('kode_eksternal')->nullable();
            $table->unsignedSmallInteger('nomor_meja')->nullable();

            // menunggu_konfirmasi -> antre -> diproses -> selesai
            // void bisa dari status mana pun sebelum selesai.
            // Pesanan yang dilepas barista kembali ke antre (diatur di kode aplikasi).
            $table->enum('status', ['menunggu_konfirmasi', 'antre', 'diproses', 'selesai', 'void'])
                ->default('menunggu_konfirmasi');

            $table->decimal('total', 12, 2)->default(0);

            // Waktu masuk antrean (bukan created_at): dasar perhitungan waktu tunggu.
            $table->dateTime('dikonfirmasi_at')->nullable();
            $table->foreignId('dikonfirmasi_oleh')->nullable()->constrained('karyawan')->restrictOnDelete();

            $table->dateTime('void_at')->nullable();
            $table->foreignId('void_oleh')->nullable()->constrained('karyawan')->restrictOnDelete();
            $table->text('void_alasan')->nullable();

            $table->timestamps();

            // pesanan online tidak boleh tercatat dua kali (NULL pada kode_eksternal boleh berulang)
            $table->unique(['sumber', 'kode_eksternal']);
            $table->index(['status', 'dikonfirmasi_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pesanan');
    }
};