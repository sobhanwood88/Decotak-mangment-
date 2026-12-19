<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Filament\Resources\OrderResource\Pages\EditOrder;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\ProductionQueueResource\Pages\ListProductionQueue;
use App\Models\Customer;
use App\Models\Material;
use App\Models\Order;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** آزمون با داده‌ی واقعی: صفحه‌ها و دکمه‌ها وقتی ردیف دارند هم باید کار کنند (آزمون دسترسی با جدول خالی کافی نیست). */
class SmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function user(Role $r): User
    {
        static $n = 0;
        $n++;

        return User::create(['name' => "u$n", 'phone' => '0912111' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'password' => 'secret-pass-1', 'role' => $r]);
    }

    private function order(OrderStatus $s, array $extra = []): Order
    {
        static $i = 0;
        $i++;
        $c = Customer::create(['name' => "مشتری $i", 'phone' => '0935222' . str_pad((string) $i, 4, '0', STR_PAD_LEFT)]);
        $o = Order::create(array_merge(['number' => "S-$i", 'source' => 'website', 'customer_id' => $c->id, 'status' => $s->value, 'total' => 5000000, 'subtotal' => 5000000], $extra));
        $o->items()->create(['name' => 'تخت', 'qty' => 1, 'unit_price' => 5000000]);

        return $o;
    }

    public function test_production_queue_lists_unassigned_orders_and_every_action_works(): void
    {
        $p = $this->user(Role::Production);
        $other = $this->user(Role::Production);
        $new = $this->order(OrderStatus::Registered);
        $mine = $this->order(OrderStatus::Production, ['production_user_id' => $p->id]);
        $theirs = $this->order(OrderStatus::Production, ['production_user_id' => $other->id]);

        $this->actingAs($p);
        Livewire::test(ListProductionQueue::class)
            ->assertCanSeeTableRecords([$new, $mine])->assertCanNotSeeTableRecords([$theirs])
            ->callAction(TestAction::make('claim')->table($new))
            ->callAction(TestAction::make('advance')->table($mine))
            ->callAction(TestAction::make('toggleFlag')->table($mine))
            ->callAction(TestAction::make('setPriority')->table($mine), ['priority' => 'urgent']);

        $this->assertSame($p->id, $new->fresh()->production_user_id);
        $this->assertSame(OrderStatus::QualityControl, $mine->fresh()->status);
    }

    public function test_admin_pages_work_with_real_rows(): void
    {
        $a = $this->user(Role::Admin);
        $o = $this->order(OrderStatus::Production);
        Material::create(['name' => 'تخته', 'unit' => 'ورق', 'stock' => 10]);
        $this->actingAs($a);

        Livewire::test(ListProductionQueue::class)->assertCanSeeTableRecords([$o])
            ->callAction(TestAction::make('consumeMaterial')->table($o), ['material_id' => Material::first()->id, 'qty' => 2])
            ->callAction(TestAction::make('advance')->table($o));
        Livewire::test(ListOrders::class)->assertCanSeeTableRecords([Order::first()]);
        Livewire::test(EditOrder::class, ['record' => $o->id])->assertOk();

        foreach (['/', '/orders', '/customers', '/products', '/product-categories', '/production', '/stock', '/materials', '/stock-movements',
            '/expenses', '/ledger-entries', '/accounting-report', '/accounts', '/journal-entries', '/cheques', '/books', '/users', '/activity-logs', '/sms-logs'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach (['/orders/create', '/customers/create', '/products/create', '/materials/create', '/expenses/create', '/users/create', '/orders/' . $o->id . '/edit'] as $url) {
            $res = $this->get($url);
            $this->assertSame(200, $res->getStatusCode(), $url . ' ' . ($res->exception?->getMessage() ?? ''));
        }
    }
}
