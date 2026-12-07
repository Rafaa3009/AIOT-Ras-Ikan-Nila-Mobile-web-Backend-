<x-layouts.app title="Kelola Kolam">
    <x-slot:header>
        Kelola Kolam
    </x-slot:header>

    <div class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h2 class="text-xl font-semibold text-text">Manajemen kolam</h2>
            <p class="text-xs text-muted mt-0.5">
                Tambah, ubah, aktifkan/nonaktifkan, atau hapus kolam pemantauan.
            </p>
            <p class="admin-list-count mt-2 text-xs font-medium text-muted">
                {{ $ponds->total() }} kolam dalam hasil ini
            </p>
        </div>

        <a href="{{ route('web.admin.ponds.create') }}"
           class="inline-flex min-h-11 items-center justify-center gap-2 px-4 py-2 rounded-xl text-xs font-semibold text-primary-contrast bg-primary hover:bg-primary/90 transition-colors duration-150 shadow-2xs self-start sm:self-auto">
            <x-icon name="pond" size="w-4 h-4" />
            Tambah Kolam
        </a>
    </div>

    <!-- Pencarian & filter -->
    <form method="GET" action="{{ route('web.admin.ponds.index') }}"
          class="mb-5 bg-surface border border-border rounded-xl p-4 shadow-2xs flex flex-wrap items-end gap-3">
        <div class="min-w-[12rem] flex-1">
            <label for="q" class="block text-xs font-medium text-text mb-1">Cari nama kolam</label>
            <input id="q" name="q" type="search" value="{{ $search }}"
                   placeholder="Contoh: Kolam A"
                   class="w-full min-h-11 rounded-xl border border-border bg-surface px-3 py-2 text-sm text-text placeholder:text-muted focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary">
        </div>

        <div class="min-w-[10rem] flex-1 sm:flex-none sm:w-48">
            <label for="status" class="block text-xs font-medium text-text mb-1">Status</label>
            <select id="status" name="status"
                    class="w-full min-h-11 rounded-xl border border-border bg-surface px-3 py-2 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary">
                <option value="all" @selected($status === 'all')>Semua status</option>
                <option value="active" @selected($status === 'active')>Aktif</option>
                <option value="inactive" @selected($status === 'inactive')>Nonaktif</option>
            </select>
        </div>

        <div class="flex gap-2">
            <button type="submit"
                    class="inline-flex min-h-11 items-center gap-2 px-4 py-2 rounded-xl text-xs font-semibold text-primary-contrast bg-primary hover:bg-primary/90 transition-colors duration-150">
                <x-icon name="activity" size="w-3.5 h-3.5" />
                Cari
            </button>
            <a href="{{ route('web.admin.ponds.index') }}"
               class="inline-flex min-h-11 items-center px-4 py-2 rounded-xl text-xs font-semibold text-muted bg-surface-alt border border-border hover:text-text transition-colors duration-150">
                Atur Ulang
            </a>
        </div>
    </form>

    @if($ponds->isEmpty())
        <x-empty-state title="Belum ada kolam"
                       description="Tidak ada kolam yang cocok dengan pencarian atau filter yang dipilih."
                       icon="pond">
            <a href="{{ route('web.admin.ponds.create') }}"
               class="inline-flex min-h-11 items-center gap-2 mt-4 px-4 py-2 rounded-xl text-xs font-semibold text-primary-contrast bg-primary hover:bg-primary/90 transition-colors duration-150">
                <x-icon name="pond" size="w-4 h-4" />
                Tambah Kolam
            </a>
        </x-empty-state>
    @else
        <div class="bg-surface border border-border rounded-xl shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm table-stack">
                    <thead class="bg-surface-alt text-xs text-muted">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left font-semibold">Nama</th>
                            <th scope="col" class="px-4 py-3 text-left font-semibold">Lokasi</th>
                            <th scope="col" class="px-4 py-3 text-left font-semibold">Koordinat</th>
                            <th scope="col" class="px-4 py-3 text-left font-semibold">Perangkat</th>
                            <th scope="col" class="px-4 py-3 text-left font-semibold">Data Bacaan</th>
                            <th scope="col" class="px-4 py-3 text-left font-semibold">Status</th>
                            <th scope="col" class="px-4 py-3 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach($ponds as $pond)
                            <tr class="hover:bg-surface-alt/50 transition">
                                <td class="px-4 py-3 font-semibold text-text" data-label="Nama">{{ $pond->name }}</td>
                                <td class="px-4 py-3 text-muted" data-label="Lokasi">{{ $pond->location ?: '—' }}</td>
                                <td class="px-4 py-3" data-label="Koordinat">
                                    @if($pond->hasCoordinates())
                                        <span class="block font-tabular text-xs text-text">{{ $pond->coordinateLabel() }}</span>
                                        <a href="{{ $pond->mapUrl() }}" target="_blank" rel="noopener noreferrer"
                                           class="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline">
                                            <x-icon name="pin" size="w-3.5 h-3.5" />
                                            Buka di peta
                                        </a>
                                    @else
                                        <span class="text-xs text-muted">Lokasi belum diatur</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 font-tabular text-text" data-label="Perangkat">{{ $pond->devices_count }}</td>
                                <td class="px-4 py-3 font-tabular text-text" data-label="Data Bacaan">{{ $pond->readings_count }}</td>
                                <td class="px-4 py-3" data-label="Status">
                                    @if($pond->is_active)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-normal-bg text-normal-on border border-normal">
                                            <x-icon name="check-circle" size="w-3.5 h-3.5" />
                                            <span>Aktif</span>
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-offline-bg text-offline-on border border-offline">
                                            <x-icon name="x-circle" size="w-3.5 h-3.5" />
                                            <span>Nonaktif</span>
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3" data-label="Aksi">
                                    <div class="flex flex-wrap items-center justify-end gap-1.5">
                                        <a href="{{ route('web.admin.ponds.edit', $pond) }}"
                                           class="inline-flex min-h-11 items-center px-3 rounded-lg text-xs font-semibold text-primary bg-surface-alt border border-border hover:text-primary-contrast hover:bg-primary transition-colors duration-150">
                                            Ubah
                                        </a>

                                        <div x-data="{ confirmOpen: false }">
                                            <button type="button" @click="confirmOpen = true"
                                                    class="inline-flex min-h-11 items-center gap-1.5 px-3 rounded-lg text-xs font-semibold text-warning-on bg-warning-bg border border-warning hover:opacity-90 transition-colors duration-150">
                                                <x-icon name="alert-triangle" size="w-4 h-4" />
                                                {{ $pond->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                            <div x-show="confirmOpen" x-transition.opacity.duration.150ms style="display: none;"
                                                 class="fixed inset-0 z-50 flex items-center justify-center p-4"
                                                 role="dialog" aria-modal="true"
                                                 aria-labelledby="pond-status-title-{{ $pond->id }}">
                                                <div class="app-scrim absolute inset-0" @click="confirmOpen = false"></div>
                                                <div class="relative w-full max-w-sm bg-surface border border-border rounded-2xl p-5 shadow-lg">
                                                    <h3 id="pond-status-title-{{ $pond->id }}" class="text-base font-semibold text-text">
                                                        {{ $pond->is_active ? 'Nonaktifkan kolam?' : 'Aktifkan kolam?' }}
                                                    </h3>
                                                    <p class="mt-2 text-sm text-muted">
                                                        Status kolam <strong class="text-text">{{ $pond->name }}</strong> akan diubah menjadi {{ $pond->is_active ? 'nonaktif' : 'aktif' }}.
                                                    </p>
                                                    <div class="mt-5 flex flex-wrap justify-end gap-2">
                                                        <button type="button" @click="confirmOpen = false"
                                                                class="min-h-11 px-4 rounded-xl text-xs font-semibold text-muted bg-surface-alt border border-border">
                                                            Batal
                                                        </button>
                                                        <form method="POST" data-submit-feedback action="{{ route('web.admin.ponds.status', $pond) }}">
                                                            @csrf
                                                            @method('PATCH')
                                                            <button type="submit"
                                                                    class="inline-flex min-h-11 items-center gap-1.5 px-4 rounded-xl text-xs font-semibold text-warning-on bg-warning-bg border border-warning">
                                                                <x-icon name="alert-triangle" size="w-4 h-4" />
                                                                {{ $pond->is_active ? 'Nonaktifkan kolam' : 'Aktifkan kolam' }}
                                                            </button>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div x-data="{ confirmOpen: false }">
                                            <button type="button"
                                                    @click="confirmOpen = true"
                                                    class="inline-flex min-h-11 items-center gap-1.5 px-3 rounded-lg text-xs font-semibold text-danger-on bg-danger-bg border border-danger hover:opacity-90 transition-colors duration-150">
                                                <x-icon name="alert-triangle" size="w-4 h-4" />
                                                Hapus
                                            </button>

                                            <!-- Dialog konfirmasi hapus (Alpine) -->
                                            <div x-show="confirmOpen"
                                                 x-transition.opacity
                                                 style="display: none;"
                                                 class="fixed inset-0 z-50 flex items-center justify-center p-4"
                                                 role="dialog" aria-modal="true"
                                                 aria-labelledby="delete-pond-title-{{ $pond->id }}">
                                                <div class="app-scrim absolute inset-0" @click="confirmOpen = false"></div>

                                                <div class="relative w-full max-w-sm bg-surface border border-border rounded-2xl p-5 shadow-lg">
                                                    <div class="flex items-start gap-3">
                                                        <div class="w-10 h-10 shrink-0 rounded-xl bg-danger-bg text-danger flex items-center justify-center border border-danger/30">
                                                            <x-icon name="alert-triangle" size="w-5 h-5" />
                                                        </div>
                                                        <div>
                                                        <h3 id="delete-pond-title-{{ $pond->id }}" class="text-base font-semibold text-text">
                                                                Hapus kolam?
                                                            </h3>
                                                            <p class="text-xs text-muted mt-1 leading-relaxed">
                                                                Kolam <strong class="text-text">{{ $pond->name }}</strong> akan dihapus permanen. Kolam yang masih memiliki perangkat atau data bacaan tidak dapat dihapus.
                                                            </p>
                                                        </div>
                                                    </div>

                                                    <div class="mt-5 flex items-center justify-end gap-2">
                                                        <button type="button" @click="confirmOpen = false"
                                                                class="min-h-11 px-4 py-2 rounded-xl text-xs font-semibold text-muted bg-surface-alt border border-border hover:text-text transition-colors duration-150">
                                                            Batal
                                                        </button>
                                                        <form method="POST" data-submit-feedback action="{{ route('web.admin.ponds.destroy', $pond) }}">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit"
                                                                    class="inline-flex min-h-11 items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold text-danger-on bg-danger-bg border border-danger hover:opacity-90 transition-colors duration-150">
                                                                <x-icon name="alert-triangle" size="w-4 h-4" />
                                                                Hapus Kolam
                                                            </button>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-4">
            {{ $ponds->links() }}
        </div>
    @endif
</x-layouts.app>
