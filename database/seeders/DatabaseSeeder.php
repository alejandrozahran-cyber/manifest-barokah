<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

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
     * Username dan password bisa diganti lewat .env
     * (ADMIN_SYIFA_USERNAME / ADMIN_SYIFA_PASSWORD dan
     * ADMIN_ZAHRAN_USERNAME / ADMIN_ZAHRAN_PASSWORD).
     * Password disimpan ter-hash. WAJIB ganti password bawaan
     * ini lewat .env SEBELUM aplikasi live beneran, karena repo
     * ini publik. Lihat README bagian Keamanan.
     */
    public function run(): void
    {
        $admins = [
            [
                'name' => env('ADMIN_SYIFA_NAME', 'Teh Syifa'),
                'username' => env('ADMIN_SYIFA_USERNAME', 'adminsyifa'),
                'password' => env('ADMIN_SYIFA_PASSWORD', 'adminsyifa'),
                'role' => 'operasional',
            ],
            [
                'name' => env('ADMIN_ZAHRAN_NAME', 'Zahran'),
                'username' => env('ADMIN_ZAHRAN_USERNAME', 'adminzahran'),
                'password' => env('ADMIN_ZAHRAN_PASSWORD', 'adminzahran'),
                'role' => 'marketing',
            ],
        ];

        $hasRoleColumn = \Illuminate\Support\Facades\Schema::hasColumn('users', 'role');
        foreach ($admins as $admin) {
            $admin['username'] = trim((string) $admin['username']);
            $emailInternal = mb_strtolower($admin['username']).'@barokahtour.local';
            try {
                // Password hanya dipasang saat akun pertama dibuat.
                // db:seed ulang TIDAK menimpa password yang sudah
                // diganti admin lewat halaman Ganti Password.
                // Akun dicari lewat username (case-insensitive) ATAU
                // email internalnya: email yang sudah dipakai akun
                // ber-username lain tidak boleh membuat seed crash
                // di tengah (akun kedua tidak pernah dibuat).
                $user = User::query()
                    ->whereRaw('LOWER(TRIM(username)) = ?', [mb_strtolower($admin['username'])])
                    ->orWhereRaw('LOWER(TRIM(email)) = ?', [$emailInternal])
                    ->first();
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
                    'email' => $emailInternal,
                    'password' => Hash::make($admin['password']),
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
