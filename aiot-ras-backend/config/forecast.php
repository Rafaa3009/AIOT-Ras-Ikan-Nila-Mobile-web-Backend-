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
    |
    | alpha, beta, phi, dan model dapat diatur per parameter. Nilai alpha/beta/
    | phi null berarti memakai nilai global di bawah. model yang tersedia:
    |   damped   = Holt dengan tren teredam (phi dari config)
    |   holt     = Holt klasik (tren tidak teredam, phi=1)
    |   baseline = nilai terakhir (tren datar)
    |
    | Pilihan model default ditentukan dari hasil `php artisan forecast:evaluate`
    | pada data simulasi. Jika baseline menang, parameter memakai tren datar.
    */
    'parameters' => [
        SensorParameter::PH => [
            'physical_min' => 0.0,
            'physical_max' => 14.0,
            'alpha' => null,
            'beta' => null,
            'phi' => null,
            'model' => 'baseline',
        ],
        SensorParameter::TEMPERATURE => [
            'physical_min' => 0.0,
            'physical_max' => 60.0,
            'alpha' => null,
            'beta' => null,
            'phi' => null,
            'model' => 'damped',
        ],
        SensorParameter::AMMONIA => [
            'physical_min' => 0.0,
            'physical_max' => 10.0,
            'alpha' => null,
            'beta' => null,
            'phi' => null,
            'model' => 'baseline',
        ],
        SensorParameter::TURBIDITY => [
            'physical_min' => 0.0,
            'physical_max' => 2000.0,
            'alpha' => null,
            'beta' => null,
            'phi' => null,
            'model' => 'damped',
        ],
        SensorParameter::DISSOLVED_OXYGEN => [
            'physical_min' => 0.0,
            'physical_max' => 30.0,
            'alpha' => null,
            'beta' => null,
            'phi' => null,
            'model' => 'damped',
        ],
        SensorParameter::WATER_LEVEL => [
            'physical_min' => 0.0,
            'physical_max' => 100.0,
            'alpha' => null,
            'beta' => null,
            'phi' => null,
            'model' => 'baseline',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Model Holt Linear (global)
    |--------------------------------------------------------------------------
    | alpha mengatur pemulusan level, beta mengatur pemulusan tren, dan phi
    | mengatur peredaman tren (0 < phi <= 1; phi=1 berarti Holt klasik).
    | Nilai ini menjadi fallback bila parameter tidak mengatur sendiri.
    */
    'alpha' => (float) env('FORECAST_ALPHA', 0.5),
    'beta' => (float) env('FORECAST_BETA', 0.3),
    'phi' => (float) env('FORECAST_PHI', 0.9),

    // Bahasa keluaran rekomendasi. Berkas teks ada di lang/id/forecast.php.
    'locale' => env('FORECAST_LOCALE', 'id'),
];
