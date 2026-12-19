<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\SiteSettingResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Models\SiteSetting;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** تنظیمات و متن‌های سایت (تلفن، آدرس، هزینه‌ی ارسال، شعار …)؛ فقط مدیر کل. */
class SiteSettingResource extends GuardedResource
{
    protected static ?string $model = SiteSetting::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static string|\UnitEnum|null $navigationGroup = 'مدیریت';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'تنظیم';

    protected static ?string $pluralModelLabel = 'تنظیمات سایت';

    protected static function viewRoles(): array
    {
        return [Role::Admin];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('key')->label('کلید')->required()->maxLength(80)->unique(ignoreRecord: true)->extraInputAttributes(['dir' => 'ltr'])
                ->disabled(fn (?Model $record) => $record !== null)->dehydrated(),
            Textarea::make('value')->label('مقدار')->rows(4),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('key')->label('تنظیم')->formatStateUsing(fn ($s) => SiteSetting::LABELS[$s] ?? $s)->description(fn (SiteSetting $r) => $r->key)->searchable(),
            TextColumn::make('value')->label('مقدار')->limit(80)->wrap(),
        ])->recordActions([EditAction::make(), DeleteAction::make()])->defaultSort('key');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSiteSettings::route('/')];
    }
}
