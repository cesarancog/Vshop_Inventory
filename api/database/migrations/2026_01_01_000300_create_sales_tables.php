<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_number', 30)->unique();
            $table->uuid('idempotency_key')->nullable()->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->enum('status', ['completed', 'voided'])->default('completed');
            $table->dateTime('sold_at');
            $table->decimal('subtotal', 14, 2);
            $table->enum('discount_type', ['percent', 'amount'])->nullable();
            $table->decimal('discount_value', 12, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->string('discount_reason')->nullable();
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->decimal('cost_total', 14, 2)->default(0);
            // Age verification outcome only: the date of birth is never stored.
            $table->enum('age_check_status', ['verified', 'not_required']);
            $table->string('age_check_id_type', 50)->nullable();
            $table->unsignedTinyInteger('min_age_applied')->nullable();
            $table->string('notes')->nullable();
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'sold_at']);
            $table->index(['user_id', 'sold_at']);
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            // Snapshots, so old receipts stay correct after product edits.
            $table->string('product_name', 150);
            $table->string('sku', 64);
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('unit_cost', 12, 2);
            $table->decimal('line_subtotal', 14, 2);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('net_total', 14, 2);
            $table->decimal('cost_total', 14, 2);
            $table->timestamps();

            $table->unique(['sale_id', 'product_id']);
            $table->index(['product_id', 'sale_id']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->enum('method', ['cash', 'card', 'ewallet', 'bank_transfer'])->index();
            $table->decimal('amount', 14, 2);
            $table->decimal('tendered', 14, 2);
            $table->decimal('change_given', 14, 2)->default(0);
            $table->string('reference', 100)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};
