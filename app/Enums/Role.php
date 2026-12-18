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
    case Warehouse = 'warehouse';
    case Qc = 'qc';
    case Shipping = 'shipping';

    public function getLabel(): string
    {
        return match ($this) {
            self::Admin => 'مدیر کل',
            self::Factory => 'مدیریت حسابداری (مدیر کارخانه)',
            self::Sales => 'مدیر فروش',
            self::Production => 'مدیر تولید',
            self::Warehouse => 'انباردار',
            self::Qc => 'مسئول کنترل کیفیت',
            self::Shipping => 'مسئول ارسال',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Admin => 'danger',
            self::Factory => 'warning',
            self::Sales => 'info',
            self::Production => 'success',
            self::Warehouse => 'gray',
            self::Qc => 'primary',
            self::Shipping => 'info',
        };
    }

    /** مدیر کل و مدیر کارخانه: دسترسی به همه سفارش‌ها و حسابداری */
    public function isManager(): bool
    {
        return in_array($this, [self::Admin, self::Factory], true);
    }

    public function seesMoney(): bool
    {
        return in_array($this, [self::Admin, self::Factory, self::Sales], true);
    }

    /** نقش‌های مرحله‌ای: همه‌ی سفارش‌های یک بازه‌ی مرحله را می‌بینند (بدون مالی) و فقط همان‌جا کار می‌کنند */
    public function stageWindow(): ?array
    {
        return match ($this) {
            self::Qc => [3, 3],
            self::Warehouse => [4, 5],
            self::Shipping => [5, 6],
            default => null,
        };
    }

    public function isStageRole(): bool
    {
        return $this->stageWindow() !== null;
    }
}
