<?php

namespace App\Http\Controllers;

use App\Models\Guidebook;
use App\Support\Idempotency;
use App\Support\SecureImageUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
        return $this->guarded($request, 'guidebooks.store', function () use ($request) {
            $g = $this->persistGuidebook($request);

            return redirect()->route('guidebooks.edit', $g)->with('success', 'Buku panduan tersimpan.');
        });
    }

    /**
     * Inti simpan Buku Panduan web + API: validasi + upload foto
     * sama, foto yatim dibersihkan sesudah data tersimpan.
     * Idempotency web (_idem) tetap di guarded(); API memakai
     * middleware api.idempotency.
     */
    protected function persistGuidebook(Request $request, ?Guidebook $guidebook = null): Guidebook
    {
        $data = $this->validated($request, $guidebook);
        $orphans = $data['_orphan_photos'] ?? [];
        unset($data['_orphan_photos']);
        if ($guidebook === null) {
            $guidebook = Guidebook::create($data);
        } else {
            $guidebook->update($data);
        }
        $this->deleteOrphanPhotos($orphans, $guidebook->id);

        return $guidebook;
    }

    public function edit(Guidebook $guidebook)
    {
        return view('guidebooks.form', ['guidebook' => $guidebook]);
    }

    public function update(Request $request, Guidebook $guidebook)
    {
        return $this->guarded($request, 'guidebooks.update', function () use ($request, $guidebook) {
            $this->persistGuidebook($request, $guidebook);

            return redirect()->route('guidebooks.edit', $guidebook)->with('success', 'Buku panduan tersimpan.');
        });
    }

    public function destroy(Guidebook $guidebook)
    {
        $this->deleteGuidebook($guidebook);

        return redirect()->route('guidebooks.index')->with('success', 'Buku panduan dihapus.');
    }

    /** Inti hapus Buku Panduan web + API (foto yatim ikut dibersihkan). */
    protected function deleteGuidebook(Guidebook $guidebook): void
    {
        $photos = self::photoPaths($guidebook->content ?? []);
        $id = $guidebook->id;
        $guidebook->delete();
        $this->deleteOrphanPhotos($photos, $id);
    }

    /**
     * Submit dobel form web (klik dua kali/refresh POST) diabaikan
     * lewat token _idem; token kosong tidak memblokir (form lama).
     * Validasi gagal melepas token supaya form bisa diperbaiki dan
     * dikirim ulang. Pola sama dengan controller lain.
     */
    private function guarded(Request $request, string $scope, callable $action): RedirectResponse
    {
        if (Idempotency::webDuplicate($request, $scope)) {
            return back()->with('success', 'Kiriman dobel diabaikan; buku panduan sudah tercatat.');
        }
        try {
            return $action();
        } catch (\Throwable $e) {
            Idempotency::webRelease($request, $scope);
            throw $e;
        }
    }

    /** Semua path foto upload satu buku panduan dari content-nya. */
    protected static function photoPaths(array $content): array
    {
        $paths = [];
        foreach (['cover_photo_1', 'cover_photo_2', 'bus_photo', 'hotel_photo'] as $key) {
            $paths[] = $content[$key] ?? null;
        }
        foreach ((array) ($content['crew_photos'] ?? []) as $path) {
            $paths[] = $path;
        }

        return array_values(array_unique(array_filter($paths, fn ($p) => is_string($p)
            && str_starts_with($p, 'images/guidebooks/')
            && ! str_contains($p, '..') && ! str_contains($p, '\\'))));
    }

    /**
     * Hapus file foto yang sudah tidak dirujuk buku panduan ini,
     * kecuali masih dirujuk buku panduan lain. Hanya file di
     * public/images/guidebooks/ dengan nama dasar aman.
     */
    protected function deleteOrphanPhotos(array $paths, ?int $excludeGuidebookId): void
    {
        foreach (array_unique($paths) as $path) {
            if (! is_string($path) || ! str_starts_with($path, 'images/guidebooks/')) {
                continue;
            }
            $stillUsed = Guidebook::query()
                ->when($excludeGuidebookId, fn ($q) => $q->whereKeyNot($excludeGuidebookId))
                ->get(['id', 'content'])
                ->contains(fn (Guidebook $other) => in_array($path, self::photoPaths($other->content ?? []), true));
            if ($stillUsed) {
                continue;
            }
            $full = public_path('images/guidebooks/'.basename($path));
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }

    public function print(Guidebook $guidebook)
    {
        return view('guidebooks.print', ['guidebook' => $guidebook]);
    }

    /** Dimensi asli gambar DOCX: rId => [lebarPx, tinggiPx]. */
    private array $docxMediaSizes = [];

    /** Unduh DOCX valid server-side, foto cover/crew ikut tertanam. */
    public function docx(Guidebook $guidebook)
    {
        $media = []; // rId => [path, ext]
        $this->docxMediaSizes = [];
        $addMedia = function (?string $publicPath) use (&$media): ?string {
            if (! $publicPath) {
                return null;
            }
            $full = public_path($publicPath);
            if (! is_file($full)) {
                return null;
            }
            $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
            if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                return null;
            }
            $id = 'rId'.(count($media) + 10);
            $media[$id] = [$full, $ext === 'jpeg' ? 'jpg' : $ext];
            $size = @getimagesize($full);
            if ($size && $size[0] > 0 && $size[1] > 0) {
                $this->docxMediaSizes[$id] = [(int) $size[0], (int) $size[1]];
            }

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
        foreach (['about', 'doa1', 'doa2', 'tatib', 'back'] as $name) {
            $fixed[$name] = $addMedia('images/guidebook-fixed/'.$name.'.jpg');
        }
        $xml = $this->documentXml($guidebook, $cover1, $cover2, $crewIds, $fixed, $busPhoto, $logo, $hotelPhoto);
        $tmp = tempnam(sys_get_temp_dir(), 'panduan');
        $zip = new ZipArchive;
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

    protected function validated(Request $request, ?Guidebook $existing): array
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
            // Hapus foto manual (mis. foto hotel supaya halaman
            // kamar tidak tampil lagi); upload baru menang atas hapus.
            'remove_photos' => ['nullable', 'array'],
            'remove_photos.*' => ['nullable', 'boolean'],
            'crew_photo_remove' => ['nullable', 'array', 'max:6'],
            'crew_photo_remove.*' => ['nullable', 'boolean'],
        ];
        foreach (Guidebook::EDITABLE as $key) {
            $rules['content.'.$key] = ['nullable', 'string', 'max:20000'];
        }
        // Total kursi bukan teks bebas: tanpa batas ini POST
        // 9999 (tanpa seat_names) tersimpan lalu preview/DOCX
        // merender ribuan kursi. Batas sama dengan editor kursi.
        $rules['content.total_seats'] = ['nullable', 'integer',
            'min:'.Guidebook::MIN_TOTAL_SEATS, 'max:'.Guidebook::MAX_TOTAL_SEATS];
        // Pengaturan nomor kursi per bus, sama-sama angka berbatas.
        $rules['content.seat_start'] = ['nullable', 'integer', 'min:1', 'max:99'];
        $rules['content.seats_left'] = ['nullable', 'integer', 'min:0', 'max:4'];
        $rules['content.seats_right'] = ['nullable', 'integer', 'min:0', 'max:4'];
        $rules['content.back_row_seats'] = ['nullable', 'integer', 'min:0', 'max:8'];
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
        // Normalisasi selalu (bukan hanya saat seat_names dikirim):
        // kosong kembali ke bawaan, data lama di luar batas dijepit.
        // Nilai baru di luar 1–80 sudah ditolak validasi di atas.
        $content['total_seats'] = (string) max(Guidebook::MIN_TOTAL_SEATS,
            min(Guidebook::MAX_TOTAL_SEATS,
                (int) ($content['total_seats'] ?? Guidebook::DEFAULT_TOTAL_SEATS) ?: Guidebook::DEFAULT_TOTAL_SEATS));
        $probe = new Guidebook(['content' => $content]);
        $cfg = $probe->seatConfig();
        if ((int) ($content['seats_left'] ?? 2) + (int) ($content['seats_right'] ?? 2) < 1
            && array_key_exists('seats_left', $data['content'] ?? [])) {
            throw ValidationException::withMessages([
                'content.seats_left' => 'Kursi kiri + kanan lorong minimal 1.']);
        }
        $content['seat_start'] = (string) $cfg['start'];
        $content['seats_left'] = (string) $cfg['left'];
        $content['seats_right'] = (string) $cfg['right'];
        $content['back_row_seats'] = (string) min($cfg['back'], (int) $content['total_seats']);
        $removePhotos = (array) ($data['remove_photos'] ?? []);
        foreach ([1, 2] as $n) {
            if ($request->hasFile('cover_photo_'.$n)) {
                $name = SecureImageUpload::store($request->file('cover_photo_'.$n), public_path('images/guidebooks'), 'cover_photo_'.$n);
                $content['cover_photo_'.$n] = 'images/guidebooks/'.$name;
            } elseif (! empty($removePhotos['cover_photo_'.$n])) {
                $content['cover_photo_'.$n] = '';
            }
        }
        // Editor per kursi: simpan tetap format lama satu nama per baris,
        // baris kosong dipertahankan agar nomor kursi tidak bergeser.
        if (array_key_exists('seat_names', $data) && is_array($data['seat_names'])) {
            $seatNames = array_map(fn ($v) => trim(str_replace(["\r", "\n"], ' ', (string) $v)), array_values($data['seat_names']));
            while ($seatNames && end($seatNames) === '') {
                array_pop($seatNames);
            }
            $content['participants'] = implode("\n", $seatNames);
        }
        if ($request->hasFile('hotel_photo')) {
            $name = SecureImageUpload::store($request->file('hotel_photo'), public_path('images/guidebooks'), 'hotel_photo');
            $content['hotel_photo'] = 'images/guidebooks/'.$name;
        } elseif (! empty($removePhotos['hotel_photo'])) {
            $content['hotel_photo'] = '';
        }
        if ($request->hasFile('bus_photo')) {
            $name = SecureImageUpload::store($request->file('bus_photo'), public_path('images/guidebooks'), 'bus_photo');
            $content['bus_photo'] = 'images/guidebooks/'.$name;
        } elseif (! empty($removePhotos['bus_photo'])) {
            $content['bus_photo'] = '';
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
                if (! empty($data['crew_photo_remove'][$i] ?? null)) {
                    $crewPhotos[$i] = '';
                }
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
            foreach ((array) ($data['crew_photo_remove'] ?? []) as $i => $remove) {
                if ($remove && (int) $i < 6) {
                    $crewPhotos[(int) $i] = '';
                }
            }
            foreach ((array) $request->file('crew_photos', []) as $i => $file) {
                if ($file && (int) $i < 6) {
                    $name = SecureImageUpload::store($file, public_path('images/guidebooks'), 'crew_photos.'.$i);
                    $crewPhotos[(int) $i] = 'images/guidebooks/'.$name;
                }
            }
            $content['crew_photos'] = array_slice($crewPhotos, 0, 6, true);
        }
        // Foto lama yang tidak lagi dirujuk content baru (diganti,
        // dihapus manual, crew berkurang) dihapus pemanggil setelah
        // data tersimpan; kunci _orphan_photos tidak ikut disimpan.
        $orphans = array_values(array_diff(
            self::photoPaths($existing?->content ?? []),
            self::photoPaths($content)));

        return ['title' => $data['title'], 'content' => $content, '_orphan_photos' => $orphans];
    }

    /**
     * Gambar DOCX pas di dalam kotak maks $cx x $cy EMU dengan rasio
     * aspek asli terjaga (tidak gepeng): sisi yang lebih dulu penuh
     * menentukan skala, sisi lain mengikuti proporsi foto.
     */
    private function imageXml(?string $rId, int $cx, int $cy): string
    {
        if (! $rId) {
            return '';
        }
        if (isset($this->docxMediaSizes[$rId])) {
            [$w, $h] = $this->docxMediaSizes[$rId];
            $scale = min($cx / $w, $cy / $h);
            $cx = max(1, (int) round($w * $scale));
            $cy = max(1, (int) round($h * $scale));
        }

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
            foreach ($head as $h) {
                $out .= $cell($h, true, '00ADED', 'FFFFFF');
            }
            $out .= '</w:tr>';
            foreach ($rows as $r) {
                $out .= '<w:tr>';
                foreach ($r as $c) {
                    $out .= $cell($c);
                } $out .= '</w:tr>';
            }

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
        // Crew sebagai grid tabel tanpa garis (2 kolom, 3 kolom bila
        // 5-6 orang) seperti preview, bukan menumpuk vertikal.
        $crewRows = $g->crewRows();
        $crewCols = count($crewRows) > 4 ? 3 : 2;
        $crewImgW = $crewCols === 3 ? 2057400 : 3200400;
        $crewImgH = $crewCols === 3 ? 2743200 : 3657600;
        if ($crewRows !== []) {
            $body .= '<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/></w:tblPr>';
        }
        foreach (array_chunk(array_keys($crewRows), $crewCols) as $chunk) {
            $body .= '<w:tr>';
            foreach ($chunk as $i) {
                $c = $crewRows[$i];
                $body .= '<w:tc><w:tcPr><w:tcBorders>'
                    .'<w:top w:val="nil"/><w:left w:val="nil"/><w:bottom w:val="nil"/><w:right w:val="nil"/>'
                    .'</w:tcBorders></w:tcPr>'
                    .$this->imageXml($crewIds[$i] ?? null, $crewImgW, $crewImgH)
                    .$p(trim($c[0]), true, 28, 'FFFFFF', 'F2B800')
                    .$p(trim($c[1]), true, 24, 'F2B800', '0D2A4A')
                    .$p(trim($c[2]), true, 24, 'F2B800', '0D2A4A')
                    .'</w:tc>';
            }
            for ($fill = count($chunk); $fill < $crewCols; $fill++) {
                $body .= '<w:tc><w:p/></w:tc>';
            }
            $body .= '</w:tr>';
        }
        if ($crewRows !== []) {
            $body .= '</w:tbl>';
        }
        $body .= $page.$p($g->field('destination'), true, 52, '00ADED')
            .$p($g->field('itinerary_title'), true, 26, 'E67E22')
            .$p('ITINERARY', true, 28, 'FFFFFF', '00ADED')
            .$p($g->field('date_text'), true, 26, '00ADED')
            .$p($g->field('itinerary_route'), true, 22, '00ADED')
            .$table(['WAKTU', 'AGENDA', 'KETERANGAN'], $g->itineraryRows())
            .$p($g->field('itinerary_note'), true, 20).$page
            .$p('DENAH DUDUK', true, 52, '00ADED');
        $names = $g->participantNames();
        $total = $g->totalSeats();
        $half = (int) ceil($total / 2);
        $rows = [];
        for ($i = 1; $i <= $half; $i++) {
            $j = $i + $half;
            $rows[] = [$g->seatNumber($i), $names[$i - 1] ?? '', $j <= $total ? $g->seatNumber($j) : '', $names[$j - 1] ?? ''];
        }
        $body .= $table(['NO', 'NAMA', 'NO', 'NAMA'], $rows)
            .$p('FASILITAS BUS :', true, 24).$p($g->field('bus_facilities'))
            .$this->imageXml($busPhoto, 4572000, 2286000)
            .$p($g->field('bus_name'), true, 36, 'FFFFFF', 'F2B800');
        // Sama seperti preview/PDF (_sheet): halaman hotel tampil
        // bila kamar ATAU nama hotel ATAU foto hotel terisi, bukan
        // hanya bila denah kamar terisi.
        if ($g->roomRows() || $g->field('hotel_name') !== '' || $g->field('hotel_photo') !== '') {
            $body .= $page.$p('DENAH KAMAR', true, 52, '00ADED')
                .($g->field('hotel_name') !== '' ? $p($g->field('hotel_name'), true, 28, 'E67E22') : '')
                .$this->imageXml($hotelPhoto, 5486400, 2743200)
                .($g->roomRows() ? $table(['KAMAR', 'PENGHUNI'], $g->roomRows()) : '');
        }
        $body .= $page
            .$full($fixed['back'] ?? null);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="360" w:right="360" w:bottom="360" w:left="360"/></w:sectPr></w:body></w:document>';
    }
}
