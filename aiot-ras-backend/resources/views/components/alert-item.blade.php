@props([
    'alert' => null
])

@php
$level = $alert->level ?? 'warning';
$isResolved = ($alert->resolved_at !== null);
$isRead = ($alert->read_at !== null);
$pondName = $alert->pond->name ?? 'Kolam';

// Peringatan deteksi memakai kolom tambahan; peringatan sensor tidak berubah.
$isDetection = ($alert->type ?? 'sensor') === 'detection';
$detection = $isDetection
    ? \App\Support\FishHealthCatalog::describe((string) $alert->detection_label)
    : null;
$detectionName = $detection['name'] ?? 'Tidak dikenal';
$detectionLevel = $level === 'danger' ? 'danger' : 'warning';
$lastSeen = $alert->detection_last_seen_at ?? $alert->triggered_at;

$borderClass = match($level) {
    'danger' => 'border-l-4 border-l-danger bg-danger-bg/30 border-border',
    default  => 'border-l-4 border-l-warning bg-warning-bg/30 border-border',
};
@endphp

<div class="rounded-2xl border p-4 shadow-2xs transition hover:shadow-xs {{ $borderClass }} flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div class="flex items-start gap-3">
        <div class="mt-0.5">
            @if($isDetection)
                <x-icon name="camera" :class="$level === 'danger' ? 'text-danger' : 'text-warning'" size="w-4 h-4" />
            @else
                <x-icon :name="$level === 'danger' ? 'x-circle' : 'alert-triangle'" :class="$level === 'danger' ? 'text-danger' : 'text-warning'" size="w-4 h-4" />
            @endif
        </div>
        <div>
            @if($isDetection)
                <div class="flex flex-wrap items-center gap-2 mb-1">
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-primary-tint text-primary border border-primary/30">
                        <x-icon name="camera" size="w-4 h-4" />
                        Deteksi kamera
                    </span>
                    <span class="font-semibold text-sm text-text">
                        {{ $detectionName }}
                    </span>
                    <x-status-chip :status="$detectionLevel" size="sm" />
                    <span class="text-xs px-2 py-0.5 rounded-full bg-surface-alt text-muted border border-border">
                        {{ $pondName }}
                    </span>
                    @if(!$isRead)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-primary/15 text-primary border border-primary/30">
                            Baru
                        </span>
                    @endif
                    @if($isResolved)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-normal-bg text-normal-on border border-normal/30">
                            <x-icon name="check-circle" size="w-4 h-4" />
                            Terselesaikan
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-danger-bg text-danger-on border border-danger/30">
                            <x-icon name="alert-triangle" size="w-4 h-4" />
                            Aktif
                        </span>
                    @endif
                </div>

                <p class="text-xs text-muted flex flex-wrap items-center gap-2 mt-1">
                    <span>Jumlah: <span class="font-semibold text-text">{{ (int) $alert->detection_count }}</span> ikan</span>
                    <span>&bull; Terakhir terlihat: {{ \App\Support\TimeDisplay::wibDateTime($lastSeen) }} WIB</span>
                    <span>&bull; {{ \App\Support\TimeDisplay::relative($lastSeen) }}</span>
                </p>

                <p class="text-xs text-muted mt-1">
                    {{ $alert->message }}
                </p>

                <a href="{{ route('web.ponds.show', $alert->pond_id) }}"
                   class="mt-1.5 inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline">
                    <x-icon name="eye" size="w-4 h-4" />
                    Lihat Detail Kolam
                </a>
            @else
                <div class="flex flex-wrap items-center gap-2 mb-1">
                    <span class="font-semibold text-sm text-text">
                        {{ $alert->message }}
                    </span>
                    <span class="text-xs px-2 py-0.5 rounded-full bg-surface-alt text-muted border border-border">
                        {{ $pondName }}
                    </span>
                    @if(!$isRead)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-primary/15 text-primary border border-primary/30">
                            Baru
                        </span>
                    @endif
                    @if($isResolved)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-normal-bg text-normal-on border border-normal/30">
                            <x-icon name="check-circle" size="w-4 h-4" />
                            Terselesaikan
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-danger-bg text-danger-on border border-danger/30">
                            <x-icon name="alert-triangle" size="w-4 h-4" />
                            Aktif
                        </span>
                    @endif
                </div>

                <p class="text-xs text-muted flex flex-wrap items-center gap-2 mt-1">
                    <span>Dipicu: {{ \App\Support\TimeDisplay::wibDateTime($alert->triggered_at) }} WIB</span>
                    <span>&bull; {{ \App\Support\TimeDisplay::relative($alert->triggered_at) }}</span>
                    @if($alert->read_at)
                        <span>&bull; Dibaca: {{ \App\Support\TimeDisplay::wib($alert->read_at) }}</span>
                    @endif
                </p>
            @endif
        </div>
    </div>

    <!-- Aksi -->
    <div class="flex items-center gap-2 self-end sm:self-center shrink-0">
        @if(!$isRead)
            <form action="{{ route('web.alerts.read', $alert->id) }}" method="POST" data-submit-feedback aria-busy="false">
                @csrf
                <button type="submit" class="inline-flex min-h-11 items-center gap-1.5 px-3 text-xs font-medium rounded-xl text-primary-contrast bg-primary hover:opacity-90 transition focus:outline-none focus:ring-2 focus:ring-primary">
                    <x-icon name="check-circle" size="w-4 h-4" />
                    Tandai Dibaca
                </button>
            </form>
        @else
            <span class="text-xs text-muted italic">Sudah dibaca</span>
        @endif
    </div>
</div>
