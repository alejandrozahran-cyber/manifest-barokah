<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan audit backend 18 Des 2026:
 * - api_tokens.abilities: scope minimal token APK.
 * - snapshot path TTD per invoice (participants/manual_invoices/
 *   estimates): edit profil penanda tangan tidak lagi mengubah
 *   gambar TTD invoice lama. Di-backfill dari profil saat ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('api_tokens') && ! Schema::hasColumn('api_tokens', 'abilities')) {
            Schema::table('api_tokens', function (Blueprint $table) {
                $table->json('abilities')->nullable();
            });
        }
        $snapshots = [
            'participants' => ['invoice_signer_id', 'invoice_signature_path'],
            'manual_invoices' => ['signer_id', 'signer_signature_path'],
            'estimates' => ['signer_id', 'signer_signature_path'],
        ];
        foreach ($snapshots as $table => [$signerColumn, $snapshotColumn]) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, $snapshotColumn)) {
                continue;
            }
            Schema::table($table, function (Blueprint $blueprint) use ($snapshotColumn) {
                $blueprint->string($snapshotColumn)->nullable();
            });
            if (Schema::hasTable('invoice_signers') && Schema::hasColumn($table, $signerColumn)) {
                $paths = DB::table('invoice_signers')->pluck('signature_path', 'id');
                foreach ($paths as $signerId => $path) {
                    if ($path) {
                        DB::table($table)->where($signerColumn, $signerId)
                            ->update([$snapshotColumn => $path]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('api_tokens') && Schema::hasColumn('api_tokens', 'abilities')) {
            Schema::table('api_tokens', fn (Blueprint $table) => $table->dropColumn('abilities'));
        }
        foreach ([
            'participants' => 'invoice_signature_path',
            'manual_invoices' => 'signer_signature_path',
            'estimates' => 'signer_signature_path',
        ] as $table => $column) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($column));
            }
        }
    }
};
