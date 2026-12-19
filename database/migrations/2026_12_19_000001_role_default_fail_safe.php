<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Default role fail-safe (audit 19 Des 2026).
     *
     * Kolom role dibuat 2026_12_18_000002 sebagai string(20)
     * non-nullable dengan default 'operasional' — artinya user
     * baru yang dibuat tanpa role eksplisit otomatis dapat akses
     * operasional (fail-open). Migrasi ini hanya mengubah DEFAULT
     * kolom jadi '' (kosong = role tidak valid, tanpa akses apa
     * pun menurut User::normalizedRole()) dengan tipe yang sama
     * persis: string(20), non-nullable.
     *
     * Baris user yang sudah ada TIDAK diubah sama sekali: admin
     * marketing/operasional yang sudah berjalan tetap seperti
     * semula. Akun baru wajib diberi role eksplisit.
     */
    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'role')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('')->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'role')) {
            return;
        }

        // Rollback mengembalikan default lama; baris yang sudah ada
        // tetap tidak disentuh.
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('operasional')->change();
        });
    }
};
