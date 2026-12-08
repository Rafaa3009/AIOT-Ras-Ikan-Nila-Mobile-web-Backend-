<?php

return [
    // Semua keluaran prediksi wajib menyertakan penafian ini.
    'disclaimer' => 'Ini adalah perkiraan, bukan kepastian. Konfirmasi kondisi kolam secara langsung sebelum mengambil tindakan.',

    'model' => [
        'name' => 'Holt Linear',
        'method' => 'holt_linear_trend',
        'version' => '1.0',
    ],

    'status' => [
        'ok' => 'Prediksi tersedia.',
        'data_tidak_cukup' => 'Data belum cukup untuk membuat prediksi.',
        'data_tidak_cukup_reason' => 'Hanya :points titik valid dalam :hours jam terakhir; minimal :min titik dengan langkah :step menit.',
    ],

    'levels' => [
        'normal' => 'normal',
        'warning' => 'waspada',
        'danger' => 'bahaya',
    ],

    'recommendations' => [
        'data_insufficient' => [
            'message' => 'Data sensor belum cukup untuk prediksi. Pastikan perangkat mengirim data secara teratur.',
            'reason' => 'Prediksi tidak dibuat agar tidak menampilkan angka yang menyesatkan.',
        ],
        'partial' => [
            'message' => 'Sebagian parameter belum memiliki cukup data untuk diprediksi.',
            'reason' => 'Parameter tanpa prediksi: :parameters.',
        ],
        'all_normal' => [
            'message' => 'Semua parameter yang diprediksi masih dalam rentang normal. Lanjutkan pemantauan rutin.',
            'reason' => 'Tidak ada ambang batas yang diperkirakan terlewati dalam horizon prediksi.',
        ],
        'current' => [
            'danger' => 'Tangani segera: :parameter saat ini berada pada tingkat bahaya.',
            'warning' => 'Perhatikan: :parameter saat ini berada di luar rentang normal.',
            'reason' => ':parameter saat ini :value :unit (status: :status).',
        ],
        'forecast' => [
            'danger_low' => ':parameter diperkirakan turun ke tingkat bahaya di bawah :threshold :unit dalam ±:hours jam.',
            'danger_high' => ':parameter diperkirakan naik ke tingkat bahaya di atas :threshold :unit dalam ±:hours jam.',
            'warning_low' => ':parameter diperkirakan turun di bawah :threshold :unit dalam ±:hours jam.',
            'warning_high' => ':parameter diperkirakan naik di atas :threshold :unit dalam ±:hours jam.',
        ],
        'anomaly' => [
            'spike' => 'Ada lonjakan mendadak pada :parameter. Periksa sensor dan kondisi kolam.',
            'trend' => 'Ada perubahan bertahap yang tidak biasa pada :parameter. Pantau lebih sering.',
            'reason' => 'Skor anomali :score melewati batas :threshold.',
        ],
        'actions' => [
            'ph_low' => 'Periksa pH dan lakukan penyesuaian bertahap sesuai prosedur.',
            'ph_high' => 'Periksa pH dan kurangi sumber basa; lakukan penggantian air bertahap.',
            'temperature_high' => 'Periksa naungan dan sirkulasi agar suhu kolam turun.',
            'temperature_low' => 'Periksa pemanas dan kurangi aliran udara dingin.',
            'ammonia_high' => 'Kurangi pakan, periksa filter biologis, dan lakukan penggantian air sebagian.',
            'turbidity_high' => 'Periksa filter dan jadwalkan pembilasan.',
            'turbidity_low' => 'Periksa kondisi air dan pastikan sensor kekeruhan tidak kotor.',
            'dissolved_oxygen_low' => 'Periksa aerator dan tingkatkan sirkulasi air.',
            'water_level_low' => 'Periksa kebocoran dan tambahkan air sesuai prosedur.',
            'water_level_high' => 'Periksa saluran buang dan kurangi aliran masuk.',
            'default_low' => 'Periksa :parameter dan lakukan tindakan korektif sesuai prosedur.',
            'default_high' => 'Periksa :parameter dan lakukan tindakan korektif sesuai prosedur.',
        ],
    ],
];
