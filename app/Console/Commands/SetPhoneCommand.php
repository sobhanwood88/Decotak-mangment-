<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\SmsService;
use Illuminate\Console\Command;

/**
 * برای حساب‌های قدیمی که با ایمیل ساخته شده‌اند (مثل مدیر کل اولیه): موبایل را ثبت می‌کند تا ورود با موبایل فعال شود.
 * بدون --verified، در اولین ورود کد پیامکی لازم است؛ با --verified موبایل از قبل تأییدشده حساب می‌شود (اگر پیامک هنوز راه نیفتاده).
 */
class SetPhoneCommand extends Command
{
    protected $signature = 'decotak:set-phone {identifier : ایمیل یا موبایل فعلی کاربر} {phone : موبایل جدید} {--verified}';

    protected $description = 'ثبت موبایل برای ورود کارمند';

    public function handle(): int
    {
        $user = User::findForLogin((string) $this->argument('identifier'));
        if (! $user) {
            $this->error('کاربری با این مشخصات پیدا نشد.');

            return self::FAILURE;
        }
        $phone = SmsService::normalize((string) $this->argument('phone'));
        if (! $phone) {
            $this->error('شماره‌ی موبایل معتبر نیست.');

            return self::FAILURE;
        }
        if (User::where('phone', $phone)->whereKeyNot($user->id)->exists()) {
            $this->error('این شماره برای کاربر دیگری ثبت شده است.');

            return self::FAILURE;
        }
        $user->phone = $phone;
        $user->phone_verified_at = $this->option('verified') ? now() : null;
        $user->save();
        $this->info("موبایل {$phone} برای «{$user->name}» ثبت شد" . ($this->option('verified') ? ' (تأییدشده).' : '؛ اولین ورود کد پیامکی می‌خواهد.'));

        return self::SUCCESS;
    }
}
