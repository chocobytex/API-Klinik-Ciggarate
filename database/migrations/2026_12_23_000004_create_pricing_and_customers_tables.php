<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_books', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('outlet_id')->nullable()->constrained('outlets');
            $table->string('customer_group', 30)->nullable();
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('price_book_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_book_id')->constrained('price_books')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->bigInteger('special_price');
            $table->integer('min_qty')->default(1);
            $table->timestamps();

            $table->unique(['price_book_id', 'product_variant_id', 'min_qty'], 'pbi_book_variant_min_qty_unique');
        });

        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('type', 15);
            $table->decimal('value', 15, 2);
            $table->bigInteger('max_discount')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('rule_type', 25);
            $table->json('rules');
            $table->string('reward_type', 15);
            $table->decimal('reward_value', 15, 2);
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->index();
            $table->string('phone', 30)->unique()->nullable();
            $table->string('customer_group', 30)->default('regular');
            $table->integer('points_balance')->default(0);
            $table->bigInteger('total_spent')->default(0);
            $table->integer('visit_count')->default(0);
            $table->text('note')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
        Schema::dropIfExists('promotions');
        Schema::dropIfExists('discounts');
        Schema::dropIfExists('price_book_items');
        Schema::dropIfExists('price_books');
    }
};
