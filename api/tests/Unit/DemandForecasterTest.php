<?php

namespace Tests\Unit;

use App\Services\Forecasting\DemandForecaster;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

class DemandForecasterTest extends TestCase
{
    public function test_constant_demand_stays_constant(): void
    {
        $result = (new DemandForecaster)->forecast(array_fill(0, 84, 5), 14);

        $this->assertCount(14, $result['daily']);
        $this->assertEqualsWithDelta(70, array_sum($result['daily']), 0.5);
        $this->assertEqualsWithDelta(0, $result['sigma'], 0.05);
    }

    public function test_a_weekly_pattern_is_reproduced(): void
    {
        $week = [2, 2, 2, 2, 6, 10, 1];
        $series = array_merge(...array_fill(0, 16, $week));

        $daily = (new DemandForecaster)->forecast($series, 7)['daily'];

        foreach ($week as $i => $expected) {
            $this->assertEqualsWithDelta($expected, $daily[$i], 0.75, "day {$i}");
        }
    }

    public function test_forecasts_are_never_negative(): void
    {
        $falling = array_map(fn ($i) => max(0, 20 - intdiv($i, 3)), range(0, 70));

        foreach ((new DemandForecaster)->forecast($falling, 90)['daily'] as $value) {
            $this->assertGreaterThanOrEqual(0, $value);
        }
    }

    public function test_unavailable_days_are_not_counted_as_zero_demand(): void
    {
        $series = array_fill(0, 56, 4);

        foreach (range(40, 55) as $i) {
            $series[$i] = null;
        }

        $this->assertEqualsWithDelta(28, array_sum((new DemandForecaster)->forecast($series, 7)['daily']), 0.5);
    }

    public function test_too_little_data_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new DemandForecaster)->forecast([1, 2, 3], 7);
    }

    public function test_money_is_exact_in_cents(): void
    {
        $this->assertSame(1999, Money::cents('19.99'));
        $this->assertSame('0.30', Money::decimal(Money::cents(0.1) + Money::cents(0.2)));
        $this->assertSame(333, Money::percentOf(999, 33.3333));
    }
}
