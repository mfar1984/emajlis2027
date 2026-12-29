<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jenis acara yang ditaip sendiri, untuk jenis 'lain'.
     */
    public function up(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->string('type_name', 40)->nullable());
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('type_name'));
    }
};
