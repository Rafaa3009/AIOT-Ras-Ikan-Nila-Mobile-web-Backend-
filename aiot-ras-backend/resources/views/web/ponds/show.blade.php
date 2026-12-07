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
