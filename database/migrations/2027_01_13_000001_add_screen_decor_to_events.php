<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Latar dan logo tuan rumah pada skrin dewan. Null bermaksud latar asal setiap gaya, tanpa logo.
     */
    public function up(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->json('screen_decor')->nullable()->after('screen_style'));
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('screen_decor'));
    }
};
