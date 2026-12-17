<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan audit web/API Barokah Manifest:
 * - soft-delete trip & peserta (bisa dipulihkan dari Sampah);
 * - snapshot harga per orang saat invoice diterbitkan, supaya edit
 *   harga trip tidak mengubah invoice lama;
 * - notifikasi admin per-admin (user_id);
 * - kunci idempotency API (pembayaran/import tidak dobel);
 * - TTD default Syifa tidak lagi file publik: path diarahkan ke
 *   berkas privat bawaan aplikasi (disajikan via signed URL).
 * Kolom QR/check-in lama sengaja dibiarkan (fitur ditunda).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('trips') && ! Schema::hasColumn('trips', 'deleted_at')) {
            Schema::table('trips', function (Blueprint $table) {
                $table->softDeletes();
            });
        }
        if (Schema::hasTable('participants')) {
            Schema::table('participants', function (Blueprint $table) {
                if (! Schema::hasColumn('participants', 'deleted_at')) {
                    $table->softDeletes();
                }
                if (! Schema::hasColumn('participants', 'invoice_price_per_person')) {
                    $table->unsignedBigInteger('invoice_price_per_person')->nullable();
                }
            });
            // Invoice yang sudah terbit: kunci harga trip saat ini sebagai
            // snapshot supaya edit harga berikutnya tidak mengubahnya.
            DB::statement(
                'update participants set invoice_price_per_person = '
                .'(select price_per_person from trips where trips.id = participants.trip_id) '
                .'where invoice_no is not null and invoice_price_per_person is null'
            );
        }
        if (Schema::hasTable('admin_notifications')
            && ! Schema::hasColumn('admin_notifications', 'user_id')) {
            Schema::table('admin_notifications', function (Blueprint $table) {
                $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
                $table->index(['user_id', 'read_at']);
            });
        }
        if (! Schema::hasTable('idempotency_keys')) {
            Schema::create('idempotency_keys', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
                $table->string('scope', 60);
                $table->string('key', 128);
                $table->string('request_hash', 64);
                $table->unsignedSmallInteger('response_status');
                $table->longText('response_body')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'scope', 'key']);
            });
        }
        if (Schema::hasTable('invoice_signers')) {
            DB::table('invoice_signers')
                ->where('signature_path', 'images/tanda-tangan-syifa.jpg')
                ->update(['signature_path' => 'private-default/tanda-tangan-syifa.jpg']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
        if (Schema::hasTable('admin_notifications')
            && Schema::hasColumn('admin_notifications', 'user_id')) {
            Schema::table('admin_notifications', function (Blueprint $table) {
                $table->dropConstrainedForeignId('user_id');
            });
        }
        if (Schema::hasTable('participants')) {
            Schema::table('participants', function (Blueprint $table) {
                if (Schema::hasColumn('participants', 'invoice_price_per_person')) {
                    $table->dropColumn('invoice_price_per_person');
                }
                if (Schema::hasColumn('participants', 'deleted_at')) {
                    $table->dropSoftDeletes();
                }
            });
        }
        if (Schema::hasTable('trips') && Schema::hasColumn('trips', 'deleted_at')) {
            Schema::table('trips', function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
        // Path TTD default tidak dikembalikan ke publik.
    }
};
