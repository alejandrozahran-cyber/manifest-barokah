<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Participant;
use App\Models\ParticipantNote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
        return DB::transaction(function () use ($request, $participant) {
            $note = $participant->notes()->create(
                $this->validated($request) + ['author_name' => $request->user()?->name]
            );
            AuditLog::record('participant_note.created', 'Catatan ditambahkan untuk '.$participant->name.' lewat API.', $note, strict: true);

            return response()->json(['data' => $this->noteArray($note)], 201);
        });
    }

    /** PUT /api/notes/{note} */
    public function update(Request $request, ParticipantNote $note): JsonResponse
    {
        return DB::transaction(function () use ($request, $note) {
            $note->update($this->validated($request));
            AuditLog::record('participant_note.updated', 'Catatan peserta #'.$note->participant_id.' diperbarui lewat API.', $note, strict: true);

            return response()->json(['data' => $this->noteArray($note->fresh())]);
        });
    }

    /** DELETE /api/notes/{note} */
    public function destroy(ParticipantNote $note): JsonResponse
    {
        return DB::transaction(function () use ($note) {
            AuditLog::record('participant_note.deleted', 'Catatan peserta #'.$note->participant_id.' dihapus lewat API.', $note, strict: true);
            $note->delete();

            return response()->json(['message' => 'Catatan peserta dihapus.']);
        });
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
