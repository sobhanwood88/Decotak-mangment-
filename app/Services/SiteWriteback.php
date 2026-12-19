<?php

namespace App\Services;

use App\Models\Order;
use App\Support\Jalali;
use Throwable;

/**
 * پنل ← سایت: فقط مرحله‌ی سفارش‌هایی که از سایت آمده‌اند (st) و یک خط تاریخچه (h) در db.json نوشته می‌شود، تا مشتری روی سایت
 * وضعیت درست را ببیند. با همان قفل (lock.dat) و نوشتن اتمیک خودِ سایت کار می‌کند و پیش از اولین نوشتن هر روز نسخه‌ی پشتیبان می‌گیرد.
 * فقط وقتی SITE_WRITEBACK=true باشد. هیچ خطایی جلوی کار پنل را نمی‌گیرد.
 */
class SiteWriteback
{
    public static function orderStatus(Order $o): void
    {
        if (! config('decotak.site_writeback') || ! str_starts_with((string) $o->website_ref, 'o:')) {
            return;
        }
        try {
            self::write(substr((string) $o->website_ref, 2), $o->status->value, $o->status->getLabel());
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function write(string $siteId, int $status, string $label): bool
    {
        $file = SiteImporter::locate(null);
        if (! $file || ! is_writable($file)) {
            return false;
        }
        $lock = @fopen(dirname($file) . '/lock.dat', 'c');
        if ($lock) {
            flock($lock, LOCK_EX);
        }
        try {
            $db = json_decode((string) file_get_contents($file), true);
            if (! is_array($db) || ! is_array($db['OR'] ?? null)) {
                return false;
            }
            $bak = $file . '.panel-backup-' . date('Ymd');
            is_file($bak) || @copy($file, $bak);
            $changed = false;
            foreach ($db['OR'] as &$row) {
                if (is_array($row) && (string) ($row['id'] ?? '') === $siteId && (int) ($row['st'] ?? -1) !== $status) {
                    $row['st'] = $status;
                    $row['h'] = array_values(array_merge((array) ($row['h'] ?? []), [$label . ' · ' . Jalali::digits(Jalali::dateTime(now())) . ' (پنل مدیریت)']));
                    $changed = true;
                }
            }
            unset($row);
            if (! $changed) {
                return true;
            }
            $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (file_put_contents($tmp, json_encode($db, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false || ! rename($tmp, $file)) {
                @unlink($tmp);

                return false;
            }
            @chmod($file, 0640);

            return true;
        } finally {
            if ($lock) {
                flock($lock, LOCK_UN);
            }
        }
    }
}
