<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_status_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->tinyInteger('from_status')->nullable();
            $t->tinyInteger('to_status')->nullable();      // خالی = رویداد توضیحی (مثل تاریخچه‌ی سایت)
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note', 500)->nullable();
            $t->timestamp('created_at')->nullable()->index();
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->timestamp('stock_deducted_at')->nullable();
        });
        // سفارش‌های موجود: یک ردیف «ثبت» با زمان ثبت خودشان
        foreach (DB::table('orders')->get(['id', 'status', 'created_at']) as $o) {
            DB::table('order_status_logs')->insert(['order_id' => $o->id, 'from_status' => null, 'to_status' => 0, 'note' => 'ثبت سفارش', 'created_at' => $o->created_at]);
        }
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('stock_deducted_at'));
        Schema::dropIfExists('order_status_logs');
    }
};
