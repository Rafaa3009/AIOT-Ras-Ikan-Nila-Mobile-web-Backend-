<?php

use App\Support\SensorParameter;

return [
    /*
    |--------------------------------------------------------------------------
    | Jendela Data Prediksi
    |--------------------------------------------------------------------------
    | Hanya pembacaan dalam kurun waktu ini yang dipakai. Query dibatasi pula
    | oleh max_points agar tetap ringan pada kolam dengan data rapat.
    */
    'window_hours' => (int) env('FORECAST_WINDOW_HOURS', 24),
    'max_points' => (int) env('FORECAST_MAX_POINTS', 2000),

    /*
    |--------------------------------------------------------------------------
    | Batas Minimum dan Horizon
    |--------------------------------------------------------------------------
    | Data yang sudah di-resample harus memiliki minimal min_points titik.
    | horizon_hours adalah batas atas yang boleh diminta klien.
    */
    'min_points' => (int) env('FORECAST_MIN_POINTS', 12),
    'horizon_hours' => (int) env('FORECAST_HORIZON_HOURS', 6),
    'step_minutes' => (int) env('FORECAST_STEP_MINUTES', 30),

    /*
    |--------------------------------------------------------------------------
    | Anomali dan Cache
    |--------------------------------------------------------------------------
    | Skor robust dihitung dari residual model. Nilai di atas anomaly_threshold
    | dianggap anomali. Hasil boleh di-cache singkat per kolam.
    */
    'anomaly_threshold' => (float) env('FORECAST_ANOMALY_THRESHOLD', 3.0),
    'cache_seconds' => (int) env('FORECAST_CACHE_SECONDS', 60),

    /*
    |--------------------------------------------------------------------------
    | Parameter yang Diprediksi
    |--------------------------------------------------------------------------
    | Satuan TIDAK digandakan di sini: diambil dari SensorParameter::unit().
    | Ambang TIDAK digandakan di sini: diambil dari tabel `thresholds`, sumber
    | yang sama dengan ThresholdEvaluator. Yang disimpan hanya batas fisik
    | untuk pembersihan data (bukan ambang budidaya).
    */
    'parameters' => [
        SensorParameter::PH => [
            'physical_min' => 0.0,
            'physical_max' => 14.0,
        ],
        SensorParameter::TEMPERATURE => [
            'physical_min' => 0.0,
            'physical_max' => 60.0,
        ],
        SensorParameter::AMMONIA => [
            'physical_min' => 0.0,
            'physical_max' => 10.0,
        ],
        SensorParameter::TURBIDITY => [
            'physical_min' => 0.0,
            'physical_max' => 2000.0,
        ],
        SensorParameter::DISSOLVED_OXYGEN => [
            'physical_min' => 0.0,
            'physical_max' => 30.0,
        ],
        SensorParameter::WATER_LEVEL => [
            'physical_min' => 0.0,
            'physical_max' => 100.0,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Model Holt Linear
    |--------------------------------------------------------------------------
    | alpha mengatur pemulusan level, beta mengatur pemulusan tren. Nilai ini
    | cukup konservatif untuk data sensor 30 menit dan mudah dijelaskan.
    */
    'alpha' => (float) env('FORECAST_ALPHA', 0.5),
    'beta' => (float) env('FORECAST_BETA', 0.3),

    // Bahasa keluaran rekomendasi. Berkas teks ada di lang/id/forecast.php.
    'locale' => env('FORECAST_LOCALE', 'id'),
];
