<?php

use App\Services\ForecastService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('forecasts:generate {--horizon=* : Days ahead (7, 30 or 90)}', function (ForecastService $forecasts) {
    $horizons = array_map('intval', $this->option('horizon')) ?: ForecastService::HORIZONS;

    foreach ($horizons as $horizon) {
        if (! in_array($horizon, ForecastService::HORIZONS, true)) {
            $this->error("Unsupported horizon: {$horizon}");

            return 1;
        }

        $count = $forecasts->generate($horizon);
        $this->info("{$horizon}-day horizon: {$count} forecasts.");
    }

    return 0;
})->purpose('Recalculate sales forecasts and restock suggestions');

// Run "php artisan schedule:work" (or a cron / Task Scheduler entry) to enable.
Schedule::command('forecasts:generate')->dailyAt('01:00')->withoutOverlapping();
