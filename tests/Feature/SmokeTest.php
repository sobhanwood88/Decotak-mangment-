<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Filament\Resources\OrderResource\Pages\EditOrder;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\ProductionQueueResource\Pages\ListProductionQueue;
use App\Filament\Resources\ChequeResource\Pages\ManageCheques;
use App\Filament\Resources\JournalEntryResource\Pages\ListJournalEntries;
use App\Models\Account;
use App\Models\Cheque;
use App\Filament\Resources\MaterialResource\Pages\ListMaterials;
use App\Filament\Resources\ExpenseResource\Pages\CreateExpense;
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
            '/expenses', '/ledger-entries', '/accounting-report', '/accounts', '/journal-entries', '/cheques', '/books', '/posts', '/site-settings', '/users', '/activity-logs', '/sms-logs'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach (['/orders/create', '/customers/create', '/products/create', '/materials/create', '/expenses/create', '/users/create', '/orders/' . $o->id . '/edit'] as $url) {
            $res = $this->get($url);
            $this->assertSame(200, $res->getStatusCode(), $url . ' ' . ($res->exception?->getMessage() ?? ''));
        }
    }

    public function test_jalali_calendar_field_saves_gregorian_and_renders(): void
    {
        $this->actingAs($this->user(Role::Factory));
        $this->get('/cheques/create')->assertStatus(404); // فقط مودال دارد
        Livewire::test(ManageCheques::class)
            ->callAction('create', ['direction' => 'received', 'number' => '555', 'amount' => 1000, 'due_on' => '1405/09/27'])
            ->assertHasNoActionErrors();
        $this->assertSame('2026-12-18', Cheque::firstOrFail()->due_on->toDateString());
        Livewire::test(ManageCheques::class)->callAction('create', ['number' => '9', 'amount' => 5, 'due_on' => '1405/13/40'])->assertHasActionErrors(['due_on']);
        $this->get('/cheques')->assertOk()->assertSee('dt-jalali.js', false);

        Livewire::test(ListJournalEntries::class)->callAction('newEntry', [
            'entry_date' => '1405/09/28', 'description' => 'آزمون',
            'lines' => [['account' => Account::byCode('1101')->id, 'debit' => 100, 'credit' => 0], ['account' => Account::byCode('3101')->id, 'debit' => 0, 'credit' => 100]],
        ])->assertHasNoActionErrors();
        $this->assertSame('2026-12-19', \App\Models\JournalEntry::firstOrFail()->entry_date->toDateString());
    }

    public function test_no_page_returns_500_for_any_role_with_real_data(): void
    {
        $o1 = $this->order(OrderStatus::Registered);
        $this->order(OrderStatus::QualityControl);
        $this->order(OrderStatus::Warehouse);
        $this->order(OrderStatus::Shipping);
        Material::create(['name' => 'پارچه', 'unit' => 'متر']);
        \App\Models\Product::create(['name' => 'کمد', 'price' => 1000]);
        $o1->payments()->create(['method' => 'cash', 'amount' => 1000, 'status' => 'received', 'paid_on' => today()->toDateString()]);

        $urls = ['/', '/orders', '/customers', '/products', '/product-categories', '/production', '/stock', '/materials', '/stock-movements', '/expenses',
            '/ledger-entries', '/accounting-report', '/accounts', '/journal-entries', '/cheques', '/books', '/posts', '/site-settings', '/users', '/activity-logs', '/sms-logs'];
        foreach (Role::cases() as $role) {
            $this->flushSession();
            auth()->forgetGuards();
            $this->actingAs($this->user($role));
            foreach ($urls as $url) {
                $res = $this->get($url);
                $this->assertContains($res->getStatusCode(), [200, 403, 404], "{$role->value} $url → " . $res->getStatusCode() . ' ' . ($res->exception?->getMessage() ?? ''));
            }
            $res = $this->get('/orders/' . $o1->id . '/edit');
            $this->assertContains($res->getStatusCode(), [200, 403, 404], "{$role->value} order edit " . ($res->exception?->getMessage() ?? ''));
        }
    }

    public function test_stock_move_and_expense_forms_work(): void
    {
        $this->actingAs($this->user(Role::Factory));
        $m = Material::create(['name' => 'میخ', 'unit' => 'بسته']);
        Livewire::test(ListMaterials::class)
            ->callAction(TestAction::make('stockMove')->table($m), ['direction' => 'in', 'qty' => 5, 'reason' => 'purchase'])
            ->assertHasNoActionErrors();
        $this->assertSame(5.0, (float) $m->fresh()->stock);

        Livewire::test(CreateExpense::class)
            ->fillForm(['category' => 'rent', 'amount' => 1000, 'spent_on' => '1405/09/28', 'description' => 'اجاره'])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame('2026-12-19', \App\Models\Expense::firstOrFail()->spent_on->toDateString());
    }
}
