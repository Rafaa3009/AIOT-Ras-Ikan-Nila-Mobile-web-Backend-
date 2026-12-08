<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Forecast\ForecastRequest;
use App\Http\Resources\ForecastResource;
use App\Models\Pond;
use App\Services\Forecast\ForecastService;

class ForecastController extends Controller
{
    public function __construct(
        protected ForecastService $forecastService
    ) {}

    /**
     * GET /api/v1/ponds/{pond}/forecast
     */
    public function show(ForecastRequest $request, Pond $pond): ForecastResource
    {
        $parameters = $request->validated('parameters');
        $horizonHours = $request->validated('horizon_hours');

        return new ForecastResource(
            $this->forecastService->forecast(
                $pond,
                $horizonHours !== null ? (int) $horizonHours : null,
                is_array($parameters) ? array_values($parameters) : null
            )
        );
    }
}
