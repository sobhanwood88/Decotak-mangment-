<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Concerns\HasLockVersion;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PayMethod;
use App\Enums\PaymentStatus;
use App\Enums\Priority;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use Auditable, HasLockVersion;

    protected $guarded = ['lock_version'];

    /** توضیح اختیاری که هنگام ثبت تغییر مرحله در تاریخچه می‌نشیند (مثلاً دلیل رد کیفی) */
    public ?string $statusNote = null;

    protected static function booted(): void
    {
        static::created(function (self $o) {
            OrderStatusLog::record($o, null, $o->status?->value ?? 0, 'ثبت سفارش', $o->created_at);
            \App\Services\NotifyService::orderCreated($o);
        });
        static::updated(function (self $o) {
            if ($o->wasChanged('status')) {
                OrderStatusLog::record($o, $o->getOriginal('status') instanceof OrderStatus ? $o->getOriginal('status')->value : (int) $o->getOriginal('status'), $o->status->value, $o->statusNote);
                \App\Services\NotifyService::orderStatusChanged($o);
                \App\Services\SiteWriteback::orderStatus($o);
            }
            if ($o->wasChanged(['total', 'discount'])) {
                \App\Services\NotifyService::orderAmountChanged($o);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'source' => OrderSource::class,
            'status' => OrderStatus::class,
            'priority' => Priority::class,
            'pay_method' => PayMethod::class,
            'flagged' => 'boolean',
            'due_on' => 'date',
            'qc_approved_at' => 'datetime',
            'stock_deducted_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(OrderStatusLog::class)->orderBy('created_at')->orderBy('id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function salesUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_user_id');
    }

    public function productionUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'production_user_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** مدیر کل و کارخانه همه؛ فروش فقط سفارش‌های خودش؛ تولید فقط سفارش‌های سپرده‌شده به خودش */
    public function scopeVisibleTo(Builder $q, ?User $u): Builder
    {
        if (! $u) {
            return $q->whereRaw('1 = 0');
        }

        return match ($u->role) {
            Role::Admin, Role::Factory => $q,
            Role::Sales => $q->where('sales_user_id', $u->id),
            Role::Production => $q->where(fn ($w) => $w->where('production_user_id', $u->id)->orWhereNull('production_user_id')),
            Role::Qc, Role::Warehouse, Role::Shipping => $q->whereBetween('status', $u->role->stageWindow()),
            default => $q->whereRaw('1 = 0'),
        };
    }

    /** مبلغ‌ها را از روی اقلام دوباره حساب می‌کند */
    public function recalc(): static
    {
        $subtotal = (int) $this->items()->selectRaw('COALESCE(SUM(qty * unit_price), 0) as s')->value('s');
        $this->subtotal = $subtotal;
        $this->total = max(0, $subtotal - (int) $this->discount + (int) $this->shipping);
        $this->save();

        return $this;
    }

    public function paidTotal(): int
    {
        return (int) $this->payments()->where('status', PaymentStatus::Received->value)->sum('amount');
    }

    public function balance(): int
    {
        return (int) $this->total - $this->paidTotal();
    }

    /** بهای اقلام فروخته‌شده */
    public function itemsCost(): int
    {
        return (int) $this->items()->selectRaw('COALESCE(SUM(qty * unit_cost), 0) as s')->value('s');
    }

    /** مواد اولیه‌ی مصرف‌شده برای این سفارش */
    public function materialCost(): int
    {
        return (int) round((float) $this->movements()
            ->where('item_type', 'material')->where('direction', 'out')
            ->selectRaw('COALESCE(SUM(qty * unit_cost), 0) as s')->value('s'));
    }

    public function profit(): int
    {
        return (int) $this->total - $this->itemsCost() - $this->materialCost();
    }

    public function isOverdue(): bool
    {
        return $this->due_on !== null
            && $this->status->value < OrderStatus::Shipping->value
            && $this->due_on->isPast()
            && ! $this->due_on->isToday();
    }

    public static function nextNumber(): string
    {
        $max = static::query()->where('number', 'like', 'DT-%')->pluck('number')
            ->map(fn ($n) => (int) substr($n, 3))->max();

        return 'DT-' . (($max ?: 1040) + 1);
    }
}
