<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // Rupa asal yang disimpan untuk kad yang sudah aktif apabila staf mengubah rekaannya. Null bermaksud rupa semasa.
            $table->string('card_version', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('card_version'));
    }
};
