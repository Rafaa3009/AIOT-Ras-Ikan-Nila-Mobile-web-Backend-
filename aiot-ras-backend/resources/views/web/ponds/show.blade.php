<x-layouts.app :title="$pond->name">
    <x-slot:header>
        Detail Kolam: {{ $pond->name }}
    </x-slot:header>

    @php
    $parameters = $latest['parameters'] ?? [];
    $isOffline = $latest['device_offline'] ?? true;
    $recordedAt = $latest['recorded_at'] ?? null;
    $hasReading = !empty($latest['reading_id']);

    $worstLevel = 'normal';
    foreach ($parameters as $paramData) {
        $level = $paramData['status'] ?? 'normal';
        if ($level === 'danger') {
            $worstLevel = 'danger';
            break;
        }
        if ($level === 'warning') {
            $worstLevel = 'warning';
        }
    }

    $displayStatus = !$hasReading ? 'no_data' : ($isOffline ? 'offline' : $worstLevel);
    $statusAccent = match ($displayStatus) {
        'danger' => 'border-l-danger',
        'warning' => 'border-l-warning',
        'offline' => 'border-l-offline',
        'normal' => 'border-l-normal',
        default => 'border-l-muted',
    };

    // Threshold normal boundaries mapping for chart reference
    $thresholdBounds = [];
    foreach (\App\Support\SensorParameter::all() as $p) {
        $th = $thresholds->get($p);
        $thresholdBounds[$p] = [
            'normal_min' => $th ? ($th->normal_min !== null ? (float)$th->normal_min : null) : null,
            'normal_max' => $th ? ($th->normal_max !== null ? (float)$th->normal_max : null) : null,
            'unit'       => \App\Support\SensorParameter::unit($p),
            'label'      => \App\Support\SensorParameter::label($p),
            'decimals'   => \App\Support\SensorParameter::decimals($p),
        ];
    }
    @endphp

    <!-- Header Kolam -->
    <section class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-surface border border-border border-l-4 {{ $statusAccent }} p-5 rounded-2xl shadow-2xs ring-1 ring-inset ring-border/50" aria-labelledby="pond-detail-title">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2.5">
                <h2 id="pond-detail-title" class="text-xl font-semibold text-text break-words">
                    {{ $pond->name }}
                </h2>
                <x-status-chip :status="$displayStatus" size="sm" />
            </div>
            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-muted">
                <span class="inline-flex min-w-0 items-center gap-1.5">
                    <x-icon name="pin" size="w-4 h-4" class="shrink-0" />
                    <span class="break-words">Lokasi: {{ $pond->location ?: '-' }}</span>
                </span>
                <span class="inline-flex min-w-0 items-center gap-1.5">
                    <x-icon name="pin" size="w-4 h-4" class="shrink-0" />
                    @if($pond->hasCoordinates())
                        <span class="break-words">Koordinat: {{ $pond->coordinateLabel() }}</span>
                        <a href="{{ $pond->mapUrl() }}" target="_blank" rel="noopener noreferrer"
                           class="inline-flex items-center gap-1 font-semibold text-primary hover:underline">
                            Buka di peta
                            <span class="sr-only">(terbuka di tab baru)</span>
                        </a>
                    @else
                        <span class="break-words">Lokasi belum diatur</span>
                    @endif
                </span>
                <span class="inline-flex min-w-0 items-center gap-1.5">
                    <x-icon name="cpu" size="w-4 h-4" class="shrink-0" />
                    <span class="break-words">Perangkat: {{ $latest['device']['name'] ?? 'Tidak ada perangkat aktif' }}</span>
                </span>
            </div>
        </div>

        <div class="text-xs text-muted flex items-start gap-1.5 self-start sm:self-center sm:max-w-64">
            <x-icon name="clock" size="w-4 h-4" />
            <span>
                @if($recordedAt)
                    {{ $isOffline ? 'Data terakhir' : 'Diperbarui' }}
                    {{ \App\Support\TimeDisplay::wibDateTime($recordedAt) }} WIB
                    &bull; {{ \App\Support\TimeDisplay::relative($recordedAt) }}
                @else
                    Belum ada data sensor
                @endif
            </span>
        </div>
    </section>

    <!-- 6 Parameter Cards Grid -->
    <div class="mb-8">
        <h3 class="text-sm font-bold text-text mb-3">
            Parameter Kualitas Air (Terkini)
        </h3>

        @if(!$hasReading)
            <div class="mb-4">
                <x-empty-state title="Belum ada data sensor" description="Perangkat belum mengirimkan pembacaan data sensor untuk kolam ini." />
            </div>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach(\App\Support\SensorParameter::all() as $paramKey)
                @php
                $paramData = $parameters[$paramKey] ?? [];
                $pVal = $paramData['value'] ?? null;
                $pStatus = $paramData['status'] ?? 'normal';
                $pUnit = \App\Support\SensorParameter::unit($paramKey);
                $pLabel = \App\Support\SensorParameter::label($paramKey);
                $pSeries = $sparklines[$paramKey] ?? [];
                $pThreshold = $thresholds->get($paramKey);
                @endphp

                <x-parameter-card
                    :parameter="$paramKey"
                    :label="$pLabel"
                    :value="$pVal"
                    :unit="$pUnit"
                    :status="$pStatus"
                    :recordedAt="$recordedAt"
                    :series="$pSeries"
                    :normalMin="$pThreshold?->normal_min"
                    :normalMax="$pThreshold?->normal_max"
                    :dangerMin="$pThreshold?->danger_min"
                    :dangerMax="$pThreshold?->danger_max"
                    :isOffline="$isOffline"
                />
            @endforeach
        </div>
    </div>

    <!-- Kartu Prediksi AI (kerangka Blade; data diambil lewat JS) -->
    @php
    $forecastDecimals = [];
    foreach (\App\Support\SensorParameter::all() as $forecastParam) {
        $forecastDecimals[$forecastParam] = \App\Support\SensorParameter::decimals($forecastParam);
    }
    @endphp
    <section id="forecast-card"
             data-forecast-card
             data-forecast-url="{{ url('/api/v1/ponds/'.$pond->id.'/forecast') }}"
             data-forecast-decimals="{{ json_encode($forecastDecimals) }}"
             class="mb-8 bg-surface border border-border rounded-2xl p-5 shadow-2xs"
             aria-labelledby="forecast-title">
        <div class="mb-4 flex flex-col gap-4 border-b border-border pb-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-primary-tint text-primary">
                        <x-icon name="activity" size="w-5 h-5" />
                    </span>
                    <h3 id="forecast-title" class="text-base font-bold text-text">Prediksi AI</h3>
                </div>
                <p class="mt-1 text-xs text-muted">
                    Perkiraan beberapa jam ke depan untuk membantu pemantauan. Angka pada kartu ini adalah
                    <strong>perkiraan</strong>, bukan kepastian.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex rounded-xl border border-border p-0.5 bg-surface-alt text-xs" role="group" aria-label="Tampilan prediksi">
                    <button type="button" data-forecast-view="chart" aria-pressed="true"
                            class="min-h-11 rounded-lg bg-surface px-3 font-semibold text-text shadow-2xs transition duration-150">
                        Grafik
                    </button>
                    <button type="button" data-forecast-view="table" aria-pressed="false"
                            class="min-h-11 rounded-lg px-3 text-muted transition duration-150 hover:text-text">
                        Tabel
                    </button>
                </div>

                <button type="button" data-forecast-refresh
                        class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-border bg-surface-alt px-3 text-xs font-semibold text-text transition duration-150 hover:bg-surface focus:outline-none focus:ring-2 focus:ring-primary disabled:opacity-60">
                    <x-icon name="refresh" size="w-4 h-4" />
                    <span data-forecast-refresh-label>Segarkan</span>
                </button>
            </div>
        </div>

        <p data-forecast-status role="status" aria-live="polite" class="mb-3 text-xs text-muted">
            Memuat prediksi…
        </p>

        <div data-forecast-loading class="space-y-3" aria-hidden="true">
            <div class="h-4 w-40 rounded bg-surface-alt motion-safe:animate-pulse"></div>
            <div class="h-24 w-full rounded-xl bg-surface-alt motion-safe:animate-pulse"></div>
        </div>

        <div data-forecast-error hidden style="display: none" role="alert"
             class="flex flex-col gap-2 rounded-xl border border-danger/40 bg-danger-bg px-3 py-2 text-xs text-danger-on sm:flex-row sm:items-center sm:justify-between">
            <span class="flex items-center gap-1.5">
                <x-icon name="alert-triangle" size="w-4 h-4" class="text-danger" />
                <span data-forecast-error-text>Prediksi gagal dimuat.</span>
            </span>
            <button type="button" data-forecast-retry
                    class="inline-flex min-h-11 items-center justify-center rounded-xl border border-danger/40 px-3 font-semibold text-danger-on transition duration-150 hover:bg-surface/50">
                Coba lagi
            </button>
        </div>

        <div data-forecast-empty hidden style="display: none"
             class="rounded-xl border border-dashed border-border bg-surface-alt/50 px-4 py-6 text-center">
            <span class="mx-auto mb-2 flex h-10 w-10 items-center justify-center rounded-full bg-primary-tint text-primary">
                <x-icon name="clock" size="w-5 h-5" />
            </span>
            <p data-forecast-empty-title class="text-sm font-semibold text-text">Data belum cukup</p>
            <p data-forecast-empty-text class="mt-1 text-xs text-muted">Prediksi membutuhkan lebih banyak pembacaan sensor.</p>
            <span data-forecast-empty-chip class="mt-3 inline-flex"></span>
        </div>

        <div data-forecast-content hidden style="display: none">
            <div class="mb-4 rounded-xl border border-border bg-surface-alt/40 p-4">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2 text-xs text-muted">
                    <span data-forecast-summary-chip class="inline-flex"></span>
                    <span>Dibuat <span data-forecast-generated class="font-tabular text-text">—</span></span>
                    <span aria-hidden="true">•</span>
                    <span>Model <span data-forecast-model class="font-medium text-text">—</span></span>
                </div>
                <p data-forecast-status-reason hidden style="display: none" class="mt-2 text-xs text-muted"></p>
                <p data-forecast-disclaimer class="mt-2 text-xs text-muted"></p>
            </div>

            <div data-forecast-threshold-note hidden style="display: none"
                 class="mb-4 flex flex-col gap-2 rounded-xl border border-warning/40 bg-warning-bg px-3 py-2 text-xs text-warning-on sm:flex-row sm:items-center sm:justify-between">
                <span class="flex items-center gap-1.5">
                    <x-icon name="alert-triangle" size="w-4 h-4" class="text-warning" />
                    <span data-forecast-threshold-text>Ambang batas belum diatur.</span>
                </span>
                @if(auth()->user()?->isAdmin())
                    <a data-forecast-threshold-link href="{{ route('web.admin.thresholds') }}" hidden style="display: none"
                       class="inline-flex min-h-11 items-center justify-center rounded-xl border border-warning/40 px-3 font-semibold text-warning-on transition duration-150 hover:bg-surface/50">
                        Atur ambang batas
                    </a>
                @endif
            </div>

            <div data-forecast-chart-view>
                <div data-forecast-parameters class="grid grid-cols-1 gap-4 lg:grid-cols-2"></div>
            </div>

            <div data-forecast-table-view hidden style="display: none" class="overflow-x-auto">
                <table class="w-full text-left text-xs text-text table-stack">
                    <caption class="sr-only">Tabel perkiraan nilai parameter beberapa jam ke depan</caption>
                    <thead class="bg-surface-alt text-xs text-muted">
                        <tr>
                            <th scope="col" class="px-3 py-2 font-semibold">Parameter</th>
                            <th scope="col" class="px-3 py-2 font-semibold">Waktu (WIB)</th>
                            <th scope="col" class="px-3 py-2 text-right font-semibold">Perkiraan</th>
                            <th scope="col" class="px-3 py-2 text-right font-semibold">Batas bawah</th>
                            <th scope="col" class="px-3 py-2 text-right font-semibold">Batas atas</th>
                        </tr>
                    </thead>
                    <tbody data-forecast-table-body class="divide-y divide-border"></tbody>
                </table>
            </div>

            <div data-forecast-recommendations-wrap hidden style="display: none" class="mt-5">
                <h4 class="mb-2 text-sm font-bold text-text">Rekomendasi Tindakan</h4>
                <ul data-forecast-recommendations class="space-y-2"></ul>
            </div>
        </div>

        <p class="mt-4 border-t border-border pt-3 text-xs text-muted">
            <strong>Perkiraan</strong>, bukan kepastian. Konfirmasi kondisi kolam secara langsung sebelum bertindak.
            Data prediksi dapat berasal dari simulasi bila perangkat belum mengirim data nyata.
        </p>

        {{-- Templat chip/ikon agar JavaScript memakai token dan ikon yang sama dengan Blade. --}}
        <div hidden aria-hidden="true">
            <template data-forecast-chip="ok"><x-status-chip status="ok" /></template>
            <template data-forecast-chip="info"><x-status-chip status="info" /></template>
            <template data-forecast-chip="warning"><x-status-chip status="warning" /></template>
            <template data-forecast-chip="danger"><x-status-chip status="danger" /></template>
            <template data-forecast-chip="data_tidak_cukup"><x-status-chip status="data_tidak_cukup" /></template>
            <template data-forecast-chip="ambang_belum_diatur"><x-status-chip status="ambang_belum_diatur" /></template>

            @foreach(\App\Support\SensorParameter::all() as $forecastParam)
                <template data-forecast-param-icon="{{ $forecastParam }}">
                    <x-icon :name="\App\Support\SensorParameter::icon($forecastParam)" size="w-5 h-5" />
                </template>
            @endforeach

            <template data-forecast-trend="up">
                <span class="inline-flex items-center gap-1 text-xs font-semibold text-text">
                    <x-icon name="arrow-up" size="w-4 h-4" />
                    <span>Naik</span>
                </span>
            </template>
            <template data-forecast-trend="down">
                <span class="inline-flex items-center gap-1 text-xs font-semibold text-text">
                    <x-icon name="arrow-down" size="w-4 h-4" />
                    <span>Turun</span>
                </span>
            </template>
            <template data-forecast-trend="stable">
                <span class="inline-flex items-center gap-1 text-xs font-semibold text-text">
                    <x-icon name="minus" size="w-4 h-4" />
                    <span>Stabil</span>
                </span>
            </template>

            <template data-forecast-anomaly>
                <span class="inline-flex items-center gap-1 rounded-full border border-warning bg-warning-bg px-2 py-0.5 text-xs font-medium text-warning-on">
                    <x-icon name="alert-triangle" size="w-4 h-4" />
                    <span data-forecast-anomaly-text>Anomali</span>
                </span>
            </template>
        </div>
    </section>

    <!-- Kartu Deteksi Kamera (kerangka Blade; data diambil lewat JS) -->
    @php
    $detectionLabels = \App\Support\FishHealthCatalog::all();
    @endphp
    <section id="deteksi-kamera-card"
             data-detection-card
             data-detection-latest-url="{{ url('/api/v1/ponds/'.$pond->id.'/detections/latest') }}"
             data-detection-history-url="{{ url('/api/v1/ponds/'.$pond->id.'/detections') }}"
             class="mb-8 bg-surface border border-border rounded-2xl p-5 shadow-2xs"
             aria-labelledby="detection-title">
        <div class="mb-4 flex flex-col gap-4 border-b border-border pb-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-primary-tint text-primary">
                        <x-icon name="camera" size="w-5 h-5" />
                    </span>
                    <h3 id="detection-title" class="text-base font-bold text-text">Deteksi kamera</h3>
                </div>
                <p class="mt-1 text-xs text-muted">
                    Hasil deteksi kesehatan ikan dari kamera kolam atau unggahan sampel. Semua hasil adalah
                    <strong>dugaan awal</strong>, bukan diagnosis.
                </p>
            </div>

            <button type="button" data-detection-refresh
                    class="inline-flex min-h-11 shrink-0 items-center gap-2 self-start rounded-xl border border-border bg-surface-alt px-3 text-xs font-semibold text-text transition duration-150 hover:bg-surface focus:outline-none focus:ring-2 focus:ring-primary disabled:opacity-60">
                <x-icon name="refresh" size="w-4 h-4" />
                <span data-detection-refresh-label>Segarkan</span>
            </button>
        </div>

        <p data-detection-status role="status" aria-live="polite" class="mb-3 text-xs text-muted">
            Memuat deteksi…
        </p>

        <div data-detection-loading class="space-y-3" aria-hidden="true">
            <div class="h-4 w-40 rounded bg-surface-alt motion-safe:animate-pulse"></div>
            <div class="h-20 w-full rounded-xl bg-surface-alt motion-safe:animate-pulse"></div>
            <div class="h-32 w-full rounded-xl bg-surface-alt motion-safe:animate-pulse"></div>
        </div>

        <div data-detection-error hidden style="display: none" role="alert"
             class="mb-3 flex flex-col gap-2 rounded-xl border border-danger/40 bg-danger-bg px-3 py-2 text-xs text-danger-on sm:flex-row sm:items-center sm:justify-between">
            <span class="flex items-center gap-1.5">
                <x-icon name="alert-triangle" size="w-4 h-4" class="text-danger" />
                <span data-detection-error-text>Deteksi gagal dimuat.</span>
            </span>
            <button type="button" data-detection-retry
                    class="inline-flex min-h-11 items-center justify-center rounded-xl border border-danger/40 px-3 font-semibold text-danger-on transition duration-150 hover:bg-surface/50">
                Coba lagi
            </button>
        </div>

        <div data-detection-empty hidden style="display: none"
             class="rounded-xl border border-dashed border-border bg-surface-alt/50 px-4 py-6 text-center">
            <span class="mx-auto mb-2 flex h-10 w-10 items-center justify-center rounded-full bg-primary-tint text-primary">
                <x-icon name="camera" size="w-5 h-5" />
            </span>
            <p data-detection-empty-title class="text-sm font-semibold text-text">Belum ada deteksi kamera</p>
            <p data-detection-empty-text class="mt-1 text-xs text-muted">
                Perangkat kamera belum mengirimkan hasil deteksi untuk kolam ini.
            </p>
        </div>

        <div data-detection-content hidden style="display: none">
            <div class="mb-5">
                <h4 class="mb-2 text-sm font-bold text-text">Deteksi terbaru per label</h4>
                <ul data-detection-latest class="grid grid-cols-1 gap-3 sm:grid-cols-2"></ul>
            </div>

            <div data-detection-recommendations-wrap hidden style="display: none" class="mb-5">
                <h4 class="mb-1 text-sm font-bold text-text">Rekomendasi tindakan</h4>
                <p class="mb-2 text-xs text-muted">
                    Urutan saran gabungan dari deteksi dan kondisi sensor terakhir.
                </p>
                <ul data-detection-recommendations class="space-y-2"></ul>
            </div>

            <div data-detection-history-section class="border-t border-border pt-4">
                <div class="mb-3 flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                    <h4 class="text-sm font-bold text-text">Riwayat deteksi</h4>
                    <p data-detection-history-summary role="status" aria-live="polite" class="text-xs text-muted"></p>
                </div>

                <form data-detection-filters class="mb-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-5">
                    <label class="flex min-w-0 flex-col gap-1 text-xs text-muted">
                        <span>Label</span>
                        <select data-detection-filter-label
                                class="min-h-11 w-full rounded-xl border border-border bg-surface px-3 text-xs text-text focus:outline-none focus:ring-2 focus:ring-primary">
                            <option value="">Semua label</option>
                            @foreach($detectionLabels as $labelKey => $labelData)
                                <option value="{{ $labelKey }}">{{ $labelData['name'] ?? $labelKey }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="flex min-w-0 flex-col gap-1 text-xs text-muted">
                        <span>Mode</span>
                        <select data-detection-filter-mode
                                class="min-h-11 w-full rounded-xl border border-border bg-surface px-3 text-xs text-text focus:outline-none focus:ring-2 focus:ring-primary">
                            <option value="">Semua mode</option>
                            <option value="kolam">Kolam</option>
                            <option value="sampel">Sampel</option>
                        </select>
                    </label>

                    <label class="flex min-w-0 flex-col gap-1 text-xs text-muted">
                        <span>Dari tanggal</span>
                        <input type="date" data-detection-filter-from
                               class="min-h-11 w-full rounded-xl border border-border bg-surface px-3 text-xs text-text focus:outline-none focus:ring-2 focus:ring-primary">
                    </label>

                    <label class="flex min-w-0 flex-col gap-1 text-xs text-muted">
                        <span>Sampai tanggal</span>
                        <input type="date" data-detection-filter-to
                               class="min-h-11 w-full rounded-xl border border-border bg-surface px-3 text-xs text-text focus:outline-none focus:ring-2 focus:ring-primary">
                    </label>

                    <div class="flex items-end">
                        <button type="submit" data-detection-filter-apply
                                class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-border bg-surface-alt px-3 text-xs font-semibold text-text transition duration-150 hover:bg-surface focus:outline-none focus:ring-2 focus:ring-primary disabled:opacity-60">
                            Terapkan filter
                        </button>
                    </div>
                </form>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-text table-stack">
                        <caption class="sr-only">Riwayat deteksi kamera kolam ini</caption>
                        <thead class="bg-surface-alt text-xs text-muted">
                            <tr>
                                <th scope="col" class="px-3 py-2 font-semibold">Snapshot</th>
                                <th scope="col" class="px-3 py-2 font-semibold">Waktu (WIB)</th>
                                <th scope="col" class="px-3 py-2 font-semibold">Label</th>
                                <th scope="col" class="px-3 py-2 font-semibold">Tingkat</th>
                                <th scope="col" class="px-3 py-2 text-right font-semibold">Keyakinan</th>
                                <th scope="col" class="px-3 py-2 text-right font-semibold">Jumlah</th>
                                <th scope="col" class="px-3 py-2 font-semibold">Mode</th>
                            </tr>
                        </thead>
                        <tbody data-detection-history-body class="divide-y divide-border"></tbody>
                    </table>
                </div>

                <div class="mt-3 flex items-center justify-between gap-3 text-xs text-muted">
                    <span data-detection-page-info>Halaman 1 dari 1</span>
                    <div class="flex items-center gap-2">
                        <button type="button" data-detection-prev disabled
                                class="inline-flex min-h-11 items-center justify-center rounded-xl border border-border bg-surface px-3 transition duration-150 hover:bg-surface-alt disabled:opacity-40">
                            Sebelumnya
                        </button>
                        <button type="button" data-detection-next disabled
                                class="inline-flex min-h-11 items-center justify-center rounded-xl border border-border bg-surface px-3 transition duration-150 hover:bg-surface-alt disabled:opacity-40">
                            Berikutnya
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <p class="mt-4 border-t border-border pt-3 text-xs text-muted">
            <strong>Hasil deteksi adalah dugaan awal, bukan diagnosis.</strong>
            Konfirmasi kondisi ikan secara langsung kepada petugas atau ahli sebelum mengambil tindakan.
        </p>

        {{-- Dialog pratinjau snapshot; fokus dikunci oleh pengelola dialog di app.js. --}}
        <div data-detection-dialog hidden style="display: none"
             role="dialog" aria-modal="true" aria-labelledby="detection-dialog-title"
             class="fixed inset-0 z-[70] flex items-center justify-center p-4">
            <div data-detection-dialog-backdrop aria-hidden="true"
                 class="absolute inset-0 h-full w-full cursor-default app-scrim"></div>
            <div class="relative z-10 w-full max-w-2xl rounded-2xl border border-border bg-surface p-4 shadow-lg">
                <div class="mb-3 flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="detection-dialog-title" class="text-base font-semibold text-text">Snapshot deteksi</h2>
                        <p data-detection-dialog-caption class="mt-1 text-xs text-muted"></p>
                    </div>
                    <button type="button" data-detection-dialog-close aria-label="Tutup pratinjau snapshot"
                            class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-xl border border-border bg-surface-alt text-text transition duration-150 hover:bg-surface focus:outline-none focus:ring-2 focus:ring-primary">
                        <x-icon name="x" size="w-4 h-4" />
                    </button>
                </div>
                <img data-detection-dialog-img alt="" class="mx-auto max-h-[70vh] w-auto max-w-full rounded-xl border border-border" hidden style="display: none">
                <p data-detection-dialog-error hidden style="display: none" class="mt-2 text-xs text-danger">
                    Snapshot gagal dimuat. Coba tutup lalu buka kembali.
                </p>
                <p class="mt-2 text-xs text-muted">
                    Snapshot bersifat privat dan hanya dapat dibuka oleh pengguna yang sudah masuk.
                </p>
            </div>
        </div>

        {{-- Templat chip/ikon agar JavaScript memakai token dan ikon yang sama dengan Blade. --}}
        <div hidden aria-hidden="true">
            <template data-detection-chip="info"><x-status-chip status="info" /></template>
            <template data-detection-chip="waspada"><x-status-chip status="warning" /></template>
            <template data-detection-chip="bahaya"><x-status-chip status="danger" /></template>
            <template data-detection-mode="kolam">
                <span class="inline-flex items-center gap-1 text-xs text-muted">
                    <x-icon name="fish" size="w-4 h-4" />
                    <span>Kolam</span>
                </span>
            </template>
            <template data-detection-mode="sampel">
                <span class="inline-flex items-center gap-1 text-xs text-muted">
                    <x-icon name="image" size="w-4 h-4" />
                    <span>Sampel</span>
                </span>
            </template>
        </div>
    </section>

    <!-- Grafik Interaktif Time-Series (Chart.js via Alpine.js) -->
    <div class="mb-8 bg-surface border border-border rounded-2xl p-5 shadow-2xs"
         x-data="{
            pondId: {{ $pond->id }},
            activeParam: 'ph',
            activeRange: '24h',
            loading: false,
            error: false,
            view: 'chart',
            data: [],
            zoomed: false,
            tablePage: 0,
            perPage: 20,
            bounds: {{ Js::from($thresholdBounds) }},
            init() {
                this.loadData();
                window.addEventListener('theme-changed', () => this.loadData());
                window.addEventListener('ras-chart-zoomed', () => { this.zoomed = true; });
                window.addEventListener('ras-chart-reset', () => { this.zoomed = false; });
            },
            get unit() { return this.bounds[this.activeParam]?.unit || ''; },
            get paramLabel() { return this.bounds[this.activeParam]?.label || this.activeParam; },
            get latestValue() {
                if (!this.data.length) return null;
                return this.data[this.data.length - 1].avg;
            },
            get minValue() {
                if (!this.data.length) return null;
                return Math.min.apply(null, this.data.map(p => p.min ?? p.avg));
            },
            get maxValue() {
                if (!this.data.length) return null;
                return Math.max.apply(null, this.data.map(p => p.max ?? p.avg));
            },
            get avgValue() {
                if (!this.data.length) return null;
                let total = 0, count = 0;
                this.data.forEach(p => {
                    const c = Number(p.count) > 0 ? Number(p.count) : 1;
                    total += Number(p.avg) * c;
                    count += c;
                });
                return count > 0 ? total / count : null;
            },
            get totalPages() {
                return Math.max(1, Math.ceil(this.data.length / this.perPage));
            },
            get pageData() {
                const start = this.tablePage * this.perPage;
                return this.data.slice(start, start + this.perPage);
            },
            fmt(value) {
                if (value === null || value === undefined || Number.isNaN(Number(value))) return '-';
                const decimals = this.bounds[this.activeParam]?.decimals ?? 2;
                return new Intl.NumberFormat('id-ID', { maximumFractionDigits: decimals }).format(Number(value));
            },
            formatTime(iso) {
                try {
                    return new Date(iso).toLocaleString('id-ID', {
                        timeZone: 'Asia/Jakarta',
                        day: '2-digit', month: 'short', year: 'numeric',
                        hour: '2-digit', minute: '2-digit',
                    }) + ' WIB';
                } catch (e) {
                    return iso;
                }
            },
            statusOf(point) { return point.status || 'normal'; },
            statusWord(point) {
                const s = this.statusOf(point);
                return s === 'danger' ? 'Bahaya' : s === 'warning' ? 'Waspada' : s === 'no_data' ? 'Belum ada data' : 'Normal';
            },
            statusClass(point) {
                const s = this.statusOf(point);
                return s === 'danger' ? 'text-danger' : s === 'warning' ? 'text-warning' : s === 'no_data' ? 'text-muted' : 'text-normal';
            },
            setView(next) {
                this.view = next;
                if (next === 'chart') {
                    this.$nextTick(() => this.render());
                }
            },
            resetZoom() {
                window.resetRASZoom('pondChartCanvas');
                this.zoomed = false;
            },
            async loadData() {
                this.loading = true;
                this.error = false;
                this.zoomed = false;
                this.tablePage = 0;
                try {
                    const rangeMs = this.activeRange === '7d' ? 7 * 24 * 60 * 60 * 1000 : this.activeRange === '30d' ? 30 * 24 * 60 * 60 * 1000 : 24 * 60 * 60 * 1000;
                    const from = new Date(Date.now() - rangeMs).toISOString();
                    const bucket = this.activeRange === '30d' ? 'day' : 'hour';
                    const query = new URLSearchParams({ parameter: this.activeParam, from, bucket });
                    const url = `/api/v1/ponds/${this.pondId}/readings/series?${query}`;
                    const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    const json = await res.json();
                    this.data = json.data || [];
                    this.$nextTick(() => this.render());
                } catch (err) {
                    console.error('Gagal memuat data grafik:', err);
                    this.error = true;
                } finally {
                    this.loading = false;
                }
            },
            render() {
                if (this.view !== 'chart' || this.data.length < 2) return;
                const bound = this.bounds[this.activeParam] || {};
                const isDark = document.documentElement.classList.contains('dark');

                if (window.createRASChart) {
                    window.createRASChart('pondChartCanvas', {
                        data: this.data,
                        label: bound.label || this.activeParam,
                        unit: bound.unit || '',
                        decimals: bound.decimals ?? 2,
                        normalMin: bound.normal_min,
                        normalMax: bound.normal_max,
                        isDark: isDark,
                        statuses: this.data.map(p => p.status || 'normal'),
                        ariaLiveId: 'pondChartAriaLive',
                    });
                }
            }
         }">

        <!-- Toolbar Grafik -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-5 pb-4 border-b border-border">
            <div>
                <h3 class="text-base font-bold text-text">
                    Grafik Riwayat Parameter
                </h3>
                <p class="text-xs text-muted mt-0.5">
                    Garis putus-putus menunjukkan ambang normal. Seret area untuk memperbesar, Ctrl+roda untuk zoom.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <!-- Pilihan Parameter -->
                <select x-model="activeParam"
                        @change="loadData()"
                        aria-label="Pilih parameter grafik"
                        class="text-xs font-medium rounded-xl border border-border bg-surface text-text px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-primary">
                    @foreach(\App\Support\SensorParameter::all() as $p)
                        <option value="{{ $p }}">{{ \App\Support\SensorParameter::label($p) }} ({{ \App\Support\SensorParameter::unit($p) }})</option>
                    @endforeach
                </select>

                <!-- Pilihan Rentang Waktu -->
                <div class="inline-flex rounded-xl border border-border p-0.5 bg-surface-alt text-xs" role="group" aria-label="Rentang waktu grafik">
                    <button type="button"
                            @click="activeRange = '24h'; loadData()"
                            :class="activeRange === '24h' ? 'bg-surface text-text font-semibold shadow-2xs' : 'text-muted hover:text-text'"
                            class="min-h-11 px-3 rounded-lg transition duration-150">
                        24 Jam
                    </button>
                    <button type="button"
                            @click="activeRange = '7d'; loadData()"
                            :class="activeRange === '7d' ? 'bg-surface text-text font-semibold shadow-2xs' : 'text-muted hover:text-text'"
                            class="min-h-11 px-3 rounded-lg transition duration-150">
                        7 Hari
                    </button>
                    <button type="button"
                            @click="activeRange = '30d'; loadData()"
                            :class="activeRange === '30d' ? 'bg-surface text-text font-semibold shadow-2xs' : 'text-muted hover:text-text'"
                            class="min-h-11 px-3 rounded-lg transition duration-150">
                        30 Hari
                    </button>
                </div>

                <!-- Tombol Grafik / Tabel -->
                <div class="inline-flex rounded-xl border border-border p-0.5 bg-surface-alt text-xs" role="group" aria-label="Tampilan data grafik">
                    <button type="button"
                            @click="setView('chart')"
                            :class="view === 'chart' ? 'bg-surface text-text font-semibold shadow-2xs' : 'text-muted hover:text-text'"
                            :aria-pressed="view === 'chart'"
                            class="min-h-11 px-3 rounded-lg transition duration-150">
                        Grafik
                    </button>
                    <button type="button"
                            @click="setView('table')"
                            :class="view === 'table' ? 'bg-surface text-text font-semibold shadow-2xs' : 'text-muted hover:text-text'"
                            :aria-pressed="view === 'table'"
                            class="px-2.5 py-1 rounded-lg transition">
                        Tabel
                    </button>
                </div>

                <button type="button"
                        x-show="zoomed"
                        x-cloak
                        @click="resetZoom()"
                        class="min-h-11 px-3 rounded-xl text-xs font-semibold text-primary bg-primary-tint border border-primary/30 hover:opacity-90 transition duration-150">
                    Reset zoom
                </button>
            </div>
        </div>

        <!-- Ringkasan Min / Rata-rata / Maks untuk rentang yang tampil -->
        <div x-show="data.length > 0" x-cloak class="grid grid-cols-2 sm:grid-cols-4 gap-2 sm:gap-3 mb-4">
            <div class="rounded-xl border border-border bg-surface-alt px-3 py-2">
                <span class="text-xs text-muted block">Nilai terkini</span>
                <span class="font-tabular text-lg font-bold text-text" x-text="fmt(latestValue)"></span>
                <span class="text-xs text-muted" x-text="unit"></span>
            </div>
            <div class="rounded-xl border border-border bg-surface-alt px-3 py-2">
                <span class="text-xs text-muted block">Min</span>
                <span class="font-tabular text-lg font-bold text-text" x-text="fmt(minValue)"></span>
                <span class="text-xs text-muted" x-text="unit"></span>
            </div>
            <div class="rounded-xl border border-border bg-surface-alt px-3 py-2">
                <span class="text-xs text-muted block">Rata-rata</span>
                <span class="font-tabular text-lg font-bold text-text" x-text="fmt(avgValue)"></span>
                <span class="text-xs text-muted" x-text="unit"></span>
            </div>
            <div class="rounded-xl border border-border bg-surface-alt px-3 py-2">
                <span class="text-xs text-muted block">Maks</span>
                <span class="font-tabular text-lg font-bold text-text" x-text="fmt(maxValue)"></span>
                <span class="text-xs text-muted" x-text="unit"></span>
            </div>
        </div>

        <!-- Spanduk galat -->
        <div x-show="error" x-cloak class="mb-3 rounded-xl border border-danger/40 bg-danger-bg px-3 py-2 text-xs text-danger-on flex items-center justify-between gap-3" role="alert">
            <span class="flex items-center gap-1.5">
                <x-icon name="alert-triangle" size="w-4 h-4" class="text-danger" />
                Gagal memuat data grafik.
            </span>
            <button type="button" @click="loadData()" class="font-semibold text-danger underline">Coba lagi</button>
        </div>

        <!-- Area grafik -->
        <div x-show="view === 'chart'" class="relative min-h-72 sm:min-h-80 w-full">
            <div x-show="loading" x-cloak class="absolute inset-0 z-10 rounded-xl border border-border bg-surface/95 p-4" aria-hidden="true">
                <div class="flex h-full flex-col justify-end gap-3">
                    <div class="flex-1 rounded-lg border-b border-l border-border bg-surface-alt/50"></div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="h-3 w-20 rounded bg-surface-alt"></span>
                        <span class="h-3 w-12 rounded bg-surface-alt"></span>
                        <span class="h-3 w-16 rounded bg-surface-alt"></span>
                    </div>
                </div>
            </div>
            <span x-show="loading" x-cloak class="sr-only" role="status">Memuat data grafik</span>

            <!-- Keadaan kosong: 0 titik -->
            <div x-show="!loading && data.length === 0" x-cloak
                 class="h-72 sm:h-80 rounded-xl border border-dashed border-border bg-surface-alt/50 flex flex-col items-center justify-center text-center px-6">
                <x-icon name="bar-chart-2" size="w-10 h-10" class="text-muted mb-3" />
                <p class="text-sm font-semibold text-text">Belum ada data pada rentang ini</p>
                <p class="text-xs text-muted mt-1">Coba pilih rentang waktu yang lebih panjang.</p>
                <button type="button" @click="activeRange = '7d'; loadData()"
                        class="mt-4 px-3 py-2 rounded-xl text-xs font-semibold text-primary-contrast bg-primary hover:opacity-90 transition">
                    Ubah rentang ke 7 hari
                </button>
            </div>

            <!-- Keadaan satu titik: titik besar + nilai -->
            <div x-show="!loading && data.length === 1" x-cloak
                 class="h-72 sm:h-80 rounded-xl border border-border bg-surface-alt/40 flex flex-col items-center justify-center text-center px-6">
                <span class="w-12 h-12 rounded-full bg-primary-tint text-primary flex items-center justify-center mb-3">
                    <x-icon name="activity" size="w-6 h-6" />
                </span>
                <p class="font-tabular text-4xl font-bold text-text">
                    <span x-text="fmt(data.length ? data[0].avg : null)"></span>
                    <span class="text-base font-medium text-muted" x-text="unit"></span>
                </p>
                <p class="text-xs text-muted mt-2" x-text="data.length ? formatTime(data[0].bucket_start) : ''"></p>
                <p class="text-xs text-muted mt-1">Baru satu titik data pada rentang ini.</p>
            </div>

            <div x-show="!loading && data.length > 1" x-cloak class="h-72 sm:h-80 w-full">
                <canvas id="pondChartCanvas"></canvas>
            </div>

            <!-- Pembaca layar: nilai titik yang sedang ditelusuri -->
            <p id="pondChartAriaLive" class="sr-only" aria-live="polite"></p>
        </div>

        <!-- Tampilan tabel aksesibel -->
        <div x-show="view === 'table'" x-cloak>
            <div x-show="data.length === 0" class="rounded-xl border border-dashed border-border bg-surface-alt/50 py-10 text-center text-xs text-muted">
                Belum ada data pada rentang ini.
            </div>

            <div x-show="data.length > 0" class="overflow-x-auto">
                <table class="w-full text-left text-xs text-text table-stack">
                    <caption class="sr-only">Tabel data grafik <span x-text="paramLabel"></span> per rentang waktu</caption>
                    <thead class="bg-surface-alt text-xs text-muted">
                        <tr>
                            <th scope="col" class="px-3 py-2 font-semibold">Waktu (WIB)</th>
                            <th scope="col" class="px-3 py-2 font-semibold text-right">Nilai (<span x-text="unit"></span>)</th>
                            <th scope="col" class="px-3 py-2 font-semibold text-right">Jumlah Sampel</th>
                            <th scope="col" class="px-3 py-2 font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <template x-for="point in pageData" :key="point.bucket_start">
                            <tr class="hover:bg-surface-alt/50">
                                <td class="px-3 py-2 font-tabular text-muted" data-label="Waktu (WIB)" x-text="formatTime(point.bucket_start)"></td>
                                <td class="px-3 py-2 font-tabular text-right font-semibold" data-label="Nilai" x-text="fmt(point.avg)"></td>
                                <td class="px-3 py-2 font-tabular text-right text-muted" data-label="Jumlah sampel" x-text="point.count ?? '-'"></td>
                                <td class="px-3 py-2" data-label="Status">
                                    <span class="inline-flex items-center gap-1.5" :class="statusClass(point)">
                                        <span x-show="statusOf(point) === 'normal'"><x-icon name="check-circle" size="w-4 h-4" /></span>
                                        <span x-show="statusOf(point) === 'warning'"><x-icon name="alert-triangle" size="w-4 h-4" /></span>
                                        <span x-show="statusOf(point) === 'danger'"><x-icon name="x-circle" size="w-4 h-4" /></span>
                                        <span x-text="statusWord(point)"></span>
                                    </span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div x-show="totalPages > 1" class="mt-3 flex items-center justify-between gap-3 text-xs text-muted">
                <span x-text="`Halaman ${tablePage + 1} dari ${totalPages}`"></span>
                <div class="flex items-center gap-2">
                    <button type="button" @click="tablePage = Math.max(0, tablePage - 1)"
                            :disabled="tablePage === 0"
                            class="min-h-11 px-3 rounded-lg border border-border bg-surface hover:bg-surface-alt disabled:opacity-40 transition duration-150">
                        Sebelumnya
                    </button>
                    <button type="button" @click="tablePage = Math.min(totalPages - 1, tablePage + 1)"
                            :disabled="tablePage >= totalPages - 1"
                            class="min-h-11 px-3 rounded-lg border border-border bg-surface hover:bg-surface-alt disabled:opacity-40 transition duration-150">
                        Berikutnya
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Daftar Peringatan Kolam -->
    <div class="bg-surface border border-border rounded-2xl p-5 shadow-2xs">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-base font-bold text-text">
                Peringatan Aktif Kolam Ini
            </h3>
            <span class="text-xs text-muted font-medium">
                {{ $alerts->total() }} Peringatan
            </span>
        </div>

        @if($alerts->isEmpty())
            <div class="py-6 text-center text-xs text-muted">
                <x-icon name="check-circle" size="w-8 h-8" class="text-normal mx-auto mb-2" />
                Tidak ada peringatan aktif untuk kolam ini. Semua parameter dalam kondisi normal.
            </div>
        @else
            <div class="space-y-3">
                @foreach($alerts as $alert)
                    <x-alert-item :alert="$alert" />
                @endforeach
            </div>

            @if($alerts->hasPages())
                <div class="mt-4 pt-3 border-t border-border">
                    {{ $alerts->links() }}
                </div>
            @endif
        @endif
    </div>
</x-layouts.app>
