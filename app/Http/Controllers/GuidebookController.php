<?php
namespace App\Http\Controllers;
use App\Models\Guidebook;
use App\Support\SecureImageUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use ZipArchive;

class GuidebookController extends Controller
{
    public function index()
    {
        return view('guidebooks.index', ['guidebooks' => Guidebook::latest()->get()]);
    }
    public function create()
    {
        $g = new Guidebook(['title' => 'Buku Panduan Perjalanan', 'content' => Guidebook::defaultContent()]);
        return view('guidebooks.form', ['guidebook' => $g]);
    }
    public function store(Request $request)
    {
        $g = Guidebook::create($this->validated($request, null));
        return redirect()->route('guidebooks.edit', $g)->with('status', 'Buku panduan tersimpan.');
    }
    public function edit(Guidebook $guidebook)
    {
        return view('guidebooks.form', ['guidebook' => $guidebook]);
    }
    public function update(Request $request, Guidebook $guidebook)
    {
        $guidebook->update($this->validated($request, $guidebook));
        return redirect()->route('guidebooks.edit', $guidebook)->with('status', 'Buku panduan tersimpan.');
    }
    public function destroy(Guidebook $guidebook)
    {
        $guidebook->delete();
        return redirect()->route('guidebooks.index')->with('status', 'Buku panduan dihapus.');
    }
    public function print(Guidebook $guidebook)
    {
        return view('guidebooks.print', ['guidebook' => $guidebook]);
    }
    /** Unduh DOCX valid server-side, foto cover/crew ikut tertanam. */
    public function docx(Guidebook $guidebook)
    {
        $media = []; // rId => [path, ext]
        $addMedia = function (?string $publicPath) use (&$media): ?string {
            if (! $publicPath) return null;
            $full = public_path($publicPath);
            if (! is_file($full)) return null;
            $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
            if (! in_array($ext, ['jpg','jpeg','png','webp'], true)) return null;
            $id = 'rId'.(count($media) + 10);
            $media[$id] = [$full, $ext === 'jpeg' ? 'jpg' : $ext];
            return $id;
        };
        $cover1 = $addMedia($guidebook->field('cover_photo_1') ?: null);
        $cover2 = $addMedia($guidebook->field('cover_photo_2') ?: null);
        $busPhoto = $addMedia($guidebook->field('bus_photo') ?: null);
        $hotelPhoto = $addMedia($guidebook->field('hotel_photo') ?: null);
        $logo = $addMedia('images/guidebook-fixed/logo-barokah.png');
        $crewIds = [];
        foreach ($guidebook->crewRows() as $i => $c) {
            $crewIds[$i] = $addMedia($guidebook->content['crew_photos'][$i] ?? null);
        }
        // Halaman tetap persis PDF contoh ikut tertanam sebagai gambar.
        $fixed = [];
        foreach (['about','doa1','doa2','tatib','back'] as $name) {
            $fixed[$name] = $addMedia('images/guidebook-fixed/'.$name.'.jpg');
        }
        $xml = $this->documentXml($guidebook, $cover1, $cover2, $crewIds, $fixed, $busPhoto, $logo, $hotelPhoto);
        $tmp = tempnam(sys_get_temp_dir(), 'panduan');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="jpg" ContentType="image/jpeg"/><Default Extension="png" ContentType="image/png"/><Default Extension="webp" ContentType="image/webp"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document+xml"/></Types>';
        $zip->addFromString('[Content_Types].xml', $ct);
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($media as $id => [$full, $ext]) {
            $name = 'media/'.$id.'.'.$ext;
            $zip->addFile($full, 'word/'.$name);
            $rels .= '<Relationship Id="'.$id.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="'.$name.'"/>';
        }
        $zip->addFromString('word/_rels/document.xml.rels', $rels.'</Relationships>');
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();
        $name = Str::slug($guidebook->title) ?: 'buku-panduan';
        return response()->download($tmp, $name.'.docx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->deleteFileAfterSend(true);
    }
    private function validated(Request $request, ?Guidebook $existing): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:200'],
            'content' => ['nullable', 'array'],
            'cover_photo_1' => SecureImageUpload::rules(5120),
            'cover_photo_2' => SecureImageUpload::rules(5120),
            'bus_photo' => SecureImageUpload::rules(5120),
            'hotel_photo' => SecureImageUpload::rules(5120),
            'seat_names' => ['nullable', 'array', 'max:80'],
            'seat_names.*' => ['nullable', 'string', 'max:100'],
            'crew_photos' => ['nullable', 'array', 'max:6'],
            'crew_members' => ['nullable', 'array', 'min:1', 'max:6'],
            'crew_members.*.name' => ['required_with:crew_members', 'string', 'max:100'],
            'crew_members.*.phone' => ['nullable', 'string', 'max:30'],
            'crew_members.*.role' => ['nullable', 'string', 'max:60'],
            'crew_photo_refs' => ['nullable', 'array', 'max:6'],
            'crew_photo_refs.*' => ['nullable', 'integer', 'min:-1', 'max:5'],
            'crew_photos.*' => SecureImageUpload::rules(5120),
        ];
        foreach (Guidebook::EDITABLE as $key) {
            $rules['content.'.$key] = ['nullable', 'string', 'max:20000'];
        }
        $data = $request->validate($rules);
        // Hanya field trip yang diterima; bagian tetap tidak bisa diubah dari form.
        $content = array_merge(Guidebook::defaultContent(), $existing?->content ?? []);
        foreach (Guidebook::EDITABLE as $key) {
            if (array_key_exists($key, $data['content'] ?? [])) {
                $content[$key] = $data['content'][$key] ?? '';
            }
        }
        unset($content['about'], $content['service'], $content['prayer'],
              $content['rules'], $content['contacts'], $content['closing'], $content['sections']);
        foreach ([1, 2] as $n) {
            if ($request->hasFile('cover_photo_'.$n)) {
                $name = SecureImageUpload::store($request->file('cover_photo_'.$n), public_path('images/guidebooks'), 'cover_photo_'.$n);
                $content['cover_photo_'.$n] = 'images/guidebooks/'.$name;
            }
        }
        // Editor per kursi: simpan tetap format lama satu nama per baris,
        // baris kosong dipertahankan agar nomor kursi tidak bergeser.
        if (array_key_exists('seat_names', $data) && is_array($data['seat_names'])) {
            $seatNames = array_map(fn ($v) => trim(str_replace(["\r", "\n"], ' ', (string) $v)), array_values($data['seat_names']));
            while ($seatNames && end($seatNames) === '') array_pop($seatNames);
            $content['participants'] = implode("\n", $seatNames);
            $content['total_seats'] = (string) max(1, min(80, (int) ($content['total_seats'] ?? 51) ?: 51));
        }
        if ($request->hasFile('hotel_photo')) {
            $name = SecureImageUpload::store($request->file('hotel_photo'), public_path('images/guidebooks'), 'hotel_photo');
            $content['hotel_photo'] = 'images/guidebooks/'.$name;
        }
        if ($request->hasFile('bus_photo')) {
            $name = SecureImageUpload::store($request->file('bus_photo'), public_path('images/guidebooks'), 'bus_photo');
            $content['bus_photo'] = 'images/guidebooks/'.$name;
        }
        // Crew dinamis 1-6: simpan tetap format baris teks lama
        // "Nama | HP | Jabatan" agar data lama & DOCX/PDF tetap jalan.
        $oldCrewPhotos = is_array($existing?->content['crew_photos'] ?? null) ? $existing->content['crew_photos'] : [];
        if (! empty($data['crew_members'] ?? null)) {
            $clean = fn ($v) => trim(str_replace(['|', "\r", "\n"], ' ', (string) $v));
            $lines = [];
            $crewPhotos = [];
            foreach (array_values($data['crew_members']) as $i => $m) {
                $lines[] = $clean($m['name'] ?? '').' | '.$clean($m['phone'] ?? '').' | '.$clean($m['role'] ?? '');
                $ref = $data['crew_photo_refs'][$i] ?? -1;
                $crewPhotos[$i] = ($ref !== null && (int) $ref >= 0 && isset($oldCrewPhotos[(int) $ref]))
                    ? $oldCrewPhotos[(int) $ref] : '';
                $file = $request->file('crew_photos.'.$i);
                if ($file) {
                    $name = SecureImageUpload::store($file, public_path('images/guidebooks'), 'crew_photos.'.$i);
                    $crewPhotos[$i] = 'images/guidebooks/'.$name;
                }
            }
            $content['crew'] = implode("\n", $lines);
            $content['crew_photos'] = $crewPhotos;
        } else {
            // Jalur lama: form tanpa crew_members, crew teks + foto per indeks.
            $crewPhotos = is_array($content['crew_photos'] ?? null) ? $content['crew_photos'] : [];
            foreach ((array) $request->file('crew_photos', []) as $i => $file) {
                if ($file && (int) $i < 6) {
                    $name = SecureImageUpload::store($file, public_path('images/guidebooks'), 'crew_photos.'.$i);
                    $crewPhotos[(int) $i] = 'images/guidebooks/'.$name;
                }
            }
            $content['crew_photos'] = array_slice($crewPhotos, 0, 6, true);
        }
        return ['title' => $data['title'], 'content' => $content];
    }
    private function imageXml(?string $rId, int $cx, int $cy): string
    {
        if (! $rId) return '';
        return '<w:p><w:r><w:drawing><wp:inline xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing">'
            .'<wp:extent cx="'.$cx.'" cy="'.$cy.'"/><wp:docPr id="1" name="Foto"/>'
            .'<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            .'<pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:nvPicPr><pic:cNvPr id="0" name="foto"/><pic:cNvPicPr/></pic:nvPicPr>'
            .'<pic:blipFill><a:blip r:embed="'.$rId.'" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            .'<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm><a:prstGeom prst="rect"/></pic:spPr></pic:pic>'
            .'</a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
    }
    private function documentXml(Guidebook $g, ?string $cover1, ?string $cover2, array $crewIds, array $fixed, ?string $busPhoto = null, ?string $logo = null, ?string $hotelPhoto = null): string
    {
        $esc = fn ($t) => htmlspecialchars((string) $t, ENT_XML1, 'UTF-8');
        $p = function (string $text, bool $bold = false, int $size = 22, string $color = '0F172A', ?string $shade = null) use ($esc): string {
            $out = '';
            foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
                $out .= '<w:p>'.($shade ? '<w:pPr><w:shd w:fill="'.$shade.'"/></w:pPr>' : '')
                    .'<w:r><w:rPr>'.($bold ? '<w:b/>' : '').'<w:sz w:val="'.$size.'"/><w:color w:val="'.$color.'"/></w:rPr>'
                    .'<w:t xml:space="preserve">'.$esc($line).'</w:t></w:r></w:p>';
            }
            return $out;
        };
        $table = function (array $head, array $rows) use ($esc): string {
            $cell = fn ($t, $bold = false, $shade = null, $color = '0F172A') => '<w:tc><w:tcPr>'.($shade ? '<w:shd w:fill="'.$shade.'"/>' : '')
                .'<w:tcBorders><w:top w:val="single" w:sz="4" w:color="00ADED"/><w:left w:val="single" w:sz="4" w:color="00ADED"/><w:bottom w:val="single" w:sz="4" w:color="00ADED"/><w:right w:val="single" w:sz="4" w:color="00ADED"/></w:tcBorders></w:tcPr>'
                .'<w:p><w:r><w:rPr>'.($bold ? '<w:b/>' : '').'<w:sz w:val="20"/><w:color w:val="'.$color.'"/></w:rPr><w:t xml:space="preserve">'.$esc($t).'</w:t></w:r></w:p></w:tc>';
            $out = '<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/></w:tblPr><w:tr>';
            foreach ($head as $h) $out .= $cell($h, true, '00ADED', 'FFFFFF');
            $out .= '</w:tr>';
            foreach ($rows as $r) { $out .= '<w:tr>'; foreach ($r as $c) $out .= $cell($c); $out .= '</w:tr>'; }
            return $out.'</w:tbl>';
        };
        $page = '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
        $full = fn (?string $id) => $this->imageXml($id, 6858000, 9702000);
        $body = $this->imageXml($logo, 2743200, 645000)
            .$p($g->field('cover_title'), true, 72, 'F2B800', '0D2A4A')
            .$p($g->field('cover_subtitle'), true, 36, 'FFFFFF', '0D2A4A')
            .$this->imageXml($cover1, 5486400, 4114800)
            .$p($g->field('destination'), true, 40, 'FFFFFF', '0D2A4A')
            .$p($g->field('date_text'), false, 32, 'F2B800', '0D2A4A')
            .$p('BUKU PANDUAN PESERTA', true, 44, 'FFFFFF', 'F2B800')
            .$this->imageXml($cover2, 4572000, 3429000).$page
            .$full($fixed['about'] ?? null).$page
            .$full($fixed['doa1'] ?? null).$page
            .$full($fixed['doa2'] ?? null).$page
            .$this->imageXml($fixed['tatib'] ?? null, 6858000, 6250000)
            .$p('CREW ON DUTY', true, 52, 'F2B800', '0D2A4A');
        foreach ($g->crewRows() as $i => $c) {
            $body .= $this->imageXml($crewIds[$i] ?? null, 2286000, 3048000)
                .$p(trim($c[0]), true, 28, 'FFFFFF', 'F2B800')
                .$p(trim($c[1]), true, 24, 'F2B800', '0D2A4A')
                .$p(trim($c[2]), true, 24, 'F2B800', '0D2A4A');
        }
        $body .= $page.$p($g->field('destination'), true, 52, '00ADED')
            .$p($g->field('itinerary_title'), true, 26, 'E67E22')
            .$p('ITINERARY', true, 28, 'FFFFFF', '00ADED')
            .$p($g->field('date_text'), true, 26, '00ADED')
            .$p($g->field('itinerary_route'), true, 22, '00ADED')
            .$table(['WAKTU', 'AGENDA', 'KETERANGAN'], $g->itineraryRows())
            .$p($g->field('itinerary_note'), true, 20).$page
            .$p('DENAH DUDUK', true, 52, '00ADED');
        $names = $g->participantNames(); $total = max(1, (int) $g->field('total_seats') ?: 51); $half = (int) ceil($total / 2); $rows = [];
        for ($i = 1; $i <= $half; $i++) { $j = $i + $half; $rows[] = [$i, $names[$i - 1] ?? '', $j <= $total ? $j : '', $names[$j - 1] ?? '']; }
        $body .= $table(['NO', 'NAMA', 'NO', 'NAMA'], $rows)
            .$p('FASILITAS BUS :', true, 24).$p($g->field('bus_facilities'))
            .$this->imageXml($busPhoto, 4572000, 2286000)
            .$p($g->field('bus_name'), true, 36, 'FFFFFF', 'F2B800');
        if ($g->roomRows()) {
            $body .= $page.$p('DENAH KAMAR', true, 52, '00ADED')
                .($g->field('hotel_name') !== '' ? $p($g->field('hotel_name'), true, 28, 'E67E22') : '')
                .$this->imageXml($hotelPhoto, 5486400, 2743200)
                .$table(['KAMAR', 'PENGHUNI'], $g->roomRows());
        }
        $body .= $page
            .$full($fixed['back'] ?? null);
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="360" w:right="360" w:bottom="360" w:left="360"/></w:sectPr></w:body></w:document>';
    }
}
