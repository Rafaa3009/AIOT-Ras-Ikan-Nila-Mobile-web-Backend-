<?php

namespace App\Services\Detection;

use App\Models\DetectionEvent;
use App\Models\Pond;
use App\Models\Threshold;
use App\Services\Forecast\ForecastService;
use App\Support\FishHealthCatalog;
use App\Support\SensorParameter;
use App\Support\ThresholdEvaluator;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DetectionQueryService
{
    public function __construct(
        private readonly DetectionRecommendationBuilder $recommendations,
        private readonly DetectionAlertManager $alertManager,
        private readonly ForecastService $forecast
    ) {}

    /**
     * @param  array{from?: string|null, to?: string|null, label?: string|null, source_mode?: string|null}  $filters
     */
    public function paginate(Pond $pond, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = DetectionEvent::query()
            ->where('pond_id', $pond->id)
            ->orderByDesc('detected_at')
            ->orderByDesc('id');

        if (! empty($filters['from'])) {
            $query->where('detected_at', '>=', Carbon::parse($filters['from'])->utc());
        }

        if (! empty($filters['to'])) {
            $query->where('detected_at', '<=', Carbon::parse($filters['to'])->utc());
        }

        if (! empty($filters['label'])) {
            $query->where('label', $filters['label']);
        }

        if (! empty($filters['source_mode'])) {
            $query->where('source_mode', $filters['source_mode']);
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Ringkasan deteksi terbaru per label beserta rekomendasi gabungan.
     *
     * @return array<string, mixed>
     */
    public function latest(Pond $pond): array
    {
        $this->alertManager->resolveStale($pond->id);

        $latestEvents = DetectionEvent::query()
            ->where('pond_id', $pond->id)
            ->whereRaw(
                'detected_at = (select max(d2.detected_at) from detection_events d2 where d2.pond_id = detection_events.pond_id and d2.label = detection_events.label)'
            )
            ->orderByDesc('detected_at')
            ->orderByDesc('id')
            ->get()
            ->unique('label')
            ->values();

        $totals = DetectionEvent::query()
            ->where('pond_id', $pond->id)
            ->selectRaw('label, SUM(count) as total')
            ->groupBy('label')
            ->pluck('total', 'label');

        $reading = $pond->latestReading()->first();
        $thresholds = Threshold::all()->keyBy('parameter');
        $parameters = $this->parameterStates($reading, $thresholds);

        $labels = [];
        $detectionsForRecommendation = [];

        foreach ($latestEvents as $event) {
            $descriptor = FishHealthCatalog::describe((string) $event->label);
            $hasSnapshot = $event->snapshot_path !== null;

            $labels[] = [
                'event_id' => $event->id,
                'label' => $event->label,
                'label_name' => $descriptor['name'] ?? 'Tidak dikenal',
                'known' => (bool) ($descriptor['known'] ?? false),
                'mode' => $descriptor['mode'] ?? null,
                'level' => $descriptor['level'] ?? 'info',
                'latest_detected_at' => $event->detected_at?->toIso8601String(),
                'confidence' => (float) $event->confidence,
                'count' => (int) $event->count,
                'total_count' => (int) ($totals[$event->label] ?? $event->count),
                'source_mode' => $event->source_mode,
                'snapshot_available' => $hasSnapshot,
                'snapshot_url' => $hasSnapshot
                    ? url("/api/v1/ponds/{$pond->id}/detections/{$event->id}/snapshot")
                    : null,
            ];

            $detectionsForRecommendation[] = [
                'label' => (string) $event->label,
                'level' => (string) ($descriptor['level'] ?? 'info'),
                'mode' => $descriptor['mode'] ?? null,
                'count' => (int) $event->count,
            ];
        }

        $forecast = $this->forecastFor($pond, $reading);

        return [
            'pond_id' => $pond->id,
            'generated_at' => now()->toIso8601String(),
            'has_detections' => $labels !== [],
            'labels' => $labels,
            'recommendations' => $this->recommendations->build(
                $detectionsForRecommendation,
                $parameters,
                $forecast
            ),
            'disclaimer' => (string) __('detection.disclaimer', [], 'id'),
        ];
    }

    public function snapshot(Pond $pond, DetectionEvent $event): StreamedResponse
    {
        abort_unless((int) $event->pond_id === (int) $pond->id, 404);
        abort_if($event->snapshot_path === null, 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($event->snapshot_path), 404);

        return $disk->download($event->snapshot_path, basename($event->snapshot_path));
    }

    /**
     * @param  Collection<string, Threshold>  $thresholds
     * @return array<string, array{label: string, value: ?float, level: string, direction: ?string, normal_min: ?float, normal_max: ?float}>
     */
    private function parameterStates($reading, $thresholds): array
    {
        $states = [];

        foreach (SensorParameter::all() as $parameter) {
            $value = $reading?->{$parameter};
            $value = $value === null ? null : (float) $value;
            $threshold = $thresholds->get($parameter);
            $evaluation = ThresholdEvaluator::evaluate($parameter, $value, $threshold);

            $states[$parameter] = [
                'label' => SensorParameter::label($parameter),
                'value' => $value,
                'level' => $evaluation->level,
                'direction' => $evaluation->direction,
                'normal_min' => $threshold?->normal_min !== null ? (float) $threshold->normal_min : null,
                'normal_max' => $threshold?->normal_max !== null ? (float) $threshold->normal_max : null,
            ];
        }

        return $states;
    }

    /**
     * Prediksi bersifat opsional. Kegagalan atau data tidak cukup tidak boleh
     * menggagalkan endpoint deteksi.
     *
     * @return array<string, mixed>|null
     */
    private function forecastFor(Pond $pond, $reading): ?array
    {
        if ($reading === null || ! config('fish_health.use_forecast', true)) {
            return null;
        }

        try {
            return $this->forecast->forecast($pond);
        } catch (Throwable) {
            return null;
        }
    }
}
