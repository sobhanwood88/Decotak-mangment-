<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->string('item_type');                     // product | material
            $t->unsignedBigInteger('item_id');
            $t->string('direction');                     // in | out
            $t->decimal('qty', 12, 3);
            $t->decimal('balance_after', 12, 3);
            $t->unsignedBigInteger('unit_cost')->default(0);
            $t->string('reason');
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note')->nullable();
            $t->timestamps();
            $t->index(['item_type', 'item_id']);
        });

        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->string('category');
            $t->string('source')->nullable();            // factory | showroom | website | null = مشترک
            $t->unsignedBigInteger('amount');
            $t->date('spent_on');
            $t->string('description')->nullable();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('ledger_entries', function (Blueprint $t) {
            $t->id();
            $t->string('type');                          // income | expense
            $t->string('source')->nullable();
            $t->unsignedBigInteger('amount');
            $t->date('entry_date');
            $t->string('description')->nullable();
            $t->string('ref_type');
            $t->unsignedBigInteger('ref_id');
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['ref_type', 'ref_id']);
            $t->index(['entry_date', 'source']);
        });

        Schema::create('price_adjustments', function (Blueprint $t) {
            $t->id();
            $t->string('scope');                         // all | category
            $t->foreignId('category_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $t->decimal('percent', 6, 2);
            $t->string('period');                        // monthly | yearly | manual
            $t->string('note')->nullable();
            $t->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('price_adjustment_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('price_adjustment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('old_price');
            $t->unsignedBigInteger('new_price');
        });

        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action');                        // created | updated | deleted | custom
            $t->string('subject_type')->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('summary')->nullable();
            $t->json('old')->nullable();
            $t->json('new')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['subject_type', 'subject_id']);
        });

        Schema::create('sms_logs', function (Blueprint $t) {
            $t->id();
            $t->string('to');
            $t->text('text');
            $t->string('event')->nullable();
            $t->string('status');                        // sent | failed | skipped
            $t->string('detail')->nullable();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['sms_logs', 'activity_logs', 'price_adjustment_items', 'price_adjustments', 'ledger_entries', 'expenses', 'stock_movements'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
