<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Denah duduk per trip (full custom 1-100 kursi):
 * - seat_maps: satu denah per trip — preset kendaraan, susunan kursi
 *   kiri/kanan lorong + baris belakang menyambung, judul custom,
 *   posisi tabel nama (kanan/bawah), fasilitas tampil/sembunyi,
 *   label dashboard + kru depan, token link bagikan publik.
 * - seat_assignments: penempatan per nomor kursi — peserta manifest
 *   dan/atau nama manual, label nomor tampil custom, warna rombongan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seat_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('preset')->default('bus_besar'); // bus_besar|bus_medium|hiace|elf|custom
            $table->unsignedSmallInteger('total_seats')->default(50);
            $table->unsignedTinyInteger('seats_left')->default(2);   // kursi kiri lorong
            $table->unsignedTinyInteger('seats_right')->default(2);  // kursi kanan lorong
            $table->unsignedTinyInteger('back_row_seats')->default(6); // baris belakang menyambung, 0 = tidak ada
            $table->string('custom_title')->nullable();             // kosong = DENAH DUDUK
            $table->string('table_position')->default('right');     // right|below
            $table->boolean('show_facilities')->default(true);
            $table->text('facilities')->nullable();                  // satu fasilitas per baris
            $table->string('dashboard_label')->default('DASHBOARD');
            $table->string('co_driver_label')->default('CO DRIVER');
            $table->string('tl_label')->default('TL');
            $table->string('driver_label')->default('DRIVER');
            $table->string('share_token', 64)->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('seat_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seat_map_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('seat_number');
            $table->string('label', 20)->nullable();       // nomor tampil custom, kosong = seat_number
            $table->foreignId('participant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('occupant_name')->nullable();   // nama manual / nama anggota rombongan
            $table->string('color', 9)->nullable();        // hex warna rombongan, mis. #FFE699
            $table->timestamps();
            $table->unique(['seat_map_id', 'seat_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seat_assignments');
        Schema::dropIfExists('seat_maps');
    }
};
