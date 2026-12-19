@php
    use App\Support\Jalali;
    use App\Support\Toman;
    $th = 'text-align:start;padding:.4rem .6rem;font-weight:600;border-bottom:2px solid rgba(128,128,128,.35)';
    $td = 'padding:.4rem .6rem;border-bottom:1px solid rgba(128,128,128,.2)';
@endphp
<div>
    <p style="margin-bottom:.5rem">{{ Jalali::date($e->entry_date) }} — {{ $e->description }}</p>
    @if ($e->reason)<p style="margin-bottom:.5rem;opacity:.8">دلیل اصلاح: {{ $e->reason }}</p>@endif
    <table style="width:100%;border-collapse:collapse">
        <thead><tr><th style="{{ $th }}">حساب</th><th style="{{ $th }}">بدهکار</th><th style="{{ $th }}">بستانکار</th><th style="{{ $th }}">توضیح</th></tr></thead>
        <tbody>
        @foreach ($e->lines as $l)
            <tr>
                <td style="{{ $td }}">{{ $l->account->label() }}</td>
                <td style="{{ $td }}">{{ $l->debit ? Toman::fmt($l->debit, false) : '' }}</td>
                <td style="{{ $td }}">{{ $l->credit ? Toman::fmt($l->credit, false) : '' }}</td>
                <td style="{{ $td }}">{{ $l->memo }}</td>
            </tr>
        @endforeach
        <tr style="font-weight:700"><td style="{{ $td }}">جمع</td><td style="{{ $td }}">{{ Toman::fmt($e->lines->sum('debit'), false) }}</td><td style="{{ $td }}">{{ Toman::fmt($e->lines->sum('credit'), false) }}</td><td style="{{ $td }}"></td></tr>
        </tbody>
    </table>
</div>
