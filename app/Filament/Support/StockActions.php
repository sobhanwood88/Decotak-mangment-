<?php

namespace App\Filament\Support;

use App\Services\StockService;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

class StockActions
{
    public static function move(): Action
    {
        return Action::make('stockMove')
            ->label('ورود / خروج')
            ->icon('heroicon-o-arrows-up-down')
            ->color('primary')
            ->schema([
                Select::make('direction')->label('نوع حرکت')->options(['in' => 'ورود (اضافه به انبار)', 'out' => 'خروج (کم از انبار)'])->required()->default('in'),
                TextInput::make('qty')->label('مقدار')->numeric()->minValue(0.001)->required(),
                Select::make('reason')->label('علت')->options(StockService::REASONS)->required()->default('purchase'),
                Textarea::make('note')->label('توضیح')->rows(2)->maxLength(200),
            ])
            ->action(function ($record, array $data) {
                try {
                    $m = StockService::move($record, $data['direction'], (float) $data['qty'], $data['reason'], null, $data['note'] ?? null);
                    Notification::make()->title('ثبت شد. موجودی جدید: ' . (float) $m->balance_after)->success()->send();
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }
}
