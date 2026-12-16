<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penjaga skema denah: instalasi yang menjalankan migrasi seat_maps versi
 * awal (sebelum judul custom / posisi tabel / fasilitas tampil-sembunyi /
 * label dashboard ditambahkan) dilengkapi kolomnya di sini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seat_maps', function (Blueprint $table) {
            if (! Schema::hasColumn('seat_maps', 'custom_title')) {
                $table->string('custom_title')->nullable();
            }
            if (! Schema::hasColumn('seat_maps', 'table_position')) {
                $table->string('table_position')->default('right');
            }
            if (! Schema::hasColumn('seat_maps', 'show_facilities')) {
                $table->boolean('show_facilities')->default(true);
            }
            if (! Schema::hasColumn('seat_maps', 'dashboard_label')) {
                $table->string('dashboard_label')->default('DASHBOARD');
            }
        });
        DB::table('seat_maps')->whereNull('table_position')->update(['table_position' => 'right']);
        DB::table('seat_maps')->whereNull('show_facilities')->update(['show_facilities' => true]);
        DB::table('seat_maps')->whereNull('dashboard_label')->update(['dashboard_label' => 'DASHBOARD']);
    }

    public function down(): void
    {
        // Kolom layout adalah bagian skema seat_maps; tidak dihapus di sini.
    }
};
