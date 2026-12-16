<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pengaturan invoice yang bisa di-custom admin (satu baris, id=1).
        Schema::create('invoice_settings', function (Blueprint $table) {
            $table->id();
            $table->string('company_name');
            $table->string('brand_name')->nullable();
            $table->string('address');
            $table->string('mobile')->nullable();
            $table->string('telephone')->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_account_name')->nullable();
            $table->text('terms')->nullable();
            $table->string('signer_name')->nullable();
            $table->timestamps();
        });

        Schema::table('participants', function (Blueprint $table) {
            // Admin yang membuat/menerbitkan invoice + penanda tangan per invoice.
            $table->string('invoice_issued_by')->nullable();
            $table->string('invoice_signer_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->dropColumn(['invoice_issued_by', 'invoice_signer_name']);
        });
        Schema::dropIfExists('invoice_settings');
    }
};
