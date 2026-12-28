<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sharelock berdurasi + akun tour leader mandiri:
 * - tour_leader_locations.sharing_until: sharelock pilihan
 *   durasi 1 jam s.d. 3 hari, kedaluwarsa otomatis di server
 *   (posisi tidak lagi tampil di Pantau setelah lewat).
 * - tour_leader_invites: kode undangan sekali pakai supaya
 *   tiap tour leader membuat akunnya SENDIRI (nama + username
 *   + password, tanpa email); admin tidak meng-generate akun
 *   tour leader dari akun lain. Kode hanya disimpan ter-hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tour_leader_locations')
            && ! Schema::hasColumn('tour_leader_locations', 'sharing_until')) {
            Schema::table('tour_leader_locations', function (Blueprint $table) {
                $table->timestamp('sharing_until')->nullable()->after('sharing');
            });
        }
        if (! Schema::hasTable('tour_leader_invites')) {
            Schema::create('tour_leader_invites', function (Blueprint $table) {
                $table->id();
                $table->string('code_hash')->unique();
                $table->foreignId('created_by')->nullable()
                    ->constrained('users')->nullOnDelete();
                $table->timestamp('expires_at');
                $table->timestamp('used_at')->nullable();
                $table->foreignId('used_by')->nullable()
                    ->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tour_leader_invites');
        if (Schema::hasTable('tour_leader_locations')
            && Schema::hasColumn('tour_leader_locations', 'sharing_until')) {
            Schema::table('tour_leader_locations', function (Blueprint $table) {
                $table->dropColumn('sharing_until');
            });
        }
    }
};
