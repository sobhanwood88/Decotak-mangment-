<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum OrderSource: string implements HasLabel, HasColor
{
    case Factory = 'factory';
    case Showroom = 'showroom';
    case Website = 'website';

    public function getLabel(): string
    {
        return match ($this) {
            self::Factory => 'کارخانه',
            self::Showroom => 'نمایشگاه',
            self::Website => 'فروش سایت',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Factory => 'warning',
            self::Showroom => 'info',
            self::Website => 'success',
        };
    }
}
