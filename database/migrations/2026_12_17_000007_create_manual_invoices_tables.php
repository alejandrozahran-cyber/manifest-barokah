<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Invoice Advance: invoice buatan sendiri satu per satu ala
        // InvoiceTemple, bebas untuk apa saja (open trip, sewa bus,
        // gathering, study tour, event, jasa lain) — bukan hanya
        // invoice peserta trip. Item bebas multi-baris.
        if (! Schema::hasTable('manual_invoices')) {
            Schema::create('manual_invoices', function (Blueprint $table) {
                $table->id();
                // Nomor acak 11 digit, unik (juga tidak boleh tabrakan
                // dengan participants.invoice_no — dijaga di model).
                $table->string('invoice_no', 11)->unique();
                $table->string('client_name', 150);
                $table->string('client_whatsapp', 20)->nullable();
                // Jenis layanan bebas, mis. Open Trip / Sewa Bus /
                // Gathering / Study Tour / Event / Lainnya.
                $table->string('category', 100)->nullable()->index();
                $table->date('invoice_date');
                $table->date('due_date')->nullable()->index();
                // Matematika InvoiceTemple:
                // amount item = qty x rate; subtotal = jumlah amount;
                // discount dari subtotal; tax dari (subtotal - discount);
                // total = subtotal - discount + tax;
                // sisa (balance due) = total - paid_amount.
                // Persen diisi -> nominal dihitung ulang server;
                // persen kosong -> nominal dipakai apa adanya.
                $table->unsignedBigInteger('subtotal')->default(0);
                $table->decimal('discount_percent', 5, 2)->nullable();
                $table->unsignedBigInteger('discount_amount')->default(0);
                $table->decimal('tax_percent', 5, 2)->nullable();
                $table->unsignedBigInteger('tax_amount')->default(0);
                $table->unsignedBigInteger('total')->default(0);
                $table->unsignedBigInteger('paid_amount')->default(0);
                $table->date('paid_date')->nullable();
                $table->text('notes')->nullable();
                // Admin pembuat + penanda tangan (profil atau manual),
                // pola yang sama dengan invoice peserta.
                $table->string('issued_by', 100)->nullable();
                $table->foreignId('signer_id')->nullable()
                    ->constrained('invoice_signers')->nullOnDelete();
                $table->string('signer_name', 100)->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('manual_invoice_items')) {
            Schema::create('manual_invoice_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('manual_invoice_id')
                    ->constrained('manual_invoices')->cascadeOnDelete();
                $table->string('description', 500);
                // qty boleh desimal (mis. 1,5 hari); amount = qty x rate
                // dibulatkan ke rupiah penuh.
                $table->decimal('qty', 12, 2)->default(1);
                $table->unsignedBigInteger('rate')->default(0);
                $table->unsignedBigInteger('amount')->default(0);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_invoice_items');
        Schema::dropIfExists('manual_invoices');
    }
};
