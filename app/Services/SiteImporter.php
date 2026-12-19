<?php

namespace App\Services;

use App\Enums\OrderSource;
use App\Enums\PayMethod;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * انتقال یک‌طرفه‌ی داده‌ی سایت (db.json) به پنل.
 * فقط از فایل می‌خواند و هیچ چیز در سایت تغییر نمی‌کند.
 * اجرای چندباره بی‌خطر است: هر مورد با website_ref (و برای مشتری با موبایل) شناسایی می‌شود و تکراری ساخته نمی‌شود.
 */
class SiteImporter
{
    public array $report = [
        'categories' => 0, 'products' => 0, 'customers' => 0, 'orders' => 0, 'payments' => 0,
        'skipped' => 0, 'warnings' => [],
    ];

    public function __construct(private bool $dryRun = false)
    {
    }

    public static function locate(?string $path): ?string
    {
        $cands = array_filter([
            $path,
            config('decotak.site_db_path'),
            dirname(base_path()) . '/decotak-data/db.json',
        ]);
        foreach ($cands as $c) {
            if (is_file($c) && is_readable($c)) {
                return $c;
            }
        }

        return null;
    }

    public function run(array $db): array
    {
        NotifyService::silently(fn () => DB::transaction(function () use ($db) {
            $cats = $this->categories((array) ($db['CT'] ?? []));
            $products = $this->products((array) ($db['PR'] ?? []), $cats);
            $this->customers((array) ($db['CL'] ?? []));
            $this->orders((array) ($db['OR'] ?? []), $products);
            if ($this->dryRun) {
                DB::rollBack();
            }
        }));

        return $this->report;
    }

    /** @return array<string,int> کلید دسته‌ی سایت => شناسه */
    private function categories(array $ct): array
    {
        $map = [];
        foreach ($ct as $key => $name) {
            $name = trim((string) (is_array($name) ? ($name['n'] ?? $key) : $name));
            if ($name === '') {
                continue;
            }
            $cat = ProductCategory::firstOrCreate(['name' => $name]);
            $cat->wasRecentlyCreated && $this->report['categories']++;
            $map[(string) $key] = $cat->id;
        }

        return $map;
    }

    /** @return array<int,Product> شناسه‌ی سایت => محصول */
    private function products(array $pr, array $cats): array
    {
        $out = [];
        foreach ($pr as $p) {
            if (! is_array($p) || ! isset($p['id'])) {
                continue;
            }
            $ref = 'p:' . $p['id'];
            $product = Product::where('website_ref', $ref)->first();
            if ($product) {
                $this->report['skipped']++;
                $out[(int) $p['id']] = $product;

                continue;
            }
            $catId = $cats[(string) ($p['c'] ?? '')] ?? null;
            if (! $catId && ! empty($p['c'])) {
                $catId = ProductCategory::firstOrCreate(['name' => (string) $p['c']])->id;
            }
            $product = Product::create([
                'category_id' => $catId,
                'kind' => 'product',
                'name' => (string) ($p['n'] ?? 'محصول ' . $p['id']),
                'price' => max(0, (int) round((float) ($p['p'] ?? 0))),
                'description' => $p['d'] ?? null,
                'image' => ($p['img'] ?? '') !== '' ? $p['img'] : null,
                'active' => ! empty($p['on']),
                'show_on_site' => ! empty($p['on']),
                'website_ref' => $ref,
            ]);
            $stock = (int) ($p['s'] ?? 0);
            if ($stock > 0) {
                StockService::move($product, 'in', $stock, 'other', null, 'موجودی اولیه (انتقال از سایت)');
            }
            $out[(int) $p['id']] = $product;
            $this->report['products']++;
        }

        return $out;
    }

    private function customers(array $cl): void
    {
        foreach ($cl as $phone => $c) {
            $phone = $this->phone((string) $phone);
            if (! $phone || ! is_array($c)) {
                continue;
            }
            $this->customer($phone, $c);
        }
    }

    private function customer(string $phone, array $c = [], ?string $nameFallback = null): Customer
    {
        $cust = Customer::where('phone', $phone)->first();
        if ($cust) {
            return $cust;
        }
        $since = ! empty($c['since']) ? $this->date($c['since']) : null;
        $cust = new Customer([
            'name' => trim((string) ($c['name'] ?? '')) ?: ($nameFallback ?: $phone),
            'phone' => $phone,
            'email' => ($c['em'] ?? '') !== '' ? $c['em'] : null,
            'address' => ($c['ad'] ?? '') !== '' ? $c['ad'] : null,
            'points' => max(0, (int) ($c['pts'] ?? 0)),
            'lifetime_spent' => max(0, (int) ($c['life'] ?? 0)),
            'website_ref' => 'c:' . $phone,
        ]);
        $since && $cust->forceFill(['created_at' => $since]);
        $cust->save();
        $this->report['customers']++;

        return $cust;
    }

    private function orders(array $or, array $products): void
    {
        foreach (array_reverse(array_values($or)) as $o) {
            if (! is_array($o) || empty($o['id'])) {
                continue;
            }
            $number = (string) $o['id'];
            $ref = 'o:' . $number;
            if (Order::where('website_ref', $ref)->exists()) {
                $this->report['skipped']++;

                continue;
            }
            if (Order::where('number', $number)->exists()) {
                $this->report['warnings'][] = "شماره‌ی {$number} از قبل در پنل هست (با منبع دیگر)؛ رد شد.";

                continue;
            }
            $phone = $this->phone((string) ($o['ph'] ?? ''));
            if (! $phone) {
                $this->report['warnings'][] = "سفارش {$number}: موبایل نامعتبر؛ رد شد.";

                continue;
            }
            $cust = $this->customer($phone, ['ad' => $o['ad'] ?? '', 'em' => $o['em'] ?? ''], (string) ($o['cu'] ?? ''));
            $at = $this->date($o['ts'] ?? null) ?? now();
            $discount = max(0, (int) ($o['dsc'] ?? 0));
            $fee = max(0, (int) ($o['fee'] ?? 0));
            $net = max(0, (int) ($o['tot'] ?? 0));          // در سایت: جمع پس از تخفیف و بدون هزینه‌ی ارسال
            $pay = is_array($o['pay'] ?? null) ? $o['pay'] : [];
            $gateway = ($pay['mode'] ?? '') === 'gateway';

            $order = new Order([
                'number' => $number,
                'source' => OrderSource::Website->value,
                'customer_id' => $cust->id,
                'status' => max(0, min(7, (int) ($o['st'] ?? 0))),
                'priority' => 'normal',
                'subtotal' => $net + $discount,
                'discount' => $discount,
                'shipping' => $fee,
                'total' => $net + $fee,
                'pay_method' => $gateway && count((array) ($pay['parts'] ?? [])) > 1 ? PayMethod::Installment->value : PayMethod::Cash->value,
                'note' => trim((string) ($o['note'] ?? '')) ?: null,
                'delivery_address' => ($o['ad'] ?? '') !== '' ? $o['ad'] : null,
                'website_ref' => $ref,
            ]);
            $order->forceFill(['created_at' => $at, 'updated_at' => $at]);
            $order->save();

            foreach ((array) ($o['lines'] ?? []) as $line) {
                $prod = $products[(int) ($line['id'] ?? 0)] ?? null;
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $prod?->id,
                    'name' => $prod?->name ?? 'محصول حذف‌شده‌ی سایت',
                    'qty' => max(1, (int) ($line['q'] ?? 1)),
                    'unit_price' => (int) ($prod?->price ?? 0),
                ]);
            }

            if ($gateway) {
                foreach ((array) ($pay['parts'] ?? []) as $part) {
                    $paid = ! empty($part['st']);
                    Payment::create([
                        'order_id' => $order->id,
                        'method' => (($part['k'] ?? 'now') === 'now' ? PayMethod::Cash : PayMethod::Installment)->value,
                        'amount' => max(0, (int) ($part['a'] ?? 0)),
                        'status' => ($paid ? PaymentStatus::Received : PaymentStatus::Pending)->value,
                        'paid_on' => $paid ? $at->toDateString() : null,
                        'note' => 'پرداخت آنلاین سایت',
                    ]);
                    $this->report['payments']++;
                }
            }
            $this->report['orders']++;
        }
    }

    private function phone(string $p): ?string
    {
        $p = strtr($p, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);
        $p = preg_replace('/\D/', '', $p);
        if (str_starts_with($p, '98') && strlen($p) === 12) {
            $p = '0' . substr($p, 2);
        }
        if (strlen($p) === 10 && $p[0] === '9') {
            $p = '0' . $p;
        }

        return preg_match('/^09\d{9}$/', $p) ? $p : null;
    }

    private function date(mixed $v): ?Carbon
    {
        if (is_numeric($v)) {
            $n = (float) $v;

            return Carbon::createFromTimestamp((int) ($n > 1e11 ? $n / 1000 : $n));
        }

        return null;
    }
}
