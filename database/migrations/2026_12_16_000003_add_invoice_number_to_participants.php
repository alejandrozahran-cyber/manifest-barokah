<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            // Nomor invoice acak 11 digit seperti aplikasi invoice Barokah
            // (contoh: 01100502028), unik per peserta.
            $table->string('invoice_no', 11)->nullable()->unique();
            $table->date('invoice_issued_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->dropColumn(['invoice_no', 'invoice_issued_at']);
        });
    }
};
