<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catatan bebas per peserta: permintaan khusus, alergi,
        // janji pelunasan tanggal berapa, dll. Nempel di data peserta.
        Schema::create('participant_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->boolean('is_important')->default(false);
            $table->string('author_name')->nullable();
            $table->timestamps();
        });

        // Notifikasi admin di dalam aplikasi: peserta baru, pembayaran
        // masuk, reminder H-5 belum lunas. dedupe_key mencegah notifikasi
        // reminder yang sama dibuat berulang di hari yang sama.
        Schema::create('admin_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // peserta_baru | pembayaran | reminder_h5
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('url')->nullable();
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('participant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('dedupe_key')->nullable()->unique();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_notifications');
        Schema::dropIfExists('participant_notes');
    }
};
