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

        // Backfill akun yang sudah ada di server, case-insensitive
        // + trim (username/email/role ' AdminZahran ' / 'MARKETING'
        // tetap dikenali). Username bisa diganti lewat .env, jadi
        // cek env + bawaan + email internal (termasuk email turunan
        // username kustom .env).
        $normal = fn ($v) => strtolower(trim((string) ($v ?? '')));
        $identitas = function (string $envKey, string $bawaan) use ($normal): array {
            $usernameKustom = $normal(env($envKey, $bawaan));

            return [
                'username' => array_values(array_unique(array_filter([$usernameKustom, $bawaan]))),
                'email' => array_values(array_unique(array_filter([
                    $bawaan.'@barokahtour.local',
                    $usernameKustom !== '' ? $usernameKustom.'@barokahtour.local' : '',
                ]))),
            ];
        };
        $marketing = $identitas('ADMIN_ZAHRAN_USERNAME', 'adminzahran');
        $operasional = $identitas('ADMIN_SYIFA_USERNAME', 'adminsyifa');

        foreach (DB::table('users')->get(['id', 'username', 'email', 'role']) as $user) {
            $username = $normal($user->username ?? '');
            $email = $normal($user->email ?? '');
            $cocokMarketing = in_array($username, $marketing['username'], true)
                || in_array($email, $marketing['email'], true);
            $cocokOperasional = in_array($username, $operasional['username'], true)
                || in_array($email, $operasional['email'], true);
            // Identitas silang (mis. username marketing tetapi email
            // operasional, atau username kustom .env sama untuk
            // kedua akun) TIDAK PERNAH jadi operasional: role yang
            // lebih sempit (marketing) yang menang.
            $roleLama = $normal($user->role ?? '');
            $role = match (true) {
                $cocokMarketing => 'marketing',
                $cocokOperasional => 'operasional',
                in_array($roleLama, ['marketing', 'operasional'], true) => $roleLama,
                // Akun lain tanpa identitas dikenal: default
                // operasional supaya tidak terkunci (keputusan awal).
                default => 'operasional',
            };
            if ($role !== ($user->role ?? null)) {
                DB::table('users')->where('id', $user->id)->update(['role' => $role]);
            }
        }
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
