<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Role tour leader + owner (Pak Rizal pantau semua):
 * - trip_tour_leaders: penugasan tour leader ke trip.
 * - tour_leader_locations: sharelock live (posisi terakhir per
 *   tour leader per trip, hanya saat berbagi aktif).
 * - sos_alerts: tombol SOS bahaya dari tour leader.
 * - trip_expenses: laporan biaya trip per kategori + foto struk.
 * Role user sendiri kolom string yang sudah ada (users.role),
 * nilai baru: 'tour_leader' dan 'owner'.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('trip_tour_leaders')) {
            Schema::create('trip_tour_leaders', function (Blueprint $table) {
                $table->id();
                $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['trip_id', 'user_id']);
            });
        }
        if (! Schema::hasTable('tour_leader_locations')) {
            Schema::create('tour_leader_locations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('trip_id')->nullable()->constrained()->cascadeOnDelete();
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 11, 7);
                $table->float('accuracy')->nullable();
                $table->boolean('sharing')->default(true);
                $table->timestamp('recorded_at')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'trip_id']);
            });
        }
        if (! Schema::hasTable('sos_alerts')) {
            Schema::create('sos_alerts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 11, 7)->nullable();
                $table->string('message')->nullable();
                $table->string('status')->default('aktif');
                $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('acknowledged_at')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('trip_expenses')) {
            Schema::create('trip_expenses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('category');
                $table->string('description');
                $table->unsignedBigInteger('amount');
                $table->date('expense_date');
                $table->string('receipt_path')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_expenses');
        Schema::dropIfExists('sos_alerts');
        Schema::dropIfExists('tour_leader_locations');
        Schema::dropIfExists('trip_tour_leaders');
    }
};
