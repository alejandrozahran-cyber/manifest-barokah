<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Judul trip di denah duduk bisa di-custom admin per denah (teks bebas):
 * baris oranye, baris hijau, dan teks tanggal/kapan. Kosong = otomatis
 * dari nama trip + tanggal keberangkatan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seat_maps', function (Blueprint $table) {
            $table->string('custom_trip_title')->nullable();    // baris oranye, kosong = nama trip
            $table->string('custom_trip_subtitle')->nullable(); // baris hijau, kosong = sisa nama trip
            $table->string('custom_date_text')->nullable();     // teks tanggal/kapan bebas
        });
    }

    public function down(): void
    {
        Schema::table('seat_maps', function (Blueprint $table) {
            $table->dropColumn(['custom_trip_title', 'custom_trip_subtitle', 'custom_date_text']);
        });
    }
};
