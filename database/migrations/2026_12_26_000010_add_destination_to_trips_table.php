<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tujuan trip (field "Tujuan" di Flutter/web). Sebelumnya kiriman
 * destination dari aplikasi hilang karena tidak ada kolomnya.
 * Nullable: trip lama & trip tanpa tujuan tetap valid.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('trips') && ! Schema::hasColumn('trips', 'destination')) {
            Schema::table('trips', function (Blueprint $table) {
                $table->string('destination')->nullable()->after('name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('trips') && Schema::hasColumn('trips', 'destination')) {
            Schema::table('trips', function (Blueprint $table) {
                $table->dropColumn('destination');
            });
        }
    }
};
