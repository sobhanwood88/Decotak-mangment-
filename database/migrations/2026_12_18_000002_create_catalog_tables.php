<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $t->string('kind')->default('product'); // product | bundle (سرویس کامل)
            $t->string('name');
            $t->string('sku')->nullable()->unique();
            $t->unsignedBigInteger('price')->default(0);   // تومان
            $t->unsignedBigInteger('cost')->default(0);    // بهای تمام‌شده؛ محرمانه
            $t->decimal('stock', 12, 2)->default(0);       // فقط با StockService تغییر می‌کند
            $t->decimal('min_stock', 12, 2)->default(0);
            $t->json('components')->nullable();            // اجزای سرویس کامل
            $t->text('description')->nullable();
            $t->string('image')->nullable();
            $t->boolean('active')->default(true);
            $t->boolean('show_on_site')->default(true);
            $t->string('website_ref')->nullable()->unique();
            $t->unsignedInteger('lock_version')->default(1);
            $t->timestamps();
        });

        Schema::create('materials', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('unit')->default('عدد');
            $t->decimal('stock', 12, 3)->default(0);
            $t->decimal('min_stock', 12, 3)->default(0);
            $t->unsignedBigInteger('cost')->default(0); // قیمت هر واحد
            $t->unsignedInteger('lock_version')->default(1);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('materials');
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
    }
};
