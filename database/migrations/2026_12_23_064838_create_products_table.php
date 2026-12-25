<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->string('unit', 20)->default('pcs');
            $table->unsignedBigInteger('price')->default(0);
            $table->unsignedBigInteger('buying_price')->nullable();
            $table->integer('stock')->default(0);
            $table->string('type')->nullable()->index();
            $table->string('vendor')->nullable()->index();
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('track_inventory')->default(true)->index();
            $table->decimal('alert_at', 12, 2)->nullable();
            $table->text('collections')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
