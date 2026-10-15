<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penilaian', function (Blueprint $table) {
            // Snapshot jabatan saat penilaian dibuat. SAW mengelompokkan berdasarkan kolom ini,
            // bukan jabatan karyawan saat ini. NOT NULL tanpa default: aman di tabel kosong
            // (lingkungan dev). Jika sudah ada data, isi dulu sebelum menambah kolom ini.
            $table->foreignId('jabatan_id')->after('penilai_id')
                ->constrained('jabatan')->restrictOnDelete();

            $table->index(
                ['periode_penilaian_id', 'jabatan_id', 'status'],
                'idx_penilaian_periode_jabatan_status'
            );
        });
    }

    public function down(): void
    {
        Schema::table('penilaian', function (Blueprint $table) {
            $table->dropIndex('idx_penilaian_periode_jabatan_status');
            $table->dropConstrainedForeignId('jabatan_id');
        });
    }
};