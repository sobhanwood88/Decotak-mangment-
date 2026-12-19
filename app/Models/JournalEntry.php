<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** سند حسابداری قطعی: ویرایش و حذف ندارد؛ اصلاح فقط با سند اصلاحی (JournalService::reverse). */
class JournalEntry extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['entry_date' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $e) {
            // تنها فیلدی که بعد از ثبت عوض می‌شود، پیوند «باطل‌شده با سند …» است
            $changed = array_keys($e->getDirty());
            if (array_diff($changed, ['reversed_by_id', 'updated_at'])) {
                throw new DomainException('سند قطعی قابل ویرایش نیست؛ برای اصلاح، سند اصلاحی صادر کنید.');
            }
        });
        static::deleting(fn () => throw new DomainException('سند قطعی حذف نمی‌شود؛ برای اصلاح، سند اصلاحی صادر کنید.'));
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function total(): int
    {
        return (int) $this->lines()->sum('debit');
    }

    public function isReversed(): bool
    {
        return $this->reversed_by_id !== null;
    }
}
