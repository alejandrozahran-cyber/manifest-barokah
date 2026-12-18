<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Trip;
use App\Support\Idempotency;
use App\Support\ManifestRules;
use App\Support\ParticipantActions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ParticipantController extends Controller
{
    public function store(Request $request, Trip $trip): RedirectResponse
    {
        $data = $request->validate(ManifestRules::participantRules());
        if (Idempotency::webDuplicate($request, 'participant.store')) {
            return back()->with('success', 'Peserta sudah ditambahkan (kiriman dobel diabaikan).');
        }
        try {
            ParticipantActions::createParticipant($trip, $data);
        } catch (ValidationException $e) {
            Idempotency::webRelease($request, 'participant.store');
            throw $e;
        }

        return back()->with('success', 'Peserta ditambahkan ke manifest.');
    }

    public function update(Request $request, Participant $participant): RedirectResponse
    {
        $data = $request->validate(ManifestRules::participantRules());
        ParticipantActions::updateParticipant($participant, $data);

        return back()->with('success', 'Data peserta diperbarui.');
    }

    public function destroy(Participant $participant): RedirectResponse
    {
        ParticipantActions::deleteParticipant($participant);

        return back()->with('success', 'Peserta dihapus dari manifest (masuk Sampah, bisa dipulihkan).');
    }

    public function refund(Request $request, Participant $participant): RedirectResponse
    {
        $data = $request->validate([
            'refund_amount' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'refund_note' => ['nullable', 'string', 'max:255'],
        ]);
        if (Idempotency::webDuplicate($request, 'participant.refund')) {
            return back()->with('success', 'Refund sudah tercatat (kiriman dobel diabaikan).');
        }
        try {
            ParticipantActions::refund($participant, (int) $data['refund_amount'], $data['refund_note'] ?? null);
        } catch (ValidationException $e) {
            Idempotency::webRelease($request, 'participant.refund');
            throw $e;
        }

        return back()->with('success', 'Refund '.$participant->name.' tercatat; kursinya dibebaskan.');
    }

    public function reschedule(Request $request, Participant $participant): RedirectResponse
    {
        $data = $request->validate([
            'to_trip_id' => ['required', 'integer', Rule::exists('trips', 'id')->whereNull('deleted_at')],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        if (Idempotency::webDuplicate($request, 'participant.reschedule')) {
            return back()->with('success', 'Reschedule sudah tercatat (kiriman dobel diabaikan).');
        }
        try {
            ParticipantActions::reschedule($participant, (int) $data['to_trip_id'], $data['note'] ?? null);
        } catch (ValidationException $e) {
            Idempotency::webRelease($request, 'participant.reschedule');
            throw $e;
        }

        return redirect()->route('trips.show', $data['to_trip_id'])
            ->with('success', $participant->name.' dipindah (reschedule) ke trip ini; kursi lama dibebaskan.');
    }
}
