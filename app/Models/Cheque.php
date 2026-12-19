<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cheque extends Model
{
    use Auditable;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'settled_at' => 'datetime', 'amount' => 'integer'];
    }

    public const STATUSES = ['pending' => 'در جریان', 'cleared' => 'وصول شده', 'bounced' => 'برگشتی'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function isOverdue(): bool
    {
        return $this->status === 'pending' && $this->due_on->isPast();
    }
}
