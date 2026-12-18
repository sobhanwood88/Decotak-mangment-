<?php

namespace App\Filament\Resources\MaterialResource\Pages;

use App\Filament\Resources\MaterialResource;
use App\Filament\Concerns\LocksOnEdit;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMaterial extends EditRecord
{
    use LocksOnEdit;

    protected static string $resource = MaterialResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
