<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Concerns\HasLockVersion;
use Illuminate\Database\Eloquent\Model;

class Material extends Model
{
    use Auditable, HasLockVersion;

    protected $guarded = ['stock', 'lock_version'];

    protected function casts(): array
    {
        return ['stock' => 'decimal:3', 'min_stock' => 'decimal:3'];
    }

    public function isLow(): bool
    {
        return $this->min_stock > 0 && (float) $this->stock <= (float) $this->min_stock;
    }
}
