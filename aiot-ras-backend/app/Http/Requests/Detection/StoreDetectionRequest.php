<?php

namespace App\Http\Requests\Detection;

use Illuminate\Foundation\Http\FormRequest;

class StoreDetectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Multipart mengirim daftar deteksi sebagai string JSON.
        foreach (['detections', 'model'] as $key) {
            $value = $this->input($key);

            if (is_string($value)) {
                $decoded = json_decode($value, true);

                if (is_array($decoded)) {
                    $this->merge([$key => $decoded]);
                }
            }
        }

        $this->merge([
            'source_mode' => $this->input('source_mode', 'kolam'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $futureMinutes = max(0, (int) config('fish_health.ingest.detected_at_future_minutes', 5));
        $maxDetections = max(1, (int) config('fish_health.ingest.max_detections', 50));
        $maxSnapshotKb = max(1, (int) config('fish_health.ingest.snapshot_max_kb', 5120));

        return [
            'detected_at' => [
                'required',
                'date',
                'before_or_equal:'.now()->addMinutes($futureMinutes)->toIso8601String(),
            ],
            'source_mode' => ['sometimes', 'string', 'in:kolam,sampel'],
            'model' => ['required', 'array'],
            'model.name' => ['required', 'string', 'max:100'],
            'model.version' => ['required', 'string', 'max:30'],
            'detections' => ['required', 'array', 'min:1', 'max:'.$maxDetections],
            'detections.*.label' => ['required', 'string', 'max:50'],
            'detections.*.confidence' => ['required', 'numeric', 'between:0,1'],
            'detections.*.count' => ['required', 'integer', 'between:1,1000'],
            'snapshot' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:'.$maxSnapshotKb],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'detected_at.required' => 'Waktu deteksi wajib dikirim.',
            'detected_at.date' => 'Format waktu deteksi tidak valid.',
            'detected_at.before_or_equal' => 'Waktu deteksi tidak boleh lebih dari beberapa menit di masa depan.',
            'source_mode.in' => 'Mode sumber harus kolam atau sampel.',
            'model.required' => 'Informasi model wajib dikirim.',
            'model.array' => 'Informasi model harus berupa objek.',
            'model.name.required' => 'Nama model wajib dikirim.',
            'model.name.max' => 'Nama model terlalu panjang.',
            'model.version.required' => 'Versi model wajib dikirim.',
            'model.version.max' => 'Versi model terlalu panjang.',
            'detections.required' => 'Daftar deteksi wajib dikirim.',
            'detections.array' => 'Daftar deteksi harus berupa larik.',
            'detections.min' => 'Minimal satu deteksi wajib dikirim.',
            'detections.max' => 'Jumlah deteksi melebihi batas yang diizinkan.',
            'detections.*.label.required' => 'Label deteksi wajib dikirim.',
            'detections.*.label.max' => 'Label deteksi terlalu panjang.',
            'detections.*.confidence.required' => 'Nilai keyakinan wajib dikirim.',
            'detections.*.confidence.numeric' => 'Nilai keyakinan harus berupa angka.',
            'detections.*.confidence.between' => 'Nilai keyakinan harus berada dalam rentang 0 sampai 1.',
            'detections.*.count.required' => 'Jumlah ikan wajib dikirim.',
            'detections.*.count.integer' => 'Jumlah ikan harus berupa bilangan bulat.',
            'detections.*.count.between' => 'Jumlah ikan harus berada dalam rentang 1 sampai 1000.',
            'snapshot.file' => 'Snapshot harus berupa berkas.',
            'snapshot.mimes' => 'Snapshot harus berupa JPEG atau PNG.',
            'snapshot.max' => 'Ukuran snapshot melebihi batas yang diizinkan.',
        ];
    }
}
