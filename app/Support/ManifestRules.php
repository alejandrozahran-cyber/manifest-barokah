<?php

namespace App\Support;

use App\Models\Participant;
use App\Models\Trip;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Aturan bisnis manifest yang sama untuk web + API:
 * format WhatsApp, batas pax/nama, kuota kursi, duplikat peserta.
 */
class ManifestRules
{
    public const MAX_PAX = 100;

    public const MAX_NAME = 150;

    /**
     * Normalisasi nomor WA Indonesia ke bentuk 08xxxxxxxxxx.
     * Prefix internasional 0062 (ketikan form yang umum) sama
     * dengan +62: tanpa ini nomor tersimpan mentah "0062..." dan
     * link wa.me-nya rusak (jadi 620062...).
     */
    public static function normalizeWhatsapp(?string $number): string
    {
        $digits = preg_replace('/\D+/', '', (string) $number);
        if (str_starts_with($digits, '0062')) {
            $digits = '0'.substr($digits, 4);
        } elseif (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits;
    }

    /**
     * Nomor untuk link wa.me (format internasional tanpa +):
     * 08... -> 628..., +62/62... -> 62..., dan data lama yang
     * tersimpan mentah 0062... -> 62... (bukan 620062...).
     * String kosong bila tidak ada digit.
     */
    public static function whatsappInternational(?string $number): string
    {
        $digits = preg_replace('/\D+/', '', (string) $number);
        if (str_starts_with($digits, '0062')) {
            return substr($digits, 2);
        }
        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        return $digits;
    }

    /** Nomor WA valid: 08 + 7-13 digit (total 9-15 digit), boleh +62/spasi/strip. */
    public static function whatsappValid(?string $number): bool
    {
        $raw = trim((string) $number);
        if ($raw === '' || preg_match('/^\+?[0-9\s\-()]+$/', $raw) !== 1) {
            return false;
        }

        return preg_match('/^0\d{8,14}$/', self::normalizeWhatsapp($raw)) === 1;
    }

    /** Aturan validasi field whatsapp (web + API + import manual). */
    public static function whatsappRules(): array
    {
        return [
            'required', 'string', 'max:20',
            function (string $attribute, mixed $value, \Closure $fail) {
                if (! self::whatsappValid(is_string($value) ? $value : null)) {
                    $fail('Nomor WhatsApp tidak valid. Gunakan format 08xxxxxxxxxx (9-15 digit).');
                }
            },
        ];
    }

    /**
     * Aturan tanggal ketat: 'date' bawaan menerima 31 Feb (digeser
     * strtotime ke Maret). Closure ini menolak tanggal kalender yang
     * tidak ada untuk format Y-m-d (boleh diikuti jam).
     */
    public static function strictDate(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if ($value === null || $value === '') {
                return;
            }
            // Hanya format Y-m-d yang dicek kalendernya di sini;
            // format lain tetap dinilai rule 'date'/'date_format'.
            if (is_string($value)
                && preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ].*)?$/', trim($value), $m) === 1
                && ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                $fail('Tanggal tidak valid (periksa hari/bulan, mis. 31 Februari tidak ada).');
            }
        };
    }

    /** Aturan qty desimal eksak: tolak .5, +5, 1e2 (422, bukan 500). */
    public static function decimalQty(string $minRule = 'gt:0', int $max = 1000000): array
    {
        return ['numeric', $minRule, 'max:'.$max, 'decimal:0,2',
            'regex:/^\d+(\.\d{1,2})?$/'];
    }

    /** Aturan validasi data peserta (tambah/edit, web + API). */
    public static function participantRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.self::MAX_NAME],
            'whatsapp' => self::whatsappRules(),
            'pax' => ['required', 'integer', 'min:1', 'max:'.self::MAX_PAX],
            'meeting_point' => ['nullable', 'string', 'max:255'],
            'lead_source' => ['nullable', Rule::in(Participant::LEAD_SOURCES)],
        ];
    }

    /** Kursi terpakai peserta aktif (refund & sampah tidak dihitung). */
    public static function seatsTaken(int $tripId, ?int $excludeParticipantId = null): int
    {
        return (int) Participant::query()
            ->where('trip_id', $tripId)
            ->where(fn ($q) => $q->whereNull('booking_status')->orWhere('booking_status', '!=', 'refund'))
            ->when($excludeParticipantId, fn ($q) => $q->where('id', '!=', $excludeParticipantId))
            ->sum('pax');
    }

    /**
     * Kuota kursi ditegakkan bila kuota diisi (>0): penambahan yang
     * membuat kursi terpakai melebihi kuota ditolak (overbooking).
     * Kuota 0 = belum diatur admin, tidak dibatasi (data lama tetap
     * bisa jalan) — isi kuota trip untuk mengaktifkan batas ini.
     */
    public static function assertQuota(Trip $trip, int $additionalPax, string $field = 'pax', ?int $excludeParticipantId = null): void
    {
        $quota = (int) $trip->seat_quota;
        if ($quota <= 0 || $additionalPax <= 0) {
            return;
        }
        $taken = self::seatsTaken($trip->id, $excludeParticipantId);
        if ($taken + $additionalPax > $quota) {
            throw ValidationException::withMessages([
                $field => 'Kuota kursi trip "'.$trip->name.'" penuh: terpakai '.$taken.' dari '.$quota
                    .' kursi, penambahan '.$additionalPax.' orang melebihi kuota. '
                    .'Naikkan kuota trip dulu bila memang ada kursi tambahan.',
            ]);
        }
    }

    /**
     * Duplikat peserta manual dicegah: nama sama + nomor WA sama di
     * trip yang sama (peserta aktif). Nomor WA sama dengan nama beda
     * BOLEH (rombongan/keluarga satu nomor penanggung jawab), dan
     * peserta refund lama tidak memblokir pendaftaran ulang.
     */
    public static function assertNoExactDuplicate(int $tripId, string $name, string $whatsapp, ?int $excludeParticipantId = null): void
    {
        $normWa = self::normalizeWhatsapp($whatsapp);
        $normName = mb_strtolower(trim(preg_replace('/\s+/', ' ', $name)));
        $candidates = Participant::query()
            ->where('trip_id', $tripId)
            ->where(fn ($q) => $q->whereNull('booking_status')->orWhere('booking_status', '!=', 'refund'))
            ->when($excludeParticipantId, fn ($q) => $q->where('id', '!=', $excludeParticipantId))
            ->get(['id', 'name', 'whatsapp']);
        foreach ($candidates as $candidate) {
            if (self::normalizeWhatsapp($candidate->whatsapp) === $normWa
                && mb_strtolower(trim(preg_replace('/\s+/', ' ', $candidate->name))) === $normName) {
                throw ValidationException::withMessages([
                    'whatsapp' => 'Peserta "'.$candidate->name.'" dengan nomor WA yang sama sudah ada di trip ini (duplikat). '
                        .'Bila ini rombongan/keluarga lain, gunakan nama penanggung jawab yang berbeda.',
                ]);
            }
        }
    }
}
