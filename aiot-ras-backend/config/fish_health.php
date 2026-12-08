<?php

use App\Support\SensorParameter;

return [
    /*
    |--------------------------------------------------------------------------
    | Batas Ingest Deteksi Kamera
    |--------------------------------------------------------------------------
    | Nilai ini menjaga muatan tetap kecil dan mencegah waktu deteksi yang
    | terlalu jauh di masa depan. `snapshot_max_kb` memakai kilobyte.
    */
    'ingest' => [
        'max_detections' => (int) env('FISH_HEALTH_MAX_DETECTIONS', 50),
        'detected_at_future_minutes' => (int) env('FISH_HEALTH_FUTURE_MINUTES', 5),
        'snapshot_max_kb' => (int) env('FISH_HEALTH_SNAPSHOT_MAX_KB', 5120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Aturan Peringatan Deteksi
    |--------------------------------------------------------------------------
    | Peringatan dibuat bila confidence memenuhi ambang dan tingkat efektif
    | label minimal waspada. Deteksi label yang sama pada kolam yang sama
    | dalam `merge_window_minutes` digabung ke peringatan aktif. Peringatan
    | deteksi diselesaikan otomatis setelah tidak ada deteksi baru selama
    | `resolve_after_minutes` (diperiksa saat ingest atau saat data dibaca).
    */
    'alerts' => [
        'min_confidence' => (float) env('FISH_HEALTH_ALERT_MIN_CONFIDENCE', 0.6),
        'merge_window_minutes' => (int) env('FISH_HEALTH_MERGE_WINDOW_MINUTES', 15),
        'resolve_after_minutes' => (int) env('FISH_HEALTH_ALERT_RESOLVE_MINUTES', 30),
    ],

    // Dipakai perintah detections:prune saat opsi --days tidak diberikan.
    'prune_days' => (int) env('FISH_HEALTH_PRUNE_DAYS', 30),

    // Rekomendasi gabungan boleh memakai hasil ForecastService bila tersedia.
    'use_forecast' => (bool) env('FISH_HEALTH_USE_FORECAST', true),

    /*
    |--------------------------------------------------------------------------
    | Katalog Label Kesehatan Ikan
    |--------------------------------------------------------------------------
    | Sumber tunggal label deteksi. Menambah atau mengganti label cukup lewat
    | berkas ini tanpa mengubah kode. Setiap label memiliki:
    | - name        : nama Indonesia untuk tampilan
    | - mode        : kolam (deteksi kamera kolam) atau sampel (foto sampel)
    | - level       : info | waspada | bahaya
    | - description : deskripsi singkat
    | - advice      : saran tindakan; selalu arahkan konfirmasi ke petugas/ahli
    |                 dan jangan mencantumkan nama obat atau dosis
    |
    | `escalation` opsional menaikkan tingkat label saat kondisi tertentu.
    | Untuk ikan_megap, tingkat naik ke bahaya bila DO terakhir di bawah
    | ambang normal. Evaluasi dilakukan oleh pemanggil katalog yang memiliki
    | nilai DO dan ambang terbaru.
    */
    'labels' => [
        'ikan_mati' => [
            'name' => 'Ikan Mati',
            'mode' => 'kolam',
            'level' => 'bahaya',
            'description' => 'Terdeteksi ikan mati di kolam.',
            'advice' => 'Angkat ikan mati, periksa kualitas air, dan laporkan ke petugas atau ahli untuk konfirmasi penyebab.',
        ],
        'ikan_megap' => [
            'name' => 'Ikan Megap',
            'mode' => 'kolam',
            'level' => 'waspada',
            'description' => 'Ikan terlihat megap di permukaan, sering menjadi tanda oksigen terlarut rendah.',
            'advice' => 'Periksa oksigen terlarut dan sirkulasi air, lalu laporkan ke petugas atau ahli bila kondisi berlanjut.',
            'escalation' => [
                'parameter' => SensorParameter::DISSOLVED_OXYGEN,
                'condition' => 'below_normal_min',
                'level' => 'bahaya',
            ],
        ],
        'bintik_putih' => [
            'name' => 'Bintik Putih',
            'mode' => 'sampel',
            'level' => 'waspada',
            'description' => 'Terdeteksi bintik putih pada tubuh ikan.',
            'advice' => 'Pisahkan ikan yang menunjukkan gejala dan minta petugas atau ahli memastikan penyebab serta penanganan.',
        ],
        'luka_borok' => [
            'name' => 'Luka Borok',
            'mode' => 'sampel',
            'level' => 'waspada',
            'description' => 'Terdeteksi luka atau borok pada tubuh ikan.',
            'advice' => 'Hindari penanganan sendiri; laporkan ke petugas atau ahli untuk konfirmasi dan tindakan lanjutan.',
        ],
        'jamur_kapas' => [
            'name' => 'Jamur Kapas',
            'mode' => 'sampel',
            'level' => 'waspada',
            'description' => 'Terdeteksi pertumbuhan seperti kapas pada tubuh ikan.',
            'advice' => 'Jaga kebersihan air dan minta petugas atau ahli memeriksa ikan yang terkena.',
        ],
        'mata_menonjol' => [
            'name' => 'Mata Menonjol',
            'mode' => 'sampel',
            'level' => 'waspada',
            'description' => 'Terdeteksi mata ikan menonjol.',
            'advice' => 'Periksa kualitas air dan laporkan gejala ke petugas atau ahli sebelum mengambil tindakan.',
        ],
        'perut_membesar' => [
            'name' => 'Perut Membesar',
            'mode' => 'sampel',
            'level' => 'waspada',
            'description' => 'Terdeteksi perut ikan membesar dari gambar sampel.',
            'advice' => 'Amati perilaku dan nafsu makan ikan, lalu minta petugas atau ahli memastikan penyebabnya.',
        ],
        'sirip_rusak' => [
            'name' => 'Sirip Rusak',
            'mode' => 'sampel',
            'level' => 'info',
            'description' => 'Terdeteksi sirip ikan rusak dari gambar sampel.',
            'advice' => 'Pantau kondisi sirip dan kualitas air; laporkan bila makin parah kepada petugas atau ahli.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Label Tak Dikenal
    |--------------------------------------------------------------------------
    | Label di luar katalog tetap disimpan sebagai `tidak_dikenal` dan tidak
    | membuat peringatan otomatis. Teks di bawah hanya untuk tampilan.
    */
    'unknown' => [
        'name' => 'Tidak dikenal',
        'mode' => null,
        'level' => 'info',
        'description' => 'Label deteksi tidak dikenali oleh katalog.',
        'advice' => 'Konfirmasi kondisi ikan secara langsung dan laporkan ke petugas atau ahli.',
    ],
];
