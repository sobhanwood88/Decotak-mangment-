<?php

namespace App\Filament\Widgets;

use App\Models\Order;
use App\Models\User;
use App\Support\Jalali;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** سفارش‌های نیازمند توجه: فوری، مهم، نشان‌دار یا دارای تأخیر. بدون هیچ ستون مالی تا برای همه‌ی نقش‌ها امن باشد. */
class AttentionOrders extends TableWidget
{
    protected static ?string $heading = 'سفارش‌های نیازمند توجه';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return User::current() !== null;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Order::query()->visibleTo(User::current())->with('customer:id,name')
                ->where('status', '<', 7)->where('status', '>=', 1)
                ->where(fn ($q) => $q->where('flagged', true)->orWhereIn('priority', ['urgent', 'high'])
                    ->orWhere(fn ($x) => $x->whereNotNull('due_on')->whereDate('due_on', '<', today())))
                ->orderByDesc('flagged')->orderBy('due_on'))
            ->columns([
                TextColumn::make('number')->label('سفارش')->weight('bold'),
                TextColumn::make('customer.name')->label('مشتری'),
                TextColumn::make('status')->label('مرحله')->badge(),
                TextColumn::make('priority')->label('اولویت')->badge(),
                TextColumn::make('due_on')->label('تحویل')->formatStateUsing(fn ($s) => Jalali::date($s) ?: '—')
                    ->color(fn (Order $r) => $r->isOverdue() ? 'danger' : null),
            ])
            ->emptyStateHeading('همه چیز طبق برنامه است')
            ->paginated([5, 10]);
    }
}
