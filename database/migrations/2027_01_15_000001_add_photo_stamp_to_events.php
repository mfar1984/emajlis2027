<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cap nama acara, tarikh dan masa di tepi gambar tetamu.
     */
    public function up(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->boolean('photo_stamp')->default(true)->after('film_tone'));
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('photo_stamp'));
    }
};
