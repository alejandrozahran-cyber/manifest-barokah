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
        $price = (int) ($item['unit_price'] ?? 0);
        $mult = max(1, (int) ($item['multiplier'] ?? 1));
        $heads = $paying + $foc; // FOC ikut makan/tiket/hotel, tidak bayar
        $all = $heads + $crew;

        return match ($item['unit'] ?? 'per_pax') {
            'per_group' => $price * $mult,
            'per_room_night' => $price * (int) ceil($heads / max(1, (int) ($item['occupancy'] ?? 2))) * max(1, $nights) * $mult,
            'per_vehicle_day' => $price * (int) ceil($all / max(1, (int) ($item['capacity'] ?? 50))) * max(1, $days) * $mult,
            'per_unit' => (int) round($price * (float) ($item['quantity'] ?? 1)) * $mult,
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
        $paying = max(1, (int) ($p['participants'] ?? 1));
        $foc = max(0, (int) ($p['foc'] ?? 0));
        $crew = max(0, (int) ($p['crew'] ?? 0));
        $days = max(1, (int) ($p['days'] ?? 1));
        $nights = max(0, (int) ($p['nights'] ?? 0));
        $rounding = max(1, (int) ($p['rounding'] ?? 1000));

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
            ? (int) $p['single_supplement'] : null;
        if ($single === null) {
            foreach ($items as $i) {
                if (($i['unit'] ?? '') === 'per_room_night' && (int) ($i['unit_price'] ?? 0) > 0) {
                    $occ = max(1, (int) ($i['occupancy'] ?? 2));
                    $single = (int) round((int) $i['unit_price'] * max(1, $nights) * (1 - 1 / $occ));
                    break;
                }
            }
        }

        $dp = ($p['dp_type'] ?? 'percent') === 'fixed'
            ? (int) ($p['dp_value'] ?? 0)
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
