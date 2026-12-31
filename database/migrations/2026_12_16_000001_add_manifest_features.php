<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->string('lead_source')->default('Lainnya');
            $table->dateTime('checked_in_at')->nullable();
            $table->string('booking_status')->default('aktif'); // aktif|refund
            $table->unsignedBigInteger('refund_amount')->default(0);
            $table->dateTime('refunded_at')->nullable();
            $table->string('refund_note')->nullable();
        });
        Schema::create('participant_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // refund|reschedule
            $table->foreignId('from_trip_id')->nullable()->constrained('trips')->nullOnDelete();
            $table->foreignId('to_trip_id')->nullable()->constrained('trips')->nullOnDelete();
            $table->unsignedBigInteger('amount')->default(0);
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('participant_histories');
        Schema::table('participants', function (Blueprint $table) {
            $table->dropColumn(['lead_source', 'checked_in_at', 'booking_status', 'refund_amount', 'refunded_at', 'refund_note']);
        });
    }
};
