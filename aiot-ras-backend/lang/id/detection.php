<?php

return [
    // Semua keluaran deteksi dan rekomendasi wajib menyertakan penafian ini.
    'disclaimer' => 'Ini adalah dugaan awal dari model deteksi, bukan diagnosis. Konfirmasi kondisi ikan secara langsung kepada petugas atau ahli sebelum mengambil tindakan.',

    'received' => 'Deteksi kamera diterima.',

    'alert' => [
        'message' => 'Terdeteksi :label (:count ikan) - dugaan awal. Konfirmasi ke petugas atau ahli.',
        'resolved' => 'Peringatan deteksi :label diselesaikan otomatis setelah tidak ada deteksi baru.',
    ],

    'recommendations' => [
        'label' => 'Dugaan awal',

        'megap_low_do' => [
            'message' => 'Periksa aerator dan sirkulasi air karena ikan megap disertai oksigen terlarut rendah.',
            'reason' => 'Deteksi ikan megap dan oksigen terlarut terakhir di bawah ambang normal. Ini dugaan awal, bukan diagnosis.',
        ],
        'dead_high_ammonia' => [
            'message' => 'Periksa filtrasi RAS dan pertimbangkan pembilasan sebagian air.',
            'reason' => 'Deteksi ikan mati disertai amonia di atas ambang normal. Ini dugaan awal; konfirmasi ke petugas atau ahli.',
        ],
        'sample_bad_water' => [
            'message' => 'Perbaiki kualitas air dan pantau ikan yang menunjukkan gejala.',
            'reason' => 'Ada gejala dari sampel dan parameter air di luar ambang (:parameters). Ini dugaan awal, bukan diagnosis.',
        ],
        'dead_general' => [
            'message' => 'Angkat ikan mati, periksa kualitas air, dan laporkan ke petugas atau ahli.',
            'reason' => 'Deteksi ikan mati perlu konfirmasi penyebab. Ini dugaan awal, bukan diagnosis.',
        ],
        'detection_watch' => [
            'message' => 'Pantau ikan yang terdeteksi dan konfirmasi kondisinya ke petugas atau ahli.',
            'reason' => 'Model mendeteksi gejala yang perlu perhatian. Ini dugaan awal, bukan diagnosis.',
        ],
        'water_problem' => [
            'message' => 'Periksa parameter air yang di luar ambang dan catat perkembangannya.',
            'reason' => 'Pembacaan sensor terakhir menunjukkan :parameters di luar ambang. Konfirmasi dengan pengukuran ulang bila perlu.',
        ],
        'forecast_risk' => [
            'message' => 'Siapkan tindakan pencegahan untuk parameter yang diperkirakan mendekati ambang.',
            'reason' => 'Prediksi menunjukkan risiko ambang untuk: :parameters. Ini perkiraan, bukan kepastian.',
        ],
    ],
];
