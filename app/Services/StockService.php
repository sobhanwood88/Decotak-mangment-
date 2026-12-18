<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Material;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * تنها راه تغییر موجودی: ثبت «ورود» یا «خروج».
 * هر حرکت در یک تراکنش با قفل ردیف انجام می‌شود و مانده‌ی بعد از حرکت را نگه می‌دارد؛ موجودی هرگز منفی نمی‌شود.
 */
class StockService
{
    public const REASONS = [
        'purchase' => 'خرید / ورود کالا',
        'production' => 'تولید',
        'sale' => 'فروش',
        'return' => 'مرجوعی',
        'count' => 'اصلاح انبارگردانی',
        'waste' => 'ضایعات',
        'other' => 'سایر',
    ];

    public static function move(Model $item, string $direction, float $qty, string $reason, ?Order $order = null, ?string $note = null): StockMovement
    {
        if (! in_array($direction, ['in', 'out'], true)) {
            throw new DomainException('جهت حرکت نامعتبر است.');
        }
        if ($qty <= 0) {
            throw new DomainException('مقدار باید بیشتر از صفر باشد.');
        }
        if (! ($item instanceof Product || $item instanceof Material)) {
            throw new DomainException('این مورد موجودی ندارد.');
        }
        $type = $item instanceof Product ? 'product' : 'material';

        $movement = DB::transaction(function () use ($item, $direction, $qty, $reason, $order, $note, $type) {
            $locked = $item::query()->lockForUpdate()->findOrFail($item->getKey());
            $new = round((float) $locked->stock + ($direction === 'in' ? $qty : -$qty), 3);
            if ($new < 0) {
                throw new DomainException('موجودی کافی نیست. موجودی فعلی: ' . (float) $locked->stock);
            }
            $locked->stock = $new;
            $locked->lock_version = $locked->lock_version + 1;
            $locked->save();

            return StockMovement::create([
                'item_type' => $type,
                'item_id' => $locked->id,
                'direction' => $direction,
                'qty' => $qty,
                'balance_after' => $new,
                'unit_cost' => (int) ($locked->cost ?? 0),
                'reason' => $reason,
                'order_id' => $order?->id,
                'user_id' => auth()->id(),
                'note' => $note,
            ]);
        });

        $item->refresh();
        ActivityLog::record('custom', $item, null, ['direction' => $direction, 'qty' => $qty, 'balance' => (float) $item->stock], 'حرکت انبار: ' . (self::REASONS[$reason] ?? $reason));
        if ($direction === 'out' && $item->isLow()) {
            SmsService::toAdmin('low_stock', $item->name);
        }

        return $movement;
    }
}
