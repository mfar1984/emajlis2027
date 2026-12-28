<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocked_addresses', function (Blueprint $table) {
            $table->id();
            // Satu alamat IPv4, atau rangkaian /64 bagi IPv6.
            $table->string('address', 50)->unique();
            $table->string('reason', 20);
            // Staf yang menyekatnya. Kosong bermaksud sistem.
            $table->string('actor')->nullable();
            // Kosong bermaksud sehingga dibuka.
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('attack_counts', function (Blueprint $table) {
            $table->date('day');
            $table->string('kind', 20);
            $table->unsignedInteger('count');
            $table->primary(['day', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attack_counts');
        Schema::dropIfExists('blocked_addresses');
    }
};
