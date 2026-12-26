<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Refund per periode dari riwayat refund aktual
 * (participant_histories type=refund, amount = nominal kejadian
 * itu, created_at = tanggalnya).
 *
 * participants.refund_amount bersifat KUMULATIF dan refunded_at
 * adalah tanggal refund TERAKHIR, jadi menjumlah refund_amount
 * pada bulan refunded_at salah bulan begitu peserta refund dua
 * kali (mis. refund sebagian -> reschedule -> refund lagi):
 * seluruh total historisnya jatuh di bulan terakhir.
 *
 * Data lama tanpa baris history (refund sebelum history dicatat,
 * atau penyesuaian refund_amount saat pembayaran dihapus) tidak
 * hilang: selisih refund_amount terhadap total history bertanggal
 * (residual, bisa negatif untuk penyesuaian turun) diatribusikan
 * ke bulan refunded_at. Total semua bulan dengan begitu tetap
 * rekonsiliasi dengan refund_amount kumulatif.
 *
 * Cakupan sama dengan laporan pemanggilnya: peserta dan trip
 * (trip peserta saat ini) yang masuk Sampah tidak ikut.
 */
class RefundReport
{
    /**
     * Total refund per bulan ('Y-m' => nominal) sejak $from.
     *
     * @return Collection<string,int>
     */
    public static function byMonth(\DateTimeInterface $from): Collection
    {
        $histories = self::historyQuery()
            ->where('participant_histories.created_at', '>=', $from->format('Y-m-d H:i:s'))
            ->groupByRaw('substr(participant_histories.created_at, 1, 7)')
            ->selectRaw('substr(participant_histories.created_at, 1, 7) as bulan,'
                .' sum(participant_histories.amount) as total')
            ->pluck('total', 'bulan');

        $residual = self::residualQuery()
            ->where('participants.refunded_at', '>=', $from->format('Y-m-d H:i:s'))
            ->groupByRaw('substr(participants.refunded_at, 1, 7)')
            ->selectRaw('substr(participants.refunded_at, 1, 7) as bulan,'
                .' sum('.self::residualExpression().') as total')
            ->pluck('total', 'bulan');

        return self::mergeTotals($histories, $residual);
    }

    /**
     * Total refund per lead_source dalam rentang tanggal.
     *
     * @param  string[]  $sources
     * @return Collection<string,int>
     */
    public static function byLeadSource(
        array $sources, \DateTimeInterface $start, \DateTimeInterface $end): Collection
    {
        $histories = self::historyQuery()
            ->whereIn('participants.lead_source', $sources)
            ->whereBetween('participant_histories.created_at', [
                $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'),
            ])
            ->groupBy('participants.lead_source')
            ->selectRaw('participants.lead_source as lead_source,'
                .' sum(participant_histories.amount) as total')
            ->pluck('total', 'lead_source');

        $residual = self::residualQuery()
            ->whereIn('participants.lead_source', $sources)
            ->whereBetween('participants.refunded_at', [
                $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'),
            ])
            ->groupBy('participants.lead_source')
            ->selectRaw('participants.lead_source as lead_source,'
                .' sum('.self::residualExpression().') as total')
            ->pluck('total', 'lead_source');

        return self::mergeTotals($histories, $residual);
    }

    /** History refund peserta aktif di trip aktif. */
    private static function historyQuery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('participant_histories')
            ->join('participants', 'participants.id', '=', 'participant_histories.participant_id')
            ->join('trips', 'trips.id', '=', 'participants.trip_id')
            ->where('participant_histories.type', 'refund')
            ->whereNotNull('participant_histories.created_at')
            ->whereNull('participants.deleted_at')
            ->whereNull('trips.deleted_at');
    }

    /** Peserta aktif di trip aktif yang punya tanggal refund. */
    private static function residualQuery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('participants')
            ->join('trips', 'trips.id', '=', 'participants.trip_id')
            ->whereNull('participants.deleted_at')
            ->whereNull('trips.deleted_at')
            ->whereNotNull('participants.refunded_at');
    }

    /**
     * refund_amount kumulatif dikurangi history refund bertanggal
     * yang sudah terhitung per tanggal aktualnya. History tanpa
     * created_at tidak mengurangi residual: nominalnya ikut
     * residual di bulan refunded_at, tidak hilang.
     */
    private static function residualExpression(): string
    {
        return 'coalesce(participants.refund_amount, 0)'
            .' - coalesce((select sum(amount) from participant_histories'
            .' where participant_histories.participant_id = participants.id'
            .' and participant_histories.type = \'refund\''
            .' and participant_histories.created_at is not null), 0)';
    }

    private static function mergeTotals(Collection $a, Collection $b): Collection
    {
        $merged = [];
        foreach ([$a, $b] as $totals) {
            foreach ($totals as $key => $total) {
                $merged[$key] = ($merged[$key] ?? 0) + (int) $total;
            }
        }

        return collect($merged);
    }
}
