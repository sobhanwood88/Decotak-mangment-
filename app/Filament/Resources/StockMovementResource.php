<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\StockMovementResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Models\StockMovement;
use App\Services\StockService;
use App\Support\Jalali;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class StockMovementResource extends GuardedResource
{
    protected static ?string $model = StockMovement::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|\UnitEnum|null $navigationGroup = 'تولید و انبار';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'حرکت انبار';

    protected static ?string $pluralModelLabel = 'تاریخچه‌ی انبار';

    protected static function viewRoles(): array
    {
        return [Role::Admin, Role::Factory, Role::Production, Role::Warehouse];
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

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('زمان')->formatStateUsing(fn ($s) => Jalali::dateTime($s))->sortable(),
            TextColumn::make('item')->label('کالا')->state(fn (StockMovement $r) => $r->itemName()),
            TextColumn::make('item_type')->label('نوع')->badge()->formatStateUsing(fn ($s) => $s === 'product' ? 'محصول' : 'ماده'),
            TextColumn::make('direction')->label('حرکت')->badge()->formatStateUsing(fn ($s) => $s === 'in' ? 'ورود' : 'خروج')->color(fn ($s) => $s === 'in' ? 'success' : 'danger'),
            TextColumn::make('qty')->label('مقدار')->formatStateUsing(fn ($s) => Jalali::digits((float) $s)),
            TextColumn::make('balance_after')->label('مانده')->formatStateUsing(fn ($s) => Jalali::digits((float) $s)),
            TextColumn::make('reason')->label('علت')->formatStateUsing(fn ($s) => StockService::REASONS[$s] ?? $s),
            TextColumn::make('order.number')->label('سفارش'),
            TextColumn::make('user.name')->label('ثبت‌کننده'),
            TextColumn::make('note')->label('توضیح')->limit(30)->toggleable(),
        ])->filters([
            SelectFilter::make('item_type')->label('نوع')->options(['product' => 'محصول', 'material' => 'ماده‌ی اولیه']),
            SelectFilter::make('direction')->label('حرکت')->options(['in' => 'ورود', 'out' => 'خروج']),
        ])->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListStockMovements::route('/')];
    }
}
