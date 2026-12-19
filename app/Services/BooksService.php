<?php

namespace App\Services;

use App\Models\Account;
use App\Models\JournalLine;
use Illuminate\Support\Collection;

/** تراز آزمایشی، سود و زیان و ترازنامه از روی اسناد قطعی (اسناد اصلاحی هم محاسبه می‌شوند، پس مانده‌ها همیشه درست‌اند). */
class BooksService
{
    /** @return Collection<int, array{account: Account, debit: int, credit: int, balance: int}> balance = بدهکار − بستانکار */
    public static function trialBalance(?string $from = null, ?string $to = null): Collection
    {
        $sums = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->when($from, fn ($q) => $q->where('journal_entries.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('journal_entries.entry_date', '<=', $to))
            ->selectRaw('journal_lines.account_id, SUM(journal_lines.debit) as d, SUM(journal_lines.credit) as c')
            ->groupBy('journal_lines.account_id')->get()->keyBy('account_id');

        return Account::where('is_group', false)->orderBy('code')->get()->map(function (Account $a) use ($sums) {
            $d = (int) ($sums[$a->id]->d ?? 0);
            $c = (int) ($sums[$a->id]->c ?? 0);

            return ['account' => $a, 'debit' => $d, 'credit' => $c, 'balance' => $d - $c];
        })->filter(fn ($r) => $r['debit'] || $r['credit'])->values();
    }

    /** @return array{revenue: int, expense: int, profit: int, revenues: Collection, expenses: Collection} */
    public static function profitLoss(?string $from = null, ?string $to = null): array
    {
        $tb = self::trialBalance($from, $to);
        $rev = $tb->filter(fn ($r) => $r['account']->type === 'revenue')->map(fn ($r) => ['account' => $r['account'], 'amount' => -$r['balance']])->values();
        $exp = $tb->filter(fn ($r) => $r['account']->type === 'expense')->map(fn ($r) => ['account' => $r['account'], 'amount' => $r['balance']])->values();

        return ['revenue' => (int) $rev->sum('amount'), 'expense' => (int) $exp->sum('amount'), 'profit' => (int) ($rev->sum('amount') - $exp->sum('amount')), 'revenues' => $rev, 'expenses' => $exp];
    }

    /** ترازنامه تا یک تاریخ؛ سود و زیان دوره به حقوق صاحبان سهام اضافه می‌شود تا معادله‌ی حسابداری برقرار بماند. */
    public static function balanceSheet(?string $to = null): array
    {
        $tb = self::trialBalance(null, $to);
        $sum = fn (string $type, int $sign) => $tb->filter(fn ($r) => $r['account']->type === $type)->map(fn ($r) => ['account' => $r['account'], 'amount' => $sign * $r['balance']])->values();
        $assets = $sum('asset', 1);
        $liab = $sum('liability', -1);
        $equity = $sum('equity', -1);
        $pl = self::profitLoss(null, $to)['profit'];

        return [
            'assets' => $assets, 'liabilities' => $liab, 'equity' => $equity, 'retained' => $pl,
            'total_assets' => (int) $assets->sum('amount'),
            'total_liab_equity' => (int) ($liab->sum('amount') + $equity->sum('amount') + $pl),
        ];
    }

    /** صورت‌حساب یک حساب با مانده‌ی جاری */
    public static function statement(Account $a, ?string $from = null, ?string $to = null): Collection
    {
        $bal = 0;

        return JournalLine::query()->with('entry')->where('account_id', $a->id)
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->when($from, fn ($q) => $q->where('journal_entries.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('journal_entries.entry_date', '<=', $to))
            ->orderBy('journal_entries.entry_date')->orderBy('journal_lines.id')->select('journal_lines.*')->get()
            ->map(function (JournalLine $l) use (&$bal) {
                $bal += $l->debit - $l->credit;

                return ['line' => $l, 'balance' => $bal];
            });
    }
}
