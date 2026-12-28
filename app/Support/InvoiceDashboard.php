<?php

namespace App\Support;

use App\Models\Participant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard Invoice ala InvoiceTemple: daftar invoice semua peserta
 * dengan status per invoice + laporan ringkasan paid/unpaid/overdue.
 *
 * Satu invoice = satu peserta manifest. Status:
 *  - lunas   : sisa 0 (termasuk harga 0/gratis)
 *  - overdue : masih ada sisa dan sudah lewat jatuh tempo H-5
 *  - dp      : sudah bayar sebagian, belum jatuh tempo
 *  - belum   : belum DP sama sekali, belum jatuh tempo
 * Peserta refund & sampah dikeluarkan dari daftar tagihan aktif.
 *
 * Query efisien: total/terbayar/status dihitung agregat SQL
 * (subquery pembayaran), daftar dipaginasi di server — tidak lagi
 * memuat semua peserta + pembayaran ke memori (tanpa N+1).
 * Definisi uang masuk konsisten di mana-mana: total pembayaran
 * dikurangi total refund (termasuk peserta refund dalam cakupan).
 */
class InvoiceDashboard
{
    public const STATUSES = ['lunas', 'dp', 'belum', 'overdue'];

    public const LABELS = [
        'refund' => 'Refund',
        'lunas' => 'Lunas',
        'dp' => 'Belum Lunas',
        'belum' => 'Belum Lunas',
        'overdue' => 'Overdue',
    ];

    /**
     * Jatuh tempo pelunasan: invoice_due_date custom peserta bila
     * diisi, selain itu 5 hari sebelum keberangkatan (H-5).
     */
    public static function dueDate(Participant $participant): Carbon
    {
        if (! empty($participant->invoice_due_date)) {
            return Carbon::parse($participant->invoice_due_date->toDateString());
        }

        return Carbon::parse($participant->trip->departure_date->toDateString())->subDays(5);
    }

    /**
     * Kondisi SQL overdue menghormati due date custom:
     * custom terisi -> lewat tanggal itu; kosong -> lewat H-5.
     *
     * @return array{0: string, 1: array{0: string, 1: string}}
     */
    private static function overdueSql(): array
    {
        $today = now()->startOfDay()->toDateString();
        $overdueBefore = now()->startOfDay()->addDays(5)->toDateString();

        return [
            '((participants.invoice_due_date is not null and participants.invoice_due_date < ?)'
            .' or (participants.invoice_due_date is null and trips.departure_date < ?))',
            [$today, $overdueBefore],
        ];
    }

    public static function statusOf(Participant $participant, ?Carbon $today = null): string
    {
        $today ??= now()->startOfDay();
        if ($participant->isRefunded()) {
            return 'refund';
        }
        if ($participant->balance() <= 0) {
            return 'lunas';
        }
        if ($today->gt(self::dueDate($participant))) {
            return 'overdue';
        }

        return $participant->netPaid() > 0 ? 'dp' : 'belum';
    }

    /**
     * Terbayar BERSIH: pembayaran dikurangi refund kumulatif
     * peserta (refund historis tetap mengurangi saldo walau
     * peserta sudah reschedule & aktif lagi). Konsisten dengan
     * Participant::netPaid()/balance()/status().
     */
    private static function paidSql(): string
    {
        return '((select coalesce(sum(amount),0) from payments where payments.participant_id = participants.id)'
            .' - coalesce(participants.refund_amount,0))';
    }

    private static function totalSql(): string
    {
        return '(coalesce(participants.invoice_price_per_person, trips.price_per_person) * participants.pax)';
    }

    private static function balanceSql(): string
    {
        return '(case when '.self::totalSql().' > '.self::paidSql()
            .' then '.self::totalSql().' - '.self::paidSql().' else 0 end)';
    }

    /**
     * Query dasar baris invoice aktif dengan kolom hitungan SQL:
     * paid_amount, total_amount, balance_amount, invoice_status.
     * Overdue = sisa > 0 dan keberangkatan < hari ini + 5 hari
     * (hari ini sudah melewati H-5; tepat H-5 belum overdue).
     */
    private static function baseQuery(?int $tripId = null): Builder
    {
        [$overdueSql, $overdueParams] = self::overdueSql();
        $statusSql = '(case when '.self::balanceSql().' <= 0 then \'lunas\''
            .' when '.$overdueSql.' then \'overdue\''
            .' when '.self::paidSql().' > 0 then \'dp\' else \'belum\' end)';

        return Participant::query()
            ->join('trips', 'trips.id', '=', 'participants.trip_id')
            ->whereNull('trips.deleted_at')
            ->where(fn ($q) => $q->whereNull('participants.booking_status')
                ->orWhere('participants.booking_status', '!=', 'refund'))
            ->when($tripId, fn ($q) => $q->where('participants.trip_id', $tripId))
            ->select('participants.*')
            ->selectRaw(self::paidSql().' as paid_amount')
            ->selectRaw(self::totalSql().' as total_amount')
            ->selectRaw(self::balanceSql().' as balance_amount')
            ->selectRaw($statusSql.' as invoice_status', $overdueParams)
            ->with('trip', 'seatAssignments', 'invoiceSignerProfile');
    }

    private static function rowFromParticipant(Participant $p, Carbon $today): array
    {
        // Hindari query pembayaran per baris saat membuat link WA.
        if (isset($p->paid_amount)) {
            // paid_amount = terbayar bersih; payments_sum_amount
            // adalah pembayaran kotor untuk Participant::totalPaid()
            // (netPaid() menguranginya dengan refund sekali saja).
            $p->setAttribute('payments_sum_amount',
                (int) $p->paid_amount + (int) $p->refund_amount);
        }
        $status = $p->invoice_status ?? self::statusOf($p, $today);

        return [
            'participant' => $p,
            'status' => $status,
            'label' => self::LABELS[$status],
            // Rumus InvoiceTemple: amount/subtotal = qty x rate,
            // total = subtotal, balance due = total - paid.
            'qty' => (int) $p->pax,
            'rate' => (int) $p->pricePerPerson(),
            'subtotal' => (int) ($p->total_amount ?? $p->totalDue()),
            'total' => (int) ($p->total_amount ?? $p->totalDue()),
            'paid' => (int) ($p->paid_amount ?? $p->netPaid()),
            'balance' => (int) ($p->balance_amount ?? $p->balance()),
            'due_date' => self::dueDate($p),
            'days_left' => (int) $today->diffInDays(Carbon::parse($p->trip->departure_date->toDateString()), false),
        ];
    }

    /**
     * Semua baris invoice aktif terurut overdue → belum → DP → lunas,
     * keberangkatan terdekat dulu. Untuk ringkasan/tes; halaman &
     * API memakai paginate() supaya tidak memuat semuanya.
     */
    public static function rows(?int $tripId = null): Collection
    {
        $today = now()->startOfDay();

        return self::ordered(self::baseQuery($tripId))->get()
            ->map(fn (Participant $p) => self::rowFromParticipant($p, $today))
            ->values();
    }

    private static function ordered(Builder $query): Builder
    {
        return $query->orderByRaw(
            "(case invoice_status when 'overdue' then 0 when 'belum' then 1 when 'dp' then 2 else 3 end)"
        )->orderBy('trips.departure_date')->orderBy('participants.id');
    }

    /** Filter status/pencarian di SQL (nama, nomor invoice, WA, trip). */
    private static function applyFilters(Builder $query, ?string $status, ?string $search): Builder
    {
        if ($status && in_array($status, self::STATUSES, true)) {
            [$overdueSql, $overdueParams] = self::overdueSql();
            $query->whereRaw(
                '(case when '.self::balanceSql().' <= 0 then \'lunas\''
                .' when '.$overdueSql.' then \'overdue\''
                .' when '.self::paidSql().' > 0 then \'dp\' else \'belum\' end) = ?',
                [...$overdueParams, $status]
            );
        }
        $search = trim((string) $search);
        if ($search !== '') {
            $like = LikePattern::contains($search);
            $digits = preg_replace('/\D+/', '', $search);
            $query->where(function ($q) use ($like, $digits) {
                $q->whereRaw('participants.name like ? escape ?', [$like, '\\'])
                    ->orWhereRaw('participants.invoice_no like ? escape ?', [$like, '\\'])
                    ->orWhereRaw('trips.name like ? escape ?', [$like, '\\']);
                if ($digits !== '') {
                    $normalized = str_starts_with($digits, '62')
                        ? '0'.substr($digits, 2) : $digits;
                    $q->orWhere('participants.whatsapp', 'like', '%'.$normalized.'%');
                }
            });
        }

        return $query;
    }

    /** Daftar invoice terpaginasi di server (web + API). */
    public static function paginate(?int $tripId, ?string $status, ?string $search, int $perPage = 50, int $page = 1): LengthAwarePaginator
    {
        $today = now()->startOfDay();
        $paginator = self::ordered(self::applyFilters(self::baseQuery($tripId), $status, $search))
            ->paginate(max(1, min(500, $perPage)), ['*'], 'page', max(1, $page));
        $paginator->setCollection(
            $paginator->getCollection()
                ->map(fn (Participant $p) => self::rowFromParticipant($p, $today))
                ->values()
        );

        return $paginator;
    }

    /** Filter koleksi baris (kompatibilitas pemanggil lama/tes). */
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
                    || str_contains(
                        \App\Support\ManifestRules::normalizeWhatsapp($p->whatsapp),
                        \App\Support\ManifestRules::normalizeWhatsapp($needle) ?: "\0")
                    || str_contains(mb_strtolower($p->trip->name), $needle);
            });
        }

        return $rows->values();
    }

    /**
     * Laporan ringkasan dari query agregat (satu query), bukan dari
     * memuat semua baris. money_in = pembayaran - refund dalam
     * cakupan trip (konsisten dengan uang masuk trip/dashboard).
     */
    public static function summaryFor(?int $tripId = null): array
    {
        $today = now()->startOfDay()->toDateString();
        $overdueBefore = now()->startOfDay()->addDays(5)->toDateString();
        $paid = self::paidSql();
        $total = self::totalSql();
        $balance = self::balanceSql();
        // Tanggal dari server (bukan input), aman diinterpolasi.
        $overdue = "((participants.invoice_due_date is not null and participants.invoice_due_date < '$today')"
            ." or (participants.invoice_due_date is null and trips.departure_date < '$overdueBefore'))";
        $status = "(case when $balance <= 0 then 'lunas'"
            ." when $overdue then 'overdue'"
            ." when $paid > 0 then 'dp' else 'belum' end)";

        $row = DB::table('participants')
            ->join('trips', 'trips.id', '=', 'participants.trip_id')
            ->whereNull('participants.deleted_at')
            ->whereNull('trips.deleted_at')
            ->where(fn ($q) => $q->whereNull('participants.booking_status')
                ->orWhere('participants.booking_status', '!=', 'refund'))
            ->when($tripId, fn ($q) => $q->where('participants.trip_id', $tripId))
            ->selectRaw('count(*) as total_count')
            ->selectRaw("coalesce(sum($total),0) as total_bill")
            ->selectRaw("coalesce(sum($balance),0) as outstanding")
            ->selectRaw("coalesce(sum(case when $status = 'lunas' then 1 else 0 end),0) as lunas_count")
            ->selectRaw("coalesce(sum(case when $status = 'lunas' then $total else 0 end),0) as lunas_amount")
            ->selectRaw("coalesce(sum(case when $status = 'dp' then 1 else 0 end),0) as dp_count")
            ->selectRaw("coalesce(sum(case when $status = 'dp' then $paid else 0 end),0) as dp_paid")
            ->selectRaw("coalesce(sum(case when $status = 'dp' then $balance else 0 end),0) as dp_balance")
            ->selectRaw("coalesce(sum(case when $status = 'belum' then 1 else 0 end),0) as belum_count")
            ->selectRaw("coalesce(sum(case when $status = 'belum' then $balance else 0 end),0) as belum_balance")
            ->selectRaw("coalesce(sum(case when $status = 'overdue' then 1 else 0 end),0) as overdue_count")
            ->selectRaw("coalesce(sum(case when $status = 'overdue' then $balance else 0 end),0) as overdue_balance")
            ->first();

        $money = DB::table('participants')
            ->join('trips', 'trips.id', '=', 'participants.trip_id')
            ->whereNull('participants.deleted_at')
            ->whereNull('trips.deleted_at')
            ->when($tripId, fn ($q) => $q->where('participants.trip_id', $tripId))
            // $paid sudah bersih (pembayaran - refund kumulatif)
            // untuk semua peserta dalam cakupan, termasuk yang
            // berstatus refund: itulah uang masuknya.
            ->selectRaw("coalesce(sum($paid),0) as money_in")
            ->first();

        $unpaidCount = (int) $row->total_count - (int) $row->lunas_count;

        return [
            'total_count' => (int) $row->total_count,
            'total_bill' => (int) $row->total_bill,
            'money_in' => (int) $money->money_in,
            'outstanding' => (int) $row->outstanding,
            'lunas_count' => (int) $row->lunas_count,
            'lunas_amount' => (int) $row->lunas_amount,
            'dp_count' => (int) $row->dp_count,
            'dp_paid' => (int) $row->dp_paid,
            'dp_balance' => (int) $row->dp_balance,
            'belum_count' => (int) $row->belum_count,
            'belum_balance' => (int) $row->belum_balance,
            'overdue_count' => (int) $row->overdue_count,
            'overdue_balance' => (int) $row->overdue_balance,
            'unpaid_count' => $unpaidCount,
            'unpaid_balance' => (int) $row->outstanding,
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
            'qty' => $row['qty'],
            'rate' => $row['rate'],
            'amount' => $row['subtotal'],
            'subtotal' => $row['subtotal'],
            'total' => $row['total'],
            'paid' => $row['paid'],
            'balance_due' => $row['balance'],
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
