<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\AiMemoryController as WebAiMemoryController;
use App\Models\AiMemory;
use App\Support\AiMemoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Memori Elena Travel ✈️ untuk aplikasi Flutter (Admin/
 * operasional; owner read-only GET seperti web).
 * Saringan data sensitif + kepemilikan sama persis web:
 * memori user lain tidak bisa disentuh, memori organisasi
 * boleh dikelola operasional.
 *
 * GET    /api/ai-memories
 * POST   /api/ai-memories
 * PUT    /api/ai-memories/{id}
 * POST   /api/ai-memories/{id}/toggle
 * DELETE /api/ai-memories/{id}
 */
class AiMemoryController extends WebAiMemoryController
{
    public function index(Request $request): JsonResponse
    {
        $memories = AiMemoryService::visibleTo($request->user())->latest()->get();

        return response()->json([
            'data' => [
                'memories' => $memories
                    ->map(fn (AiMemory $memory) => $this->memoryPayload($memory))
                    ->values()->all(),
                'categories' => AiMemory::CATEGORIES,
                'scopes' => AiMemory::SCOPES,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $memory = $this->createMemory($request);
        if (! $memory) {
            return response()->json([
                'message' => 'Memori ditolak: jangan simpan data peserta, nomor WA/telepon, email, pembayaran/rekening, password, atau API key di memori Elena Travel ✈️.',
                'errors' => ['content' => ['Memori ditolak oleh saringan data sensitif.']],
            ], 422);
        }

        return response()->json([
            'data' => $this->memoryPayload($memory),
            'message' => 'Memori Elena Travel ✈️ tersimpan.',
        ], 201);
    }

    public function update(Request $request, AiMemory $memory): JsonResponse
    {
        $this->authorizeMemory($request, $memory);
        $data = $this->validatedMemory($request);
        $clean = AiMemoryService::sanitize($data['content']);
        if ($clean === null) {
            return response()->json([
                'message' => 'Memori ditolak: jangan simpan data peserta, nomor WA/telepon, email, pembayaran/rekening, password, atau API key di memori Elena Travel ✈️.',
                'errors' => ['content' => ['Memori ditolak oleh saringan data sensitif.']],
            ], 422);
        }
        $memory->update([
            'category' => $data['category'],
            'scope' => $data['scope'],
            'user_id' => $data['scope'] === 'user' ? $request->user()->id : null,
            'content' => $clean,
        ]);

        return response()->json([
            'data' => $this->memoryPayload($memory->fresh()),
            'message' => 'Memori Elena Travel ✈️ diperbarui.',
        ]);
    }

    public function toggle(Request $request, AiMemory $memory): JsonResponse
    {
        $this->authorizeMemory($request, $memory);
        $memory->update(['is_active' => ! $memory->is_active]);

        return response()->json([
            'data' => $this->memoryPayload($memory->fresh()),
            'message' => $memory->is_active
                ? 'Memori diaktifkan.'
                : 'Memori dinonaktifkan, tidak dipakai Elena Travel ✈️.',
        ]);
    }

    public function destroy(Request $request, AiMemory $memory): JsonResponse
    {
        $this->authorizeMemory($request, $memory);
        $id = $memory->id;
        $memory->delete();

        return response()->json([
            'data' => ['id' => $id],
            'message' => 'Memori dihapus.',
        ]);
    }

    private function memoryPayload(AiMemory $memory): array
    {
        return [
            'id' => $memory->id,
            'scope' => $memory->scope,
            'user_id' => $memory->user_id,
            'category' => $memory->category,
            'category_label' => $memory->categoryLabel(),
            'content' => $memory->content,
            'source' => $memory->source,
            'tour_package_id' => $memory->tour_package_id,
            'is_active' => (bool) $memory->is_active,
            'created_at' => $memory->created_at?->toIso8601String(),
            'updated_at' => $memory->updated_at?->toIso8601String(),
        ];
    }
}
