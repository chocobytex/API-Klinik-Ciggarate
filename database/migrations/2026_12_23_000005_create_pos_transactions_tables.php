<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->foreignId('register_id')->constrained('registers');
            $table->foreignId('user_id')->constrained('users');
            $table->string('status', 15)->default('open');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->bigInteger('opening_cash')->default(0);
            $table->bigInteger('expected_cash')->nullable();
            $table->bigInteger('actual_cash')->nullable();
            $table->bigInteger('cash_difference')->nullable();
            $table->bigInteger('total_sales_cash')->default(0);
            $table->bigInteger('total_sales_qris')->default(0);
            $table->bigInteger('total_sales_card')->default(0);
            $table->bigInteger('total_sales_transfer')->default(0);
            $table->bigInteger('total_refund_cash')->default(0);
            $table->integer('transaction_count')->default(0);
            $table->text('closing_note')->nullable();
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_tx_id')->unique();
            $table->string('invoice_no', 40)->unique();
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->foreignId('register_id')->constrained('registers');
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->index();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('customer_id')->nullable()->constrained('customers');
            $table->foreignId('price_book_id')->nullable()->constrained('price_books');
            $table->string('status', 25)->default('completed');
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('discount_total')->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0.00);
            $table->string('tax_mode', 15)->default('off');
            $table->bigInteger('tax_total')->default(0);
            $table->bigInteger('grand_total')->default(0);
            $table->text('note')->nullable();
            $table->boolean('is_offline_synced')->default(false);
            $table->timestamp('sold_at');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['outlet_id', 'sold_at', 'status']);
        });

        Schema::create('transaction_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('transactions')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('product_variant_id')->constrained('product_variants');
            $table->string('product_name', 180);
            $table->string('variant_name', 100);
            $table->string('sku', 80);
            $table->integer('qty');
            $table->integer('qty_multiplier')->default(1);
            $table->integer('qty_base_units');
            $table->bigInteger('cost_at_sale')->default(0);
            $table->bigInteger('unit_price_at_sale');
            $table->bigInteger('discount_amount')->default(0);
            $table->bigInteger('line_total');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('transactions')->cascadeOnDelete();
            $table->string('method', 20);
            $table->bigInteger('amount');
            $table->bigInteger('cash_received')->nullable();
            $table->bigInteger('change_amount')->nullable();
            $table->string('reference_no', 100)->nullable();
            $table->string('gateway_provider', 30)->nullable();
            $table->string('gateway_tx_id', 120)->nullable();
            $table->string('status', 15)->default('paid');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('transactions');
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->foreignId('shift_id')->nullable()->constrained('shifts');
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('approved_by')->constrained('users');
            $table->string('type', 15)->default('refund');
            $table->string('refund_method', 20)->default('cash');
            $table->bigInteger('total_amount');
            $table->string('reason', 255);
            $table->boolean('restock_items')->default(true);
            $table->timestamps();
        });

        Schema::create('refund_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refund_id')->constrained('refunds')->cascadeOnDelete();
            $table->foreignId('transaction_item_id')->constrained('transaction_items');
            $table->integer('qty');
            $table->integer('qty_base_units');
            $table->bigInteger('amount');
            $table->timestamps();
        });

        Schema::create('loyalty_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('transaction_id')->nullable()->constrained('transactions');
            $table->string('type', 15);
            $table->integer('points_delta');
            $table->integer('balance_after');
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_transactions');
        Schema::dropIfExists('refund_items');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('transaction_items');
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('shifts');
    }
};
