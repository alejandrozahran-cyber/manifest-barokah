<?php

namespace App\Http\Controllers;

use App\Models\AdminNotification;
use App\Models\AuditLog;
use App\Models\SosAlert;
use App\Models\TourLeaderLocation;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\User;
use App\Support\ManifestRules;
use App\Support\Rupiah;
use App\Support\SecureImageUpload;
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
 * - akun owner + tour leader PERMANEN (pakrizal, risman, asep,
 *   sahrul, dan TL lain), login username+password tanpa email,
 *   dibuat admin dari Pantau dengan password awal yang diinput
 *   saat itu juga dan wajib diganti pada login pertama;
 *   tidak ada pendaftaran publik / kode undangan lagi;
 * - sharelock satu tombol Nyalakan/Matikan, tanpa pilih durasi;
 *   pengaman server maksimum 3 hari sejak kiriman terakhir;
 * - SEMUA akun yang login bisa melihat peta + status sharelock
 *   semua orang di halaman Status Sharelock: pin koordinat
 *   hanya untuk yang nyala/basi, yang mati tanpa koordinat;
 *   tamu tanpa login tidak bisa;
 * - SOS masuk notifikasi tiga pemantau itu;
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
            'user' => $user,
            'trips' => $trips,
            'locations' => TourLeaderLocation::where('user_id', $user->id)
                ->get()->keyBy('trip_id'),
            'ownLocation' => TourLeaderLocation::where('user_id', $user->id)
                ->where('sharing', true)
                ->where(fn ($q) => $q->whereNull('sharing_until')
                    ->orWhere('sharing_until', '>', now()))
                ->latest('recorded_at')->first()
                ?? TourLeaderLocation::where('user_id', $user->id)
                    ->whereNull('trip_id')->first(),
            'statuses' => $this->sharelockStatuses(),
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

    /**
     * Sharelock satu tombol: Nyalakan langsung jalan, Matikan
     * berhenti. Tidak ada pilihan durasi; pengaman server
     * maksimum 3 hari sejak kiriman terakhir (kiriman berkala
     * selama halaman terbuka memperpanjang pengaman itu,
     * halaman ditutup = posisi berhenti tampil sesudahnya).
     *
     * Batas jujur browser HP: GPS hanya terkirim selama
     * halaman sharelock terbuka. Tab ditutup / layar mati
     * lama menghentikan kiriman (posisi terakhir tampil
     * "basi"); membuka lagi halaman yang sama otomatis
     * melanjutkan selama belum kedaluwarsa. Latar belakang
     * sejati butuh aplikasi native.
     */
    public function updateLocation(Request $request, Trip $trip): JsonResponse
    {
        $this->assertAssigned($request, $trip);

        return $this->handleSharelock($request, $trip->id);
    }

    /** Sharelock global TL dari beranda, tanpa membuka trip. */
    public function updateOwnLocation(Request $request): JsonResponse
    {
        return $this->handleSharelock($request, null);
    }

    public function stopOwnSharing(Request $request): JsonResponse
    {
        TourLeaderLocation::where('user_id', $request->user()->id)
            ->update(['sharing' => false, 'sharing_until' => null]);

        return response()->json(['ok' => true]);
    }

    public function stopSharing(Request $request, Trip $trip): JsonResponse
    {
        $this->assertAssigned($request, $trip);
        TourLeaderLocation::where('user_id', $request->user()->id)
            ->update(['sharing' => false, 'sharing_until' => null]);

        return response()->json(['ok' => true]);
    }

    /**
     * Inti sharelock (tour leader per trip/global, pemantau
     * tanpa trip). start=true menyalakan; kiriman berikutnya
     * memperpanjang pengaman 3 hari. Satu orang satu sesi
     * aktif: menyalakan di satu tempat mematikan baris lain.
     * duration_hours dari klien lama diterima tapi diabaikan.
     */
    private function handleSharelock(Request $request, ?int $tripId): JsonResponse
    {
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            'start' => ['nullable', 'boolean'],
            'duration_hours' => ['nullable', 'integer'],
        ]);

        $location = TourLeaderLocation::where('user_id', $request->user()->id)
            ->when($tripId === null,
                fn ($q) => $q->whereNull('trip_id'),
                fn ($q) => $q->where('trip_id', $tripId))
            ->first() ?? new TourLeaderLocation([
                'user_id' => $request->user()->id, 'trip_id' => $tripId,
            ]);

        if (! $request->boolean('start') && ! $location->isSharingActive()) {
            return response()->json(['ok' => false, 'expired' => true,
                'message' => 'Sharelock belum aktif atau sudah kedaluwarsa. '
                    .'Tekan Nyalakan Sharelock lagi.'], 422);
        }

        // Satu sesi aktif per orang.
        TourLeaderLocation::where('user_id', $request->user()->id)
            ->when($location->exists, fn ($q) => $q->whereKeyNot($location->id))
            ->update(['sharing' => false, 'sharing_until' => null]);

        $location->fill([
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'accuracy' => $data['accuracy'] ?? null,
            'sharing' => true,
            'sharing_until' => now()->addHours(TourLeaderLocation::MAX_HOURS),
            'recorded_at' => now(),
        ])->save();

        return response()->json([
            'ok' => true,
            'sharing' => true,
            'sharing_until' => $location->sharing_until?->toIso8601String(),
            'sharing_until_label' => $location->sharingUntilLabel(),
        ]);
    }

    /**
     * Peta + status sharelock semua orang untuk semua akun yang
     * login: pin siapa yang nyala/basi, siapa yang mati,
     * terakhir update, SOS aktif. Koordinat hanya yang
     * nyala/basi; yang mati tanpa koordinat.
     */
    public function sharelockStatus(Request $request): View
    {
        abort_unless($request->user()->hasValidRole(), 403);

        return view('tour-leader.sharelock-status', [
            'me' => $request->user(),
            'statuses' => $this->sharelockStatuses(),
        ]);
    }

    public function sharelockStatusJson(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasValidRole(), 403);

        return response()->json([
            'statuses' => $this->sharelockStatuses()->map(fn ($row) => [
                'user_id' => $row['user']->id,
                'name' => $row['user']->name,
                'username' => $row['user']->username,
                'role' => $row['user']->roleLabel(),
                'state' => $row['state'],
                'lat' => $row['lat'],
                'lng' => $row['lng'],
                'trip' => $row['trip'],
                'ago' => $row['recorded_at']?->diffForHumans(),
                'sos' => $row['sos'],
            ])->values(),
        ]);
    }

    /**
     * Satu baris per akun lapangan/kantor (tour leader, owner,
     * operasional, marketing): state nyala (hijau, kiriman
     * segar), basi (berbagi tapi >10 menit tanpa kabar), atau
     * mati. SOS aktif menandai barisnya.
     */
    private function sharelockStatuses(): \Illuminate\Support\Collection
    {
        $people = User::whereRaw(
                "LOWER(TRIM(role)) IN ('tour_leader', 'owner', 'operasional', 'marketing')")
            ->orderByRaw("CASE role WHEN 'tour_leader' THEN 0 WHEN 'owner' THEN 1 "
                ."WHEN 'operasional' THEN 2 ELSE 3 END")
            ->orderBy('name')->get();
        $locations = TourLeaderLocation::with('trip')
            ->whereIn('user_id', $people->pluck('id'))
            ->where('sharing', true)
            ->where(fn ($q) => $q->whereNull('sharing_until')
                ->orWhere('sharing_until', '>', now()))
            ->latest('recorded_at')->get()
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows->first());
        $sosUserIds = SosAlert::where('status', '!=', 'selesai')
            ->pluck('user_id')->unique();

        return $people->map(function (User $person) use ($locations, $sosUserIds) {
            $loc = $locations->get($person->id);

            return [
                'user' => $person,
                'state' => ! $loc ? 'mati' : ($loc->isStale() ? 'basi' : 'nyala'),
                // Koordinat hanya saat sharelock nyala/basi;
                // yang mati tidak membocorkan posisi terakhir.
                'lat' => $loc ? (float) $loc->latitude : null,
                'lng' => $loc ? (float) $loc->longitude : null,
                'trip' => $loc?->trip?->name,
                'recorded_at' => $loc?->recorded_at,
                'sos' => $sosUserIds->contains($person->id),
            ];
        });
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
            'SOS terkirim. Pak Rizal, Teh Syifa, dan Zahran langsung dapat notifikasi.');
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

    /** Profil tour leader sendiri: foto, nama, WA, pengalaman. Tanpa email. */
    public function profile(Request $request): View
    {
        return view('tour-leader.profile', ['user' => $request->user()]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $this->applyProfile($request, $request->user());

        return back()->with('success', 'Profil kamu tersimpan.');
    }

    /** Pak Rizal / Teh Syifa mengubah profil tour leader dari Pantau. */
    public function updateLeaderProfile(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->canManageField(), 403);
        abort_unless($user->isTourLeader(), 422, 'Akun itu bukan tour leader.');
        $this->applyProfile($request, $user);

        return back()->with('success', 'Profil '.$user->name.' tersimpan.');
    }

    /**
     * Validasi + simpan profil (nama, WA, pengalaman, foto).
     * Tanpa email sama sekali; password tidak disentuh di sini.
     */
    private function applyProfile(Request $request, User $user): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'whatsapp' => ['nullable', 'string', 'max:20',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (filled($value) && ! ManifestRules::whatsappValid((string) $value)) {
                        $fail('Nomor WhatsApp tidak valid. Gunakan format 08xxxxxxxxxx (9-15 digit).');
                    }
                }],
            'experience' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'file', 'max:10240'],
        ]);

        $user->name = $data['name'];
        $user->whatsapp = filled($data['whatsapp'] ?? null)
            ? ManifestRules::normalizeWhatsapp($data['whatsapp']) : null;
        $user->experience = filled($data['experience'] ?? null)
            ? trim($data['experience']) : null;
        if ($request->hasFile('photo')) {
            $old = $user->photo_path;
            $user->photo_path = 'images/foto-tour-leader/'.SecureImageUpload::store(
                $request->file('photo'), public_path('images/foto-tour-leader'), 'photo');
            if ($old && str_starts_with($old, 'images/foto-tour-leader/')
                && ! str_contains($old, '..') && is_file(public_path($old))) {
                @unlink(public_path($old));
            }
        }
        $user->save();
    }

    /**
     * Pantau Lapangan (Pak Rizal + Teh Syifa): peta sharelock
     * live semua tour leader, SOS aktif, biaya per trip per
     * kategori, penugasan tour leader, dan buat akun lapangan.
     */
    public function pantau(Request $request): View
    {
        abort_unless($request->user()->canMonitor(), 403);

        return view('tour-leader.pantau',
            $this->pantauData() + ['me' => $request->user()]);
    }

    /**
     * Sharelock pemantau sendiri (Pak Rizal / Teh Syifa /
     * Zahran, tanpa trip), satu tombol tanpa pilih durasi.
     */
    public function updateMonitorLocation(Request $request): JsonResponse
    {
        abort_unless($request->user()->canMonitor(), 403);

        return $this->handleSharelock($request, null);
    }

    public function stopMonitorSharing(Request $request): JsonResponse
    {
        abort_unless($request->user()->canMonitor(), 403);
        TourLeaderLocation::where('user_id', $request->user()->id)
            ->update(['sharing' => false, 'sharing_until' => null]);

        return response()->json(['ok' => true]);
    }

    /** Data live untuk polling peta/SOS di halaman Pantau. */
    public function pantauDataJson(Request $request): JsonResponse
    {
        abort_unless($request->user()->canMonitor(), 403);
        $data = $this->pantauData();

        return response()->json([
            'locations' => $data['locations']->map(fn ($l) => [
                'user_id' => $l->user_id,
                'name' => $l->user->name,
                'role' => $l->user->roleLabel(),
                // Pemantau = owner (Pak Rizal) + operasional
                // (Teh Syifa) + marketing (Zahran); ketiganya
                // melihat lokasi TL yang sama.
                'is_monitor' => $l->user->canMonitor(),
                'is_tour_leader' => $l->user->isTourLeader(),
                'photo' => $l->user->profilePhotoUrl(),
                'trip' => $l->trip?->name,
                'lat' => (float) $l->latitude,
                'lng' => (float) $l->longitude,
                'maps' => $l->mapsUrl(),
                'stale' => $l->isStale(),
                'ago' => $l->recorded_at?->diffForHumans(),
                'sharing_until' => $l->sharing_until?->toIso8601String(),
                'sharing_until_label' => $l->sharingUntilLabel(),
            ])->values(),
            'statuses' => $data['statuses']->map(fn ($row) => [
                'user_id' => $row['user']->id,
                'name' => $row['user']->name,
                'username' => $row['user']->username,
                'role' => $row['user']->roleLabel(),
                'state' => $row['state'],
                'trip' => $row['trip'],
                'ago' => $row['recorded_at']?->diffForHumans(),
                'sos' => $row['sos'],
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

        // Hanya sesi sharelock yang belum kedaluwarsa yang
        // tampil; lewat sharing_until posisi disembunyikan
        // server walau HP tour leader masih mengirim.
        $locations = TourLeaderLocation::with('user', 'trip')
            ->where('sharing', true)
            ->where(fn ($q) => $q->whereNull('sharing_until')
                ->orWhere('sharing_until', '>', now()))
            ->latest('recorded_at')->get();

        return [
            'locations' => $locations,
            // Posisi Pak Rizal / Teh Syifa (sharelock tanpa trip)
            // dan posisi tour leader, untuk peta bersama di Pantau.
            'monitorLocations' => $locations->filter(
                fn ($l) => $l->user->canMonitor())->values(),
            'leaderLocations' => $locations->filter(
                fn ($l) => $l->user->isTourLeader())->values(),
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
            'statuses' => $this->sharelockStatuses(),
            // Akun permanen pakrizal/risman/asep/sahrul: sudah
            // ada atau belum, untuk form buat akun di Pantau.
            'permanentAccounts' => collect(User::PERMANENT_ACCOUNTS)
                ->map(fn ($spec, $username) => [
                    'username' => $username,
                    'name' => $spec['name'],
                    'role' => $spec['role'],
                    'user' => User::whereRaw('LOWER(TRIM(username)) = ?', [$username])->first(),
                ])->values(),
        ];
    }

    public function acknowledgeSos(Request $request, SosAlert $sos): RedirectResponse
    {
        abort_unless($request->user()->canManageField(), 403);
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
        abort_unless($request->user()->canManageField(), 403);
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
        abort_unless($request->user()->canManageField(), 403);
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
        abort_unless($request->user()->canManageField(), 403);
        $trip->tourLeaders()->detach($user->id);
        TourLeaderLocation::where('user_id', $user->id)
            ->where('trip_id', $trip->id)->update(['sharing' => false]);

        return back()->with('success', 'Penugasan dilepas.');
    }

    /**
     * Buat akun PERMANEN owner / tour leader dari Pantau:
     * username + password awal diinput admin saat itu juga,
     * tanpa email, wajib diganti pemiliknya pada login
     * pertama. Username pakrizal/risman/asep/sahrul nama +
     * role-nya terkunci sesuai spesifikasi; TL lain bebas
     * nama/username dengan role tour_leader (owner hanya
     * pakrizal). Akun yang sudah ada tidak ditimpa.
     */
    public function storeAccount(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canManageField(), 403);
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50',
                'regex:/^[A-Za-z0-9._-]+$/'],
            'role' => ['nullable', Rule::in([
                User::ROLE_OWNER, User::ROLE_TOUR_LEADER])],
            'password' => ['required', 'string', 'min:8', 'confirmed',
                'different:username'],
        ], [
            'password.different' => 'Password awal tidak boleh sama dengan username.',
        ]);

        $username = strtolower(trim($data['username']));
        $spec = User::permanentAccount($username);
        if ($spec) {
            // Nama + role terkunci, apa pun kiriman form-nya.
            $name = $spec['name'];
            $role = $spec['role'];
        } else {
            $role = $data['role'] ?? User::ROLE_TOUR_LEADER;
            abort_unless($role === User::ROLE_TOUR_LEADER, 422,
                'Akun Owner hanya pakrizal. Tour leader lain pakai role Tour Leader.');
            $name = trim((string) ($data['name'] ?? ''));
            if ($name === '') {
                return back()->withErrors(['name' => 'Nama wajib diisi.'])
                    ->onlyInput('name', 'username', 'role');
            }
        }

        if (User::whereRaw('LOWER(TRIM(username)) = ?', [$username])->exists()) {
            return back()->withErrors([
                'username' => 'Akun '.$username.' sudah ada, tidak ditimpa. '
                    .'Pakai Reset Password Awal bila passwordnya lupa.',
            ])->onlyInput('name', 'username', 'role');
        }

        $user = User::create([
            'name' => $name,
            'username' => $username,
            // Tanpa email: alamat internal unik turunan username,
            // tidak ditampilkan dan tidak dikirimi apa pun.
            'email' => $username.'@barokah.local',
            'role' => $role,
            'password' => Hash::make($data['password']),
            'must_change_password' => true,
        ]);
        AuditLog::record('account.permanent_created',
            'Akun permanen '.$username.' ('.$user->roleLabel()
            .') dibuat dari Pantau; wajib ganti password pada login pertama.',
            $user, $request->user());

        return back()->with('success',
            'Akun permanen '.$username.' ('.$name.') dibuat. Sampaikan password '
            .'awalnya langsung ke orangnya; dia wajib menggantinya pada login pertama.');
    }

    /**
     * Reset password awal akun permanen owner/tour leader oleh
     * admin (pengganti lupa sandi email): password baru diinput
     * admin, wajib diganti pada login berikutnya, semua sesi +
     * token API akun itu dicabut.
     */
    public function resetAccountPassword(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->canManageField(), 403);
        abort_unless($user->isOwner() || $user->isTourLeader(), 422,
            'Reset dari Pantau hanya untuk akun Owner/Tour Leader.');
        abort_unless($user->id !== $request->user()->id, 422,
            'Password akun sendiri diganti lewat menu Ganti Password.');
        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        if (strtolower($data['password']) === strtolower((string) $user->username)) {
            return back()->withErrors([
                'password' => 'Password awal tidak boleh sama dengan username.',
            ]);
        }

        $user->update([
            'password' => Hash::make($data['password']),
            'must_change_password' => true,
        ]);
        $user->apiTokens()->delete();
        $user->revokeOtherWebSessions();
        AuditLog::record('account.password_reset_by_admin',
            'Password awal akun '.$user->username
            .' direset admin dari Pantau; sesi dan token dicabut.',
            $user, $request->user());

        return back()->with('success',
            'Password awal '.$user->username.' direset. Sampaikan langsung ke '
            .'orangnya; dia wajib menggantinya pada login berikutnya.');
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
