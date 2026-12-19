<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\NotifyService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function u(Role $r, array $x = []): User
    {
        static $n = 0;
        $n++;

        return User::create($x + ['name' => "u$n", 'phone' => '0912111' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'password' => 'secret-pass-1', 'role' => $r]);
    }

    private function order(): Order
    {
        $c = Customer::create(['name' => 'مشتری', 'phone' => '09350000001']);

        return Order::create(['number' => 'DT-9', 'source' => 'website', 'customer_id' => $c->id, 'status' => 0, 'total' => 5000000]);
    }

    private function count(User $u): int
    {
        return $u->notifications()->count();
    }

    public function test_new_order_notifies_admin_accounting_and_production_only(): void
    {
        $admin = $this->u(Role::Admin);
        $acc = $this->u(Role::Factory);
        $prod = $this->u(Role::Production);
        $sales = $this->u(Role::Sales);
        $wh = $this->u(Role::Warehouse);
        $off = $this->u(Role::Admin, ['active' => false]);

        $this->order();

        foreach ([$admin, $acc, $prod] as $u) {
            $this->assertSame(1, $this->count($u), $u->role->value);
        }
        foreach ([$sales, $wh, $off] as $u) {
            $this->assertSame(0, $this->count($u), $u->role->value);
        }
        $n = $admin->notifications()->first()->data;
        $this->assertSame('سفارش جدید ثبت شد', $n['title']);
        $this->assertStringContainsString('DT-9', $n['body']);
        $this->assertStringContainsString('فروش سایت', $n['body']);
    }

    public function test_money_is_hidden_from_production(): void
    {
        $acc = $this->u(Role::Factory);
        $prod = $this->u(Role::Production);
        $this->order();
        $this->assertStringContainsString('مبلغ', $acc->notifications()->first()->data['body']);
        $this->assertStringNotContainsString('مبلغ', $prod->notifications()->first()->data['body']);
    }

    public function test_status_change_reaches_next_stage_role_and_is_not_duplicated(): void
    {
        $qc = $this->u(Role::Qc);
        $o = $this->order();
        $o->update(['status' => OrderStatus::QualityControl->value]);
        $this->assertSame(1, $this->count($qc));
        // همان تغییر دوباره در بازه‌ی کوتاه تکرار نمی‌شود
        NotifyService::orderStatusChanged($o->fresh());
        $this->assertSame(1, $this->count($qc));
    }

    public function test_payment_notifies_accounting_and_import_is_silent(): void
    {
        $acc = $this->u(Role::Factory);
        $o = NotifyService::silently(fn () => $this->order());
        $this->assertSame(0, $this->count($acc));
        Payment::create(['order_id' => $o->id, 'method' => 'cash', 'amount' => 1000000, 'status' => 'received', 'paid_on' => now()->toDateString()]);
        $this->assertSame(1, $this->count($acc));
    }

    public function test_actor_is_not_notified_about_own_action(): void
    {
        $admin = $this->u(Role::Admin);
        $this->actingAs($admin);
        $this->order();
        $this->assertSame(0, $this->count($admin));
    }
}
