<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Device;
use App\Models\SensorReading;
use App\Models\Threshold;
use App\Support\SensorParameter;
use App\Support\ThresholdEvaluator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReadingProcessor
{
    public function __construct(
        protected AlertService $alertService
    ) {}

    /**
     * Memproses penerimaan data pembacaan sensor dari perangkat IoT secara atomik.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function process(Device $device, array $data): array
    {
        return DB::transaction(function () use ($device, $data) {
            // 1. Perbarui status terakhir perangkat terlihat
            $now = now();
            $device->update(['last_seen_at' => $now]);

            $recordedAt = ! empty($data['recorded_at'])
                ? Carbon::parse($data['recorded_at'])
                : $now;

            // 2. Simpan record pembacaan sensor
            $reading = SensorReading::create([
                'pond_id' => $device->pond_id,
                'device_id' => $device->id,
                'recorded_at' => $recordedAt,
                'ph' => isset($data['ph']) ? (float) $data['ph'] : null,
                'temperature' => isset($data['temperature']) ? (float) $data['temperature'] : null,
                'ammonia' => isset($data['ammonia']) ? (float) $data['ammonia'] : null,
                'turbidity' => isset($data['turbidity']) ? (float) $data['turbidity'] : null,
                'water_level' => isset($data['water_level']) ? (float) $data['water_level'] : null,
                'dissolved_oxygen' => isset($data['dissolved_oxygen']) ? (float) $data['dissolved_oxygen'] : null,
            ]);

            // 3. Evaluasi ambang batas dan kelola peringatan
            $thresholds = Threshold::all()->keyBy('parameter');
            $activeAlerts = Alert::where('pond_id', $device->pond_id)
                ->whereNull('resolved_at')
                ->get()
                ->keyBy('parameter');
            $evaluatedParams = [];

            foreach (SensorParameter::all() as $param) {
                if (! array_key_exists($param, $data) || $data[$param] === null) {
                    continue;
                }

                $value = (float) $data[$param];
                $threshold = $thresholds->get($param);
                $evaluation = ThresholdEvaluator::evaluate($param, $value, $threshold);

                $activeAlert = $activeAlerts->get($param);

                if ($evaluation->hasAlert()) {
                    if ($activeAlert) {
                        // Level naik atau turun memperbarui peringatan aktif (tidak membuat duplikat)
                        $activeAlert->update([
                            'level' => $evaluation->level,
                            'direction' => $evaluation->direction,
                            'value' => $value,
                            'message' => $evaluation->message,
                        ]);
                    } else {
                        // Buat peringatan baru jika belum ada peringatan aktif
                        $newAlert = Alert::create([
                            'pond_id' => $device->pond_id,
                            'parameter' => $param,
                            'level' => $evaluation->level,
                            'direction' => $evaluation->direction,
                            'value' => $value,
                            'message' => $evaluation->message,
                            'triggered_at' => $recordedAt,
                        ]);
                        $activeAlerts->put($param, $newAlert);

                        $this->alertService->notifyNewAlert($newAlert);
                    }
                } else {
                    // Jika parameter kembali normal, tandai resolved_at
                    if ($activeAlert) {
                        $activeAlert->update([
                            'resolved_at' => $recordedAt,
                        ]);
                        $activeAlerts->forget($param);
                    }
                }

                $evaluatedParams[$param] = [
                    'value' => $value,
                    'status' => $evaluation->level,
                    'direction' => $evaluation->direction,
                    'message' => $evaluation->message,
                ];
            }

            return [
                'id' => $reading->id,
                'pond_id' => $reading->pond_id,
                'device_id' => $reading->device_id,
                'recorded_at' => $recordedAt->toIso8601String(),
                'parameters' => $evaluatedParams,
            ];
        });
    }
}
