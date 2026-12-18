<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\CustomerResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Filament\Support\JalaliInput;
use App\Models\Customer;
use App\Models\User;
use App\Services\SmsService;
use App\Support\Jalali;
use App\Support\Toman;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CustomerResource extends GuardedResource
{
    protected static ?string $model = Customer::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|\UnitEnum|null $navigationGroup = 'فروش';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'مشتری';

    protected static ?string $pluralModelLabel = 'مشتریان';

    protected static function viewRoles(): array
    {
        return [Role::Admin, Role::Factory, Role::Sales];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(User::current());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('مشخصات')->columns(2)->schema([
                TextInput::make('name')->label('نام مشتری')->required()->maxLength(120),
                TextInput::make('phone')->label('موبایل')->tel()->maxLength(15)->unique(ignoreRecord: true)
                    ->helperText('برای ارسال پیامک. مثل 09121234567'),
                TextInput::make('email')->label('ایمیل')->email()->maxLength(120),
                Select::make('assigned_user_id')->label('مسئول فروش')
                    ->options(fn () => User::where('role', Role::Sales->value)->where('active', true)->pluck('name', 'id'))
                    ->visible(fn () => (bool) User::current()?->isManager()),
                Textarea::make('address')->label('نشانی')->rows(2)->columnSpanFull(),
            ]),
            Section::make('پیگیری')->columns(2)->schema([
                JalaliInput::make('follow_up_on')->label('تاریخ پیگیری بعدی'),
                TextInput::make('follow_up_note')->label('موضوع پیگیری')->maxLength(150),
                Textarea::make('note')->label('یادداشت')->rows(2)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('نام')->searchable(),
            TextColumn::make('phone')->label('موبایل')->searchable()->copyable(),
            TextColumn::make('orders_count')->label('سفارش‌ها')->counts('orders')->formatStateUsing(fn ($s) => Jalali::digits($s)),
            TextColumn::make('lifetime_spent')->label('مجموع خرید')->formatStateUsing(fn ($s) => Toman::fmt($s)),
            TextColumn::make('follow_up_on')->label('پیگیری')
                ->formatStateUsing(fn ($state) => Jalali::date($state))
                ->color(fn (Customer $r) => $r->follow_up_on && $r->follow_up_on->lte(today()) ? 'danger' : null),
            TextColumn::make('assignedUser.name')->label('مسئول')->visible(fn () => (bool) User::current()?->isManager()),
        ])->filters([
            Filter::make('due')->label('پیگیری‌های امروز و عقب‌افتاده')
                ->query(fn (Builder $q) => $q->whereNotNull('follow_up_on')->whereDate('follow_up_on', '<=', today())),
        ])->recordActions([
            EditAction::make(),
            Action::make('sms')->label('پیامک')->icon('heroicon-o-chat-bubble-left-right')->color('info')
                ->schema([Textarea::make('text')->label('متن پیامک')->required()->maxLength(300)->rows(3)])
                ->action(function (Customer $record, array $data) {
                    $log = SmsService::send($record->phone, $data['text']);
                    $n = Notification::make()->title($log->status === 'sent' ? 'پیامک ارسال شد' : 'ارسال نشد: ' . $log->detail);
                    $log->status === 'sent' ? $n->success() : $n->warning();
                    $n->send();
                }),
        ])->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomers::route('/'),
            'create' => Pages\CreateCustomer::route('/create'),
            'edit' => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }
}
