<?php

namespace Tests\Feature;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Filament\Resources\OrderResource\Pages\CreateOrder;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PanelAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function user(Role $role): User
    {
        static $n = 0;
        $n++;

        return User::create(['name' => "کارمند $n", 'email' => "p$n@t.test", 'password' => 'secret-pass-1', 'role' => $role]);
    }

    /** ورود تازه: نشست و گارد قبلی پاک می‌شود تا کاربر قبلی روی کاربر بعدی اثر نگذارد */
    private function as(User $u): static
    {
        $this->flushSession();
        auth()->forgetGuards();

        return $this->actingAs($u);
    }

    /** مسیر ← نقش‌هایی که باید ۲۰۰ بگیرند (بقیه ۴۰۳) */
    private function matrix(): array
    {
        $a = Role::Admin;
        $f = Role::Factory;
        $s = Role::Sales;
        $p = Role::Production;
        $q = Role::Qc;
        $w = Role::Warehouse;
        $h = Role::Shipping;

        return [
            '/orders' => [$a, $f, $s], '/customers' => [$a, $f, $s], '/products' => [$a, $f, $s],
            '/product-categories' => [$a, $f, $s], '/sms-logs' => [$a, $f, $s],
            '/production' => [$a, $f, $p, $q, $w, $h], '/stock' => [$a, $f, $p, $w], '/materials' => [$a, $f, $p, $w], '/stock-movements' => [$a, $f, $p, $w],
            '/expenses' => [$a, $f], '/ledger-entries' => [$a, $f], '/accounting-report' => [$a, $f],
            '/accounts' => [$a, $f], '/journal-entries' => [$a, $f], '/cheques' => [$a, $f], '/books' => [$a, $f],
            '/users' => [$a], '/posts' => [$a], '/site-settings' => [$a], '/activity-logs' => [$a],
        ];
    }

    public function test_every_role_reaches_only_its_pages(): void
    {
        foreach ($this->matrix() as $url => $allowed) {
            foreach (Role::cases() as $role) {
                $this->as($this->user($role));
                $res = $this->get($url);
                $status = $res->getStatusCode();
                $why = $res->exception ? mb_substr($res->exception->getMessage(), 0, 400) : '';
                in_array($role, $allowed, true)
                    ? $this->assertSame(200, $status, "{$role->value} باید به $url برسد $why")
                    : $this->assertContains($status, [403, 404], "{$role->value} نباید به $url برسد (کد $status)");
            }
        }
    }

    public function test_dashboard_works_for_every_role(): void
    {
        foreach (Role::cases() as $role) {
            $this->as($this->user($role))->get('/')->assertOk();
        }
    }

    public function test_inactive_user_cannot_enter(): void
    {
        $u = $this->user(Role::Admin);
        $u->update(['active' => false]);
        $this->actingAs($u)->get('/')->assertStatus(403);
    }

    public function test_login_page_is_persian_rtl(): void
    {
        $this->get('/login')->assertOk()->assertSee('dir="rtl"', false);
    }

    public function test_production_never_sees_prices(): void
    {
        $prod = $this->user(Role::Production);
        $c = Customer::create(['name' => 'علی رضایی', 'phone' => '09120000001']);
        $o = Order::create(['number' => 'DT-1', 'source' => OrderSource::Website, 'customer_id' => $c->id, 'production_user_id' => $prod->id,
            'status' => OrderStatus::Production, 'total' => 7777777, 'subtotal' => 7777777]);
        $o->items()->create(['name' => 'تخت دو نفره', 'qty' => 1, 'unit_price' => 7777777]);

        $this->as($prod)->get('/production')->assertOk()
            ->assertSee('DT-1')->assertSee('تخت دو نفره')
            ->assertDontSee('۷٬۷۷۷٬۷۷۷')->assertDontSee('7777777')->assertDontSee('تومان');
        $this->as($prod)->get('/')->assertOk()->assertDontSee('۷٬۷۷۷٬۷۷۷');
    }

    public function test_sales_form_creates_order_assigned_to_self_with_totals(): void
    {
        $sales = $this->user(Role::Sales);
        $other = $this->user(Role::Sales);
        $this->actingAs($sales);
        $c = Customer::create(['name' => 'مشتری', 'phone' => '09120000002', 'assigned_user_id' => $sales->id]);
        $p = Product::create(['name' => 'کمد', 'price' => 5000000]);

        Livewire::test(CreateOrder::class)
            ->fillForm([
                'number' => 'DT-MANUAL-7', 'source' => 'showroom', 'customer_id' => $c->id, 'pay_method' => 'cash',
                'discount' => 500000, 'shipping' => 100000,
                'sales_user_id' => $other->id, // تلاش برای ارجاع به همکار؛ نباید اثر کند
                'items' => [['product_id' => $p->id, 'name' => 'کمد', 'qty' => 2, 'unit_price' => 5000000]],
            ])
            ->call('create')->assertHasNoFormErrors();

        $o = Order::where('number', 'DT-MANUAL-7')->firstOrFail();
        $this->assertSame($sales->id, $o->sales_user_id);
        $this->assertSame(OrderStatus::Registered, $o->status);
        $this->assertSame(10000000, $o->subtotal);
        $this->assertSame(9600000, $o->total); // ۱۰م − ۵۰۰هزار + ۱۰۰هزار
        $this->assertSame($sales->id, $o->created_by);
        $this->assertSame(0, \App\Models\StockMovement::count());
    }

    public function test_duplicate_invoice_number_is_rejected(): void
    {
        $f = $this->user(Role::Factory);
        $this->actingAs($f);
        $c = Customer::create(['name' => 'م', 'phone' => '09120000003']);
        Order::create(['number' => 'DT-5', 'source' => OrderSource::Factory, 'customer_id' => $c->id]);

        Livewire::test(CreateOrder::class)
            ->fillForm(['number' => 'DT-5', 'source' => 'factory', 'customer_id' => $c->id, 'pay_method' => 'cash',
                'items' => [['name' => 'x', 'qty' => 1, 'unit_price' => 1000]]])
            ->call('create')->assertHasFormErrors(['number']);
        $this->assertSame(1, Order::count());
    }

    public function test_sales_cannot_attach_another_salespersons_customer(): void
    {
        $mine = $this->user(Role::Sales);
        $other = $this->user(Role::Sales);
        $this->actingAs($mine);
        $theirs = Customer::create(['name' => 'مشتری همکار', 'phone' => '09120000077', 'assigned_user_id' => $other->id]);

        Livewire::test(CreateOrder::class)
            ->fillForm(['number' => 'DT-X1', 'source' => 'showroom', 'customer_id' => $theirs->id, 'pay_method' => 'cash',
                'items' => [['name' => 'x', 'qty' => 1, 'unit_price' => 1000]]])
            ->call('create')->assertHasFormErrors(['customer_id']);
        $this->assertSame(0, Order::count());
    }
}
