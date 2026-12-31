<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ucapan yang ditulis pada kamera acara tanpa kad, disimpan bersama gambar yang membawanya ke skrin dewan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', fn (Blueprint $table) => $table->string('wish', 100)->nullable()->after('guest'));
    }

    public function down(): void
    {
        Schema::table('media', fn (Blueprint $table) => $table->dropColumn('wish'));
    }
};
