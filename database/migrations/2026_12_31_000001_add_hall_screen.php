<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('screen_token', 20)->nullable()->unique();
            $table->boolean('screen_review')->default(false);
            $table->boolean('screen_wishes')->default(true);
        });

        // null: belum diputuskan. true: diluluskan tuan rumah. false: tidak akan dipaparkan.
        Schema::table('media', fn (Blueprint $table) => $table->boolean('on_screen')->nullable());
        Schema::table('rsvps', fn (Blueprint $table) => $table->boolean('on_screen')->nullable());

        // Gambar yang sudah disorok oleh tuan rumah bukan gambar yang menunggu semakan.
        DB::table('media')->whereNotNull('hidden_at')->whereIn('event_id', DB::table('events')->where('album_review', false)->select('id'))->update(['on_screen' => false]);
    }

    public function down(): void
    {
        Schema::table('rsvps', fn (Blueprint $table) => $table->dropColumn('on_screen'));
        Schema::table('media', fn (Blueprint $table) => $table->dropColumn('on_screen'));
        Schema::table('events', function (Blueprint $table) {
            $table->dropUnique(['screen_token']);
            $table->dropColumn(['screen_token', 'screen_review', 'screen_wishes']);
        });
    }
};
