<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Services\SmsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * نصب اولیه روی هاست بدون SSH (از «Cron Jobs» در cPanel یک‌بار اجرا می‌شود):
 * جدول‌ها را می‌سازد و اگر هنوز مدیر کلی نیست، اولین مدیر کل را می‌سازد. چند بار اجرا شود بی‌خطر است.
 */
class InstallCommand extends Command
{
    protected $signature = 'decotak:install {--name=مدیر کل} {--email=} {--password=} {--phone=}';

    protected $description = 'ساخت جدول‌ها و اولین حساب مدیر کل';

    public function handle(): int
    {
        if (blank(config('app.key'))) {
            Artisan::call('key:generate', ['--force' => true]); // کلید برنامه در .env ساخته می‌شود
            $this->info('کلید برنامه ساخته شد.');
        }
        Artisan::call('migrate', ['--force' => true]);
        $this->line(trim(Artisan::output()));

        if (User::where('role', Role::Admin->value)->exists()) {
            $this->info('مدیر کل از قبل وجود دارد؛ حسابی ساخته نشد.');

            return self::SUCCESS;
        }

        $email = (string) $this->option('email');
        $password = (string) $this->option('password');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($password) < 10) {
            $this->error('برای ساخت مدیر کل، --email معتبر و --password حداقل ۱۰ نویسه لازم است.');

            return self::FAILURE;
        }

        $phone = SmsService::normalize((string) $this->option('phone'));
        User::create(['name' => (string) $this->option('name'), 'email' => $email, 'password' => $password, 'role' => Role::Admin, 'active' => true, 'phone' => $phone]);
        $this->info("مدیر کل ساخته شد: $email");

        return self::SUCCESS;
    }
}
