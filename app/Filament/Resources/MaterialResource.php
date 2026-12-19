<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\MaterialResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Filament\Support\StockActions;
use App\Models\Material;
use App\Models\User;
use App\Support\Jalali;
use App\Support\Toman;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MaterialResource extends GuardedResource
{
    protected static ?string $model = Material::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-beaker';

    protected static string|\UnitEnum|null $navigationGroup = 'تولید و انبار';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'ماده‌ی اولیه';

    protected static ?string $pluralModelLabel = 'مواد اولیه';

    protected static function viewRoles(): array
    {
        return [Role::Admin, Role::Factory, Role::Production, Role::Warehouse];
    }

    /** تعریف ماده‌ی جدید و ویرایش قیمتش فقط مدیر کل و کارخانه؛ تولید فقط ورود و خروج ثبت می‌کند */
    protected static function editRoles(): array
    {
        return [Role::Admin, Role::Factory];
    }

    protected static function deleteRoles(): array
    {
        return [Role::Admin];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Hidden::make('lock_version')->hiddenOn('create'),
            TextInput::make('name')->label('نام ماده')->required()->unique(ignoreRecord: true)->maxLength(120),
            TextInput::make('unit')->label('واحد')->required()->default('عدد')->maxLength(20),
            TextInput::make('min_stock')->label('حداقل موجودی (هشدار)')->numeric()->minValue(0)->default(0),
            TextInput::make('cost')->label('قیمت هر واحد')->numeric()->minValue(0)->suffix('تومان')
                ->helperText('برای محاسبه‌ی بهای تمام‌شده‌ی سفارش‌ها.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('ماده')->searchable(),
            TextColumn::make('stock')->label('موجودی')->formatStateUsing(fn (Material $r) => Jalali::digits((float) $r->stock) . ' ' . $r->unit)
                ->color(fn (Material $r) => $r->isLow() ? 'danger' : 'success')->weight('bold'),
            TextColumn::make('min_stock')->label('حداقل')->formatStateUsing(fn ($s) => Jalali::digits((float) $s))->toggleable(),
            TextColumn::make('cost')->label('قیمت واحد')->formatStateUsing(fn ($s) => Toman::fmt($s))
                ->visible(fn () => (bool) User::current()?->isManager()),
        ])->filters([
            Filter::make('low')->label('کم‌موجودی')->query(fn (Builder $q) => $q->where('min_stock', '>', 0)->whereColumn('stock', '<=', 'min_stock')),
        ])->recordActions([StockActions::move(), EditAction::make()])->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMaterials::route('/'),
            'create' => Pages\CreateMaterial::route('/create'),
            'edit' => Pages\EditMaterial::route('/{record}/edit'),
        ];
    }
}
