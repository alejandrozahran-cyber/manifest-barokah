<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_memories', function (Blueprint $table) {
            $table->id();
            // scope=user: milik user_id. scope=organization: bersama Barokah.
            $table->string('scope')->default('organization');
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            // preference|destination|style|correction|deal_history
            $table->string('category');
            $table->text('content');
            $table->string('source')->default('manual'); // manual|ai|deal
            $table->foreignId('tour_package_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['scope', 'user_id', 'category', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_memories');
    }
};
