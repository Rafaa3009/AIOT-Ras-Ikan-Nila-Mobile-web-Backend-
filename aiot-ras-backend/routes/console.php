<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pembersihan harian riwayat deteksi dan snapshot lama.
Schedule::command('detections:prune')->dailyAt('02:00')->withoutOverlapping();
