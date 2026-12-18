<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\StockResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Filament\Support\StockActions;
use App\Models\Product;
use App\Support\Jalali;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** موجودی محصولات برای تولید و مدیران: بدون هیچ قیمتی؛ فقط ورود و خروج ثبت‌شده */
class StockResource extends GuardedResource
{
    protected static ?string $model = Product::class;

    protected static ?string $slug = 'stock';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-archive-box';

    protected static string|\UnitEnum|null $navigationGroup = 'تولید و انبار';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'موجودی محصول';

    protected static ?string $pluralModelLabel = 'انبار محصولات';

    protected static function viewRoles(): array
    {
        return [Role::Admin, Role::Factory, Role::Production, Role::Warehouse];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return false;
    }

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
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
            TextColumn::make('name')->label('محصول')->searchable(),
            TextColumn::make('category.name')->label('دسته'),
            TextColumn::make('stock')->label('موجودی')->formatStateUsing(fn ($s) => Jalali::digits((float) $s))
                ->color(fn (Product $r) => $r->isLow() ? 'danger' : 'success')->weight('bold'),
            TextColumn::make('min_stock')->label('حداقل')->formatStateUsing(fn ($s) => Jalali::digits((float) $s))->toggleable(),
        ])->filters([
            Filter::make('low')->label('کم‌موجودی')->query(fn (Builder $q) => $q->where('min_stock', '>', 0)->whereColumn('stock', '<=', 'min_stock')),
        ])->recordActions([StockActions::move()])->defaultSort('name');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListStock::route('/')];
    }
}
