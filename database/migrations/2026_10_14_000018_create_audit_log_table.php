<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            // nullable: aksi sistem (scheduler) tidak punya pelaku
            $table->foreignId('karyawan_id')->nullable()->constrained('karyawan')->restrictOnDelete();
            $table->string('aksi', 100);
            $table->string('model_type')->nullable();
            $table->unsignedBigInteger('model_id')->nullable();
            $table->json('data_sebelum')->nullable();
            $table->json('data_sesudah')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();

            // Append-only: tidak ada updated_at. Tanpa default dari database supaya waktu
            // diisi aplikasi (Asia/Jakarta). Model AuditLog harus mengatur UPDATED_AT = null.
            $table->dateTime('created_at');

            $table->index(['model_type', 'model_id'], 'idx_audit_model');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log');
    }
};