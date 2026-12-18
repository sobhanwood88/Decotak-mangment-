<?php

namespace Tests\Unit;

use App\Support\Jalali;
use PHPUnit\Framework\TestCase;

class JalaliTest extends TestCase
{
    public function test_nowruz_1404(): void
    {
        $this->assertSame([1404, 1, 1], Jalali::toJalali(2025, 3, 21));
        $this->assertSame([2025, 3, 21], Jalali::toGregorian(1404, 1, 1));
    }

    public function test_known_dates(): void
    {
        $this->assertSame([1403, 12, 30], Jalali::toJalali(2025, 3, 20)); // 1403 کبیسه است
        $this->assertSame([1405, 1, 1], Jalali::toJalali(2026, 3, 21));
        $this->assertSame([1405, 9, 27], Jalali::toJalali(2026, 12, 18));
    }

    public function test_round_trip_for_many_days(): void
    {
        for ($t = strtotime('2015-01-01'); $t < strtotime('2035-01-01'); $t += 86400 * 3) {
            [$gy, $gm, $gd] = array_map('intval', explode('-', date('Y-n-j', $t)));
            [$jy, $jm, $jd] = Jalali::toJalali($gy, $gm, $gd);
            $this->assertSame([$gy, $gm, $gd], Jalali::toGregorian($jy, $jm, $jd), date('Y-m-d', $t));
        }
    }

    public function test_parse_accepts_persian_digits_and_rejects_garbage(): void
    {
        $this->assertSame('2025-03-21', Jalali::parse('۱۴۰۴/۰۱/۰۱'));
        $this->assertSame('2025-03-21', Jalali::parse('1404-1-1'));
        $this->assertNull(Jalali::parse('1404/13/01'));
        $this->assertNull(Jalali::parse('1404/07/31'));
        $this->assertNull(Jalali::parse('abc'));
        $this->assertNull(Jalali::parse(''));
    }

    public function test_display_uses_persian_digits(): void
    {
        $this->assertSame('۱۴۰۴/۰۱/۰۱', Jalali::date('2025-03-21'));
    }
}
