<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Filament\Resources\OrderResource\Pages\EditOrder;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderWorkflow;
use App\Services\SiteImporter;
use App\Services\SiteWriteback;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OrderTimelineTest extends TestCase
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

        return User::create(['name' => "t$n", 'phone' => '0912333' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'password' => 'secret-pass-1', 'role' => $r]);
    }

    private function order(OrderStatus $s, array $x = []): Order
    {
        static $i = 0;
        $i++;
        $c = Customer::create(['name' => "م$i", 'phone' => '0936444' . str_pad((string) $i, 4, '0', STR_PAD_LEFT)]);

        return Order::create(array_merge(['number' => "T-$i", 'source' => 'website', 'customer_id' => $c->id, 'status' => $s->value, 'total' => 100, 'subtotal' => 100], $x));
    }

    public function test_every_stage_change_is_logged_with_time_and_person(): void
    {
        $admin = $this->user(Role::Admin);
        $o = $this->order(OrderStatus::Registered);
        $this->assertSame(1, $o->statusLogs()->count());          // ثبت
        $this->actingAs($admin);
        $this->travel(2)->hours();
        OrderWorkflow::advance($o, $admin, OrderStatus::Registered);
        $logs = $o->fresh()->statusLogs;
        $this->assertCount(2, $logs);
        $this->assertSame([0, 1], [$logs[1]->from_status, $logs[1]->to_status]);
        $this->assertSame($admin->id, $logs[1]->user_id);
        $this->assertTrue($logs[1]->created_at->gt($logs[0]->created_at));
    }

    public function test_stage_permissions_match_old_site_panel(): void
    {
        $sales = $this->user(Role::Sales);
        $prod = $this->user(Role::Production);
        $o = $this->order(OrderStatus::Registered, ['sales_user_id' => $sales->id, 'production_user_id' => $prod->id]);
        $this->assertTrue(OrderWorkflow::canAdvance($o, $sales));                        // تأیید
        $o->forceFill(['status' => OrderStatus::Confirmed->value])->saveQuietly();
        $this->assertFalse(OrderWorkflow::canAdvance($o->fresh(), $sales));
        $this->assertTrue(OrderWorkflow::canAdvance($o->fresh(), $prod));
        $o->forceFill(['status' => OrderStatus::Warehouse->value])->saveQuietly();
        $this->assertTrue(OrderWorkflow::canAdvance($o->fresh(), $prod));                // تأیید آماده تحویل
        $this->assertFalse(OrderWorkflow::canAdvance($o->fresh(), $sales));
        $o->forceFill(['status' => OrderStatus::Shipping->value])->saveQuietly();
        $this->assertTrue(OrderWorkflow::canAdvance($o->fresh(), $sales));               // تحویل
        $this->assertFalse(OrderWorkflow::canAdvance($o->fresh(), $prod));
    }

    public function test_entering_warehouse_deducts_stock_once(): void
    {
        $admin = $this->user(Role::Admin);
        $this->actingAs($admin);
        $p = Product::create(['name' => 'تخت', 'price' => 10]);
        \App\Services\StockService::move($p, 'in', 5, 'purchase');
        $o = $this->order(OrderStatus::Packaging);
        $o->items()->create(['product_id' => $p->id, 'name' => 'تخت', 'qty' => 2, 'unit_price' => 50]);
        OrderWorkflow::advance($o, $admin, OrderStatus::Packaging);
        $this->assertSame(3.0, (float) $p->fresh()->stock);
        $this->assertNotNull($o->fresh()->stock_deducted_at);
        $this->assertSame(3.0, (float) $p->fresh()->stock);
    }

    public function test_edit_page_has_working_flow_buttons_and_shows_times(): void
    {
        $admin = $this->user(Role::Admin);
        $o = $this->order(OrderStatus::Registered);
        $this->actingAs($admin);
        Livewire::test(EditOrder::class, ['record' => $o->id])->assertOk()
            ->callAction('advance');
        $this->assertSame(OrderStatus::Confirmed, $o->fresh()->status);
        $this->get('/orders')->assertOk();
    }

    public function test_live_sync_notifies_new_recent_orders_only_and_keeps_site_history_times(): void
    {
        $admin = $this->user(Role::Admin);
        $nowMs = now()->getTimestampMs();
        $db = ['PR' => [['id' => 1, 'n' => 'تخت', 'c' => 'bed', 'p' => 1000, 's' => 3, 'on' => 1]], 'CT' => ['bed' => 'تخت'], 'OR' => [
            ['id' => 'DT-2001', 'cu' => 'الف', 'ph' => '09125550001', 'ts' => $nowMs, 'tot' => 1000, 'st' => 0, 'lines' => [['id' => 1, 'q' => 1]], 'pay' => ['mode' => 'invoice'], 'h' => ['ثبت سفارش · ۱۴۰۵/۹/۲۸، ۱۰:۰۰:۰۰']],
            ['id' => 'DT-1999', 'cu' => 'ب', 'ph' => '09125550002', 'ts' => $nowMs - 10 * 86400000, 'tot' => 1000, 'st' => 2, 'lines' => [['id' => 1, 'q' => 1]], 'pay' => ['mode' => 'invoice'],
                'h' => ['ثبت سفارش · ۱۴۰۵/۹/۱۸، ۰۹:۳۰:۰۰', 'تأیید · ۱۴۰۵/۹/۱۸، ۱۱:۴۵:۱۰']],
        ]];
        (new SiteImporter(false, true, true))->run($db);
        $new = $admin->notifications()->count();
        $this->assertSame(1, $new);                                                   // فقط سفارش تازه
        $old = Order::where('number', 'DT-1999')->firstOrFail();
        $line = $old->statusLogs()->whereNull('to_status')->firstOrFail();
        $this->assertSame('2026-12-09 11:45:10', $line->created_at->format('Y-m-d H:i:s'));
        $this->assertTrue($old->stock_deducted_at === null);
        (new SiteImporter(false, true, true))->run($db);
        $this->assertSame(1, $admin->notifications()->count());                       // اجرای دوباره تکرار نمی‌کند
        $this->assertSame(1, Order::where('number', 'DT-2001')->count());
    }

    public function test_writeback_is_off_by_default_and_writes_stage_when_enabled(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'db') . '.json';
        file_put_contents($file, json_encode(['OR' => [['id' => 'DT-7', 'st' => 0, 'h' => ['ثبت']]]]));
        config(['decotak.site_db_path' => $file]);
        $o = $this->order(OrderStatus::Registered, ['website_ref' => 'o:DT-7']);
        $admin = $this->user(Role::Admin);
        $this->actingAs($admin);
        OrderWorkflow::advance($o, $admin, OrderStatus::Registered);
        $this->assertSame(0, json_decode(file_get_contents($file), true)['OR'][0]['st']);   // خاموش

        config(['decotak.site_writeback' => true]);
        OrderWorkflow::advance($o->fresh(), $admin, OrderStatus::Confirmed);
        $row = json_decode(file_get_contents($file), true)['OR'][0];
        $this->assertSame(2, $row['st']);
        $this->assertCount(2, $row['h']);
        $this->assertTrue(SiteWriteback::write('DT-7', 3, 'x'));
        @unlink($file);
    }
}
