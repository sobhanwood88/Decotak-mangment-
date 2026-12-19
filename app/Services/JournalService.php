<?php

namespace App\Services;

use App\Enums\ExpenseCategory;
use App\Enums\OrderSource;
use App\Enums\PayMethod;
use App\Enums\PaymentStatus;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Cheque;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\Payment;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * حسابداری دوطرفه.
 *  - هر سند باید متوازن باشد (جمع بدهکار = جمع بستانکار) و حساب گروه یا غیرفعال نمی‌پذیرد.
 *  - سند قطعی ویرایش و حذف ندارد؛ اصلاح با سند اصلاحی (برعکس‌کردن) انجام می‌شود.
 *  - پرداخت دریافت‌شده و هزینه به‌صورت خودکار سند می‌شوند و با تغییر یا حذف، سند اصلاحی صادر می‌شود.
 */
class JournalService
{
    private const PAY_ACCOUNT = [PayMethod::Cash->value => '1101', PayMethod::Cheque->value => '1103', PayMethod::Installment->value => '1102'];

    private const REVENUE = [OrderSource::Factory->value => '4101', OrderSource::Showroom->value => '4102', OrderSource::Website->value => '4103'];

    private const EXPENSE = [
        ExpenseCategory::Materials->value => '5101', ExpenseCategory::Wages->value => '5102', ExpenseCategory::Rent->value => '5103',
        ExpenseCategory::Utilities->value => '5104', ExpenseCategory::Transport->value => '5105', ExpenseCategory::Marketing->value => '5106',
        ExpenseCategory::Maintenance->value => '5107', ExpenseCategory::Other->value => '5108',
    ];

    /**
     * @param  array<int, array{account: string|int, debit?: int, credit?: int, memo?: string|null}>  $lines  account = کد حساب یا شناسه
     */
    public static function post(Carbon|string $date, string $description, array $lines, ?string $sourceType = null, ?int $sourceId = null, ?string $reason = null, ?int $reversesId = null): JournalEntry
    {
        if (count($lines) < 2) {
            throw new DomainException('سند حداقل دو ردیف دارد.');
        }
        $rows = [];
        $debit = $credit = 0;
        foreach ($lines as $l) {
            $d = (int) ($l['debit'] ?? 0);
            $c = (int) ($l['credit'] ?? 0);
            if ($d < 0 || $c < 0 || ($d > 0) === ($c > 0)) {
                throw new DomainException('هر ردیف باید فقط بدهکار یا فقط بستانکار و مثبت باشد.');
            }
            $acc = is_int($l['account']) ? Account::find($l['account']) : Account::where('code', (string) $l['account'])->first();
            if (! $acc || ! $acc->active || $acc->is_group) {
                throw new DomainException('حساب ردیف سند معتبر نیست یا گروه/غیرفعال است.');
            }
            $rows[] = ['account_id' => $acc->id, 'debit' => $d, 'credit' => $c, 'memo' => $l['memo'] ?? null];
            $debit += $d;
            $credit += $c;
        }
        if ($debit !== $credit || $debit <= 0) {
            throw new DomainException('سند متوازن نیست: جمع بدهکار با جمع بستانکار برابر نیست.');
        }

        return DB::transaction(function () use ($date, $description, $rows, $sourceType, $sourceId, $reason, $reversesId) {
            $e = JournalEntry::create([
                'number' => 'TMP-' . Str::uuid(),
                'entry_date' => Carbon::parse($date)->toDateString(),
                'description' => mb_substr($description, 0, 250),
                'source_type' => $sourceType, 'source_id' => $sourceId, 'reason' => $reason, 'reverses_id' => $reversesId,
                'created_by' => auth()->id(),
            ]);
            $e->forceFill(['number' => 'JE-' . str_pad((string) $e->id, 5, '0', STR_PAD_LEFT)])->saveQuietly();
            $e->lines()->createMany($rows);
            ActivityLog::record('custom', $e, null, null, 'سند حسابداری ' . $e->number . ': ' . $e->description);

            return $e;
        });
    }

    /** سند اصلاحی: همان سند با بدهکار و بستانکار برعکس؛ دلیل اجباری است. */
    public static function reverse(JournalEntry $e, string $reason): JournalEntry
    {
        if (trim($reason) === '') {
            throw new DomainException('دلیل سند اصلاحی را بنویسید.');
        }

        return DB::transaction(function () use ($e, $reason) {
            $e = JournalEntry::whereKey($e->id)->lockForUpdate()->firstOrFail();
            if ($e->isReversed() || $e->reverses_id) {
                throw new DomainException('این سند قبلاً اصلاح شده یا خودش سند اصلاحی است.');
            }
            $r = self::post(
                now(), 'اصلاح سند ' . $e->number . ': ' . $reason,
                $e->lines->map(fn ($l) => ['account' => $l->account_id, 'debit' => $l->credit, 'credit' => $l->debit, 'memo' => $l->memo])->all(),
                'reversal', $e->id, $reason, $e->id,
            );
            $e->reversed_by_id = $r->id;
            $e->save();

            return $r;
        });
    }

    private static function active(string $type, int $id): ?JournalEntry
    {
        return JournalEntry::where('source_type', $type)->where('source_id', $id)->whereNull('reversed_by_id')->latest('id')->first();
    }

    private static function signature(JournalEntry $e): string
    {
        return $e->entry_date->toDateString() . '|' . $e->lines->sortBy('id')->map(fn ($l) => $l->account_id . ':' . $l->debit . ':' . $l->credit)->implode(',');
    }

    private static function sync(string $type, int $id, ?array $spec): void
    {
        $existing = self::active($type, $id);
        if ($existing && $spec) {
            $new = $spec['date'] . '|' . collect($spec['lines'])->map(fn ($l) => Account::byCode($l['account'])->id . ':' . ($l['debit'] ?? 0) . ':' . ($l['credit'] ?? 0))->implode(',');
            if ($new === self::signature($existing)) {
                return;
            }
        }
        if ($existing) {
            self::reverse($existing, $spec ? 'اصلاح اطلاعات ثبت‌شده' : 'حذف یا لغو سند مبدأ');
        }
        if ($spec) {
            self::post($spec['date'], $spec['desc'], $spec['lines'], $type, $id);
        }
    }

    public static function syncPayment(Payment $p): void
    {
        if ($p->status !== PaymentStatus::Received || $p->amount <= 0) {
            self::sync('payment', $p->id, null);

            return;
        }
        $order = $p->order;
        self::sync('payment', $p->id, [
            'date' => ($p->paid_on ?? now())->toDateString(),
            'desc' => 'دریافت از سفارش ' . ($order?->number ?? '—') . ' (' . $p->method->getLabel() . ')',
            'lines' => [
                ['account' => self::PAY_ACCOUNT[$p->method->value], 'debit' => (int) $p->amount],
                ['account' => self::REVENUE[$order?->source?->value ?? 'factory'], 'credit' => (int) $p->amount],
            ],
        ]);
        // چک دریافتی: ردیف پیگیری چک هم ساخته می‌شود
        if ($p->method === PayMethod::Cheque && ! Cheque::where('payment_id', $p->id)->exists()) {
            Cheque::create([
                'direction' => 'received', 'number' => $p->cheque_no ?: 'بدون‌شماره', 'bank' => $p->bank, 'party' => $order?->customer?->name,
                'amount' => $p->amount, 'due_on' => ($p->due_on ?? $p->paid_on ?? now())->toDateString(),
                'order_id' => $p->order_id, 'payment_id' => $p->id,
            ]);
        }
    }

    public static function syncExpense(Expense $e): void
    {
        self::sync('expense', $e->id, [
            'date' => $e->spent_on->toDateString(),
            'desc' => $e->category->getLabel() . ($e->description ? ': ' . $e->description : ''),
            'lines' => [
                ['account' => self::EXPENSE[$e->category->value], 'debit' => (int) $e->amount],
                ['account' => '1101', 'credit' => (int) $e->amount],
            ],
        ]);
    }

    public static function forget(string $type, int $id): void
    {
        self::sync($type, $id, null);
    }

    /** چک دریافتی وصول شد: از چک‌های دریافتنی به بانک */
    public static function clearCheque(Cheque $c): void
    {
        if ($c->status !== 'pending') {
            throw new DomainException('فقط چک در جریان وصول می‌شود.');
        }
        DB::transaction(function () use ($c) {
            if ($c->direction === 'received' && $c->payment_id) {
                self::post(now(), "وصول چک {$c->number}", [['account' => '1102', 'debit' => (int) $c->amount], ['account' => '1103', 'credit' => (int) $c->amount]], 'cheque', $c->id);
            }
            $c->update(['status' => 'cleared', 'settled_at' => now()]);
        });
    }

    /** چک برگشت خورد: پرداخت مربوط «برگشتی» می‌شود و سند دریافتش خودکار اصلاح می‌شود */
    public static function bounceCheque(Cheque $c): void
    {
        if ($c->status !== 'pending') {
            throw new DomainException('چک وصول‌شده یا برگشتی را نمی‌توان دوباره برگشت زد.');
        }
        DB::transaction(function () use ($c) {
            $c->update(['status' => 'bounced', 'settled_at' => now()]);
            $c->payment?->update(['status' => PaymentStatus::Bounced->value]);
        });
    }

    /** ساخت سند برای پرداخت‌ها و هزینه‌های قدیمی که هنوز سند ندارند (اجرای دوباره بی‌خطر است) */
    public static function backfill(): array
    {
        $n = ['payments' => 0, 'expenses' => 0];
        Payment::where('status', PaymentStatus::Received->value)->orderBy('id')->each(function (Payment $p) use (&$n) {
            if (! self::active('payment', $p->id)) {
                self::syncPayment($p);
                $n['payments']++;
            }
        });
        Expense::orderBy('id')->each(function (Expense $e) use (&$n) {
            if (! self::active('expense', $e->id)) {
                self::syncExpense($e);
                $n['expenses']++;
            }
        });

        return $n;
    }
}
