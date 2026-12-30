<?php

namespace App\Support;

use App\Models\TourPackage;

/**
 * Kalkulator harga paket — semua hitungan uang di server, bukan AI.
 * AI hanya menyusun itinerary/kata-kata dan memilih item dari database
 * Harga Vendor; harga snapshot item tidak pernah diubah di sini.
 */
class PackageCalculator
{
    /** Biaya satu item untuk jumlah peserta bayar tertentu. */
    public static function itemCost(array $item, int $paying, int $foc, int $crew, int $days, int $nights): int
    {
        $price = max(0, (int) ($item['unit_price'] ?? 0));
        $mult = min(100, max(1, (int) ($item['multiplier'] ?? 1)));
        // FOC dan crew sama-sama ikut makan/tiket/hotel/kendaraan
        // walau tidak bayar: semua dihitung sebagai kepala biaya.
        $heads = $paying + $foc + $crew;
        $all = $heads;

        return match ($item['unit'] ?? 'per_pax') {
            'per_group' => $price * $mult,
            'per_room_night' => $nights <= 0 ? 0 : $price * (int) ceil($heads / min(20, max(1, (int) ($item['occupancy'] ?? 2)))) * $nights * $mult,
            'per_vehicle_day' => $price * (int) ceil($all / min(500, max(1, (int) ($item['capacity'] ?? 50)))) * max(1, $days) * $mult,
            'per_unit' => (int) round($price * min(1000.0, max(0.0, (float) ($item['quantity'] ?? 1)))) * $mult,
            default => $price * $heads * $mult, // per_pax
        };
    }

    private static function amount(string $type, float $value, float $revenue, float $cost, int $paying): float
    {
        return match ($type) {
            'percent_price' => $value / 100 * $revenue,
            'percent_cost' => $value / 100 * $cost,
            'per_pax' => $value * $paying,
            'total' => $value,
            default => 0.0,
        };
    }

    /**
     * @param  array<int,array>  $items
     * @return array hasil lengkap: modal, harga/pax, omzet, fee, profit, BEP, skenario, DP, anak, single
     */
    public static function calculate(array $items, array $p): array
    {
        $paying = min(10000, max(1, (int) ($p['participants'] ?? 1)));
        $foc = min(1000, max(0, (int) ($p['foc'] ?? 0)));
        $crew = min(1000, max(0, (int) ($p['crew'] ?? 0)));
        $days = min(365, max(1, (int) ($p['days'] ?? 1)));
        $nights = min(365, max(0, (int) ($p['nights'] ?? 0)));
        $rounding = min(1000000, max(1, (int) ($p['rounding'] ?? 1000)));
        // Batas aman persen/nilai (validasi form menolak di pintu
        // masuk; di sini dijepit supaya data lama/AI tidak pernah
        // menghasilkan harga mustahil diam-diam): percent_price
        // margin+fee gabungan tidak boleh >=100% harga, DP tidak
        // boleh >100%/melebihi harga, anak maks 100%.
        $warnings = [];
        $clampPct = function (string $typeKey, string $valueKey, string $label) use (&$p, &$warnings) {
            $type = $p[$typeKey] ?? 'none';
            $value = (float) ($p[$valueKey] ?? 0);
            // Batas untuk SEMUA tipe, bukan hanya persen: per_pax
            // dan total raksasa dari data lama/input liar dijepit.
            $max = match ($type) {
                'percent_price' => 90.0,
                'percent_cost' => 200.0,
                'per_pax' => 1000000000.0,
                'total' => 1000000000000.0,
                default => 0.0,
            };
            if ($value < 0 || ($max !== null && $value > $max)) {
                $warnings[] = $label.' di luar batas aman, dijepit ke '.($value < 0 ? '0' : $max).'.';
                $p[$valueKey] = $value < 0 ? 0.0 : $max;
            }
        };
        $clampPct('margin_type', 'margin_value', 'Margin');
        $clampPct('fee_type', 'fee_value', 'Fee');
        $pctPrice = (float) ((($p['margin_type'] ?? '') === 'percent_price' ? ($p['margin_value'] ?? 0) : 0)
            + (($p['fee_type'] ?? '') === 'percent_price' ? ($p['fee_value'] ?? 0) : 0));
        if ($pctPrice >= 100) {
            $warnings[] = 'Margin+fee persen harga gabungan >=100%, diskalakan ke 95%.';
            $scale = 95 / $pctPrice;
            foreach (['margin', 'fee'] as $kind) {
                if (($p[$kind.'_type'] ?? '') === 'percent_price') {
                    $p[$kind.'_value'] = (float) $p[$kind.'_value'] * $scale;
                }
            }
        }
        if (($p['dp_type'] ?? 'percent') !== 'fixed'
            && ((float) ($p['dp_value'] ?? 0) < 0 || (float) ($p['dp_value'] ?? 0) > 100)) {
            $warnings[] = 'DP persen di luar 0-100%, dijepit.';
            $p['dp_value'] = min(100.0, max(0.0, (float) ($p['dp_value'] ?? 0)));
        }
        if (($p['dp_type'] ?? 'percent') === 'fixed'
            && ((float) ($p['dp_value'] ?? 0) < 0 || (float) ($p['dp_value'] ?? 0) > 1000000000)) {
            $warnings[] = 'DP nominal di luar batas aman, dijepit.';
            $p['dp_value'] = min(1000000000.0, max(0.0, (float) ($p['dp_value'] ?? 0)));
        }
        if ((float) ($p['child_percent'] ?? 75) < 0 || (float) ($p['child_percent'] ?? 75) > 100) {
            $warnings[] = 'Persen harga anak di luar 0-100%, dijepit.';
            $p['child_percent'] = min(100.0, max(0.0, (float) ($p['child_percent'] ?? 75)));
        }

        if ($nights <= 0 && collect($items)->contains(fn ($i) => ($i['unit'] ?? '') === 'per_room_night')) {
            $warnings[] = 'Ada biaya hotel per malam tetapi malam = 0: biaya hotel tidak dihitung. Ubah durasi malam atau hapus item hotel (day use pakai satuan lain).';
        }
        $costFor = fn (int $n) => array_sum(array_map(
            fn ($i) => self::itemCost($i, $n, $foc, $crew, $days, $nights), $items));

        $priceFor = function (int $n) use ($costFor, $p, $rounding) {
            $cost = $costFor($n);
            // Revenue R = modal + fee(R) + margin(R); selesaikan linear.
            $pct = 0.0;
            $fixed = (float) $cost;
            foreach ([['fee_type', 'fee_value'], ['margin_type', 'margin_value']] as [$t, $v]) {
                $type = $p[$t] ?? 'none';
                $value = (float) ($p[$v] ?? 0);
                if ($type === 'percent_price') {
                    $pct += $value / 100;
                } else {
                    $fixed += self::amount($type, $value, 0, $cost, $n);
                }
            }
            $revenue = $pct < 1 ? $fixed / (1 - $pct) : $fixed;
            $perPax = (int) (ceil(($revenue / $n) / $rounding) * $rounding);

            return [$cost, $perPax];
        };

        [$cost, $perPax] = $priceFor($paying);
        $revenue = $perPax * $paying;
        $fee = (int) round(self::amount($p['fee_type'] ?? 'none', (float) ($p['fee_value'] ?? 0), $revenue, $cost, $paying));
        $profit = $revenue - $cost - $fee;

        // BEP: peserta bayar terkecil yang profitnya >= 0 pada harga/pax ini.
        $bep = null;
        for ($n = 1; $n <= 500; $n++) {
            $c = $costFor($n);
            $r = $perPax * $n;
            $f = self::amount($p['fee_type'] ?? 'none', (float) ($p['fee_value'] ?? 0), $r, $c, $n);
            if ($r - $c - $f >= 0) {
                $bep = $n;
                break;
            }
        }

        $scenarios = [];
        foreach ([10, 20, 30, 40] as $n) {
            [, $scenarios[$n]] = $priceFor($n);
        }

        // Single supplement: kamar sendiri = harga kamar/malam x malam,
        // dikurangi bagian per orang yang sudah termasuk harga paket.
        $single = isset($p['single_supplement']) && $p['single_supplement'] !== null && $p['single_supplement'] !== ''
            ? max(0, (int) $p['single_supplement']) : null;
        if ($single === null) {
            // Semua segmen hotel dijumlah (bukan hotel pertama saja),
            // termasuk pengali item.
            $single = 0;
            foreach ($items as $i) {
                if (($i['unit'] ?? '') === 'per_room_night' && (int) ($i['unit_price'] ?? 0) > 0 && $nights > 0) {
                    $occ = max(1, (int) ($i['occupancy'] ?? 2));
                    $mult = min(100, max(1, (int) ($i['multiplier'] ?? 1)));
                    $single += (int) round((int) $i['unit_price'] * $mult * $nights * (1 - 1 / $occ));
                }
            }
        }

        $dp = ($p['dp_type'] ?? 'percent') === 'fixed'
            ? min($perPax, max(0, (int) ($p['dp_value'] ?? 0)))
            : (int) round($perPax * (float) ($p['dp_value'] ?? 0) / 100);

        return [
            'participants' => $paying,
            'total_cost' => $cost,
            'cost_per_pax' => (int) round($cost / $paying),
            'price_per_pax' => $perPax,
            'revenue' => $revenue,
            'fee_total' => $fee,
            'profit' => $profit,
            'bep' => $bep,
            'scenarios' => $scenarios,
            'child_price' => (int) (ceil($perPax * (float) ($p['child_percent'] ?? 75) / 100 / $rounding) * $rounding),
            'dp_per_pax' => $dp,
            'single_supplement' => $single ?? 0,
            'input_warnings' => $warnings,
            'item_costs' => array_map(fn ($i) => self::itemCost($i, $paying, $foc, $crew, $days, $nights), $items),
        ];
    }

    public static function forPackage(TourPackage $package): array
    {
        return self::calculate(
            $package->items->map(fn ($i) => $i->only(['unit', 'unit_price', 'capacity', 'occupancy', 'quantity', 'multiplier']))->all(),
            $package->only(['participants', 'foc', 'crew', 'days', 'nights', 'margin_type', 'margin_value',
                'fee_type', 'fee_value', 'dp_type', 'dp_value', 'child_percent', 'single_supplement', 'rounding'])
        );
    }
}
