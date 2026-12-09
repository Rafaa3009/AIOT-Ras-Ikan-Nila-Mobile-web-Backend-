<x-layouts.app title="Daftar Peringatan">
    <x-slot:header>
        Pusat Peringatan
    </x-slot:header>

    <!-- Toolbar Filter -->
    <div class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-surface border border-border p-4 rounded-xl shadow-2xs">
        <div>
            <h2 class="text-base font-bold text-text">
                Peringatan Sensor dan Deteksi Kamera
            </h2>
            <p class="text-xs text-muted mt-0.5">
                Daftar peringatan batas ambang kualitas air dan hasil deteksi kamera. Hasil deteksi adalah dugaan awal, bukan diagnosis.
            </p>
        </div>

        <!-- Filter Tab Buttons -->
        <div class="flex flex-wrap gap-1 rounded-lg border border-border p-1 bg-surface-alt text-xs self-start sm:self-center" role="group" aria-label="Filter peringatan">
            <a href="{{ route('web.alerts.index', ['filter' => 'unread']) }}"
               @if($filter === 'unread') aria-current="page" @endif
               class="inline-flex min-h-11 items-center px-3 rounded-md transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary {{ $filter === 'unread' ? 'bg-surface text-primary font-semibold shadow-2xs' : 'text-muted hover:text-text' }}">
                Belum Dibaca
            </a>
            <a href="{{ route('web.alerts.index', ['filter' => 'active']) }}"
               @if($filter === 'active') aria-current="page" @endif
               class="inline-flex min-h-11 items-center px-3 rounded-md transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary {{ $filter === 'active' ? 'bg-surface text-primary font-semibold shadow-2xs' : 'text-muted hover:text-text' }}">
                Aktif
            </a>
            <a href="{{ route('web.alerts.index', ['filter' => 'all']) }}"
               @if($filter === 'all') aria-current="page" @endif
               class="inline-flex min-h-11 items-center px-3 rounded-md transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary {{ $filter === 'all' ? 'bg-surface text-primary font-semibold shadow-2xs' : 'text-muted hover:text-text' }}">
                Semua
            </a>
        </div>
    </div>

    <!-- Daftar Peringatan -->
    @if($alerts->isEmpty())
        <x-empty-state title="Tidak ada peringatan" description="Tidak ada peringatan sensor maupun deteksi kamera yang sesuai dengan filter yang dipilih." icon="bell" />
    @else
        <div class="space-y-3 mb-6">
            @foreach($alerts as $alert)
                <x-alert-item :alert="$alert" />
            @endforeach
        </div>

        @if($alerts->hasPages())
            <div class="bg-surface border border-border p-4 rounded-xl shadow-2xs">
                {{ $alerts->links() }}
            </div>
        @endif
    @endif
</x-layouts.app>
