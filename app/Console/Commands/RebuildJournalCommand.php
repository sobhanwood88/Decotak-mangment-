<?php

namespace App\Console\Commands;

use App\Services\JournalService;
use Illuminate\Console\Command;

class RebuildJournalCommand extends Command
{
    protected $signature = 'decotak:rebuild-journal';

    protected $description = 'برای پرداخت‌های دریافت‌شده و هزینه‌های بدون سند، سند حسابداری می‌سازد (اجرای دوباره بی‌خطر؛ سند تکراری نمی‌سازد)';

    public function handle(): int
    {
        $n = JournalService::backfill();
        $this->info("سند ساخته شد: پرداخت‌ها {$n['payments']} | هزینه‌ها {$n['expenses']}");

        return self::SUCCESS;
    }
}
