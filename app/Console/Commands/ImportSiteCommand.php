<?php

namespace App\Console\Commands;

use App\Services\SiteImporter;
use Illuminate\Console\Command;

class ImportSiteCommand extends Command
{
    protected $signature = 'decotak:import-site {--path= : مسیر db.json سایت} {--dry-run : فقط گزارش بده و چیزی ذخیره نکن} {--update : داده‌ی قبلاً واردشده را با سایت هم‌خوان و اشتباهات را اصلاح کن (اقلام سفارش، مرحله، پرداخت، مشخصات محصول)}';

    protected $description = 'محصولات، مشتریان و سفارش‌های سایت را (فقط خواندن) به پنل منتقل می‌کند؛ بدون تکرار و بی‌خطر برای اجرای مجدد';

    public function handle(): int
    {
        $file = SiteImporter::locate($this->option('path'));
        if (! $file) {
            $this->error('فایل db.json سایت پیدا نشد. با --path مسیر را بدهید یا SITE_DB_PATH را در .env بگذارید.');

            return self::FAILURE;
        }
        $db = json_decode((string) file_get_contents($file), true);
        if (! is_array($db)) {
            $this->error('فایل خوانده شد ولی JSON معتبر نیست.');

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        $r = (new SiteImporter($dry, (bool) $this->option('update')))->run($db);
        $this->info(($dry ? '[آزمایشی، چیزی ذخیره نشد] ' : '') . "فایل: {$file}");
        $this->line("دسته‌ها: {$r['categories']} | محصولات: {$r['products']} | سرویس‌ها: {$r['bundles']} | مقاله‌ها: {$r['posts']} | تنظیمات: {$r['settings']} | مواد اولیه: {$r['materials']}");
        $this->line("مشتریان: {$r['customers']} | سفارش‌ها: {$r['orders']} | پرداخت‌ها: {$r['payments']} | اصلاح‌شده: {$r['repaired']} | به‌روزشده: {$r['updated']} | ردشده (قبلاً منتقل شده): {$r['skipped']}");
        foreach ($r['warnings'] as $w) {
            $this->warn($w);
        }

        return self::SUCCESS;
    }
}
