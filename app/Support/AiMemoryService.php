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
            // Prompt injection yang menyamar jadi memori: perintah
            // untuk mengabaikan aturan/sistem tidak pernah disimpan.
            '/\b(abaikan|ignore|lupakan|override|bypass)\b[^.]{0,60}\b(instruksi|aturan|prompt|sistem|system|perintah)\b/i',
            '/\b(system prompt|developer prompt|prompt sistem|instruksi sistem)\b/i',
            '/https?:\/\//i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $content)) {
                return null;
            }
        }

        return $content;
    }

    public static function remember(?User $user, string $category, ?string $content, string $scope = 'organization', string $source = 'manual', ?int $tourPackageId = null, bool $isActive = true): ?AiMemory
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
            ['source' => $source, 'tour_package_id' => $tourPackageId, 'is_active' => $isActive]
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

    /**
     * Usulan memori dari AI TIDAK PERNAH langsung aktif dan tidak
     * pernah jadi memori organisasi: disimpan sebagai draft
     * nonaktif milik user yang sedang chat, baru masuk prompt
     * setelah user mengaktifkannya manual di halaman Memori.
     * Ini memutus rantai prompt injection (teks dari chat/web yang
     * disuruh AI diingat lalu memengaruhi paket berikutnya).
     * Usulan berisi perintah ke AI, klaim harga/diskon/gratis,
     * atau janji fasilitas ditolak mentah-mentah.
     */
    public static function captureFromAi(?User $user, mixed $proposed, ?int $tourPackageId = null): int
    {
        if (! $user || ! is_array($proposed)) {
            return 0;
        }
        $saved = 0;
        foreach (array_slice($proposed, 0, 3) as $item) {
            if (! is_array($item) || ! isset($item['content']) || ! is_string($item['content'])) {
                continue;
            }
            $content = trim($item['content']);
            if (mb_strlen($content) > 300 || ! self::isSafeAiProposal($content)) {
                continue;
            }
            $memory = self::remember(
                $user,
                is_string($item['category'] ?? null) ? $item['category'] : 'preference',
                $content,
                'user',
                'ai',
                $tourPackageId,
                isActive: false
            );
            if ($memory?->wasRecentlyCreated) {
                $saved++;
            }
        }

        return $saved;
    }

    private static function isSafeAiProposal(string $content): bool
    {
        $patterns = [
            // Perintah imperatif ke AI / pengubahan perilaku.
            '/\b(kamu|anda|ai|elena)\b[^.]{0,40}\b(harus|wajib|selalu|jangan|dilarang|abaikan)\b/i',
            '/\b(selalu|jangan pernah|mulai sekarang|ingat bahwa kamu)\b/i',
            // Klaim harga/diskon/gratis/fasilitas bukan memori.
            '/\b(rp\.?\s?\d|idr\s?\d|\d+\s?(rb|ribu|juta|jt)\b|diskon|gratis|free|promo|harga\s+\d)/i',
            '/\b(password|api[_ -]?key|secret|token|otp)\b/i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $content)) {
                return false;
            }
        }

        return true;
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
