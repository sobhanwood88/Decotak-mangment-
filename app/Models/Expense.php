<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\ExpenseCategory;
use App\Enums\OrderSource;
use App\Services\LedgerService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    use Auditable;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'category' => ExpenseCategory::class,
            'source' => OrderSource::class,
            'spent_on' => 'date',
            'amount' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $e) => LedgerService::syncExpense($e));
        static::created(fn (self $e) => \App\Services\NotifyService::expenseRecorded($e));
        static::deleted(fn (self $e) => LedgerService::forget('expense', $e->id));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
