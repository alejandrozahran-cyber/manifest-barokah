<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/** Small static, header-only Excel template with WhatsApp column in Text format. */
final class ParticipantImportTemplate
{
    public static function xlsxDownload(): StreamedResponse
    {
        abort_unless(class_exists(ZipArchive::class), 503, 'Template Excel belum tersedia. Gunakan template CSV sementara.');
        $path = tempnam(sys_get_temp_dir(), 'manifest-xlsx-template-');
        abort_if($path === false, 503, 'Template Excel sementara tidak tersedia.');
        try {
            $zip = new ZipArchive;
            abort_unless($zip->open($path, ZipArchive::OVERWRITE) === true, 503, 'Template Excel sementara tidak tersedia.');
            try {
                foreach (self::parts() as $name => $xml) {
                    abort_unless($zip->addFromString($name, $xml), 503, 'Template Excel sementara tidak tersedia.');
                }
            } finally {
                $zip->close();
            }
            $bytes = file_get_contents($path);
            abort_if($bytes === false || $bytes === '', 503, 'Template Excel sementara tidak tersedia.');
        } finally {
            @unlink($path);
        }

        return response()->streamDownload(fn () => print ($bytes), 'template-import-peserta.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private static function parts(): array
    {
        $doc = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $docRels = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $pkgRels = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $types = 'http://schemas.openxmlformats.org/package/2006/content-types';

        return [
            '[Content_Types].xml' => $doc.'<Types xmlns="'.$types.'">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                .'</Types>',
            '_rels/.rels' => $doc.'<Relationships xmlns="'.$pkgRels.'">'
                .'<Relationship Id="rId1" Type="'.$docRels.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $doc.'<workbook xmlns="'.$main.'" xmlns:r="'.$docRels.'">'
                .'<sheets><sheet name="Peserta" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $doc.'<Relationships xmlns="'.$pkgRels.'">'
                .'<Relationship Id="rId1" Type="'.$docRels.'/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="'.$docRels.'/styles" Target="styles.xml"/></Relationships>',
            'xl/worksheets/sheet1.xml' => $doc.'<worksheet xmlns="'.$main.'">'
                .'<dimension ref="A1:E1"/><cols><col min="1" max="1" width="28" customWidth="1"/>'
                .'<col min="2" max="2" width="23" style="1" customWidth="1"/>'
                .'<col min="3" max="3" width="12" customWidth="1"/>'
                .'<col min="4" max="5" width="24" customWidth="1"/></cols>'
                .'<sheetData><row r="1">'
                .'<c r="A1" t="inlineStr"><is><t>nama</t></is></c>'
                .'<c r="B1" t="inlineStr" s="1"><is><t>whatsapp</t></is></c>'
                .'<c r="C1" t="inlineStr"><is><t>jumlah</t></is></c>'
                .'<c r="D1" t="inlineStr"><is><t>titik_kumpul</t></is></c>'
                .'<c r="E1" t="inlineStr"><is><t>sumber_lead</t></is></c>'
                .'</row></sheetData></worksheet>',
            'xl/styles.xml' => $doc.'<styleSheet xmlns="'.$main.'">'
                .'<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
                .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
                .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        ];
    }
}
