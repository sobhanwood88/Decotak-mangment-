@php
    use App\Support\Jalali;
    use App\Support\Toman;
    $t = fn ($n) => Toman::fmt($n, false);
    $th = 'text-align:start;padding:.5rem .6rem;font-weight:600;border-bottom:2px solid rgba(128,128,128,.35);white-space:nowrap';
    $td = 'padding:.5rem .6rem;border-bottom:1px solid rgba(128,128,128,.2);white-space:nowrap';
    $sel = 'padding:.4rem .8rem;border-radius:.5rem;border:1px solid rgba(128,128,128,.4);background:transparent';
    $months = collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => Jalali::monthName($m)]);
@endphp
<x-filament-panels::page>
    <div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap">
        <select wire:model.live="report" style="{{ $sel }}" aria-label="گزارش">
            <option value="trial">تراز آزمایشی</option>
            <option value="pl">سود و زیان</option>
            <option value="bs">ترازنامه</option>
            <option value="stmt">صورت‌حساب یک حساب</option>
        </select>
        <select wire:model.live="year" style="{{ $sel }}" aria-label="سال">
            @foreach (range(\App\Services\AccountingReportService::currentYear(), \App\Services\AccountingReportService::currentYear() - 5) as $y)
                <option value="{{ $y }}">{{ Jalali::digits($y) }}</option>
            @endforeach
        </select>
        <select wire:model.live="month" style="{{ $sel }}" aria-label="ماه">
            <option value="0">کل سال</option>
            @foreach ($months as $m => $name)
                <option value="{{ $m }}">{{ $name }}</option>
            @endforeach
        </select>
        @if ($report === 'stmt')
            <select wire:model.live="accountId" style="{{ $sel }}" aria-label="حساب">
                <option value="">انتخاب حساب…</option>
                @foreach ($accounts as $a)
                    <option value="{{ $a->id }}">{{ $a->label() }}</option>
                @endforeach
            </select>
        @endif
        <span style="opacity:.7;font-size:.85rem">بازه: {{ Jalali::date($from) }} تا {{ Jalali::date($to) }} — مبالغ به تومان</span>
    </div>

    @if ($report === 'trial')
        <x-filament::section heading="تراز آزمایشی">
            <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse">
                <thead><tr><th style="{{ $th }}">حساب</th><th style="{{ $th }}">گردش بدهکار</th><th style="{{ $th }}">گردش بستانکار</th><th style="{{ $th }}">مانده</th></tr></thead>
                <tbody>
                @forelse ($tb as $r)
                    <tr><td style="{{ $td }}">{{ $r['account']->label() }}</td><td style="{{ $td }}">{{ $t($r['debit']) }}</td><td style="{{ $td }}">{{ $t($r['credit']) }}</td>
                        <td style="{{ $td }}">{{ $t(abs($r['balance'])) }} {{ $r['balance'] > 0 ? 'بدهکار' : ($r['balance'] < 0 ? 'بستانکار' : '') }}</td></tr>
                @empty
                    <tr><td style="{{ $td }}" colspan="4">در این بازه سندی ثبت نشده است.</td></tr>
                @endforelse
                <tr style="font-weight:700"><td style="{{ $td }}">جمع</td><td style="{{ $td }}">{{ $t($tb->sum('debit')) }}</td><td style="{{ $td }}">{{ $t($tb->sum('credit')) }}</td>
                    <td style="{{ $td }};color:{{ $tb->sum('debit') === $tb->sum('credit') ? 'inherit' : '#c0392b' }}">{{ $tb->sum('debit') === $tb->sum('credit') ? 'متوازن' : 'نامتوازن!' }}</td></tr>
                </tbody>
            </table></div>
        </x-filament::section>
    @elseif ($report === 'pl')
        <x-filament::section heading="سود و زیان">
            <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse"><tbody>
                <tr><td style="{{ $td }}" colspan="2"><strong>درآمدها</strong></td></tr>
                @foreach ($pl['revenues'] as $r)<tr><td style="{{ $td }}">{{ $r['account']->label() }}</td><td style="{{ $td }}">{{ $t($r['amount']) }}</td></tr>@endforeach
                <tr style="font-weight:700"><td style="{{ $td }}">جمع درآمد</td><td style="{{ $td }}">{{ $t($pl['revenue']) }}</td></tr>
                <tr><td style="{{ $td }}" colspan="2"><strong>هزینه‌ها</strong></td></tr>
                @foreach ($pl['expenses'] as $r)<tr><td style="{{ $td }}">{{ $r['account']->label() }}</td><td style="{{ $td }}">{{ $t($r['amount']) }}</td></tr>@endforeach
                <tr style="font-weight:700"><td style="{{ $td }}">جمع هزینه</td><td style="{{ $td }}">{{ $t($pl['expense']) }}</td></tr>
                <tr style="font-weight:700;color:{{ $pl['profit'] < 0 ? '#c0392b' : 'inherit' }}"><td style="{{ $td }}">{{ $pl['profit'] < 0 ? 'زیان خالص' : 'سود خالص' }}</td><td style="{{ $td }}">{{ $t(abs($pl['profit'])) }}</td></tr>
            </tbody></table></div>
        </x-filament::section>
    @elseif ($report === 'bs')
        <x-filament::section heading="ترازنامه تا {{ Jalali::date($to) }}">
            <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse"><tbody>
                <tr><td style="{{ $td }}" colspan="2"><strong>دارایی‌ها</strong></td></tr>
                @foreach ($bs['assets'] as $r)<tr><td style="{{ $td }}">{{ $r['account']->label() }}</td><td style="{{ $td }}">{{ $t($r['amount']) }}</td></tr>@endforeach
                <tr style="font-weight:700"><td style="{{ $td }}">جمع دارایی‌ها</td><td style="{{ $td }}">{{ $t($bs['total_assets']) }}</td></tr>
                <tr><td style="{{ $td }}" colspan="2"><strong>بدهی‌ها</strong></td></tr>
                @foreach ($bs['liabilities'] as $r)<tr><td style="{{ $td }}">{{ $r['account']->label() }}</td><td style="{{ $td }}">{{ $t($r['amount']) }}</td></tr>@endforeach
                <tr><td style="{{ $td }}" colspan="2"><strong>حقوق صاحبان سهام</strong></td></tr>
                @foreach ($bs['equity'] as $r)<tr><td style="{{ $td }}">{{ $r['account']->label() }}</td><td style="{{ $td }}">{{ $t($r['amount']) }}</td></tr>@endforeach
                <tr><td style="{{ $td }}">سود (زیان) انباشته‌ی دوره‌ها</td><td style="{{ $td }}">{{ $t($bs['retained']) }}</td></tr>
                <tr style="font-weight:700"><td style="{{ $td }}">جمع بدهی و حقوق صاحبان سهام</td><td style="{{ $td }};color:{{ $bs['total_assets'] === $bs['total_liab_equity'] ? 'inherit' : '#c0392b' }}">{{ $t($bs['total_liab_equity']) }}</td></tr>
            </tbody></table></div>
        </x-filament::section>
    @else
        <x-filament::section heading="صورت‌حساب">
            @if (! $accountId)
                <p>یک حساب انتخاب کنید.</p>
            @else
                <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse">
                    <thead><tr><th style="{{ $th }}">تاریخ</th><th style="{{ $th }}">سند</th><th style="{{ $th }}">بدهکار</th><th style="{{ $th }}">بستانکار</th><th style="{{ $th }}">مانده (بدهکار +)</th></tr></thead>
                    <tbody>
                    @forelse ($stmt as $r)
                        <tr><td style="{{ $td }}">{{ Jalali::date($r['line']->entry->entry_date) }}</td><td style="{{ $td }}">{{ $r['line']->entry->number }}</td>
                            <td style="{{ $td }}">{{ $r['line']->debit ? $t($r['line']->debit) : '' }}</td><td style="{{ $td }}">{{ $r['line']->credit ? $t($r['line']->credit) : '' }}</td><td style="{{ $td }}">{{ $t($r['balance']) }}</td></tr>
                    @empty
                        <tr><td style="{{ $td }}" colspan="5">در این بازه گردشی نیست.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
