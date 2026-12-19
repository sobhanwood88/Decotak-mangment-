<?php

namespace Tests\Feature;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Exceptions\StaleRecordException;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\LedgerEntry;
use App\Models\Material;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\OrderWorkflow;
use App\Services\PriceService;
use App\Services\StockService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoreRulesTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $role, string $name = null): User
    {
        static $n = 0;
        $n++;

        return User::create([
            'name' => $name ?? "u$n", 'email' => "u$n@t.test", 'password' => 'secret-pass-1',
            'role' => $role, 'phone' => '0912000' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
        ]);
    }

    private function order(array $over = []): Order
    {
        static $k = 0;
        $k++;
        $c = Customer::create(['name' => 'مشتری', 'phone' => '0912345' . str_pad((string) $k, 4, '0', STR_PAD_LEFT)]);

        return Order::create($over + [
            'number' => Order::nextNumber(), 'source' => OrderSource::Showroom, 'customer_id' => $c->id,
            'status' => OrderStatus::Registered,
        ]);
    }

    public function test_stock_never_goes_negative_and_every_move_is_recorded(): void
    {
        $u = $this->user(Role::Production);
        $this->actingAs($u);
        $p = Product::create(['name' => 'تخت', 'price' => 1000]);
        $this->assertEquals(0, $p->fresh()->stock);

        StockService::move($p, 'in', 10, 'purchase');
        StockService::move($p, 'out', 3, 'sale');
        $this->assertEquals(7, $p->fresh()->stock);

        $this->expectException(DomainException::class);
        try {
            StockService::move($p, 'out', 8, 'sale');
        } finally {
            $this->assertEquals(7, $p->fresh()->stock);
            $this->assertSame(2, $p->fresh()->id ? \App\Models\StockMovement::count() : 0);
        }
    }

    public function test_stock_cannot_be_overwritten_through_mass_assignment(): void
    {
        $p = Product::create(['name' => 'میز', 'price' => 1, 'stock' => 999]);
        $this->assertEquals(0, $p->fresh()->stock);
        $p->update(['stock' => 500]);
        $this->assertEquals(0, $p->fresh()->stock);
    }

    public function test_sales_only_sees_own_orders_and_production_only_assigned(): void
    {
        $s1 = $this->user(Role::Sales);
        $s2 = $this->user(Role::Sales);
        $p1 = $this->user(Role::Production);
        $a = $this->order(['sales_user_id' => $s1->id, 'production_user_id' => $p1->id]);
        $p2 = $this->user(Role::Production);
        $b = $this->order(['sales_user_id' => $s2->id, 'production_user_id' => $p2->id]);

        $this->assertSame([$a->id], Order::visibleTo($s1)->pluck('id')->all());
        $this->assertSame([$b->id], Order::visibleTo($s2)->pluck('id')->all());
        $this->assertSame([$a->id], Order::visibleTo($p1)->pluck('id')->all());
        $this->assertCount(2, Order::visibleTo($this->user(Role::Factory))->get());
        $this->assertCount(2, Order::visibleTo($this->user(Role::Admin))->get());
    }

    public function test_sales_can_confirm_own_order_but_not_push_into_production(): void
    {
        $s = $this->user(Role::Sales);
        $o = $this->order(['sales_user_id' => $s->id]);
        $this->actingAs($s);

        OrderWorkflow::advance($o, $s);
        $this->assertSame(OrderStatus::Confirmed, $o->fresh()->status);

        $this->expectException(DomainException::class);
        OrderWorkflow::advance($o->fresh(), $s);
    }

    public function test_production_cannot_touch_other_managers_orders(): void
    {
        $p1 = $this->user(Role::Production);
        $p2 = $this->user(Role::Production);
        $o = $this->order(['production_user_id' => $p1->id, 'status' => OrderStatus::Confirmed]);
        $this->actingAs($p2);
        $this->expectException(DomainException::class);
        OrderWorkflow::advance($o, $p2);
    }

    public function test_quality_gate_and_final_stages(): void
    {
        $p = $this->user(Role::Production);
        $f = $this->user(Role::Factory);
        $o = $this->order(['production_user_id' => $p->id, 'status' => OrderStatus::Production]);
        $this->actingAs($p);

        OrderWorkflow::advance($o, $p); // → کنترل کیفیت
        $this->assertSame(OrderStatus::QualityControl, $o->fresh()->status);

        try {
            OrderWorkflow::advance($o->fresh(), $p);
            $this->fail('باید بدون تأیید کیفی رد شود');
        } catch (DomainException) {
        }

        OrderWorkflow::approveQuality($o->fresh(), $p);
        $this->assertSame(OrderStatus::Packaging, $o->fresh()->status);
        $this->assertNotNull($o->fresh()->qc_approved_at);

        OrderWorkflow::advance($o->fresh(), $p); // → انبار
        $this->assertSame(OrderStatus::Warehouse, $o->fresh()->status);

        // مثل سایت: مدیر تولید «تأیید آماده تحویل» (انبار ← ارسال) را می‌زند، ولی تحویل به مشتری با او نیست
        OrderWorkflow::advance($o->fresh(), $p);
        $this->assertSame(OrderStatus::Shipping, $o->fresh()->status);
        try {
            OrderWorkflow::advance($o->fresh(), $p);
            $this->fail('تولید نباید تحویل را تأیید کند');
        } catch (DomainException) {
        }
        $this->actingAs($f);
        OrderWorkflow::advance($o->fresh(), $f);
        $this->assertSame(OrderStatus::Delivered, $o->fresh()->status);
    }

    public function test_quality_rejection_sends_order_back_to_production(): void
    {
        $p = $this->user(Role::Production);
        $o = $this->order(['production_user_id' => $p->id, 'status' => OrderStatus::QualityControl]);
        $this->actingAs($p);
        $this->expectException(DomainException::class); // دلیل خالی
        try {
            OrderWorkflow::rejectQuality($o, $p, ' ');
        } finally {
            OrderWorkflow::rejectQuality($o->fresh(), $p, 'رنگ ناهمگون');
            $this->assertSame(OrderStatus::Production, $o->fresh()->status);
        }
    }

    public function test_double_submit_is_rejected(): void
    {
        $f = $this->user(Role::Factory);
        $o = $this->order(['status' => OrderStatus::Registered]);
        $this->actingAs($f);
        OrderWorkflow::advance($o, $f, OrderStatus::Registered);
        $this->expectException(StaleRecordException::class);
        OrderWorkflow::advance($o, $f, OrderStatus::Registered); // همان درخواست دوباره
    }

    public function test_optimistic_lock_blocks_overwrite(): void
    {
        $o = $this->order();
        $v = (int) $o->fresh()->lock_version;
        $mine = Order::find($o->id);
        $theirs = Order::find($o->id);

        $theirs->updateWithLock(['note' => 'همکار'], $v);
        $this->expectException(StaleRecordException::class);
        $mine->updateWithLock(['note' => 'من'], $v);
    }

    public function test_ledger_follows_payments_without_duplicates(): void
    {
        $o = $this->order(['source' => OrderSource::Website, 'total' => 5000]);
        $pay = Payment::create(['order_id' => $o->id, 'method' => 'cash', 'amount' => 2000, 'status' => PaymentStatus::Pending]);
        $this->assertSame(0, LedgerEntry::count());

        $pay->update(['status' => PaymentStatus::Received, 'paid_on' => now()]);
        $pay->update(['note' => 'ثبت دوباره']);
        $this->assertSame(1, LedgerEntry::count());
        $e = LedgerEntry::first();
        $this->assertSame('income', $e->type);
        $this->assertSame('website', $e->source);
        $this->assertSame(2000, $e->amount);
        $this->assertSame(3000, $o->fresh()->balance());

        $pay->update(['status' => PaymentStatus::Bounced]);
        $this->assertSame(0, LedgerEntry::count());
    }

    public function test_price_increase_records_old_and_new_prices(): void
    {
        $c1 = ProductCategory::create(['name' => 'تخت']);
        $c2 = ProductCategory::create(['name' => 'میز']);
        $a = Product::create(['name' => 'a', 'price' => 10000000, 'category_id' => $c1->id]);
        $b = Product::create(['name' => 'b', 'price' => 20000000, 'category_id' => $c2->id]);

        $adj = PriceService::apply(10, 'category', $c1->id, 'monthly', $this->user(Role::Admin));
        $this->assertSame(11000000, $a->fresh()->price);
        $this->assertSame(20000000, $b->fresh()->price);
        $this->assertSame(1, $adj->items()->count());
        $this->assertSame(10000000, $adj->items()->first()->old_price);
    }

    public function test_changes_are_logged_with_old_and_new_values(): void
    {
        $u = $this->user(Role::Admin);
        $this->actingAs($u);
        $o = $this->order(['note' => 'قبل']);
        $o->update(['note' => 'بعد']);

        $log = ActivityLog::where('subject_type', 'Order')->where('action', 'updated')->latest('id')->first();
        $this->assertSame($u->id, $log->user_id);
        $this->assertSame('قبل', $log->old['note']);
        $this->assertSame('بعد', $log->new['note']);
    }

    public function test_material_cost_counts_in_order_profit(): void
    {
        $this->actingAs($this->user(Role::Production));
        $o = $this->order(['total' => 10000]);
        $o->items()->create(['name' => 'x', 'qty' => 2, 'unit_price' => 5000, 'unit_cost' => 1000]);
        $m = Material::create(['name' => 'تخته', 'unit' => 'ورق', 'cost' => 500]);
        StockService::move($m, 'in', 20, 'purchase');
        StockService::move($m, 'out', 4, 'production', $o);

        $this->assertSame(2000, $o->itemsCost());
        $this->assertSame(2000, $o->materialCost());
        $this->assertSame(6000, $o->profit());
    }
}
