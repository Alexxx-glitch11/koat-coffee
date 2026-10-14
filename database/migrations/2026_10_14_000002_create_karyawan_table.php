<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('karyawan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jabatan_id')
                ->constrained('jabatan')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->string('nama');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('pin_hash')->nullable();
            $table->unsignedTinyInteger('pin_attempts')->default(0);
            $table->dateTime('pin_locked_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('karyawan');
    }
};