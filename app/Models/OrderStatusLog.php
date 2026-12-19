<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تاریخچه‌ی زمان‌دار روند سفارش: هر مرحله با تاریخ و ساعت دقیق و فرد انجام‌دهنده. فقط افزوده می‌شود. */
class OrderStatusLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public static function record(Order $o, ?int $from, ?int $to, ?string $note = null, $at = null, ?int $userId = null): self
    {
        $l = new self(['order_id' => $o->id, 'from_status' => $from, 'to_status' => $to, 'note' => $note, 'user_id' => $userId ?? auth()->id()]);
        $l->created_at = $at ?? now();
        $l->save();

        return $l;
    }

    public function label(): string
    {
        $to = $this->to_status !== null ? OrderStatus::tryFrom($this->to_status) : null;
        if (! $to) {
            return (string) $this->note;
        }
        $from = $this->from_status !== null ? OrderStatus::tryFrom($this->from_status) : null;

        return $from ? $from->getLabel() . ' ← ' . $to->getLabel() : $to->getLabel();
    }
}
