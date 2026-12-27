<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pelanggan yang didaftarkan oleh staf tiada kata laluan sehingga mereka membuka pautan peribadinya.
        Schema::table('customers', function (Blueprint $table) {
            $table->string('password')->nullable()->after('locale');
            $table->rememberToken()->after('password');
            $table->char('link_token', 64)->nullable()->unique()->after('remember_token');
            $table->timestamp('link_expires_at')->nullable()->after('link_token');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['link_token']);
            $table->dropColumn(['password', 'remember_token', 'link_token', 'link_expires_at']);
        });
    }
};
