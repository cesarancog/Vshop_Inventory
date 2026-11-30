<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('document_sequences', function (Blueprint $table) {
            $table->string('key', 40)->primary();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60)->index();
            $table->string('auditable_type', 60)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->string('description');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['auditable_type', 'auditable_id']);
        });

        // Latest forecast per product and horizon. product_id NULL = whole store.
        Schema::create('forecasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('horizon_days');
            $table->enum('status', ['ok', 'insufficient_data']);
            $table->string('message')->nullable();
            $table->string('method', 60)->nullable();
            $table->unsignedSmallInteger('history_days')->default(0);
            $table->unsignedSmallInteger('sales_days')->default(0);
            $table->unsignedInteger('history_units')->default(0);
            $table->decimal('forecast_quantity', 12, 2)->nullable();
            $table->decimal('forecast_lower', 12, 2)->nullable();
            $table->decimal('forecast_upper', 12, 2)->nullable();
            $table->decimal('forecast_revenue', 14, 2)->nullable();
            $table->decimal('error_wape', 6, 2)->nullable();
            $table->enum('confidence', ['high', 'medium', 'low'])->nullable();
            $table->enum('trend', ['rising', 'stable', 'declining', 'unknown'])->default('unknown');
            $table->decimal('change_percent', 8, 2)->nullable();
            $table->unsignedInteger('recent_units')->default(0);
            $table->unsignedInteger('previous_units')->default(0);
            $table->unsignedInteger('current_stock')->default(0);
            $table->unsignedInteger('on_order')->default(0);
            $table->unsignedInteger('safety_stock')->nullable();
            $table->unsignedInteger('reorder_point')->nullable();
            $table->unsignedInteger('suggested_order_quantity')->nullable();
            $table->boolean('needs_restock')->default(false);
            $table->json('daily_forecast')->nullable();
            $table->dateTime('generated_at');
            $table->timestamps();

            $table->unique(['product_id', 'horizon_days']);
            $table->index(['horizon_days', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forecasts');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('settings');
    }
};
