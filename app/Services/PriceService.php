<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\PriceAdjustment;
use App\Models\Product;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/** افزایش قیمت درصدی (ماهانه، سالانه یا دستی) با ثبت قیمت قدیم و جدید هر محصول */
class PriceService
{
    public static function apply(float $percent, string $scope, ?int $categoryId, string $period, ?User $by, ?string $note = null, int $roundTo = 1000): PriceAdjustment
    {
        if ($percent <= -90 || $percent > 500 || $percent == 0.0) {
            throw new DomainException('درصد نامعتبر است.');
        }
        if ($scope === 'category' && ! $categoryId) {
            throw new DomainException('دسته را انتخاب کنید.');
        }
        $roundTo = max(1, $roundTo);

        return DB::transaction(function () use ($percent, $scope, $categoryId, $period, $by, $note, $roundTo) {
            $adj = PriceAdjustment::create([
                'scope' => $scope, 'category_id' => $scope === 'category' ? $categoryId : null,
                'percent' => $percent, 'period' => $period, 'note' => $note, 'applied_by' => $by?->id,
            ]);
            $q = Product::query()->lockForUpdate();
            if ($scope === 'category') {
                $q->where('category_id', $categoryId);
            }
            foreach ($q->get() as $p) {
                $old = (int) $p->price;
                $new = (int) (round($old * (1 + $percent / 100) / $roundTo) * $roundTo);
                if ($new === $old) {
                    continue;
                }
                $adj->items()->create(['product_id' => $p->id, 'old_price' => $old, 'new_price' => $new]);
                $p->price = $new;
                $p->lock_version = $p->lock_version + 1;
                $p->save();
            }
            ActivityLog::record('custom', $adj, null, ['percent' => $percent, 'items' => $adj->items()->count()], 'افزایش قیمت ' . $percent . '٪');

            return $adj;
        });
    }
}
