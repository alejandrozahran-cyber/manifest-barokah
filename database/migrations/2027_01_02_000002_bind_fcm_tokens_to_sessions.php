<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Existing FCM registrations have no trustworthy session identifier:
 * do not guess/backfill. Clients bind their existing registration when
 * they next call /api/device-token using their current bearer token.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_tokens', function (Blueprint $table) {
            $table->foreignId('api_token_id')->nullable()->constrained('api_tokens')->cascadeOnDelete();
            $table->string('registered_role', 32)->nullable();
            $table->uuid('registration_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('device_tokens', function (Blueprint $table) {
            $table->dropConstrainedForeignId('api_token_id');
            $table->dropColumn(['registered_role', 'registration_id']);
        });
    }
};
