<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            // Disulitkan dengan APP_KEY. Kosong bermaksud pengesahan dua langkah belum dihidupkan.
            $table->text('two_factor_secret')->nullable();
            // Cincangan kod pemulihan yang belum digunakan.
            $table->json('recovery_codes')->nullable();
            // Tempoh 30 saat bagi kod terakhir yang diterima, supaya satu kod tidak boleh digunakan dua kali.
            $table->unsignedBigInteger('two_factor_step')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('staff', fn (Blueprint $table) => $table->dropColumn(['two_factor_secret', 'recovery_codes', 'two_factor_step']));
    }
};
