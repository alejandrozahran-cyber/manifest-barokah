<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Membuat dua akun admin Barokah Manifest:
     * - Teh Syifa: username adminsyifa
     * - Zahran:    username adminzahran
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
            ],
            [
                'name' => env('ADMIN_ZAHRAN_NAME', 'Zahran'),
                'username' => env('ADMIN_ZAHRAN_USERNAME', 'adminzahran'),
                'password' => env('ADMIN_ZAHRAN_PASSWORD', 'adminzahran'),
            ],
        ];

        foreach ($admins as $admin) {
            // Password hanya dipasang saat akun pertama dibuat.
            // db:seed ulang TIDAK menimpa password yang sudah diganti
            // admin lewat halaman Ganti Password.
            $user = User::where('username', $admin['username'])->first();
            if ($user) {
                $user->update(['name' => $admin['name']]);
                continue;
            }
            User::create([
                'name' => $admin['name'],
                'username' => $admin['username'],
                // Kolom email tetap diisi alamat internal unik;
                // login memakai username di atas.
                'email' => $admin['username'].'@barokahtour.local',
                'password' => Hash::make($admin['password']),
            ]);
        }
    }
}
