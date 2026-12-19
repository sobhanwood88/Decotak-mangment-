<?php

namespace App\Filament\Resources\OrderResource\RelationManagers;

use App\Models\OrderStatusLog;
use App\Support\Jalali;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** روند و تاریخچه‌ی سفارش: هر مرحله با تاریخ و ساعت دقیق و نام انجام‌دهنده (فقط خواندنی). */
class StatusLogsRelationManager extends RelationManager
{
    protected static string $relationship = 'statusLogs';

    protected static ?string $title = 'روند و تاریخچه‌ی سفارش';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('تاریخ و ساعت')->formatStateUsing(fn ($s) => Jalali::digits(Jalali::dateTime($s)))->sortable(),
            TextColumn::make('label')->label('رویداد')->state(fn (OrderStatusLog $r) => $r->label())->wrap(),
            TextColumn::make('note')->label('توضیح')->state(fn (OrderStatusLog $r) => $r->to_status !== null ? $r->note : null)->wrap(),
            TextColumn::make('user.name')->label('انجام‌دهنده')->placeholder('سیستم / مشتری'),
        ])->defaultSort('created_at', 'desc')->paginated(false);
    }
}
