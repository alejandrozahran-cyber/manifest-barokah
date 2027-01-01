<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_chat_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('client_id');
            $table->unique(['creator_id', 'client_id']);
            $table->timestamps();
        });
        Schema::create('team_chat_members', function (Blueprint $table) {
            $table->foreignId('group_id')->constrained('team_chat_groups')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('visible_after_id')->default(0);
            $table->unsignedBigInteger('last_read_id')->default(0);
            $table->timestamps();
            $table->primary(['group_id', 'user_id']);
            $table->index('user_id');
        });
        Schema::create('team_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained('team_chat_groups')->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('client_id');
            $table->string('kind', 20);
            $table->text('body')->nullable();
            $table->string('media_name', 100)->nullable();
            $table->string('media_mime', 50)->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['sender_id', 'client_id']);
            $table->index(['group_id', 'id']);
        });
        Schema::create('team_chat_snap_recipients', function (Blueprint $table) {
            $table->foreignId('message_id')->constrained('team_chat_messages')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('opened_at')->nullable();
            $table->primary(['message_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_chat_snap_recipients');
        Schema::dropIfExists('team_chat_messages');
        Schema::dropIfExists('team_chat_members');
        Schema::dropIfExists('team_chat_groups');
    }
};
