<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Trip;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ParticipantController extends Controller
{
    public function store(Request $request, Trip $trip): RedirectResponse
    {
        $data=$this->validated($request); $data['lead_source']=$data['lead_source'] ?? 'Lainnya'; $trip->participants()->create($data);
        return back()->with('success', 'Peserta ditambahkan ke manifest.');
    }

    public function update(Request $request, Participant $participant): RedirectResponse
    {
        $participant->update($this->validated($request));
        return back()->with('success', 'Data peserta diperbarui.');
    }

    public function destroy(Participant $participant): RedirectResponse
    {
        $participant->delete();
        return back()->with('success', 'Peserta dihapus dari manifest.');
    }

    public function checkIn(Participant $participant): RedirectResponse
    {
        $participant->update(['checked_in_at' => $participant->checked_in_at ? null : now()]);
        return back()->with('success', $participant->checked_in_at ? $participant->name.' sudah check-in / naik bus.' : 'Check-in '.$participant->name.' dibatalkan.');
    }

    public function refund(Request $request, Participant $participant): RedirectResponse
    {
        $data = $request->validate(['refund_amount'=>['required','integer','min:0'],'refund_note'=>['nullable','string','max:255']]);
        $participant->update(['booking_status'=>'refund','refund_amount'=>$data['refund_amount'],'refund_note'=>$data['refund_note'] ?? null,'refunded_at'=>now(),'checked_in_at'=>null]);
        $participant->histories()->create(['type'=>'refund','from_trip_id'=>$participant->trip_id,'amount'=>$data['refund_amount'],'note'=>$data['refund_note'] ?? null]);
        return back()->with('success', 'Refund '.$participant->name.' tercatat.');
    }

    public function reschedule(Request $request, Participant $participant): RedirectResponse
    {
        $data = $request->validate(['to_trip_id'=>['required','exists:trips,id'],'note'=>['nullable','string','max:255']]);
        $from = $participant->trip_id;
        $participant->update(['trip_id'=>$data['to_trip_id'],'booking_status'=>'aktif','checked_in_at'=>null]);
        $participant->histories()->create(['type'=>'reschedule','from_trip_id'=>$from,'to_trip_id'=>$data['to_trip_id'],'note'=>$data['note'] ?? null]);
        return redirect()->route('trips.show', $data['to_trip_id'])->with('success', $participant->name.' dipindah (reschedule) ke trip ini.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'whatsapp' => ['required', 'string', 'max:30'],
            'pax' => ['required', 'integer', 'min:1'],
            'meeting_point' => ['nullable', 'string', 'max:255'],
            'lead_source' => ['nullable', Rule::in(Participant::LEAD_SOURCES)],
        ]);
    }
}
