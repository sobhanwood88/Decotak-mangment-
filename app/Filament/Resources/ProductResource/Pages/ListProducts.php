<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\PriceService;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('priceIncrease')
                ->label('افزایش قیمت (ماهانه / سالانه)')
                ->icon('heroicon-o-arrow-trending-up')
                ->color('warning')
                ->visible(fn () => (bool) User::current()?->isManager())
                ->modalDescription('قیمت فروش محصولات به درصد انتخابی تغییر می‌کند و قیمت قدیم و جدید هر محصول در تاریخچه می‌ماند.')
                ->schema([
                    TextInput::make('percent')->label('درصد افزایش')->numeric()->required()->suffix('٪')->minValue(-50)->maxValue(200),
                    Select::make('period')->label('نوع افزایش')->options(['monthly' => 'ماهانه', 'yearly' => 'سالانه', 'manual' => 'دستی'])->default('monthly')->required(),
                    Select::make('scope')->label('شامل')->options(['all' => 'همه‌ی محصولات', 'category' => 'یک دسته'])->default('all')->required()->live(),
                    Select::make('category_id')->label('دسته')->options(fn () => ProductCategory::pluck('name', 'id'))
                        ->visible(fn (Get $get) => $get('scope') === 'category')->required(fn (Get $get) => $get('scope') === 'category'),
                    Select::make('round')->label('گرد کردن به')->options([1 => 'بدون گرد کردن', 1000 => 'هزار تومان', 10000 => 'ده هزار تومان', 100000 => 'صد هزار تومان'])->default(1000)->required(),
                    TextInput::make('note')->label('توضیح')->maxLength(150),
                ])
                ->requiresConfirmation()
                ->action(function (array $data) {
                    try {
                        $adj = PriceService::apply((float) $data['percent'], $data['scope'], $data['category_id'] ?? null, $data['period'], User::current(), $data['note'] ?? null, (int) $data['round']);
                        Notification::make()->title('قیمت ' . $adj->items()->count() . ' محصول تغییر کرد')->success()->send();
                    } catch (DomainException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
            CreateAction::make(),
        ];
    }
}
