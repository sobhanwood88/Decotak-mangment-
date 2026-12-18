<?php

namespace Tests\Feature;

use App\Models\Customer;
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
}
