<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\PayMethod;
use App\Enums\PaymentStatus;
use App\Services\JournalService;
use App\Services\LedgerService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use Auditable;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'method' => PayMethod::class,
            'status' => PaymentStatus::class,
            'due_on' => 'date',
            'paid_on' => 'date',
            'amount' => 'integer',
        ];
    }

    /** خطای حسابداری نباید ثبت پرداخت را متوقف کند؛ گزارش می‌شود و با فرمان decotak:rebuild-journal جبران می‌شود */
    public static function journal(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    protected static function booted(): void
    {
        static::saved(function (self $p) {
            LedgerService::syncPayment($p);
            self::journal(fn () => JournalService::syncPayment($p));
        });
        static::created(fn (self $p) => \App\Services\NotifyService::paymentRecorded($p));
        static::deleted(function (self $p) {
            LedgerService::forget('payment', $p->id);
            self::journal(fn () => JournalService::forget('payment', $p->id));
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
