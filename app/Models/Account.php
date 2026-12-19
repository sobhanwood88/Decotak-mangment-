<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    use Auditable;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_group' => 'boolean', 'active' => 'boolean'];
    }

    public const TYPES = ['asset' => 'دارایی', 'liability' => 'بدهی', 'equity' => 'حقوق صاحبان سهام', 'revenue' => 'درآمد', 'expense' => 'هزینه'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public static function byCode(string $code): self
    {
        return static::where('code', $code)->firstOrFail();
    }

    public function label(): string
    {
        return $this->code . ' - ' . $this->name;
    }
}
