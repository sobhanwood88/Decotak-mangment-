<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\ProductCategoryResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Models\ProductCategory;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProductCategoryResource extends GuardedResource
{
    protected static ?string $model = ProductCategory::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static string|\UnitEnum|null $navigationGroup = 'فروش';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'دسته';

    protected static ?string $pluralModelLabel = 'دسته‌های محصول';

    protected static function viewRoles(): array
    {
        return [Role::Admin, Role::Factory, Role::Sales];
    }

    protected static function deleteRoles(): array
    {
        return [Role::Admin, Role::Factory];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('نام دسته')->required()->maxLength(80),
            TextInput::make('sort')->label('ترتیب نمایش')->numeric()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('دسته')->searchable(),
            TextColumn::make('products_count')->label('تعداد محصول')->counts('products'),
        ])->defaultSort('sort')->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProductCategorys::route('/'),
            'create' => Pages\CreateProductCategory::route('/create'),
            'edit' => Pages\EditProductCategory::route('/{record}/edit'),
        ];
    }
}
