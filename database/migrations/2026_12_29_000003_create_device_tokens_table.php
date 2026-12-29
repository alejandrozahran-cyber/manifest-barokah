<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Token FCM per perangkat aplikasi Flutter, untuk push SOS
 * darurat saat aplikasi tertutup. Satu token = satu instalasi
 * aplikasi; token unik global: bila HP yang sama login akun
 * lain, baris token pindah ke akun yang baru login (controller
 * updateOrCreate berdasarkan token). Token bukan rahasia akun,
 * tapi tetap jangan diekspos ke API publik/log.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('device_tokens')) {
            return;
        }

        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Token FCM bisa >255 karakter; 512 cukup dan index
            // uniknya muat di MySQL utf8mb4 (512*4=2048 < 3072).
            $table->string('token', 512)->unique();
            $table->string('platform', 32)->nullable();
            $table->string('app_version', 32)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_tokens');
    }
};
