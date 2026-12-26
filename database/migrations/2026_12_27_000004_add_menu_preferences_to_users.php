<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Preferensi menu utama per user (dock HP + sidebar desktop),
 * diatur sendiri di Settings. Null = pakai menu bawaan role.
 * Isinya daftar key MenuCatalog, divalidasi ulang tiap dibaca.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'menu_preferences')) {
            Schema::table('users', function (Blueprint $table) {
                $table->json('menu_preferences')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'menu_preferences')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('menu_preferences');
            });
        }
    }
};
