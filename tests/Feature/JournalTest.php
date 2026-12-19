<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Cheque;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Order;
use App\Models\Payment;
use App\Services\BooksService;
use App\Services\JournalService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JournalTest extends TestCase
{
    use RefreshDatabase;

    private function order(string $source = 'website'): Order
    {
        static $i = 0;
        $i++;
        $c = Customer::create(['name' => 'م', 'phone' => '0936000' . str_pad((string) $i, 4, '0', STR_PAD_LEFT)]);

        return Order::create(['number' => "J-$i", 'source' => $source, 'customer_id' => $c->id, 'status' => 0, 'total' => 9000000]);
    }

    private function pay(Order $o, string $method = 'cash', int $amount = 1000000, string $status = 'received'): Payment
    {
        return Payment::create(['order_id' => $o->id, 'method' => $method, 'amount' => $amount, 'status' => $status, 'paid_on' => now()->toDateString(), 'cheque_no' => $method === 'cheque' ? '123456' : null]);
    }

    private function bal(string $code): int
    {
        $a = Account::byCode($code);

        return (int) JournalLine::where('account_id', $a->id)->sum('debit') - (int) JournalLine::where('account_id', $a->id)->sum('credit');
    }

    public function test_chart_of_accounts_is_seeded(): void
    {
        $this->assertSame(['1101', '1102', '1103', '4101', '4102', '4103', '5101'], Account::whereIn('code', ['1101', '1102', '1103', '4101', '4102', '4103', '5101'])->orderBy('code')->pluck('code')->all());
    }

    public function test_entry_must_be_balanced_and_valid(): void
    {
        $e = JournalService::post(now(), 'دستی', [['account' => '1101', 'debit' => 500], ['account' => '3101', 'credit' => 500]]);
        $this->assertSame('JE-' . str_pad((string) $e->id, 5, '0', STR_PAD_LEFT), $e->number);
        foreach ([
            [['account' => '1101', 'debit' => 500], ['account' => '3101', 'credit' => 400]],      // نامتوازن
            [['account' => '1000', 'debit' => 500], ['account' => '3101', 'credit' => 500]],      // حساب گروه
            [['account' => '1101', 'debit' => 500, 'credit' => 500], ['account' => '3101', 'credit' => 0, 'debit' => 0]],
            [['account' => '1101', 'debit' => 500]],                                               // یک ردیف
            [['account' => '9999', 'debit' => 500], ['account' => '3101', 'credit' => 500]],      // حساب ناموجود
        ] as $bad) {
            try {
                JournalService::post(now(), 'x', $bad);
                $this->fail('باید رد می‌شد');
            } catch (DomainException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_posted_entry_is_immutable_and_reversal_is_the_only_fix(): void
    {
        $e = JournalService::post(now(), 'دستی', [['account' => '1101', 'debit' => 500], ['account' => '3101', 'credit' => 500]]);
        foreach ([fn () => $e->update(['description' => 'تغییر']), fn () => $e->delete(), fn () => $e->lines()->first()->update(['debit' => 1]), fn () => $e->lines()->first()->delete()] as $try) {
            try {
                $try();
                $this->fail('باید رد می‌شد');
            } catch (DomainException) {
                $this->assertTrue(true);
            }
        }
        $r = JournalService::reverse($e, 'ثبت اشتباه');
        $this->assertSame($r->id, $e->fresh()->reversed_by_id);
        $this->assertSame(0, $this->bal('1101'));
        $this->expectException(DomainException::class);
        JournalService::reverse($e->fresh(), 'دوباره');
    }

    public function test_reversal_requires_a_reason(): void
    {
        $e = JournalService::post(now(), 'دستی', [['account' => '1101', 'debit' => 5], ['account' => '3101', 'credit' => 5]]);
        $this->expectException(DomainException::class);
        JournalService::reverse($e, '  ');
    }

    public function test_received_payment_posts_by_method_and_source(): void
    {
        $this->pay($this->order('website'), 'cash', 1000000);
        $this->pay($this->order('showroom'), 'installment', 2000000);
        $this->assertSame(1000000, $this->bal('1101'));
        $this->assertSame(2000000, $this->bal('1102'));
        $this->assertSame(-1000000, $this->bal('4103'));
        $this->assertSame(-2000000, $this->bal('4102'));
        // پرداخت در انتظار سند ندارد
        $this->pay($this->order(), 'cash', 777, 'pending');
        $this->assertSame(1000000, $this->bal('1101'));
    }

    public function test_payment_edit_and_delete_create_correcting_entries(): void
    {
        $p = $this->pay($this->order(), 'cash', 1000000);
        $p->update(['amount' => 1500000]);
        $this->assertSame(1500000, $this->bal('1101'));
        $this->assertSame(3, JournalEntry::count());          // اصلی + اصلاحی + جدید
        $p->update(['amount' => 1500000]);                    // بدون تغییر: سند تازه نمی‌سازد
        $this->assertSame(3, JournalEntry::count());
        $p->update(['status' => 'pending']);
        $this->assertSame(0, $this->bal('1101'));
        $p->update(['status' => 'received']);
        $this->assertSame(1500000, $this->bal('1101'));
        $p->delete();
        $this->assertSame(0, $this->bal('1101'));
        $this->assertSame(0, $this->bal('4103'));
    }

    public function test_expense_posts_and_trial_balance_balances(): void
    {
        $this->pay($this->order('factory'), 'cash', 4000000);
        Expense::create(['category' => 'materials', 'amount' => 1500000, 'spent_on' => now()->toDateString(), 'description' => 'چوب']);
        $this->assertSame(1500000, $this->bal('5101'));
        $this->assertSame(2500000, $this->bal('1101'));

        $tb = BooksService::trialBalance();
        $this->assertSame($tb->sum('debit'), $tb->sum('credit'));
        $pl = BooksService::profitLoss();
        $this->assertSame([4000000, 1500000, 2500000], [$pl['revenue'], $pl['expense'], $pl['profit']]);
        $bs = BooksService::balanceSheet();
        $this->assertSame($bs['total_assets'], $bs['total_liab_equity']);
    }

    public function test_cheque_lifecycle(): void
    {
        $p = $this->pay($this->order(), 'cheque', 3000000);
        $c = Cheque::where('payment_id', $p->id)->firstOrFail();
        $this->assertSame('123456', $c->number);
        $this->assertSame(3000000, $this->bal('1103'));

        JournalService::clearCheque($c);
        $this->assertSame(0, $this->bal('1103'));
        $this->assertSame(3000000, $this->bal('1102'));
        $this->assertSame('cleared', $c->fresh()->status);

        $p2 = $this->pay($this->order(), 'cheque', 1000000);
        $c2 = Cheque::where('payment_id', $p2->id)->firstOrFail();
        JournalService::bounceCheque($c2);
        $this->assertSame('bounced', $p2->fresh()->status->value);
        $this->assertSame(0, $this->bal('1103'));            // سند دریافت اصلاح شد
        $this->assertSame(-3000000, $this->bal('4103'));    // فقط چک وصول‌شده درآمد مانده است

        $this->expectException(DomainException::class);
        JournalService::bounceCheque($c->fresh());
    }

    public function test_backfill_is_idempotent(): void
    {
        $p = $this->pay($this->order(), 'cash', 1000);
        JournalEntry::query()->getConnection()->table('journal_lines')->delete();
        JournalEntry::query()->getConnection()->table('journal_entries')->delete();
        $this->assertSame(['payments' => 1, 'expenses' => 0], JournalService::backfill());
        $this->assertSame(['payments' => 0, 'expenses' => 0], JournalService::backfill());
        $this->assertSame(1000, $this->bal('1101'));
        $this->assertNotNull($p);
    }
}
