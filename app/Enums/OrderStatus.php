<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** همان هشت مرحله‌ی سایت (کلید عددی با فیلد st سایت یکی است) */
enum OrderStatus: int implements HasLabel, HasColor
{
    case Registered = 0;
    case Confirmed = 1;
    case Production = 2;
    case QualityControl = 3;
    case Packaging = 4;
    case Warehouse = 5;
    case Shipping = 6;
    case Delivered = 7;

    public function getLabel(): string
    {
        return match ($this) {
            self::Registered => 'ثبت سفارش',
            self::Confirmed => 'تأیید',
            self::Production => 'تولید در کارخانه',
            self::QualityControl => 'کنترل کیفیت',
            self::Packaging => 'بسته‌بندی',
            self::Warehouse => 'انبار',
            self::Shipping => 'ارسال',
            self::Delivered => 'تحویل',
        };
    }

    public function getColor(): string
    {
        return match (true) {
            $this->value <= 1 => 'gray',
            $this->value <= 3 => 'warning',
            $this->value <= 5 => 'info',
            default => 'success',
        };
    }

    public function next(): ?self
    {
        return self::tryFrom($this->value + 1);
    }
}
