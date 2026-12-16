<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Profil penanda tangan invoice: nama + gambar tanda tangan,
        // bisa ditambah/di-upload admin seperti aplikasi Invoice Template.
        Schema::create('invoice_signers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('signature_path')->nullable(); // relatif ke public/, mis. images/signatures/xxx.png
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::table('participants', function (Blueprint $table) {
            $table->foreignId('invoice_signer_id')->nullable()
                ->constrained('invoice_signers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invoice_signer_id');
        });
        Schema::dropIfExists('invoice_signers');
    }
};
