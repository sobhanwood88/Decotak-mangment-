<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** حسابداری دوطرفه: کدینگ حساب‌ها، اسناد (غیرقابل حذف و ویرایش پس از قطعی‌شدن) و چک‌ها */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name');
            $t->string('type');                       // asset | liability | equity | revenue | expense
            $t->foreignId('parent_id')->nullable()->constrained('accounts')->nullOnDelete();
            $t->boolean('is_group')->default(false);  // حساب گروه سند نمی‌پذیرد
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->date('entry_date')->index();
            $t->string('description');
            $t->string('source_type')->nullable();    // payment | expense | cheque | manual | reversal
            $t->unsignedBigInteger('source_id')->nullable();
            $t->foreignId('reverses_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $t->foreignId('reversed_by_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $t->string('reason')->nullable();         // دلیل سند اصلاحی
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['source_type', 'source_id']);
        });

        Schema::create('journal_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $t->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $t->unsignedBigInteger('debit')->default(0);
            $t->unsignedBigInteger('credit')->default(0);
            $t->string('memo')->nullable();
            $t->index('account_id');
        });

        Schema::create('cheques', function (Blueprint $t) {
            $t->id();
            $t->string('direction')->default('received');   // received | issued
            $t->string('number');
            $t->string('bank')->nullable();
            $t->string('party')->nullable();                // صاحب چک یا گیرنده
            $t->unsignedBigInteger('amount');
            $t->date('due_on')->index();
            $t->string('status')->default('pending');       // pending | cleared | bounced
            $t->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $t->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $t->string('note')->nullable();
            $t->timestamp('settled_at')->nullable();
            $t->timestamps();
        });

        $chart = [
            ['1000', 'دارایی‌ها', 'asset', null, true],
            ['1101', 'صندوق', 'asset', '1000', false],
            ['1102', 'بانک', 'asset', '1000', false],
            ['1103', 'چک‌های دریافتنی', 'asset', '1000', false],
            ['1104', 'حساب‌های دریافتنی (مشتریان)', 'asset', '1000', false],
            ['1105', 'موجودی مواد اولیه', 'asset', '1000', false],
            ['1106', 'موجودی کالای ساخته‌شده', 'asset', '1000', false],
            ['2000', 'بدهی‌ها', 'liability', null, true],
            ['2101', 'حساب‌های پرداختنی (تأمین‌کنندگان)', 'liability', '2000', false],
            ['2102', 'چک‌های پرداختنی', 'liability', '2000', false],
            ['2103', 'پیش‌دریافت از مشتریان', 'liability', '2000', false],
            ['3000', 'حقوق صاحبان سهام', 'equity', null, true],
            ['3101', 'سرمایه', 'equity', '3000', false],
            ['3102', 'سود و زیان انباشته', 'equity', '3000', false],
            ['4000', 'درآمدها', 'revenue', null, true],
            ['4101', 'فروش کارخانه', 'revenue', '4000', false],
            ['4102', 'فروش نمایشگاه', 'revenue', '4000', false],
            ['4103', 'فروش سایت', 'revenue', '4000', false],
            ['5000', 'هزینه‌ها', 'expense', null, true],
            ['5101', 'مواد اولیه', 'expense', '5000', false],
            ['5102', 'دستمزد', 'expense', '5000', false],
            ['5103', 'اجاره', 'expense', '5000', false],
            ['5104', 'آب، برق و گاز', 'expense', '5000', false],
            ['5105', 'حمل و نقل', 'expense', '5000', false],
            ['5106', 'تبلیغات', 'expense', '5000', false],
            ['5107', 'تعمیرات و نگهداری', 'expense', '5000', false],
            ['5108', 'سایر هزینه‌ها', 'expense', '5000', false],
        ];
        $ids = [];
        foreach ($chart as [$code, $name, $type, $parent, $group]) {
            $ids[$code] = DB::table('accounts')->insertGetId([
                'code' => $code, 'name' => $name, 'type' => $type, 'parent_id' => $parent ? $ids[$parent] : null,
                'is_group' => $group, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cheques');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
    }
};
