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
            $table->string('nama');
            $table->string('sku', 50)->unique();
            $table->string('gambar')->nullable();
            $table->unsignedInteger('stok')->default(0);
            $table->string('satuan', 20)->default('pcs');
            $table->unsignedBigInteger('harga');
            $table->string('tipe')->nullable()->index();
            $table->string('vendor')->nullable()->index();
            $table->string('tags')->nullable();
            $table->boolean('aktif')->default(true)->index();
            $table->timestamps(); // Tanggal Dibuat & Tanggal Diperbarui
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
