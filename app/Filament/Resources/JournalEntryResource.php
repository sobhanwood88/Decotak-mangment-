<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\JournalEntryResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Models\JournalEntry;
use App\Services\JournalService;
use App\Support\Jalali;
use App\Support\Toman;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** دفتر روزنامه (اسناد حسابداری): فقط‌خواندنی؛ سند دستی و سند اصلاحی با دکمه‌های بالای صفحه و ردیف. */
class JournalEntryResource extends GuardedResource
{
    protected static ?string $model = JournalEntry::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|\UnitEnum|null $navigationGroup = 'مالی';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'سند حسابداری';

    protected static ?string $pluralModelLabel = 'دفتر روزنامه (اسناد)';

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
        return $table->modifyQueryUsing(fn ($query) => $query->withSum('lines', 'debit')->with('creator'))->columns([
            TextColumn::make('number')->label('شماره سند')->searchable()->sortable(),
            TextColumn::make('entry_date')->label('تاریخ')->formatStateUsing(fn ($s) => Jalali::date($s))->sortable(),
            TextColumn::make('description')->label('شرح')->searchable()->wrap(),
            TextColumn::make('lines_sum_debit')->label('مبلغ سند')->formatStateUsing(fn ($s) => Toman::fmt($s)),
            TextColumn::make('status')->label('وضعیت')->badge()->state(fn (JournalEntry $r) => $r->reverses_id ? 'سند اصلاحی' : ($r->isReversed() ? 'اصلاح‌شده' : 'قطعی'))
                ->color(fn ($s) => match ($s) { 'سند اصلاحی' => 'warning', 'اصلاح‌شده' => 'gray', default => 'success' }),
            TextColumn::make('source_type')->label('منشأ')->formatStateUsing(fn ($s) => match ($s) { 'payment' => 'دریافت', 'expense' => 'هزینه', 'cheque' => 'چک', 'reversal' => 'اصلاحی', default => 'دستی' }),
            TextColumn::make('creator.name')->label('ثبت‌کننده')->toggleable(),
        ])->filters([
            SelectFilter::make('source_type')->label('منشأ')->options(['payment' => 'دریافت', 'expense' => 'هزینه', 'cheque' => 'چک', 'reversal' => 'اصلاحی', 'manual' => 'دستی']),
        ])->recordActions([
            Action::make('lines')->label('ریز سند')->icon('heroicon-o-list-bullet')->color('gray')
                ->modalHeading(fn (JournalEntry $r) => 'ریز سند ' . $r->number)
                ->modalContent(fn (JournalEntry $r) => view('filament.journal-lines', ['e' => $r->load('lines.account')]))
                ->modalSubmitAction(false)->modalCancelActionLabel('بستن'),
            Action::make('reverse')->label('سند اصلاحی')->icon('heroicon-o-arrow-uturn-left')->color('warning')
                ->visible(fn (JournalEntry $r) => $r->source_type === 'manual' && ! $r->isReversed() && ! $r->reverses_id)
                ->modalDescription('یک سند برعکس با همین مبلغ‌ها صادر می‌شود و سند اصلی «اصلاح‌شده» می‌ماند. سند اصلی حذف نمی‌شود.')
                ->schema([Textarea::make('reason')->label('دلیل اصلاح')->required()->maxLength(200)->rows(2)])
                ->action(function (JournalEntry $r, array $data) {
                    try {
                        $x = JournalService::reverse($r, $data['reason']);
                        Notification::make()->title('سند اصلاحی ' . $x->number . ' صادر شد')->success()->send();
                    } catch (DomainException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
        ])->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListJournalEntries::route('/')];
    }
}
