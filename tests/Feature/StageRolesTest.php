<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderWorkflow;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StageRolesTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $r): User
    {
        static $n = 0;
        $n++;

        return User::create(['name' => "u$n", 'phone' => '0912000' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'password' => 'secret-pass-1', 'role' => $r]);
    }

    private function order(OrderStatus $s): Order
    {
        static $i = 0;
        $i++;
        $c = Customer::create(['name' => 'م', 'phone' => '0935000' . str_pad((string) $i, 4, '0', STR_PAD_LEFT)]);

        return Order::create(['number' => "T-$i", 'source' => 'factory', 'customer_id' => $c->id, 'status' => $s->value, 'total' => 1000]);
    }

    public function test_each_stage_role_sees_only_its_window_and_no_other_orders(): void
    {
        foreach (OrderStatus::cases() as $s) {
            $this->order($s);
        }
        $this->assertSame([3], Order::visibleTo($this->user(Role::Qc))->pluck('status')->map(fn ($s) => $s->value)->all());
        $this->assertEqualsCanonicalizing([4, 5], Order::visibleTo($this->user(Role::Warehouse))->pluck('status')->map(fn ($s) => $s->value)->all());
        $this->assertEqualsCanonicalizing([5, 6], Order::visibleTo($this->user(Role::Shipping))->pluck('status')->map(fn ($s) => $s->value)->all());
    }

    public function test_qc_can_approve_and_reject_only_in_qc(): void
    {
        $qc = $this->user(Role::Qc);
        $o = $this->order(OrderStatus::QualityControl);
        $this->assertSame(OrderStatus::Packaging, OrderWorkflow::approveQuality($o, $qc)->status);

        $o2 = $this->order(OrderStatus::QualityControl);
        $this->assertSame(OrderStatus::Production, OrderWorkflow::rejectQuality($o2, $qc, 'خط روی تخته')->status);

        $this->expectException(DomainException::class);
        OrderWorkflow::approveQuality($this->order(OrderStatus::Production), $qc);
    }

    public function test_qc_cannot_advance_orders_outside_qc(): void
    {
        $qc = $this->user(Role::Qc);
        $this->expectException(DomainException::class);
        OrderWorkflow::advance($this->order(OrderStatus::Packaging), $qc);
    }

    public function test_warehouse_only_moves_packaging_to_warehouse(): void
    {
        $w = $this->user(Role::Warehouse);
        $this->assertSame(OrderStatus::Warehouse, OrderWorkflow::advance($this->order(OrderStatus::Packaging), $w)->status);
        $this->expectException(DomainException::class);
        OrderWorkflow::advance($this->order(OrderStatus::Warehouse), $w); // ارسال کار انباردار نیست
    }

    public function test_shipping_moves_warehouse_to_shipping_to_delivered(): void
    {
        $h = $this->user(Role::Shipping);
        $o = $this->order(OrderStatus::Warehouse);
        $o = OrderWorkflow::advance($o, $h);
        $this->assertSame(OrderStatus::Shipping, $o->status);
        $this->assertSame(OrderStatus::Delivered, OrderWorkflow::advance($o, $h)->status);
        $this->expectException(DomainException::class);
        OrderWorkflow::advance($this->order(OrderStatus::Production), $h);
    }

    public function test_stage_roles_never_see_money(): void
    {
        foreach ([Role::Qc, Role::Warehouse, Role::Shipping, Role::Production] as $r) {
            $this->assertFalse($r->seesMoney(), $r->value);
        }
        foreach ([Role::Admin, Role::Factory, Role::Sales] as $r) {
            $this->assertTrue($r->seesMoney(), $r->value);
        }
    }
}
