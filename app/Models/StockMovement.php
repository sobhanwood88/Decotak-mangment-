<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'balance_after' => 'decimal:3'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function itemName(): string
    {
        $m = $this->item_type === 'product' ? Product::find($this->item_id) : Material::find($this->item_id);

        return $m?->name ?? '—';
    }
}
