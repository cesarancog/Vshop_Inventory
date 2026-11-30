<?php

namespace App\Services\Forecasting;

/**
 * Daily demand forecasting with no external dependencies.
 *
 * Candidate models (moving average, weekday average, exponential smoothing,
 * damped Holt trend and damped Holt-Winters with a 7-day season) are fitted on
 * all but the last weeks of history, scored on those held-out weeks, and the
 * most accurate one is refitted on the full series.
 *
 * Scoring is based mainly on weekly totals: for slow-moving items an absolute
 * daily score would reward a model that always predicts zero.
 */
class DemandForecaster
{
    private const DAMPING = 0.9;

    private const SEASON = 7;

    /**
     * @param  array<int, float|int|null>  $series  oldest first; null marks a day the item could not be sold
     * @return array{method:string, daily:array<int,float>, wape:?float, sigma:float, holdout_days:int}
     */
    public function forecast(array $series, int $horizon): array
    {
        $series = $this->impute(array_values($series));
        $n = count($series);

        if ($n < 14) {
            throw new \InvalidArgumentException('At least 14 observations are required.');
        }

        $holdout = max(7, min(28, intdiv(intdiv($n, 4), 7) * 7));
        $train = array_slice($series, 0, $n - $holdout);
        $test = array_slice($series, $n - $holdout);

        $methods = ['moving_average', 'weekday_average', 'exponential_smoothing', 'damped_trend'];

        // The seasonal model needs several complete weeks to estimate weekday effects.
        if (count($train) >= 6 * self::SEASON) {
            $methods[] = 'holt_winters_weekly';
        }

        $best = null;

        foreach ($methods as $method) {
            $predicted = $this->run($method, $train, $holdout);
            $weekly = $this->weeklyError($test, $predicted);
            // Squared daily error separates models with similar weekly totals
            // (e.g. one that captures weekday effects) without favouring zero.
            $score = $weekly + 0.25 * $holdout * $this->rootMeanSquare($test, $predicted);

            if ($best === null || $score < $best['score'] - 1e-9) {
                $best = ['method' => $method, 'score' => $score, 'weekly' => $weekly, 'predicted' => $predicted];
            }
        }

        $actualTotal = array_sum($test);

        return [
            'method' => $best['method'],
            'daily' => $this->run($best['method'], $series, $horizon),
            'wape' => $actualTotal > 0 ? round(min(999, $best['weekly'] / $actualTotal * 100), 2) : null,
            'sigma' => $this->rootMeanSquare($test, $best['predicted']),
            'holdout_days' => $holdout,
        ];
    }

    private function rootMeanSquare(array $actual, array $predicted): float
    {
        $squares = array_map(fn ($a, $p) => ($a - $p) ** 2, $actual, $predicted);

        return sqrt(array_sum($squares) / max(1, count($squares)));
    }

    /** Fill unavailable days with the average of the same weekday on available days. */
    public function impute(array $series): array
    {
        $observed = array_filter($series, fn ($v) => $v !== null);
        $mean = $observed ? array_sum($observed) / count($observed) : 0.0;
        $byWeekday = [];

        foreach ($series as $i => $value) {
            if ($value !== null) {
                $byWeekday[$i % self::SEASON][] = $value;
            }
        }

        return array_map(
            fn ($value, $i) => $value !== null
                ? (float) $value
                : (isset($byWeekday[$i % self::SEASON])
                    ? array_sum($byWeekday[$i % self::SEASON]) / count($byWeekday[$i % self::SEASON])
                    : (float) $mean),
            $series,
            array_keys($series),
        );
    }

    /** @return array<int, float> */
    private function run(string $method, array $series, int $horizon): array
    {
        $values = match ($method) {
            'moving_average' => $this->movingAverage($series, $horizon),
            'weekday_average' => $this->weekdayAverage($series, $horizon),
            'exponential_smoothing' => $this->exponential($series, $horizon),
            'damped_trend' => $this->dampedTrend($series, $horizon),
            'holt_winters_weekly' => $this->holtWinters($series, $horizon),
        };

        return array_map(fn ($v) => max(0.0, $v), $values);
    }

    private function movingAverage(array $series, int $horizon): array
    {
        $window = array_slice($series, -28);

        return array_fill(0, $horizon, array_sum($window) / count($window));
    }

    private function weekdayAverage(array $series, int $horizon): array
    {
        $n = count($series);
        $start = max(0, $n - 8 * self::SEASON);
        $sums = [];

        for ($i = $start; $i < $n; $i++) {
            $sums[$i % self::SEASON][] = $series[$i];
        }

        $out = [];

        for ($h = 0; $h < $horizon; $h++) {
            $bucket = $sums[($n + $h) % self::SEASON] ?? [0];
            $out[] = array_sum($bucket) / count($bucket);
        }

        return $out;
    }

    private function exponential(array $series, int $horizon): array
    {
        $best = null;

        foreach ([0.05, 0.1, 0.2, 0.3] as $alpha) {
            $level = $this->initialLevel($series);
            $sse = 0.0;

            foreach ($series as $value) {
                $sse += ($value - $level) ** 2;
                $level += $alpha * ($value - $level);
            }

            if ($best === null || $sse < $best[0]) {
                $best = [$sse, $level];
            }
        }

        return array_fill(0, $horizon, $best[1]);
    }

    private function dampedTrend(array $series, int $horizon): array
    {
        $best = null;

        foreach ([0.05, 0.1, 0.2, 0.3] as $alpha) {
            foreach ([0.01, 0.05, 0.1] as $beta) {
                $level = $this->initialLevel($series);
                $trend = 0.0;
                $sse = 0.0;

                foreach ($series as $value) {
                    $predicted = $level + self::DAMPING * $trend;
                    $sse += ($value - $predicted) ** 2;
                    $previous = $level;
                    $level = $alpha * $value + (1 - $alpha) * $predicted;
                    $trend = $beta * ($level - $previous) + (1 - $beta) * self::DAMPING * $trend;
                }

                if ($best === null || $sse < $best[0]) {
                    $best = [$sse, $level, $trend];
                }
            }
        }

        return $this->project($best[1], $best[2], $horizon);
    }

    private function holtWinters(array $series, int $horizon): array
    {
        $m = self::SEASON;
        $n = count($series);
        $first = array_sum(array_slice($series, 0, $m)) / $m;
        $weeks = min(4, intdiv($n, $m));
        $initialSeason = [];

        for ($i = 0; $i < $m; $i++) {
            $sum = 0.0;

            for ($w = 0; $w < $weeks; $w++) {
                $weekMean = array_sum(array_slice($series, $w * $m, $m)) / $m;
                $sum += $series[$w * $m + $i] - $weekMean;
            }

            $initialSeason[$i] = $sum / $weeks;
        }

        $best = null;

        foreach ([0.05, 0.1, 0.2] as $alpha) {
            foreach ([0.01, 0.05] as $beta) {
                foreach ([0.05, 0.15, 0.3] as $gamma) {
                    $level = $first;
                    $trend = 0.0;
                    $season = $initialSeason;
                    $sse = 0.0;

                    foreach ($series as $t => $value) {
                        $s = $season[$t % $m];
                        $base = $level + self::DAMPING * $trend;
                        $sse += ($value - $base - $s) ** 2;
                        $previous = $level;
                        $level = $alpha * ($value - $s) + (1 - $alpha) * $base;
                        $trend = $beta * ($level - $previous) + (1 - $beta) * self::DAMPING * $trend;
                        $season[$t % $m] = $gamma * ($value - $level) + (1 - $gamma) * $s;
                    }

                    if ($best === null || $sse < $best[0]) {
                        $best = [$sse, $level, $trend, $season];
                    }
                }
            }
        }

        return array_map(
            fn ($v, $h) => $v + $best[3][($n + $h) % $m],
            $this->project($best[1], $best[2], $horizon),
            range(0, $horizon - 1),
        );
    }

    /** @return array<int, float> */
    private function project(float $level, float $trend, int $horizon): array
    {
        $out = [];
        $damped = 0.0;

        for ($h = 1; $h <= $horizon; $h++) {
            $damped += self::DAMPING ** $h;
            $out[] = $level + $damped * $trend;
        }

        return $out;
    }

    private function initialLevel(array $series): float
    {
        $head = array_slice($series, 0, 14);

        return array_sum($head) / count($head);
    }

    /** Sum of absolute errors between weekly totals. */
    private function weeklyError(array $actual, array $predicted): float
    {
        $error = 0.0;

        foreach (array_chunk($actual, self::SEASON) as $i => $week) {
            $error += abs(array_sum($week) - array_sum(array_slice($predicted, $i * self::SEASON, count($week))));
        }

        return $error;
    }
}
