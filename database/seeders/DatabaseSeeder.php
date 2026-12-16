<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Membuat satu user admin dari .env (ADMIN_EMAIL / ADMIN_PASSWORD).
     * Ganti password-nya di .env SEBELUM menjalankan seeder di server asli,
     * atau ganti lewat tinker setelahnya. Lihat README bagian Keamanan.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@barokahtour.local')],
            [
                'name' => env('ADMIN_NAME', 'Admin Barokah'),
                'password' => Hash::make(env('ADMIN_PASSWORD', 'ganti-password-ini')),
            ]
        );
    }
}
