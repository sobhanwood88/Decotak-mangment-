<?php

namespace App\Filament\Widgets;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Material;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Support\Jalali;
use App\Support\Toman;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class RoleStats extends StatsOverviewWidget
{
    protected ?string $heading = 'نگاه کلی';

    protected ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        return User::current() !== null;
    }

    private function n(int|float $v): string
    {
        return Jalali::digits($v);
    }

    protected function getStats(): array
    {
        $u = User::current();
        if (! $u) {
            return [];
        }
        $orders = Order::query()->visibleTo($u);

        if ($u->role === Role::Production) {
            $queue = (clone $orders)->whereBetween('status', [1, 5]);

            return [
                Stat::make('سفارش‌های صف من', $this->n((clone $queue)->count()))->color('primary'),
                Stat::make('دارای تأخیر', $this->n((clone $queue)->whereNotNull('due_on')->whereDate('due_on', '<', today())->count()))->color('danger'),
                Stat::make('فوری یا نشان‌دار', $this->n((clone $queue)->where(fn ($q) => $q->where('flagged', true)->orWhere('priority', 'urgent'))->count()))->color('warning'),
                Stat::make('منتظر کنترل کیفیت', $this->n((clone $queue)->where('status', OrderStatus::QualityControl->value)->count()))->color('info'),
            ];
        }

        $received = fn ($q) => $q->where('status', 'received');
        $sales = (int) (clone $orders)->sum('total');
        $paid = (int) Payment::query()->whereIn('order_id', (clone $orders)->select('id'))->where('status', 'received')->sum('amount');

        if ($u->role === Role::Sales) {
            return [
                Stat::make('سفارش‌های باز من', $this->n((clone $orders)->where('status', '<', 7)->count()))->color('primary'),
                Stat::make('فروش من', Toman::fmt($sales))->color('success'),
                Stat::make('مانده‌ی مطالبات من', Toman::fmt($sales - $paid))->color('warning'),
            ];
        }

        $low = Product::where('min_stock', '>', 0)->whereColumn('stock', '<=', 'min_stock')->count()
            + Material::where('min_stock', '>', 0)->whereColumn('stock', '<=', 'min_stock')->count();

        return [
            Stat::make('سفارش‌های جاری', $this->n((clone $orders)->where('status', '<', 7)->count()))->color('primary'),
            Stat::make('در تولید', $this->n((clone $orders)->whereBetween('status', [2, 5])->count()))->color('info'),
            Stat::make('منتظر کنترل کیفیت', $this->n((clone $orders)->where('status', 3)->count()))->color('warning'),
            Stat::make('فروش کل', Toman::fmt($sales))->color('success'),
            Stat::make('مانده‌ی مطالبات', Toman::fmt($sales - $paid))->color('warning'),
            Stat::make('هشدار موجودی', $this->n($low))->color($low ? 'danger' : 'success')->description($low ? 'کالاهای رو به اتمام' : 'همه چیز مناسب است'),
        ];
    }
}
