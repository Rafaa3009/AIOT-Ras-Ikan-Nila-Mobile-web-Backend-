<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Detection\StoreDetectionRequest;
use App\Models\Device;
use App\Services\Detection\DetectionIngestService;
use Illuminate\Http\JsonResponse;

class DeviceDetectionController extends Controller
{
    public function __construct(
        protected DetectionIngestService $ingestService
    ) {}

    /**
     * POST /api/v1/device/detections
     */
    public function store(StoreDetectionRequest $request): JsonResponse
    {
        /** @var Device $device */
        $device = $request->attributes->get('device');

        $result = $this->ingestService->ingest(
            $device,
            $request->validated(),
            $request->file('snapshot')
        );

        return response()->json(array_merge([
            'message' => (string) __('detection.received', [], 'id'),
        ], $result), 201);
    }
}
