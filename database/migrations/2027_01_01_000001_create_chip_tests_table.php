<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Berasingan daripada payments, supaya bayaran ujian tidak pernah dikira sebagai jualan.
     */
    public function up(): void
    {
        Schema::create('chip_tests', function (Blueprint $table) {
            $table->id();
            $table->string('token', 24)->unique();
            $table->string('reference', 80)->unique();
            $table->unsignedInteger('amount');
            $table->boolean('is_test');
            $table->string('status', 12);
            $table->string('method', 40)->nullable();
            $table->string('detail')->nullable();
            $table->text('checkout_url');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chip_tests');
    }
};
