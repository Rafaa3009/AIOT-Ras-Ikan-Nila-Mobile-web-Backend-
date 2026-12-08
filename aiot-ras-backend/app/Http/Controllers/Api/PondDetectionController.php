<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DetectionEventResource;
use App\Models\DetectionEvent;
use App\Models\Pond;
use App\Services\Detection\DetectionQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PondDetectionController extends Controller
{
    public function __construct(
        protected DetectionQueryService $detectionService
    ) {}

    /**
     * GET /api/v1/ponds/{pond}/detections
     */
    public function index(Request $request, Pond $pond): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'label' => ['nullable', 'string', 'max:50'],
            'source_mode' => ['nullable', 'string', 'in:kolam,sampel'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 15);
        $events = $this->detectionService->paginate($pond, $validated, $perPage);

        return DetectionEventResource::collection($events);
    }

    /**
     * GET /api/v1/ponds/{pond}/detections/latest
     */
    public function latest(Pond $pond): JsonResponse
    {
        return response()->json($this->detectionService->latest($pond));
    }

    /**
     * GET /api/v1/ponds/{pond}/detections/{event}/snapshot
     */
    public function snapshot(Pond $pond, DetectionEvent $event): StreamedResponse
    {
        return $this->detectionService->snapshot($pond, $event);
    }
}
