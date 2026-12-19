<?php

namespace App\Services;

use App\Models\Order;
use App\Models\SmsLog;
use App\Support\Jalali;
use Illuminate\Support\Facades\Http;
use Throwable;

/** ارسال پیامک با sms.ir؛ همان قرارداد سایت (verify با قالب، یا bulk با متن آزاد). هر تلاش در sms_logs ثبت می‌شود. */
class SmsService
{
    public static function normalize(?string $phone): ?string
    {
        $p = preg_replace('/\D+/', '', Jalali::latin((string) $phone));
        if (str_starts_with($p, '98') && strlen($p) === 12) {
            $p = '0' . substr($p, 2);
        }
        if (strlen($p) === 10 && str_starts_with($p, '9')) {
            $p = '0' . $p;
        }

        return preg_match('/^09\d{9}$/', $p) ? $p : null;
    }

    public static function send(?string $to, string $text, ?string $event = null, ?Order $order = null, ?array $vals = null, ?string $logText = null): SmsLog
    {
        $phone = self::normalize($to);
        $log = ['to' => $to ?: '', 'text' => $logText ?? $text, 'event' => $event, 'order_id' => $order?->id, 'user_id' => auth()->id()];

        if (! $phone) {
            return SmsLog::create($log + ['status' => 'skipped', 'detail' => 'شماره نامعتبر']);
        }
        $key = config('decotak.sms.key');
        if (! $key) {
            return SmsLog::create($log + ['to' => $phone, 'status' => 'skipped', 'detail' => 'سرویس پیامک تنظیم نشده']);
        }

        try {
            $tpl = $event ? (config("decotak.sms.templates.$event") ?? null) : null;
            if ($tpl && ! empty($tpl['id'])) {
                $vals ??= self::values($order);
                $params = collect($tpl['params'])->map(fn ($n) => ['name' => $n, 'value' => $vals[$n] ?? ''])->all();
                $res = Http::withHeaders(['x-api-key' => $key])->timeout(10)->acceptJson()
                    ->post('https://api.sms.ir/v1/send/verify', ['mobile' => $phone, 'templateId' => (int) $tpl['id'], 'parameters' => $params]);
            } else {
                $line = config('decotak.sms.line');
                if (! $line) {
                    return SmsLog::create($log + ['to' => $phone, 'status' => 'skipped', 'detail' => 'شماره خط تنظیم نشده']);
                }
                $res = Http::withHeaders(['x-api-key' => $key])->timeout(10)->acceptJson()
                    ->post('https://api.sms.ir/v1/send/bulk', ['lineNumber' => (int) $line, 'messageText' => mb_substr($text, 0, 500), 'mobiles' => [$phone]]);
            }
            $ok = $res->successful() && (int) $res->json('status', 1) === 1;

            return SmsLog::create($log + ['to' => $phone, 'status' => $ok ? 'sent' : 'failed', 'detail' => $ok ? null : mb_substr((string) ($res->json('message') ?? $res->status()), 0, 200)]);
        } catch (Throwable $e) {
            return SmsLog::create($log + ['to' => $phone, 'status' => 'failed', 'detail' => mb_substr($e->getMessage(), 0, 200)]);
        }
    }

    /** پیامک رویداد به مشتری همان سفارش؛ متن از config و جایگزینی #NAME# #CODE# #DATE# */
    public static function toCustomer(Order $order, string $event): ?SmsLog
    {
        $tpl = config("decotak.sms.events.$event");
        if (! $tpl || ! $order->customer?->phone) {
            return null;
        }
        $v = self::values($order);
        $text = str_replace(['#NAME#', '#CODE#', '#DATE#'], [$v['NAME'], $v['CODE'], $v['DATE']], $tpl);

        return self::send($order->customer->phone, $text, $event, $order);
    }

    /** کد ورود کارکنان؛ قالب تأییدشده‌ی sms.ir (SMSIR_TPL_STAFF_LOGIN) یا همان متن با خط ارسال. متن کد در لاگ ثبت نمی‌شود. */
    public static function toStaff(\App\Models\User $u, string $code): SmsLog
    {
        $text = str_replace(['#NAME#', '#CODE#'], [$u->name, $code], (string) config('decotak.sms.events.staff_login'));

        return self::send($u->phone, $text, 'staff_login', null, ['NAME' => $u->name, 'CODE' => $code], 'کد ورود کارمند (محرمانه)');
    }

    public static function toAdmin(string $event, string $code, ?Order $order = null): ?SmsLog
    {
        $tpl = config("decotak.sms.events.$event");
        // چند شماره با ویرگول، خط تیره‌ی زیر، فاصله یا | جدا می‌شود
        $phones = collect(preg_split('/[,_;|\s]+/', (string) config('decotak.admin_phone')))
            ->map(fn ($p) => self::normalize($p))->filter()->unique()->values();
        if ($phones->isEmpty() || ! $tpl) {
            return null;
        }
        $log = null;
        foreach ($phones as $phone) {
            $log = self::send($phone, str_replace('#CODE#', $code, $tpl), $event, $order);
        }

        return $log;
    }

    private static function values(?Order $order): array
    {
        return [
            'NAME' => $order?->customer?->name ?: 'مشتری',
            'CODE' => $order?->number ?? '',
            'DATE' => $order?->due_on ? Jalali::date($order->due_on) : 'به‌زودی اعلام می‌شود',
        ];
    }
}
