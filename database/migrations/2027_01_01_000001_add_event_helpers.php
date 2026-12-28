<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_helpers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            // Kosong sehingga jemputan diterima.
            $table->foreignId('customer_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('email')->nullable();
            $table->string('role', 10);
            // Pautan jemputan sekali guna. Dibuang sebaik sahaja jemputan diterima.
            $table->string('token', 40)->nullable()->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'customer_id']);
        });

        // Bekas pembantu yang mungkin masih menyimpan alamat skrin dewan. Kosong semula apabila alamat itu ditukar.
        Schema::table('events', fn (Blueprint $table) => $table->string('screen_known_by', 80)->nullable());

        Schema::create('event_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor', 80);
            $table->string('what', 20);
            $table->string('subject', 80)->nullable();
            $table->timestamps();
            $table->index(['event_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('screen_known_by'));
        Schema::dropIfExists('event_activities');
        Schema::dropIfExists('event_helpers');
    }
};
