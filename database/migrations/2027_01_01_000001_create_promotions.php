<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kod diskaun, dan ganjaran bagi kod yang dikongsi oleh pelanggan atau rakan niaga. Jumlah wang dalam sen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('kind', 8);
            // Peratus, atau sen bagi diskaun jumlah tetap.
            $table->unsignedInteger('value');
            $table->string('applies_to', 8);
            $table->string('occasion', 40)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->boolean('once')->default(true);
            $table->boolean('active')->default(true);
            $table->string('partner_kind', 10)->nullable()->index();
            $table->string('partner', 80)->nullable();
            $table->unsignedInteger('reward')->default(0);
            $table->timestamps();
        });

        Schema::create('promotion_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotion_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->unsignedInteger('amount');
            $table->string('reference', 120)->nullable();
            $table->timestamps();
        });

        // Salinan semasa kod digunakan, supaya perubahan pada kod tidak mengubah tempahan lama.
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('promotion_id')->nullable()->after('discount')->constrained()->restrictOnDelete();
            $table->string('promo_code', 20)->nullable()->after('promotion_id')->index();
            $table->unsignedInteger('promo_discount')->default(0)->after('promo_code');
            $table->unsignedInteger('reward')->default(0)->after('promo_discount');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promotion_id');
            $table->dropIndex(['promo_code']);
            $table->dropColumn(['promo_code', 'promo_discount', 'reward']);
        });

        Schema::dropIfExists('promotion_payouts');
        Schema::dropIfExists('promotions');
    }
};
