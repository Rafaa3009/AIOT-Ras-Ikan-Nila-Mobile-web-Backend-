<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Push Notification (FCM HTTP v1)
    |--------------------------------------------------------------------------
    | Nonaktif secara bawaan. Isi FIREBASE_PROJECT_ID dan
    | FIREBASE_CREDENTIALS_PATH pada environment deployment. Berkas kredensial
    | akun layanan tidak boleh dimasukkan ke repositori.
    */
    'enabled' => (bool) env('PUSH_ENABLED', false),

    'project_id' => env('FIREBASE_PROJECT_ID'),

    'credentials_path' => env('FIREBASE_CREDENTIALS_PATH'),

    'cooldown_minutes' => (int) env('PUSH_COOLDOWN_MINUTES', 10),

    'timeout_seconds' => (int) env('PUSH_TIMEOUT_SECONDS', 5),

];
