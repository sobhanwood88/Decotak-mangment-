<?php

namespace App\Filament\Resources;

use App\Enums\OrderSource;
use App\Enums\Role;
use App\Filament\Resources\LedgerEntryResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Models\LedgerEntry;
use App\Support\Jalali;
use App\Support\Toman;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** دفتر کل یکپارچه‌ی کارخانه، نمایشگاه و سایت: فقط‌خواندنی؛ ورودی‌ها خودکار از پرداخت‌ها و هزینه‌ها ساخته می‌شوند. */
class LedgerEntryResource extends GuardedResource
{
    protected static ?string $model = LedgerEntry::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static string|\UnitEnum|null $navigationGroup = 'مالی';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'ردیف دفتر کل';

    protected static ?string $pluralModelLabel = 'دفتر کل';

    protected static function viewRoles(): array
    {
        return [Role::Admin, Role::Factory];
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
            TextColumn::make('entry_date')->label('تاریخ')->formatStateUsing(fn ($s) => Jalali::date($s))->sortable(),
            TextColumn::make('type')->label('نوع')->badge()->formatStateUsing(fn ($s) => $s === 'income' ? 'درآمد' : 'هزینه')->color(fn ($s) => $s === 'income' ? 'success' : 'danger'),
            TextColumn::make('source')->label('منبع')->badge()->formatStateUsing(fn ($s) => $s ? OrderSource::from($s)->getLabel() : 'مشترک'),
            TextColumn::make('description')->label('شرح')->searchable()->wrap(),
            TextColumn::make('amount')->label('مبلغ')->formatStateUsing(fn ($s) => Toman::fmt($s))->sortable()
                ->summarize(Sum::make()->label('جمع صفحه‌ی فیلترشده')->formatStateUsing(fn ($s) => Toman::fmt($s))),
        ])->filters([
            SelectFilter::make('type')->label('نوع')->options(['income' => 'درآمد', 'expense' => 'هزینه']),
            SelectFilter::make('source')->label('منبع')->options(OrderSource::class),
            Filter::make('this_month')->label('این ماه شمسی')->query(function (Builder $q) {
                [$jy, $jm] = Jalali::toJalali((int) today()->format('Y'), (int) today()->format('n'), (int) today()->format('j'));
                $from = Jalali::toGregorian($jy, $jm, 1);
                $next = $jm === 12 ? Jalali::toGregorian($jy + 1, 1, 1) : Jalali::toGregorian($jy, $jm + 1, 1);

                return $q->where('entry_date', '>=', vsprintf('%04d-%02d-%02d', $from))->where('entry_date', '<', vsprintf('%04d-%02d-%02d', $next));
            }),
        ])->defaultSort('entry_date', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListLedgerEntries::route('/')];
    }
}
