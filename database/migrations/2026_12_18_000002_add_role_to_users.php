<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Role akun Manifest (keputusan Zahran 18 Des 2026):
     * - marketing: HANYA Digital Marketing (adminzahran).
     * - operasional: semua operasional TANPA Digital Marketing
     *   (adminsyifa). Ini juga default akun lain supaya tidak ada
     *   yang terkunci dari operasional.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role', 20)->default('operasional')->after('username');
            });
        }

        // Backfill akun yang sudah ada di server. Username bisa
        // diganti lewat .env, jadi cek env + bawaan + email internal.
        $marketingUsernames = array_unique(array_filter([
            env('ADMIN_ZAHRAN_USERNAME', 'adminzahran'),
            'adminzahran',
        ]));
        DB::table('users')
            ->whereIn('username', $marketingUsernames)
            ->orWhere('email', 'adminzahran@barokahtour.local')
            ->update(['role' => 'marketing']);

        $operasionalUsernames = array_unique(array_filter([
            env('ADMIN_SYIFA_USERNAME', 'adminsyifa'),
            'adminsyifa',
        ]));
        DB::table('users')
            ->whereIn('username', $operasionalUsernames)
            ->orWhere('email', 'adminsyifa@barokahtour.local')
            ->update(['role' => 'operasional']);

        // Nilai aneh/kosong dari data lama dinormalisasi.
        DB::table('users')
            ->whereNotIn('role', ['marketing', 'operasional'])
            ->orWhereNull('role')
            ->update(['role' => 'operasional']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('role');
            });
        }
    }
};
