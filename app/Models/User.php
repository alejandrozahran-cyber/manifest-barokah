<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\ManifestRules;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Fillable(['name', 'username', 'email', 'password', 'must_change_password', 'role', 'photo_path', 'whatsapp', 'experience'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Hanya Digital Marketing (adminzahran). */
    public const ROLE_MARKETING = 'marketing';

    /** Admin (adminsyifa/Teh Syifa), tanpa Digital Marketing.
     *  Nilai role internal tetap 'operasional'; label tampil "Admin". */
    public const ROLE_OPERASIONAL = 'operasional';

    /** Tour leader lapangan: laporan mandiri + sharelock/SOS tanpa penugasan. */
    public const ROLE_TOUR_LEADER = 'tour_leader';

    /** Owner (OwnerBarokah): pantau semua, read-only di luar Pantau. */
    public const ROLE_OWNER = 'owner';

    /**
     * Akun permanen lapangan, username tampil PERSIS seperti
     * keputusan pemilik 29 Des 2026: OwnerBarokah (owner,
     * nama tampil "Owner Barokah"), Risman, Asep, Sahrul
     * (tour leader). Login username case-insensitive, tanpa
     * email. Akun lama berusername kecil (pakrizal untuk
     * owner; risman/asep/sahrul untuk TL) adalah akun yang
     * SAMA: tidak boleh dibuat dobel, admin bisa merapikan
     * username-nya ke bentuk persis dari Pantau (rename,
     * bukan hapus/buat baru).
     *
     * Password awal khusus 4 akun ini ditentukan pemilik dan
     * WAJIB diganti pada login pertama. Nilainya tidak
     * ditulis sebagai literal di repo publik ini: pola
     * resminya diturunkan dari username kanonis (owner =
     * username persis, tour leader = username huruf kecil)
     * dan hanya diterima saat PEMBUATAN akun permanen ini
     * (lihat allowedInitialPassword); password lain, reset
     * admin, dan akun lain tetap aturan kuat biasa.
     *
     * @var array<string, array{name:string, role:string, password_env:string, legacy_username:string}>
     */
    public const PERMANENT_ACCOUNTS = [
        'OwnerBarokah' => ['name' => 'Owner Barokah', 'role' => self::ROLE_OWNER,
            'password_env' => 'PAKRIZAL_PASSWORD',
            'legacy_username' => 'pakrizal'],
        'Risman' => ['name' => 'Risman', 'role' => self::ROLE_TOUR_LEADER,
            'password_env' => 'RISMAN_PASSWORD',
            'legacy_username' => 'risman'],
        'Asep' => ['name' => 'Asep', 'role' => self::ROLE_TOUR_LEADER,
            'password_env' => 'ASEP_PASSWORD',
            'legacy_username' => 'asep'],
        'Sahrul' => ['name' => 'Sahrul', 'role' => self::ROLE_TOUR_LEADER,
            'password_env' => 'SAHRUL_PASSWORD',
            'legacy_username' => 'sahrul'],
    ];

    /**
     * Spesifikasi akun permanen untuk username ini (kanonis
     * maupun alias lama, case-insensitive), bila ada.
     * Hasil selalu membawa 'username' kanonis persis.
     */
    public static function permanentAccount(string $username): ?array
    {
        $needle = strtolower(trim($username));
        foreach (self::PERMANENT_ACCOUNTS as $canonical => $spec) {
            if ($needle === strtolower($canonical)
                || $needle === $spec['legacy_username']) {
                return $spec + ['username' => $canonical];
            }
        }

        return null;
    }

    /**
     * Password awal khusus yang diizinkan pemilik untuk
     * pembuatan 4 akun permanen ini saja, diturunkan dari
     * username kanonis (bukan literal tersimpan). Null
     * untuk username lain.
     */
    public static function allowedInitialPassword(string $username): ?string
    {
        $spec = self::permanentAccount($username);
        if ($spec === null) {
            return null;
        }

        return $spec['role'] === self::ROLE_OWNER
            ? $spec['username']
            : strtolower($spec['username']);
    }

    /** Akun permanen existing untuk username ini, bila ada. */
    public static function findPermanentAccountUser(string $username): ?User
    {
        $spec = self::permanentAccount($username);
        if ($spec === null) {
            return null;
        }
        $candidates = [
            strtolower($spec['username']), $spec['legacy_username'],
        ];

        return static::query()
            ->whereRaw('LOWER(TRIM(username)) IN (?, ?)', $candidates)
            ->orWhereRaw('LOWER(TRIM(email)) IN (?, ?)', [
                $candidates[0].'@barokah.local',
                $spec['legacy_username'].'@barokah.local',
            ])
            ->first();
    }

    /**
     * Role ternormalisasi (trim + huruf kecil), atau null bila
     * kosong/tidak dikenal. Role aneh TIDAK PERNAH dianggap
     * operasional (fail-safe): akun seperti itu tidak dapat akses
     * marketing maupun operasional sampai role-nya diperbaiki admin.
     */
    public function normalizedRole(): ?string
    {
        $role = strtolower(trim((string) ($this->role ?? '')));

        return in_array($role, [self::ROLE_MARKETING, self::ROLE_OPERASIONAL, self::ROLE_TOUR_LEADER, self::ROLE_OWNER], true)
            ? $role
            : null;
    }

    public function hasValidRole(): bool
    {
        return $this->normalizedRole() !== null;
    }

    public function isMarketing(): bool
    {
        return $this->normalizedRole() === self::ROLE_MARKETING;
    }

    public function isOperasional(): bool
    {
        return $this->normalizedRole() === self::ROLE_OPERASIONAL;
    }

    public function isTourLeader(): bool
    {
        return $this->normalizedRole() === self::ROLE_TOUR_LEADER;
    }

    public function isOwner(): bool
    {
        return $this->normalizedRole() === self::ROLE_OWNER;
    }

    /**
     * Boleh membuka halaman Pantau (lokasi live, SOS, laporan):
     * Owner (owner), Teh Syifa (Admin), dan Zahran
     * (marketing) — tiga role berbeda, sama-sama memantau
     * tour leader.
     */
    public function canMonitor(): bool
    {
        return $this->isOwner() || $this->isOperasional() || $this->isMarketing();
    }

    /**
     * Boleh mengelola lapangan dari Pantau (tanggapi SOS,
     * buat/reset/rename akun permanen, penugasan lama,
     * ubah profil tour leader). Marketing hanya memantau.
     */
    public function canManageField(): bool
    {
        return $this->isOwner() || $this->isOperasional();
    }

    /** Foto profil (tour leader), null bila belum ada foto. */
    public function profilePhotoUrl(): ?string
    {
        if (! $this->photo_path || str_contains($this->photo_path, '..')) {
            return null;
        }

        return is_file(public_path($this->photo_path))
            ? asset($this->photo_path) : null;
    }

    /** Link chat WhatsApp profil, null bila nomor belum diisi. */
    public function whatsappUrl(): ?string
    {
        $number = ManifestRules::whatsappInternational($this->whatsapp);

        return $number !== '' ? 'https://wa.me/'.$number : null;
    }

    /**
     * Email untuk ditampilkan: email internal turunan username
     * (@barokah.local, dibuat otomatis saat akun dibuat tanpa
     * email) bukan email asli, jadi tidak ditampilkan.
     */
    public function displayEmail(): ?string
    {
        $email = trim((string) $this->email);

        return $email !== '' && ! str_ends_with(strtolower($email), '@barokah.local')
            ? $email : null;
    }

    /** Trip yang ditugaskan ke tour leader ini. */
    public function assignedTrips(): BelongsToMany
    {
        return $this->belongsToMany(Trip::class, 'trip_tour_leaders')
            ->withTimestamps();
    }

    /** Laporan trip mandiri milik tour leader ini. */
    public function tourLeaderReports(): HasMany
    {
        return $this->hasMany(TourLeaderReport::class);
    }

    /**
     * Beranda sesuai role: Admin mendarat di Dashboard
     * ringkasan (bukan langsung Daftar Trip), marketing di
     * Digital Marketing.
     * Role tidak valid diarahkan ke Ganti Password (route auth tanpa
     * middleware role) supaya tidak redirect loop ke halaman yang
     * juga menolaknya; dari sana bisa logout/ganti password.
     */
    public function homeRouteName(): string
    {
        return match ($this->normalizedRole()) {
            self::ROLE_MARKETING => 'marketing.index',
            self::ROLE_OPERASIONAL => 'dashboard',
            self::ROLE_TOUR_LEADER => 'tour-leader.index',
            self::ROLE_OWNER => 'pantau.index',
            default => 'password.edit',
        };
    }

    public function roleLabel(): string
    {
        return match ($this->normalizedRole()) {
            self::ROLE_MARKETING => 'Digital Marketing',
            self::ROLE_OPERASIONAL => 'Admin',
            self::ROLE_TOUR_LEADER => 'Tour Leader',
            self::ROLE_OWNER => 'Owner',
            default => 'Role tidak valid',
        };
    }

    /** Token API aplikasi Flutter Barokah Manifest. */
    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    /** Token FCM perangkat aplikasi Flutter (push SOS). */
    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    /**
     * Cabut sesi web lain (driver database) + remember-me cookie:
     * dipakai saat ganti password supaya perangkat lain wajib
     * login ulang. Sesi saat ini ($exceptSessionId) dipertahankan.
     */
    public function revokeOtherWebSessions(?string $exceptSessionId = null): int
    {
        $revoked = 0;
        if (Schema::hasTable('sessions')) {
            $revoked = DB::table('sessions')
                ->where('user_id', $this->id)
                ->when($exceptSessionId, fn ($q) => $q->where('id', '!=', $exceptSessionId))
                ->delete();
        }
        $this->forceFill(['remember_token' => null])->save();

        return $revoked;
    }

    /**
     * Email tautan reset sandi (Bahasa Indonesia). Tautan memakai
     * route password.reset dan berlaku 60 menit; jangan pernah
     * meneruskan email ini ke orang lain.
     */
    public function sendPasswordResetNotification($token): void
    {
        $url = url(route('password.reset', [
            'token' => $token, 'email' => $this->email,
        ], false));
        $this->notify(new class($url, $this->name) extends Notification
        {
            public function __construct(private string $url, private string $name) {}

            public function via($notifiable): array
            {
                return ['mail'];
            }

            public function toMail($notifiable): MailMessage
            {
                return (new MailMessage)
                    ->subject('Reset Sandi Barokah Manifest')
                    ->greeting('Halo, '.$this->name.'.')
                    ->line('Kami menerima permintaan reset sandi untuk akun Barokah Manifest kamu.')
                    ->action('Reset Sandi', $this->url)
                    ->line('Tautan ini berlaku 60 menit dan hanya bisa dipakai sekali.')
                    ->line('Kalau kamu tidak meminta reset sandi, abaikan email ini; sandi kamu tidak berubah.')
                    ->salutation('Barokah Tour Indonesia');
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'menu_preferences' => 'array',
        ];
    }
}
