<?php

namespace App\Console\Commands;

use App\Services\SiteImporter;
use Illuminate\Console\Command;

/** همگام‌سازی سریع سایت ← پنل (هر دقیقه با زمان‌بند): سفارش‌های تازه‌ی مشتری با اعلان، تغییر مرحله و پرداخت، مشخصات محصول. */
class SyncSiteCommand extends Command
{
    protected $signature = 'decotak:sync-site {--path=}';

    protected $description = 'سفارش‌ها و اطلاعات تازه‌ی سایت را بلافاصله وارد پنل می‌کند (فقط خواندن از سایت)';

    public function handle(): int
    {
        $file = SiteImporter::locate($this->option('path'));
        $db = $file ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($db)) {
            $this->error('db.json سایت خوانده نشد.');

            return self::FAILURE;
        }
        $r = (new SiteImporter(false, true, true))->run($db);
        $this->info("سفارش تازه: {$r['orders']} | اصلاح/همگام: {$r['repaired']} | محصول تازه: {$r['products']} | به‌روز: {$r['updated']}");

        return self::SUCCESS;
    }
}
