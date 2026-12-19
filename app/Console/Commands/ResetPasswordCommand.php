<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\SmsService;
use Illuminate\Console\Command;

/** بازیابی دسترسی: رمز را عوض می‌کند، حساب را فعال می‌کند و (اختیاری) موبایل تأییدشده ثبت می‌کند. */
class ResetPasswordCommand extends Command
{
    protected $signature = 'decotak:reset-password {identifier : ایمیل یا موبایل} {password : رمز جدید (حداقل ۱۰ نویسه)} {--phone= : موبایل (تأییدشده ثبت می‌شود)}';

    protected $description = 'تعیین رمز جدید و فعال‌سازی حساب';

    public function handle(): int
    {
        $user = User::findForLogin((string) $this->argument('identifier'));
        if (! $user) {
            $this->error('کاربری با این ایمیل یا موبایل پیدا نشد. با decotak:users فهرست را ببینید.');

            return self::FAILURE;
        }
        if (mb_strlen((string) $this->argument('password')) < 10) {
            $this->error('رمز باید حداقل ۱۰ نویسه باشد.');

            return self::FAILURE;
        }
        $user->password = (string) $this->argument('password');
        $user->active = true;
        if ($this->option('phone')) {
            $phone = SmsService::normalize((string) $this->option('phone'));
            if (! $phone || User::where('phone', $phone)->whereKeyNot($user->id)->exists()) {
                $this->error('موبایل نامعتبر است یا برای کاربر دیگری ثبت شده.');

                return self::FAILURE;
            }
            $user->phone = $phone;
            $user->phone_verified_at = now();
        }
        $user->save();
        $this->info("رمز «{$user->name}» عوض شد؛ حساب فعال است" . ($this->option('phone') ? "؛ موبایل {$user->phone} تأییدشده ثبت شد." : '.'));

        return self::SUCCESS;
    }
}
