<?php

namespace App\Concerns;

use App\Exceptions\StaleRecordException;
use Illuminate\Support\Facades\DB;

/** قفل خوش‌بینانه: ذخیره فقط وقتی مجاز است که نسخه‌ی رکورد از زمان باز شدن فرم تغییر نکرده باشد */
trait HasLockVersion
{
    public function updateWithLock(array $data, int $expectedVersion): static
    {
        return DB::transaction(function () use ($data, $expectedVersion) {
            $fresh = static::query()->lockForUpdate()->findOrFail($this->getKey());
            if ((int) $fresh->lock_version !== $expectedVersion) {
                throw new StaleRecordException();
            }
            $this->fill($data);
            $this->lock_version = $expectedVersion + 1;
            $this->save();

            return $this;
        });
    }
}
