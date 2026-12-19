<?php

namespace App\Filament\Resources;

use App\Enums\OrderStatus;
use App\Enums\Priority;
use App\Enums\Role;
use App\Filament\Resources\ProductionQueueResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Filament\Support\OrderActions;
use App\Models\Order;
use App\Models\User;
use App\Support\Jalali;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * صف تولید: همان جدول سفارش‌هاست ولی فقط ستون‌های غیرمالی نمایش داده می‌شود.
 * مدیر تولید هیچ مسیری به قیمت، پرداخت یا اطلاعات مالی مشتری ندارد (نه فقط مخفی؛ اصلاً به صفحه‌ی سفارش‌ها دسترسی ندارد).
 */
class ProductionQueueResource extends GuardedResource
{
    protected static ?string $model = Order::class;

    protected static ?string $slug = 'production';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static string|\UnitEnum|null $navigationGroup = 'تولید و انبار';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'سفارش تولید';

    protected static ?string $pluralModelLabel = 'صف تولید';

    protected static function viewRoles(): array
    {
        return [Role::Admin, Role::Factory, Role::Production, Role::Qc, Role::Warehouse, Role::Shipping];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /** مرتب‌سازی پیش‌فرض: نشان‌دارها، بعد اولویت، بعد نزدیک‌ترین تاریخ تحویل */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->visibleTo(User::current())
            ->whereBetween('status', User::current()?->role?->stageWindow() ?? [OrderStatus::Registered->value, OrderStatus::Shipping->value])
            ->with(['customer:id,name', 'items:id,order_id,name,qty', 'productionUser:id,name'])
            ->orderByDesc('flagged')
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 ELSE 2 END")
            ->orderByRaw('due_on IS NULL')
            ->orderBy('due_on');
    }

    public static function table(Table $table): Table
    {
        $statuses = collect(OrderStatus::cases())->filter(fn ($c) => $c->value <= 6)
            ->mapWithKeys(fn ($c) => [$c->value => $c->getLabel()])->all();

        return $table->columns([
            IconColumn::make('flagged')->label('')->boolean()->trueIcon('heroicon-s-star')->falseIcon('')->trueColor('warning'),
            TextColumn::make('priority')->label('اولویت')->badge(),
            TextColumn::make('number')->label('سفارش')->searchable()->weight('bold'),
            TextColumn::make('customer.name')->label('مشتری')->searchable(),
            TextColumn::make('items_summary')->label('اقلام')
                ->state(fn (Order $r) => $r->items->map(fn ($i) => $i->name . ' ×' . Jalali::digits($i->qty))->join('، '))
                ->limit(60)->wrap(),
            TextColumn::make('due_on')->label('تحویل')->formatStateUsing(fn ($s) => Jalali::date($s) ?: 'تعیین نشده')
                ->color(fn (Order $r) => $r->isOverdue() ? 'danger' : null)
                ->description(fn (Order $r) => $r->isOverdue() ? 'تأخیر' : null),
            TextColumn::make('status')->label('مرحله')->badge(),
            TextColumn::make('productionUser.name')->label('مسئول')->visible(fn () => (bool) User::current()?->isManager()),
            TextColumn::make('note')->label('توضیحات')->limit(40)->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            SelectFilter::make('status')->label('مرحله')->options($statuses),
            SelectFilter::make('priority')->label('اولویت')->options(Priority::class),
            Filter::make('flagged')->label('فقط نشان‌دارها')->query(fn (Builder $q) => $q->where('flagged', true)),
            Filter::make('overdue')->label('دارای تأخیر')->query(fn (Builder $q) => $q->whereNotNull('due_on')->whereDate('due_on', '<', today())),
        ])->recordActions([
            OrderActions::claim(),
            OrderActions::advance(),
            OrderActions::approveQuality(),
            OrderActions::rejectQuality(),
            OrderActions::consumeMaterial(),
            OrderActions::setTracking(),
            OrderActions::setPriority(),
            OrderActions::toggleFlag(),
        ])->paginated([10, 25, 50])->poll('60s');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListProductionQueue::route('/')];
    }
}
