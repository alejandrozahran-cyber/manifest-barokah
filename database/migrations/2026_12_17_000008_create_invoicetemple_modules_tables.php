<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Modul ala InvoiceTemple: Estimates, Purchase Orders,
        // Inventory, Receipts. Matematika sama: amount = qty x rate;
        // subtotal = jumlah amount; discount dari subtotal;
        // tax dari (subtotal - discount); total = subtotal - discount + tax;
        // sisa = total - paid. Server menghitung ulang.
        if (! Schema::hasTable('estimates')) {
            Schema::create('estimates', function (Blueprint $table) {
                $table->id();
                $table->string('estimate_no', 20)->unique();
                $table->string('client_name', 150);
                $table->string('client_whatsapp', 20)->nullable();
                $table->string('category', 100)->nullable()->index();
                $table->date('estimate_date');
                $table->date('expiry_date')->nullable()->index();
                $table->unsignedBigInteger('subtotal')->default(0);
                $table->decimal('discount_percent', 5, 2)->nullable();
                $table->unsignedBigInteger('discount_amount')->default(0);
                $table->decimal('tax_percent', 5, 2)->nullable();
                $table->unsignedBigInteger('tax_amount')->default(0);
                $table->unsignedBigInteger('total')->default(0);
                $table->string('status', 20)->default('open')->index();
                $table->foreignId('converted_invoice_id')->nullable()
                    ->constrained('manual_invoices')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->string('issued_by', 100)->nullable();
                $table->foreignId('signer_id')->nullable()
                    ->constrained('invoice_signers')->nullOnDelete();
                $table->string('signer_name', 100)->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
        if (! Schema::hasTable('estimate_items')) {
            Schema::create('estimate_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('estimate_id')->constrained('estimates')->cascadeOnDelete();
                $table->string('description', 500);
                $table->decimal('qty', 12, 2)->default(1);
                $table->unsignedBigInteger('rate')->default(0);
                $table->unsignedBigInteger('amount')->default(0);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('inventory_items')) {
            Schema::create('inventory_items', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150)->index();
                $table->string('sku', 50)->nullable()->unique();
                $table->string('unit', 30)->default('pcs');
                $table->decimal('stock', 12, 2)->default(0);
                $table->decimal('min_stock', 12, 2)->default(0);
                $table->unsignedBigInteger('purchase_price')->default(0);
                $table->unsignedBigInteger('selling_price')->default(0);
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
        if (! Schema::hasTable('inventory_movements')) {
            Schema::create('inventory_movements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('inventory_item_id')->constrained('inventory_items')->cascadeOnDelete();
                $table->string('type', 20)->index();
                $table->decimal('qty', 12, 2);
                $table->decimal('stock_after', 12, 2);
                $table->string('note', 500)->nullable();
                $table->string('created_by', 100)->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('purchase_orders')) {
            Schema::create('purchase_orders', function (Blueprint $table) {
                $table->id();
                $table->string('po_no', 20)->unique();
                $table->string('vendor_name', 150);
                $table->string('vendor_whatsapp', 20)->nullable();
                $table->string('category', 100)->nullable()->index();
                $table->date('order_date');
                $table->date('expected_date')->nullable()->index();
                $table->unsignedBigInteger('subtotal')->default(0);
                $table->decimal('discount_percent', 5, 2)->nullable();
                $table->unsignedBigInteger('discount_amount')->default(0);
                $table->decimal('tax_percent', 5, 2)->nullable();
                $table->unsignedBigInteger('tax_amount')->default(0);
                $table->unsignedBigInteger('total')->default(0);
                $table->unsignedBigInteger('paid_amount')->default(0);
                $table->date('paid_date')->nullable();
                $table->string('status', 20)->default('draft')->index();
                $table->timestamp('converted_at')->nullable();
                $table->text('notes')->nullable();
                $table->string('issued_by', 100)->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
        if (! Schema::hasTable('purchase_order_items')) {
            Schema::create('purchase_order_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
                $table->foreignId('inventory_item_id')->nullable()
                    ->constrained('inventory_items')->nullOnDelete();
                $table->string('description', 500);
                $table->decimal('qty', 12, 2)->default(1);
                $table->unsignedBigInteger('rate')->default(0);
                $table->unsignedBigInteger('amount')->default(0);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('receipts')) {
            Schema::create('receipts', function (Blueprint $table) {
                $table->id();
                $table->string('receipt_no', 20)->unique();
                $table->foreignId('manual_invoice_id')->nullable()
                    ->constrained('manual_invoices')->nullOnDelete();
                $table->string('client_name', 150);
                $table->string('client_whatsapp', 20)->nullable();
                $table->unsignedBigInteger('amount')->default(0);
                $table->string('method', 50)->default('Transfer');
                $table->date('receipt_date');
                $table->text('notes')->nullable();
                $table->string('issued_by', 100)->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('receipts');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('inventory_items');
        Schema::dropIfExists('estimate_items');
        Schema::dropIfExists('estimates');
    }
};
