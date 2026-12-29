<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Acara yang tujuannya bergambar sahaja: tiada kad, RSVP atau pelan meja.
     */
    public function up(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->boolean('camera_only')->default(false));
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('camera_only'));
    }
};
