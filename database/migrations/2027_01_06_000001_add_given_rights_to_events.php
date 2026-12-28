<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pakej dan skrin dewan yang dibuka oleh staf tanpa tempahan. 'given_plan' ialah "card" untuk kad sahaja, atau nama pakej kamera.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('given_plan', 20)->nullable()->after('plan');
            $table->unsignedSmallInteger('given_days')->nullable()->after('given_plan');
            $table->boolean('given_hall')->default(false)->after('hall_display');
        });
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn(['given_plan', 'given_days', 'given_hall']));
    }
};
