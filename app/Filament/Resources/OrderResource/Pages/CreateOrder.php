<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Enums\Role;
use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;

class CreateOrder extends CreateRecord
{
    protected static string $resource = OrderResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $u = User::current();
        unset($data['lock_version']);
        $data['created_by'] = $u?->id;
        if ($u && $u->isRole(Role::Sales)) {
            $data['sales_user_id'] = $u->id; // فروشنده نمی‌تواند سفارش را به دیگری بدهد
            unset($data['production_user_id']);
        }
        if (blank($data['number'] ?? null)) {
            $data['number'] = Order::nextNumber();
        }
        $data['status'] = 0;

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->record->recalc();
    }
}
