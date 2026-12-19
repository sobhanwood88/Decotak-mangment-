<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// هر دقیقه: سفارش‌های سایت وارد پنل می‌شوند (Cron هاست: * * * * * php artisan schedule:run)
Schedule::command('decotak:sync-site')->everyMinute()->withoutOverlapping(5)->runInBackground();
