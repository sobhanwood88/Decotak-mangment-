<?php

namespace App\Exceptions;

use RuntimeException;

/** رکورد در فاصله‌ی باز شدن فرم تا ذخیره توسط کس دیگری تغییر کرده است */
class StaleRecordException extends RuntimeException
{
    public function __construct(string $message = 'این مورد هم‌زمان توسط همکار دیگری تغییر کرد. صفحه را تازه کنید و دوباره تلاش کنید.')
    {
        parent::__construct($message);
    }
}
