<?php

namespace App\Support;

use App\Models\Participant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Dashboard Invoice ala InvoiceTemple: daftar invoice semua peserta
 * dengan status per invoice + laporan ringkasan paid/unpaid/overdue.
 *
 * Satu invoice = satu peserta manifest (nomor invoice acak 11 digit
 * yang sudah ada, format lembar invoice tidak berubah). Status:
 *  - lunas   : sudah dibayar >= total tagihan
 *  - overdue : masih ada sisa dan sudah lewat jatuh tempo pelunasan
 *              (H-5 keberangkatan, sesuai terms invoice)
 *  - dp      : sudah bayar sebagian, belum jatuh tempo
 *  - belum   : belum DP sama sekali, belum jatuh tempo
 * Peserta refund dikeluarkan dari dashboard (bukan tagihan aktif).
 */
class InvoiceDashboard
{
    public const STATUSES = ['lunas', 'dp', 'belum', 'overdue'];

    public const LABELS = [
        'lunas' => 'Lunas',
        'dp' => 'Sudah DP',
        'belum' => 'Belum DP',
        'overdue' => 'Overdue',
    ];

    /** Jatuh tempo pelunasan: 5 hari sebelum keberangkatan (H-5). */
    public static function dueDate(Participant $participant): Carbon
    {
        return Carbon::parse($participant->trip->departure_date->toDateString())->subDays(5);
    }

    public static function statusOf(Participant $participant, ?Carbon $today = null): string
    {
        $today ??= now()->startOfDay();
        if ($participant->balance() <= 0) {
            return 'lunas';
        }
        if ($today->gt(self::dueDate($participant))) {
            return 'overdue';
        }

        return $participant->totalPaid() > 0 ? 'dp' : 'belum';
    }

    /**
     * Semua baris invoice (peserta aktif), sudah terurut:
     * overdue dulu, lalu belum DP, DP, lunas terakhir; di dalam grup
     * yang sama keberangkatan terdekat dulu.
     *
     * @return Collection<int, array{participant: Participant, status: string, label: string, total: int, paid: int, balance: int, due_date: Carbon, days_left: int}>
     */
    public static function rows(?int $tripId = null): Collection
    {
        $today = now()->startOfDay();
        $priority = ['overdue' => 0, 'belum' => 1, 'dp' => 2, 'lunas' => 3];

        return Participant::query()
            ->with('trip', 'payments')
            ->where(fn ($q) => $q->whereNull('booking_status')->orWhere('booking_status', '!=', 'refund'))
            ->when($tripId, fn ($q) => $q->where('trip_id', $tripId))
            ->get()
            ->map(function (Participant $p) use ($today) {
                $status = self::statusOf($p, $today);

                return [
                    'participant' => $p,
                    'status' => $status,
                    'label' => self::LABELS[$status],
                    'total' => $p->totalDue(),
                    'paid' => $p->totalPaid(),
                    'balance' => $p->balance(),
                    'due_date' => self::dueDate($p),
                    'days_left' => (int) $today->diffInDays(Carbon::parse($p->trip->departure_date->toDateString()), false),
                ];
            })
            ->sortBy(fn (array $row) => [$priority[$row['status']], $row['participant']->trip->departure_date->timestamp, $row['participant']->id])
            ->values();
    }

    /** Filter daftar: status, pencarian nama/nomor invoice/WA/trip. */
    public static function filter(Collection $rows, ?string $status, ?string $search): Collection
    {
        if ($status && in_array($status, self::STATUSES, true)) {
            $rows = $rows->where('status', $status);
        }
        $search = trim((string) $search);
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(function (array $row) use ($needle) {
                $p = $row['participant'];

                return str_contains(mb_strtolower($p->name), $needle)
                    || str_contains((string) $p->invoice_no, $needle)
                    || str_contains(preg_replace('/\D+/', '', $p->whatsapp), preg_replace('/\D+/', '', $needle) ?: "\0")
                    || str_contains(mb_strtolower($p->trip->name), $needle);
            });
        }

        return $rows->values();
    }

    /**
     * Laporan ringkasan ala InvoiceTemple (paid / unpaid / overdue).
     * Dihitung dari baris yang diberikan (semua invoice, atau satu trip
     * bila filter trip aktif) — filter status/pencarian tidak mengubahnya.
     */
    public static function summary(Collection $rows): array
    {
        $by = fn (string $status) => $rows->where('status', $status);
        $sum = fn (Collection $group, string $key) => (int) $group->sum($key);

        return [
            'total_count' => $rows->count(),
            'total_bill' => $sum($rows, 'total'),
            'money_in' => $sum($rows, 'paid'),
            'outstanding' => $sum($rows, 'balance'),
            'lunas_count' => $by('lunas')->count(),
            'lunas_amount' => $sum($by('lunas'), 'total'),
            'dp_count' => $by('dp')->count(),
            'dp_paid' => $sum($by('dp'), 'paid'),
            'dp_balance' => $sum($by('dp'), 'balance'),
            'belum_count' => $by('belum')->count(),
            'belum_balance' => $sum($by('belum'), 'balance'),
            'overdue_count' => $by('overdue')->count(),
            'overdue_balance' => $sum($by('overdue'), 'balance'),
            // Belum lunas = DP sebagian + belum DP + overdue.
            'unpaid_count' => $rows->where('status', '!=', 'lunas')->count(),
            'unpaid_balance' => $sum($rows->where('status', '!=', 'lunas'), 'balance'),
        ];
    }

    /** Bentuk JSON satu baris invoice untuk API/Flutter. */
    public static function rowArray(array $row): array
    {
        $p = $row['participant'];

        return [
            'participant_id' => $p->id,
            'trip_id' => $p->trip_id,
            'invoice_number' => $p->invoice_no,
            'invoice_issued' => $p->invoice_no !== null,
            'name' => $p->name,
            'whatsapp' => $p->whatsapp,
            'pax' => (int) $p->pax,
            'trip_name' => $p->trip->name,
            'departure_date' => $p->trip->departure_date->toDateString(),
            'due_date' => $row['due_date']->toDateString(),
            'days_left' => $row['days_left'],
            'status' => $row['status'],
            'status_label' => $row['label'],
            'total_due' => $row['total'],
            'total_paid' => $row['paid'],
            'balance' => $row['balance'],
            'invoice_link' => $p->invoiceLink(),
            'billing_link' => $row['balance'] > 0
                ? $p->billingLink($row['days_left'] >= 0 ? $row['days_left'] : null)
                : null,
        ];
    }
}
