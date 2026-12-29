<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tuan rumah atau staf boleh menutup video ringkasan bagi satu acara. Haknya (recap_on) tidak berubah.
     */
    public function up(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->boolean('recap_show')->default(true));
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('recap_show'));
    }
};
