<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeInterface;
use JsonSerializable;
use Stringable;

/** Dependency-free, standards-compliant OOXML writer for shared hosting. */
final class XlsxWriter
{
    public function build(string $sheet, array $columns, array $rows, array $filters = []): string
    {
        if ($columns === []) throw new \InvalidArgumentException('At least one export column is required.');
        $sheet = $this->sheetName($sheet);
        $xmlRows = [];
        $rowNumber = 1;
        $xmlRows[] = $this->row($rowNumber++, [$sheet], true);
        $xmlRows[] = $this->row($rowNumber++, ['Generated', date('d M Y, h:i A')]);
        foreach ($filters as $label => $value) {
            $value = $this->value($value);
            if ($value !== '') $xmlRows[] = $this->row($rowNumber++, [(string) $label, $value]);
        }
        $rowNumber++;
        $headerRow = $rowNumber;
        $xmlRows[] = $this->row($rowNumber++, array_values($columns), true);
        foreach ($rows as $record) {
            $values = [];
            foreach (array_keys($columns) as $key) $values[] = $this->value(is_array($record) ? ($record[$key] ?? '') : '');
            $xmlRows[] = $this->row($rowNumber++, $values);
        }

        $lastDataRow = max($headerRow, $rowNumber - 1);
        $lastColumn = $this->columnName(count($columns));
        $widths = '';
        $columnNumber = 1;
        foreach ($columns as $label) {
            $width = min(55, max(12, mb_strlen((string) $this->value($label)) + 3));
            $widths .= '<col min="' . $columnNumber . '" max="' . $columnNumber . '" width="' . $width . '" customWidth="1"/>';
            $columnNumber++;
        }

        $worksheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetPr><outlinePr summaryBelow="1" summaryRight="1"/></sheetPr>'
            . '<dimension ref="A1:' . $lastColumn . $lastDataRow . '"/>'
            . '<sheetViews><sheetView workbookViewId="0"/></sheetViews><sheetFormatPr defaultRowHeight="15"/>'
            . '<cols>' . $widths . '</cols><sheetData>' . implode('', $xmlRows) . '</sheetData>'
            . '<autoFilter ref="A' . $headerRow . ':' . $lastColumn . $lastDataRow . '"/>'
            . '<pageMargins left="0.25" right="0.25" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>'
            . '</worksheet>';

        $timestamp = gmdate('Y-m-d\TH:i:s\Z');
        return $this->zip([
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>',
            'docProps/core.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:creator>Udyam Ventures</dc:creator><cp:lastModifiedBy>Udyam Ventures</cp:lastModifiedBy><dcterms:created xsi:type="dcterms:W3CDTF">' . $timestamp . '</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">' . $timestamp . '</dcterms:modified></cp:coreProperties>',
            'docProps/app.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes"><Application>Udyam Ventures</Application><AppVersion>1.0</AppVersion></Properties>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView xWindow="0" yWindow="0" windowWidth="24000" windowHeight="12000"/></bookViews><sheets><sheet name="' . $this->xml($sheet) . '" sheetId="1" state="visible" r:id="rId1"/></sheets><calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => $this->styles(),
            'xl/worksheets/sheet1.xml' => $worksheet,
        ]);
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="0"/><fonts count="2"><font><sz val="11"/><color theme="1"/><name val="Calibri"/><family val="2"/><scheme val="minor"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF183B72"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles><dxfs count="0"/><tableStyles count="0" defaultTableStyle="TableStyleMedium2" defaultPivotStyle="PivotStyleLight16"/></styleSheet>';
    }

    private function row(int $number, array $values, bool $header = false): string
    {
        $cells = '';
        foreach ($values as $index => $rawValue) {
            $reference = $this->columnName($index + 1) . $number;
            $style = $header ? ' s="1"' : '';
            if ((is_int($rawValue) || is_float($rawValue)) && is_finite((float) $rawValue)) {
                $cells .= '<c r="' . $reference . '"' . $style . '><v>' . $rawValue . '</v></c>';
            } else {
                $cells .= '<c r="' . $reference . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">' . $this->xml((string) $this->value($rawValue)) . '</t></is></c>';
            }
        }
        return '<row r="' . $number . '">' . $cells . '</row>';
    }

    private function value(mixed $value): string|int|float
    {
        if ($value === null) return '';
        if (is_int($value) || is_float($value)) return $value;
        if (is_bool($value)) return $value ? 'Yes' : 'No';
        if ($value instanceof DateTimeInterface) return $value->format('Y-m-d H:i:s');
        if ($value instanceof JsonSerializable) $value = $value->jsonSerialize();
        if (is_array($value) || is_object($value)) {
            if ($value instanceof Stringable) return (string) $value;
            $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            return $json === false ? '' : $json;
        }
        return (string) $value;
    }

    private function sheetName(string $value): string
    {
        $value = preg_replace('~[\\\\/?*\[\]:]~u', ' ', $this->utf8($value)) ?: 'Report';
        $value = trim($value, " '");
        return mb_substr($value !== '' ? $value : 'Report', 0, 31);
    }

    private function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $number--;
            $name = chr(65 + ($number % 26)) . $name;
            $number = intdiv($number, 26);
        }
        return $name;
    }

    private function xml(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $this->utf8($value)) ?? '';
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function utf8(string $value): string
    {
        if (mb_check_encoding($value, 'UTF-8')) return $value;
        return mb_convert_encoding($value, 'UTF-8', 'UTF-8, Windows-1252, ISO-8859-1');
    }

    /** Build a ZIP package without requiring the optional ZipArchive extension. */
    private function zip(array $files): string
    {
        $data = '';
        $central = '';
        $offset = 0;
        $count = 0;
        [$time, $date] = $this->dosTime();
        foreach ($files as $name => $content) {
            $name = str_replace('\\', '/', (string) $name);
            $content = (string) $content;
            $compressed = function_exists('gzdeflate') ? gzdeflate($content, 6) : false;
            $method = $compressed !== false && strlen($compressed) < strlen($content) ? 8 : 0;
            $payload = $method === 8 ? $compressed : $content;
            $crc = crc32($content);
            $compressedSize = strlen($payload);
            $size = strlen($content);
            $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, $method, $time, $date, $crc, $compressedSize, $size, strlen($name), 0) . $name . $payload;
            $data .= $local;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, (3 << 8) | 20, 20, 0, $method, $time, $date, $crc, $compressedSize, $size, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
            $offset += strlen($local);
            $count++;
        }
        return $data . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), strlen($data), 0);
    }

    private function dosTime(): array
    {
        $date = getdate();
        return [
            (((int) $date['hours'] & 31) << 11) | (((int) $date['minutes'] & 63) << 5) | (intdiv((int) $date['seconds'], 2) & 31),
            ((((int) $date['year'] - 1980) & 127) << 9) | (((int) $date['mon'] & 15) << 5) | ((int) $date['mday'] & 31),
        ];
    }
}
