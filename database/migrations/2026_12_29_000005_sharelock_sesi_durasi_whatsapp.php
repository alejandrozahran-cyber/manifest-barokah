<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sharelock ala WhatsApp live location: sesi berbagi
 * berdurasi pilihan (15 menit / 1 jam / 8 jam / Sampai
 * saya matikan maksimal 3 hari). Expiry sesi tetap di
 * sharing_until yang sudah ada; kolom baru mencatat kapan
 * sesi dimulai, durasi pilihan, dan laporan trip yang
 * dikaitkan ke sesi (opsional). Sesi lama yang sedang
 * jalan tetap berlaku sampai sharing_until-nya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tour_leader_locations')) {
            return;
        }
        Schema::table('tour_leader_locations', function (Blueprint $table) {
            if (! Schema::hasColumn('tour_leader_locations', 'sharing_started_at')) {
                $table->timestamp('sharing_started_at')->nullable()
                    ->after('sharing');
            }
            if (! Schema::hasColumn('tour_leader_locations', 'sharing_duration_minutes')) {
                $table->unsignedInteger('sharing_duration_minutes')->nullable()
                    ->after('sharing_started_at');
            }
            if (! Schema::hasColumn('tour_leader_locations', 'report_id')
                && Schema::hasTable('tour_leader_reports')) {
                $table->foreignId('report_id')->nullable()
                    ->after('trip_id')
                    ->constrained('tour_leader_reports')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('tour_leader_locations')) {
            return;
        }
        Schema::table('tour_leader_locations', function (Blueprint $table) {
            if (Schema::hasColumn('tour_leader_locations', 'report_id')) {
                $table->dropConstrainedForeignId('report_id');
            }
            foreach (['sharing_started_at', 'sharing_duration_minutes'] as $column) {
                if (Schema::hasColumn('tour_leader_locations', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
