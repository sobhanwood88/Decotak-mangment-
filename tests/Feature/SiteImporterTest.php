<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Material;
use App\Models\Post;
use App\Models\SiteSetting;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Product;
use App\Services\SiteImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteImporterTest extends TestCase
{
    use RefreshDatabase;

    private function siteDb(): array
    {
        return [
            'CT' => ['bed1' => 'تخت یک‌نفره'],
            'PR' => [
                ['id' => 1, 'n' => 'تخت رویا', 'c' => 'bed1', 'p' => 5000000, 's' => 4, 'on' => 1],
                ['id' => 2, 'n' => 'پاتختی', 'c' => 'bed1', 'p' => 1000000, 's' => 0, 'on' => 0],
            ],
            'CL' => ['09121234567' => ['name' => 'علی', 'pts' => 10, 'life' => 7000000]],
            'OR' => [
                ['id' => 'DT-1042', 'cu' => 'سارا', 'ph' => '۰۹۱۲۷۶۵۴۳۲۱', 'ad' => 'تهران', 'ts' => 1766000000000, 'dsc' => 0, 'fee' => 200000, 'tot' => 6000000, 'st' => 2,
                    'lines' => [['id' => 1, 'q' => 1], ['id' => 2, 'q' => 1]],
                    'pay' => ['mode' => 'gateway', 'parts' => [['k' => 'now', 'a' => 3000000, 'st' => 1], ['k' => 'i1', 'a' => 1600000, 'st' => 0], ['k' => 'i2', 'a' => 1600000, 'st' => 0]]]],
                ['id' => 'DT-1041', 'cu' => 'علی', 'ph' => '09121234567', 'ts' => 1765000000000, 'tot' => 5000000, 'st' => 7, 'lines' => [['id' => 1, 'q' => 1]], 'pay' => ['mode' => 'invoice']],
            ],
        ];
    }

    public function test_imports_everything_once(): void
    {
        $r = (new SiteImporter)->run($this->siteDb());
        $this->assertSame([2, 2, 2, 3], [$r['products'], $r['orders'], $r['customers'], $r['payments']]);
        $this->assertSame(4.0, (float) Product::where('website_ref', 'p:1')->value('stock'));
        $o = Order::where('number', 'DT-1042')->firstOrFail();
        $this->assertSame('website', $o->source->value);
        $this->assertSame(6200000, (int) $o->total);
        $this->assertSame(6000000, (int) $o->subtotal);
        $this->assertSame(2, $o->status->value);
        $this->assertTrue(Customer::where('phone', '09127654321')->exists());
        $this->assertSame(1, LedgerEntry::count()); // فقط مرحله‌ی پرداخت‌شده

        $again = (new SiteImporter)->run($this->siteDb());
        $this->assertSame([0, 0, 0], [$again['orders'], $again['products'], $again['customers']]);
        $this->assertSame([2, 2, 2], [Order::count(), Product::count(), Customer::count()]);
    }

    public function test_dry_run_saves_nothing(): void
    {
        (new SiteImporter(true))->run($this->siteDb());
        $this->assertSame([0, 0], [Order::count(), Product::count()]);
    }

    public function test_bundles_posts_settings_materials_and_consistent_items(): void
    {
        $db = $this->siteDb();
        $db['PR'][0] += ['slug' => 'roya', 'days' => 10, 'dim' => '۲۰۰×۱۶۰', 'mat' => 'راش', 'col' => 'گردو', 'faq' => ['x']];
        $db['BU'] = [['id' => 9, 'n' => 'سرویس رویا', 'price' => 5500000, 'items' => [1, 2, 2], 'desc' => 'کامل']];
        $db['POSTS'] = [['id' => 1, 'slug' => 'a', 'title' => 'مقاله', 'body' => 'متن', 'date' => '۱۴۰۴/۰۹/۰۱', 'on' => 1]];
        $db['T'] = ['phone' => '031', 'shipFee' => '2000000', 'adminPhone' => '0912'];
        $db['IV'] = [['id' => 1, 'n' => 'ام‌دی‌اف', 'u' => 'ورق', 'q' => 42, 'm' => 20]];
        // سفارش سرویس: قطعات ۱ و ۲ و ۲ با مبلغ سرویس (کمتر از جمع قیمت قطعات)
        $db['OR'][] = ['id' => 'DT-1050', 'cu' => 'ر', 'ph' => '09125550000', 'ts' => 1766100000000, 'dsc' => 0, 'fee' => 0, 'tot' => 5500000, 'st' => 1,
            'lines' => [['id' => 1, 'q' => 1], ['id' => 2, 'q' => 2]], 'pay' => ['mode' => 'invoice']];
        $r = (new SiteImporter)->run($db);

        $this->assertSame([1, 1, 1, 1], [$r['bundles'], $r['posts'], $r['materials'], $r['settings'] >= 2 ? 1 : 0]);
        $this->assertSame('گردو', Product::where('website_ref', 'p:1')->value('color'));
        $this->assertSame(10, (int) Product::where('website_ref', 'p:1')->value('lead_days'));
        $b = Product::where('website_ref', 'b:9')->firstOrFail();
        $this->assertSame('bundle', $b->kind);
        $this->assertSame(5500000, (int) $b->price);
        $this->assertEqualsCanonicalizing([1, 2], collect($b->components)->pluck('qty')->all());
        $this->assertSame('۱۴۰۴/۰۹/۰۱', Post::firstOrFail()->published_text);
        $this->assertNull(SiteSetting::where('key', 'adminPhone')->first());
        $this->assertSame(42.0, (float) Material::firstOrFail()->stock);

        foreach (Order::with('items')->get() as $o) {
            $this->assertSame((int) $o->subtotal, (int) $o->items->sum(fn ($i) => $i->qty * $i->unit_price), $o->number . ': جمع اقلام با جمع سفارش یکی نیست');
        }
    }

    public function test_update_repairs_old_imports_and_syncs_site_progress(): void
    {
        $db = $this->siteDb();
        (new SiteImporter)->run($db);
        $o = Order::where('number', 'DT-1042')->firstOrFail();
        $o->items()->update(['unit_price' => 1]);                          // نمونه‌ی واردات قبلیِ ناهمخوان
        $db['OR'][0]['st'] = 4;
        $db['OR'][0]['pay']['parts'][1]['st'] = 1;
        $db['PR'][0]['p'] = 5200000;

        $r = (new SiteImporter(false, true))->run($db);
        $o->refresh();
        $this->assertSame(4, $o->status->value);
        $this->assertSame((int) $o->subtotal, (int) $o->items()->selectRaw('SUM(qty*unit_price) s')->value('s'));
        $this->assertSame(2, $o->payments()->where('status', 'received')->count());
        $this->assertSame(5200000, (int) Product::where('website_ref', 'p:1')->value('price'));
        $this->assertGreaterThanOrEqual(1, $r['repaired']);
        $this->assertSame(0, $r['orders']);
    }
}
