<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum Role: string implements HasLabel, HasColor
{
    case Admin = 'admin';
    case Factory = 'factory';
    case Sales = 'sales';
    case Production = 'production';

    public function getLabel(): string
    {
        return match ($this) {
            self::Admin => 'مدیر کل',
            self::Factory => 'مدیر کارخانه (حسابداری)',
            self::Sales => 'مدیر فروش',
            self::Production => 'مدیر تولید',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Admin => 'danger',
            self::Factory => 'warning',
            self::Sales => 'info',
            self::Production => 'success',
        };
    }

    /** مدیر کل و مدیر کارخانه: دسترسی به همه سفارش‌ها و حسابداری */
    public function isManager(): bool
    {
        return in_array($this, [self::Admin, self::Factory], true);
    }

    public function seesMoney(): bool
    {
        return $this !== self::Production;
    }
}
