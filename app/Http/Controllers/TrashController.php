<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Trip;
use App\Support\ParticipantActions;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Sampah: trip & peserta soft-deleted, bisa dipulihkan/dihapus permanen. */
class TrashController extends Controller
{
    public function index(): View
    {
        return view('trash.index', [
            'trips' => Trip::onlyTrashed()->withCount(['participants' => fn ($q) => $q->withTrashed()])
                ->latest('deleted_at')->paginate(50, ['*'], 'trips_page'),
            'participants' => Participant::onlyTrashed()
                ->with(['trip' => fn ($q) => $q->withTrashed()])
                ->latest('deleted_at')->paginate(50, ['*'], 'participants_page'),
        ]);
    }

    public function restoreTrip(int $trip): RedirectResponse
    {
        $restored = ParticipantActions::restoreTrip($trip);

        return back()->with('success', 'Trip "'.$restored->name.'" dipulihkan dari Sampah.');
    }

    public function forceDeleteTrip(int $trip): RedirectResponse
    {
        ParticipantActions::forceDeleteTrip($trip);

        return back()->with('success', 'Trip beserta manifestnya dihapus permanen.');
    }

    public function restoreParticipant(int $participant): RedirectResponse
    {
        $restored = ParticipantActions::restoreParticipant($participant);

        return back()->with('success', 'Peserta '.$restored->name.' dipulihkan dari Sampah.');
    }

    public function forceDeleteParticipant(int $participant): RedirectResponse
    {
        ParticipantActions::forceDeleteParticipant($participant);

        return back()->with('success', 'Peserta dihapus permanen.');
    }
}
