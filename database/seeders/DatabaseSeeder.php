<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Membuat dua akun Barokah Manifest (BUKAN dua adminzahran;
     * username unik di database):
     * - Teh Syifa: username adminsyifa, role operasional
     *   (semua operasional, TANPA Digital Marketing)
     * - Zahran:    username adminzahran, role marketing
     *   (HANYA Digital Marketing, bukan akses penuh)
     *
     * FAIL-CLOSED soal password: repo ini publik, jadi TIDAK ada
     * password bawaan/fallback di kode maupun .env.example.
     * Password akun BARU wajib diisi lewat .env server
     * (ADMIN_SYIFA_PASSWORD / ADMIN_ZAHRAN_PASSWORD) sebelum
     * db:seed pertama. Env kosong atau sama dengan username =
     * seeder berhenti dengan error jelas dan tidak membuat akun
     * apa pun (tidak ada akun setengah jadi berpassword tebakan).
     *
     * Akun yang SUDAH ada tidak butuh env password dan passwordnya
     * tidak pernah ditimpa seeder — db:seed ulang di server live
     * aman tanpa mengisi ulang env password, dan password hasil
     * ganti lewat halaman Ganti Password tetap utuh.
     */
    public function run(): void
    {
        $admins = [
            [
                'name' => env('ADMIN_SYIFA_NAME', 'Teh Syifa'),
                'username' => env('ADMIN_SYIFA_USERNAME', 'adminsyifa'),
                'password' => env('ADMIN_SYIFA_PASSWORD'),
                'password_env' => 'ADMIN_SYIFA_PASSWORD',
                'role' => 'operasional',
            ],
            [
                'name' => env('ADMIN_ZAHRAN_NAME', 'Zahran'),
                'username' => env('ADMIN_ZAHRAN_USERNAME', 'adminzahran'),
                'password' => env('ADMIN_ZAHRAN_PASSWORD'),
                'password_env' => 'ADMIN_ZAHRAN_PASSWORD',
                'role' => 'marketing',
            ],
        ];

        foreach ($admins as &$admin) {
            $admin['username'] = trim((string) $admin['username']);
            $admin['email'] = mb_strtolower($admin['username']).'@barokahtour.local';
            // Akun dicari lewat username (case-insensitive) ATAU
            // email internalnya: email yang sudah dipakai akun
            // ber-username lain tidak boleh membuat seed crash
            // di tengah (akun kedua tidak pernah dibuat).
            $admin['existing'] = User::query()
                ->whereRaw('LOWER(TRIM(username)) = ?', [mb_strtolower($admin['username'])])
                ->orWhereRaw('LOWER(TRIM(email)) = ?', [$admin['email']])
                ->first();
        }
        unset($admin);

        // Validasi SEBELUM menulis apa pun: akun baru tanpa
        // password env yang layak = berhenti total, jangan buat
        // satu akun lalu gagal di akun berikutnya.
        $kurang = [];
        foreach ($admins as $admin) {
            if ($admin['existing']) {
                continue;
            }
            $password = (string) ($admin['password'] ?? '');
            if (trim($password) === ''
                || mb_strtolower($password) === mb_strtolower($admin['username'])) {
                $kurang[] = $admin['password_env'];
            }
        }
        if ($kurang !== []) {
            throw new RuntimeException(
                'Seeder dibatalkan: isi '.implode(' dan ', $kurang)
                .' di .env dengan password kuat (tidak boleh kosong '
                .'atau sama dengan username) sebelum menjalankan '
                .'db:seed. Tidak ada password bawaan di repo publik ini.'
            );
        }

        $hasRoleColumn = Schema::hasColumn('users', 'role');
        foreach ($admins as $admin) {
            try {
                $user = $admin['existing'];
                if ($user) {
                    // Nama + role selalu disamakan; password TIDAK
                    // ditimpa. Username disamakan hanya bila belum
                    // dipakai akun lain (bentrok = biarkan apa adanya).
                    $update = ['name' => $admin['name']];
                    if ($hasRoleColumn) {
                        $update['role'] = $admin['role'];
                    }
                    $usernameDipakaiLain = User::query()
                        ->whereKeyNot($user->id)
                        ->whereRaw('LOWER(TRIM(username)) = ?', [mb_strtolower($admin['username'])])
                        ->exists();
                    if (! $usernameDipakaiLain) {
                        $update['username'] = $admin['username'];
                    }
                    $user->update($update);
                    continue;
                }
                $baru = [
                    'name' => $admin['name'],
                    'username' => $admin['username'],
                    // Kolom email tetap diisi alamat internal unik;
                    // login memakai username di atas.
                    'email' => $admin['email'],
                    'password' => Hash::make((string) $admin['password']),
                ];
                // Instalasi lama yang belum migrasi kolom role:
                // jangan crash hanya karena kolomnya belum ada.
                if ($hasRoleColumn) {
                    $baru['role'] = $admin['role'];
                }
                User::create($baru);
            } catch (\Illuminate\Database\QueryException $e) {
                // Bentrok unik (username/email) karena balapan atau
                // data lama: lewati akun ini, akun berikutnya tetap
                // dicoba. Error database lain tetap dilempar.
                if (! \App\Support\DocumentNumbers::isUniqueViolation($e, 'username')
                    && ! \App\Support\DocumentNumbers::isUniqueViolation($e, 'email')
                    && ! str_contains(strtolower($e->getMessage()), 'unique')
                    && ! str_contains(strtolower($e->getMessage()), 'duplicate')) {
                    throw $e;
                }
            }
        }
    }
}
