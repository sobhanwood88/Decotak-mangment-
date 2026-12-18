<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        // بهای تمام‌شده‌ی محصول در لحظه‌ی ثبت سفارش ذخیره می‌شود تا تغییر بعدی قیمت، سود قدیمی را عوض نکند
        static::creating(function (self $i) {
            if (! $i->unit_cost && $i->product_id) {
                $i->unit_cost = (int) Product::query()->whereKey($i->product_id)->value('cost');
            }
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
