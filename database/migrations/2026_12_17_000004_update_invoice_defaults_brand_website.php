<?php

use App\Models\InvoiceSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Default invoice lama masih memakai brand "BAROKAH TOUR & TRAVEL" dan
 * website www.barokahtour.com (domain bermasalah, jangan dipakai).
 * Hanya nilai persis default lama yang diganti; isian custom admin
 * tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('invoice_settings')) {
            return;
        }
        // Baris pengaturan default dibuat di migrasi supaya membuka
        // halaman invoice (GET) tidak perlu menulis.
        if (DB::table('invoice_settings')->count() === 0) {
            DB::table('invoice_settings')->insert(array_merge(
                InvoiceSetting::defaults(),
                ['created_at' => now(), 'updated_at' => now()]
            ));
        }
        DB::table('invoice_settings')
            ->where('website', 'www.barokahtour.com')
            ->update(['website' => '']);
        DB::table('invoice_settings')
            ->where('brand_name', 'BAROKAH TOUR & TRAVEL')
            ->update(['brand_name' => 'BAROKAH TOUR INDONESIA']);

        // Profil penanda tangan default dibuat di migrasi supaya halaman
        // invoice (GET) tidak perlu menulis untuk membuatnya.
        if (Schema::hasTable('invoice_signers') && DB::table('invoice_signers')->count() === 0) {
            DB::table('invoice_signers')->insert([
                'name' => 'Syifa Indah',
                'signature_path' => 'images/tanda-tangan-syifa.jpg',
                'is_default' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Tidak dikembalikan: brand/website lama memang tidak dipakai lagi.
    }
};
