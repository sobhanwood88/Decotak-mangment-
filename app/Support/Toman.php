<?php

namespace App\Support;

class Toman
{
    public static function fmt(int|float|string|null $n, bool $unit = true): string
    {
        $s = number_format((float) $n, 0, '.', '٬');

        return Jalali::digits($s) . ($unit ? ' تومان' : '');
    }
}
