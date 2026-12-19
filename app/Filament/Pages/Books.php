<?php

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Models\Account;
use App\Models\User;
use App\Services\AccountingReportService;
use App\Services\BooksService;
use App\Support\Jalali;
use Filament\Pages\Page;

/** گزارش‌های دفتر: تراز آزمایشی، سود و زیان، ترازنامه، صورت‌حساب. فقط مدیریت حسابداری و مدیر کل. */
class Books extends Page
{
    protected string $view = 'filament.pages.books';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static string|\UnitEnum|null $navigationGroup = 'مالی';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'ترازها و صورت‌های مالی';

    protected static ?string $title = 'ترازها و صورت‌های مالی';

    protected static ?string $slug = 'books';

    public string $report = 'trial';

    public int $year = 0;

    public int $month = 0; // ۰ = کل سال

    public ?int $accountId = null;

    public static function canAccess(): bool
    {
        $u = User::current();

        return $u !== null && $u->active && $u->isRole(Role::Admin, Role::Factory);
    }

    public function mount(): void
    {
        $this->year = AccountingReportService::currentYear();
    }

    /** @return array{0: string, 1: string} بازه‌ی میلادی */
    private function range(): array
    {
        if ($this->month >= 1 && $this->month <= 12) {
            $from = Jalali::toGregorian($this->year, $this->month, 1);
            $days = $this->month <= 6 ? 31 : ($this->month <= 11 ? 30 : 29);
            $to = Jalali::toGregorian($this->year, $this->month, $days);
        } else {
            $from = Jalali::toGregorian($this->year, 1, 1);
            $next = Jalali::toGregorian($this->year + 1, 1, 1);
            $to = \Illuminate\Support\Carbon::create($next[0], $next[1], $next[2])->subDay();
            $to = [(int) $to->format('Y'), (int) $to->format('n'), (int) $to->format('j')];
        }
        $fmt = fn (array $g) => \Illuminate\Support\Carbon::create($g[0], $g[1], $g[2])->toDateString();

        return [$fmt($from), $fmt($to)];
    }

    protected function getViewData(): array
    {
        [$from, $to] = $this->range();
        $d = ['from' => $from, 'to' => $to, 'accounts' => Account::where('is_group', false)->orderBy('code')->get()];
        match ($this->report) {
            'pl' => $d['pl'] = BooksService::profitLoss($from, $to),
            'bs' => $d['bs'] = BooksService::balanceSheet($to),
            'stmt' => $d['stmt'] = $this->accountId ? BooksService::statement(Account::findOrFail($this->accountId), $from, $to) : collect(),
            default => $d['tb'] = BooksService::trialBalance($from, $to),
        };

        return $d;
    }
}
