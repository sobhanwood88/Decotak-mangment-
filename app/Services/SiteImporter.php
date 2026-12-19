<?php

namespace App\Services;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PayMethod;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Material;
use App\Models\OrderStatusLog;
use App\Models\Post;
use App\Models\SiteSetting;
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
        'categories' => 0, 'products' => 0, 'bundles' => 0, 'posts' => 0, 'settings' => 0, 'materials' => 0,
        'customers' => 0, 'orders' => 0, 'payments' => 0, 'updated' => 0, 'repaired' => 0,
        'skipped' => 0, 'warnings' => [],
    ];

    /** $update: داده‌ی موجود را با سایت هم‌خوان می‌کند (مشخصات محصول، سفارش‌ها، پرداخت‌ها) */
    public function __construct(private bool $dryRun = false, private bool $update = false, private bool $live = false)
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

    /** مشخصات محصول/مقاله/تنظیمات فقط در انتقال دستی با --update از سایت بازنویسی می‌شود؛ همگام‌سازی خودکار ویرایش‌های پنل را پاک نمی‌کند */
    private function refreshCatalog(): bool
    {
        return $this->update && ! $this->live;
    }

    public function run(array $db): array
    {
        // live (همگام‌سازی خودکار): سفارش‌های تازه‌ی سایت اعلان می‌دهند؛ انتقال اولیه/دستی ساکت است
        $run = fn () => DB::transaction(function () use ($db) {
            $cats = $this->categories((array) ($db['CT'] ?? []));
            $products = $this->products((array) ($db['PR'] ?? []), $cats);
            $this->bundles((array) ($db['BU'] ?? []), $products);
            $this->posts((array) ($db['POSTS'] ?? []));
            $this->settings((array) ($db['T'] ?? []));
            $this->materials((array) ($db['IV'] ?? []));
            $this->customers((array) ($db['CL'] ?? []));
            $this->orders((array) ($db['OR'] ?? []), $products);
            if ($this->dryRun) {
                DB::rollBack();
            }
        });
        $this->live ? $run() : NotifyService::silently($run);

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

    private const PRODUCT_KEYS = ['id', 'n', 'c', 'p', 's', 'on', 'img', 'd', 'slug', 'days', 'dim', 'mat', 'col', 'a', 'seoTitle', 'seoDesc'];

    private function productFields(array $p, ?int $catId): array
    {
        $extra = array_diff_key($p, array_flip(self::PRODUCT_KEYS));

        return [
            'category_id' => $catId,
            'name' => (string) ($p['n'] ?? 'محصول ' . ($p['id'] ?? '')),
            'price' => max(0, (int) round((float) ($p['p'] ?? 0))),
            'description' => ($p['d'] ?? '') !== '' ? $p['d'] : null,
            'image' => ($p['img'] ?? '') !== '' ? $p['img'] : null,
            'active' => ! empty($p['on']),
            'show_on_site' => ! empty($p['on']),
            'slug' => ($p['slug'] ?? '') !== '' ? $p['slug'] : null,
            'lead_days' => isset($p['days']) && is_numeric($p['days']) ? (int) $p['days'] : null,
            'dimensions' => ($p['dim'] ?? '') !== '' ? $p['dim'] : null,
            'material' => ($p['mat'] ?? '') !== '' ? $p['mat'] : null,
            'color' => ($p['col'] ?? '') !== '' ? (is_array($p['col']) ? implode('، ', $p['col']) : $p['col']) : null,
            'age_group' => (string) (($p['a'] ?? '') ?: 'adult'),
            'seo_title' => ($p['seoTitle'] ?? '') !== '' ? $p['seoTitle'] : null,
            'seo_desc' => ($p['seoDesc'] ?? '') !== '' ? $p['seoDesc'] : null,
            'site_extra' => $extra ?: null,
        ];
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
            $catId = $cats[(string) ($p['c'] ?? '')] ?? null;
            if (! $catId && ! empty($p['c'])) {
                $catId = ProductCategory::firstOrCreate(['name' => (string) $p['c']])->id;
            }
            $product = Product::where('website_ref', $ref)->first();
            if ($product) {
                if ($this->refreshCatalog()) {
                    $product->fill($this->productFields($p, $catId))->save();
                    $product->wasChanged() && $this->report['updated']++;
                } else {
                    $this->report['skipped']++;
                }
                $out[(int) $p['id']] = $product;

                continue;
            }
            $product = Product::create(['kind' => 'product', 'website_ref' => $ref] + $this->productFields($p, $catId));
            $stock = (int) ($p['s'] ?? 0);
            if ($stock > 0) {
                StockService::move($product, 'in', $stock, 'other', null, 'موجودی اولیه (انتقال از سایت)');
            }
            $out[(int) $p['id']] = $product;
            $this->report['products']++;
        }

        return $out;
    }

    /** سرویس‌های کامل سایت (BU) ← محصول از نوع «سرویس» با اجزا */
    private function bundles(array $bu, array $products): void
    {
        foreach ($bu as $b) {
            if (! is_array($b) || ! isset($b['id'])) {
                continue;
            }
            $ref = 'b:' . $b['id'];
            $count = array_count_values(array_map('intval', (array) ($b['items'] ?? [])));
            $components = [];
            foreach ($count as $siteId => $qty) {
                if (isset($products[$siteId])) {
                    $components[] = ['product_id' => $products[$siteId]->id, 'qty' => $qty];
                } else {
                    $this->report['warnings'][] = "سرویس «" . ($b['n'] ?? $b['id']) . "»: محصول {$siteId} در سایت وجود ندارد.";
                }
            }
            $fields = [
                'kind' => 'bundle',
                'name' => (string) ($b['n'] ?? 'سرویس ' . $b['id']),
                'price' => max(0, (int) round((float) ($b['price'] ?? 0))),
                'description' => ($b['desc'] ?? '') !== '' ? $b['desc'] : null,
                'image' => ($b['img'] ?? '') !== '' ? $b['img'] : null,
                'active' => ! (isset($b['on']) && (string) $b['on'] === '0'),
                'show_on_site' => ! (isset($b['on']) && (string) $b['on'] === '0'),
                'slug' => ($b['slug'] ?? '') !== '' ? $b['slug'] : null,
                'age_group' => (string) (($b['a'] ?? '') ?: 'adult'),
                'components' => $components,
                'site_extra' => array_diff_key($b, array_flip(['id', 'n', 'price', 'desc', 'img', 'on', 'slug', 'a', 'items'])) ?: null,
            ];
            $m = Product::where('website_ref', $ref)->first();
            if ($m) {
                $this->refreshCatalog() ? ($m->fill($fields)->save() && $m->wasChanged() && $this->report['updated']++) : $this->report['skipped']++;

                continue;
            }
            Product::create($fields + ['website_ref' => $ref]);
            $this->report['bundles']++;
        }
    }

    private function posts(array $posts): void
    {
        foreach ($posts as $p) {
            if (! is_array($p) || ! isset($p['id'])) {
                continue;
            }
            $ref = 'a:' . $p['id'];
            $fields = [
                'title' => (string) ($p['title'] ?? 'مقاله ' . $p['id']),
                'slug' => ($p['slug'] ?? '') !== '' ? $p['slug'] : null,
                'excerpt' => $p['excerpt'] ?? null,
                'body' => $p['body'] ?? null,
                'seo_title' => $p['seoTitle'] ?? null,
                'seo_desc' => $p['seoDesc'] ?? null,
                'published_text' => $p['date'] ?? null,
                'active' => ! empty($p['on']),
                'extra' => array_diff_key($p, array_flip(['id', 'title', 'slug', 'excerpt', 'body', 'seoTitle', 'seoDesc', 'date', 'on'])) ?: null,
            ];
            $m = Post::where('website_ref', $ref)->first();
            if ($m) {
                $this->refreshCatalog() ? ($m->fill($fields)->save() && $m->wasChanged() && $this->report['updated']++) : $this->report['skipped']++;

                continue;
            }
            Post::create($fields + ['website_ref' => $ref]);
            $this->report['posts']++;
        }
    }

    /** تنظیمات سایت (T). کلیدهای خصوصی سایت (شماره‌ی مدیر، وضعیت پیامک) وارد نمی‌شوند. */
    private function settings(array $t): void
    {
        foreach ($t as $k => $v) {
            $k = (string) $k;
            if (in_array($k, ['adminPhone', 'adminEmail', 'prodPhone', 'smsOn', 'mailOn', 'testMode'], true)) {
                continue;
            }
            $val = is_scalar($v) || $v === null ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE);
            $m = SiteSetting::where('key', $k)->first();
            if ($m) {
                $this->refreshCatalog() && $m->value !== $val ? ($m->update(['value' => $val]) && $this->report['updated']++) : $this->report['skipped']++;

                continue;
            }
            SiteSetting::create(['key' => $k, 'value' => $val]);
            $this->report['settings']++;
        }
    }

    /** مواد اولیه‌ی سایت (IV: n نام، u واحد، q موجودی، m حداقل) */
    private function materials(array $iv): void
    {
        foreach ($iv as $x) {
            if (! is_array($x) || trim((string) ($x['n'] ?? '')) === '') {
                continue;
            }
            $name = trim((string) $x['n']);
            if (Material::where('name', $name)->exists()) {
                $this->report['skipped']++;

                continue;
            }
            $m = Material::create(['name' => $name, 'unit' => (string) (($x['u'] ?? '') ?: 'عدد'), 'min_stock' => max(0, (float) ($x['m'] ?? 0))]);
            $q = max(0, (float) ($x['q'] ?? 0));
            $q > 0 && StockService::move($m, 'in', $q, 'other', null, 'موجودی اولیه (انتقال از سایت)');
            $this->report['materials']++;
        }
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
            if ($existing = Order::where('website_ref', $ref)->first()) {
                $this->update ? $this->repairOrder($existing, $o, $products) : $this->report['skipped']++;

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
            // سفارش قدیمی (بیش از یک روز) هیچ‌وقت اعلان «سفارش جدید» نمی‌دهد
            $prevSilent = NotifyService::$silent;
            NotifyService::$silent = $prevSilent || $at->lt(now()->subDay());
            if ($order->status->value >= OrderStatus::Warehouse->value) {
                $order->stock_deducted_at = $at;       // سایت موجودی را در همان مرحله کم کرده است
            }
            $order->save();
            $this->history($order, $o, $at);

            $this->items($order, $o, $products);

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
            NotifyService::$silent = $prevSilent;
            $this->report['orders']++;
        }
    }

    /** تاریخچه‌ی متنی سایت (h) ← ردیف‌های زمان‌دار؛ زمانِ هر خط از انتهای خودش خوانده می‌شود */
    private function history(Order $order, array $o, Carbon $fallback): void
    {
        foreach ((array) ($o['h'] ?? []) as $i => $line) {
            $line = trim((string) $line);
            if ($line === '' || ($i === 0 && str_starts_with($line, 'ثبت سفارش'))) {
                continue;
            }
            OrderStatusLog::record($order, null, null, mb_substr($line, 0, 480), $this->lineTime($line) ?? $fallback, null);
        }
    }

    /** «تأیید · ۱۴۰۵/۹/۲۰، ۱۲:۴۰:۱۰» (خروجی toLocaleString('fa-IR') مرورگر) */
    private function lineTime(string $line): ?Carbon
    {
        $l = \App\Support\Jalali::latin($line);
        if (! preg_match('#(\d{4})/(\d{1,2})/(\d{1,2}).*?(\d{1,2}):(\d{2})(?::(\d{2}))?#u', $l, $m)) {
            return null;
        }
        [$gy, $gm, $gd] = \App\Support\Jalali::toGregorian((int) $m[1], (int) $m[2], (int) $m[3]);
        try {
            return Carbon::create($gy, $gm, $gd, (int) $m[4], (int) $m[5], (int) ($m[6] ?? 0), config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * اقلام سفارش. سایت فقط شناسه و تعداد را نگه می‌دارد و سرویس کامل را به قطعاتش باز می‌کند؛ پس مبلغ هر ردیف
     * به نسبت قیمت فعلی قطعات تقسیم می‌شود تا جمع اقلام دقیقاً با جمع سفارش سایت برابر بماند.
     */
    private function items(Order $order, array $o, array $products): void
    {
        $target = (int) $order->subtotal;
        $lines = [];
        foreach ((array) ($o['lines'] ?? []) as $line) {
            $prod = $products[(int) ($line['id'] ?? 0)] ?? null;
            $lines[] = ['prod' => $prod, 'qty' => max(1, (int) ($line['q'] ?? 1)), 'w' => $prod ? (int) $prod->price * max(1, (int) ($line['q'] ?? 1)) : 0];
        }
        if (! $lines) {
            $target > 0 && OrderItem::create(['order_id' => $order->id, 'name' => (string) (($o['it'] ?? '') ?: 'سفارش سایت'), 'qty' => 1, 'unit_price' => $target]);

            return;
        }
        $weight = array_sum(array_column($lines, 'w'));
        if ($weight <= 0) {
            $weight = array_sum(array_column($lines, 'qty'));
            foreach ($lines as &$l) {
                $l['w'] = $l['qty'];
            }
            unset($l);
        }
        $given = 0;
        foreach ($lines as &$l) {
            $l['total'] = intdiv($target * $l['w'], $weight);
            $given += $l['total'];
        }
        unset($l);
        $rest = $target - $given;                       // باقی‌مانده‌ی تقسیم صحیح ← به ردیف‌ها یک‌به‌یک
        for ($i = 0; $rest > 0 && $lines; $i = ($i + 1) % count($lines), $rest--) {
            $lines[$i]['total']++;
        }
        $leftover = 0;
        foreach ($lines as $l) {
            $unit = intdiv($l['total'], $l['qty']);
            $leftover += $l['total'] - $unit * $l['qty'];
            OrderItem::create(['order_id' => $order->id, 'product_id' => $l['prod']?->id, 'name' => $l['prod']?->name ?? 'محصول حذف‌شده‌ی سایت', 'qty' => $l['qty'], 'unit_price' => $unit]);
        }
        $leftover > 0 && OrderItem::create(['order_id' => $order->id, 'name' => 'تعدیل تقسیم مبلغ سرویس', 'qty' => 1, 'unit_price' => $leftover]);
    }

    /** سفارش واردشده‌ی قبلی را با سایت هم‌خوان می‌کند: اقلام ناهمخوان، مرحله‌ی جلوتر و پرداخت‌های تسویه‌شده. */
    private function repairOrder(Order $order, array $o, array $products): void
    {
        $changed = false;
        $at = $this->date($o['ts'] ?? null);
        if ($at && abs($order->created_at->diffInSeconds($at)) > 60) {
            $order->forceFill(['created_at' => $at])->saveQuietly();      // زمان ثبت واقعی مشتری
            $changed = true;
        }
        if (! empty($o['h']) && ! $order->statusLogs()->whereNull('to_status')->exists()) {
            $this->history($order, $o, $at ?? $order->created_at);
            $changed = true;
        }
        $sum = (int) $order->items()->selectRaw('COALESCE(SUM(qty * unit_price), 0) as s')->value('s');
        if ($sum !== (int) $order->subtotal) {
            $order->items()->delete();
            $this->items($order, $o, $products);
            $changed = true;
        }
        $st = max(0, min(7, (int) ($o['st'] ?? 0)));
        if ($st > $order->status->value) {
            OrderStatusLog::record($order, $order->status->value, $st, 'همگام‌سازی از سایت');
            $order->forceFill(['status' => $st])->saveQuietly();
            $changed = true;
        }
        $pay = is_array($o['pay'] ?? null) ? $o['pay'] : [];
        if (($pay['mode'] ?? '') === 'gateway') {
            $payments = $order->payments()->orderBy('id')->get()->values();
            foreach (array_values((array) ($pay['parts'] ?? [])) as $i => $part) {
                $p = $payments[$i] ?? null;
                if ($p && ! empty($part['st']) && $p->status !== PaymentStatus::Received) {
                    $p->update(['status' => PaymentStatus::Received->value, 'paid_on' => $p->paid_on ?? now()->toDateString()]);
                    $changed = true;
                }
            }
        }
        $changed && $this->report['repaired']++;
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
