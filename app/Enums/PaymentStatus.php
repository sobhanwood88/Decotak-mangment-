<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PaymentStatus: string implements HasLabel, HasColor
{
    case Pending = 'pending';
    case Received = 'received';
    case Bounced = 'bounced';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار',
            self::Received => 'دریافت شد',
            self::Bounced => 'برگشت خورد',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Received => 'success',
            self::Bounced => 'danger',
        };
    }
}
