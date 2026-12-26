<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlets', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 120);
            $table->text('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('registers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->string('code', 30);
            $table->string('name', 100);
            $table->string('device_id', 120)->nullable();
            $table->boolean('is_online')->default(false);
            $table->timestamp('last_synced_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['outlet_id', 'code']);
        });

        Schema::create('outlet_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->unique()->constrained('outlets');
            $table->boolean('tax_enabled')->default(false);
            $table->string('tax_name', 50)->default('PPN');
            $table->decimal('tax_rate', 5, 2)->default(11.00);
            $table->string('tax_mode', 15)->default('off');
            $table->json('payment_methods');
            $table->json('operating_hours')->nullable();
            $table->json('receipt_template')->nullable();
            $table->integer('low_stock_threshold')->default(5);
            $table->boolean('require_opening_cash')->default(true);
            $table->decimal('max_cashier_discount_pct', 5, 2)->default(5.00);
            $table->bigInteger('cash_diff_tolerance')->default(0);
            $table->timestamps();
        });

        Schema::create('outlet_blackout_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->date('date');
            $table->string('reason', 200)->nullable();
            $table->timestamps();

            $table->unique(['outlet_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outlet_blackout_dates');
        Schema::dropIfExists('outlet_settings');
        Schema::dropIfExists('registers');
        Schema::dropIfExists('outlets');
    }
};
