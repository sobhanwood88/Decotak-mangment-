<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Enums\Role;
use App\Filament\Concerns\LocksOnEdit;
use App\Filament\Resources\OrderResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditOrder extends EditRecord
{
    use LocksOnEdit;

    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    /** فروشنده حتی با دستکاری درخواست نمی‌تواند ارجاع و رهگیری را عوض کند */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (User::current()?->isRole(Role::Sales)) {
            unset($data['sales_user_id'], $data['production_user_id'], $data['tracking_code']);
        }

        return $data;
    }

    protected function afterSave(): void
    {
        $this->record->refresh()->recalc();
    }
}
