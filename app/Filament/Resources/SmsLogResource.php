<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\SmsLogResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Models\SmsLog;
use App\Models\User;
use App\Support\Jalali;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SmsLogResource extends GuardedResource
{
    protected static ?string $model = SmsLog::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-ellipsis';

    protected static string|\UnitEnum|null $navigationGroup = 'مدیریت';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'پیامک';

    protected static ?string $pluralModelLabel = 'پیامک‌های ارسالی';

    protected static function viewRoles(): array
    {
        return [Role::Admin, Role::Factory, Role::Sales];
    }

    /** مدیر فروش فقط پیامک‌های خودش را می‌بیند */
    public static function getEloquentQuery(): Builder
    {
        $q = parent::getEloquentQuery();
        $u = User::current();

        return $u && $u->isRole(Role::Sales) ? $q->where('user_id', $u->id) : $q;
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
            TextColumn::make('created_at')->label('زمان')->formatStateUsing(fn ($s) => Jalali::dateTime($s))->sortable(),
            TextColumn::make('to')->label('گیرنده')->searchable(),
            TextColumn::make('text')->label('متن')->limit(70)->tooltip(fn (SmsLog $r) => $r->text)->wrap(),
            TextColumn::make('status')->label('وضعیت')->badge()
                ->formatStateUsing(fn ($s) => ['sent' => 'ارسال شد', 'failed' => 'ناموفق', 'skipped' => 'ارسال نشد'][$s] ?? $s)
                ->color(fn ($s) => ['sent' => 'success', 'failed' => 'danger', 'skipped' => 'warning'][$s] ?? 'gray'),
            TextColumn::make('detail')->label('علت')->toggleable(),
            TextColumn::make('order.number')->label('سفارش'),
        ])->filters([
            SelectFilter::make('status')->label('وضعیت')->options(['sent' => 'ارسال شد', 'failed' => 'ناموفق', 'skipped' => 'ارسال نشد']),
        ])->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSmsLogs::route('/')];
    }
}
