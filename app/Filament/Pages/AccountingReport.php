<?php

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Models\User;
use App\Services\AccountingReportService;
use Filament\Pages\Page;

class AccountingReport extends Page
{
    protected string $view = 'filament.pages.accounting-report';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static string|\UnitEnum|null $navigationGroup = 'مالی';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'گزارش حسابداری';

    protected static ?string $title = 'گزارش حسابداری کارخانه';

    public int $year = 0;

    public static function canAccess(): bool
    {
        $u = User::current();

        return $u !== null && $u->active && $u->isRole(Role::Admin, Role::Factory);
    }

    public function mount(): void
    {
        $this->year = AccountingReportService::currentYear();
    }

    protected function getViewData(): array
    {
        $rows = AccountingReportService::bySource($this->year);

        return [
            'rows' => $rows,
            'totals' => AccountingReportService::totals($rows),
            'monthly' => AccountingReportService::monthly($this->year),
            'receivables' => AccountingReportService::receivables(),
            'overdue' => AccountingReportService::overduePayments(),
            'priceChanges' => AccountingReportService::priceChanges(),
            'years' => range(AccountingReportService::currentYear(), AccountingReportService::currentYear() - 5),
        ];
    }
}
