<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ExpenseCategory: string implements HasLabel
{
    case Materials = 'materials';
    case Wages = 'wages';
    case Rent = 'rent';
    case Utilities = 'utilities';
    case Transport = 'transport';
    case Marketing = 'marketing';
    case Maintenance = 'maintenance';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Materials => 'خرید مواد اولیه',
            self::Wages => 'حقوق و دستمزد',
            self::Rent => 'اجاره',
            self::Utilities => 'آب، برق و گاز',
            self::Transport => 'حمل و نقل',
            self::Marketing => 'تبلیغات',
            self::Maintenance => 'تعمیر و نگهداری',
            self::Other => 'سایر',
        };
    }
}
