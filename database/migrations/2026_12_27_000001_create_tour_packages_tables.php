<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_prices', function (Blueprint $table) {
            $table->id();
            $table->string('category'); // tiket|hotel|kendaraan|kapal|makan|guide|dokumentasi|asuransi|lainnya
            $table->string('name');
            $table->string('destination')->nullable();
            $table->string('vendor_name');
            $table->string('unit'); // per_pax|per_group|per_room_night|per_vehicle_day|per_unit
            $table->unsignedBigInteger('price');
            $table->string('currency', 3)->default('IDR');
            $table->text('source_note')->nullable();
            $table->date('verified_at');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['category', 'destination', 'is_active']);
        });

        Schema::create('tour_packages', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('destination')->nullable();
            $table->string('departure_city')->nullable();
            $table->string('customer_name')->nullable();
            $table->string('duration_text')->nullable();
            $table->unsignedInteger('participants')->default(30);
            $table->unsignedInteger('foc')->default(0);
            $table->unsignedInteger('crew')->default(0);
            $table->unsignedInteger('days')->default(1);
            $table->unsignedInteger('nights')->default(0);
            $table->text('itinerary')->nullable();
            $table->text('includes')->nullable();
            $table->text('excludes')->nullable();
            $table->text('notes')->nullable();
            $table->string('margin_type')->default('percent_price');
            $table->decimal('margin_value', 14, 2)->default(10);
            $table->string('fee_type')->default('none');
            $table->decimal('fee_value', 14, 2)->default(0);
            $table->string('dp_type')->default('percent');
            $table->decimal('dp_value', 14, 2)->default(30);
            $table->decimal('child_percent', 6, 2)->default(75);
            $table->unsignedBigInteger('single_supplement')->nullable();
            $table->unsignedBigInteger('rounding')->default(1000);
            $table->string('status')->default('draft');
            $table->json('ai_messages')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('tour_package_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tour_package_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_price_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category');
            $table->string('name');
            $table->string('unit');
            // Snapshot harga dari database Harga Vendor saat item dipilih.
            // 0 = harga belum ada, wajib dicek, export PDF diblokir.
            $table->unsignedBigInteger('unit_price')->default(0);
            $table->unsignedInteger('capacity')->nullable(); // kursi kendaraan
            $table->unsignedInteger('occupancy')->nullable(); // isi kamar
            $table->decimal('quantity', 10, 2)->default(1); // untuk per_unit
            $table->unsignedInteger('multiplier')->default(1); // mis. 5x makan, hari/malam manual
            $table->string('source_vendor')->nullable();
            $table->date('source_date')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tour_package_items');
        Schema::dropIfExists('tour_packages');
        Schema::dropIfExists('vendor_prices');
    }
};
