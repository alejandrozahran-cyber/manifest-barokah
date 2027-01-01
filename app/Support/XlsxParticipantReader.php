<?php

namespace App\Support;

use Throwable;
use XMLReader;
use ZipArchive;

/**
 * A deliberately small, read-only XLSX subset: one ordinary worksheet,
 * shared/inline strings and literal numbers. Never extract ZIP files,
 * execute formulas, resolve external parts, or interpret number formats.
 */
final class XlsxParticipantReader
{
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const DOC_RELS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const PKG_RELS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private const CONTENT_TYPES = 'http://schemas.openxmlformats.org/package/2006/content-types';

    private const XLSX_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml';

    private const MAX_ARCHIVE = 5 * 1024 * 1024;

    private const MAX_TOTAL = 16 * 1024 * 1024;

    private const MAX_ENTRY = 4 * 1024 * 1024;

    private const MAX_ENTRIES = 128;

    private const MAX_RATIO = 250;

    private const MAX_NODES = 150000;

    private const MAX_TEXT = 4096;

    private const MAX_LOGICAL_TEXT = 4 * 1024 * 1024;

    private const MAX_COLUMNS = 64;

    private const MAX_ROW_ELEMENTS = 5000;

    private const MAX_CELLS = 30000;

    private const MAX_SHARED = 20000;

    /** @return list<array{line:int,cells:array<int,array{text:string,numeric:bool}>}>|array{error:string} */
    public static function read(string $path): array
    {
        if (! class_exists(ZipArchive::class) || ! class_exists(XMLReader::class)) {
            return ['error' => 'Pembacaan Excel belum tersedia di server. Gunakan CSV sementara.'];
        }

        try {
            $size = @filesize($path);
            if ($size === false || $size < 4 || $size > self::MAX_ARCHIVE) {
                self::fail('File Excel maksimal 5 MB dan tidak boleh kosong.');
            }
            $zip = new ZipArchive;
            if (@$zip->open($path, ZipArchive::RDONLY) !== true) {
                self::fail('File Excel (.xlsx) rusak atau bukan workbook yang didukung.');
            }
            try {
                $parts = self::readParts($zip);
            } finally {
                $zip->close();
            }

            // Parse OPC relationships rather than guessing sheet1.xml;
            // the first worksheet is determined by actual workbook order.
            $root = self::relationships($parts, '_rels/.rels', '');
            $office = array_values(array_filter($root, fn ($rel) => $rel['type'] === self::DOC_RELS.'/officeDocument'));
            if (count($office) !== 1 || $office[0]['target'] !== 'xl/workbook.xml') {
                self::fail('Struktur workbook Excel tidak didukung.');
            }
            self::validateContentTypes($parts);
            $rels = self::relationships($parts, 'xl/_rels/workbook.xml.rels', 'xl/');
            // Reject external targets in every relationship part, even in
            // subsequently ignored worksheets.
            foreach (array_keys($parts) as $part) {
                if (preg_match('~^xl/worksheets/_rels/sheet[0-9]+\.xml\.rels$~D', $part) === 1) {
                    self::relationships($parts, $part, 'xl/worksheets/');
                }
            }
            $first = self::firstWorksheet($parts['xl/workbook.xml']);
            $selected = $rels[$first] ?? null;
            if ($selected === null || $selected['type'] !== self::DOC_RELS.'/worksheet'
                || preg_match('~^xl/worksheets/sheet[0-9]+\.xml$~D', $selected['target']) !== 1) {
                self::fail('Lembar kerja pertama tidak ditemukan atau tidak didukung.');
            }
            $shared = [];
            foreach ($rels as $rel) {
                if ($rel['type'] === self::DOC_RELS.'/sharedStrings') {
                    if ($rel['target'] !== 'xl/sharedStrings.xml') {
                        self::fail('Daftar teks Excel tidak didukung.');
                    }
                    $shared = self::sharedStrings($parts['xl/sharedStrings.xml']);
                }
            }

            return self::worksheet($parts[$selected['target']], $shared);
        } catch (XlsxReadException $e) {
            return ['error' => $e->getMessage()];
        } catch (Throwable) {
            // No parser/ZIP internals or uploaded cell text in error output.
            return ['error' => 'File Excel rusak atau tidak didukung.'];
        }
    }

    private static function fail(string $message): never
    {
        throw new XlsxReadException($message);
    }

    /** @return array<string,string> */
    private static function readParts(ZipArchive $zip): array
    {
        if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) {
            self::fail('Struktur file Excel terlalu besar atau tidak didukung.');
        }
        $parts = [];
        $seen = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                self::fail('File Excel rusak.');
            }
            $name = $stat['name'];
            $size = $stat['size'];
            $compressed = $stat['comp_size'];
            $key = strtolower($name);
            if (isset($seen[$key]) || ! is_int($size) || ! is_int($compressed)
                || $size < 0 || $compressed < 0 || $compressed > self::MAX_ARCHIVE
                || ! in_array($stat['comp_method'], [ZipArchive::CM_STORE, ZipArchive::CM_DEFLATE], true)
                || ($stat['encryption_method'] ?? 0) !== 0) {
                self::fail('Struktur atau kompresi file Excel tidak didukung.');
            }
            $seen[$key] = true;
            if ($zip->getExternalAttributesIndex($i, $system, $attributes)
                && $system === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000) {
                self::fail('Struktur file Excel tidak didukung.');
            }
            if (in_array($name, [
                '_rels/', 'docProps/', 'xl/', 'xl/_rels/', 'xl/theme/', 'xl/worksheets/',
                'xl/worksheets/_rels/', 'xl/tables/',
            ], true) && $size === 0) {
                continue;
            }
            if (! self::supportedPart($name)) {
                self::fail('File Excel berisi komponen yang tidak didukung (misalnya makro, tautan luar, atau objek tertanam). Gunakan workbook .xlsx biasa.');
            }
            $total += $size;
            if ($size > self::MAX_ENTRY || $total > self::MAX_TOTAL
                || ($size > 0 && ($compressed === 0 || $size > $compressed * self::MAX_RATIO))) {
                self::fail('Isi file Excel terlalu besar setelah dibuka. Gunakan template sederhana dan pecah file.');
            }
            // Bound actual reads, not only central-directory declarations.
            $content = @$zip->getFromIndex($i, min(self::MAX_ENTRY + 1, $size + 1));
            if ($content === false || strlen($content) !== $size
                || hash('crc32b', $content) !== sprintf('%08x', $stat['crc'])) {
                self::fail('File Excel rusak atau dilindungi sandi.');
            }
            if (! mb_check_encoding($content, 'UTF-8') || str_contains($content, "\0")
                || preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $content) === 1
                || (preg_match('/^(?:\xEF\xBB\xBF)?\s*<\?xml[^?]*\bencoding\s*=\s*["\']([^"\']+)["\']/i', $content, $match) === 1
                    && strcasecmp($match[1], 'UTF-8') !== 0)) {
                self::fail('File Excel mengandung XML yang tidak aman atau tidak didukung.');
            }
            $parts[$name] = $content;
        }
        foreach (['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels'] as $required) {
            if (! isset($parts[$required])) {
                self::fail('File bukan workbook Excel (.xlsx) yang lengkap.');
            }
        }

        return $parts;
    }

    private static function supportedPart(string $name): bool
    {
        return in_array($name, [
            '[Content_Types].xml', '_rels/.rels', 'docProps/app.xml',
            'docProps/core.xml', 'docProps/custom.xml', 'xl/workbook.xml',
            'xl/_rels/workbook.xml.rels', 'xl/sharedStrings.xml', 'xl/styles.xml',
        ], true) || preg_match('~^(?:xl/theme/theme[0-9]+\.xml|xl/worksheets/sheet[0-9]+\.xml|xl/worksheets/_rels/sheet[0-9]+\.xml\.rels|xl/tables/table[0-9]+\.xml)$~D', $name) === 1;
    }

    /**
     * Stream XML nodes without DOM/tree expansion. DTDs/entities and
     * alternative encodings already rejected in readParts().
     */
    private static function scan(string $xml, string $rootName, string $namespace, callable $visit): void
    {
        $old = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = new XMLReader;
        try {
            if (! $reader->XML($xml, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT)) {
                self::fail('XML dalam file Excel rusak.');
            }
            $reader->setParserProperty(XMLReader::LOADDTD, false);
            $reader->setParserProperty(XMLReader::SUBST_ENTITIES, false);
            $reader->setParserProperty(XMLReader::VALIDATE, false);
            $nodes = 0;
            $foundRoot = false;
            while ($reader->read()) {
                if (++$nodes > self::MAX_NODES || $reader->depth > 32 || $reader->attributeCount > 40
                    || $reader->nodeType === XMLReader::DOC_TYPE || $reader->nodeType === XMLReader::ENTITY_REF) {
                    self::fail('Struktur XML Excel terlalu rumit atau tidak didukung.');
                }
                if ($reader->nodeType === XMLReader::ELEMENT && ! $foundRoot) {
                    if ($reader->localName !== $rootName || $reader->namespaceURI !== $namespace || $reader->depth !== 0) {
                        self::fail('Format XML workbook Excel tidak didukung.');
                    }
                    $foundRoot = true;
                }
                $visit($reader);
            }
            if (! $foundRoot || libxml_get_last_error() !== false) {
                self::fail('XML dalam file Excel tidak lengkap atau rusak.');
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($old);
        }
    }

    /** @param array<string,string> $parts
     * @return array<string,array{type:string,target:string}> */
    private static function relationships(array $parts, string $part, string $base): array
    {
        $rels = [];
        self::scan($parts[$part], 'Relationships', self::PKG_RELS, function (XMLReader $r) use ($parts, $base, &$rels) {
            if (! self::element($r, 'Relationship', self::PKG_RELS) || $r->depth !== 1) {
                return;
            }
            $id = $r->getAttribute('Id');
            $type = $r->getAttribute('Type');
            $target = $r->getAttribute('Target');
            $mode = $r->getAttribute('TargetMode');
            if ($id === null || $id === '' || strlen($id) > 100 || isset($rels[$id])
                || $type === null || $target === null || $target === ''
                || ($mode !== null && strcasecmp($mode, 'Internal') !== 0)
                || preg_match('~[:\\\\%?#\x00-\x20]~', $target) === 1 || str_starts_with($target, '//')) {
                self::fail('Tautan luar atau referensi workbook Excel yang tidak aman tidak diterima.');
            }
            $normalized = [];
            foreach (explode('/', str_starts_with($target, '/') ? substr($target, 1) : $base.$target) as $segment) {
                if ($segment === '..') {
                    if ($normalized === []) {
                        self::fail('Referensi workbook Excel tidak aman.');
                    }
                    array_pop($normalized);
                } elseif ($segment === '' || $segment === '.') {
                    self::fail('Referensi workbook Excel tidak didukung.');
                } else {
                    $normalized[] = $segment;
                }
            }
            $resolved = implode('/', $normalized);
            if (! isset($parts[$resolved]) || ! self::supportedPart($resolved)) {
                self::fail('File Excel berisi referensi bagian yang tidak tersedia atau tidak didukung.');
            }
            $rels[$id] = ['type' => $type, 'target' => $resolved];
        });

        return $rels;
    }

    private static function validateContentTypes(array $parts): void
    {
        $normalWorkbook = false;
        self::scan($parts['[Content_Types].xml'], 'Types', self::CONTENT_TYPES, function (XMLReader $r) use (&$normalWorkbook) {
            if ($r->nodeType !== XMLReader::ELEMENT || $r->depth !== 1) {
                return;
            }
            $type = (string) $r->getAttribute('ContentType');
            if (preg_match('/macroenabled|vba|externalLink|oleObject|activeX/i', $type) === 1) {
                self::fail('Workbook bermakro atau bertautan eksternal tidak diterima.');
            }
            if ($r->localName === 'Override' && $r->getAttribute('PartName') === '/xl/workbook.xml') {
                if ($type !== self::XLSX_TYPE || $normalWorkbook) {
                    self::fail('Gunakan file workbook Excel .xlsx biasa (tanpa makro).');
                }
                $normalWorkbook = true;
            }
        });
        if (! $normalWorkbook) {
            self::fail('File bukan workbook Excel .xlsx biasa.');
        }
    }

    private static function firstWorksheet(string $xml): string
    {
        $first = null;
        $inSheets = false;
        self::scan($xml, 'workbook', self::MAIN, function (XMLReader $r) use (&$first, &$inSheets) {
            if (self::element($r, 'externalReferences')) {
                self::fail('Workbook dengan tautan eksternal tidak diterima.');
            }
            if (self::element($r, 'sheets') && $r->depth === 1) {
                $inSheets = ! $r->isEmptyElement;
            } elseif ($r->nodeType === XMLReader::END_ELEMENT && $r->localName === 'sheets' && $r->depth === 1) {
                $inSheets = false;
            }
            if ($first === null && $inSheets && self::element($r, 'sheet') && $r->depth === 2) {
                $state = $r->getAttribute('state');
                if ($state !== null && $state !== 'visible') {
                    self::fail('Lembar pertama tersembunyi. Tampilkan lembar peserta dan letakkan paling depan.');
                }
                $first = $r->getAttributeNs('id', self::DOC_RELS);
                if ($first === null || $first === '') {
                    self::fail('Lembar kerja pertama tidak valid.');
                }
            }
        });
        if ($first === null) {
            self::fail('Tidak ada lembar kerja dalam file Excel.');
        }

        return $first;
    }

    /** @return list<string> */
    private static function sharedStrings(string $xml): array
    {
        $strings = [];
        $si = null;
        $textDepth = null;
        $rich = false;
        $bytes = 0;
        self::scan($xml, 'sst', self::MAIN, function (XMLReader $r) use (&$strings, &$si, &$textDepth, &$rich, &$bytes) {
            if (self::element($r, 'si') && $r->depth === 1) {
                if (count($strings) >= self::MAX_SHARED) {
                    self::fail('Daftar teks Excel terlalu besar.');
                }
                $si = '';
                if ($r->isEmptyElement) {
                    $strings[] = '';
                    $si = null;
                }
            } elseif ($si !== null && self::element($r, 'r') && $r->depth === 2) {
                $rich = ! $r->isEmptyElement;
            } elseif ($si !== null && self::element($r, 't')
                && ($r->depth === 2 || ($rich && $r->depth === 3)) && ! $r->isEmptyElement) {
                $textDepth = $r->depth;
            } elseif ($textDepth !== null && $r->nodeType === XMLReader::ELEMENT) {
                self::fail('Markup dalam daftar teks Excel tidak didukung.');
            } elseif ($textDepth !== null && self::textNode($r)) {
                self::append($si, $r->value);
            } elseif ($r->nodeType === XMLReader::END_ELEMENT) {
                if ($r->depth === $textDepth) {
                    $textDepth = null;
                }
                if ($r->depth === 2 && $r->localName === 'r') {
                    $rich = false;
                }
                if ($r->depth === 1 && $r->localName === 'si' && $si !== null) {
                    $bytes += strlen($si);
                    if ($bytes > self::MAX_ENTRY) {
                        self::fail('Daftar teks Excel terlalu besar.');
                    }
                    $strings[] = $si;
                    $si = null;
                }
            }
        });

        return $strings;
    }

    private static function worksheet(string $xml, array $shared): array
    {
        $rows = [];
        $line = 0;
        $rowElements = 0;
        $cellsSeen = 0;
        $logicalBytes = 0;
        $cells = null;
        $col = -1;
        $cell = null;
        $textDepth = null;
        $textKind = null;
        $sheetData = false;
        $seenSheetData = false;
        $rich = false;
        $finishCell = function () use (&$cell, &$cells, &$textDepth, &$textKind, &$rich, &$col, &$logicalBytes, $shared) {
            if ($cell === null) {
                return;
            }
            $value = $cell['value'];
            $numeric = $cell['type'] === 'n';
            if ($cell['type'] === 's' && $value !== '') {
                if (! preg_match('/^\d{1,8}$/D', $value) || ! array_key_exists((int) $value, $shared)) {
                    self::fail('Referensi teks sel Excel tidak valid.');
                }
                $value = $shared[(int) $value];
            } elseif ($cell['type'] === 'inlineStr') {
                $value = $cell['inline'];
            } elseif ($cell['type'] !== 'n' && $cell['type'] !== 's') {
                self::fail('Tipe sel Excel tidak didukung. Gunakan teks atau angka biasa.');
            }
            if ($value !== '') {
                // Repeated references to one long shared string must not
                // expand into an unbounded logical row/preview payload.
                $logicalBytes += strlen($value);
                if ($logicalBytes > self::MAX_LOGICAL_TEXT) {
                    self::fail('Total isi sel Excel terlalu besar. Pecah file menjadi beberapa bagian.');
                }
                $cells[$col] = ['text' => $value, 'numeric' => $numeric];
            }
            $cell = null;
            $textDepth = null;
            $textKind = null;
            $rich = false;
        };
        $finishRow = function () use (&$rows, &$cells, &$line) {
            if ($cells !== null && array_filter($cells, fn ($c) => trim($c['text']) !== '') !== []) {
                // One header and at most 1,000 nonempty participant rows.
                if (count($rows) >= ParticipantImport::MAX_ROWS + 1) {
                    self::fail('File melebihi batas '.ParticipantImport::MAX_ROWS.' baris peserta; pecah menjadi beberapa bagian.');
                }
                $rows[] = ['line' => $line, 'cells' => $cells];
            }
            $cells = null;
        };
        self::scan($xml, 'worksheet', self::MAIN, function (XMLReader $r) use (
            &$line, &$rowElements, &$cellsSeen, &$cells, &$col, &$cell, &$textDepth,
            &$textKind, &$sheetData, &$seenSheetData, &$rich, $finishCell, $finishRow
        ) {
            if (self::element($r, 'f') || (self::element($r, 'c') && in_array($r->getAttribute('t'), ['e', 'str'], true))) {
                self::fail('Lembar pertama mengandung rumus atau sel error. Salin sebagai nilai biasa dulu, lalu unggah kembali.');
            }
            if (self::element($r, 'sheetData') && $r->depth === 1) {
                if ($seenSheetData) {
                    self::fail('Struktur lembar Excel tidak valid.');
                }
                $seenSheetData = true;
                $sheetData = ! $r->isEmptyElement;
            } elseif ($sheetData && self::element($r, 'row') && $r->depth === 2) {
                $raw = $r->getAttribute('r');
                if ($raw !== null && preg_match('/^[1-9]\d{0,6}$/D', $raw) !== 1) {
                    self::fail('Nomor baris Excel tidak valid.');
                }
                $next = $raw === null ? $line + 1 : (int) $raw;
                if (++$rowElements > self::MAX_ROW_ELEMENTS || $next <= $line || $next > 1048576) {
                    self::fail('Baris Excel terlalu banyak atau urutannya tidak valid.');
                }
                $line = $next;
                $cells = [];
                $col = -1;
                if ($r->isEmptyElement) {
                    $finishRow();
                }
            } elseif ($cells !== null && self::element($r, 'c') && $r->depth === 3) {
                if (++$cellsSeen > self::MAX_CELLS || $cell !== null) {
                    self::fail('Lembar Excel terlalu besar atau strukturnya tidak valid.');
                }
                $ref = $r->getAttribute('r');
                $next = $ref === null ? $col + 1 : self::columnIndex($ref, $line);
                if ($next <= $col || $next >= self::MAX_COLUMNS) {
                    self::fail('Kolom Excel terlalu banyak atau urutannya tidak valid (maksimal '.self::MAX_COLUMNS.' kolom).');
                }
                $col = $next;
                $cell = [
                    'type' => $r->getAttribute('t') ?: 'n', 'value' => '', 'inline' => '',
                    'seenValue' => false, 'seenInline' => false, 'inInline' => false,
                ];
                if ($r->isEmptyElement) {
                    $finishCell();
                }
            } elseif ($cell !== null && self::element($r, 'v') && $r->depth === 4) {
                if ($cell['seenValue'] || ! in_array($cell['type'], ['n', 's'], true)) {
                    self::fail('Nilai sel Excel ambigu atau tidak valid.');
                }
                $cell['seenValue'] = true;
                if (! $r->isEmptyElement) {
                    $textDepth = $r->depth;
                    $textKind = 'value';
                }
            } elseif ($cell !== null && self::element($r, 'is') && $r->depth === 4) {
                if ($cell['seenInline'] || $cell['type'] !== 'inlineStr') {
                    self::fail('Teks sel Excel ambigu atau tidak valid.');
                }
                $cell['seenInline'] = true;
                $cell['inInline'] = ! $r->isEmptyElement;
            } elseif ($cell !== null && $cell['inInline'] && self::element($r, 'r') && $r->depth === 5) {
                $rich = ! $r->isEmptyElement;
            } elseif ($cell !== null && $cell['inInline'] && self::element($r, 't')
                && ($r->depth === 5 || ($rich && $r->depth === 6)) && ! $r->isEmptyElement) {
                $textDepth = $r->depth;
                $textKind = 'inline';
            } elseif ($cell !== null && $textDepth !== null && $r->nodeType === XMLReader::ELEMENT) {
                self::fail('Markup di dalam nilai sel Excel tidak didukung.');
            } elseif ($cell !== null && $textDepth !== null && self::textNode($r)) {
                self::append($cell[$textKind], $r->value);
            } elseif ($cell !== null && $r->nodeType === XMLReader::ELEMENT && $r->depth === 4) {
                self::fail('Komponen sel Excel tidak didukung.');
            } elseif ($r->nodeType === XMLReader::END_ELEMENT) {
                if ($r->depth === $textDepth) {
                    $textDepth = null;
                    $textKind = null;
                }
                if ($r->depth === 5 && $r->localName === 'r') {
                    $rich = false;
                }
                if ($cell !== null && $r->depth === 4 && $r->localName === 'is') {
                    $cell['inInline'] = false;
                }
                if ($r->depth === 3 && $r->localName === 'c') {
                    $finishCell();
                }
                if ($r->depth === 2 && $r->localName === 'row') {
                    $finishRow();
                }
                if ($r->depth === 1 && $r->localName === 'sheetData') {
                    $sheetData = false;
                }
            }
        });
        if (! $seenSheetData) {
            self::fail('Lembar kerja pertama tidak valid.');
        }

        return $rows;
    }

    private static function columnIndex(string $ref, int $line): int
    {
        if (preg_match('/^([A-Z]{1,3})([1-9]\d{0,6})$/D', $ref, $match) !== 1
            || (int) $match[2] !== $line) {
            self::fail('Alamat sel Excel tidak sesuai nomor baris.');
        }
        $index = 0;
        foreach (str_split($match[1]) as $char) {
            $index = $index * 26 + ord($char) - ord('A') + 1;
        }

        return $index - 1;
    }

    private static function element(XMLReader $r, string $name, string $namespace = self::MAIN): bool
    {
        return $r->nodeType === XMLReader::ELEMENT && $r->localName === $name && $r->namespaceURI === $namespace;
    }

    private static function textNode(XMLReader $r): bool
    {
        return in_array($r->nodeType, [XMLReader::TEXT, XMLReader::CDATA, XMLReader::WHITESPACE, XMLReader::SIGNIFICANT_WHITESPACE], true);
    }

    private static function append(string &$dest, string $value): void
    {
        if (strlen($dest) + strlen($value) > self::MAX_TEXT) {
            self::fail('Isi satu sel Excel terlalu panjang.');
        }
        $dest .= $value;
    }
}
