<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Filament\Resources\CustomerResource;
use App\Enums\Role;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;

class CreateCustomer extends CreateRecord
{
    protected static string $resource = CustomerResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $u = User::current();
        if ($u && $u->isRole(Role::Sales)) {
            $data['assigned_user_id'] = $u->id;
        }

        return $data;
    }
}
