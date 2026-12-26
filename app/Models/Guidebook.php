<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Guidebook extends Model
{
    protected $fillable = ['title', 'content'];
    protected $casts = ['content' => 'array'];
    public static function defaultContent(): array
    {
        return [
            'cover_title' => "KELUARGA\nBESAR",
            'cover_subtitle' => 'NAMA ROMBONGAN',
            'destination' => 'PANGALENGAN',
            'date_text' => 'Senin, 28 Desember 2026',
            'about' => "Barokah Tour & Travel adalah perusahaan jasa pariwisata yang berada di bawah naungan PT. Bina Barokah Sejahtera dengan lisensi\n• Penanggung Jawab : Rizal Bahtiar, S.Psi.\n• Akta Notaris : AHU0045694.AH.01.012018\n• SIUP,TDUP,NIB : 8120004912783\n• ASITA : 0704/IX/DPP/2018\n• Alamat : Jl. Bhayangkara Gotong Royong Gg Kencana No 30 Sukabumi\n• No. Telepon : (0266) 230-408 / 0859 3000 5544\n• E-mail : admbarokahtour@gmail.com\n• Website : www.barokahtour.com",
            'service' => "• Tour Package Domestik dan Mancanegara\n• Study Tour, Study Banding, Kunjungan Kerja, KKL dan MICE\n• Wisata Nusantara dan Mancanegara\n• Persewaan Transportasi Wisata\n• Event/Wedding Organizer\n• Tiket Pesawat / Kereta Api\n• Agen Resmi PT. Taman Impian Jaya Ancol",
            'prayer' => "DOA BEPERGIAN JAUH\n\"Artinya : Ya Allah, mudahkanlah kami bepergian ini, dan dekatkanlah kejauhannya. Ya Allah yang menemani dalam bepergian, dan Engkau pula yang melindungi keluarga.\"\n\nTATA CARA SHALAT JAMAK\n1. Jamak Taqdim: mengerjakan 2 sholat fardhu sekaligus di waktu sholat yang pertama.\n2. Jamak Takhir: mengerjakan 2 sholat fardhu sekaligus di waktu sholat yang terakhir.",
            'rules' => "1. Peserta wajib hadir tepat waktu di lokasi keberangkatan.\n2. Peserta disarankan membawa tas kecil: dompet dan identitas, obat pribadi, peralatan ibadah, payung/jas hujan, snack dan minuman, plastik serbaguna, baju ganti bila perlu.\n3. Peserta wajib mematuhi jadwal, tata tertib, dan instruksi Tour Leader.\n4. Peserta wajib menjaga kenyamanan dan kebersihan selama perjalanan.\n5. Peserta disarankan dalam kondisi sehat sebelum mengikuti perjalanan.\n6. Peserta tidak diperkenankan meninggalkan rombongan tanpa izin Tour Leader.\n7. Barang bawaan pribadi menjadi tanggung jawab masing-masing peserta.",
            'crew' => "Nama Crew | 08xx-xxxx-xxxx | TOUR GUIDE\nNama Crew | 08xx-xxxx-xxxx | DOKUMENTASI",
            'itinerary_title' => 'Umum',
            'itinerary_route' => 'Check In Peserta – Menuju Destinasi – Wisata – Menuju Sukabumi – Drop Peserta',
            'itinerary' => "03.00 – 03.30 | Check In Peserta | Titik Kumpul\n03.30 | Perjalanan | Menuju Destinasi\n04.30 – 05.00 | Transit | Solat di Masjid Terdekat\n08.30 – 10.30 | Wisata | Destinasi Utama\n11.00 – 12.00 | Ishoma | Istirahat, Solat, dan Makan\n17.30 | Perjalanan | Kembali Menuju Sukabumi\n22.30 - | Perkiraan Tiba | Titik Kumpul – Drop Peserta",
            'itinerary_note' => "NB : Agenda suatu saat dapat berubah menyesuaikan kondisi dilapangan\n*B: Breakfast, L: Lunch, D: Dinner",
            'participants' => '',
            'total_seats' => '51',
            'bus_facilities' => "AC\nTV LCD\nKaraoke\nReclining Seat\nCharger HP",
            'bus_name' => 'CITY TRANS UTAMA',
            'contacts' => "Jl. Bhayangkara Gotong Royong Gg Kencana No 30 Sukabumi\n0859-3000-5544\nadmbarokahtour@gmail.com\nwww.barokahtour.com",
            'closing' => 'Thank You',
            'sections' => [],
        ];
    }
    public function field(string $key): string
    {
        $v = $this->content[$key] ?? self::defaultContent()[$key] ?? '';
        return is_string($v) ? $v : (string) $v;
    }
    public function sections(): array
    {
        $s = $this->content['sections'] ?? [];
        return is_array($s) ? array_values(array_filter($s, fn ($x) => is_array($x) && (trim($x['heading'] ?? '') !== '' || trim($x['body'] ?? '') !== ''))) : [];
    }
    /** Baris itinerary: "waktu | agenda | keterangan" per baris. */
    public function itineraryRows(): array
    {
        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', $this->field('itinerary')) as $line) {
            if (trim($line) === '') continue;
            $p = array_map('trim', explode('|', $line));
            $rows[] = [$p[0] ?? '', $p[1] ?? '', $p[2] ?? ''];
        }
        return $rows;
    }
    public function crewRows(): array
    {
        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', $this->field('crew')) as $line) {
            if (trim($line) === '') continue;
            $p = array_map('trim', explode('|', $line));
            $rows[] = [$p[0] ?? '', $p[1] ?? '', $p[2] ?? ''];
        }
        return $rows;
    }
    public function participantNames(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $this->field('participants'))), fn ($n) => $n !== ''));
    }
}
