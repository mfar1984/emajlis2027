<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pemenang cabutan bertuah di skrin dewan. Satu telefon hanya boleh menang sekali dalam satu majlis.
     */
    public function up(): void
    {
        Schema::create('lucky_draws', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            // Gambar boleh dipadam kemudian, tetapi telefonnya tetap tidak boleh menang lagi.
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->char('device', 64);
            $table->string('guest', 80)->nullable();
            $table->string('table_label', 40)->nullable();
            $table->string('prize', 60)->nullable();
            $table->boolean('shown')->default(true);
            $table->boolean('missed')->default(false);
            $table->timestamps();
            $table->unique(['event_id', 'device']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lucky_draws');
    }
};
