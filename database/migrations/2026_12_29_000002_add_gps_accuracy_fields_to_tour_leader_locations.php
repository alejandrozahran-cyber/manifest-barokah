<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sharelock akurat: simpan arah gerak (heading derajat),
 * kecepatan (speed m/detik dari GPS), dan waktu rekam di
 * perangkat klien (client_recorded_at, dari client_timestamp
 * ms epoch) di samping accuracy yang sudah ada. Semua
 * nullable: klien lama / GPS tanpa nilai itu tetap jalan.
 * recorded_at server tetap otoritas kesegaran posisi.
 * Sekalian sos_alerts.accuracy: akurasi GPS pengirim SOS,
 * dan client_mode sharelock ('live'|'hemat') untuk indikator
 * hemat baterai adaptif di daftar/popup.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tour_leader_locations')) {
            Schema::table('tour_leader_locations', function (Blueprint $table) {
                if (! Schema::hasColumn('tour_leader_locations', 'heading')) {
                    $table->float('heading')->nullable()->after('accuracy');
                }
                if (! Schema::hasColumn('tour_leader_locations', 'speed')) {
                    $table->float('speed')->nullable()->after('heading');
                }
                if (! Schema::hasColumn('tour_leader_locations', 'client_recorded_at')) {
                    $table->timestamp('client_recorded_at')->nullable()
                        ->after('recorded_at');
                }
                if (! Schema::hasColumn('tour_leader_locations', 'client_mode')) {
                    $table->string('client_mode', 10)->nullable()
                        ->after('client_recorded_at');
                }
            });
        }
        if (Schema::hasTable('sos_alerts')
            && ! Schema::hasColumn('sos_alerts', 'accuracy')) {
            Schema::table('sos_alerts', function (Blueprint $table) {
                $table->float('accuracy')->nullable()->after('longitude');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tour_leader_locations')) {
            Schema::table('tour_leader_locations', function (Blueprint $table) {
                foreach (['heading', 'speed', 'client_recorded_at', 'client_mode'] as $column) {
                    if (Schema::hasColumn('tour_leader_locations', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
        if (Schema::hasTable('sos_alerts')
            && Schema::hasColumn('sos_alerts', 'accuracy')) {
            Schema::table('sos_alerts', function (Blueprint $table) {
                $table->dropColumn('accuracy');
            });
        }
    }
};
