<?php

namespace App\Filament\Support;

use App\Support\Jalali;
use Closure;

/** فیلد تاریخ شمسی: کاربر «۱۴۰۵/۰۹/۲۷» می‌نویسد، در دیتابیس تاریخ میلادی ذخیره می‌شود. */
class JalaliInput
{
    public static function make(string $name): JalaliDatePicker
    {
        return JalaliDatePicker::make($name)
            ->formatStateUsing(fn ($state) => filled($state) ? Jalali::date($state, false) : null)
            ->dehydrateStateUsing(fn ($state) => filled($state) ? Jalali::parse((string) $state) : null)
            ->rule(fn (): Closure => function (string $attribute, $value, Closure $fail) {
                if (filled($value) && Jalali::parse((string) $value) === null) {
                    $fail('تاریخ شمسی را به شکل 1405/09/27 وارد کنید.');
                }
            });
    }
}
