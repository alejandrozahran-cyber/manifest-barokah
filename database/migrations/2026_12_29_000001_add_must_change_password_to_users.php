<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Akun permanen (owner + tour leader) dibuat admin dengan
 * password awal yang diinput saat itu juga; pemilik akun wajib
 * menggantinya pada login pertama sebelum bisa membuka halaman
 * lain. Akun lama default false, tidak terpengaruh.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')
            && ! Schema::hasColumn('users', 'must_change_password')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('must_change_password')->default(false)
                    ->after('password');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users')
            && Schema::hasColumn('users', 'must_change_password')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('must_change_password');
            });
        }
    }
};
