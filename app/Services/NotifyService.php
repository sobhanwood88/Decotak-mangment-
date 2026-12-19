<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\ProductionQueueResource;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Support\Jalali;
use App\Support\Toman;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * اعلان‌های درون‌پنل (مرکز اعلان: خوانده‌نشده، تاریخچه، شمارنده).
 * اعلان هیچ‌وقت جلوی ثبت سفارش یا پرداخت را نمی‌گیرد و ثبت سفارش به تأیید کسی وابسته نیست.
 * اعلان تکراری برای هر (رویداد، سفارش، کاربر) در بازه‌ی کوتاه فرستاده نمی‌شود.
 * مبلغ و سود فقط به نقش‌هایی می‌رسد که مالی می‌بینند.
 */
class NotifyService
{
    /** وقتی true باشد (مثلاً هنگام انتقال داده‌ی سایت) اعلان نمی‌رود */
    public static bool $silent = false;

    public static function silently(callable $fn): mixed
    {
        $prev = self::$silent;
        self::$silent = true;
        try {
            return $fn();
        } finally {
            self::$silent = $prev;
        }
    }

    /** @param list<Role> $roles */
    private static function recipients(array $roles, ?User $except = null)
    {
        return User::query()->where('active', true)->whereIn('role', array_map(fn (Role $r) => $r->value, $roles))
            ->when($except, fn ($q) => $q->whereKeyNot($except->getKey()))->get();
    }

    private static function orderUrl(User $u, Order $o): ?string
    {
        try {
            return in_array($u->role, [Role::Admin, Role::Factory], true)
                ? OrderResource::getUrl('edit', ['record' => $o])
                : ProductionQueueResource::getUrl('index');
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  list<Role>  $roles
     * @param  string  $dedupe  بخشی از کلید جلوگیری از تکرار
     */
    private static function toOrderAudience(Order $o, array $roles, string $event, string $title, string $body, string $dedupe = '', int $ttl = 60, bool $money = false): void
    {
        if (self::$silent) {
            return;
        }
        try {
            $actor = auth()->user();
            foreach (self::recipients($roles, $actor instanceof User ? $actor : null) as $u) {
                if (! Cache::add("notif:$event:{$o->id}:{$u->id}:$dedupe", 1, $ttl)) {
                    continue;
                }
                $text = $body . ($money && $u->role->seesMoney() ? ' | مبلغ: ' . Toman::fmt($o->total) : '');
                $n = Notification::make()->title($title)->body($text . ($actor instanceof User ? " | توسط: {$actor->name}" : ''))->icon('heroicon-o-bell');
                ($url = self::orderUrl($u, $o)) && $n->actions([\Filament\Actions\Action::make('open')->label('مشاهده')->url($url)->markAsRead()]);
                $n->sendToDatabase($u);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private static function summary(Order $o): string
    {
        $o->loadMissing('customer', 'items');
        $items = $o->items->take(3)->map(fn ($i) => $i->name . ' ×' . (float) $i->qty)->implode('، ');
        $more = $o->items->count() > 3 ? ' و ' . ($o->items->count() - 3) . ' قلم دیگر' : '';

        return "{$o->number} | مشتری: " . ($o->customer?->name ?? '—') . ' | نوع: ' . ($o->source?->getLabel() ?? '—')
            . ' | ' . Jalali::dateTime(now()) . ($items ? " | $items$more" : '');
    }

    public static function orderCreated(Order $o): void
    {
        // آیتم‌ها معمولاً بعد از ساخت سفارش ثبت می‌شوند؛ خلاصه با اولین دسترسی خوانده می‌شود
        self::toOrderAudience($o, [Role::Admin, Role::Factory, Role::Production], 'created', 'سفارش جدید ثبت شد', self::summary($o), '', 86400, true);
    }

    public static function orderStatusChanged(Order $o): void
    {
        $label = $o->status->getLabel();
        $audience = [Role::Admin, Role::Factory, Role::Production];
        // نقش مرحله‌ی بعد هم باخبر می‌شود
        $audience = match ($o->status) {
            OrderStatus::QualityControl => [...$audience, Role::Qc],
            OrderStatus::Packaging, OrderStatus::Warehouse => [...$audience, Role::Warehouse],
            OrderStatus::Shipping => [...$audience, Role::Shipping],
            default => $audience,
        };
        if ($o->status === OrderStatus::Warehouse) {
            $audience[] = Role::Shipping;   // آماده‌ی ارسال
        }
        self::toOrderAudience($o, array_values(array_unique($audience, SORT_REGULAR)), 'status', "سفارش {$o->number}: $label", self::summary($o), (string) $o->status->value);
    }

    public static function orderAmountChanged(Order $o): void
    {
        self::toOrderAudience($o, [Role::Admin, Role::Factory], 'amount', "مبلغ یا تخفیف سفارش {$o->number} تغییر کرد", self::summary($o), $o->total . '-' . $o->discount, 60, true);
    }

    public static function paymentRecorded(Payment $p): void
    {
        $o = $p->order;
        if (! $o) {
            return;
        }
        self::toOrderAudience($o, [Role::Admin, Role::Factory], 'payment', "پرداخت جدید برای سفارش {$o->number}", self::summary($o) . ' | پرداخت: ' . Toman::fmt($p->amount), (string) $p->id, 86400);
    }

    public static function expenseRecorded(Expense $e): void
    {
        if (self::$silent) {
            return;
        }
        try {
            $actor = auth()->user();
            foreach (self::recipients([Role::Admin, Role::Factory], $actor instanceof User ? $actor : null) as $u) {
                if (! Cache::add("notif:expense:{$e->id}:{$u->id}", 1, 86400)) {
                    continue;
                }
                Notification::make()->title('هزینه‌ی جدید ثبت شد')
                    ->body(($e->description ?: (is_object($e->category) ? $e->category->getLabel() : 'هزینه')) . ' | ' . Toman::fmt($e->amount) . ($actor instanceof User ? " | توسط: {$actor->name}" : ''))
                    ->icon('heroicon-o-banknotes')->sendToDatabase($u);
            }
        } catch (Throwable $ex) {
            report($ex);
        }
    }
}
