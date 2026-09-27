<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['categories', 'brands'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->foreignId('company_id')->constrained()->restrictOnDelete();
                $table->string('name', 120);
                $table->text('description')->nullable();
                $table->string('status', 20)->default('active');
                if ($name === 'brands') {
                    $table->string('logo')->nullable();
                }
                $table->timestamps();
                $table->unique(['company_id', 'name']);
                $table->unique(['id', 'company_id']);
            });
        }
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->string('slug', 200);
            $table->string('sku_base', 64);
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->foreign(['brand_id', 'company_id'])->references(['id', 'company_id'])->on('brands')->restrictOnDelete();
            $table->foreign(['category_id', 'company_id'])->references(['id', 'company_id'])->on('categories')->restrictOnDelete();
            $table->text('description')->nullable();
            $table->string('season', 80)->nullable();
            $table->string('collection', 120)->nullable();
            $table->string('supplier', 160)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'slug']);
            $table->unique(['company_id', 'sku_base']);
            $table->unique(['id', 'company_id']);
            $table->index(['company_id', 'status', 'created_at']);
        });
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->foreign(['product_id', 'company_id'])->references(['id', 'company_id'])->on('products')->restrictOnDelete();
            $table->string('sku', 64);
            $table->string('barcode', 64)->nullable();
            $table->string('size', 32);
            $table->string('color', 64);
            $table->unsignedBigInteger('purchase_price');
            $table->unsignedBigInteger('selling_price');
            $table->unsignedBigInteger('compare_price')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'sku']);
            $table->unique(['company_id', 'barcode']);
            $table->unique(['product_id', 'size', 'color']);
            $table->unique(['id', 'company_id']);
        });
        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->foreign(['product_id', 'company_id'])->references(['id', 'company_id'])->on('products')->restrictOnDelete();
            $table->string('disk', 64);
            $table->string('path');
            $table->string('thumbnail_path');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('categories');
    }
};
