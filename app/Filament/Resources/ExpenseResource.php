<?php

namespace App\Filament\Resources;

use App\Enums\ExpenseCategory;
use App\Enums\OrderSource;
use App\Enums\Role;
use App\Filament\Resources\ExpenseResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Filament\Support\JalaliInput;
use App\Models\Expense;
use App\Support\Jalali;
use App\Support\Toman;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ExpenseResource extends GuardedResource
{
    protected static ?string $model = Expense::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static string|\UnitEnum|null $navigationGroup = 'مالی';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'هزینه';

    protected static ?string $pluralModelLabel = 'هزینه‌ها';

    protected static function viewRoles(): array
    {
        return [Role::Admin, Role::Factory];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('category')->label('نوع هزینه')->options(ExpenseCategory::class)->required(),
            Select::make('source')->label('مربوط به')->options(OrderSource::class)->placeholder('مشترک (همه‌ی بخش‌ها)')
                ->helperText('کارخانه، نمایشگاه، سایت، یا خالی برای هزینه‌ی مشترک'),
            TextInput::make('amount')->label('مبلغ')->numeric()->minValue(1)->required()->suffix('تومان'),
            JalaliInput::make('spent_on')->label('تاریخ')->required()->default(fn () => today()->toDateString()),
            TextInput::make('description')->label('شرح')->maxLength(200)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('spent_on')->label('تاریخ')->formatStateUsing(fn ($s) => Jalali::date($s))->sortable(),
            TextColumn::make('category')->label('نوع')->badge(),
            TextColumn::make('source')->label('مربوط به')->badge()->placeholder('مشترک'),
            TextColumn::make('description')->label('شرح')->limit(40),
            TextColumn::make('amount')->label('مبلغ')->formatStateUsing(fn ($s) => Toman::fmt($s))
                ->summarize(Sum::make()->label('جمع')->formatStateUsing(fn ($s) => Toman::fmt($s))),
        ])->filters([
            SelectFilter::make('category')->label('نوع')->options(ExpenseCategory::class),
            SelectFilter::make('source')->label('مربوط به')->options(OrderSource::class),
        ])->recordActions([EditAction::make()])->defaultSort('spent_on', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListExpenses::route('/'),
            'create' => Pages\CreateExpense::route('/create'),
            'edit' => Pages\EditExpense::route('/{record}/edit'),
        ];
    }
}
