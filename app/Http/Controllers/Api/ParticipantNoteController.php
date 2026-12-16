<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Participant;
use App\Models\ParticipantNote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ParticipantNoteController extends Controller
{
    use PresentsManifest;

    /** GET /api/participants/{participant}/notes */
    public function index(Participant $participant): JsonResponse
    {
        return response()->json([
            'data' => $participant->notes->map(fn (ParticipantNote $n) => $this->noteArray($n))->values()->all(),
        ]);
    }

    /** POST /api/participants/{participant}/notes */
    public function store(Request $request, Participant $participant): JsonResponse
    {
        $note = $participant->notes()->create(
            $this->validated($request) + ['author_name' => $request->user()?->name]
        );

        return response()->json(['data' => $this->noteArray($note)], 201);
    }

    /** PUT /api/notes/{note} */
    public function update(Request $request, ParticipantNote $note): JsonResponse
    {
        $note->update($this->validated($request));

        return response()->json(['data' => $this->noteArray($note->fresh())]);
    }

    /** DELETE /api/notes/{note} */
    public function destroy(ParticipantNote $note): JsonResponse
    {
        $note->delete();

        return response()->json(['message' => 'Catatan peserta dihapus.']);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'is_important' => ['nullable', 'boolean'],
        ]);
        $data['is_important'] = $request->boolean('is_important');

        return $data;
    }
}
