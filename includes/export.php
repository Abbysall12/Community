<?php
declare(strict_types=1);

/**
 * Sanitize UTF-8 text into clean single-byte printable ASCII for core PDF Helvetica fonts.
 */
function pdf_ascii(string $text): string
{
    $map = [
        "\xE2\x80\x94" => '-', "\xE2\x80\x93" => '-', "\xE2\x80\x98" => "'", "\xE2\x80\x99" => "'",
        "\xE2\x80\x9C" => '"', "\xE2\x80\x9D" => '"', "\xE2\x80\xA6" => '...', "\xE2\x80\xA2" => '*',
        "\xC2\xB7" => '-',
    ];
    $clean = strtr($text, $map);
    $clean = preg_replace('/[^\x20-\x7E]/', ' ', $clean) ?? '';
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $clean);
}

/**
 * Fit text inside a PDF cell width (~5pt average per glyph at 8.5pt font).
 */
function pdf_fit(string $text, float $colWidthPt): string
{
    $maxChars = max(4, (int)floor(($colWidthPt - 10) / 4.7));
    $clean = trim(preg_replace('/\s+/', ' ', $text) ?? '');
    if (strlen($clean) > $maxChars) {
        $clean = substr($clean, 0, max(1, $maxChars - 3)) . '...';
    }
    return pdf_ascii($clean);
}

/**
 * Stream a multi-page A4 Landscape PDF report with no external library dependencies.
 *
 * @param array<int, array{label:string, value:string}> $summary
 * @param array<int, array{label:string, width:float}> $columns
 * @param array<int, array<int, string>> $rows
 */
function export_pdf_report(string $title, string $subtitle, array $summary, array $columns, array $rows, string $filename): never
{
    $pageW = 841.89;
    $pageH = 595.28;
    $margin = 34.0;
    $usableW = $pageW - ($margin * 2);

    $totalWeight = array_sum(array_map(static fn(array $c): float => $c['width'], $columns));
    $colWidths = array_map(static fn(array $c): float => ($c['width'] / max(1.0, $totalWeight)) * $usableW, $columns);

    $rowH = 20.0;
    $headerH = 24.0;
    $firstTableTop = $pageH - 134.0;
    $contTableTop = $pageH - 68.0;
    $tableBottom = 42.0;

    $pages = [];
    $rowIndex = 0;
    $totalRows = count($rows);

    do {
        $isFirst = empty($pages);
        $topY = $isFirst ? $firstTableTop : $contTableTop;
        $maxRows = max(1, (int)floor(($topY - $headerH - $tableBottom) / $rowH));
        $slice = array_slice($rows, $rowIndex, $maxRows);
        $rowIndex += count($slice);
        $pages[] = ['isFirst' => $isFirst, 'topY' => $topY, 'rows' => $slice];
    } while ($rowIndex < $totalRows);

    $totalPages = count($pages);
    $streams = [];

    foreach ($pages as $idx => $pg) {
        $s = '';
        if ($pg['isFirst']) {
            // Deep forest green header banner
            $s .= sprintf("0.067 0.369 0.204 rg %.2F %.2F %.2F %.2F re f\n", $margin, $pageH - 72.0, $usableW, 46.0);
            $s .= sprintf("BT /F2 14 Tf 1 1 1 rg %.2F %.2F Td (%s) Tj ET\n", $margin + 14.0, $pageH - 46.0, pdf_ascii($title));
            $s .= sprintf("BT /F1 8.5 Tf 0.85 0.95 0.89 rg %.2F %.2F Td (%s) Tj ET\n", $margin + 14.0, $pageH - 62.0, pdf_ascii($subtitle));

            // Summary KPI strip
            if ($summary) {
                $kpiW = $usableW / count($summary);
                $kpiY = $pageH - 118.0;
                foreach ($summary as $kIdx => $kpi) {
                    $kx = $margin + ($kIdx * $kpiW);
                    $s .= sprintf("0.96 0.98 0.96 rg 0.86 0.90 0.88 RG %.2F %.2F %.2F 36 re B\n", $kx, $kpiY, $kpiW - 6.0);
                    $s .= sprintf("BT /F1 7.5 Tf 0.36 0.44 0.39 rg %.2F %.2F Td (%s) Tj ET\n", $kx + 8.0, $kpiY + 23.0, pdf_ascii($kpi['label']));
                    $s .= sprintf("BT /F2 11.5 Tf 0.05 0.23 0.13 rg %.2F %.2F Td (%s) Tj ET\n", $kx + 8.0, $kpiY + 8.0, pdf_ascii($kpi['value']));
                }
            }
        } else {
            $s .= sprintf("BT /F2 11 Tf 0.05 0.23 0.13 rg %.2F %.2F Td (%s - Continued) Tj ET\n", $margin, $pageH - 44.0, pdf_ascii($title));
        }

        // Table Header Row
        $y = $pg['topY'];
        $s .= sprintf("0.90 0.96 0.92 rg 0.80 0.87 0.83 RG %.2F %.2F %.2F %.2F re B\n", $margin, $y - $headerH, $usableW, $headerH);
        $cx = $margin;
        foreach ($columns as $cIdx => $col) {
            $w = $colWidths[$cIdx];
            $s .= sprintf("BT /F2 8.5 Tf 0.05 0.23 0.13 rg %.2F %.2F Td (%s) Tj ET\n", $cx + 6.0, $y - 15.5, pdf_fit($col['label'], $w));
            $cx += $w;
        }
        $y -= $headerH;

        // Data Rows
        if (!$pg['rows']) {
            $s .= sprintf("1 1 1 rg 0.88 0.91 0.89 RG %.2F %.2F %.2F %.2F re B\n", $margin, $y - $rowH, $usableW, $rowH);
            $s .= sprintf("BT /F1 8.5 Tf 0.36 0.44 0.39 rg %.2F %.2F Td (No matching records found.) Tj ET\n", $margin + 8.0, $y - 13.5);
        } else {
            foreach ($pg['rows'] as $rIdx => $row) {
                $fill = ($rIdx % 2 === 1) ? '0.97 0.985 0.975' : '1 1 1';
                $s .= sprintf("%s rg 0.88 0.91 0.89 RG %.2F %.2F %.2F %.2F re B\n", $fill, $margin, $y - $rowH, $usableW, $rowH);
                $cx = $margin;
                foreach ($columns as $cIdx => $col) {
                    $w = $colWidths[$cIdx];
                    $val = (string)($row[$cIdx] ?? '');
                    $s .= sprintf("BT /F1 8.2 Tf 0.09 0.17 0.12 rg %.2F %.2F Td (%s) Tj ET\n", $cx + 6.0, $y - 13.5, pdf_fit($val, $w));
                    $cx += $w;
                }
                $y -= $rowH;
            }
        }

        // Footer
        $s .= sprintf("BT /F1 8 Tf 0.40 0.48 0.43 rg %.2F 22 Td (Community Shelf / Kaduolan Subdivision) Tj ET\n", $margin);
        $s .= sprintf("BT /F1 8 Tf 0.40 0.48 0.43 rg %.2F 22 Td (Page %d of %d) Tj ET\n", $pageW - $margin - 56.0, $idx + 1, $totalPages);
        $streams[] = $s;
    }

    // Build PDF Object Graph
    $objects = [];
    $objects[] = "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n";
    $pageObjIds = [];
    $nextId = 5;
    foreach ($streams as $stream) {
        $pageObjIds[] = $nextId;
        $nextId += 2;
    }
    $kids = implode(' ', array_map(static fn(int $id): string => $id . ' 0 R', $pageObjIds));
    $objects[] = "2 0 obj << /Type /Pages /Kids [$kids] /Count $totalPages >> endobj\n";
    $objects[] = "3 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj\n";
    $objects[] = "4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >> endobj\n";

    foreach ($streams as $idx => $stream) {
        $pId = $pageObjIds[$idx];
        $cId = $pId + 1;
        $objects[] = "$pId 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 841.89 595.28] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents $cId 0 R >> endobj\n";
        $objects[] = "$cId 0 obj << /Length " . strlen($stream) . " >>\nstream\n$stream\nendstream\nendobj\n";
    }

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $obj) {
        $offsets[] = strlen($pdf);
        $pdf .= $obj;
    }
    $xrefPos = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i <= count($objects); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer << /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n$xrefPos\n%%EOF";

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, max-age=0, must-revalidate');
    echo $pdf;
    exit;
}

/**
 * Convert 0-based column index to Excel column letters (0 -> A, 25 -> Z, 26 -> AA).
 */
function xlsx_col_ref(int $colIndex): string
{
    $ref = '';
    $n = $colIndex;
    do {
        $ref = chr(65 + ($n % 26)) . $ref;
        $n = intdiv($n, 26) - 1;
    } while ($n >= 0);
    return $ref;
}

function xlsx_xml_escape(string $val): string
{
    return htmlspecialchars($val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/**
 * Build a worksheet XML string with bold green headers and auto-sized column widths.
 *
 * @param array<int, string> $headers
 * @param array<int, array<int, string|int|float>> $rows
 */
function xlsx_sheet_xml(array $headers, array $rows): string
{
    $widths = array_map(static fn(string $h): int => max(12, min(48, strlen($h) + 5)), $headers);
    foreach ($rows as $row) {
        foreach ($row as $cIdx => $cell) {
            $len = strlen((string)$cell) + 3;
            if ($len > ($widths[$cIdx] ?? 12)) {
                $widths[$cIdx] = min(52, $len);
            }
        }
    }

    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols>';
    foreach ($widths as $cIdx => $w) {
        $colNum = $cIdx + 1;
        $xml .= '<col min="' . $colNum . '" max="' . $colNum . '" width="' . $w . '" customWidth="1"/>';
    }
    $xml .= '</cols><sheetData>';

    // Header row (style 1)
    $xml .= '<row r="1" ht="22" customHeight="1">';
    foreach ($headers as $cIdx => $h) {
        $ref = xlsx_col_ref($cIdx) . '1';
        $xml .= '<c r="' . $ref . '" t="inlineStr" s="1"><is><t>' . xlsx_xml_escape($h) . '</t></is></c>';
    }
    $xml .= '</row>';

    // Data rows (style 2 / 3)
    foreach ($rows as $rIdx => $row) {
        $rowNum = $rIdx + 2;
        $style = ($rIdx % 2 === 1) ? 3 : 2;
        $xml .= '<row r="' . $rowNum . '">';
        foreach ($headers as $cIdx => $unused) {
            $ref = xlsx_col_ref($cIdx) . $rowNum;
            $val = $row[$cIdx] ?? '';
            if (is_int($val) || is_float($val)) {
                $xml .= '<c r="' . $ref . '" s="' . $style . '"><v>' . $val . '</v></c>';
            } else {
                $xml .= '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t>' . xlsx_xml_escape((string)$val) . '</t></is></c>';
            }
        }
        $xml .= '</row>';
    }

    $xml .= '</sheetData></worksheet>';
    return $xml;
}

/**
 * Pack in-memory files into a valid ZIP archive using zlib (no ext-zip needed).
 *
 * @param array<string, string> $entries
 */
function build_zip_binary(array $entries): string
{
    $local = '';
    $central = '';
    $offset = 0;
    $count = 0;

    foreach ($entries as $name => $data) {
        $crc = crc32($data);
        $uncompressedSize = strlen($data);
        $compressed = gzdeflate($data, 6);
        if ($compressed === false) {
            $compressed = $data;
            $method = 0;
        } else {
            $method = 8;
        }
        $compressedSize = strlen($compressed);
        $nameLen = strlen($name);

        $localHeader = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, $method, 0, 0, $crc, $compressedSize, $uncompressedSize, $nameLen, 0);
        $local .= $localHeader . $name . $compressed;

        $centralHeader = pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, $method, 0, 0, $crc, $compressedSize, $uncompressedSize, $nameLen, 0, 0, 0, 0, 0, $offset);
        $central .= $centralHeader . $name;

        $offset = strlen($local);
        $count++;
    }

    $eocd = pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), strlen($local), 0);
    return $local . $central . $eocd;
}

/**
 * Stream a genuine multi-sheet OOXML .xlsx Excel workbook.
 *
 * @param array<int, array{name:string, headers:array<int, string>, rows:array<int, array<int, string|int|float>>}> $sheets
 */
function export_xlsx_report(string $filename, array $sheets): never
{
    $entries = [];
    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';

    $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/relationships"><sheets>';
    $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

    foreach ($sheets as $idx => $sheet) {
        $num = $idx + 1;
        $sheetPath = "xl/worksheets/sheet{$num}.xml";
        $safeName = substr(preg_replace('/[\\\\\\/?*\\[\\]:]/', '', $sheet['name']) ?: "Sheet{$num}", 0, 31);
        $contentTypes .= '<Override PartName="/' . $sheetPath . '" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $workbookXml .= '<sheet name="' . xlsx_xml_escape($safeName) . '" sheetId="' . $num . '" r:id="rId' . $num . '"/>';
        $wbRels .= '<Relationship Id="rId' . $num . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $num . '.xml"/>';
        $entries[$sheetPath] = xlsx_sheet_xml($sheet['headers'], $sheet['rows']);
    }

    $contentTypes .= '</Types>';
    $workbookXml .= '</sheets></workbook>';
    $wbRels .= '</Relationships>';

    $entries['[Content_Types].xml'] = $contentTypes;
    $entries['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';
    $entries['xl/workbook.xml'] = $workbookXml;
    $entries['xl/_rels/workbook.xml.rels'] = $wbRels;
    $entries['xl/styles.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="2">'
        . '<font><sz val="10"/><name val="Calibri"/><color rgb="FF162B1F"/></font>'
        . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>'
        . '</fonts>'
        . '<fills count="4">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF115E34"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFF4F9F5"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left style="thin"><color rgb="FFDCE6E0"/></left><right style="thin"><color rgb="FFDCE6E0"/></right><top style="thin"><color rgb="FFDCE6E0"/></top><bottom style="thin"><color rgb="FFDCE6E0"/></bottom><diagonal/></border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="4">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1"><alignment vertical="center"/></xf>'
        . '</cellXfs>'
        . '</styleSheet>';

    $binary = build_zip_binary($entries);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($binary));
    header('Cache-Control: private, max-age=0, must-revalidate');
    echo $binary;
    exit;
}
