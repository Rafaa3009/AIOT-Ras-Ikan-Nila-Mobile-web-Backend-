<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pond\StorePondRequest;
use App\Http\Requests\Pond\UpdatePondRequest;
use App\Models\Pond;
use App\Services\PondService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PondAdminController extends Controller
{
    public function __construct(private readonly PondService $pondService) {}

    /**
     * Daftar kolam dengan pencarian nama, filter status, dan paginasi.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');

        $isActive = match ($status) {
            'active' => true,
            'inactive' => false,
            default => null,
        };

        $ponds = $this->pondService->paginatePonds(
            search: $search !== '' ? $search : null,
            isActive: $isActive,
        );

        return view('web.admin.ponds.index', compact('ponds', 'search', 'status'));
    }

    public function create(): View
    {
        return view('web.admin.ponds.create');
    }

    public function store(StorePondRequest $request): RedirectResponse
    {
        $pond = $this->pondService->createPond($this->payload($request));

        return redirect()
            ->route('web.admin.ponds.index')
            ->with('success', "Kolam \"{$pond->name}\" berhasil ditambahkan.");
    }

    public function edit(Pond $pond): View
    {
        return view('web.admin.ponds.edit', compact('pond'));
    }

    public function update(UpdatePondRequest $request, Pond $pond): RedirectResponse
    {
        $this->pondService->updatePond($pond, $this->payload($request));

        return redirect()
            ->route('web.admin.ponds.index')
            ->with('success', "Kolam \"{$pond->name}\" berhasil diperbarui.");
    }

    /**
     * Membalik status aktif/nonaktif kolam.
     */
    public function updateStatus(Pond $pond): RedirectResponse
    {
        $activating = ! $pond->is_active;

        $this->pondService->updatePond($pond, ['is_active' => $activating]);

        $statusText = $activating ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('web.admin.ponds.index')
            ->with('success', "Kolam \"{$pond->name}\" berhasil {$statusText}.");
    }

    public function destroy(Pond $pond): RedirectResponse
    {
        try {
            $this->pondService->deletePond($pond);
        } catch (ValidationException $exception) {
            return redirect()
                ->route('web.admin.ponds.index')
                ->with('error', collect($exception->errors())->flatten()->first() ?? 'Kolam tidak dapat dihapus.');
        }

        return redirect()
            ->route('web.admin.ponds.index')
            ->with('success', "Kolam \"{$pond->name}\" berhasil dihapus.");
    }

    /**
     * Hanya nama, lokasi, dan status aktif yang dapat diubah dari web.
     * control_mode sengaja tidak diikutkan (kontrol manual ditunda).
     *
     * @return array<string, mixed>
     */
    private function payload(StorePondRequest|UpdatePondRequest $request): array
    {
        $payload = [
            'name' => $request->validated('name'),
            'location' => $request->validated('location'),
            'is_active' => $request->boolean('is_active'),
        ];

        // Koordinat hanya diikutkan bila formulir memang mengirimkannya, agar
        // pembaruan sebagian tidak menghapus koordinat yang sudah tersimpan.
        if ($request->has('latitude') || $request->has('longitude')) {
            $payload['latitude'] = $request->validated('latitude');
            $payload['longitude'] = $request->validated('longitude');
        }

        return $payload;
    }
}
