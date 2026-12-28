<?php

namespace App\Http\Controllers;

use App\Models\AdminNotification;
use App\Models\SosAlert;
use App\Models\TourLeaderLocation;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\User;
use App\Support\Rupiah;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Lapangan: tour leader, sharelock live, SOS, laporan biaya,
 * dan halaman Pantau untuk Pak Rizal (owner) + Teh Syifa
 * (operasional).
 *
 * Batas akses ditegakkan di server:
 * - tour leader HANYA trip yang ditugaskan ke dia (trip lain 403,
 *   tidak muncul di daftar);
 * - lokasi live hanya tampil selama tour leader berbagi;
 * - SOS masuk notifikasi operasional + owner;
 * - biaya dicatat per kategori dengan bukti foto struk.
 */
class TourLeaderController extends Controller
{
    /** Beranda tour leader: trip yang ditugaskan saja. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $trips = $user->assignedTrips()
            ->withCount('participants')
            ->orderBy('departure_date')
            ->get();

        return view('tour-leader.index', [
            'trips' => $trips,
            'locations' => TourLeaderLocation::where('user_id', $user->id)
                ->get()->keyBy('trip_id'),
        ]);
    }

    /** Detail trip tour leader: peserta, biaya, SOS, sharelock. */
    public function show(Request $request, Trip $trip): View
    {
        $this->assertAssigned($request, $trip);
        $trip->load(['participants' => fn ($q) => $q->orderBy('name')]);

        return view('tour-leader.show', [
            'trip' => $trip,
            'expenses' => $trip->expenses()->with('user')->get(),
            'byCategory' => TripExpense::totalsByCategory($trip->id),
            'total' => $trip->expensesTotal(),
            'categories' => TripExpense::CATEGORIES,
            'location' => TourLeaderLocation::where('user_id', $request->user()->id)
                ->where('trip_id', $trip->id)->first(),
        ]);
    }

    /** Sharelock live: HP tour leader mengirim posisi berkala. */
    public function updateLocation(Request $request, Trip $trip): JsonResponse
    {
        $this->assertAssigned($request, $trip);
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
        ]);

        TourLeaderLocation::updateOrCreate(
            ['user_id' => $request->user()->id, 'trip_id' => $trip->id],
            $data + ['sharing' => true, 'recorded_at' => now()]
        );

        return response()->json(['ok' => true]);
    }

    public function stopSharing(Request $request, Trip $trip): JsonResponse
    {
        $this->assertAssigned($request, $trip);
        TourLeaderLocation::where('user_id', $request->user()->id)
            ->where('trip_id', $trip->id)
            ->update(['sharing' => false]);

        return response()->json(['ok' => true]);
    }

    /** Tombol SOS bahaya. */
    public function sos(Request $request, Trip $trip): RedirectResponse|JsonResponse
    {
        $this->assertAssigned($request, $trip);
        $data = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'message' => ['nullable', 'string', 'max:255'],
        ]);

        // Tanpa koordinat dari tombol, pakai posisi sharelock terakhir.
        if (empty($data['latitude']) || empty($data['longitude'])) {
            $last = TourLeaderLocation::where('user_id', $request->user()->id)
                ->where('trip_id', $trip->id)->first();
            $data['latitude'] = $last?->latitude;
            $data['longitude'] = $last?->longitude;
        }

        $sos = SosAlert::create($data + [
            'user_id' => $request->user()->id,
            'trip_id' => $trip->id,
            'status' => 'aktif',
        ]);
        AdminNotification::sosCreated($sos);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'id' => $sos->id]);
        }

        return back()->with('success',
            'SOS terkirim. Pak Rizal dan Teh Syifa langsung dapat notifikasi.');
    }

    /** Laporan biaya: kategori + nominal + bukti foto struk. */
    public function storeExpense(Request $request, Trip $trip): RedirectResponse
    {
        $this->assertAssigned($request, $trip);
        $data = $request->validate([
            'category' => ['required', Rule::in(TripExpense::CATEGORIES)],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'expense_date' => ['required', 'date'],
            'receipt' => ['nullable', 'file', 'max:10240'],
        ]);

        $expense = new TripExpense([
            'trip_id' => $trip->id,
            'user_id' => $request->user()->id,
            'category' => $data['category'],
            'description' => $data['description'],
            'amount' => (int) $data['amount'],
            'expense_date' => $data['expense_date'],
        ]);
        if ($request->hasFile('receipt')) {
            $expense->receipt_path = TripExpense::storeReceipt($request->file('receipt'));
        }
        $expense->save();

        return back()->with('success',
            'Biaya '.$data['category'].' '.Rupiah::format((int) $data['amount']).' tercatat.');
    }

    public function destroyExpense(Request $request, TripExpense $expense): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            $expense->user_id === $user->id || $user->isOperasional(),
            403
        );
        $expense->deleteReceiptFile();
        $expense->delete();

        return back()->with('success', 'Catatan biaya dihapus.');
    }

    /**
     * Pantau Lapangan (Pak Rizal + Teh Syifa): peta sharelock
     * live semua tour leader, SOS aktif, biaya per trip per
     * kategori, penugasan tour leader, dan buat akun lapangan.
     */
    public function pantau(Request $request): View
    {
        abort_unless($request->user()->canMonitor(), 403);

        return view('tour-leader.pantau', $this->pantauData());
    }

    /** Data live untuk polling peta/SOS di halaman Pantau. */
    public function pantauDataJson(Request $request): JsonResponse
    {
        abort_unless($request->user()->canMonitor(), 403);
        $data = $this->pantauData();

        return response()->json([
            'locations' => $data['locations']->map(fn ($l) => [
                'name' => $l->user->name,
                'trip' => $l->trip?->name,
                'lat' => (float) $l->latitude,
                'lng' => (float) $l->longitude,
                'maps' => $l->mapsUrl(),
                'stale' => $l->isStale(),
                'ago' => $l->recorded_at?->diffForHumans(),
            ])->values(),
            'sos' => $data['activeSos']->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->user->name,
                'trip' => $s->trip?->name,
                'message' => $s->message,
                'maps' => $s->mapsUrl(),
                'status' => $s->status,
                'ago' => $s->created_at->diffForHumans(),
            ])->values(),
        ]);
    }

    private function pantauData(): array
    {
        $trips = Trip::with(['tourLeaders', 'expenses.user'])
            ->orderByDesc('departure_date')->limit(30)->get();

        return [
            'locations' => TourLeaderLocation::with('user', 'trip')
                ->where('sharing', true)->latest('recorded_at')->get(),
            'activeSos' => SosAlert::with('user', 'trip')
                ->where('status', '!=', 'selesai')->latest()->get(),
            'recentSos' => SosAlert::with('user', 'trip', 'acknowledgedBy')
                ->latest()->limit(10)->get(),
            'trips' => $trips,
            'byCategory' => $trips->mapWithKeys(fn ($t) => [
                $t->id => TripExpense::totalsByCategory($t->id),
            ]),
            'tourLeaders' => User::whereRaw("LOWER(TRIM(role)) = 'tour_leader'")
                ->orderBy('name')->get(),
            'allTrips' => Trip::orderByDesc('departure_date')->limit(50)->get(),
        ];
    }

    public function acknowledgeSos(Request $request, SosAlert $sos): RedirectResponse
    {
        abort_unless($request->user()->canMonitor(), 403);
        if ($sos->status === 'aktif') {
            $sos->update([
                'status' => 'ditangani',
                'acknowledged_by' => $request->user()->id,
                'acknowledged_at' => now(),
            ]);
        }

        return back()->with('success', 'SOS ditandai sedang ditangani.');
    }

    public function resolveSos(Request $request, SosAlert $sos): RedirectResponse
    {
        abort_unless($request->user()->canMonitor(), 403);
        $sos->update([
            'status' => 'selesai',
            'acknowledged_by' => $sos->acknowledged_by ?? $request->user()->id,
            'acknowledged_at' => $sos->acknowledged_at ?? now(),
            'resolved_at' => now(),
        ]);

        return back()->with('success', 'SOS selesai.');
    }

    /** Tugaskan / lepas tour leader ke trip. */
    public function assign(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canMonitor(), 403);
        $data = $request->validate([
            'trip_id' => ['required', 'exists:trips,id'],
            'user_id' => ['required', 'exists:users,id'],
        ]);
        $leader = User::findOrFail($data['user_id']);
        abort_unless($leader->isTourLeader(), 422,
            'Akun itu bukan tour leader.');
        Trip::findOrFail($data['trip_id'])->tourLeaders()
            ->syncWithoutDetaching([
                $leader->id => ['assigned_by' => $request->user()->id],
            ]);

        return back()->with('success',
            $leader->name.' ditugaskan ke trip itu.');
    }

    public function unassign(Request $request, Trip $trip, User $user): RedirectResponse
    {
        abort_unless($request->user()->canMonitor(), 403);
        $trip->tourLeaders()->detach($user->id);
        TourLeaderLocation::where('user_id', $user->id)
            ->where('trip_id', $trip->id)->update(['sharing' => false]);

        return back()->with('success', 'Penugasan dilepas.');
    }

    /**
     * Buat akun tour leader / owner. Password ditentukan pembuat
     * akun di form ini (tidak ada password bawaan), lalu
     * disampaikan langsung ke orangnya.
     */
    public function storeAccount(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canMonitor(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50',
                'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
            'role' => ['required', Rule::in([User::ROLE_TOUR_LEADER, User::ROLE_OWNER])],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['username'].'@barokah.local',
            'role' => $data['role'],
            'password' => Hash::make($data['password']),
        ]);

        return back()->with('success',
            'Akun '.$data['username'].' dibuat. Sampaikan passwordnya langsung ke orangnya.');
    }

    private function assertAssigned(Request $request, Trip $trip): void
    {
        abort_unless(
            $trip->tourLeaders()->where('users.id', $request->user()->id)->exists(),
            403,
            'Trip ini tidak ditugaskan ke kamu.'
        );
    }
}
