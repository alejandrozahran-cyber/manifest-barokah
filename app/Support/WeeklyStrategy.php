<?php

namespace App\Support;

use App\Models\ContentIdea;
use App\Models\ContentItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Strategi Mingguan digital marketing: rekomendasi konten minggu ini,
 * jam posting terbaik, format yang lagi jalan, dan ide hook tren wisata.
 *
 * Semua angka dihitung dari data konten asli (90 hari terakhir).
 * Bila data belum cukup, dipakai patokan umum dan DILABELI sebagai
 * patokan umum — tidak pernah disamarkan jadi data akun.
 */
class WeeklyStrategy
{
    /** Patokan umum jam ramai per platform (WIB), dipakai hanya bila data akun belum cukup. */
    private const JAM_UMUM = [
        'Instagram' => ['11.00–13.00', '19.00–21.00'],
        'TikTok' => ['12.00–13.00', '19.00–22.00'],
        'Facebook' => ['09.00–11.00', '19.00–20.00'],
        'YouTube' => ['12.00–13.00', '19.00–21.00'],
    ];

    public static function build(?Carbon $now = null): array
    {
        $now ??= now();
        $senin = $now->copy()->startOfWeek(Carbon::MONDAY);
        $minggu = $senin->copy()->endOfWeek(Carbon::SUNDAY);

        $riwayat = ContentItem::where('status', 'posted')
            ->whereNotNull('posted_at')
            ->where('posted_at', '>=', $now->copy()->subDays(90))
            ->where('posted_at', '<=', $now)
            ->get();
        $bermetrik = $riwayat->filter(fn (ContentItem $c) => $c->views > 0 || $c->engagement() > 0);

        // Rencana minggu ini: terjadwal ATAU terposting di minggu ini
        // (satu item dihitung sekali, terposting tanpa jadwal tetap masuk).
        $terjadwalMingguIni = ContentItem::whereIn('status', ['scheduled', 'posted'])
            ->where(fn ($q) => $q->whereBetween('scheduled_at', [$senin, $minggu])
                ->orWhere(fn ($q2) => $q2->whereBetween('posted_at', [$senin, $minggu])
                    ->where('posted_at', '<=', $now)))->count();
        $terpostingMingguIni = ContentItem::where('status', 'posted')
            ->whereBetween('posted_at', [$senin, $minggu])
            ->where('posted_at', '<=', $now)->count();
        $kpi = ContentItem::kpiProgress($now->format('Y-m'));
        $overdue = ContentItem::overdue()->count();
        $dueToday = ContentItem::dueToday()->count();
        $ideBaru = ContentIdea::where('status', 'baru')->count();

        $format = self::formatStats($bermetrik);
        $jam = self::jamTerbaik($bermetrik);

        return [
            'week_label' => $senin->translatedFormat('d M').' – '.$minggu->translatedFormat('d M Y'),
            'generated_at' => $now->toIso8601String(),
            'this_week' => [
                'scheduled' => $terjadwalMingguIni,
                'posted' => $terpostingMingguIni,
                'due_today' => $dueToday,
                'overdue' => $overdue,
                'kpi_posted' => $kpi['posted'],
                'kpi_target_min' => $kpi['target_min'],
                'kpi_target_max' => $kpi['target_max'],
                'kpi_remaining' => $kpi['remaining_to_min'],
                'ideas_new' => $ideBaru,
            ],
            'recommendations' => self::rekomendasi(
                $now, $kpi, $overdue, $dueToday, $terjadwalMingguIni, $ideBaru, $format, $riwayat),
            'best_times' => $jam,
            'formats' => $format,
            'hooks' => self::hookTren($now),
            'data_basis' => $bermetrik->count() >= 3
                ? 'Dihitung dari '.$bermetrik->count().' konten terposting bermetrik dalam 90 hari terakhir.'
                : 'Data konten bermetrik belum cukup ('.$bermetrik->count().' konten); jam & format memakai patokan umum sampai insight rutin diisi.',
        ];
    }

    /** Statistik per format dari konten bermetrik, urut skor rata-rata. */
    private static function formatStats($bermetrik): array
    {
        if ($bermetrik->count() < 3) {
            return collect(['Reels', 'Carousel', 'Story'])->map(fn ($f) => [
                'format' => $f, 'posts' => 0, 'avg_views' => 0, 'avg_engagement' => 0,
                'verdict' => 'Patokan umum: '.match ($f) {
                    'Reels' => 'jangkauan & FYP paling besar, andalan hook 2 detik pertama.',
                    'Carousel' => 'paling sering di-save, cocok edukasi & daftar destinasi.',
                    default => 'jaga kedekatan harian: polling, countdown, behind the scene.',
                },
                'basis' => 'patokan umum',
            ])->all();
        }

        return $bermetrik->groupBy(fn (ContentItem $c) => $c->format ?: 'Tanpa format')
            ->map(fn ($grup, $nama) => [
                'format' => $nama,
                'posts' => $grup->count(),
                'avg_views' => (int) round($grup->avg('views')),
                'avg_engagement' => (int) round($grup->avg(fn (ContentItem $c) => $c->engagement())),
                'skor' => $grup->avg('views') + $grup->avg(fn (ContentItem $c) => $c->engagement()) * 10,
                'basis' => 'data akun 90 hari',
            ])
            ->sortByDesc('skor')->values()
            ->map(function (array $f, int $i) {
                $f['verdict'] = $i === 0 && $f['posts'] >= 2
                    ? 'Format terkuatmu — jadikan andalan minggu ini, minimal 2x.'
                    : ($i === 0
                        ? 'Baru 1 konten dan hasilnya bagus — uji 1x lagi minggu ini sebelum dinobatkan andalan.'
                    : ($f['posts'] < 2
                        ? 'Baru sedikit dicoba — uji 1x lagi minggu ini sebelum dinilai.'
                        : 'Jalan, tapi kalah dari format teratas — pakai untuk variasi.'));
                unset($f['skor']);

                return $f;
            })->all();
    }

    /** Jam posting terbaik per platform dari jam posted_at konten bermetrik. */
    private static function jamTerbaik($bermetrik): array
    {
        $hasil = [];
        foreach (ContentItem::PLATFORMS as $platform) {
            $grup = $bermetrik->where('platform', $platform);
            // Jendela jam dari data akun hanya bila ada jam dengan
            // minimal 2 konten bermetrik (bukan nobatkan n=1).
            $perJamMentah = $grup->groupBy(fn (ContentItem $c) => (int) $c->posted_at->format('G'))
                ->filter(fn ($g) => $g->count() >= 2);
            if ($grup->count() >= 3 && $perJamMentah->isNotEmpty()) {
                $perJam = $perJamMentah
                    ->map(fn ($g) => $g->avg('views') + $g->avg(fn (ContentItem $c) => $c->engagement()) * 10)
                    ->sortDesc();
                $jamTop = $perJam->keys()->take(2)
                    ->map(fn ($j) => sprintf('%02d.00–%02d.00', $j, ($j + 1) % 24))->all();
                $hasil[] = [
                    'platform' => $platform, 'windows' => $jamTop,
                    'basis' => 'data akun: '.$grup->count().' konten bermetrik 90 hari',
                ];
            } else {
                $hasil[] = [
                    'platform' => $platform, 'windows' => self::JAM_UMUM[$platform],
                    'basis' => 'patokan umum (data '.$platform.' belum cukup)',
                ];
            }
        }

        return $hasil;
    }

    private static function rekomendasi(Carbon $now, array $kpi, int $overdue, int $dueToday,
        int $terjadwalMingguIni, int $ideBaru, array $format, $riwayat): array
    {
        $r = [];
        if ($overdue > 0) {
            $r[] = ['priority' => 'tinggi', 'title' => 'Bereskan '.$overdue.' konten terlewat dulu',
                'detail' => 'Posting atau jadwal ulang hari ini — konten terlewat bikin kalender bolong dan KPI ketinggalan.'];
        }
        if ($dueToday > 0) {
            $r[] = ['priority' => 'tinggi', 'title' => $dueToday.' konten jatuh tempo hari ini',
                'detail' => 'Posting di jam terbaik platformnya, lalu tandai terposting dan isi insight besoknya.'];
        }
        // Pace KPI: target minimal prorata tanggal.
        $prorata = (int) ceil($kpi['target_min'] * $now->day / $now->daysInMonth);
        if ($kpi['posted'] < $prorata) {
            $r[] = ['priority' => 'tinggi', 'title' => 'KPI ketinggalan pace: '.$kpi['posted'].' dari prorata '.$prorata,
                'detail' => 'Tambah '.max(1, $prorata - $kpi['posted']).' konten minggu ini biar akhir bulan tidak kejar tayang. Sisa ke target minimal: '.$kpi['remaining_to_min'].'.'];
        } elseif ($kpi['remaining_to_min'] > 0) {
            $r[] = ['priority' => 'sedang', 'title' => 'Pace KPI aman, sisa '.$kpi['remaining_to_min'].' ke target minimal',
                'detail' => 'Jaga ritme 5 konten/minggu; fokus kualitas hook dan dokumentasi asli, bukan nambah kuantitas asal-asalan.'];
        } else {
            $r[] = ['priority' => 'rendah', 'title' => 'Target minimal KPI tercapai',
                'detail' => 'Kejar target maksimal '.$kpi['target_max'].' dengan konten dokumentasi trip asli — itu bahan laporan terkuat.'];
        }
        if ($terjadwalMingguIni < 5) {
            $r[] = ['priority' => 'sedang', 'title' => 'Rencana minggu ini baru '.$terjadwalMingguIni.' konten',
                'detail' => 'Isi sampai minimal 5 (campuran: 3 relatable/edukasi, 1 dokumentasi, 1 jualan) supaya tidak mikir dari nol tiap hari.'];
        }
        if (! empty($format) && ($format[0]['basis'] ?? '') === 'data akun 90 hari'
            && ($format[0]['posts'] ?? 0) >= 2) {
            $r[] = ['priority' => 'sedang', 'title' => 'Ulangi format terkuat: '.$format[0]['format'],
                'detail' => 'Rata-rata '.$format[0]['avg_views'].' views & '.$format[0]['avg_engagement'].' engagement dari '.$format[0]['posts'].' konten. Buat versi baru dengan hook berbeda, jangan repost persis.'];
        }
        // Platform yang lama tidak posting.
        foreach (ContentItem::PLATFORMS as $platform) {
            // Terakhir posting tanpa batas 90 hari agar labelnya akurat.
            $terakhir = ContentItem::where('status', 'posted')
                ->where('platform', $platform)->whereNotNull('posted_at')
                ->where('posted_at', '<=', $now)->max('posted_at');
            if ($terakhir === null || Carbon::parse($terakhir)->lt($now->copy()->subDays(14))) {
                $r[] = ['priority' => 'sedang', 'title' => $platform.($terakhir === null ? ' belum ada konten terposting tercatat' : ' sudah 2 minggu lebih tidak posting'),
                    'detail' => 'Repurpose konten terbaik platform lain ke '.$platform.' minggu ini — satu produksi, dua jangkauan.'];
                break;
            }
        }
        if ($ideBaru > 0) {
            $r[] = ['priority' => 'rendah', 'title' => $ideBaru.' ide di Bank Ide belum dipakai',
                'detail' => 'Pilih 2 yang paling relate minggu ini, jadikan konten terjadwal — jangan biarkan basi.'];
        }
        $r[] = ['priority' => 'rendah', 'title' => 'Satu konten dokumentasi asli minggu ini',
            'detail' => 'Foto/video trip asli + testimoni peserta adalah bukti paling meyakinkan buat calon pelanggan dan laporan.'];

        return array_slice($r, 0, 6);
    }

    /** Ide hook tren wisata musiman, berputar tiap minggu (deterministik). */
    private static function hookTren(Carbon $now): array
    {
        $musim = match (true) {
            in_array($now->month, [12, 1], true) => 'libur akhir & awal tahun',
            in_array($now->month, [6, 7], true) => 'libur sekolah pertengahan tahun',
            in_array($now->month, [3, 4], true) => 'musim mudik & libur panjang',
            default => 'weekend getaway',
        };
        $pool = [
            ['hook' => 'Kerja terus, tapi liburan terakhir kapan?', 'angle' => 'Relatable pekerja — buka dengan masalah, tutup ajakan trip bareng.', 'format' => 'Carousel'],
            ['hook' => 'POV: berangkat subuh, pulang bawa cerita.', 'angle' => 'Dokumentasi perjalanan asli dari titik kumpul sampai pulang.', 'format' => 'Reels'],
            ['hook' => '3 kesalahan yang bikin liburan rombongan jadi ribet.', 'angle' => 'Edukasi — posisi Barokah sebagai yang membereskan semuanya.', 'format' => 'Carousel'],
            ['hook' => 'Yang lain sudah booking, kamu masih mikir?', 'angle' => 'Urgensi musim '.$musim.' — tanpa mengarang sisa kursi/harga.', 'format' => 'Reels'],
            ['hook' => 'Liburan nggak harus mahal, harus bareng yang bener.', 'angle' => 'Value rombongan: transport, TL, dokumentasi sudah diurus.', 'format' => 'Reels'],
            ['hook' => 'Cek isi tas sebelum trip: yang sering kelupaan nomor 3.', 'angle' => 'Checklist edukasi yang gampang di-save.', 'format' => 'Carousel'],
            ['hook' => 'Gathering kantor yang itu-itu aja? Coba yang begini.', 'angle' => 'Company outing/gathering — tunjukkan fun games & kebersamaan asli.', 'format' => 'Reels'],
            ['hook' => 'Study tour bukan cuma jalan-jalan, ini yang didapat siswa.', 'angle' => 'Study tour edukatif untuk sekolah/kampus.', 'format' => 'Carousel'],
            ['hook' => 'Sewa bus buat rombongan: cek 5 hal ini sebelum deal.', 'angle' => 'Edukasi sewa bus — bangun percaya sebelum jualan.', 'format' => 'Carousel'],
            ['hook' => 'Destinasi yang lagi naik daun buat '.$musim.'.', 'angle' => 'Tren wisata musiman — slide 2 carousel isi daftar destinasinya.', 'format' => 'Carousel'],
            ['hook' => 'Tanya peserta: bagian paling seru dari trip kemarin?', 'angle' => 'Testimoni asli peserta, bukti sosial paling kuat.', 'format' => 'Reels'],
            ['hook' => 'Itinerary 1 hari yang nggak bikin capek di jalan.', 'angle' => 'Edukasi rute — tunjukkan keahlian menyusun perjalanan.', 'format' => 'Carousel'],
        ];
        $geser = ((int) $now->format('oW')) % count($pool);
        $putar = array_merge(array_slice($pool, $geser), array_slice($pool, 0, $geser));

        // Hook dari Bank Ide yang belum dipakai didahulukan (maks 2).
        $dariBank = ContentIdea::where('status', 'baru')->where('type', 'hook')
            ->latest()->limit(2)->get()
            ->map(fn (ContentIdea $i) => [
                'hook' => $i->title,
                'angle' => Str::limit(
                    implode(' — ', array_filter([$i->category, $i->description])) ?: 'Dari Bank Ide kamu.', 200),
                'format' => 'Reels/Carousel',
                'source' => 'Bank Ide',
            ])->all();

        return array_slice(array_merge($dariBank,
            array_map(fn ($h) => $h + ['source' => 'Tren '.$musim], $putar)), 0, 5);
    }
}
