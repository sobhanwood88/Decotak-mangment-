<?php

namespace Tests\Feature;

use App\Enums\ExpenseCategory;
use App\Enums\OrderSource;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Payment;
use App\Services\AccountingReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_ledger_split_by_source_with_shared_costs(): void
    {
        $c = Customer::create(['name' => 'م', 'phone' => '09120000009']);
        $mk = function (OrderSource $s, int $total, int $paid, int $cost) use ($c) {
            $o = Order::create(['number' => 'DT-' . $s->value, 'source' => $s, 'customer_id' => $c->id, 'total' => $total]);
            $o->items()->create(['name' => 'x', 'qty' => 1, 'unit_price' => $total, 'unit_cost' => $cost]);
            Payment::create(['order_id' => $o->id, 'method' => 'cash', 'amount' => $paid, 'status' => PaymentStatus::Received, 'paid_on' => today()]);
        };
        $mk(OrderSource::Factory, 10000, 10000, 6000);
        $mk(OrderSource::Showroom, 8000, 3000, 5000);
        $mk(OrderSource::Website, 5000, 5000, 2000);
        Expense::create(['category' => ExpenseCategory::Rent, 'source' => OrderSource::Factory, 'amount' => 1000, 'spent_on' => today()]);
        Expense::create(['category' => ExpenseCategory::Marketing, 'source' => null, 'amount' => 400, 'spent_on' => today()]);

        $rows = collect(AccountingReportService::bySource(AccountingReportService::currentYear()))->keyBy('key');
        $this->assertSame(10000, $rows['factory']['sales']);
        $this->assertSame(4000, $rows['factory']['gross_profit']);
        $this->assertSame(9000, $rows['factory']['net_cash']);
        $this->assertSame(3000, $rows['showroom']['received']);
        $this->assertSame(5000, $rows['website']['received']);
        $this->assertSame(400, $rows['shared']['expenses']);

        $t = AccountingReportService::totals($rows->values()->all());
        $this->assertSame(23000, $t['sales']);
        $this->assertSame(18000 - 1400, $t['net_cash']);

        // مانده‌ی نمایشگاه: ۸۰۰۰ − ۳۰۰۰
        $this->assertSame(5000, AccountingReportService::receivables()[0]['balance']);
    }

    public function test_overdue_installments_are_counted(): void
    {
        $c = Customer::create(['name' => 'م', 'phone' => '09120000010']);
        $o = Order::create(['number' => 'DT-9', 'source' => OrderSource::Showroom, 'customer_id' => $c->id, 'total' => 9000]);
        Payment::create(['order_id' => $o->id, 'method' => 'installment', 'amount' => 3000, 'status' => PaymentStatus::Pending, 'due_on' => today()->subDays(3)]);
        Payment::create(['order_id' => $o->id, 'method' => 'installment', 'amount' => 3000, 'status' => PaymentStatus::Pending, 'due_on' => today()->addDays(20)]);

        $this->assertSame(['count' => 1, 'sum' => 3000], AccountingReportService::overduePayments());
    }

    public function test_monthly_trend_places_entries_in_jalali_months(): void
    {
        $c = Customer::create(['name' => 'م', 'phone' => '09120000011']);
        $o = Order::create(['number' => 'DT-8', 'source' => OrderSource::Website, 'customer_id' => $c->id, 'total' => 100]);
        Payment::create(['order_id' => $o->id, 'method' => 'cash', 'amount' => 100, 'status' => PaymentStatus::Received, 'paid_on' => '2025-03-21']); // ۱ فروردین ۱۴۰۴

        $m = AccountingReportService::monthly(1404);
        $this->assertSame(100, $m[0]['income']);
        $this->assertSame('فروردین', $m[0]['name']);
        $this->assertSame(0, $m[1]['income']);
    }
}
