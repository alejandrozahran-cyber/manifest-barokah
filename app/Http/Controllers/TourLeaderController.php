<?php

namespace App\Http\Controllers;

use App\Models\AdminNotification;
use App\Models\AuditLog;
use App\Models\TourLeaderInvite;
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
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
 * - lokasi live hanya tampil selama sesi sharelock berlaku
 *   (pilihan durasi 1 jam s.d. 3 hari, kedaluwarsa di server);
 * - Pantau dibuka Pak Rizal (owner), Teh Syifa (operasional),
 *   Zahran (marketing); mengelola lapangan hanya owner +
 *   operasional, marketing memantau saja;
 * - SOS masuk notifikasi tiga pemantau itu;
 * - tiap tour leader membuat akunnya sendiri pakai kode
 *   undangan sekali pakai (tanpa email); admin tidak
 *   meng-generate akun tour leader dari akun lain;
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
     * Sharelock live berdurasi: tour leader memilih durasi
     * 1 jam s.d. 3 hari saat mengaktifkan; server menyimpan
     * sharing_until dan posisi berhenti tampil di Pantau
     * begitu kedaluwarsa, walau HP-nya masih mengirim.
     *
     * Batas jujur browser HP: GPS hanya terkirim selama
     * halaman sharelock terbuka. Tab ditutup / layar mati
     * lama menghentikan kiriman (posisi terakhir tampil
     * "basi" sampai durasi habis); membuka lagi halaman yang
     * sama otomatis melanjutkan selama belum kedaluwarsa.
     * Latar belakang sejati butuh aplikasi native.
     */
    public function updateLocation(Request $request, Trip $trip): JsonResponse
    {
        $this->assertAssigned($request, $trip);

        return $this->handleSharelock($request, $trip->id);
    }

    public function stopSharing(Request $request, Trip $trip): JsonResponse
    {
        $this->assertAssigned($request, $trip);
        TourLeaderLocation::where('user_id', $request->user()->id)
            ->where('trip_id', $trip->id)
            ->update(['sharing' => false, 'sharing_until' => null]);

        return response()->json(['ok' => true]);
    }

    /**
     * Inti sharelock (tour leader per trip / pemantau tanpa
     * trip). Kiriman pertama wajib start + duration_hours;
     * kiriman berikutnya tidak memperpanjang durasi. Sesi
     * kedaluwarsa/berhenti menolak kiriman (422) supaya HP
     * berhenti dan tour leader memilih durasi baru.
     */
    private function handleSharelock(Request $request, ?int $tripId): JsonResponse
    {
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            'start' => ['nullable', 'boolean'],
            'duration_hours' => ['nullable', 'integer',
                Rule::in(TourLeaderLocation::DURATION_OPTIONS)],
        ]);

        $location = TourLeaderLocation::where('user_id', $request->user()->id)
            ->when($tripId === null,
                fn ($q) => $q->whereNull('trip_id'),
                fn ($q) => $q->where('trip_id', $tripId))
            ->first() ?? new TourLeaderLocation([
                'user_id' => $request->user()->id, 'trip_id' => $tripId,
            ]);

        if ($request->boolean('start')) {
            if (empty($data['duration_hours'])) {
                return response()->json(['ok' => false,
                    'message' => 'Pilih durasi sharelock dulu (1 jam sampai 3 hari).'], 422);
            }
            $location->sharing_until = now()->addHours((int) $data['duration_hours']);
        } elseif ($location->exists && $location->sharing && $location->sharing_until === null) {
            // Sesi lama sebelum ada durasi: beri batas 3 hari
            // sejak kiriman pertama setelah fitur ini live.
            $location->sharing_until = now()->addHours(72);
        } elseif (! $location->isSharingActive()) {
            return response()->json(['ok' => false, 'expired' => true,
                'message' => 'Sharelock belum aktif atau sudah kedaluwarsa. '
                    .'Pilih durasi lalu aktifkan lagi.'], 422);
        }

        $location->fill([
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'accuracy' => $data['accuracy'] ?? null,
            'sharing' => true,
            'recorded_at' => now(),
        ])->save();

        return response()->json([
            'ok' => true,
            'sharing_until' => $location->sharing_until?->toIso8601String(),
            'sharing_until_label' => $location->sharingUntilLabel(),
        ]);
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

    /** Profil tour leader sendiri: foto, nama, WA, email, pengalaman. */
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
     * Validasi + simpan profil (nama, WA, email, pengalaman,
     * foto). Email kosong tidak menghapus email lama (kolom
     * email wajib unik); password tidak pernah disentuh di sini.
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
            'email' => ['nullable', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user->id)],
            'experience' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'file', 'max:10240'],
        ]);

        $user->name = $data['name'];
        $user->whatsapp = filled($data['whatsapp'] ?? null)
            ? ManifestRules::normalizeWhatsapp($data['whatsapp']) : null;
        if (filled($data['email'] ?? null)) {
            $user->email = strtolower(trim($data['email']));
        }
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
     * Zahran, tanpa trip), durasi sama: 1 jam s.d. 3 hari.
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
            ->whereNull('trip_id')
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
            'invites' => TourLeaderInvite::ready()
                ? TourLeaderInvite::with('creator', 'usedBy')
                    ->latest()->limit(10)->get()
                : collect(),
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
     * Buat akun OWNER (Pak Rizal) saja. Akun tour leader TIDAK
     * dibuatkan admin: tiap tour leader membuat akunnya
     * sendiri pakai kode undangan sekali pakai (createInvite
     * + register), username + password pilihannya sendiri,
     * tanpa email.
     */
    public function storeAccount(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canManageField(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50',
                'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
            'role' => ['required', Rule::in([User::ROLE_OWNER])],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => filled($data['email'] ?? null)
                ? strtolower(trim($data['email']))
                : $data['username'].'@barokah.local',
            'role' => $data['role'],
            'password' => Hash::make($data['password']),
        ]);

        return back()->with('success',
            'Akun Owner '.$data['username'].' dibuat. Sampaikan passwordnya langsung ke Pak Rizal.');
    }

    /**
     * Kode undangan tour leader sekali pakai (berlaku 7 hari).
     * Kode asli hanya tampil sekali di pesan sukses ini untuk
     * disampaikan langsung ke tour leader yang bersangkutan;
     * satu kode = satu orang = satu akun sendiri.
     */
    public function createInvite(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canManageField(), 403);
        abort_unless(TourLeaderInvite::ready(), 503,
            'Fitur undangan belum siap, jalankan migrasi dulu.');
        [, $code] = TourLeaderInvite::issue($request->user()->id);

        return back()->with('success',
            'Kode undangan tour leader: '.$code
            .' (sekali pakai, berlaku 7 hari). Sampaikan langsung ke tour leader-nya; '
            .'dia daftar sendiri di halaman Daftar Tour Leader, tanpa email.');
    }

    /** Cabut kode undangan yang belum dipakai. */
    public function revokeInvite(Request $request, TourLeaderInvite $invite): RedirectResponse
    {
        abort_unless($request->user()->canManageField(), 403);
        if ($invite->used_at === null) {
            $invite->delete();
        }

        return back()->with('success', 'Kode undangan dicabut.');
    }

    /** Halaman daftar tour leader (pakai kode undangan). */
    public function showRegister(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route(Auth::user()->homeRouteName());
        }

        return view('tour-leader.register');
    }

    /**
     * Tour leader membuat akunnya SENDIRI: kode undangan
     * sekali pakai + nama + username + password pilihannya,
     * tanpa email. Role selalu tour_leader; trip tetap harus
     * ditugaskan admin dari Pantau sebelum bisa melihat apa pun.
     */
    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50',
                'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
            'whatsapp' => ['nullable', 'string', 'max:20',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (filled($value) && ! ManifestRules::whatsappValid((string) $value)) {
                        $fail('Nomor WhatsApp tidak valid. Gunakan format 08xxxxxxxxxx (9-15 digit).');
                    }
                }],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = DB::transaction(function () use ($data) {
            $invite = TourLeaderInvite::where('code_hash',
                    TourLeaderInvite::hashCode($data['code']))
                ->lockForUpdate()->first();
            if (! $invite || ! $invite->isUsable()) {
                return null;
            }
            $user = User::create([
                'name' => trim($data['name']),
                'username' => $data['username'],
                // Tanpa email: email internal turunan username,
                // tidak ditampilkan dan tidak dikirimi reset.
                'email' => $data['username'].'@barokah.local',
                'whatsapp' => filled($data['whatsapp'] ?? null)
                    ? ManifestRules::normalizeWhatsapp($data['whatsapp']) : null,
                'role' => User::ROLE_TOUR_LEADER,
                'password' => Hash::make($data['password']),
            ]);
            $invite->update(['used_at' => now(), 'used_by' => $user->id]);

            return $user;
        });

        if (! $user) {
            return back()->withErrors([
                'code' => 'Kode undangan tidak valid, sudah dipakai, atau kedaluwarsa. '
                    .'Minta kode baru ke kantor.',
            ])->onlyInput('name', 'username', 'whatsapp');
        }

        Auth::login($user);
        $request->session()->regenerate();
        AuditLog::record('tour_leader.registered',
            'Tour leader '.$user->name.' membuat akunnya sendiri pakai kode undangan.',
            $user, $user);

        return redirect()->route('tour-leader.index')->with('success',
            'Akun tour leader kamu jadi. Trip yang ditugaskan kantor akan muncul di sini.');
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
