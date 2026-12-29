<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pilihan rupa dan isi kad oleh tuan rumah. Null bermaksud kad kekal seperti rekaan asalnya.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->json('look')->nullable()->after('card');
            $table->json('look_files')->nullable()->after('look');
        });
        Schema::table('rsvps', fn (Blueprint $table) => $table->timestamp('wish_hidden_at')->nullable()->after('wish'));
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn(['look', 'look_files']));
        Schema::table('rsvps', fn (Blueprint $table) => $table->dropColumn('wish_hidden_at'));
    }
};
