<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('email_verified_at')->nullable()->after('email');
            $table->timestamp('verification_sent_at')->nullable()->after('email_verified_at');
            // Pautan kata laluan yang hanya dihantar melalui e-mel turut membuktikan e-mel itu milik pelanggan.
            $table->boolean('link_emailed')->default(false)->after('link_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['email_verified_at', 'verification_sent_at', 'link_emailed']));
    }
};
