<?php

namespace App\Http\Controllers;

use App\Models\AiMemory;
use App\Support\AiMemoryService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Memori Elena Travel ✈️: user bisa lihat, tambah, aktif/nonaktif, hapus. */
class AiMemoryController extends Controller
{
    public function index(Request $request)
    {
        return view('packages.memories', [
            'memories' => AiMemoryService::visibleTo($request->user())->latest()->get(),
            'categories' => AiMemory::CATEGORIES,
        ]);
    }

    public function store(Request $request)
    {
        $memory = $this->createMemory($request);
        if (! $memory) {
            return back()->withErrors(['content' => 'Memori ditolak: jangan simpan data peserta, nomor WA/telepon, email, pembayaran/rekening, password, atau API key di memori Elena Travel ✈️.']);
        }

        return back()->with('success', 'Memori Elena Travel ✈️ tersimpan.');
    }

    /** Validasi memori Elena (web + API sama persis). */
    protected function validatedMemory(Request $request): array
    {
        return $request->validate([
            'category' => ['required', Rule::in(AiMemory::CATEGORIES)],
            'scope' => ['required', Rule::in(AiMemory::SCOPES)],
            'content' => 'required|string|max:1000',
        ]);
    }

    /** Inti simpan memori web + API; null = ditolak saringan data sensitif. */
    protected function createMemory(Request $request): ?AiMemory
    {
        $data = $this->validatedMemory($request);

        return AiMemoryService::remember($request->user(), $data['category'], $data['content'], $data['scope']);
    }

    public function toggle(Request $request, AiMemory $memory)
    {
        $this->authorizeMemory($request, $memory);
        $memory->update(['is_active' => ! $memory->is_active]);

        return back()->with('success', $memory->is_active ? 'Memori diaktifkan.' : 'Memori dinonaktifkan, tidak dipakai Elena Travel ✈️.');
    }

    public function destroy(Request $request, AiMemory $memory)
    {
        $this->authorizeMemory($request, $memory);
        $memory->delete();

        return back()->with('success', 'Memori dihapus.');
    }

    /** Memori user lain tidak boleh disentuh; memori organisasi boleh dikelola operasional. */
    protected function authorizeMemory(Request $request, AiMemory $memory): void
    {
        abort_unless($memory->scope === 'organization' || $memory->user_id === $request->user()->id, 403);
    }
}
