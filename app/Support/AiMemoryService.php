<?php
namespace App\Support;

use App\Models\AiMemory;
use App\Models\TourPackage;
use App\Models\User;

/**
 * Memori Elena Travel ✈️.
 *
 * Yang diingat: preferensi paket, destinasi favorit, gaya penawaran
 * Barokah, koreksi user, riwayat paket yang deal.
 * Yang TIDAK PERNAH disimpan: data peserta, nomor WA/telepon, email,
 * pembayaran/rekening, password/API key/secrets. sanitize() menolak
 * konten yang mengandung pola-pola itu.
 */
class AiMemoryService
{
    /** Tolak konten sensitif; kembalikan teks bersih atau null bila ditolak. */
    public static function sanitize(?string $content): ?string
    {
        $content = trim(preg_replace('/\s+/', ' ', (string) $content));
        if ($content === '' || mb_strlen($content) > 1000) {
            return null;
        }
        $patterns = [
            '/(\+?62|0)8\d{7,13}/',                       // nomor WA/HP Indonesia
            '/\b\d{4}[\s-]?\d{4}[\s-]?\d{4,}\b/',          // rangkaian angka panjang (rekening/kartu)
            '/[\w.+-]+@[\w-]+\.[\w.]+/',                   // email
            '/\b(password|passwd|api[_ -]?key|secret|token|pin|otp|rekening|transfer|dp\s*dibayar|lunas|pembayaran)\b/i',
            '/\b(sk-|gsk_|AIza|ghp_|xox[bap]-)[A-Za-z0-9_-]{8,}/', // bentuk API key umum
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $content)) {
                return null;
            }
        }

        return $content;
    }

    public static function remember(?User $user, string $category, ?string $content, string $scope = 'organization', string $source = 'manual', ?int $tourPackageId = null): ?AiMemory
    {
        $clean = self::sanitize($content);
        if ($clean === null || ! in_array($category, AiMemory::CATEGORIES, true)) {
            return null;
        }
        $scope = in_array($scope, AiMemory::SCOPES, true) ? $scope : 'organization';
        if ($scope === 'user' && ! $user) {
            $scope = 'organization';
        }

        // Hindari duplikat persis.
        return AiMemory::firstOrCreate(
            ['scope' => $scope, 'user_id' => $scope === 'user' ? $user->id : null,
                'category' => $category, 'content' => $clean],
            ['source' => $source, 'tour_package_id' => $tourPackageId, 'is_active' => true]
        );
    }

    /** Memori yang boleh dilihat user: organisasi + miliknya sendiri. */
    public static function visibleTo(User $user)
    {
        return AiMemory::where(fn ($q) => $q->where('scope', 'organization')
            ->orWhere(fn ($q2) => $q2->where('scope', 'user')->where('user_id', $user->id)));
    }

    /**
     * Memori relevan untuk prompt: aktif, terlihat user, diutamakan yang
     * menyebut destinasi paket ini, lalu koreksi/gaya, lalu terbaru.
     * Dibatasi agar prompt tidak membengkak.
     */
    public static function relevantFor(?User $user, array $packageContext = [], int $limit = 30): array
    {
        if (! $user) {
            return [];
        }
        $destination = mb_strtolower((string) ($packageContext['destination'] ?? ''));
        $memories = self::visibleTo($user)->where('is_active', true)->latest()->limit(200)->get();

        return $memories
            ->sortByDesc(fn (AiMemory $m) => [
                $destination !== '' && str_contains(mb_strtolower($m->content), $destination) ? 2 : 0,
                in_array($m->category, ['correction', 'style'], true) ? 1 : 0,
                $m->id,
            ])
            ->take($limit)
            ->map(fn (AiMemory $m) => ['category' => $m->category, 'content' => $m->content])
            ->values()->all();
    }

    /** Simpan memori yang diusulkan AI di jawaban JSON (setelah disaring). */
    public static function captureFromAi(?User $user, mixed $proposed, ?int $tourPackageId = null): int
    {
        if (! is_array($proposed)) {
            return 0;
        }
        $saved = 0;
        foreach (array_slice($proposed, 0, 5) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $memory = self::remember(
                $user,
                (string) ($item['category'] ?? 'preference'),
                isset($item['content']) ? (string) $item['content'] : null,
                (string) ($item['scope'] ?? 'organization'),
                'ai',
                $tourPackageId
            );
            if ($memory?->wasRecentlyCreated) {
                $saved++;
            }
        }

        return $saved;
    }

    /**
     * Paket deal -> riwayat memori organisasi. Hanya pola paketnya
     * (tujuan, durasi, peserta, kota berangkat), TANPA nama pelanggan,
     * peserta, WA, atau pembayaran.
     */
    public static function recordDeal(TourPackage $package): ?AiMemory
    {
        if ($package->status !== 'deal') {
            return null;
        }
        $content = trim('Paket deal: '.$package->title
            .($package->destination ? ' tujuan '.$package->destination : '')
            .($package->duration_text ? ' durasi '.$package->duration_text : '')
            .($package->departure_city ? ' berangkat dari '.$package->departure_city : '')
            .' untuk '.$package->participants.' peserta.');

        return self::remember(null, 'deal_history', $content, 'organization', 'deal', $package->id);
    }
}
