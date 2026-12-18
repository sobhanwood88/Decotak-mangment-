<?php

namespace App\Services;

use App\Enums\OrderSource;
use App\Enums\PaymentStatus;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PriceAdjustment;
use App\Support\Jalali;
use Illuminate\Support\Facades\DB;

/** گزارش حسابداری کارخانه: همه‌ی سفارش‌ها یک‌جا، با تفکیک منبع (کارخانه، نمایشگاه، سایت) */
class AccountingReportService
{
    /** [شروع، پایانِ‌باز] میلادی برای یک سال شمسی */
    public static function range(int $jy): array
    {
        return [vsprintf('%04d-%02d-%02d', Jalali::toGregorian($jy, 1, 1)), vsprintf('%04d-%02d-%02d', Jalali::toGregorian($jy + 1, 1, 1))];
    }

    public static function currentYear(): int
    {
        return Jalali::toJalali((int) today()->format('Y'), (int) today()->format('n'), (int) today()->format('j'))[0];
    }

    /** @return array<int, array<string, mixed>> */
    public static function bySource(int $jy): array
    {
        [$from, $to] = self::range($jy);
        $rows = [];
        $keys = [...array_map(fn ($c) => $c->value, OrderSource::cases()), 'shared'];

        $orders = Order::query()->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->withSum('items as items_cost', DB::raw('qty * unit_cost'))
            ->withSum(['movements as material_cost' => fn ($q) => $q->where('item_type', 'material')->where('direction', 'out')], DB::raw('qty * unit_cost'))
            ->get(['id', 'source', 'total'])->groupBy(fn ($o) => $o->source->value);

        $ledger = LedgerEntry::query()->where('entry_date', '>=', $from)->where('entry_date', '<', $to)
            ->selectRaw('type, COALESCE(source, \'shared\') as src, SUM(amount) as s')->groupBy('type', 'src')->get();

        foreach ($keys as $k) {
            $os = $orders->get($k, collect());
            $sales = (int) $os->sum('total');
            $cost = (int) $os->sum(fn ($o) => (int) $o->items_cost + (int) round((float) $o->material_cost));
            $received = (int) $ledger->where('type', 'income')->where('src', $k)->sum('s');
            $expenses = (int) $ledger->where('type', 'expense')->where('src', $k)->sum('s');
            $rows[] = [
                'key' => $k,
                'label' => $k === 'shared' ? 'هزینه‌های مشترک' : OrderSource::from($k)->getLabel(),
                'orders' => $os->count(),
                'sales' => $sales,
                'cost' => $cost,
                'gross_profit' => $sales - $cost,
                'received' => $received,
                'expenses' => $expenses,
                'net_cash' => $received - $expenses,
            ];
        }

        return $rows;
    }

    public static function totals(array $rows): array
    {
        $t = ['orders' => 0, 'sales' => 0, 'cost' => 0, 'gross_profit' => 0, 'received' => 0, 'expenses' => 0, 'net_cash' => 0];
        foreach ($rows as $r) {
            foreach ($t as $k => $_) {
                $t[$k] += $r[$k];
            }
        }

        return $t;
    }

    /** @return array<int, array{month:int,name:string,income:int,expense:int,net:int}> */
    public static function monthly(int $jy): array
    {
        [$from, $to] = self::range($jy);
        $m = array_fill(1, 12, ['income' => 0, 'expense' => 0]);
        foreach (LedgerEntry::query()->where('entry_date', '>=', $from)->where('entry_date', '<', $to)->get(['type', 'amount', 'entry_date']) as $e) {
            $jm = Jalali::toJalali((int) $e->entry_date->format('Y'), (int) $e->entry_date->format('n'), (int) $e->entry_date->format('j'))[1];
            $m[$jm][$e->type === 'income' ? 'income' : 'expense'] += $e->amount;
        }
        $out = [];
        foreach ($m as $i => $v) {
            $out[] = ['month' => $i, 'name' => Jalali::monthName($i), 'income' => $v['income'], 'expense' => $v['expense'], 'net' => $v['income'] - $v['expense']];
        }

        return $out;
    }

    /** سفارش‌هایی که هنوز مانده دارند، بزرگ‌ترین مانده اول */
    public static function receivables(int $limit = 15): array
    {
        return Order::query()->with('customer:id,name')
            ->withSum(['payments as paid_sum' => fn ($q) => $q->where('status', PaymentStatus::Received->value)], 'amount')
            ->where('total', '>', 0)->get()
            ->map(fn ($o) => ['number' => $o->number, 'customer' => $o->customer?->name, 'source' => $o->source->getLabel(), 'total' => (int) $o->total, 'balance' => (int) $o->total - (int) $o->paid_sum])
            ->filter(fn ($r) => $r['balance'] > 0)->sortByDesc('balance')->values()->take($limit)->all();
    }

    /** چک و قسط‌های سررسیدگذشته‌ی دریافت‌نشده */
    public static function overduePayments(): array
    {
        $q = Payment::query()->where('status', PaymentStatus::Pending->value)->whereNotNull('due_on')->whereDate('due_on', '<', today());

        return ['count' => (clone $q)->count(), 'sum' => (int) (clone $q)->sum('amount')];
    }

    public static function priceChanges(int $limit = 8)
    {
        return PriceAdjustment::query()->withCount('items')->with('user:id,name')->latest('id')->limit($limit)->get();
    }
}
