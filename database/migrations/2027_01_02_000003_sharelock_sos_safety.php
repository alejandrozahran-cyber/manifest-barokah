<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('sharelock_stopped_at_ms')->nullable();
            $table->uuid('sharelock_stopped_session_id')->nullable();
        });
        Schema::table('tour_leader_locations', function (Blueprint $table) {
            $table->uuid('session_id')->nullable();
            $table->unsignedBigInteger('client_timestamp_ms')->nullable();
            $table->unsignedBigInteger('stopped_at_ms')->nullable();
        });
        Schema::table('sos_alerts', function (Blueprint $table) {
            $table->timestamp('location_recorded_at')->nullable();
            $table->string('location_source', 32)->nullable();
            $table->unsignedBigInteger('event_version')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('sos_alerts', function (Blueprint $table) {
            $table->dropColumn(['location_recorded_at', 'location_source', 'event_version']);
        });
        Schema::table('tour_leader_locations', function (Blueprint $table) {
            $table->dropColumn(['session_id', 'client_timestamp_ms', 'stopped_at_ms']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['sharelock_stopped_at_ms', 'sharelock_stopped_session_id']);
        });
    }
};
