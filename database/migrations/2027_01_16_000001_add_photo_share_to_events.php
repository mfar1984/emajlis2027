<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Butang kongsi dan simpan dengan frame acara, dalam kamera dan album tetamu, dan reka bentuk framenya. Null bermaksud ikut jenis acara.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('photo_share')->default(true)->after('photo_stamp');
            $table->string('photo_frame', 20)->nullable()->after('photo_share');
        });
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn(['photo_share', 'photo_frame']));
    }
};
