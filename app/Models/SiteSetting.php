<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class SiteSetting extends Model
{
    use Auditable;

    protected $guarded = [];

    /** برچسب فارسی کلیدهای شناخته‌شده‌ی سایت */
    public const LABELS = [
        'phone' => 'تلفن تماس', 'email' => 'ایمیل', 'addr' => 'آدرس', 'shipFee' => 'هزینه‌ی ارسال پیش‌فرض (تومان)',
        'tagline' => 'شعار سایت', 'credit' => 'متن پایین صفحه (حقوق)',
    ];

    public function label(): string
    {
        return self::LABELS[$this->key] ?? $this->key;
    }
}
