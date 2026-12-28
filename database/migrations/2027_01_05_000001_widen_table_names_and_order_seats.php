<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Giliran keluarga di sekeliling mejanya.
        Schema::table('rsvps', fn (Blueprint $table) => $table->unsignedSmallInteger('seat_order')->nullable()->after('seat_table'));
        // Nama meja kini boleh menjadi teks penuh, contohnya "Keluarga pengantin lelaki".
        Schema::table('media', fn (Blueprint $table) => $table->string('table_label', 40)->nullable()->change());
    }

    public function down(): void
    {
        // Lajur table_label kekal lebar, supaya nama yang panjang tidak terpotong.
        Schema::table('rsvps', fn (Blueprint $table) => $table->dropColumn('seat_order'));
    }
};
