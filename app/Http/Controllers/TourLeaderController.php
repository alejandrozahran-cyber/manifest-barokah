<?php

namespace App\Http\Controllers;

use App\Models\AdminNotification;
use App\Models\AuditLog;
use App\Models\IdempotencyKey;
use App\Models\SosAlert;
use App\Models\TourLeaderLocation;
use App\Models\TourLeaderReport;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\User;
use App\Services\FcmService;
use App\Support\Idempotency;
use App\Support\ManifestRules;
use App\Support\Rupiah;
use App\Support\SecureImageUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Lapangan: tour leader, sharelock live ala WhatsApp live
 * location, SOS, laporan mandiri, dan halaman Pantau untuk
 * Owner (OwnerBarokah) + Teh Syifa (Admin; role internal
 * operasional) + Zahran (Digital Marketing, memantau).
 *
 * Batas akses ditegakkan di server:
 * - laporan/sharelock/SOS tour leader TIDAK lagi menunggu
 *   penugasan admin (laporan mandiri di
 *   TourLeaderReportController; trip penugasan lama tetap
 *   bisa dibuka untuk peserta/data lama);
 * - akun permanen persis OwnerBarokah (owner), Risman,
 *   Asep, Sahrul (tour leader), login username
 *   case-insensitive + password tanpa email, dibuat admin
 *   dari Pantau dan wajib ganti password pada login
 *   pertama; akun lama pakrizal/huruf kecil adalah akun
 *   yang sama, tidak dibuat dobel;
 * - sharelock ala WhatsApp: Bagikan Lokasi Langsung ->
 *   pilih durasi 15 menit / 1 jam / 8 jam / Sampai saya
 *   matikan (maksimal 3 hari), expiry server per sesi,
 *   bisa perpanjang/ubah durasi tanpa mati dulu, berhenti
 *   otomatis saat durasi habis; SOS terpisah dan
 *   mengabaikan durasi;
 * - SEMUA akun yang login bisa melihat peta 2D + status
 *   sharelock semua orang: pin koordinat hanya untuk yang
 *   nyala/basi, yang mati tanpa koordinat; tamu tidak bisa;
 * - SOS + mulai-berbagi masuk notifikasi pemantau
 *   (sharelock_started sekali per sesi mulai).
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
            'mySosActive' => $this->hasActiveSos($user->id),
            'myReports' => $user->tourLeaderReports()
                ->withSum('expenses as total', 'amount')
                ->withCount('expenses')
                ->orderByDesc('report_date')->orderByDesc('id')
                ->limit(10)->get(),
            'reportOptions' => $this->reportOptions($user),
        ]);
    }

    /** Pilihan laporan hari ini/terbaru untuk sesi sharelock. */
    private function reportOptions(User $user)
    {
        return $user->tourLeaderReports()
            ->orderByDesc('report_date')->orderByDesc('id')
            ->limit(10)->get();
    }

    /** Detail trip penugasan lama: peserta, biaya lama, SOS, sharelock. */
    public function show(Request $request, Trip $trip): View
    {
        $this->assertAssigned($request, $trip);
        $trip->load(['participants' => fn ($q) => $q->orderBy('name')]);

        return view('tour-leader.show', [
            'trip' => $trip,
            'expenses' => $trip->expenses()->whereNull('report_id')->with('user')->get(),
            'byCategory' => TripExpense::totalsByCategory($trip->id),
            'total' => (int) $trip->expenses()->whereNull('report_id')->sum('amount'),
            'location' => TourLeaderLocation::where('user_id', $request->user()->id)
                ->where('trip_id', $trip->id)->first(),
            'mySosActive' => $this->hasActiveSos($request->user()->id),
            'reportOptions' => $this->reportOptions($request->user()),
        ]);
    }

    /**
     * Sharelock ala WhatsApp live location: tekan Bagikan
     * Lokasi Langsung, pilih durasi 15 menit / 1 jam /
     * 8 jam / Sampai saya matikan (maksimal 3 hari), lalu
     * Bagikan. Expiry sesi disimpan server (sharing_until);
     * ping berkala TIDAK memperpanjang expiry diam-diam,
     * ping sesudah expiry ditolak dan status jadi mati.
     * Perpanjang/ubah durasi tanpa mati dulu lewat
     * start=true + duration_minutes saat sesi aktif, atau
     * endpoint extend. SOS aktif mengabaikan durasi: ping
     * pengirim SOS tetap diterima dan expiry digeser
     * selama SOS belum selesai.
     *
     * Batas jujur browser HP: GPS hanya terkirim selama
     * halaman sharelock terbuka. Latar belakang sejati
     * butuh aplikasi native (Flutter).
     */
    public function updateLocation(Request $request, Trip $trip): JsonResponse
    {
        // Trip penugasan lama tetap boleh, tapi bukan syarat:
        // sharelock global tanpa trip selalu tersedia.
        return $this->handleSharelock($request, $trip->id);
    }

    /** Sharelock global dari beranda, tanpa membuka trip. */
    public function updateOwnLocation(Request $request): JsonResponse
    {
        return $this->handleSharelock($request, null);
    }

    public function stopOwnSharing(Request $request): JsonResponse
    {
        $data = $request->validate(['session_id' => ['nullable', 'uuid']]);
        $stopped = TourLeaderLocation::stopForUser($request->user()->id, $data['session_id'] ?? null);

        return response()->json($stopped
            ? ['ok' => true, 'sharing' => false]
            : ['ok' => false, 'message' => 'Sesi sudah diganti oleh perangkat lain. Muat status terbaru.'],
            $stopped ? 200 : 409);
    }

    public function stopSharing(Request $request, Trip $trip): JsonResponse
    {
        return $this->stopOwnSharing($request);
    }

    /**
     * Perpanjang/ubah durasi sesi aktif tanpa mati dulu.
     * duration_minutes salah satu pilihan WhatsApp;
     * extend_mode=set (sisa waktu jadi durasi pilihan dari
     * sekarang, bawaan) atau add (tambah ke sisa waktu,
     * tetap dibatasi maksimal 3 hari dari sekarang).
     */
    public function extendOwnSharing(Request $request): JsonResponse
    {
        return $this->handleExtend($request);
    }

    public function extendMonitorSharing(Request $request): JsonResponse
    {
        abort_unless($request->user()->canMonitor(), 403);

        return $this->handleExtend($request);
    }

    public function apiSharelockExtend(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasValidRole(), 403);

        return $this->handleExtend($request);
    }

    private function handleExtend(Request $request): JsonResponse
    {
        $data = $request->validate([
            'duration_minutes' => ['required', 'integer',
                Rule::in(TourLeaderLocation::DURATION_OPTIONS)],
            'extend_mode' => ['nullable', Rule::in(['set', 'add'])],
            'session_id' => ['nullable', 'uuid'],
        ]);

        return DB::transaction(function () use ($request, $data) {
            TourLeaderLocation::lockUser($request->user()->id);
            $location = TourLeaderLocation::where('user_id', $request->user()->id)
                ->where('sharing', true)
                ->where(fn ($q) => $q->whereNull('sharing_until')
                    ->orWhere('sharing_until', '>', now()))
                ->latest('recorded_at')->first();
            if (! $location || (isset($data['session_id']) && $location->session_id !== $data['session_id'])) {
                return response()->json(['ok' => false, 'expired' => true,
                    'message' => 'Sharelock belum aktif atau sudah berhenti. '
                        .'Bagikan lokasi langsung lagi untuk memulai sesi baru.'], 422);
            }
            $minutes = (int) $data['duration_minutes'];
            $base = ($data['extend_mode'] ?? 'set') === 'add'
                && $location->sharing_until?->isFuture()
                ? $location->sharing_until : now();
            $until = $base->copy()->addMinutes($minutes);
            $maxUntil = now()->addMinutes(TourLeaderLocation::MAX_MINUTES);
            if ($until->gt($maxUntil)) {
                $until = $maxUntil;
            }
            $location->update([
                'sharing_until' => $until,
                'sharing_duration_minutes' => $minutes,
            ]);

            return response()->json($this->sharelockSessionPayload($location->fresh()));
        }, 3);
    }

    /** Payload sesi sharelock sendiri untuk web + API. */
    private function sharelockSessionPayload(TourLeaderLocation $location, bool $positionAccepted = true): array
    {
        return [
            'ok' => true,
            'sharing' => $location->isSharingActive(),
            'session_id' => $location->session_id,
            'position_accepted' => $positionAccepted,
            'accuracy' => $location->accuracy,
            'inaccurate' => $location->isInaccurate(),
            'client_mode' => $location->client_mode,
            'sos_active' => $this->hasActiveSos($location->user_id),
            'sharing_started_at' => $location->sharing_started_at?->toIso8601String(),
            'duration_minutes' => $location->sharing_duration_minutes,
            'expires_at' => $location->sharing_until?->toIso8601String(),
            'sharing_until' => $location->sharing_until?->toIso8601String(),
            'sharing_until_label' => $location->sharingUntilLabel(),
            'remaining_seconds' => $location->remainingSeconds(),
            'remaining_label' => $location->remainingLabel(),
            'report_id' => $location->report_id,
        ] + $location->locationMetadata();
    }

    /**
     * Inti sharelock (per trip lama/global/pemantau).
     * start=true memulai sesi baru (notifikasi
     * sharelock_started sekali) atau mengubah durasi sesi
     * aktif; ping tanpa start hanya memperbarui posisi.
     * Satu orang satu sesi aktif.
     */
    private function handleSharelock(Request $request, ?int $tripId): JsonResponse
    {
        // Kompatibilitas APK lama: Flutter sebelumnya mengirim ISO-8601
        // UTC dengan 3 atau 6 digit pecahan detik, bukan epoch milidetik.
        // Normalisasi format persis itu; input lain tetap divalidasi integer.
        $timestamp = $request->input('client_timestamp');
        if (is_string($timestamp) && preg_match(
            '/\\A(\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2})\\.(\\d{3}(?:\\d{3})?)Z\\z/',
            $timestamp, $match
        ) === 1) {
            $parsed = \DateTimeImmutable::createFromFormat(
                '!Y-m-d\\TH:i:s.u\\Z',
                $match[1].'.'.str_pad($match[2], 6, '0').'Z',
                new \DateTimeZone('UTC')
            );
            // DateTime bisa menormalkan tanggal tidak sah (mis. 30 Feb).
            // Tolak warning/error agar tidak mengubah input yang tidak valid.
            if ($parsed !== false && \DateTimeImmutable::getLastErrors() === false) {
                $request->merge([
                    'client_timestamp' => $parsed->getTimestamp() * 1000
                        + (int) $parsed->format('v'),
                ]);
            }
        }

        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'between:0,10000'],
            'heading' => ['nullable', 'numeric', 'between:0,360'],
            'speed' => ['nullable', 'numeric', 'between:0,200'],
            'client_timestamp' => ['nullable', 'integer',
                'between:0,4102444800000'],
            'client_mode' => ['nullable', Rule::in(['live', 'hemat'])],
            'start' => ['nullable', 'boolean'],
            'session_id' => ['nullable', 'uuid'],
            // Durasi ala WhatsApp: 15/60/480 menit, atau
            // 4320 = Sampai saya matikan (maksimal 3 hari).
            'duration_minutes' => ['nullable', 'integer',
                Rule::in(TourLeaderLocation::DURATION_OPTIONS)],
            'extend_mode' => ['nullable', Rule::in(['set', 'add'])],
            // Kaitkan sesi ke laporan trip hari itu (opsional,
            // harus laporan sendiri).
            'report_id' => ['nullable', 'integer', 'exists:tour_leader_reports,id'],
            // Klien sangat lama: diterima, dipetakan terbatas.
            'duration_hours' => ['nullable', 'integer'],
        ]);
        if (! empty($data['report_id'])) {
            $report = TourLeaderReport::find($data['report_id']);
            abort_unless($report && $report->user_id === $request->user()->id,
                403, 'Laporan itu bukan laporanmu.');
        }
        $userId = $request->user()->id;
        [$response, $notice] = DB::transaction(function () use ($request, $data, $tripId, $userId) {
            TourLeaderLocation::lockUser($userId);
            $now = now();
            $clientMs = $data['client_timestamp'] ?? null;
            $clientMs = $clientMs !== null ? (int) $clientMs : null;
            $clientAt = $clientMs !== null ? Carbon::createFromTimestampMs($clientMs, config('app.timezone')) : null;
            $fresh = $clientAt === null || ($clientAt->gte($now->copy()->subSeconds(TourLeaderLocation::MAX_FIX_AGE_SECONDS))
                && $clientAt->lte($now->copy()->addSeconds(TourLeaderLocation::MAX_FUTURE_SKEW_SECONDS)));
            // Clamp small clock skew. It cannot make a location live for longer.
            $clientRecordedAt = $clientAt?->gt($now) ? $now : $clientAt;
            $location = TourLeaderLocation::where('user_id', $userId)
                ->when($tripId === null, fn ($q) => $q->whereNull('trip_id'), fn ($q) => $q->where('trip_id', $tripId))
                ->orderByDesc('recorded_at')->orderByDesc('id')->first()
                ?? new TourLeaderLocation(['user_id' => $userId, 'trip_id' => $tripId]);
            $wasActive = $location->exists && $location->isSharingActive();
            $sosActive = $this->hasActiveSos($userId);
            $isStart = $request->boolean('start');
            $sessionId = $data['session_id'] ?? null;
            $stopMarker = DB::table('users')->where('id', $userId)->first(['sharelock_stopped_at_ms', 'sharelock_stopped_session_id']);
            $lastStop = max((int) $stopMarker->sharelock_stopped_at_ms,
                (int) TourLeaderLocation::where('user_id', $userId)->max('stopped_at_ms'));
            $latestClientMs = max(
                (int) TourLeaderLocation::where('user_id', $userId)->max('client_timestamp_ms'),
                (int) ($location->client_timestamp_ms ?? $location->client_recorded_at?->getTimestampMs())
            );
            $outOfOrder = $clientMs !== null && $latestClientMs > 0 && $clientMs < $latestClientMs;
            $sameFixChanged = $clientMs !== null && $location->client_timestamp_ms === $clientMs
                && ((float) $location->latitude !== (float) $data['latitude'] || (float) $location->longitude !== (float) $data['longitude']);
            $preStop = $clientMs !== null && $lastStop > 0 && $clientMs <= $lastStop;
            // Explicit stop clears sharing even while SOS is active. A delayed
            // heartbeat must not start again. Only an already-sharing expired
            // session may continue under SOS; fresh user start remains possible.
            $canContinueSos = $sosActive && $location->exists && $location->sharing;
            $wrongSession = ! $isStart && $sessionId !== null
                && $location->session_id !== null && $location->session_id !== $sessionId;
            $stoppedReplay = $isStart && $sessionId !== null
                && ($stopMarker->sharelock_stopped_session_id === $sessionId
                    || (! $wasActive && $location->session_id === $sessionId && ! $canContinueSos));
            // UUID-aware clients must explicitly end the current session before
            // starting a different one. This also prevents a late START retry
            // from taking over another device's newer session.
            $otherActive = $isStart && $sessionId !== null && TourLeaderLocation::where('user_id', $userId)
                ->where('sharing', true)->where(fn ($q) => $q->whereNull('sharing_until')->orWhere('sharing_until', '>', $now))
                ->whereNotNull('session_id')->where('session_id', '!=', $sessionId)->exists();
            if ($wrongSession || $stoppedReplay || $otherActive || (! $isStart && ! $wasActive && ! $canContinueSos)) {
                if (! $isStart && ! $wasActive && $location->exists && $location->sharing && ! $canContinueSos) {
                    $location->update(['sharing' => false, 'sharing_until' => null,
                        'sharing_started_at' => null, 'sharing_duration_minutes' => null]);
                }

                return [response()->json(['ok' => false, 'expired' => true,
                    'position_accepted' => false,
                    'message' => 'Sesi berbagi lokasi telah berhenti atau diganti. Buka Bagikan Lokasi untuk memulai lagi.'], 422), null];
            }
            if (! $fresh || $outOfOrder || $sameFixChanged || $preStop) {
                if ($wasActive && (! $isStart || $sessionId === null || $sessionId === $location->session_id)) {
                    return [response()->json($this->sharelockSessionPayload($location, false)
                        + ['message' => 'GPS lama diabaikan. Menunggu posisi terbaru.']), null];
                }

                return [response()->json(['ok' => false, 'position_accepted' => false,
                    'message' => 'Posisi GPS terlalu lama. Tunggu posisi terbaru sebelum berbagi.'], 422), null];
            }

            $duration = $isStart && $wasActive && $sessionId !== null && $sessionId === $location->session_id
                ? null : ($data['duration_minutes'] ?? null);
            if ($duration === null && ! empty($data['duration_hours'])) {
                $duration = min(max((int) $data['duration_hours'], 1), 72) * 60;
                if (! in_array($duration, TourLeaderLocation::DURATION_OPTIONS, true)) {
                    $duration = TourLeaderLocation::DEFAULT_MINUTES;
                }
            }
            $startedAt = $location->sharing_started_at;
            $until = $location->sharing_until;
            $newSession = false;
            $newId = $isStart && $sessionId !== null && $sessionId !== $location->session_id;
            if ($isStart && (! $wasActive || $newId)) {
                $newSession = true;
                $startedAt = $now;
                $duration ??= $sosActive ? TourLeaderLocation::MAX_MINUTES : TourLeaderLocation::DEFAULT_MINUTES;
                $until = $now->copy()->addMinutes($duration);
                $location->session_id = $sessionId ?? (string) Str::uuid();
            } elseif ($isStart && $wasActive && $duration !== null && $sessionId === null) {
                // Keep old installed clients' explicit start-as-extend behavior.
                $base = ($data['extend_mode'] ?? 'set') === 'add' && $until?->isFuture() ? $until : $now;
                $until = $base->copy()->addMinutes($duration);
                $maxUntil = $now->copy()->addMinutes(TourLeaderLocation::MAX_MINUTES);
                if ($until->gt($maxUntil)) {
                    $until = $maxUntil;
                }
                $startedAt ??= $now;
            } elseif (! $wasActive && $canContinueSos) {
                $startedAt = $now;
                $duration = TourLeaderLocation::MAX_MINUTES;
                $until = $now->copy()->addMinutes($duration);
            }
            $location->session_id ??= $sessionId ?? (string) Str::uuid();
            if ($sosActive && $until !== null && $until->lt($now->copy()->addMinutes(15))) {
                $until = $now->copy()->addMinutes(15);
            }
            $duration ??= $location->sharing_duration_minutes ?? TourLeaderLocation::DEFAULT_MINUTES;
            TourLeaderLocation::where('user_id', $userId)
                ->when($location->exists, fn ($q) => $q->whereKeyNot($location->id))
                ->update(['sharing' => false, 'sharing_until' => null,
                    'sharing_started_at' => null, 'sharing_duration_minutes' => null]);
            $location->fill([
                'latitude' => $data['latitude'], 'longitude' => $data['longitude'],
                'accuracy' => $data['accuracy'] ?? null,
                'heading' => $data['heading'] ?? null, 'speed' => $data['speed'] ?? null,
                'client_recorded_at' => $clientRecordedAt,
                'client_timestamp_ms' => $clientMs,
                'client_mode' => $data['client_mode'] ?? null,
                'report_id' => $data['report_id'] ?? $location->report_id,
                'sharing' => true, 'sharing_started_at' => $startedAt,
                'sharing_duration_minutes' => $duration, 'sharing_until' => $until,
                'recorded_at' => $now,
            ])->save();

            return [response()->json($this->sharelockSessionPayload($location)), $newSession ? $location : null];
        }, 3);
        // Never hold the account lock while delivering external notifications.
        if ($notice !== null) {
            $this->notifySharelockStarted($notice);
        }

        return $response;
    }

    /**
     * Notifikasi mulai berbagi: sekali per sesi mulai,
     * tidak spam tiap ping/perpanjang. In-app untuk
     * pemantau selain pengirim + FCM sharelock_started
     * fail-soft.
     */
    private function notifySharelockStarted(TourLeaderLocation $location): void
    {
        try {
            AdminNotification::sharelockStarted($location);
        } catch (\Throwable $e) {
            Log::warning('Notifikasi sharelock_started gagal.', [
                'user_id' => $location->user_id,
                'error' => $e->getMessage(),
            ]);
        }
        try {
            app(FcmService::class)->sendSharelockStarted($location);
        } catch (\Throwable $e) {
            Log::warning('Push FCM sharelock_started gagal.', [
                'user_id' => $location->user_id,
                'error' => $e->getMessage(),
            ]);
        }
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
            'activeSos' => $this->activeSosAlerts(),
        ]);
    }

    public function sharelockStatusJson(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasValidRole(), 403);

        return response()->json([
            'statuses' => $this->sharelockStatuses()
                ->map(fn ($row) => $this->statusPayload($row, $request->user()->id))->values(),
            // SOS aktif ikut polling yang sama: banner darurat
            // menyala untuk semua akun login sampai ditangani.
            'sos' => $this->activeSosAlerts()
                ->map(fn ($sos) => $this->sosPayload($sos))->values(),
        ]);
    }

    /**
     * API Flutter: status sharelock semua orang, payload sama
     * persis web. Semua role valid boleh; tamu ditolak
     * middleware token (401), role tidak valid 403 di sini.
     */
    public function apiSharelockStatus(Request $request): JsonResponse
    {
        return $this->sharelockStatusJson($request);
    }

    /**
     * API Flutter: kirim posisi sharelock sendiri (global,
     * tanpa trip) untuk tour leader maupun pemantau
     * (owner/Admin/marketing). Logika sama persis web.
     */
    public function apiSharelockLocation(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasValidRole(), 403);

        return $this->handleSharelock($request, null);
    }

    /** API Flutter: matikan sharelock sendiri. */
    public function apiSharelockStop(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasValidRole(), 403);

        return $this->stopOwnSharing($request);
    }

    /**
     * Satu baris status untuk JSON web + API. Koordinat,
     * akurasi, heading, speed, dan foto HANYA untuk yang
     * nyala/basi; yang mati semua null (posisi terakhir
     * tidak dibocorkan).
     */
    protected function statusPayload(array $row, ?int $viewerId = null): array
    {
        $live = $row['state'] !== 'mati';

        return [
            'user_id' => $row['user']->id,
            'name' => $row['user']->name,
            'username' => $row['user']->username,
            'role' => $row['user']->roleLabel(),
            'state' => $row['state'],
            'lat' => $live ? $row['lat'] : null,
            'lng' => $live ? $row['lng'] : null,
            'accuracy' => $live ? $row['accuracy'] : null,
            'heading' => $live ? $row['heading'] : null,
            'speed' => $live ? $row['speed'] : null,
            'inaccurate' => $live && $row['inaccurate'],
            'photo' => $live ? $row['photo'] : null,
            'client_mode' => $live ? ($row['client_mode'] ?? null) : null,
            'trip' => $live ? $row['trip'] : null,
            'report_id' => $live ? ($row['report_id'] ?? null) : null,
            'expires_at' => $live
                ? ($row['expires_at']?->toIso8601String()) : null,
            'remaining_seconds' => $live ? ($row['remaining_seconds'] ?? null) : null,
            'remaining_label' => $live ? ($row['remaining_label'] ?? null) : null,
            'duration_minutes' => $live ? ($row['duration_minutes'] ?? null) : null,
            'whatsapp_url' => $row['user']->whatsappUrl(),
            'ago' => $live ? $row['recorded_at']?->diffForHumans() : null,
            'location_source' => $live ? ($row['location_source'] ?? null) : null,
            'location_recorded_at' => $live ? ($row['location_recorded_at'] ?? null) : null,
            'location_age_seconds' => $live ? ($row['location_age_seconds'] ?? null) : null,
            'location_stale' => $live ? ($row['location_stale'] ?? false) : null,
            'session_id' => $live && $viewerId === $row['user']->id ? ($row['session_id'] ?? null) : null,
            'sos' => $row['sos'],
        ];
    }

    /**
     * Satu baris per akun lapangan/kantor (tour leader, owner,
     * Admin, marketing): state nyala (hijau, kiriman segar dan
     * akurasi wajar), basi (berbagi tapi >5 menit tanpa kabar
     * ATAU akurasi GPS >500 m sehingga tidak akurat), atau
     * mati. SOS aktif menandai barisnya.
     */
    private function sharelockStatuses(): Collection
    {
        $people = User::whereRaw(
            "LOWER(TRIM(role)) IN ('tour_leader', 'owner', 'operasional', 'marketing')")
            ->orderByRaw("CASE role WHEN 'tour_leader' THEN 0 WHEN 'owner' THEN 1 "
            ."WHEN 'operasional' THEN 2 ELSE 3 END")
            ->orderBy('name')->get();
        $locations = TourLeaderLocation::with(['trip', 'report'])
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
                'state' => ! $loc ? 'mati'
                    : (($loc->isStale() || $loc->isInaccurate())
                        ? 'basi' : 'nyala'),
                // Koordinat + akurasi hanya saat sharelock
                // nyala/basi; yang mati tidak membocorkan
                // posisi terakhir.
                'lat' => $loc ? (float) $loc->latitude : null,
                'lng' => $loc ? (float) $loc->longitude : null,
                'accuracy' => $loc?->accuracy,
                'heading' => $loc?->heading,
                'speed' => $loc?->speed,
                'inaccurate' => $loc ? $loc->isInaccurate() : false,
                'photo' => $loc ? $person->profilePhotoUrl() : null,
                'client_mode' => $loc?->client_mode,
                'trip' => $loc?->report?->trip_name ?? $loc?->trip?->name,
                'report_id' => $loc?->report_id,
                'expires_at' => $loc?->sharing_until,
                'remaining_seconds' => $loc?->remainingSeconds(),
                'remaining_label' => $loc?->remainingLabel(),
                'duration_minutes' => $loc?->sharing_duration_minutes,
                'recorded_at' => $loc?->locationRecordedAt(),
                'session_id' => $loc?->session_id,
                'sos' => $sosUserIds->contains($person->id),
            ] + ($loc?->locationMetadata() ?? []);
        });
    }

    /**
     * Tombol SOS bahaya per trip (web tour leader). Anti
     * duplikat: satu SOS aktif per pengirim, kirim lagi
     * memperbarui posisi/pesan SOS yang sama.
     */
    public function sos(Request $request, Trip $trip): RedirectResponse|JsonResponse
    {
        $data = $this->validateSos($request);
        [$sos] = $this->storeSos($request->user(), $trip->id, $data);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'id' => $sos->id,
                'sos' => $this->sosPayload($sos->loadMissing('user', 'trip'))]);
        }

        return back()->with('success',
            'SOS tercatat di server. Pastikan tim menerima; jika darurat, hubungi juga lewat telepon atau WhatsApp.');
    }

    /** SOS global web tanpa trip/penugasan. */
    public function sosOwn(Request $request): RedirectResponse|JsonResponse
    {
        $data = $this->validateSos($request);
        [$sos] = $this->storeSos($request->user(), null, $data);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'id' => $sos->id,
                'sos' => $this->sosPayload($sos->loadMissing('user', 'trip'))]);
        }

        return back()->with('success',
            'SOS tercatat di server. Pastikan tim menerima; jika darurat, hubungi juga lewat telepon atau WhatsApp.');
    }

    /**
     * API: daftar SOS aktif (belum selesai) untuk semua role
     * valid — Pak Rizal, Teh Syifa (Admin), Zahran, dan tour
     * leader lain sama-sama melihatnya. Tamu 401 middleware
     * token. Push FCM (FcmService) jalan bila kredensial server
     * terisi; polling endpoint ini tetap jalur cadangan.
     */
    public function apiSosActive(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasValidRole(), 403);

        return response()->json([
            'sos' => $this->activeSosAlerts()
                ->map(fn ($sos) => $this->sosPayload($sos))->values(),
        ]);
    }

    /**
     * API: kirim SOS global tanpa trip (tour leader maupun
     * pemantau yang login). Anti duplikat sama seperti web:
     * satu SOS aktif per pengirim, kirim lagi memperbarui;
     * SOS yang sudah ditangani lalu dikirim lagi menyala
     * ulang sebagai aktif dan menotifikasi ulang.
     */
    public function apiSosStore(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasValidRole(), 403);
        $data = $this->validateSos($request);
        [$sos, $created] = $this->storeSos($request->user(), null, $data);

        return response()->json([
            'ok' => true,
            'created' => $created,
            'sos' => $this->sosPayload($sos->loadMissing('user', 'trip')),
        ], $created ? 201 : 200);
    }

    /**
     * API: tandai SOS ditangani. Hanya owner + Admin;
     * marketing dan tour leader 403. Alarm/banner penerima
     * berhenti berkedip sesudah ini.
     */
    public function apiSosAck(Request $request, SosAlert $sos): JsonResponse
    {
        $this->acknowledgeSosCore($request, $sos);

        return response()->json(['ok' => true,
            'sos' => $this->sosPayload($sos->loadMissing('user', 'trip'))]);
    }

    /**
     * API: batalkan SOS. Pengirim membatalkan SOS-nya sendiri;
     * owner/Admin juga boleh menyelesaikan SOS siapa pun.
     * Tour leader/marketing lain 403.
     */
    public function apiSosCancel(Request $request, SosAlert $sos): JsonResponse
    {
        abort_unless(
            $sos->user_id === $request->user()->id
                || $request->user()->canManageField(),
            403
        );
        $this->transitionSos($request, $sos, 'selesai');

        return response()->json(['ok' => true,
            'sos' => $this->sosPayload($sos->loadMissing('user', 'trip'))]);
    }

    private function validateSos(Request $request): array
    {
        return $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'between:0,10000'],
            'message' => ['nullable', 'string', 'max:255'],
            'client_timestamp' => ['nullable', 'integer', 'between:0,4102444800000'],
        ]);
    }

    /**
     * Inti kirim SOS web + API. Tanpa koordinat dari tombol,
     * pakai posisi sharelock terakhir pengirim. Notifikasi
     * hanya pada SOS baru / menyala ulang sesudah ditangani,
     * bukan tiap pembaruan posisi.
     *
     * @return array{0: SosAlert, 1: bool} SOS + baru dibuat?
     */
    private function storeSos(User $user, ?int $tripId, array $data): array
    {
        [$sos, $created, $notify] = DB::transaction(function () use ($user, $tripId, $data) {
            TourLeaderLocation::lockUser($user->id);
            $sos = SosAlert::where('user_id', $user->id)->where('status', '!=', 'selesai')
                ->latest()->orderByDesc('id')->first();
            $created = $sos === null;
            $reactivated = $sos !== null && $sos->status === 'ditangani';
            $sos ??= new SosAlert(['user_id' => $user->id, 'event_version' => 1]);
            $location = null;
            if (isset($data['latitude'], $data['longitude'])) {
                $fix = isset($data['client_timestamp']) ? Carbon::createFromTimestampMs((int) $data['client_timestamp'], config('app.timezone')) : null;
                $trusted = $fix !== null && $fix->lte(now()->addSeconds(TourLeaderLocation::MAX_FUTURE_SKEW_SECONDS));
                $fix = $trusted ? ($fix->isFuture() ? now() : $fix) : null;
                $location = [
                    'latitude' => $data['latitude'], 'longitude' => $data['longitude'],
                    'accuracy' => $data['accuracy'] ?? null,
                    'location_recorded_at' => $fix,
                    'location_source' => $fix ? ($fix->lt(now()->subSeconds(TourLeaderLocation::MAX_FIX_AGE_SECONDS)) ? 'last_known' : 'gps') : 'server_received',
                ];
            } else {
                // Never mix one fresh coordinate with another old coordinate.
                $last = TourLeaderLocation::where('user_id', $user->id)
                    ->when($tripId !== null, fn ($q) => $q->where('trip_id', $tripId))
                    ->whereNotNull('latitude')->whereNotNull('longitude')->latest('recorded_at')->first();
                if ($last !== null) {
                    $location = ['latitude' => $last->latitude, 'longitude' => $last->longitude,
                        'accuracy' => $last->accuracy, 'location_recorded_at' => $last->locationRecordedAt(),
                        'location_source' => $last->client_recorded_at ? 'last_known' : 'last_known_server_received'];
                }
            }
            // A repeated SOS without fresh GPS must not replace a better
            // location with a known older or unverified sample. Never reset its age.
            if ($location !== null && $sos->location_recorded_at !== null
                && (! $location['location_recorded_at'] instanceof \DateTimeInterface
                    || $location['location_recorded_at']->lt($sos->location_recorded_at))) {
                $location = null;
            }
            $sos->fill(($location ?? []) + [
                'trip_id' => $tripId ?? $sos->trip_id,
                'message' => filled($data['message'] ?? null) ? $data['message'] : $sos->message,
                'status' => 'aktif',
                'acknowledged_by' => $reactivated ? null : $sos->acknowledged_by,
                'acknowledged_at' => $reactivated ? null : $sos->acknowledged_at,
                'resolved_at' => null,
                'event_version' => (int) ($sos->event_version ?? 1) + ($reactivated ? 1 : 0),
            ])->save();

            return [$sos, $created, $created || $reactivated];
        }, 3);
        if ($notify) {
            try {
                AdminNotification::sosCreated($sos);
            } catch (\Throwable $e) {
                Log::warning('Notifikasi SOS gagal (SOS tetap tercatat).', ['sos_id' => $sos->id]);
            }
            $this->notifyFcm(fn (FcmService $fcm) => $fcm->sendSos($sos), $sos);
        }

        return [$sos, $created];
    }

    /** Push FCM SOS ditangani/selesai: alarm berhenti di HP penerima. */
    private function notifyFcmResolved(SosAlert $sos, int $actorUserId): void
    {
        $this->notifyFcm(
            fn (FcmService $fcm) => $fcm->sendSosResolved($sos, $actorUserId),
            $sos
        );
    }

    /**
     * Jalankan push FCM fail-soft: service sendiri sudah
     * menangkap error, bungkus ini pengaman terakhir supaya
     * SOS/ack/cancel tidak pernah gagal gara-gara push.
     * Service di-resolve dari container agar bisa di-mock di tes.
     */
    private function notifyFcm(callable $push, SosAlert $sos): void
    {
        try {
            $push(app(FcmService::class));
        } catch (\Throwable $e) {
            Log::warning('Push FCM SOS gagal (SOS tetap tercatat).', [
                'sos_id' => $sos->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function hasActiveSos(int $userId): bool
    {
        return SosAlert::where('user_id', $userId)
            ->where('status', 'aktif')->exists();
    }

    /** SOS belum selesai, terbaru dulu, untuk banner + API. */
    private function activeSosAlerts(): Collection
    {
        return SosAlert::with('user', 'trip')
            ->where('status', '!=', 'selesai')->latest()->get();
    }

    protected function sosPayload(SosAlert $sos): array
    {
        return [
            'id' => $sos->id,
            'user_id' => $sos->user_id,
            'name' => $sos->user->name,
            'username' => $sos->user->username,
            'role' => $sos->user->roleLabel(),
            'trip_id' => $sos->trip_id,
            'trip' => $sos->trip?->name,
            'message' => $sos->message,
            'lat' => $sos->latitude !== null ? (float) $sos->latitude : null,
            'lng' => $sos->longitude !== null ? (float) $sos->longitude : null,
            'accuracy' => $sos->accuracy,
            'maps' => $sos->mapsUrl(),
            'status' => $sos->status,
            'created_at' => $sos->created_at?->toIso8601String(),
            'ago' => $sos->created_at?->diffForHumans(),
        ] + $sos->locationMetadata();
    }

    /** Laporan biaya: kategori + nominal + bukti foto struk. */
    public function storeExpense(Request $request, Trip $trip): RedirectResponse
    {
        $this->assertAssigned($request, $trip);

        return Idempotency::webGuard($request, 'tl.legacy-expense.store.'.$trip->id,
            function () use ($request, $trip) {
                $expense = $this->createLegacyExpense($request, $trip);

                return back()->with('success',
                    'Pengeluaran '.Rupiah::format($expense->amount).' tercatat.');
            });
    }

    private function createLegacyExpense(Request $request, Trip $trip): TripExpense
    {
        $data = $request->validate([
            // Tanpa kategori (keputusan Zahran): keterangan
            // bebas saja. Kolom lama diisi nilai internal
            // bila skema memaksa, tidak ditampilkan.
            'category' => ['nullable', 'string', 'max:60'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'expense_date' => ['required', 'date'],
            'receipt' => ['nullable', 'file', 'max:10240'],
        ]);

        $expense = new TripExpense([
            'trip_id' => $trip->id,
            'user_id' => $request->user()->id,
            'category' => filled($data['category'] ?? null) ? $data['category'] : 'Lainnya',
            'description' => $data['description'],
            'amount' => (int) $data['amount'],
            'expense_date' => $data['expense_date'],
        ]);
        if ($request->hasFile('receipt')) {
            $expense->receipt_path = TripExpense::storeReceipt($request->file('receipt'));
        }
        try {
            DB::transaction(function () use ($expense, $request, $trip) {
                $locked = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
                $this->assertAssigned($request, $locked);
                $expense->save();
            });
        } catch (\Throwable $e) {
            $this->discardLegacyReceipt($expense->receipt_path);
            throw $e;
        }

        return $expense;
    }

    public function destroyExpense(Request $request, TripExpense $expense): RedirectResponse
    {
        $this->deleteLegacyExpense($request, $expense);

        return back()->with('success', 'Catatan biaya dihapus.');
    }

    private function deleteLegacyExpense(Request $request, TripExpense $expense, ?Trip $trip = null): void
    {
        DB::transaction(function () use ($request, $expense, $trip) {
            if ($trip !== null) {
                $assigned = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
                $this->assertAssigned($request, $assigned);
            }
            $locked = TripExpense::whereKey($expense->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->report_id === null && $locked->trip_id !== null, 404);
            abort_if($trip !== null && (int) $locked->trip_id !== (int) $trip->id, 404);
            abort_unless((int) $locked->user_id === (int) $request->user()->id, 403);
            $path = $locked->receipt_path;
            $locked->delete();
            DB::afterCommit(fn () => $this->discardLegacyReceipt($path));
        });
    }

    public function apiAssignedTrips(Request $request): JsonResponse
    {
        abort_unless($request->user()->isTourLeader(), 403);
        $trips = $request->user()->assignedTrips()->withCount('participants')
            ->orderBy('departure_date')->get();

        return response()->json(['data' => $trips->map(fn (Trip $t) => $this->assignedTripSummary($t))->values()], headers: ['Cache-Control' => 'private, no-store']);
    }

    private function assignedTripSummary(Trip $trip): array
    {
        return [
            'id' => $trip->id, 'name' => $trip->name, 'destination' => $trip->destination,
            'departure_date' => $trip->departure_date->toDateString(),
            'meeting_points' => $trip->meeting_points,
            'participants_count' => $trip->participants_count ?? $trip->participants()->count(),
        ];
    }

    public function apiAssignedTrip(Request $request, Trip $trip): JsonResponse
    {
        abort_unless($request->user()->isTourLeader(), 403);
        $this->assertAssigned($request, $trip);
        $expenses = $trip->expenses()->whereNull('report_id')->with('user')->orderByDesc('expense_date')->get();

        return response()->json(['data' => $this->assignedTripSummary($trip) + [
            // Same minimal participant fields as Trip Saya web. No payment,
            // invoice, notes or booking token for the field role.
            'participants' => $trip->participants()->orderBy('name')->get()->map(fn ($p) => [
                'name' => $p->name, 'pax' => $p->pax,
                'meeting_point' => $p->meeting_point, 'whatsapp' => $p->whatsapp,
            ])->values(),
            'expenses' => $expenses->map(function (TripExpense $e) use ($request) {
                $own = (int) $e->user_id === (int) $request->user()->id;

                return [
                    'id' => $e->id, 'description' => $e->description,
                    'amount' => $e->amount, 'expense_date' => $e->expense_date->toDateString(),
                    'user_name' => $e->user?->name, 'can_delete' => $own,
                    'receipt_url' => $own ? $e->receiptApiUrl() : null,
                    'receipt_private' => ! $own && $e->receipt_path !== null,
                ];
            })->values(),
            'total' => (int) $expenses->sum('amount'),
            'by_category' => TripExpense::totalsByCategory($trip->id),
        ]], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function apiStoreLegacyExpense(Request $request, Trip $trip): JsonResponse
    {
        abort_unless($request->user()->isTourLeader(), 403);
        $this->assertAssigned($request, $trip);
        $expense = $this->createLegacyExpense($request, $trip);

        return response()->json(['data' => ['id' => $expense->id]], 201);
    }

    public function apiDestroyLegacyExpense(Request $request, Trip $trip, TripExpense $expense): JsonResponse
    {
        abort_unless($request->user()->isTourLeader(), 403);
        $this->assertAssigned($request, $trip);
        $this->deleteLegacyExpense($request, $expense, $trip);

        return response()->json(['ok' => true]);
    }

    public function apiLegacySubmissionStatus(Request $request, Trip $trip): JsonResponse
    {
        abort_unless($request->user()->isTourLeader(), 403);
        $this->assertAssigned($request, $trip);
        $data = $request->validate(['key' => ['required', 'string', 'max:128']]);
        $scope = 'api:r:'.substr(hash('sha256', 'api:POST:api.assigned-trips.expenses.store|api/assigned-trips/'.$trip->id.'/expenses'), 0, 54);
        $claim = IdempotencyKey::where('user_id', $request->user()->id)
            ->where('scope', $scope)->where('key', trim($data['key']))->first();
        $status = ! $claim ? 'missing' : ($claim->response_status >= 200 && $claim->response_status < 300 ? 'completed' : 'pending');

        return response()->json(['data' => ['status' => $status,
            'resource_id' => $status === 'completed' ? data_get(json_decode((string) $claim->response_body, true), 'data.id') : null,
        ]], headers: ['Cache-Control' => 'private, no-store']);
    }

    private function discardLegacyReceipt(?string $path): void
    {
        if (! $path) {
            return;
        }
        try {
            if (! TripExpense::where('receipt_path', $path)->exists()) {
                (new TripExpense(['receipt_path' => $path]))->deleteReceiptFile();
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Profil tour leader sendiri: foto, nama, WA, pengalaman. Tanpa email. */
    public function profile(Request $request): View
    {
        abort_unless($request->user()->isTourLeader(), 403);

        return view('tour-leader.profile', ['user' => $request->user()]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isTourLeader(), 403);
        $this->applyProfile($request, $request->user());

        return back()->with('success', 'Profil kamu tersimpan.');
    }

    /** Profil diri sendiri untuk semua role sah; tidak menerima ID akun. */
    public function apiProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasValidRole(), 403);

        return response()->json(['data' => $this->selfProfilePayload($user)]);
    }

    /** Detail nama/WA/pengalaman tetap hak TL seperti form web. */
    public function apiUpdateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isTourLeader(), 403);
        $this->rejectProfileIdentityFields($request);
        $this->applyProfile($request, $user);

        return response()->json([
            'data' => $this->selfProfilePayload($user),
            'message' => 'Profil kamu tersimpan.',
        ]);
    }

    /** Semua role boleh mengganti foto sendiri, tanpa mengubah identitas. */
    public function apiUpdateAvatar(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasValidRole(), 403);
        $this->rejectProfileIdentityFields($request);
        $request->validate([
            'name' => ['prohibited'],
            'whatsapp' => ['prohibited'],
            'experience' => ['prohibited'],
            'photo' => ['required', ...SecureImageUpload::rules(10240)],
        ]);
        $this->persistOwnPhoto($request, $user, []);

        return response()->json([
            'data' => $this->selfProfilePayload($user),
            'message' => 'Foto profil kamu tersimpan.',
        ]);
    }

    private function rejectProfileIdentityFields(Request $request): void
    {
        $request->validate([
            'id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'username' => ['prohibited'],
            'role' => ['prohibited'],
            'email' => ['prohibited'],
            'password' => ['prohibited'],
            'photo_path' => ['prohibited'],
            'must_change_password' => ['prohibited'],
        ]);
    }

    /** Endpoint foto sendiri memakai Bearer, bukan URL publik di Settings. */
    public function apiProfilePhoto(Request $request): BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($user->hasValidRole(), 403);
        $path = $this->safeProfilePhoto($user->photo_path);
        abort_unless($path !== null, 404, 'Belum ada foto profil.');
        $info = @getimagesize($path);
        $mime = $info['mime'] ?? null;
        abort_unless($info !== false && isset(SecureImageUpload::ALLOWED[$mime]), 404);

        return response()->file($path, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function selfProfilePayload(User $user): array
    {
        return [
            'name' => $user->name,
            'username' => $user->username,
            'role' => $user->normalizedRole(),
            'role_label' => $user->roleLabel(),
            'whatsapp' => $user->isTourLeader() ? $user->whatsapp : null,
            'experience' => $user->isTourLeader() ? $user->experience : null,
            'has_photo' => $this->safeProfilePhoto($user->photo_path) !== null,
        ];
    }

    /** Pak Rizal / Teh Syifa mengubah profil tour leader dari Pantau. */
    public function updateLeaderProfile(Request $request, User $user): RedirectResponse
    {
        $this->updateLeaderProfileCore($request, $user);

        return back()->with('success', 'Profil '.$user->name.' tersimpan.');
    }

    /** Inti ubah profil tour leader dari Pantau (web + API); owner/Admin saja. */
    protected function updateLeaderProfileCore(Request $request, User $user): void
    {
        abort_unless($request->user()->canManageField(), 403);
        abort_unless($user->isTourLeader(), 422, 'Akun itu bukan tour leader.');
        $this->applyProfile($request, $user);
    }

    /**
     * Validasi + simpan profil (nama, WA, pengalaman, foto).
     * Tanpa email sama sekali; password tidak disentuh di sini.
     */
    protected function applyProfile(Request $request, User $user): void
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
            'photo' => SecureImageUpload::rules(10240),
        ]);

        $this->persistOwnPhoto($request, $user, [
            'name' => $data['name'],
            'whatsapp' => filled($data['whatsapp'] ?? null)
                ? ManifestRules::normalizeWhatsapp($data['whatsapp']) : null,
            'experience' => filled($data['experience'] ?? null)
                ? trim($data['experience']) : null,
        ]);
    }

    /**
     * Inti avatar: hanya atribut yang sudah dipilih pemanggil.
     * Folder avatar lama dipertahankan untuk kompatibilitas web/Sharelock;
     * Settings memakai endpoint foto terautentikasi di atas.
     */
    private function persistOwnPhoto(Request $request, User $user, array $fields): void
    {
        // Simpan foto baru terlebih dahulu. Foto lama tetap utuh
        // bila validasi/penyimpanan profil gagal atau transaksi rollback.
        $newPhoto = null;
        if ($request->hasFile('photo')) {
            $newPhoto = 'images/foto-tour-leader/'.SecureImageUpload::store(
                $request->file('photo'), public_path('images/foto-tour-leader'), 'photo');
        }

        try {
            $oldPhoto = DB::transaction(function () use ($fields, $user, $newPhoto) {
                $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                abort_unless($locked->hasValidRole()
                    && $locked->normalizedRole() === $user->normalizedRole(), 403);
                // Detail profil hanya TL; akun lain hanya menyimpan avatar.
                abort_unless($fields === [] || $locked->isTourLeader(), 403);
                $old = $locked->photo_path;
                $locked->forceFill($fields);
                if ($newPhoto !== null) {
                    $locked->photo_path = $newPhoto;
                }
                $locked->save();

                return $old;
            });
        } catch (\Throwable $e) {
            $this->deleteProfilePhotoIfUnused($newPhoto);
            throw $e;
        }

        $user->refresh();
        if ($newPhoto !== null && $oldPhoto !== $newPhoto) {
            DB::afterCommit(fn () => $this->deleteProfilePhotoIfUnused($oldPhoto));
        }
    }

    /** Path ketat: hanya foto avatar yang tersimpan dalam folder profil. */
    private function safeProfilePhoto(?string $relative): ?string
    {
        if (! is_string($relative)
            || str_contains($relative, '..')
            || ! preg_match('#\Aimages/foto-tour-leader/[a-zA-Z0-9_.-]+\.(?:jpe?g|png|webp)\z#i', $relative)) {
            return null;
        }
        $root = realpath(public_path());
        $directory = realpath(public_path('images/foto-tour-leader'));
        $full = realpath(public_path($relative));
        if ($root === false || $directory === false || $full === false
            || $directory !== $root.DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'foto-tour-leader'
            || dirname($full) !== $directory || ! is_file($full) || ! is_readable($full)) {
            return null;
        }

        return $full;
    }

    private function deleteProfilePhotoIfUnused(?string $relative): void
    {
        try {
            $full = $this->safeProfilePhoto($relative);
            if ($full !== null && ! User::where('photo_path', $relative)->exists()) {
                @unlink($full);
            }
        } catch (\Throwable $e) {
            // Lebih aman meninggalkan file yatim daripada menghapus foto aktif.
            report($e);
        }
    }

    /**
     * Pantau Lapangan (Owner + Teh Syifa Admin + Zahran
     * memantau): peta 2D sharelock, SOS aktif, laporan
     * mandiri tour leader, akun permanen, dan penugasan
     * lama di bagian lanjutan.
     */
    public function pantau(Request $request): View
    {
        abort_unless($request->user()->canMonitor(), 403);

        return view('tour-leader.pantau',
            $this->pantauData($request) + ['me' => $request->user()]);
    }

    /**
     * Sharelock pemantau sendiri (Owner / Teh Syifa /
     * Zahran, tanpa trip), durasi ala WhatsApp.
     */
    public function updateMonitorLocation(Request $request): JsonResponse
    {
        abort_unless($request->user()->canMonitor(), 403);

        return $this->handleSharelock($request, null);
    }

    public function stopMonitorSharing(Request $request): JsonResponse
    {
        abort_unless($request->user()->canMonitor(), 403);

        return $this->stopOwnSharing($request);
    }

    /** Data live untuk polling peta/SOS di halaman Pantau. */
    public function pantauDataJson(Request $request): JsonResponse
    {
        abort_unless($request->user()->canMonitor(), 403);
        $data = $this->pantauData($request);

        return response()->json([
            'locations' => $data['locations']->map(fn ($l) => [
                'user_id' => $l->user_id,
                'name' => $l->user->name,
                'role' => $l->user->roleLabel(),
                // Pemantau = owner (Pak Rizal) + Admin
                // (Teh Syifa) + marketing (Zahran); ketiganya
                // melihat lokasi TL yang sama.
                'is_monitor' => $l->user->canMonitor(),
                'is_tour_leader' => $l->user->isTourLeader(),
                'photo' => $l->user->profilePhotoUrl(),
                'trip' => $l->report?->trip_name ?? $l->trip?->name,
                'lat' => (float) $l->latitude,
                'lng' => (float) $l->longitude,
                'accuracy' => $l->accuracy,
                'heading' => $l->heading,
                'speed' => $l->speed,
                'inaccurate' => $l->isInaccurate(),
                'client_mode' => $l->client_mode,
                'maps' => $l->mapsUrl(),
                'stale' => $l->isStale() || $l->isInaccurate(),
                'ago' => $l->locationRecordedAt()?->diffForHumans(),
                'sharing_until' => $l->sharing_until?->toIso8601String(),
                'expires_at' => $l->sharing_until?->toIso8601String(),
                'remaining_seconds' => $l->remainingSeconds(),
                'remaining_label' => $l->remainingLabel(),
                'sharing_until_label' => $l->sharingUntilLabel(),
            ] + $l->locationMetadata())->values(),
            'statuses' => $data['statuses']
                ->map(fn ($row) => $this->statusPayload($row, $request->user()->id))->values(),
            'sos' => $data['activeSos']
                ->map(fn ($sos) => $this->sosPayload($sos))->values(),
        ]);
    }

    protected function pantauData(Request $request): array
    {
        $trips = Trip::with(['tourLeaders', 'expenses.user'])
            ->orderByDesc('departure_date')->limit(30)->get();

        // Hanya sesi sharelock yang belum kedaluwarsa yang
        // tampil; lewat sharing_until posisi disembunyikan
        // server walau HP tour leader masih mengirim.
        $locations = TourLeaderLocation::with(['user', 'trip', 'report'])
            ->where('sharing', true)
            ->where(fn ($q) => $q->whereNull('sharing_until')
                ->orWhere('sharing_until', '>', now()))
            ->latest('recorded_at')->get();

        return [
            'locations' => $locations,
            // Posisi Owner / Teh Syifa (sharelock tanpa trip)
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
            // Laporan mandiri terbaru semua TL untuk Pantau.
            'recentReports' => TourLeaderReport::with('user')
                ->withSum('expenses as total', 'amount')
                ->withCount('expenses')
                ->orderByDesc('report_date')->orderByDesc('id')
                ->limit(10)->get(),
            'reportOptions' => $this->reportOptions($request->user()),
            // Akun permanen persis OwnerBarokah/Risman/Asep/
            // Sahrul: akun lama pakrizal/huruf kecil dikenali
            // sebagai akun yang sama (tidak dibuat dobel),
            // admin bisa merapikan username-nya.
            'permanentAccounts' => collect(User::PERMANENT_ACCOUNTS)
                ->map(function ($spec, $username) {
                    $user = User::findPermanentAccountUser($username);

                    return [
                        'username' => $username,
                        'name' => $spec['name'],
                        'role' => $spec['role'],
                        'legacy_username' => $spec['legacy_username'],
                        'user' => $user,
                        'needs_rename' => $user !== null
                            && $user->username !== $username,
                    ];
                })->values(),
        ];
    }

    public function acknowledgeSos(Request $request, SosAlert $sos): RedirectResponse
    {
        $this->acknowledgeSosCore($request, $sos);

        return back()->with('success', 'SOS ditandai sedang ditangani.');
    }

    /** Inti tandai SOS ditangani (web Pantau + API); owner/Admin saja. */
    protected function acknowledgeSosCore(Request $request, SosAlert $sos): void
    {
        abort_unless($request->user()->canManageField(), 403);
        $this->transitionSos($request, $sos, 'ditangani');
    }

    public function resolveSos(Request $request, SosAlert $sos): RedirectResponse
    {
        $this->resolveSosCore($request, $sos);

        return back()->with('success', 'SOS selesai.');
    }

    /** Inti selesaikan SOS (web Pantau + API); owner/Admin saja. */
    protected function resolveSosCore(Request $request, SosAlert $sos): void
    {
        abort_unless($request->user()->canManageField(), 403);
        $this->transitionSos($request, $sos, 'selesai');
    }

    /** State change and increment are atomic; stale FCM delivery can be ignored. */
    private function transitionSos(Request $request, SosAlert $sos, string $status): void
    {
        $changed = DB::transaction(function () use ($request, $sos, $status) {
            TourLeaderLocation::lockUser($sos->user_id);
            $sos->refresh();
            if ($sos->status === 'selesai' || $sos->status === $status
                || ($status === 'ditangani' && $sos->status !== 'aktif')) {
                return false;
            }
            $sos->update([
                'status' => $status,
                'acknowledged_by' => $sos->acknowledged_by ?? $request->user()->id,
                'acknowledged_at' => $sos->acknowledged_at ?? now(),
                'resolved_at' => $status === 'selesai' ? now() : null,
                'event_version' => (int) ($sos->event_version ?? 1) + 1,
            ]);

            return true;
        }, 3);
        if ($changed) {
            $this->notifyFcmResolved($sos, $request->user()->id);
        }
    }

    /** Tugaskan / lepas tour leader ke trip. */
    public function assign(Request $request): RedirectResponse
    {
        [$trip, $leader] = $this->assignCore($request);

        return back()->with('success',
            $leader->name.' ditugaskan ke trip itu.');
    }

    /** Inti penugasan tour leader web + API; owner/Admin saja. */
    protected function assignCore(Request $request): array
    {
        abort_unless($request->user()->canManageField(), 403);
        $data = $request->validate([
            'trip_id' => ['required', 'exists:trips,id'],
            'user_id' => ['required', 'exists:users,id'],
        ]);
        $leader = User::findOrFail($data['user_id']);
        abort_unless($leader->isTourLeader(), 422,
            'Akun itu bukan tour leader.');
        $trip = Trip::findOrFail($data['trip_id']);
        $trip->tourLeaders()
            ->syncWithoutDetaching([
                $leader->id => ['assigned_by' => $request->user()->id],
            ]);

        return [$trip, $leader];
    }

    public function unassign(Request $request, Trip $trip, User $user): RedirectResponse
    {
        $this->unassignCore($request, $trip, $user);

        return back()->with('success', 'Penugasan dilepas.');
    }

    /** Inti lepas penugasan web + API; sharelock trip itu ikut mati. */
    protected function unassignCore(Request $request, Trip $trip, User $user): void
    {
        abort_unless($request->user()->canManageField(), 403);
        DB::transaction(function () use ($trip, $user) {
            TourLeaderLocation::lockUser($user->id);
            $trip->tourLeaders()->detach($user->id);
            TourLeaderLocation::where('user_id', $user->id)
                ->where('trip_id', $trip->id)->update(['sharing' => false, 'stopped_at_ms' => now()->getTimestampMs()]);
        }, 3);
    }

    /**
     * Buat akun PERMANEN dari Pantau. Empat akun terkunci
     * persis: OwnerBarokah (owner, "Owner Barokah"),
     * Risman, Asep, Sahrul (tour leader) — nama/role tidak
     * bisa diubah form, username disimpan persis, login
     * case-insensitive. Akun lama pakrizal/huruf kecil
     * adalah akun yang sama: pembuatan ditolak sebagai
     * duplikat, admin merapikan username-nya lewat rename.
     *
     * Password awal khusus 4 akun ini yang ditentukan
     * pemilik diterima HANYA pada pembuatan ini (tombol
     * password awal resmi, atau diketik persis); wajib
     * ganti pada login pertama. Password lain tetap
     * minimal 8 karakter dan tidak boleh sama username.
     * TL lain bebas nama/username, role tour_leader.
     */
    public function storeAccount(Request $request): RedirectResponse
    {
        [$user, $errors] = $this->createPermanentAccount($request, allowInitialPassword: true);
        if ($user === null) {
            return back()->withErrors($errors)
                ->onlyInput('name', 'username', 'role');
        }

        return back()->with('success',
            'Akun permanen '.$user->username.' ('.$user->name.') dibuat. Password awalnya '
            .'wajib diganti pemiliknya pada login pertama; sampaikan langsung '
            .'ke orangnya, jangan lewat grup.');
    }

    /**
     * Inti buat akun permanen web Pantau + API.
     *
     * $allowInitialPassword true HANYA untuk form web Pantau
     * (password awal resmi pemilik 4 akun terkunci). API selalu
     * false: password awal wajib diketik admin di request,
     * minimal 8 karakter, tidak boleh sama username dan tidak
     * boleh pola turunan username yang mudah ditebak. Akun
     * yang dibuat selalu must_change_password.
     *
     * @return array{0: ?User, 1: array<string, string>}
     */
    protected function createPermanentAccount(Request $request, bool $allowInitialPassword): array
    {
        abort_unless($request->user()->canManageField(), 403);
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50',
                'regex:/^[A-Za-z0-9._-]+$/'],
            'role' => ['nullable', Rule::in([
                User::ROLE_OWNER, User::ROLE_TOUR_LEADER])],
            'password' => ['nullable', 'string', 'confirmed'],
            'use_initial_password' => ['nullable', 'boolean'],
        ]);

        $spec = User::permanentAccount(trim($data['username']));
        if ($spec) {
            $username = $spec['username'];
            $name = $spec['name'];
            $role = $spec['role'];
            $existing = User::findPermanentAccountUser($username);
            if ($existing) {
                return [null, [
                    'username' => 'Akun '.$username.' sudah ada sebagai '
                        .$existing->username.', tidak dibuat dobel. '
                        .($existing->username !== $username
                            ? 'Rapikan username-nya ke '.$username
                                .' dari kartu Akun Permanen.'
                            : 'Pakai Reset Password Awal bila passwordnya lupa.'),
                ]];
            }
        } else {
            $username = trim($data['username']);
            $role = $data['role'] ?? User::ROLE_TOUR_LEADER;
            abort_unless($role === User::ROLE_TOUR_LEADER, 422,
                'Akun Owner hanya OwnerBarokah. Tour leader lain pakai role Tour Leader.');
            $name = trim((string) ($data['name'] ?? ''));
            if ($name === '') {
                return [null, ['name' => 'Nama wajib diisi.']];
            }
            if (User::whereRaw('LOWER(TRIM(username)) = ?',
                [strtolower($username)])->exists()) {
                return [null, [
                    'username' => 'Akun '.$username.' sudah ada, tidak ditimpa.',
                ]];
            }
        }

        $allowedInitial = $spec
            ? User::allowedInitialPassword($username) : null;
        if ($allowInitialPassword && $spec && $request->boolean('use_initial_password')) {
            $password = $allowedInitial;
        } else {
            $password = (string) ($data['password'] ?? '');
            $isAllowedInitial = $allowInitialPassword
                && $allowedInitial !== null
                && hash_equals($allowedInitial, $password);
            if (! $isAllowedInitial) {
                if ($allowedInitial !== null
                    && hash_equals($allowedInitial, $password)) {
                    return [null, [
                        'password' => 'Password awal tidak boleh pola yang mudah ditebak dari username. Buat password awal sendiri minimal 8 karakter.',
                    ]];
                }
                if (mb_strlen($password) < 8) {
                    return [null, [
                        'password' => 'Password awal minimal 8 karakter.',
                    ]];
                }
                if (strtolower($password) === strtolower($username)) {
                    return [null, [
                        'password' => 'Password awal tidak boleh sama dengan username.',
                    ]];
                }
            }
        }

        $user = User::create([
            'name' => $name,
            'username' => $username,
            // Tanpa email: alamat internal unik turunan username,
            // tidak ditampilkan dan tidak dikirimi apa pun.
            'email' => strtolower($username).'@barokah.local',
            'role' => $role,
            'password' => Hash::make($password),
            'must_change_password' => true,
        ]);
        AuditLog::record('account.permanent_created',
            'Akun permanen '.$username.' ('.$user->roleLabel()
            .') dibuat dari Pantau; wajib ganti password pada login pertama.',
            $user, $request->user());

        return [$user, []];
    }

    /**
     * Rapikan username akun permanen lama ke bentuk persis
     * (pakrizal -> OwnerBarokah, risman -> Risman, dst)
     * tanpa menghapus/membuat akun baru. Sesi + token akun
     * itu dicabut (kecuali sesi admin yang sedang jalan
     * bila merapikan akun sendiri).
     */
    public function renamePermanentAccount(Request $request, User $user): RedirectResponse
    {
        $message = $this->renamePermanentAccountCore($request, $user);

        return back()->with('success', $message);
    }

    /** Sama untuk web dan API, tanpa membutuhkan session pada API. */
    protected function renamePermanentAccountCore(Request $request, User $user): string
    {
        abort_unless($request->user()->canManageField(), 403);

        return DB::transaction(function () use ($request, $user) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $spec = User::permanentAccount((string) $user->username);
            abort_unless($spec !== null, 422,
                'Akun itu bukan akun permanen OwnerBarokah/Risman/Asep/Sahrul.');
            $canonical = $spec['username'];
            if ($user->username === $canonical) {
                return 'Username '.$canonical.' sudah persis.';
            }
            $taken = User::whereKeyNot($user->id)
                ->whereRaw('LOWER(TRIM(username)) = ?', [strtolower($canonical)])
                ->exists();
            abort_if($taken, 422,
                'Username '.$canonical.' sudah dipakai akun lain; '
                .'periksa dulu, jangan sampai dobel.');

            $old = $user->username;
            $update = [
                'username' => $canonical,
                'name' => $spec['name'],
                'role' => $spec['role'],
            ];
            $newEmail = strtolower($canonical).'@barokah.local';
            if (str_ends_with(strtolower((string) $user->email), '@barokah.local')
                && ! User::whereKeyNot($user->id)
                    ->whereRaw('LOWER(TRIM(email)) = ?', [$newEmail])->exists()) {
                $update['email'] = $newEmail;
            }
            $user->update($update);
            $user->apiTokens()->delete();
            $user->revokeOtherWebSessions(
                $user->id === $request->user()->id && $request->hasSession()
                    ? $request->session()->getId() : null);
            AuditLog::record('account.permanent_renamed',
                'Username akun permanen dirapikan dari '.$old.' ke '
                .$canonical.'; sesi dan token dicabut.',
                $user, $request->user(), strict: true);

            return 'Username dirapikan: '.$old.' sekarang '.$canonical
                .' (login tetap case-insensitive).';
        });
    }

    /**
     * Reset password awal akun permanen owner/tour leader oleh admin.
     * Password baru diinput admin, tanpa password bawaan.
     */
    public function resetAccountPassword(Request $request, User $user): RedirectResponse
    {
        $message = $this->resetAccountPasswordCore($request, $user);

        return back()->with('success', $message);
    }

    protected function resetAccountPasswordCore(Request $request, User $user): string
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
            throw ValidationException::withMessages([
                'password' => 'Password awal tidak boleh sama dengan username.',
            ]);
        }

        DB::transaction(function () use ($user, $request, $data) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->isOwner() || $user->isTourLeader(), 422,
                'Reset dari Pantau hanya untuk akun Owner/Tour Leader.');
            if (strtolower($data['password']) === strtolower((string) $user->username)) {
                throw ValidationException::withMessages([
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
                $user, $request->user(), strict: true);
        });

        return 'Password awal '.$user->username.' direset. Sampaikan langsung ke '
            .'orangnya; dia wajib menggantinya pada login berikutnya.';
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
