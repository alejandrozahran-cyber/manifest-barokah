<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur digital marketing Barokah Manifest (pilihan Zahran 1, 6, 4, 3):
 * 1 pusat konten/kalender, 6 pengingat posting, 4 bank ide & hook,
 * 3 laporan bulanan. Tanpa log lead manual.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_ideas', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('type')->default('ide'); // ide|hook|audio
            $table->string('category')->nullable();
            $table->text('description')->nullable(); // isi ide / teks hook
            $table->string('audio_name')->nullable();
            $table->string('source_url')->nullable();
            $table->string('status')->default('baru'); // baru|dipakai|arsip
            $table->timestamps();
        });

        Schema::create('content_items', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('platform')->default('Instagram'); // Instagram|TikTok|Facebook
            $table->string('format')->nullable(); // Reels|Carousel|Story|Foto|Video|Live
            $table->text('idea')->nullable();
            $table->text('script')->nullable();
            $table->text('caption')->nullable();
            $table->string('status')->default('draft'); // draft|scheduled|posted
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->string('post_url')->nullable();
            // Performa diisi manual dari insight platform.
            $table->unsignedBigInteger('views')->default(0);
            $table->unsignedBigInteger('likes')->default(0);
            $table->unsignedBigInteger('comments')->default(0);
            $table->unsignedBigInteger('shares')->default(0);
            $table->unsignedBigInteger('saves')->default(0);
            $table->unsignedInteger('new_followers')->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('content_idea_id')->nullable()->constrained('content_ideas')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'scheduled_at']);
            $table->index('posted_at');
        });

        Schema::create('marketing_monthly_stats', function (Blueprint $table) {
            $table->id();
            $table->string('month', 7)->unique(); // YYYY-MM
            // Total follower baru sebulan (opsional). Bila diisi, laporan
            // memakai angka ini; bila kosong, dijumlah dari per konten.
            $table->unsignedInteger('new_followers')->nullable();
            $table->unsignedInteger('total_followers')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_monthly_stats');
        Schema::dropIfExists('content_items');
        Schema::dropIfExists('content_ideas');
    }
};
