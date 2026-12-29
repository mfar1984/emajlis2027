<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Video ringkasan: hak menyimpannya, dan gambar serta lagu yang dipilih oleh tuan rumah. Videonya sendiri tidak disimpan.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('recap_on')->default(false);
            $table->boolean('given_recap')->default(false);
            $table->json('recap')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn(['recap_on', 'given_recap', 'recap']));
    }
};
