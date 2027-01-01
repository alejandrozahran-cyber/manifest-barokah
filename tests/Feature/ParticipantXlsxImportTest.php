<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Trip;
use App\Models\User;
use App\Support\ParticipantImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

class ParticipantXlsxImportTest extends TestCase
{
    use RefreshDatabase;

    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const DOC_RELS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const PKG_RELS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private function bearer(User $user): array
    {
        [, $token] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
    }

    private function trip(int $quota = 50): Trip
    {
        return Trip::create([
            'name' => 'Trip Excel Sintetis', 'departure_date' => now()->addDays(4)->toDateString(),
            'price_per_person' => 100000, 'seat_quota' => $quota,
        ]);
    }

    private function literal(string $ref, string $text): string
    {
        return '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'
            .htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
    }

    private function row(int $line, string $name, string $phone, string $pax = '1'): string
    {
        return '<row r="'.$line.'">'
            .$this->literal('A'.$line, $name)
            .$this->literal('B'.$line, $phone)
            .'<c r="C'.$line.'"><v>'.$pax.'</v></c></row>';
    }

    private function header(): string
    {
        return '<row r="1">'.$this->literal('A1', 'nama').$this->literal('B1', 'whatsapp')
            .$this->literal('C1', 'jumlah').'</row>';
    }

    /** Synthetic OPC package deliberately points the first logical sheet to sheet2.xml. */
    private function workbook(string $data, array $replace = [], array $extra = []): string
    {
        $parts = [
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
                .'</Types>',
            '_rels/.rels' => '<Relationships xmlns="'.self::PKG_RELS.'"><Relationship Id="rId1" Type="'.self::DOC_RELS.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<workbook xmlns="'.self::MAIN.'" xmlns:r="'.self::DOC_RELS.'"><sheets>'
                .'<sheet name="Peserta" sheetId="2" r:id="rId2"/><sheet name="Bukan peserta" sheetId="1" r:id="rId1"/>'
                .'</sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="'.self::PKG_RELS.'">'
                .'<Relationship Id="rId1" Type="'.self::DOC_RELS.'/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="'.self::DOC_RELS.'/worksheet" Target="/xl/worksheets/sheet2.xml"/>'
                .'<Relationship Id="rId3" Type="'.self::DOC_RELS.'/sharedStrings" Target="sharedStrings.xml"/></Relationships>',
            'xl/sharedStrings.xml' => '<sst xmlns="'.self::MAIN.'" count="2" uniqueCount="2">'
                .'<si><r><t>Nama </t></r><r><t>Rich</t></r></si><si><t>081200000101</t></si></sst>',
            'xl/worksheets/sheet1.xml' => '<worksheet xmlns="'.self::MAIN.'"><sheetData>'
                .$this->header().$this->row(2, 'Bukan Lembar Pertama', '081200000999')
                .'</sheetData></worksheet>',
            'xl/worksheets/sheet2.xml' => '<worksheet xmlns="'.self::MAIN.'"><sheetData>'.$data.'</sheetData></worksheet>',
        ];
        $parts = array_replace($parts, $replace, $extra);
        $path = tempnam(sys_get_temp_dir(), 'xlsx-import-test-');
        $this->assertNotFalse($path);
        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path, ZipArchive::OVERWRITE) === true);
            foreach ($parts as $name => $content) {
                $this->assertTrue($zip->addFromString($name, $content));
                $zip->setCompressionName($name, ZipArchive::CM_DEFLATE);
            }
            $this->assertTrue($zip->close());
            $bytes = file_get_contents($path);
            $this->assertIsString($bytes);

            return $bytes;
        } finally {
            @unlink($path);
        }
    }

    private function upload(string $bytes, string $name = 'peserta.xlsx'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    public function test_preview_is_private_read_only_and_preserves_actual_sheet_and_text_phones(): void
    {
        $trip = $this->trip(4);
        $trip->participants()->create(['name' => 'Peserta Lama', 'whatsapp' => '081200000001', 'pax' => 1]);
        $bytes = $this->workbook($this->header()
            .'<row r="4"><c r="A4" t="s"><v>0</v></c><c r="B4" t="s"><v>1</v></c><c r="C4"><v>2</v></c></row>'
            .$this->row(7, 'Nama Rich', '+6281200000101')
            .'<row r="9">'.$this->literal('A9', 'Nomor Angka').'<c r="B9"><v>6281200000102</v></c><c r="C9"><v>1</v></c></row>'
            .$this->row(15, 'Lewat Kuota', '081200000103', '2')
            .$this->row(17, 'Jumlah Pecahan', '081200000104', '2.9'));
        $admin = User::factory()->operasional()->create();
        $headers = $this->bearer($admin) + ['Idempotency-Key' => 'xlsx-preview-private'];

        $this->post('/api/import/preview', ['trip_id' => $trip->id, 'file' => $this->upload($bytes)], ['Accept' => 'application/json'])
            ->assertUnauthorized();
        $this->post('/api/import/preview', ['trip_id' => $trip->id, 'file' => $this->upload($bytes)], $this->bearer(User::factory()->marketing()->create()))
            ->assertForbidden();
        $this->post('/api/import/preview', ['trip_id' => $trip->id, 'file' => $this->upload($bytes)], $this->bearer(User::factory()->owner()->create()))
            ->assertForbidden();
        $before = DB::table('idempotency_keys')->count();

        $preview = $this->post('/api/import/preview', ['trip_id' => $trip->id, 'file' => $this->upload($bytes)], $headers)
            ->assertOk()->assertJsonPath('data.valid', 1)->assertJsonPath('data.invalid', 4)
            ->assertJsonPath('data.rows.0.line', 4)
            ->assertJsonPath('data.rows.0.name', 'Nama Rich')
            ->assertJsonPath('data.rows.0.whatsapp', '081200000101')
            ->assertJsonPath('data.rows.0.pax', 2)
            ->assertJsonPath('data.rows.1.line', 7)
            ->assertJsonPath('data.rows.2.line', 9)
            ->assertJsonPath('data.rows.3.line', 15)
            ->assertJsonPath('data.rows.4.line', 17);
        $rows = $preview->json('data.rows');
        $this->assertStringContainsString('duplikat', implode(' ', $rows[1]['errors']));
        $this->assertStringContainsString('disimpan sebagai Angka', implode(' ', $rows[2]['errors']));
        $this->assertStringContainsString('kuota', implode(' ', $rows[3]['errors']));
        $this->assertStringContainsString('bilangan bulat', implode(' ', $rows[4]['errors']));
        $this->assertStringContainsString('no-store', (string) $preview->headers->get('Cache-Control'));
        $this->assertSame($before, DB::table('idempotency_keys')->count(), 'Preview must not cache personal row information');
        $this->assertSame(1, $trip->participants()->count());

        $imported = $this->post('/api/import', ['trip_id' => $trip->id, 'file' => $this->upload($bytes)], $headers)
            ->assertCreated()->assertJsonPath('data.imported', 1)->assertJsonPath('data.skipped', 4);
        $this->assertSame([7, 9, 15, 17], array_column($imported->json('data.errors'), 'line'));
        $this->assertDatabaseHas('participants', ['trip_id' => $trip->id, 'name' => 'Nama Rich', 'whatsapp' => '081200000101', 'pax' => 2]);
        $this->assertDatabaseMissing('participants', ['name' => 'Bukan Lembar Pertama']);
    }

    public function test_web_preview_keeps_confirmation_and_valid_only_import(): void
    {
        $trip = $this->trip();
        $user = User::factory()->operasional()->create();
        $bytes = $this->workbook($this->header().$this->row(2, 'Peserta Excel', '081200000101')
            .'<row r="8">'.$this->literal('A8', 'Nomor Hilang Nol').'<c r="B8"><v>81200000102</v></c></row>');
        $resp = $this->actingAs($user)->post(route('participants.import.preview', $trip), ['file' => $this->upload($bytes)])
            ->assertOk()->assertSee('Peserta Excel')->assertSee('Baris 8')->assertSee('disimpan sebagai Angka');
        $this->assertSame(0, $trip->participants()->count());
        $this->assertSame(1, preg_match('/name="preview_token" value="([A-Za-z0-9]{32})"/', $resp->getContent(), $token));
        $this->post(route('participants.import.store', $trip), ['preview_token' => $token[1]])->assertRedirect();
        $this->assertSame(1, $trip->participants()->count());
        $this->assertDatabaseHas('participants', ['name' => 'Peserta Excel', 'whatsapp' => '081200000101']);
        $this->post(route('participants.import.store', $trip), ['preview_token' => $token[1]])->assertRedirect();
        $this->assertSame(1, $trip->participants()->count());
    }

    public function test_template_excel_is_header_only_and_text_whatsapp_format_csv_still_available(): void
    {
        $trip = $this->trip();
        $headers = $this->bearer(User::factory()->operasional()->create());
        $this->getJson("/api/trips/{$trip->id}/import/template", $headers)->assertDownload('template-import-peserta.csv');
        $download = $this->get("/api/trips/{$trip->id}/import/template?format=xlsx", $headers)
            ->assertDownload('template-import-peserta.xlsx');
        $bytes = $download->streamedContent();
        $path = tempnam(sys_get_temp_dir(), 'xlsx-template-check-');
        try {
            file_put_contents($path, $bytes);
            $this->assertSame([], ParticipantImport::parseXlsx($path));
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path) === true);
            $this->assertStringContainsString('min="2" max="2" width="23" style="1"', $zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertStringContainsString('numFmtId="49"', $zip->getFromName('xl/styles.xml'));
            $zip->close();
        } finally {
            @unlink($path);
        }
        $this->post('/api/import/preview', [
            'trip_id' => $trip->id,
            'file' => $this->upload("nama,whatsapp,jumlah\nPeserta CSV,081200000103,1\n", 'peserta.csv'),
        ], $headers)->assertOk()->assertJsonPath('data.rows.0.whatsapp', '081200000103')->assertJsonPath('data.valid', 1);
        $this->post('/api/import', [
            'trip_id' => $trip->id,
            'file' => $this->upload("nama,whatsapp,jumlah\nPeserta CSV,081200000103,1\n", 'peserta.csv'),
        ], $headers)->assertCreated()->assertJsonPath('data.imported', 1);
    }

    public function test_formula_cached_error_ambiguous_values_and_malformed_xml_rejected_without_writes(): void
    {
        $trip = $this->trip();
        $headers = $this->bearer(User::factory()->operasional()->create());
        foreach ([
            '<c r="C2"><f>1+1</f><v>2</v></c>',
            '<c r="C2" t="str"><v>cached</v></c>',
            '<c r="C2" t="e"><v>#DIV/0!</v></c>',
            '<c r="C2"><v>1</v><v>2</v></c>',
            '<c r="C2"><v>1</v>',
        ] as $malicious) {
            $bytes = $this->workbook($this->header().'<row r="2">'.$this->literal('A2', 'Tidak Boleh Masuk')
                .$this->literal('B2', '081200000101').$malicious.'</row>');
            $this->post('/api/import/preview', ['trip_id' => $trip->id, 'file' => $this->upload($bytes)], $headers)
                ->assertUnprocessable()->assertJsonStructure(['message']);
            $this->post('/api/import', ['trip_id' => $trip->id, 'file' => $this->upload($bytes)], $headers)
                ->assertUnprocessable();
        }
        $this->assertSame(0, $trip->participants()->count());
    }

    public function test_external_relationship_dtd_unsupported_zip_parts_and_compression_limits_rejected(): void
    {
        $trip = $this->trip();
        $headers = $this->bearer(User::factory()->operasional()->create());
        $data = $this->header().$this->row(2, 'Tidak Masuk', '081200000101');
        $evil = [
            $this->workbook($data, ['xl/worksheets/sheet2.xml' => '<!DOCTYPE worksheet [<!ENTITY evil SYSTEM "file:///etc/passwd">]><worksheet xmlns="'.self::MAIN.'"><sheetData>&evil;</sheetData></worksheet>']),
            $this->workbook($data, [], ['xl/worksheets/_rels/sheet1.xml.rels' => '<Relationships xmlns="'.self::PKG_RELS.'"><Relationship Id="rId1" Type="'.self::DOC_RELS.'/hyperlink" Target="https://external.invalid" TargetMode="External"/></Relationships>']),
            $this->workbook($data, [], ['xl/vbaProject.bin' => 'macro']),
            $this->workbook($data, [], ['../outside.xml' => '<x/>']),
            $this->workbook($data, [], ['xl/externalLinks/externalLink1.xml' => '<x/>']),
            $this->workbook($data, ['xl/sharedStrings.xml' => str_repeat('a', 4 * 1024 * 1024 + 1)]),
            $this->workbook($data, ['xl/sharedStrings.xml' => str_repeat('a', 500000)]),
            'not a zip',
        ];
        foreach ($evil as $bytes) {
            $this->post('/api/import', ['trip_id' => $trip->id, 'file' => $this->upload($bytes)], $headers)
                ->assertUnprocessable();
        }
        $this->assertSame(0, $trip->participants()->count());
    }

    public function test_repeated_shared_strings_cannot_amplify_logical_preview_beyond_limit(): void
    {
        $data = $this->header();
        // XML/package remains small; every cell refers to the same 4 KB
        // shared-string entry so decoded text would exceed 4 MiB.
        for ($line = 2; $line <= 501; $line++) {
            $data .= '<row r="'.$line.'"><c r="A'.$line.'" t="s"><v>0</v></c>'
                .'<c r="B'.$line.'" t="s"><v>0</v></c><c r="C'.$line.'" t="s"><v>0</v></c></row>';
        }
        $bytes = $this->workbook($data, [
            'xl/sharedStrings.xml' => '<sst xmlns="'.self::MAIN.'"><si><t>'.str_repeat('X', 4096).'</t></si></sst>',
        ]);
        $path = tempnam(sys_get_temp_dir(), 'xlsx-shared-check-');
        try {
            file_put_contents($path, $bytes);
            $error = ParticipantImport::parseXlsx($path);
            $this->assertStringContainsString('Total isi sel Excel terlalu besar', $error['error'] ?? '');
        } finally {
            @unlink($path);
        }
    }

    public function test_row_limit_exact_1000_valid_rows_and_overlimit_rejects_whole_workbook(): void
    {
        $data = $this->header();
        for ($i = 2; $i <= 1001; $i++) {
            $data .= $this->row($i, 'Peserta Uji '.$i, '08120000'.str_pad((string) $i, 4, '0', STR_PAD_LEFT));
        }
        $path = tempnam(sys_get_temp_dir(), 'xlsx-rows-check-');
        try {
            file_put_contents($path, $this->workbook($data));
            $rows = ParticipantImport::parseXlsx($path);
            $this->assertCount(1000, $rows);
            $this->assertSame(1001, $rows[999]['line']);
            file_put_contents($path, $this->workbook($data.$this->row(1002, 'Melebihi Batas', '081200001002')));
            $error = ParticipantImport::parseXlsx($path);
            $this->assertStringContainsString('1000', $error['error'] ?? '');
        } finally {
            @unlink($path);
        }
    }
}
