<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rekonsiliasi API Flutter <-> Laravel:
 * - custom invoice per peserta (deskripsi, jatuh tempo, terms khusus,
 *   catatan internal) yang sebelumnya hanya diasumsikan aplikasi;
 * - snapshot total follower per platform per tanggal untuk
 *   POST /api/marketing/followers (terpisah dari statistik bulanan).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('participants')) {
            Schema::table('participants', function (Blueprint $table) {
                if (! Schema::hasColumn('participants', 'invoice_custom_description')) {
                    $table->text('invoice_custom_description')->nullable();
                }
                if (! Schema::hasColumn('participants', 'invoice_custom_terms')) {
                    $table->text('invoice_custom_terms')->nullable();
                }
                if (! Schema::hasColumn('participants', 'invoice_due_date')) {
                    $table->date('invoice_due_date')->nullable();
                }
                if (! Schema::hasColumn('participants', 'invoice_custom_note')) {
                    $table->text('invoice_custom_note')->nullable();
                }
            });
        }
        if (! Schema::hasTable('marketing_follower_snapshots')) {
            Schema::create('marketing_follower_snapshots', function (Blueprint $table) {
                $table->id();
                $table->string('platform', 50);
                $table->unsignedBigInteger('followers');
                $table->date('recorded_at');
                $table->timestamps();
                $table->unique(['platform', 'recorded_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_follower_snapshots');
        if (Schema::hasTable('participants')) {
            Schema::table('participants', function (Blueprint $table) {
                foreach (['invoice_custom_description', 'invoice_custom_terms', 'invoice_due_date', 'invoice_custom_note'] as $column) {
                    if (Schema::hasColumn('participants', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
