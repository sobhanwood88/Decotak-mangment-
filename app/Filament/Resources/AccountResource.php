<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\AccountResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Models\Account;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** کدینگ حساب‌ها؛ فقط مدیریت حسابداری و مدیر کل. حسابی که سند دارد حذف نمی‌شود و کد و نوعش عوض نمی‌شود. */
class AccountResource extends GuardedResource
{
    protected static ?string $model = Account::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static string|\UnitEnum|null $navigationGroup = 'مالی';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'حساب';

    protected static ?string $pluralModelLabel = 'کدینگ حساب‌ها';

    protected static function viewRoles(): array
    {
        return [Role::Admin, Role::Factory];
    }

    public static function canDelete(Model $record): bool
    {
        return parent::canDelete($record) && $record->lines()->doesntExist() && Account::where('parent_id', $record->id)->doesntExist();
    }

    protected static function deleteRoles(): array
    {
        return [Role::Admin, Role::Factory];
    }

    public static function form(Schema $schema): Schema
    {
        $locked = fn (?Model $record) => $record && $record->lines()->exists();

        return $schema->components([
            TextInput::make('code')->label('کد حساب')->required()->maxLength(12)->unique(ignoreRecord: true)->extraInputAttributes(['dir' => 'ltr'])->disabled($locked),
            TextInput::make('name')->label('نام حساب')->required()->maxLength(120),
            Select::make('type')->label('نوع')->options(Account::TYPES)->required()->disabled($locked),
            Select::make('parent_id')->label('زیرمجموعه‌ی گروه')->options(fn () => Account::where('is_group', true)->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->label()])),
            Toggle::make('is_group')->label('حساب گروه (سند نمی‌پذیرد)')->disabled($locked),
            Toggle::make('active')->label('فعال')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('code')->label('کد')->sortable()->searchable(),
            TextColumn::make('name')->label('نام حساب')->searchable(),
            TextColumn::make('type')->label('نوع')->badge()->formatStateUsing(fn ($s) => Account::TYPES[$s] ?? $s),
            IconColumn::make('is_group')->label('گروه')->boolean(),
            IconColumn::make('active')->label('فعال')->boolean(),
        ])->filters([SelectFilter::make('type')->label('نوع')->options(Account::TYPES)])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->defaultSort('code');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAccounts::route('/')];
    }
}
