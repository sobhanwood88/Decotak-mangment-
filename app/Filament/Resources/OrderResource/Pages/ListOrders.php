<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Enums\Role;
use App\Filament\Resources\OrderResource;
use App\Models\User;
use App\Services\SiteImporter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncSite')->label('همگام‌سازی با سایت')->icon('heroicon-o-arrow-path')->color('gray')
                ->visible(fn () => (bool) User::current()?->isRole(Role::Admin, Role::Factory))
                ->action(function () {
                    $file = SiteImporter::locate(null);
                    $db = $file ? json_decode((string) file_get_contents($file), true) : null;
                    if (! is_array($db)) {
                        Notification::make()->title('اطلاعات سایت خوانده نشد (SITE_DB_PATH یا مسیر decotak-data).')->danger()->send();

                        return;
                    }
                    $r = (new SiteImporter(false, true, true))->run($db);
                    Notification::make()->title("همگام شد: {$r['orders']} سفارش تازه، {$r['repaired']} سفارش به‌روز")->success()->send();
                }),
            CreateAction::make()->label('ثبت سفارش جدید'),
        ];
    }
}
