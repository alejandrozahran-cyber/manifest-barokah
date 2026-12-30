<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Guidebook extends Model
{
    protected $fillable = ['title', 'content'];

    protected $casts = ['content' => 'array'];

    /** Batas wajar kursi bus; dipakai validasi form, preview, dan DOCX. */
    public const MIN_TOTAL_SEATS = 1;

    public const MAX_TOTAL_SEATS = 80;

    public const DEFAULT_TOTAL_SEATS = 51;

    /** Hanya field ini yang boleh diganti admin. Sisanya (About, doa,
        tata tertib, kontak, penutup) terkunci persis PDF contoh. */
    public const EDITABLE = [
        'cover_title', 'cover_subtitle', 'destination', 'date_text',
        'crew', 'itinerary_title', 'itinerary_route', 'itinerary', 'itinerary_note',
        'participants', 'total_seats', 'seat_start', 'seats_left', 'seats_right', 'back_row_seats', 'bus_facilities', 'bus_name', 'hotel_name', 'rooms',
    ];

    public static function defaultContent(): array
    {
        return [
            'cover_title' => "KELUARGA\nBESAR",
            'cover_subtitle' => 'NAMA ROMBONGAN',
            'destination' => 'PANGALENGAN',
            'date_text' => 'Senin, 28 Desember 2026',
            'crew' => "Nama Crew | 08xx-xxxx-xxxx | TOUR GUIDE\nNama Crew | 08xx-xxxx-xxxx | DOKUMENTASI",
            'itinerary_title' => 'Umum',
            'itinerary_route' => 'Check In Peserta – Menuju Destinasi – Wisata – Menuju Sukabumi – Drop Peserta',
            'itinerary' => "03.00 – 03.30 | Check In Peserta | Titik Kumpul\n03.30 | Perjalanan | Menuju Destinasi\n04.30 – 05.00 | Transit | Solat di Masjid Terdekat\n08.30 – 10.30 | Wisata | Destinasi Utama\n11.00 – 12.00 | Ishoma | Istirahat, Solat, dan Makan (Lunch Box)\n17.30 - | Perjalanan | Kembali Menuju Sukabumi\n22.30 - | Perkiraan Tiba | Titik Kumpul – Drop Peserta",
            'itinerary_note' => "NB : Agenda suatu saat dapat berubah menyesuaikan kondisi dilapangan\n*B: Breakfast, L: Lunch, D: Dinner",
            'participants' => '',
            'total_seats' => '51',
            'seat_start' => '1',
            'seats_left' => '2',
            'seats_right' => '2',
            'back_row_seats' => '5',
            'bus_facilities' => "AC\nTV LCD\nKaraoke\nReclining Seat\nCharger HP",
            'bus_name' => 'CITY TRANS UTAMA',
            'hotel_name' => '',
            'rooms' => '',
            'bus_photo' => '',
            'hotel_photo' => '',
            'cover_photo_1' => '',
            'cover_photo_2' => '',
            'crew_photos' => [],
        ];
    }

    public function field(string $key): string
    {
        $v = $this->content[$key] ?? self::defaultContent()[$key] ?? '';

        return is_string($v) ? $v : (string) $v;
    }

    /**
     * Total kursi yang aman dirender: data lama/rusak di luar
     * 1–80 dijepit ke batas itu, kosong/bukan angka kembali ke 51.
     * Form menolak nilai di luar batas saat simpan; penjepitan ini
     * menjaga preview cetak dan DOCX dari data lama yang lolos.
     */
    public function totalSeats(): int
    {
        $total = (int) $this->field('total_seats');
        if ($total === 0) {
            return self::DEFAULT_TOTAL_SEATS;
        }

        return max(self::MIN_TOTAL_SEATS, min(self::MAX_TOTAL_SEATS, $total));
    }

    /**
     * Pengaturan nomor kursi denah duduk, bisa disesuaikan per bus:
     * nomor awal (bus yang penomorannya tidak mulai 1), kursi kiri/
     * kanan lorong (2-2, 2-3, 3-2, dst), dan kursi baris belakang
     * menyatu. Data lama/rusak dijepit ke batas wajar.
     */
    public function seatConfig(): array
    {
        $clamp = function (string $key, int $min, int $max, int $default) {
            $v = trim($this->field($key));

            return max($min, min($max, is_numeric($v) ? (int) $v : $default));
        };
        $left = $clamp('seats_left', 0, 4, 2);
        $right = $clamp('seats_right', 0, 4, 2);
        if ($left + $right < 1) {
            $left = 2;
            $right = 2;
        }

        return [
            'start' => $clamp('seat_start', 1, 99, 1),
            'left' => $left,
            'right' => $right,
            'back' => max(0, min(8, (int) $this->field('back_row_seats'))),
        ];
    }

    /** Nomor kursi tampil untuk posisi ke-$pos (1 = kursi pertama). */
    public function seatNumber(int $pos): int
    {
        return $this->seatConfig()['start'] + $pos - 1;
    }

    public function coverPhoto(int $n): ?string
    {
        $p = $this->field('cover_photo_'.$n);

        return $p !== '' ? asset($p) : null;
    }

    public function crewPhoto(int $i): ?string
    {
        $p = $this->content['crew_photos'][$i] ?? '';

        return is_string($p) && $p !== '' ? asset($p) : null;
    }

    public function itineraryRows(): array
    {
        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', $this->field('itinerary')) as $line) {
            if (trim($line) === '') {
                continue;
            }
            // Hanya dua pemisah pertama yang memisah
            // waktu|agenda|keterangan; tanda | di dalam
            // keterangan harus utuh, tidak terpotong.
            $p = array_map('trim', explode('|', $line, 3));
            $rows[] = [$p[0] ?? '', $p[1] ?? '', $p[2] ?? ''];
        }

        return $rows;
    }

    public function crewRows(): array
    {
        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', $this->field('crew')) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $p = array_map('trim', explode('|', $line));
            $rows[] = [$p[0] ?? '', $p[1] ?? '', $p[2] ?? ''];
            if (count($rows) >= 6) {
                break;
            }
        }

        return $rows;
    }

    public function busPhoto(): ?string
    {
        $p = $this->field('bus_photo');

        return $p !== '' ? asset($p) : null;
    }

    public function roomRows(): array
    {
        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', $this->field('rooms')) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $p = array_map('trim', explode('|', $line, 2));
            $rows[] = [$p[0] ?? '', $p[1] ?? ''];
        }

        return $rows;
    }

    public function hotelPhoto(): ?string
    {
        $p = $this->field('hotel_photo');

        return $p !== '' ? asset($p) : null;
    }

    /** Nama per nomor kursi, posisi dipertahankan: baris kosong = kursi kosong. */
    public function participantNames(): array
    {
        $names = array_map('trim', preg_split('/\r\n|\r|\n/', $this->field('participants')));
        while ($names && end($names) === '') {
            array_pop($names);
        }

        return array_values($names);
    }
}
