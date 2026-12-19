<?php

return [
    // شماره مدیر برای هشدارها (موجودی کم، رد کنترل کیفیت)
    'admin_phone' => env('DECOTAK_ADMIN_PHONE'),

    'sms' => [
        'key' => env('SMSIR_API_KEY'),
        'line' => env('SMSIR_LINE'),
        // اگر برای رویدادی قالب تأییدشده در sms.ir دارید، شناسه‌اش را بگذارید (verify)؛ وگرنه متن آزاد (bulk) فرستاده می‌شود.
        'templates' => [
            'order_confirmed' => ['id' => env('SMSIR_TPL_ORDER_CONFIRMED'), 'params' => ['NAME', 'CODE', 'DATE']],
            'wh' => ['id' => env('SMSIR_TPL_WH'), 'params' => ['NAME', 'CODE']],
            'ready' => ['id' => env('SMSIR_TPL_READY'), 'params' => ['NAME', 'CODE']],
            'thanks' => ['id' => env('SMSIR_TPL_THANKS'), 'params' => ['NAME']],
            // کد ورود کارکنان: شناسه‌ی قالب تأییدشده در پنل پیامکی (متغیرها: NAME و CODE)
            'staff_login' => ['id' => env('SMSIR_TPL_STAFF_LOGIN'), 'params' => ['NAME', 'CODE']],
        ],
        // متن پیش‌فرض رویدادها (همان متن‌های سایت)
        'events' => [
            'order_confirmed' => 'Decotak: #NAME# عزیز، سفارش #CODE# تأیید شد. تحویل تقریبی: #DATE#',
            'wh' => 'Decotak: #NAME# عزیز، محصول شما تأیید کیفی شد و آماده ارسال است. کد سفارش: #CODE#',
            'ready' => 'Decotak: #NAME# عزیز، سفارش #CODE# آماده تحویل است.',
            'thanks' => 'Decotak: #NAME# عزیز، از انتخاب شما سپاسگزاریم.',
            'staff_login' => "#NAME# عزیز خسته نباشید\n#CODE# کد ورود به پنل مدیریت خدمت شما\nاین کد محرمانه و غیر قابل اشتراک گذاریست\nدکوتاک",
            'qc_rejected' => 'کنترل کیفیت سفارش #CODE# رد شد.',
            'low_stock' => 'موجودی #CODE# رو به اتمام است.',
        ],
    ],

    // اتصال سایت (فاز اتصال امن): کلید مشترک برای امضای درخواست‌ها
    'site_api_secret' => env('SITE_API_SECRET'),
    // مسیر db.json سایت روی همان هاست؛ فقط برای فرمان واردکردن، فقط خواندنی
    // نوشتن مرحله‌ی سفارش از پنل به db.json سایت (پیش‌فرض خاموش؛ فقط با اجازه‌ی صریح مالک روشن شود)
    'site_writeback' => (bool) env('SITE_WRITEBACK', false),

    'site_db_path' => env('SITE_DB_PATH'),
];
