<?php
namespace App\Support;

use App\Models\TourPackage;

/**
 * Penasihat paket deterministik (server): peringatan harga, deteksi jadwal
 * tidak realistis, saran hemat, dan variasi hemat/standar/premium.
 * Tidak mengarang harga: semua angka dari item snapshot Harga Vendor.
 */
class PackageAdvisor
{
    public static function analyze(TourPackage $package, array $calc): array
    {
        $warnings = [];
        foreach ($package->items as $item) {
            if ($item->problem()) {
                $warnings[] = $item->name.': '.$item->problem()
                    .($item->source_vendor ? ' (sumber: '.$item->source_vendor
                        .($item->source_date ? ', '.$item->source_date->format('d-m-Y') : '').')' : '');
            }
        }
        foreach ($package->exportProblems() as $problem) {
            // Item sudah dirinci di atas; di sini janji Include
            // tanpa item biaya dan ketiadaan item sama sekali.
            if (str_contains($problem, 'Include menjanjikan') || str_contains($problem, 'belum ada item biaya')) {
                $warnings[] = 'Export diblokir: '.$problem.'.';
            }
        }
        foreach ($calc['input_warnings'] ?? [] as $warning) {
            $warnings[] = $warning;
        }
        if ($calc['profit'] < 0) {
            $warnings[] = 'Profit negatif pada '.$package->participants.' peserta — naikkan harga/margin atau turunkan biaya.';
        }
        if ($calc['bep'] && $calc['bep'] > $package->participants) {
            $warnings[] = 'BEP '.$calc['bep'].' peserta, di atas target '.$package->participants.' peserta.';
        }

        return [
            'warnings' => $warnings,
            'schedule' => self::scheduleProblems((string) $package->itinerary),
            'savings' => self::savings($package, $calc),
            'variants' => self::variants($package),
        ];
    }

    /** Heuristik jadwal: hari >16 jam, jam mundur, istirahat makan hilang. */
    public static function scheduleProblems(string $itinerary): array
    {
        $problems = [];
        $days = preg_split('/(?=DAY\s*\d+)/i', $itinerary) ?: [];
        foreach ($days as $chunk) {
            if (! preg_match('/DAY\s*(\d+)/i', $chunk, $dm)) {
                continue;
            }
            preg_match_all('/\b([01]?\d|2[0-3])[.:]([0-5]\d)\b/', $chunk, $m, PREG_SET_ORDER);
            $times = array_map(fn ($t) => (int) $t[1] * 60 + (int) $t[2], $m);
            if (count($times) >= 2) {
                $span = max($times) - min($times);
                // Perjalanan malam lintas tengah malam wajar; tandai hanya
                // rentang sangat panjang tanpa kata istirahat/tidur.
                if ($span > 16 * 60 && ! preg_match('/istirahat|tidur|check in|hotel|homestay/i', $chunk)) {
                    $problems[] = 'DAY '.$dm[1].': rentang kegiatan >16 jam tanpa istirahat — jadwal tidak realistis, peserta kelelahan.';
                }
                for ($i = 1; $i < count($times); $i++) {
                    if ($times[$i] < $times[$i - 1] - 12 * 60) {
                        continue; // lewat tengah malam
                    }
                    if ($times[$i] < $times[$i - 1]) {
                        $problems[] = 'DAY '.$dm[1].': ada jam yang mundur — cek urutan itinerary.';
                        break;
                    }
                }
            }
            if (preg_match('/wisata|snorkeling|eksplor/i', $chunk)
                && ! preg_match('/makan|sarapan|lunch|dinner|ishoma/i', $chunk)) {
                $problems[] = 'DAY '.$dm[1].': ada wisata tapi tidak ada jadwal makan/ishoma.';
            }
        }

        return $problems;
    }

    public static function savings(TourPackage $package, array $calc): array
    {
        $tips = [];
        $items = $package->items->values();
        foreach ($items as $idx => $item) {
            $cost = $calc['item_costs'][$idx] ?? 0;
            if ($item->unit === 'per_vehicle_day' && $item->capacity) {
                $heads = $package->participants + $package->foc + $package->crew;
                $units = (int) ceil($heads / $item->capacity);
                $empty = $units * $item->capacity - $heads;
                if ($empty >= 10) {
                    $tips[] = $item->name.': '.$empty.' kursi kosong dari '.$units.' unit — pertimbangkan kendaraan lebih kecil/kapasitas pas, kualitas sama.';
                }
            }
            if ($item->unit === 'per_room_night' && ($item->occupancy ?? 2) < 3) {
                $tips[] = $item->name.': isi kamar '.($item->occupancy ?? 2).' — opsi triple share bisa menurunkan harga/pax, tawarkan sebagai varian hemat.';
            }
            if ($calc['total_cost'] > 0 && $cost / $calc['total_cost'] > 0.35) {
                $tips[] = $item->name.' menyerap '.round($cost / $calc['total_cost'] * 100).'% modal — negosiasi ulang vendor ini paling berdampak.';
            }
        }
        if ($package->foc > 0 && $package->participants > 0 && $package->foc / $package->participants > 0.05) {
            $tips[] = 'FOC '.$package->foc.' orang cukup besar — pastikan fee/margin menutup biaya FOC.';
        }

        return $tips;
    }

    /** Variasi harga dari margin berbeda; biaya tetap dari database. */
    public static function variants(TourPackage $package): array
    {
        $items = $package->items->map(fn ($i) => $i->only(['unit', 'unit_price', 'capacity', 'occupancy', 'quantity', 'multiplier']))->all();
        $base = $package->only(['participants', 'foc', 'crew', 'days', 'nights', 'fee_type', 'fee_value',
            'dp_type', 'dp_value', 'child_percent', 'single_supplement', 'rounding']);
        $out = [];
        foreach (['hemat' => 5, 'standar' => 10, 'premium' => 18] as $name => $margin) {
            $calc = PackageCalculator::calculate($items, $base + [
                'margin_type' => 'percent_price', 'margin_value' => $margin,
            ]);
            $out[$name] = ['margin' => $margin, 'price_per_pax' => $calc['price_per_pax'], 'profit' => $calc['profit']];
        }

        return $out;
    }

    /** Template destinasi: kerangka itinerary/include, TANPA harga. */
    public static function templates(): array
    {
        return [
            'pahawang' => ['label' => 'Pulau Pahawang 3H1M', 'title' => 'Pulau Pahawang', 'destination' => 'Lampung',
                'duration_text' => '3H1M', 'days' => 3, 'nights' => 1,
                'itinerary' => "DAY 1: 19.00 Check in peserta | 20.00 Perjalanan menuju Pelabuhan Merak\nDAY 2: 00.00 Penyeberangan Merak–Bakauheni | 06.00 Sarapan | 07.30 Wisata Kelagian Lunik | 09.30 Snorkeling Taman Nemo | 12.00 Lunch | 14.00 Check in resort | 17.00 Sunset | 19.00 Dinner & barbeque\nDAY 3: 06.00 Sarapan | 08.00 Eksplor Pahawang Besar & Pantai Cukuh Bedil | 12.00 Lunch | 13.00 Penyeberangan kembali | 20.00 Perkiraan tiba",
                'includes' => "Bus pariwisata\nFerry PP Merak–Bakauheni\nKapal PP Pulau Pahawang\nResort 1 malam\nMakan sesuai program\nAlat snorkeling lengkap\nTour guide & guide lokal\nDokumentasi\nAsuransi perjalanan\nBanner rombongan",
                'excludes' => "Makan & minum di luar paket\nObat-obatan pribadi\nTipping guide"],
            'pangalengan' => ['label' => 'Pangalengan 1 Hari', 'title' => 'Pangalengan', 'destination' => 'Bandung Selatan',
                'duration_text' => '1 Hari', 'days' => 1, 'nights' => 0,
                'itinerary' => "DAY 1: 03.00 Check in peserta | 03.30 Perjalanan | 08.30 Wayang Windu | 11.00 Ishoma lunch box | 12.30 Rafting | 16.00 Oleh-oleh | 22.30 Perkiraan tiba",
                'includes' => "Bus pariwisata\nTiket objek wisata\nLunch box\nTour guide\nDokumentasi\nAsuransi perjalanan",
                'excludes' => "Makan di luar paket\nPengeluaran pribadi"],
            'dufan' => ['label' => 'Dufan Ancol 1 Hari', 'title' => 'Dufan Ancol', 'destination' => 'Jakarta',
                'duration_text' => '1 Hari', 'days' => 1, 'nights' => 0,
                'itinerary' => "DAY 1: 05.00 Check in peserta | 05.30 Perjalanan menuju Ancol | 09.00 Wisata Dufan | 12.00 Ishoma | 17.00 Perjalanan pulang | 21.00 Perkiraan tiba",
                'includes' => "Bus pariwisata\nTiket Dufan\nTour leader\nAir mineral\nDokumentasi\nAsuransi perjalanan",
                'excludes' => "Makan di luar paket\nWahana berbayar tambahan"],
            'bromo-yogya' => ['label' => 'Bromo–Yogyakarta 3H1M', 'title' => 'Bromo Yogyakarta', 'destination' => 'Jawa Timur–DIY',
                'duration_text' => '3H1M', 'days' => 3, 'nights' => 1,
                'itinerary' => "DAY 1: 19.00 Check in peserta | 20.00 Perjalanan malam menuju Bromo\nDAY 2: 03.00 Sunrise Bromo | 07.00 Sarapan | 09.00 Perjalanan ke Yogyakarta | 19.00 Check in hotel | 20.00 Dinner\nDAY 3: 06.00 Sarapan | 08.00 Wisata Yogyakarta | 12.00 Lunch & oleh-oleh | 14.00 Perjalanan pulang",
                'includes' => "Bus pariwisata\nJeep Bromo\nHotel 1 malam\nMakan sesuai program\nTiket objek wisata\nTour guide\nDokumentasi\nAsuransi perjalanan",
                'excludes' => "Makan di luar paket\nPengeluaran pribadi\nTipping"],
        ];
    }
}
