<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tuan rumah atau staf boleh menutup nota suara tetamu bagi satu acara. Rakaman yang sudah ada kekal.
     */
    public function up(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->boolean('voice_on')->default(true));
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('voice_on'));
    }
};
