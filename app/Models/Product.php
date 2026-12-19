<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Concerns\HasLockVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    use Auditable, HasLockVersion;

    /** موجودی و نسخه فقط از مسیر سرویس‌ها تغییر می‌کنند، نه از فرم */
    protected $guarded = ['stock', 'lock_version'];

    protected function casts(): array
    {
        return [
            'components' => 'array',
            'site_extra' => 'array',
            'active' => 'boolean',
            'show_on_site' => 'boolean',
            'stock' => 'decimal:2',
            'min_stock' => 'decimal:2',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function isLow(): bool
    {
        return $this->min_stock > 0 && (float) $this->stock <= (float) $this->min_stock;
    }
}
