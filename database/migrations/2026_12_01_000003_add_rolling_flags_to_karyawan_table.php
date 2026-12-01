<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('karyawan', function (Blueprint $table) {
            $table->boolean('bisa_kasir')->default(false)->after('is_active');
            $table->boolean('bisa_bar')->default(false)->after('bisa_kasir');
        });
    }

    public function down(): void
    {
        Schema::table('karyawan', function (Blueprint $table) {
            $table->dropColumn(['bisa_kasir', 'bisa_bar']);
        });
    }
};
