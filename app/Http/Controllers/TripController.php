<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use App\Support\Idempotency;
use App\Support\ManifestRules;
use App\Support\ParticipantActions;
use App\Support\SecureImageUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TripController extends Controller
{
    public function index(Request $request): View
    {
        $search = self::searchText($request);
        $period = $request->query('period');
        $period = in_array($period, ['upcoming', 'past'], true) ? $period : '';
        $today = now()->toDateString();
        // Pagination + agregat SQL: tidak lagi memuat semua peserta &
        // pembayaran hanya untuk daftar trip.
        $trips = Trip::query()
            ->withCount('participants')
            ->addSelect(['trips.*'])
            ->selectSub(self::seatsTakenSql(), 'seats_taken')
            ->selectSub(self::moneyInSql(), 'money_in')
            ->selectSub(self::moneyOutstandingSql(), 'money_outstanding')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('destination', 'like', '%'.$search.'%');
            }))
            ->when($period === 'upcoming', fn ($query) => $query->whereDate('departure_date', '>=', $today))
            ->when($period === 'past', fn ($query) => $query->whereDate('departure_date', '<', $today))
            // Keberangkatan mendatang terdekat dahulu, lalu riwayat terbaru.
            ->orderByRaw('case when departure_date >= ? then 0 else 1 end', [$today])
            ->orderByRaw('case when departure_date >= ? then departure_date end asc', [$today])
            ->orderByDesc('departure_date')
            ->orderBy('id')
            ->paginate(20)->appends(['q' => $search, 'period' => $period]);

        return view('trips.index', [
            'trips' => $trips,
            'search' => $search,
            'period' => $period,
            'tripCount' => Trip::count(),
            'templates' => config('trip_templates'),
            'totalMoneyIn' => (int) DB::selectOne(
                'select coalesce((select sum(payments.amount) from payments'
                .' join participants on participants.id = payments.participant_id'
                .' join trips on trips.id = participants.trip_id'
                .' where participants.deleted_at is null and trips.deleted_at is null),0)'
                .' - coalesce((select sum(refund_amount) from participants'
                .' join trips on trips.id = participants.trip_id'
                .' where participants.deleted_at is null and trips.deleted_at is null),0) as total'
            )->total,
            'totalOutstanding' => (int) DB::selectOne(
                'select coalesce(sum(case when coalesce(p.booking_status,\'\') <> \'refund\''
                .' and coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax > (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
                .' then coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax - (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
                .' else 0 end),0) as total from participants p join trips t on t.id = p.trip_id'
                .' where p.deleted_at is null and t.deleted_at is null'
            )->total,
        ]);
    }

    public function create(Request $request): View
    {
        $trip = new Trip;
        $templates = config('trip_templates');
        // Tanpa parameter template, Trip Baru harus kosong:
        // integer() memberi 0 dan indeks 0 adalah template pertama.
        if ($request->has('template') && isset($templates[$request->integer('template')])) {
            $template = $request->integer('template');
            $trip->fill($templates[$template]);
        }

        return view('trips.form', ['trip' => $trip]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->guarded($request, 'trip.store',
            fn () => $this->storeOnce($request));
    }

    private function storeOnce(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        if ($request->hasFile('photo')) {
            $data['photo_path'] = Trip::storePhoto($request->file('photo'));
        }
        $trip = ParticipantActions::createTrip($data);

        return redirect()->route('trips.show', $trip)
            ->with('success', 'Trip berhasil dibuat.');
    }

    public function show(Request $request, Trip $trip): View
    {
        $search = self::searchText($request);
        $status = $request->query('status');
        $status = in_array($status, ['outstanding', 'belum', 'dp', 'lunas', 'refund'], true) ? $status : '';

        // Statistik dari agregat SQL; daftar peserta dipaginasi 50/halaman.
        $stats = DB::selectOne(
            'select (select count(*) from participants where trip_id = ? and deleted_at is null) as participants_count,'
            .' ('.self::seatsTakenSql().') as seats_taken,'
            .' ('.self::moneyInSql().') as money_in,'
            .' ('.self::moneyOutstandingSql().') as money_outstanding'
            .' from trips where trips.id = ?',
            [$trip->id, $trip->id]
        );
        $trip->forceFill([
            'seats_taken' => (int) $stats->seats_taken,
            'money_in' => (int) $stats->money_in,
            'money_outstanding' => (int) $stats->money_outstanding,
        ]);
        $query = $trip->participants()
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('name', 'like', '%'.$search.'%')->orWhere('whatsapp', 'like', '%'.$search.'%');
                if (ManifestRules::whatsappValid($search)) {
                    $query->orWhere('whatsapp', ManifestRules::normalizeWhatsapp($search));
                }
            }))
            ->with('payments', 'histories.fromTrip', 'histories.toTrip', 'seatAssignments', 'notes');

        // Status sama dengan Participant::status()/balance(): invoice snapshot,
        // pembayaran bersih setelah refund, gratis = lunas, refund dipisahkan.
        $netPaid = '(coalesce((select sum(payments.amount) from payments where payments.participant_id = participants.id),0) - coalesce(participants.refund_amount,0))';
        $totalDue = '(coalesce(participants.invoice_price_per_person, ?) * participants.pax)';
        $price = (int) $trip->price_per_person;
        if ($status === 'refund') {
            $query->where('booking_status', 'refund');
        } elseif ($status !== '') {
            $query->whereRaw("coalesce(booking_status, '') <> 'refund'");
            if ($status === 'outstanding') {
                $query->whereRaw("$totalDue > $netPaid", [$price]);
            } elseif ($status === 'belum') {
                $query->whereRaw("$totalDue > 0 and $netPaid <= 0", [$price]);
            } elseif ($status === 'dp') {
                $query->whereRaw("$netPaid > 0 and $totalDue > $netPaid", [$price]);
            } else {
                $query->whereRaw("($totalDue <= 0 or $netPaid >= $totalDue)", [$price, $price]);
            }
        }

        $participants = $query->orderBy('id')->paginate(50)
            ->appends(['q' => $search, 'status' => $status]);
        $participants->each(fn ($p) => $p->setRelation('trip', $trip));

        return view('trips.show', [
            'trip' => $trip,
            'participants' => $participants,
            'search' => $search,
            'statusFilter' => $status,
            'stats' => $stats,
            'otherTrips' => Trip::where('id', '!=', $trip->id)
                ->whereDate('departure_date', '>=', now()->toDateString())
                ->select('id', 'name', 'departure_date')
                ->orderBy('departure_date')->limit(100)->get(),
        ]);
    }

    private static function searchText(Request $request): string
    {
        $value = $request->query('q');

        return is_string($value) ? mb_substr(trim($value), 0, 100) : '';
    }

    private static function seatsTakenSql(): string
    {
        return 'select coalesce(sum(pax),0) from participants'
            ." where trip_id = trips.id and deleted_at is null and coalesce(booking_status,'') <> 'refund'";
    }

    private static function moneyInSql(): string
    {
        return 'select coalesce((select sum(payments.amount) from payments'
            .' join participants on participants.id = payments.participant_id'
            .' where participants.trip_id = trips.id and participants.deleted_at is null),0)'
            .' - coalesce((select sum(refund_amount) from participants where trip_id = trips.id and deleted_at is null),0)';
    }

    private static function moneyOutstandingSql(): string
    {
        return "select coalesce(sum(case when coalesce(p.booking_status,'') <> 'refund'"
            .' and coalesce(p.invoice_price_per_person, trips.price_per_person) * p.pax > (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
            .' then coalesce(p.invoice_price_per_person, trips.price_per_person) * p.pax - (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
            .' else 0 end),0) from participants p where p.trip_id = trips.id and p.deleted_at is null';
    }

    public function edit(Trip $trip): View
    {
        return view('trips.form', ['trip' => $trip]);
    }

    public function update(Request $request, Trip $trip): RedirectResponse
    {
        return $this->guarded($request, 'trip.update.'.$trip->id,
            fn () => $this->updateOnce($request, $trip));
    }

    private function updateOnce(Request $request, Trip $trip): RedirectResponse
    {
        $data = $this->validated($request);
        if ($request->hasFile('photo')) {
            $data['photo_path'] = Trip::storePhoto($request->file('photo'));
        } elseif ($request->boolean('remove_photo')) {
            $data['photo_path'] = null;
        }
        $oldPhoto = $trip->photo_path;
        try {
            $trip = ParticipantActions::updateTrip($trip, $data);
        } catch (\Throwable $e) {
            ParticipantActions::discardTripPhotoIfUnreferenced($data['photo_path'] ?? null);
            throw $e;
        }
        if ($oldPhoto && array_key_exists('photo_path', $data) && $data['photo_path'] !== $oldPhoto) {
            // File lama baru dihapus setelah update berhasil.
            ParticipantActions::discardTripPhotoIfUnreferenced($oldPhoto);
        }

        return redirect()->route('trips.show', $trip)
            ->with('success', 'Trip berhasil diperbarui.');
    }

    public function destroy(Trip $trip): RedirectResponse
    {
        ParticipantActions::deleteTrip($trip);

        return redirect()->route('trips.index')
            ->with('success', 'Trip dihapus (masuk Sampah, bisa dipulihkan).');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'destination' => ['nullable', 'string', 'max:255'],
            'departure_date' => ['required', 'date_format:Y-m-d', ManifestRules::strictDate()],
            'price_per_person' => ['required', 'integer', 'min:0', 'max:100000000'],
            'seat_quota' => ['required', 'integer', 'min:0', 'max:1000'],
            'meeting_points' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'photo' => SecureImageUpload::rules(5120),
            'remove_photo' => ['nullable', 'boolean'],
        ]);
        unset($data['photo'], $data['remove_photo']);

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
