<?php

namespace Tests\Unit;

use App\Services\Forecast\HoltLinearForecaster;
use Tests\TestCase;

class HoltLinearForecasterTest extends TestCase
{
    public function test_damped_trend_forecasts_lower_than_undamped_on_rising_series(): void
    {
        $values = [];

        for ($index = 0; $index < 24; $index++) {
            $values[] = 7.0 + $index * 0.1;
        }

        $forecaster = app(HoltLinearForecaster::class);
        $damped = $forecaster->forecast($values, 12, null, null, 0.9);
        $undamped = $forecaster->forecast($values, 12, null, null, 1.0);

        $this->assertGreaterThan(end($values), $damped['forecast'][12]);
        $this->assertLessThan($undamped['forecast'][12], $damped['forecast'][12]);
    }

    public function test_damped_forecast_follows_phi_geometric_sum(): void
    {
        $values = [7.0, 7.2, 7.4, 7.6, 7.8];

        $model = app(HoltLinearForecaster::class)->forecast($values, 3, 0.5, 0.3, 0.9);
        $phi = 0.9;

        $this->assertEqualsWithDelta(
            $model['level'] + $phi * $model['trend'],
            $model['forecast'][1],
            1e-9
        );
        $this->assertEqualsWithDelta(
            $model['level'] + ($phi + $phi ** 2) * $model['trend'],
            $model['forecast'][2],
            1e-9
        );
        $this->assertEqualsWithDelta(
            $model['level'] + ($phi + $phi ** 2 + $phi ** 3) * $model['trend'],
            $model['forecast'][3],
            1e-9
        );
    }

    public function test_phi_one_equals_classic_holt(): void
    {
        $values = [7.0, 7.1, 7.3, 7.2, 7.4];

        $forecaster = app(HoltLinearForecaster::class);
        $classic = $forecaster->forecast($values, 4, 0.5, 0.3, 1.0);

        $this->assertEqualsWithDelta(
            $classic['level'] + 4 * $classic['trend'],
            $classic['forecast'][4],
            1e-9
        );
    }

    public function test_flat_series_stays_flat_with_damping(): void
    {
        $model = app(HoltLinearForecaster::class)->forecast(array_fill(0, 12, 7.2), 6);

        $this->assertEqualsWithDelta(0.0, $model['trend'], 1e-9);

        foreach ($model['forecast'] as $value) {
            $this->assertEqualsWithDelta(7.2, $value, 1e-9);
        }
    }
}
