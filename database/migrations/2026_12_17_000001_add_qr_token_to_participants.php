<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            // Token acak QR peserta: payload QR berisi URL tiket publik
            // /qr/peserta/{token}. Nullable — diterbitkan sekali saat
            // kartu QR peserta pertama kali dibuka/diminta.
            $table->string('qr_token', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->dropUnique(['qr_token']);
        });
        Schema::table('participants', function (Blueprint $table) {
            $table->dropColumn('qr_token');
        });
    }
};
