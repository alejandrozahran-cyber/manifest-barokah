<?php
namespace App\Http\Controllers;
use App\Models\Guidebook;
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
        $g = Guidebook::create($this->validated($request));
        return redirect()->route('guidebooks.edit', $g)->with('status', 'Buku panduan tersimpan.');
    }
    public function edit(Guidebook $guidebook)
    {
        return view('guidebooks.form', ['guidebook' => $guidebook]);
    }
    public function update(Request $request, Guidebook $guidebook)
    {
        $guidebook->update($this->validated($request));
        return redirect()->route('guidebooks.edit', $guidebook)->with('status', 'Buku panduan tersimpan.');
    }
    public function destroy(Guidebook $guidebook)
    {
        $guidebook->delete();
        return redirect()->route('guidebooks.index')->with('status', 'Buku panduan dihapus.');
    }
    /** Halaman cetak A4 untuk simpan PDF dari browser. */
    public function print(Guidebook $guidebook)
    {
        return view('guidebooks.print', ['guidebook' => $guidebook]);
    }
    /** Unduh DOCX valid dibuat server-side tanpa library tambahan. */
    public function docx(Guidebook $guidebook)
    {
        $xml = $this->documentXml($guidebook);
        $tmp = tempnam(sys_get_temp_dir(), 'panduan');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();
        $name = Str::slug($guidebook->title) ?: 'buku-panduan';
        return response()->download($tmp, $name.'.docx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->deleteFileAfterSend(true);
    }
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'content' => ['nullable', 'array'],
            'content.*' => ['nullable', 'string', 'max:20000'],
            'sections' => ['nullable', 'array', 'max:30'],
            'sections.*.heading' => ['nullable', 'string', 'max:200'],
            'sections.*.body' => ['nullable', 'string', 'max:20000'],
        ]);
        $content = array_merge(Guidebook::defaultContent(), $data['content'] ?? []);
        $content['sections'] = array_values(array_filter($data['sections'] ?? [], fn ($s) => trim($s['heading'] ?? '') !== '' || trim($s['body'] ?? '') !== ''));
        return ['title' => $data['title'], 'content' => $content];
    }
    private function documentXml(Guidebook $g): string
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
                .'<w:tcBorders><w:top w:val="single" w:sz="4" w:color="7FB8D8"/><w:left w:val="single" w:sz="4" w:color="7FB8D8"/><w:bottom w:val="single" w:sz="4" w:color="7FB8D8"/><w:right w:val="single" w:sz="4" w:color="7FB8D8"/></w:tcBorders></w:tcPr>'
                .'<w:p><w:r><w:rPr>'.($bold ? '<w:b/>' : '').'<w:sz w:val="20"/><w:color w:val="'.$color.'"/></w:rPr><w:t xml:space="preserve">'.$esc($t).'</w:t></w:r></w:p></w:tc>';
            $out = '<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/></w:tblPr><w:tr>';
            foreach ($head as $h) $out .= $cell($h, true, '00AAFF', 'FFFFFF');
            $out .= '</w:tr>';
            foreach ($rows as $r) { $out .= '<w:tr>'; foreach ($r as $c) $out .= $cell($c); $out .= '</w:tr>'; }
            return $out.'</w:tbl>';
        };
        $page = '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
        $body = $p('Barokah tour and travel', true, 24, 'FFFFFF', '072F52')
            .$p($g->field('cover_title'), true, 72, 'FFBC11', '072F52')
            .$p($g->field('cover_subtitle'), true, 36, 'FFFFFF', '072F52')
            .$p($g->field('destination'), true, 40, 'FFFFFF', '072F52')
            .$p($g->field('date_text'), false, 32, 'FFBC11', '072F52')
            .$p('BUKU PANDUAN PESERTA', true, 44, 'FFFFFF', 'FFBC11').$page
            .$p('ABOUT US', true, 52, 'FFD23F', '072F52').$p($g->field('about'), false, 22, 'FFE9A8', '072F52')
            .$p('OUR SERVICE', true, 52, 'FFD23F', '072F52').$p($g->field('service'), false, 22, 'FFE9A8', '072F52').$page
            .$p($g->field('prayer'), false, 22, '1A1A1A', 'FFC61A').$page
            .$p('TATA TERTIB', true, 52, 'FFD23F', '072F52').$p($g->field('rules'), false, 22, 'FFE9A8', '072F52')
            .$p('CREW ON DUTY', true, 52, 'FFD23F', '072F52');
        foreach ($g->crewRows() as $c) $body .= $p(trim($c[0].' — '.$c[1].' — '.$c[2]), true, 24, 'FFFFFF', '072F52');
        $body .= $page.$p($g->field('destination'), true, 52, '00AAFF')
            .$p('ITINERARY', true, 28, 'FFFFFF', '00AAFF')
            .$p($g->field('date_text'), true, 26, '00AAFF')
            .$p($g->field('itinerary_route'), true, 22, '00AAFF')
            .$table(['WAKTU', 'AGENDA', 'KETERANGAN'], $g->itineraryRows())
            .$p($g->field('itinerary_note'), true, 20).$page
            .$p('DENAH DUDUK', true, 52, '00AAFF');
        $names = $g->participantNames(); $total = max(1, (int) $g->field('total_seats') ?: 51); $half = (int) ceil($total / 2); $rows = [];
        for ($i = 1; $i <= $half; $i++) { $j = $i + $half; $rows[] = [$i, $names[$i - 1] ?? '', $j <= $total ? $j : '', $names[$j - 1] ?? '']; }
        $body .= $table(['NO', 'NAMA', 'NO', 'NAMA'], $rows)
            .$p('FASILITAS BUS :', true, 24).$p($g->field('bus_facilities'))
            .$p($g->field('bus_name'), true, 36, 'FFFFFF', 'FFBC11');
        foreach ($g->sections() as $s) $body .= $page.$p($s['heading'] ?? '', true, 44, 'FFD23F', '072F52').$p($s['body'] ?? '', false, 22, 'FFE9A8', '072F52');
        $body .= $page.$p('CONTACT US', true, 48, 'FFFFFF', '072F52')
            .$p($g->field('contacts'), false, 24, 'FFFFFF', '072F52')
            .$p($g->field('closing'), true, 52, 'FFFFFF', '072F52');
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="720" w:right="720" w:bottom="720" w:left="720"/></w:sectPr></w:body></w:document>';
    }
}
