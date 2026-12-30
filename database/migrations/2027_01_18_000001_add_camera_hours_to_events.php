<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Masa kamera dibuka dan ditutup bagi satu acara. Null bermaksud masa asal: 12 pagi pada hari acara hingga 12 tengah hari esoknya,
     * jadi acara sedia ada tidak berubah. camera_closed_at ialah masa kamera ditutup dengan tangan.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dateTime('camera_from')->nullable();
            $table->dateTime('camera_until')->nullable();
            $table->dateTime('camera_closed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn(['camera_from', 'camera_until', 'camera_closed_at']));
    }
};
