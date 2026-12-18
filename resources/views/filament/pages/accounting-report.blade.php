@php
    use App\Support\Jalali;
    use App\Support\Toman;
    $t = fn ($n) => Toman::fmt($n, false);
    $th = 'text-align:start;padding:.5rem .6rem;font-weight:600;border-bottom:2px solid rgba(128,128,128,.35);white-space:nowrap';
    $td = 'padding:.5rem .6rem;border-bottom:1px solid rgba(128,128,128,.2);white-space:nowrap';
@endphp
<x-filament-panels::page>
    <div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap">
        <label for="year" style="font-weight:600">سال شمسی:</label>
        <select id="year" wire:model.live="year" style="padding:.4rem .8rem;border-radius:.5rem;border:1px solid rgba(128,128,128,.4);background:transparent">
            @foreach ($years as $y)
                <option value="{{ $y }}">{{ Jalali::digits($y) }}</option>
            @endforeach
        </select>
        <span style="opacity:.7;font-size:.85rem">مبالغ به تومان. همه‌ی سفارش‌ها در یک دفتر هستند و فقط بر حسب منبع تفکیک شده‌اند.</span>
    </div>

    <x-filament::section heading="خلاصه به تفکیک منبع">
        <div style="overflow-x:auto">
            <table style="width:100%;border-collapse:collapse">
                <thead><tr>
                    <th style="{{ $th }}">منبع</th><th style="{{ $th }}">تعداد سفارش</th><th style="{{ $th }}">فروش</th>
                    <th style="{{ $th }}">بهای تمام‌شده</th><th style="{{ $th }}">سود ناخالص</th>
                    <th style="{{ $th }}">دریافتی</th><th style="{{ $th }}">هزینه‌ها</th><th style="{{ $th }}">خالص نقدی</th>
                </tr></thead>
                <tbody>
                @foreach ($rows as $r)
                    <tr>
                        <td style="{{ $td }}"><strong>{{ $r['label'] }}</strong></td>
                        <td style="{{ $td }}">{{ Jalali::digits($r['orders']) }}</td>
                        <td style="{{ $td }}">{{ $t($r['sales']) }}</td>
                        <td style="{{ $td }}">{{ $t($r['cost']) }}</td>
                        <td style="{{ $td }}">{{ $t($r['gross_profit']) }}</td>
                        <td style="{{ $td }}">{{ $t($r['received']) }}</td>
                        <td style="{{ $td }}">{{ $t($r['expenses']) }}</td>
                        <td style="{{ $td }};font-weight:600;color:{{ $r['net_cash'] < 0 ? '#c0392b' : 'inherit' }}">{{ $t($r['net_cash']) }}</td>
                    </tr>
                @endforeach
                    <tr style="font-weight:700">
                        <td style="{{ $td }}">جمع کل</td>
                        <td style="{{ $td }}">{{ Jalali::digits($totals['orders']) }}</td>
                        <td style="{{ $td }}">{{ $t($totals['sales']) }}</td>
                        <td style="{{ $td }}">{{ $t($totals['cost']) }}</td>
                        <td style="{{ $td }}">{{ $t($totals['gross_profit']) }}</td>
                        <td style="{{ $td }}">{{ $t($totals['received']) }}</td>
                        <td style="{{ $td }}">{{ $t($totals['expenses']) }}</td>
                        <td style="{{ $td }}">{{ $t($totals['net_cash']) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p style="margin-top:.6rem;opacity:.7;font-size:.85rem">سود ناخالص = فروش − بهای اقلام − مواد اولیه‌ی مصرف‌شده‌ی سفارش. خالص نقدی = دریافتی − هزینه‌ها.</p>
    </x-filament::section>

    <x-filament::section heading="روند ماهانه">
        <div style="overflow-x:auto">
            <table style="width:100%;border-collapse:collapse">
                <thead><tr><th style="{{ $th }}">ماه</th><th style="{{ $th }}">درآمد</th><th style="{{ $th }}">هزینه</th><th style="{{ $th }}">خالص</th></tr></thead>
                <tbody>
                @foreach ($monthly as $m)
                    <tr>
                        <td style="{{ $td }}">{{ $m['name'] }}</td>
                        <td style="{{ $td }}">{{ $t($m['income']) }}</td>
                        <td style="{{ $td }}">{{ $t($m['expense']) }}</td>
                        <td style="{{ $td }};color:{{ $m['net'] < 0 ? '#c0392b' : 'inherit' }}">{{ $t($m['net']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section heading="مطالبات (سفارش‌های دارای مانده)">
        @if ($overdue['count'] > 0)
            <p style="color:#c0392b;font-weight:600;margin-bottom:.6rem">
                {{ Jalali::digits($overdue['count']) }} چک یا قسط سررسیدگذشته به مبلغ {{ Toman::fmt($overdue['sum']) }} هنوز دریافت نشده است.
            </p>
        @endif
        @if (count($receivables))
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse">
                    <thead><tr><th style="{{ $th }}">فاکتور</th><th style="{{ $th }}">مشتری</th><th style="{{ $th }}">منبع</th><th style="{{ $th }}">مبلغ سفارش</th><th style="{{ $th }}">مانده</th></tr></thead>
                    <tbody>
                    @foreach ($receivables as $r)
                        <tr>
                            <td style="{{ $td }}">{{ $r['number'] }}</td><td style="{{ $td }}">{{ $r['customer'] }}</td><td style="{{ $td }}">{{ $r['source'] }}</td>
                            <td style="{{ $td }}">{{ $t($r['total']) }}</td><td style="{{ $td }};font-weight:600">{{ $t($r['balance']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p style="opacity:.7">مطالبه‌ی باز وجود ندارد.</p>
        @endif
    </x-filament::section>

    <x-filament::section heading="تاریخچه‌ی افزایش قیمت‌ها" collapsed>
        @forelse ($priceChanges as $p)
            <div style="padding:.4rem 0;border-bottom:1px solid rgba(128,128,128,.2)">
                {{ Jalali::date($p->created_at) }} — {{ ['monthly' => 'ماهانه', 'yearly' => 'سالانه', 'manual' => 'دستی'][$p->period] ?? $p->period }}
                — {{ Jalali::digits((float) $p->percent) }}٪ روی {{ Jalali::digits($p->items_count) }} محصول
                @if ($p->user) <span style="opacity:.7">(توسط {{ $p->user->name }})</span> @endif
            </div>
        @empty
            <p style="opacity:.7">هنوز افزایش قیمتی ثبت نشده است. از «محصولات و سرویس‌ها» دکمه‌ی «افزایش قیمت» را بزنید.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
