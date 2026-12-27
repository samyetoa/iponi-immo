<?php

namespace App\Services;

use App\Models\User;
use ZipArchive;

/** Excel (.xlsx) version of the collections-by-collector report, written without a spreadsheet library. */
class CollectionReportXlsx
{
    public function __construct(private CollectionReportPdf $report) {}

    public function render(User $user, string $period, ?string $zone = null, ?string $collector = null): string
    {
        $rows = $this->report->rows($user, $period, $zone, $collector);
        $head = ['Collector', 'Zones', 'Receipts', 'Cash', 'Mobile Money', 'Bank Transfer', 'Collected', 'Share of total %'];
        $data = [];
        $tot = array_fill_keys(['receipts', 'cash', 'momo', 'bank', 'collected'], 0);
        $grand = array_sum(array_column($rows, 'collected'));
        foreach ($rows as $r) {
            $data[] = [$r['name'], implode(', ', $r['zones']), $r['receipts'], $r['cash'], $r['momo'], $r['bank'], $r['collected'], $grand ? (int) round($r['collected'] / $grand * 100) : 0];
            foreach (array_keys($tot) as $k) {
                $tot[$k] += $r[$k];
            }
        }
        $total = ['TOTAL', '', $tot['receipts'], $tot['cash'], $tot['momo'], $tot['bank'], $tot['collected'], $tot['collected'] ? 100 : 0];

        $sheet = '';
        $n = 0;
        foreach ([[$head, 1], ...array_map(fn ($d) => [$d, 0], $data), [$total, 1]] as [$cells, $style]) {
            $n++;
            $sheet .= '<row r="'.$n.'">';
            foreach ($cells as $i => $v) {
                $ref = chr(65 + $i).$n;
                $sheet .= is_int($v) || is_float($v)
                    ? '<c r="'.$ref.'" s="'.($style ? 1 : 0).'"><v>'.$v.'</v></c>'
                    : '<c r="'.$ref.'" t="inlineStr" s="'.($style ? 1 : 0).'"><is><t>'.htmlspecialchars((string) $v, ENT_XML1).'</t></is></c>';
            }
            $sheet .= '</row>';
        }

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Collections" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf fontId="0" applyFont="1"/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols><col min="1" max="2" width="26" customWidth="1"/><col min="3" max="10" width="16" customWidth="1"/></cols><sheetData>'.$sheet.'</sheetData></worksheet>',
        ];

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        foreach ($files as $name => $xml) {
            $zip->addFromString($name, $xml);
        }
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }
}
