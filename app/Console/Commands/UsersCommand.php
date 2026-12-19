<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class UsersCommand extends Command
{
    protected $signature = 'decotak:users';

    protected $description = 'فهرست کاربران پنل (بدون رمز) برای عیب‌یابی ورود';

    public function handle(): int
    {
        foreach (User::orderBy('id')->get() as $u) {
            $this->line(implode(' | ', [
                '#' . $u->id, $u->name, 'ایمیل: ' . ($u->email ?: '-'), 'موبایل: ' . ($u->phone ?: '-'),
                'نقش: ' . ($u->role?->value ?? '-'), $u->active ? 'فعال' : 'غیرفعال', $u->phone_verified_at ? 'موبایل تأییدشده' : 'موبایل تأییدنشده',
            ]));
        }

        return self::SUCCESS;
    }
}
