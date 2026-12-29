<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laporan trip MANDIRI tour leader (keputusan pemilik
 * 29 Des 2026): tour leader sendiri yang membuat laporan —
 * tanggal berapa, trip apa — tanpa menunggu admin menugaskan
 * trip, tanpa kategori/narasi. Baris pengeluaran (keterangan
 * bebas + nominal + foto bukti opsional) existing (trip_expenses)
 * dikaitkan ke laporan lewat report_id; data lama
 * (report_id null, trip_id terisi) tetap terbaca apa adanya.
 * trip_expenses.trip_id menjadi nullable karena laporan
 * mandiri tidak wajib terikat trip existing (nama trip bebas
 * ketik; trip_id laporan hanya saran/pilihan bila cocok).
 * Penugasan lama (trip_tour_leaders) TIDAK dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tour_leader_reports')) {
            Schema::create('tour_leader_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('trip_id')->nullable()
                    ->constrained()->nullOnDelete();
                $table->date('report_date');
                $table->string('trip_name');
                // Tanpa kolom narasi/kegiatan: kepala laporan
                // hanya tanggal + nama trip.
                $table->timestamps();
                $table->index(['user_id', 'report_date']);
                $table->index('report_date');
            });
        }
        if (Schema::hasTable('trip_expenses')
            && ! Schema::hasColumn('trip_expenses', 'report_id')) {
            Schema::table('trip_expenses', function (Blueprint $table) {
                $table->foreignId('report_id')->nullable()
                    ->after('trip_id')
                    ->constrained('tour_leader_reports')
                    ->cascadeOnDelete();
            });
        }
        if (Schema::hasTable('trip_expenses')) {
            // Laporan mandiri: item biaya tidak wajib punya trip.
            Schema::table('trip_expenses', function (Blueprint $table) {
                $table->foreignId('trip_id')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('trip_expenses')
            && Schema::hasColumn('trip_expenses', 'report_id')) {
            Schema::table('trip_expenses', function (Blueprint $table) {
                $table->dropConstrainedForeignId('report_id');
            });
        }
        Schema::dropIfExists('tour_leader_reports');
        // trip_id sengaja tetap nullable: mengembalikannya
        // NOT NULL akan gagal/bahaya bila sudah ada item
        // laporan mandiri tanpa trip.
    }
};
