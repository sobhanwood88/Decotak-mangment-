<?php

namespace App\Filament\Resources\JournalEntryResource\Pages;

use App\Filament\Resources\JournalEntryResource;
use App\Filament\Support\JalaliInput;
use App\Models\Account;
use App\Services\JournalService;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListJournalEntries extends ListRecords
{
    protected static string $resource = JournalEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newEntry')
                ->label('سند دستی جدید')
                ->icon('heroicon-o-plus')
                ->modalWidth('4xl')
                ->modalDescription('جمع بدهکار باید با جمع بستانکار برابر باشد. سند قطعی ویرایش و حذف نمی‌شود؛ اصلاح با سند اصلاحی است.')
                ->schema([
                    JalaliInput::make('entry_date')->label('تاریخ سند')->required()->default(fn () => \App\Support\Jalali::date(today(), false)),
                    TextInput::make('description')->label('شرح سند')->required()->maxLength(250),
                    Repeater::make('lines')->label('ردیف‌ها')->minItems(2)->defaultItems(2)->addActionLabel('افزودن ردیف')->schema([
                        Select::make('account')->label('حساب')->required()->searchable()
                            ->options(fn () => Account::where('is_group', false)->where('active', true)->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->label()])),
                        TextInput::make('debit')->label('بدهکار (تومان)')->numeric()->minValue(0)->default(0),
                        TextInput::make('credit')->label('بستانکار (تومان)')->numeric()->minValue(0)->default(0),
                        TextInput::make('memo')->label('توضیح ردیف')->maxLength(150),
                    ])->columns(4),
                ])
                ->action(function (array $data) {
                    try {
                        $e = JournalService::post($data['entry_date'], $data['description'], collect($data['lines'])->map(fn ($l) => [
                            'account' => (int) $l['account'], 'debit' => (int) ($l['debit'] ?? 0), 'credit' => (int) ($l['credit'] ?? 0), 'memo' => $l['memo'] ?? null,
                        ])->all(), 'manual');
                        Notification::make()->title('سند ' . $e->number . ' ثبت شد')->success()->send();
                    } catch (DomainException $ex) {
                        Notification::make()->title($ex->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
