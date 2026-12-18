<?php

namespace App\Concerns;

use App\Models\ActivityLog;

/** هر ساخت، ویرایش و حذف را با نام کاربر، مقدار قبل و بعد ثبت می‌کند */
trait Auditable
{
    /** فیلدهایی که در لاگ نمی‌آیند */
    protected function auditIgnored(): array
    {
        return ['updated_at', 'created_at', 'lock_version', 'stock', 'password', 'remember_token'];
    }

    public static function bootAuditable(): void
    {
        static::created(function ($m) {
            ActivityLog::record('created', $m, null, collect($m->getAttributes())->except($m->auditIgnored())->all());
        });

        static::updated(function ($m) {
            $changes = collect($m->getChanges())->except($m->auditIgnored());
            if ($changes->isEmpty()) {
                return;
            }
            $old = $changes->mapWithKeys(fn ($v, $k) => [$k => $m->getRawOriginal($k)])->all();
            ActivityLog::record('updated', $m, $old, $changes->all());
        });

        static::deleted(function ($m) {
            ActivityLog::record('deleted', $m, collect($m->getAttributes())->except($m->auditIgnored())->all(), null);
        });
    }
}
