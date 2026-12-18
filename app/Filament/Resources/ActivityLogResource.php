<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\ActivityLogResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Models\ActivityLog;
use App\Support\Jalali;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ActivityLogResource extends GuardedResource
{
    protected static ?string $model = ActivityLog::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static string|\UnitEnum|null $navigationGroup = 'مدیریت';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'رویداد';

    protected static ?string $pluralModelLabel = 'گزارش فعالیت‌ها';

    protected static function viewRoles(): array
    {
        return [Role::Admin];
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
        $fmt = fn ($v) => $v ? collect($v)->map(fn ($x, $k) => $k . ': ' . (is_scalar($x) || $x === null ? (string) $x : json_encode($x, JSON_UNESCAPED_UNICODE)))->join(' | ') : '';

        return $table->columns([
            TextColumn::make('created_at')->label('زمان')->formatStateUsing(fn ($s) => Jalali::dateTime($s))->sortable(),
            TextColumn::make('user.name')->label('کارمند')->placeholder('سیستم')->searchable(),
            TextColumn::make('action')->label('عمل')->badge()->formatStateUsing(fn ($s) => ['created' => 'ایجاد', 'updated' => 'ویرایش', 'deleted' => 'حذف', 'custom' => 'عملیات'][$s] ?? $s),
            TextColumn::make('subject_type')->label('مورد')->formatStateUsing(fn ($s, ActivityLog $r) => $s . ' #' . $r->subject_id),
            TextColumn::make('summary')->label('خلاصه')->wrap(),
            TextColumn::make('old')->label('قبل')->formatStateUsing($fmt)->limit(80)->tooltip(fn (ActivityLog $r) => $fmt($r->old))->toggleable(),
            TextColumn::make('new')->label('بعد')->formatStateUsing($fmt)->limit(80)->tooltip(fn (ActivityLog $r) => $fmt($r->new))->toggleable(),
        ])->filters([
            SelectFilter::make('action')->label('عمل')->options(['created' => 'ایجاد', 'updated' => 'ویرایش', 'deleted' => 'حذف', 'custom' => 'عملیات']),
            SelectFilter::make('subject_type')->label('مورد')->options(fn () => ActivityLog::query()->distinct()->pluck('subject_type', 'subject_type')->filter()->all()),
            SelectFilter::make('user_id')->label('کارمند')->relationship('user', 'name'),
        ])->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListActivityLogs::route('/')];
    }
}
