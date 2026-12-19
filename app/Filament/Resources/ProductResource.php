<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\ProductResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Models\Product;
use App\Models\User;
use App\Support\Jalali;
use App\Support\Toman;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ProductResource extends GuardedResource
{
    protected static ?string $model = Product::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static string|\UnitEnum|null $navigationGroup = 'فروش';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'محصول';

    protected static ?string $pluralModelLabel = 'محصولات و سرویس‌ها';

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
            Hidden::make('lock_version')->hiddenOn('create'),
            Section::make('مشخصات')->columns(2)->schema([
                TextInput::make('name')->label('نام')->required()->maxLength(150),
                Select::make('kind')->label('نوع')->options(['product' => 'محصول', 'bundle' => 'سرویس کامل (چند قطعه‌ای)'])->default('product')->required()->live(),
                Select::make('category_id')->label('دسته')->relationship('category', 'name')->searchable()->preload()
                    ->createOptionForm([TextInput::make('name')->label('نام دسته')->required()]),
                TextInput::make('sku')->label('کد کالا')->maxLength(40)->unique(ignoreRecord: true),
                Textarea::make('description')->label('توضیحات')->rows(3)->columnSpanFull(),
                FileUpload::make('image')->label('تصویر')->image()->directory('products')->disk('public')->imageEditor(),
            ]),
            Section::make('اطلاعات سایت و سئو')->columns(2)->collapsed()->schema([
                TextInput::make('slug')->label('نشانی (slug)')->maxLength(150)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('lead_days')->label('مدت ساخت (روز)')->numeric()->minValue(0),
                TextInput::make('dimensions')->label('ابعاد')->maxLength(120),
                TextInput::make('material')->label('جنس')->maxLength(120),
                TextInput::make('color')->label('رنگ')->maxLength(120),
                Select::make('age_group')->label('گروه سنی')->options(['adult' => 'بزرگسال', 'teen' => 'نوجوان', 'kid' => 'کودک'])->default('adult'),
                TextInput::make('seo_title')->label('عنوان سئو')->maxLength(160),
                Textarea::make('seo_desc')->label('توضیح سئو (متا)')->rows(2)->maxLength(300),
            ]),
            Section::make('اجزای سرویس')->visible(fn (Get $get) => $get('kind') === 'bundle')->schema([
                Repeater::make('components')->label('قطعات')->schema([
                    Select::make('product_id')->label('محصول')->options(fn () => Product::where('kind', 'product')->orderBy('name')->pluck('name', 'id'))->searchable()->required(),
                    TextInput::make('qty')->label('تعداد')->numeric()->minValue(1)->default(1)->required(),
                ])->columns(2)->addActionLabel('افزودن قطعه'),
            ]),
            Section::make('قیمت و موجودی')->columns(2)->schema([
                TextInput::make('price')->label('قیمت فروش')->numeric()->minValue(0)->required()->suffix('تومان'),
                TextInput::make('cost')->label('بهای تمام‌شده')->numeric()->minValue(0)->suffix('تومان')
                    ->helperText('محرمانه؛ فقط مدیر کل و کارخانه می‌بینند.')
                    ->visible(fn () => (bool) User::current()?->isManager()),
                TextInput::make('min_stock')->label('حداقل موجودی (هشدار)')->numeric()->minValue(0)->default(0),
                TextInput::make('stock')->label('موجودی فعلی')->disabled()->dehydrated(false)
                    ->helperText('موجودی فقط از «انبار محصولات» با ثبت ورود و خروج تغییر می‌کند.')->hiddenOn('create'),
            ]),
            Section::make('نمایش')->columns(2)->schema([
                Toggle::make('active')->label('فعال')->default(true),
                Toggle::make('show_on_site')->label('نمایش در سایت')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            ImageColumn::make('image')->label('')->disk('public')->circular(),
            TextColumn::make('name')->label('نام')->searchable()->description(fn (Product $r) => $r->sku),
            TextColumn::make('category.name')->label('دسته')->toggleable(),
            TextColumn::make('kind')->label('نوع')->badge()->formatStateUsing(fn ($s) => $s === 'bundle' ? 'سرویس' : 'محصول')->toggleable(),
            TextColumn::make('price')->label('قیمت')->formatStateUsing(fn ($s) => Toman::fmt($s))->sortable(),
            TextColumn::make('stock')->label('موجودی')->formatStateUsing(fn ($s) => Jalali::digits((float) $s))
                ->color(fn (Product $r) => $r->isLow() ? 'danger' : null),
            TextColumn::make('active')->label('وضعیت')->badge()->formatStateUsing(fn ($s) => $s ? 'فعال' : 'غیرفعال')->color(fn ($s) => $s ? 'success' : 'gray'),
        ])->filters([
            SelectFilter::make('category_id')->label('دسته')->relationship('category', 'name'),
            SelectFilter::make('kind')->label('نوع')->options(['product' => 'محصول', 'bundle' => 'سرویس کامل']),
        ])->recordActions([EditAction::make()])->defaultSort('name');
    }

    public static function canDelete(Model $record): bool
    {
        // محصولی که در سفارش‌ها آمده حذف نمی‌شود (غیرفعالش کنید)
        return parent::canDelete($record) && \App\Models\OrderItem::where('product_id', $record->id)->doesntExist();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
