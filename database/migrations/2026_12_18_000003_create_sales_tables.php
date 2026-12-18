<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('phone')->nullable()->unique();
            $t->string('email')->nullable();
            $t->text('address')->nullable();
            $t->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('points')->default(0);
            $t->unsignedBigInteger('lifetime_spent')->default(0);
            $t->date('follow_up_on')->nullable();
            $t->string('follow_up_note')->nullable();
            $t->text('note')->nullable();
            $t->string('website_ref')->nullable()->unique();
            $t->timestamps();
        });

        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();             // شماره فاکتور (دستی یا خودکار)
            $t->string('source');                        // factory | showroom | website
            $t->foreignId('customer_id')->constrained()->restrictOnDelete();
            $t->foreignId('sales_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('production_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedTinyInteger('status')->default(0);
            $t->string('priority')->default('normal');
            $t->boolean('flagged')->default(false);
            $t->date('due_on')->nullable();
            $t->unsignedBigInteger('subtotal')->default(0);
            $t->unsignedBigInteger('discount')->default(0);
            $t->unsignedBigInteger('shipping')->default(0);
            $t->unsignedBigInteger('total')->default(0);
            $t->string('pay_method')->default('cash');
            $t->text('note')->nullable();
            $t->text('delivery_address')->nullable();
            $t->string('tracking_code')->nullable();
            $t->timestamp('qc_approved_at')->nullable();
            $t->foreignId('qc_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('website_ref')->nullable()->unique();
            $t->unsignedInteger('lock_version')->default(1);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'priority']);
            $t->index('source');
        });

        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->unsignedInteger('qty')->default(1);
            $t->unsignedBigInteger('unit_price')->default(0);
            $t->unsignedBigInteger('unit_cost')->default(0);
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('method');                        // cash | cheque | installment
            $t->unsignedBigInteger('amount');
            $t->date('due_on')->nullable();
            $t->date('paid_on')->nullable();
            $t->string('status')->default('pending');
            $t->string('cheque_no')->nullable();
            $t->string('bank')->nullable();
            $t->string('note')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('customers');
    }
};
