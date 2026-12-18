<?php

namespace App\Filament\Concerns;

use App\Exceptions\StaleRecordException;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;

/** صفحه‌ی ویرایش با قفل خوش‌بینانه: اگر همکار هم‌زمان همان رکورد را ذخیره کرده باشد، ذخیره نمی‌شود و هشدار می‌دهد. */
trait LocksOnEdit
{
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $expected = (int) ($data['lock_version'] ?? 0);
        $data = Arr::only($data, Schema::getColumnListing($record->getTable()));
        unset($data['lock_version']);

        try {
            return $record->updateWithLock($data, $expected);
        } catch (StaleRecordException $e) {
            Notification::make()->title('تداخل در ویرایش')->body($e->getMessage())->danger()->persistent()->send();
            $this->halt();
        }

        return $record;
    }
}
