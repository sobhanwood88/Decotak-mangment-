<?php

namespace App\Services;

use App\Models\User;
use App\Support\Jalali;
use Illuminate\Support\Facades\Cache;

/**
 * کد یک‌بارمصرف ورود کارکنان: انقضا، محدودیت تلاش، فاصله‌ی ارسال مجدد و سقف ارسال ساعتی.
 * فقط هش کد در کش نگه داشته می‌شود و متن کد در لاگ پیامک ثبت نمی‌شود.
 */
class OtpService
{
    public const TTL = 300;            // ثانیه
    public const MAX_ATTEMPTS = 5;
    public const RESEND_GAP = 60;      // ثانیه
    public const MAX_SENDS_PER_HOUR = 5;

    private static function hash(User $u, string $code): string
    {
        return hash_hmac('sha256', $u->id . ':' . $code, (string) config('app.key'));
    }

    /** @return string|null پیام خطا؛ null یعنی ارسال شد */
    public static function send(User $u): ?string
    {
        if (! SmsService::normalize($u->phone)) {
            return 'شماره‌ی موبایل این حساب معتبر نیست؛ با مدیر کل تماس بگیرید.';
        }
        if (Cache::has("otp-gap:{$u->id}")) {
            return 'کد را همین چند لحظه‌ی پیش فرستادیم؛ یک دقیقه صبر کنید.';
        }
        $sends = (int) Cache::get("otp-sends:{$u->id}", 0);
        if ($sends >= self::MAX_SENDS_PER_HOUR) {
            return 'تعداد درخواست کد بیش از حد مجاز است؛ یک ساعت دیگر دوباره امتحان کنید.';
        }

        $code = (string) random_int(100000, 999999);
        Cache::put("otp:{$u->id}", ['h' => self::hash($u, $code), 'a' => 0], self::TTL);
        Cache::put("otp-gap:{$u->id}", 1, self::RESEND_GAP);
        Cache::put("otp-sends:{$u->id}", $sends + 1, 3600);

        $log = SmsService::toStaff($u, $code);
        if ($log->status !== 'sent') {
            Cache::forget("otp:{$u->id}");
            Cache::forget("otp-gap:{$u->id}");

            return 'ارسال پیامک انجام نشد' . ($log->detail ? ': ' . $log->detail : '') . '. با مدیر کل تماس بگیرید.';
        }

        return null;
    }

    public static function verify(User $u, string $code): bool
    {
        $code = trim(Jalali::latin($code));
        $rec = Cache::get("otp:{$u->id}");
        if (! is_array($rec) || $code === '') {
            return false;
        }
        if ($rec['a'] >= self::MAX_ATTEMPTS) {
            Cache::forget("otp:{$u->id}");

            return false;
        }
        $rec['a']++;
        if (! hash_equals($rec['h'], self::hash($u, $code))) {
            Cache::put("otp:{$u->id}", $rec, self::TTL);

            return false;
        }
        Cache::forget("otp:{$u->id}");

        return true;
    }
}
