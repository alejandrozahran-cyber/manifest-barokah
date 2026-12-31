<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Participant;
use App\Models\ParticipantNote;
use App\Support\Idempotency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ParticipantNoteController extends Controller
{
    public function store(Request $request, Participant $participant): RedirectResponse
    {
        return $this->guarded($request, 'participant_note.store.'.$participant->id,
            fn () => $this->storeOnce($request, $participant));
    }

    private function storeOnce(Request $request, Participant $participant): RedirectResponse
    {
        return DB::transaction(function () use ($request, $participant) {
            $data = $this->validated($request);
            $note = $participant->notes()->create($data + ['author_name' => $request->user()?->name]);
            AuditLog::record('participant_note.created', 'Catatan ditambahkan untuk '.$participant->name.'.', $note, strict: true);

            return back()->with('success', 'Catatan untuk '.$participant->name.' tersimpan.');
        });
    }

    public function update(Request $request, ParticipantNote $note): RedirectResponse
    {
        return DB::transaction(function () use ($request, $note) {
            $note->update($this->validated($request));
            AuditLog::record('participant_note.updated', 'Catatan peserta #'.$note->participant_id.' diperbarui.', $note, strict: true);

            return back()->with('success', 'Catatan peserta diperbarui.');
        });
    }

    public function destroy(ParticipantNote $note): RedirectResponse
    {
        return DB::transaction(function () use ($note) {
            AuditLog::record('participant_note.deleted', 'Catatan peserta #'.$note->participant_id.' dihapus.', $note, strict: true);
            $note->delete();

            return back()->with('success', 'Catatan peserta dihapus.');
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

    /**
     * Submit dobel form web (klik dua kali/refresh POST) diabaikan
     * lewat token _idem; token kosong tidak memblokir (form lama).
     * Mutasi/validasi gagal melepas token supaya form bisa
     * diperbaiki dan dikirim ulang. Pola ManualInvoiceController.
     */
    private function guarded(Request $request, string $scope, callable $action): RedirectResponse
    {
        return Idempotency::webGuard($request, $scope, $action);
    }
}
