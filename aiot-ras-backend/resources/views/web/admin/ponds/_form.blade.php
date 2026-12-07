@php($isEdit = $pond !== null)

<div class="max-w-2xl">
    <div class="mb-5">
        <h2 class="text-xl font-semibold text-text">{{ $isEdit ? 'Ubah kolam' : 'Tambah kolam' }}</h2>
        <p class="text-xs text-muted mt-0.5">
            {{ $isEdit ? 'Perbarui nama, lokasi, atau status kolam.' : 'Lengkapi data kolam baru. Mode kontrol diatur otomatis oleh sistem.' }}
        </p>
    </div>

    @if($errors->any())
        <div class="mb-5 p-4 rounded-2xl bg-danger-bg border border-danger/30 text-danger-on text-sm" role="alert" data-error-summary>
            <div class="flex items-center gap-2 font-semibold">
                <x-icon name="alert-triangle" size="w-4 h-4" class="text-danger" />
                <span>Periksa kembali isian berikut</span>
            </div>
            <ul class="mt-2 list-disc list-inside space-y-1 text-xs">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $action }}" data-submit-feedback data-unsaved-form aria-busy="false" class="bg-surface border border-border rounded-2xl p-5 shadow-2xs space-y-5">
        @csrf
        @if($method !== 'POST')
            @method($method)
        @endif

        @if($isEdit)
            <input type="hidden" name="pond_id" value="{{ $pond->id }}">
        @endif

        <fieldset class="space-y-4 rounded-xl border border-border p-4">
            <legend class="px-1 text-sm font-semibold text-text">Data kolam</legend>
        <div>
            <label for="name" class="block text-sm font-medium text-text mb-1">
                Nama kolam <span class="text-danger">*</span>
            </label>
            <input id="name" name="name" type="text" required maxlength="255"
                   value="{{ old('name', $pond?->name) }}"
                   @if($errors->has('name')) aria-invalid="true" @endif
                   class="w-full min-h-11 rounded-xl border px-3 py-2 text-sm bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary {{ $errors->has('name') ? 'border-danger' : 'border-border focus:border-primary' }}">
            @error('name')
                <p class="mt-1 text-sm text-danger">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="location" class="block text-sm font-medium text-text mb-1">Lokasi</label>
            <input id="location" name="location" type="text" maxlength="255"
                   value="{{ old('location', $pond?->location) }}"
                   @if($errors->has('location')) aria-invalid="true" @endif
                   placeholder="Contoh: Blok A1"
                   class="w-full min-h-11 rounded-xl border px-3 py-2 text-sm bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary {{ $errors->has('location') ? 'border-danger' : 'border-border focus:border-primary' }}">
            @error('location')
                <p class="mt-1 text-sm text-danger">{{ $message }}</p>
            @enderror
        </div>
        </fieldset>

        <fieldset class="space-y-4 rounded-xl border border-border p-4" data-geo-location>
            <legend class="px-1 text-sm font-semibold text-text">Koordinat kolam</legend>
            <p class="text-xs text-muted">
                Opsional. Isi latitude dan longitude bersama, atau kosongkan keduanya.
                Koordinat tidak ditampilkan di halaman publik.
            </p>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="latitude" class="block text-sm font-medium text-text mb-1">Latitude</label>
                    <input id="latitude" name="latitude" type="number" step="0.0000001" min="-90" max="90" inputmode="decimal"
                           value="{{ old('latitude', $pond?->latitude) }}"
                           data-geo-latitude
                           @if($errors->has('latitude')) aria-invalid="true" @endif
                           placeholder="Contoh: -6.5500000"
                           class="w-full min-h-11 rounded-xl border px-3 py-2 text-sm bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary {{ $errors->has('latitude') ? 'border-danger' : 'border-border focus:border-primary' }}">
                    @error('latitude')
                        <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="longitude" class="block text-sm font-medium text-text mb-1">Longitude</label>
                    <input id="longitude" name="longitude" type="number" step="0.0000001" min="-180" max="180" inputmode="decimal"
                           value="{{ old('longitude', $pond?->longitude) }}"
                           data-geo-longitude
                           @if($errors->has('longitude')) aria-invalid="true" @endif
                           placeholder="Contoh: 107.4500000"
                           class="w-full min-h-11 rounded-xl border px-3 py-2 text-sm bg-surface text-text focus:outline-none focus:ring-2 focus:ring-primary {{ $errors->has('longitude') ? 'border-danger' : 'border-border focus:border-primary' }}">
                    @error('longitude')
                        <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button type="button" data-geo-locate
                        class="inline-flex min-h-11 items-center gap-2 px-4 py-2 rounded-xl text-xs font-semibold text-primary bg-surface-alt border border-border hover:text-primary-contrast hover:bg-primary transition-colors duration-150">
                    <x-icon name="pin" size="w-4 h-4" />
                    Gunakan lokasi saya
                </button>
                <p data-geo-status class="text-xs text-muted" role="status" aria-live="polite"></p>
            </div>
        </fieldset>

        <fieldset class="rounded-xl border border-border p-4">
            <legend class="px-1 text-sm font-semibold text-text">Status</legend>
            <div>
            <label class="inline-flex min-h-11 items-center gap-2.5 cursor-pointer">
                <input type="hidden" name="is_active" value="0">
                <input id="is_active" name="is_active" type="checkbox" value="1"
                       @if($errors->has('is_active')) aria-invalid="true" @endif
                       @checked(old('is_active', $pond?->is_active ?? true))
                       class="w-4 h-4 rounded border-border text-primary focus:ring-primary">
                <span class="text-sm font-medium text-text">Kolam aktif</span>
            </label>
                <p class="mt-1 text-sm text-muted">
                Kolam nonaktif tetap tersimpan, tetapi tidak ditampilkan pada pemantauan aktif.
            </p>
            @error('is_active')
                <p class="mt-1 text-sm text-danger">{{ $message }}</p>
            @enderror
            </div>
        </fieldset>

        <div class="pt-2 flex items-center gap-2">
            <button type="submit"
                    class="inline-flex min-h-11 items-center gap-2 px-4 py-2 rounded-xl text-xs font-semibold text-primary-contrast bg-primary hover:bg-primary/90 transition-colors duration-150">
                <x-icon name="check-circle" size="w-4 h-4" />
                Simpan
            </button>
            <a href="{{ route('web.admin.ponds.index') }}"
               class="inline-flex min-h-11 items-center px-4 py-2 rounded-xl text-xs font-semibold text-muted bg-surface-alt border border-border hover:text-text transition-colors duration-150">
                Batal
            </a>
        </div>
    </form>
</div>
