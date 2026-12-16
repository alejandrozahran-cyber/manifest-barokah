<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\ParticipantNote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ParticipantNoteController extends Controller
{
    public function store(Request $request, Participant $participant): RedirectResponse
    {
        $data = $this->validated($request);
        $participant->notes()->create($data + ['author_name' => $request->user()?->name]);

        return back()->with('success', 'Catatan untuk '.$participant->name.' tersimpan.');
    }

    public function update(Request $request, ParticipantNote $note): RedirectResponse
    {
        $note->update($this->validated($request));

        return back()->with('success', 'Catatan peserta diperbarui.');
    }

    public function destroy(ParticipantNote $note): RedirectResponse
    {
        $note->delete();

        return back()->with('success', 'Catatan peserta dihapus.');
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
