<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // Bahagian akhir pautan kad yang dikongsi, contohnya /k/danial-sofea-x7k2p.
            $table->string('slug', 40)->nullable()->unique();
            $table->string('locale', 2)->default('ms');
            $table->string('hosts', 120)->nullable();
            $table->string('address', 300)->nullable();
            $table->string('ends', 5)->nullable();
            $table->json('programme')->nullable();
            $table->string('photo')->nullable();
            $table->boolean('wishes_on')->default(true);
            $table->boolean('count_on')->default(true);
            $table->string('gift_bank', 40)->nullable();
            $table->string('gift_name', 80)->nullable();
            $table->string('gift_account', 30)->nullable();
            $table->string('gift_qr')->nullable();
            // Bilangan paling ramai bagi satu keluarga yang menjawab melalui pautan umum.
            $table->unsignedSmallInteger('open_max')->default(4);
            // Jangkaan tetamu dan kerusi setiap meja, untuk mengira bilangan meja.
            $table->unsignedInteger('expected')->nullable();
            $table->unsignedSmallInteger('table_seats')->nullable();
        });

        // Satu baris kini juga satu jemputan, yang boleh wujud sebelum keluarga itu menjawab (reply "wait").
        Schema::table('rsvps', function (Blueprint $table) {
            $table->string('token', 24)->nullable()->unique();
            $table->unsignedSmallInteger('max')->default(4);
            // Setiap orang dalam jemputan: [{name, coming}]. "members" kekal sebagai senarai yang hadir bersama.
            $table->json('people')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('answered_at')->nullable();
        });

        foreach (DB::table('events')->get(['id', 'name']) as $event) {
            DB::table('events')->where('id', $event->id)->update(['slug' => ltrim(Str::limit(Str::slug($event->name), 30, '').'-'.Str::lower(Str::random(6)), '-')]);
        }

        foreach (DB::table('rsvps')->get(['id', 'pax', 'updated_at']) as $rsvp) {
            DB::table('rsvps')->where('id', $rsvp->id)->update(['token' => Str::random(24), 'max' => max(4, $rsvp->pax), 'answered_at' => $rsvp->updated_at]);
        }
    }

    public function down(): void
    {
        Schema::table('rsvps', function (Blueprint $table) {
            $table->dropUnique(['token']);
            $table->dropColumn(['token', 'max', 'people', 'sent_at', 'answered_at']);
        });
        Schema::table('events', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn(['slug', 'locale', 'hosts', 'address', 'ends', 'programme', 'photo', 'wishes_on', 'count_on', 'gift_bank', 'gift_name', 'gift_account', 'gift_qr', 'open_max', 'expected', 'table_seats']);
        });
    }
};
