<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\UserResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Models\User;
use App\Services\SmsService;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class UserResource extends GuardedResource
{
    protected static ?string $model = User::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|\UnitEnum|null $navigationGroup = 'مدیریت';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'کارمند';

    protected static ?string $pluralModelLabel = 'کارکنان';

    protected static function viewRoles(): array
    {
        return [Role::Admin];
    }

    /** حساب خود مدیر قابل حذف نیست و آخرین مدیر کل هم نباید حذف شود */
    public static function canDelete(Model $record): bool
    {
        if (! parent::canDelete($record)) {
            return false;
        }

        return $record->getKey() !== auth()->id()
            && ! ($record->role === Role::Admin && User::where('role', Role::Admin->value)->count() <= 1);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('حساب کارمند')->columns(2)->schema([
                TextInput::make('name')->label('نام و نام خانوادگی')->required()->maxLength(120),
                TextInput::make('phone')->label('شماره‌ی موبایل (نام کاربری ورود)')->tel()->required()->maxLength(15)
                    ->extraInputAttributes(['dir' => 'ltr'])
                    ->dehydrateStateUsing(fn ($state) => SmsService::normalize($state))
                    ->rule(fn (?Model $record) => function (string $attribute, $value, \Closure $fail) use ($record) {
                        $n = SmsService::normalize((string) $value);
                        if (! $n) {
                            $fail('شماره‌ی موبایل معتبر نیست (مثل ۰۹۱۲۱۲۳۴۵۶۷).');
                        } elseif (User::where('phone', $n)->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))->exists()) {
                            $fail('این شماره برای کارمند دیگری ثبت شده است.');
                        }
                    })
                    ->helperText('ورود با همین شماره است. در اولین ورود، کد تأیید به این شماره پیامک می‌شود.'),
                TextInput::make('email')->label('ایمیل (اختیاری)')->email()->nullable()->unique(ignoreRecord: true),
                Select::make('role')->label('نقش و سطح دسترسی')->options(Role::class)->required(),
                TextInput::make('password')->label('رمز عبور')->password()->revealable()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn ($state) => filled($state))
                    ->minLength(10)
                    ->helperText('حداقل ۱۰ نویسه. هنگام ویرایش، خالی بگذارید تا رمز عوض نشود.'),
                Toggle::make('active')->label('حساب فعال است')->default(true)
                    ->helperText('با غیرفعال کردن، کارمند دیگر نمی‌تواند وارد شود.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('نام')->searchable(),
            TextColumn::make('phone')->label('موبایل (نام کاربری)')->searchable(),
            TextColumn::make('role')->label('نقش')->badge(),
            IconColumn::make('phone_verified_at')->label('موبایل تأییدشده')->boolean()->state(fn (User $r) => (bool) $r->phone_verified_at),
            IconColumn::make('active')->label('فعال')->boolean(),
        ])->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
