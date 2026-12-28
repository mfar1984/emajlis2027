<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // Hari tambahan yang diberi oleh staf, di atas hak daripada tempahan (album_days).
            $table->unsignedSmallInteger('album_extra')->default(0);
            // Staf memilih supaya gambar majlis ini tidak dipadam.
            $table->boolean('album_keep')->default(false);
            // Hari terakhir gambar disimpan, seperti yang ditulis dalam e-mel kepada tuan rumah. Null: belum diberitahu.
            $table->date('album_kept_until')->nullable();
            $table->timestamp('album_warned_at')->nullable();
            $table->timestamp('album_last_warned_at')->nullable();
            $table->timestamp('album_deleted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn(['album_extra', 'album_keep', 'album_kept_until', 'album_warned_at', 'album_last_warned_at', 'album_deleted_at']));
    }
};
