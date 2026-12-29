<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gaya tayangan skrin dewan. Senarainya ialah HallScreen::STYLES.
     */
    public function up(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->string('screen_style', 12)->default('lampu')->after('screen_wishes'));
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('screen_style'));
    }
};
