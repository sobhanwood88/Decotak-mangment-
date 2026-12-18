<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ورود کارکنان با موبایل: موبایل یکتا، ایمیل اختیاری، و زمان تأیید موبایل با پیامک (OTP اولین ورود) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('email')->nullable()->change();
            $t->timestamp('phone_verified_at')->nullable()->after('phone');
            $t->unique('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique(['phone']);
            $t->dropColumn('phone_verified_at');
        });
    }
};
