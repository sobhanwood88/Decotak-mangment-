<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\ChequeResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Filament\Support\JalaliInput;
use App\Models\Cheque;
use App\Services\JournalService;
use App\Support\Jalali;
use App\Support\Toman;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** چک‌های دریافتی و پرداختی: پیگیری سررسید و وصول. چک دریافتیِ مربوط به پرداخت سفارش، با وصول، سند بانک می‌خورد؛ برگشت، سند دریافت را اصلاح می‌کند. */
class ChequeResource extends GuardedResource
{
    protected static ?string $model = Cheque::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|\UnitEnum|null $navigationGroup = 'مالی';

    protected static ?int $navigationSort = 6;

    protected static ?string $modelLabel = 'چک';

    protected static ?string $pluralModelLabel = 'چک‌ها';

    protected static function viewRoles(): array
    {
        return [Role::Admin, Role::Factory];
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return parent::canEdit($record) && $record->status === 'pending' && ! $record->payment_id;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Cheque::where('status', 'pending')->whereDate('due_on', '<=', today()->addDays(3))->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'چک‌های سررسیدشده یا نزدیک به سررسید (۳ روز)';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('direction')->label('نوع')->options(['received' => 'دریافتی', 'issued' => 'پرداختی'])->default('received')->required(),
            TextInput::make('number')->label('شماره‌ی چک')->required()->maxLength(40),
            TextInput::make('bank')->label('بانک')->maxLength(60),
            TextInput::make('party')->label('صاحب چک / گیرنده')->maxLength(100),
            TextInput::make('amount')->label('مبلغ')->numeric()->required()->minValue(1)->suffix('تومان'),
            JalaliInput::make('due_on')->label('تاریخ سررسید')->required(),
            TextInput::make('note')->label('توضیح')->maxLength(200),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('number')->label('شماره')->searchable(),
            TextColumn::make('direction')->label('نوع')->badge()->formatStateUsing(fn ($s) => $s === 'received' ? 'دریافتی' : 'پرداختی')->color(fn ($s) => $s === 'received' ? 'success' : 'warning'),
            TextColumn::make('party')->label('طرف حساب')->searchable(),
            TextColumn::make('bank')->label('بانک'),
            TextColumn::make('amount')->label('مبلغ')->formatStateUsing(fn ($s) => Toman::fmt($s))->sortable(),
            TextColumn::make('due_on')->label('سررسید')->formatStateUsing(fn ($s) => Jalali::date($s))->sortable()
                ->color(fn (Cheque $r) => $r->isOverdue() ? 'danger' : null),
            TextColumn::make('status')->label('وضعیت')->badge()->formatStateUsing(fn ($s) => Cheque::STATUSES[$s] ?? $s)
                ->color(fn ($s) => match ($s) { 'cleared' => 'success', 'bounced' => 'danger', default => 'warning' }),
            TextColumn::make('order.number')->label('سفارش'),
        ])->filters([
            SelectFilter::make('status')->label('وضعیت')->options(Cheque::STATUSES),
            SelectFilter::make('direction')->label('نوع')->options(['received' => 'دریافتی', 'issued' => 'پرداختی']),
            Filter::make('overdue')->label('سررسید گذشته')->query(fn (Builder $q) => $q->where('status', 'pending')->whereDate('due_on', '<', today())),
        ])->recordActions([
            Action::make('clear')->label('وصول شد')->icon('heroicon-o-check-circle')->color('success')->requiresConfirmation()
                ->visible(fn (Cheque $r) => $r->status === 'pending')
                ->action(fn (Cheque $r) => self::run(fn () => JournalService::clearCheque($r), 'چک وصول شد')),
            Action::make('bounce')->label('برگشت خورد')->icon('heroicon-o-x-circle')->color('danger')->requiresConfirmation()
                ->modalDescription('اگر این چک مربوط به پرداخت یک سفارش باشد، آن پرداخت «برگشتی» و سند دریافتش اصلاح می‌شود.')
                ->visible(fn (Cheque $r) => $r->status === 'pending')
                ->action(fn (Cheque $r) => self::run(fn () => JournalService::bounceCheque($r), 'چک برگشتی ثبت شد')),
            EditAction::make(),
        ])->defaultSort('due_on');
    }

    private static function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->title($ok)->success()->send();
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageCheques::route('/')];
    }
}
