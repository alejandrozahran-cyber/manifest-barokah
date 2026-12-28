<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profil tour leader: foto, nomor WhatsApp, dan pengalaman.
 * Nama + email memakai kolom users yang sudah ada; profil
 * tampil di halaman Pantau (Pak Rizal + Teh Syifa) dan bisa
 * diubah tour leader sendiri maupun dari Pantau.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'photo_path')) {
                $table->string('photo_path')->nullable();
            }
            if (! Schema::hasColumn('users', 'whatsapp')) {
                $table->string('whatsapp', 20)->nullable();
            }
            if (! Schema::hasColumn('users', 'experience')) {
                $table->text('experience')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['photo_path', 'whatsapp', 'experience'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
