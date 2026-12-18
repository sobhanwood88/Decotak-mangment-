<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PayMethod: string implements HasLabel
{
    case Cash = 'cash';
    case Cheque = 'cheque';
    case Installment = 'installment';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cash => 'نقدی',
            self::Cheque => 'چک',
            self::Installment => 'اقساط',
        };
    }
}
