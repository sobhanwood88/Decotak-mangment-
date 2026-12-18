<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Expense;
use App\Models\LedgerEntry;
use App\Models\Payment;

/**
 * دفتر کل یکپارچه: هر پرداخت دریافت‌شده یک ورودی «درآمد» و هر هزینه یک ورودی «هزینه» است.
 * همه‌ی سفارش‌ها در یک دفتر می‌مانند؛ برچسب منبع (کارخانه، نمایشگاه، سایت) فقط برای فیلتر و گزارش است.
 * کلید یکتای (ref_type, ref_id) تکرار را غیرممکن می‌کند و همگام‌سازی را بی‌خطر.
 */
class LedgerService
{
    public static function syncPayment(Payment $p): void
    {
        if ($p->status !== PaymentStatus::Received) {
            self::forget('payment', $p->id);

            return;
        }
        $order = $p->order;
        LedgerEntry::query()->updateOrCreate(
            ['ref_type' => 'payment', 'ref_id' => $p->id],
            [
                'type' => 'income',
                'source' => $order?->source?->value,
                'amount' => $p->amount,
                'entry_date' => ($p->paid_on ?? now())->toDateString(),
                'description' => 'دریافت از سفارش ' . ($order?->number ?? '—') . ' (' . $p->method->getLabel() . ')',
                'order_id' => $p->order_id,
            ],
        );
    }

    public static function syncExpense(Expense $e): void
    {
        LedgerEntry::query()->updateOrCreate(
            ['ref_type' => 'expense', 'ref_id' => $e->id],
            [
                'type' => 'expense',
                'source' => $e->source?->value,
                'amount' => $e->amount,
                'entry_date' => $e->spent_on->toDateString(),
                'description' => $e->category->getLabel() . ($e->description ? ': ' . $e->description : ''),
                'order_id' => $e->order_id,
            ],
        );
    }

    public static function forget(string $type, int $id): void
    {
        LedgerEntry::query()->where('ref_type', $type)->where('ref_id', $id)->delete();
    }
}
