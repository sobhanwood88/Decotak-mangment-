<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\PayMethod;
use App\Enums\PaymentStatus;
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

    protected static function booted(): void
    {
        static::saved(fn (self $p) => LedgerService::syncPayment($p));
        static::created(fn (self $p) => \App\Services\NotifyService::paymentRecorded($p));
        static::deleted(fn (self $p) => LedgerService::forget('payment', $p->id));
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
