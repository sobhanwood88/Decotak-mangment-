<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Field;

/** فیلد تاریخ با تقویم شمسی؛ مقدار فرم رشته‌ی «1405/09/27» است (تبدیل به میلادی در JalaliInput). */
class JalaliDatePicker extends Field
{
    protected string $view = 'filament.forms.jalali-date-picker';
}
