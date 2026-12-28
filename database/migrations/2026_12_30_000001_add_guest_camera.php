<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->unsignedTinyInteger('shots')->default(15);
            $table->string('film_tone', 10)->default('choose');
            $table->string('album_view', 10)->default('private');
            $table->timestamp('album_at')->nullable();
            $table->boolean('album_review')->default(false);
        });

        Schema::table('media', function (Blueprint $table) {
            // Salinan tanpa tona, di sebelah 'path' yang bertona. Bukan 'untoned', kerana Eloquent memakai nama itu sendiri.
            $table->string('untoned')->nullable();
            $table->string('tone', 10)->nullable();
            $table->unsignedTinyInteger('seconds')->nullable();
            $table->timestamp('starred_at')->nullable();
            // Cap jari kunci rawak dalam telefon tetamu, untuk mengira filemnya. Bukan pengenalan orang.
            $table->char('device', 64)->nullable();
            // Kunci satu gambar, supaya gambar yang dihantar semula tidak masuk dua kali.
            $table->string('upload_key', 40)->nullable();
            $table->unique(['event_id', 'upload_key']);
            $table->index(['event_id', 'device', 'kind']);
        });

        // Fail yang sedang ditulis atau perlu dibuang. Barisnya hilang apabila gambar siap disimpan atau failnya sudah dipadam.
        Schema::create('stray_files', function (Blueprint $table) {
            $table->id();
            $table->string('disk', 10);
            $table->string('path')->index();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stray_files');
        Schema::table('media', function (Blueprint $table) {
            $table->dropUnique(['event_id', 'upload_key']);
            $table->dropIndex(['event_id', 'device', 'kind']);
            $table->dropColumn(['untoned', 'tone', 'seconds', 'starred_at', 'device', 'upload_key']);
        });
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn(['shots', 'film_tone', 'album_view', 'album_at', 'album_review']));
    }
};
