<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan audit modul InvoiceTemple:
 * - manual_invoices.source_estimate_id unik: satu estimate hanya
 *   bisa menghasilkan satu invoice, termasuk saat convert balapan;
 * - inventory_movements.purchase_order_id: mutasi stok dari PO
 *   bisa ditelusuri ke PO-nya;
 * - audit_logs.details: rincian sebelum/sesudah mutasi keuangan
 *   dan stok, dicatat dalam transaksi yang sama dengan mutasinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('manual_invoices')
            && ! Schema::hasColumn('manual_invoices', 'source_estimate_id')) {
            Schema::table('manual_invoices', function (Blueprint $table) {
                $table->foreignId('source_estimate_id')->nullable()
                    ->unique()->constrained('estimates')->nullOnDelete();
            });
            // Backfill dari estimate yang sudah ter-convert. Bila ada
            // duplikat lama (dua invoice dari estimate sama), hanya
            // invoice pertama yang ditandai supaya unique tidak gagal.
            if (Schema::hasTable('estimates')) {
                $estimates = DB::table('estimates')
                    ->whereNotNull('converted_invoice_id')
                    ->orderBy('id')
                    ->get(['id', 'converted_invoice_id']);
                foreach ($estimates as $estimate) {
                    $already = DB::table('manual_invoices')
                        ->where('source_estimate_id', $estimate->id)->exists();
                    if ($already) {
                        continue;
                    }
                    DB::table('manual_invoices')
                        ->where('id', $estimate->converted_invoice_id)
                        ->whereNull('source_estimate_id')
                        ->update(['source_estimate_id' => $estimate->id]);
                }
            }
        }
        if (Schema::hasTable('inventory_movements')
            && ! Schema::hasColumn('inventory_movements', 'purchase_order_id')) {
            Schema::table('inventory_movements', function (Blueprint $table) {
                $table->foreignId('purchase_order_id')->nullable()
                    ->constrained('purchase_orders')->nullOnDelete();
            });
        }
        if (Schema::hasTable('audit_logs')
            && ! Schema::hasColumn('audit_logs', 'details')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->json('details')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('audit_logs') && Schema::hasColumn('audit_logs', 'details')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->dropColumn('details');
            });
        }
        if (Schema::hasTable('inventory_movements')
            && Schema::hasColumn('inventory_movements', 'purchase_order_id')) {
            Schema::table('inventory_movements', function (Blueprint $table) {
                $table->dropConstrainedForeignId('purchase_order_id');
            });
        }
        if (Schema::hasTable('manual_invoices')
            && Schema::hasColumn('manual_invoices', 'source_estimate_id')) {
            Schema::table('manual_invoices', function (Blueprint $table) {
                $table->dropConstrainedForeignId('source_estimate_id');
            });
        }
    }
};
