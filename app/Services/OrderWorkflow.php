<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Exceptions\StaleRecordException;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * چرخه‌ی ۸ مرحله‌ای سفارش. همه‌ی قواعد دسترسی اینجا روی سرور اعمال می‌شود (نه فقط مخفی کردن دکمه).
 *  - مدیر فروش: فقط تأیید سفارش خودش (ثبت ← تأیید)
 *  - مدیر تولید: مراحل تأیید تا انبار برای سفارش‌های سپرده‌شده به خودش
 *  - مدیر کل و مدیریت حسابداری: همه‌ی مراحل
 *  - مسئول کنترل کیفیت (مرحله ۳)، انباردار (مراحل ۴ و ۵)، مسئول ارسال (مراحل ۵ و ۶): فقط بازه‌ی خودشان
 * عبور از کنترل کیفیت فقط با «تأیید کیفی» ممکن است و بسته‌بندی بدون آن شروع نمی‌شود.
 */
class OrderWorkflow
{
    /** آخرین مرحله‌ای که هر نقش می‌تواند سفارش را به آن برساند */
    private static function ceiling(User $u): int
    {
        return match ($u->role) {
            Role::Admin, Role::Factory => OrderStatus::Delivered->value,
            Role::Production => OrderStatus::Warehouse->value,
            Role::Sales => OrderStatus::Confirmed->value,
            Role::Qc => OrderStatus::Packaging->value,
            Role::Warehouse => OrderStatus::Warehouse->value,
            Role::Shipping => OrderStatus::Delivered->value,
            default => -1,
        };
    }

    public static function canTouch(Order $o, User $u): bool
    {
        return match ($u->role) {
            Role::Admin, Role::Factory => true,
            Role::Sales => $o->sales_user_id === $u->id,
            Role::Production => $o->production_user_id === $u->id,  // سفارش بدون مسئول را ابتدا «برمی‌دارد» (claim)
            Role::Qc, Role::Warehouse, Role::Shipping => $o->status->value >= $u->role->stageWindow()[0] && $o->status->value <= $u->role->stageWindow()[1],
            default => false,
        };
    }

    /** آیا این کاربر می‌تواند این سفارش را یک مرحله جلو ببرد؟ */
    /**
     * مرحله‌هایی که هر نقش می‌تواند از آن‌ها سفارش را یک گام جلو ببرد؛ عین مجوزهای پنل قدیمی سایت:
     * مدیر کل همه، مدیر فروش فقط «تأیید» (۰) و «تحویل» (۶)، مدیر تولید ۱ تا ۵ (گذر از کنترل کیفیت با «تأیید کیفی»).
     *
     * @return list<int>
     */
    public static function fromSteps(User $u): array
    {
        return match ($u->role) {
            Role::Admin, Role::Factory => [0, 1, 2, 3, 4, 5, 6],
            Role::Sales => [0, 6],
            Role::Production => [1, 2, 3, 4, 5],
            Role::Warehouse => [4],
            Role::Shipping => [5, 6],
            default => [],
        };
    }

    public static function canAdvance(Order $o, User $u): bool
    {
        $next = $o->status->next();

        return $next !== null && self::canTouch($o, $u) && in_array($o->status->value, self::fromSteps($u), true);
    }

    public static function advance(Order $order, User $user, ?OrderStatus $expected = null): Order
    {
        return self::transition($order, $user, $expected, function (Order $o) use ($user) {
            if ($o->status === OrderStatus::QualityControl) {
                throw new DomainException('عبور از کنترل کیفیت فقط با «تأیید کیفی» ممکن است.');
            }
            $next = $o->status->next();
            if (! $next || ! self::canAdvance($o, $user)) {
                throw new DomainException('شما اجازه‌ی انتقال این سفارش به مرحله‌ی بعد را ندارید.');
            }

            return $next;
        });
    }

    public static function approveQuality(Order $order, User $user, ?OrderStatus $expected = null): Order
    {
        return self::transition($order, $user, $expected, function (Order $o) use ($user) {
            if ($o->status !== OrderStatus::QualityControl) {
                throw new DomainException('این سفارش در مرحله‌ی کنترل کیفیت نیست.');
            }
            if (! self::canTouch($o, $user) || ! in_array($user->role, [Role::Admin, Role::Factory, Role::Production, Role::Qc], true)) {
                throw new DomainException('شما اجازه‌ی تأیید کیفی ندارید.');
            }
            $o->qc_approved_at = now();
            $o->qc_by = $user->id;

            return OrderStatus::Packaging;
        });
    }

    public static function rejectQuality(Order $order, User $user, string $reason, ?OrderStatus $expected = null): Order
    {
        if (trim($reason) === '') {
            throw new DomainException('دلیل رد کنترل کیفیت را بنویسید.');
        }
        $order = self::transition($order, $user, $expected, function (Order $o) use ($user) {
            if ($o->status !== OrderStatus::QualityControl) {
                throw new DomainException('این سفارش در مرحله‌ی کنترل کیفیت نیست.');
            }
            if (! self::canTouch($o, $user) || ! in_array($user->role, [Role::Admin, Role::Factory, Role::Production, Role::Qc], true)) {
                throw new DomainException('شما اجازه‌ی رد کنترل کیفیت را ندارید.');
            }
            $o->qc_approved_at = null;
            $o->qc_by = null;

            return OrderStatus::Production; // بازکاری
        }, 'رد کنترل کیفیت: ' . $reason);
        SmsService::toAdmin('qc_rejected', $order->number, $order);

        return $order;
    }

    /**
     * مثل سایت: با ورود به انبار، موجودی هر محصول سفارش کم می‌شود (هیچ‌وقت منفی نمی‌شود) و فقط یک‌بار انجام می‌شود.
     */
    private static function deductStock(Order $o): void
    {
        if ($o->stock_deducted_at) {
            return;
        }
        foreach ($o->items()->whereNotNull('product_id')->get() as $item) {
            $product = \App\Models\Product::find($item->product_id);
            if (! $product || $product->kind === 'bundle') {
                continue;
            }
            $qty = min((float) $product->stock, (float) $item->qty);
            if ($qty > 0) {
                StockService::move($product, 'out', $qty, 'sale', $o, 'کسر خودکار با ورود سفارش به انبار');
            }
        }
        $o->forceFill(['stock_deducted_at' => now()])->saveQuietly();
    }

    /** انتقال امن: تراکنش + قفل ردیف + جلوگیری از ثبت دوباره (اگر مرحله در این فاصله عوض شده باشد) */
    private static function transition(Order $order, User $user, ?OrderStatus $expected, callable $decide, ?string $summary = null): Order
    {
        $final = DB::transaction(function () use ($order, $user, $expected, $decide, $summary) {
            $o = Order::query()->lockForUpdate()->with('customer')->findOrFail($order->id);
            if ($expected && $o->status !== $expected) {
                throw new StaleRecordException('وضعیت این سفارش هم‌زمان توسط همکار دیگری تغییر کرد. صفحه را تازه کنید.');
            }
            $from = $o->status;
            $to = $decide($o);
            $o->status = $to;
            $o->statusNote = $summary;
            $o->lock_version = $o->lock_version + 1;
            $o->save();
            if ($to === OrderStatus::Warehouse) {
                self::deductStock($o);
            }
            ActivityLog::record('custom', $o, ['status' => $from->value], ['status' => $to->value], $summary ?? ($from->getLabel() . ' ← ' . $to->getLabel()));
            if ($to === OrderStatus::Delivered && $o->customer) {
                $o->customer->increment('lifetime_spent', $o->total);
            }

            return $o;
        });

        match ($final->status) {
            OrderStatus::Confirmed => SmsService::toCustomer($final, 'order_confirmed'),
            OrderStatus::Packaging => SmsService::toCustomer($final, 'wh'),
            OrderStatus::Shipping => SmsService::toCustomer($final, 'ready'),
            OrderStatus::Delivered => SmsService::toCustomer($final, 'thanks'),
            default => null,
        };
        $order->refresh();

        return $final;
    }
}
