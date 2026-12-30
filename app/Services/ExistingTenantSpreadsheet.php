<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * The Excel (.xlsx) file of Configuration › Existing tenants, written and read without a spreadsheet library:
 * the template (one row per free shop, ready to fill) and the reading of a filled-in file back into rows.
 */
class ExistingTenantSpreadsheet
{
    /** Column titles, in order. The page finds columns by these titles (see existingTenantsCsv.ts). */
    public const COLUMNS = [
        'Shop code', 'Zone', 'Tenant name', 'Company (optional)', 'Phone', 'Email', 'Language (fr/en)', 'Activity', 'Monthly rent',
        'Billing cycle', 'Start date', 'Paid up to (month)', 'Old debt', 'Debt due date', 'Note', 'Caution held',
    ];

    private const HELP = [
        ['Shop code', 'Code of the shop, as in the app (e.g. A-001). One row per shop.', 'Code de la boutique, comme dans l\'application (ex. A-001). Une ligne par boutique.'],
        ['Zone', 'Where the shop is (filled in for you, for information: not read back).', 'Emplacement de la boutique (déjà rempli, pour information : non relu).'],
        ['Tenant name', 'Full name of the tenant, shown everywhere in the app.', 'Nom complet du locataire, affiché partout dans l\'application.'],
        ['Company (optional)', 'Name of the tenant\'s business, if any.', 'Nom du commerce du locataire, s\'il y en a un.'],
        ['Phone', 'Cameroon number, e.g. 677 98 76 54 (+237 is added). Used to sign in.', 'Numéro camerounais, ex. 677 98 76 54 (+237 est ajouté). Sert à se connecter.'],
        ['Email', 'Optional.', 'Facultatif.'],
        ['Language (fr/en)', 'Language of the tenant\'s SMS: fr or en.', 'Langue des SMS du locataire : fr ou en.'],
        ['Activity', 'What they sell. Optional.', 'Ce qu\'ils vendent. Facultatif.'],
        ['Monthly rent', 'Rent per month in FCFA, e.g. 20000.', 'Loyer mensuel en FCFA, ex. 20000.'],
        ['Billing cycle', 'Monthly, Quarterly, Semi-annual or Annual (Mensuel, Trimestriel, Semestriel, Annuel).', 'Mensuel, Trimestriel, Semestriel ou Annuel.'],
        ['Start date', 'When they started renting, e.g. 01/03/2023.', 'Début de la location, ex. 01/03/2023.'],
        ['Paid up to (month)', 'Last month already settled, e.g. 12/2026. Billing starts the month after.', 'Dernier mois réglé, ex. 12/2026. La facturation commence le mois suivant.'],
        ['Old debt', 'Money still owed from before Iponi Immo, in FCFA. 0 if nothing.', 'Somme encore due d\'avant Iponi Immo, en FCFA. 0 si rien.'],
        ['Debt due date', 'When the old debt must be paid, e.g. 31/01/2027. Empty: today.', 'Date limite de la dette, ex. 31/01/2027. Vide : aujourd\'hui.'],
        ['Note', 'What the old debt is for. Optional.', 'Ce que couvre la dette. Facultatif.'],
        ['Caution held', 'Deposit already held, in FCFA. 0 if none.', 'Caution déjà reçue, en FCFA. 0 si aucune.'],
    ];

    /**
     * The template: one row per free shop (code and rent already filled), or one example row when there are none.
     *
     * @param  list<array{code: string, zone: ?string, monthlyRent: int}>  $freeShops
     */
    public function template(array $freeShops): string
    {
        $rows = [self::COLUMNS];
        foreach ($freeShops as $shop) {
            $rows[] = [$shop['code'], (string) ($shop['zone'] ?? ''), '', '', '', '', 'fr', '', (string) $shop['monthlyRent'], 'Monthly', '', '', '0', '', '', '0'];
        }
        if (! $freeShops) {
            $rows[] = ['A-001', 'Marché Central', 'Marie Ngo', 'Boutique Mballa', '677 98 76 54', '', 'fr', 'Vêtements', '20000', 'Monthly',
                '01/03/2023', '12/2026', '60000', '31/01/2027', 'Loyers août–oct. 2026 impayés', '40000'];
        }

        $help = [['Column', 'What to enter', 'Que saisir'], ...self::HELP];

        return $this->zip([
            'Existing tenants' => $this->sheet($rows, [12, 22, 26, 22, 18, 24, 12, 18, 14, 14, 14, 16, 12, 14, 30, 13], frozen: true),
            'Help' => $this->sheet($help, [20, 70, 70]),
        ]);
    }

    /**
     * The rows of the first sheet, as text. Dates typed in Excel come back as d/m/Y.
     *
     * @return list<list<string>>
     */
    public function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Not an Excel file.');
        }

        try {
            $strings = $this->sharedStrings($zip);
            $dateStyles = $this->dateStyles($zip);
            $xml = $this->xml($zip, $this->firstSheetPath($zip));
            if (! $xml) {
                throw new RuntimeException('The file has no sheet.');
            }

            $rows = [];
            foreach ($xml->sheetData->row ?? [] as $row) {
                $cells = [];
                foreach ($row->c as $c) {
                    $col = $this->columnIndex((string) $c['r']);
                    $type = (string) $c['t'];
                    $raw = (string) $c->v;
                    $value = match ($type) {
                        's' => $strings[(int) $raw] ?? '',
                        'inlineStr' => $this->text($c->is),
                        'b' => $raw === '1' ? 'TRUE' : 'FALSE',
                        default => $raw,
                    };
                    if (($type === '' || $type === 'n') && is_numeric($raw)) {
                        $value = isset($dateStyles[(int) $c['s']]) ? $this->serialToDate((float) $raw) : $this->number($raw);
                    }
                    $cells[$col] = trim($value);
                }
                if ($cells && max(array_map('strlen', $cells)) > 0) {
                    $line = array_fill(0, max(array_keys($cells)) + 1, '');
                    foreach ($cells as $i => $v) {
                        $line[$i] = $v;
                    }
                    $rows[] = $line;
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    // ---------------------------------------------------------------- writing

    /**
     * @param  list<list<string>>  $rows
     * @param  list<int>  $widths
     */
    private function sheet(array $rows, array $widths, bool $frozen = false): string
    {
        $data = '';
        foreach ($rows as $r => $cells) {
            $n = $r + 1;
            $data .= '<row r="'.$n.'">';
            foreach ($cells as $i => $v) {
                // Style 1: bold header. Style 0 (every other cell, also the empty ones typed in later): Text,
                // so Excel keeps what is typed (dates, phone numbers) exactly as written.
                $data .= '<c r="'.$this->columnLetter($i).$n.'" t="inlineStr" s="'.($r === 0 ? 1 : 0).'"><is><t xml:space="preserve">'
                    .htmlspecialchars($v, ENT_XML1).'</t></is></c>';
            }
            $data .= '</row>';
        }
        $cols = '';
        foreach ($widths as $i => $w) {
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$w.'" customWidth="1" style="0"/>';
        }
        $pane = $frozen ? '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' : '';

        return '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$pane.'<cols>'.$cols.'</cols><sheetData>'.$data.'</sheetData></worksheet>';
    }

    /** @param  array<string, string>  $sheets  name => sheet XML */
    private function zip(array $sheets): string
    {
        $over = $wb = $rels = '';
        $i = 0;
        foreach (array_keys($sheets) as $name) {
            $i++;
            $over .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $wb .= '<sheet name="'.htmlspecialchars($name, ENT_XML1).'" sheetId="'.$i.'" r:id="rId'.$i.'"/>';
            $rels .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }
        $rels .= '<Relationship Id="rId'.($i + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'.$over.'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$wb.'</sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>',
            // xf 0: Text (numFmt 49), xf 1: bold Text on a light fill (the column titles).
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE8EEF9"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf numFmtId="49" fontId="0" applyNumberFormat="1"/><xf numFmtId="49" fontId="1" fillId="2" applyNumberFormat="1" applyFont="1" applyFill="1"/></cellXfs></styleSheet>',
        ];
        foreach (array_values($sheets) as $k => $xml) {
            $files['xl/worksheets/sheet'.($k + 1).'.xml'] = $xml;
        }

        $tmp = (string) tempnam(sys_get_temp_dir(), 'xlsx');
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

    private function columnLetter(int $i): string
    {
        $s = '';
        for ($n = $i + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $s = chr(65 + ($n - 1) % 26).$s;
        }

        return $s;
    }

    // ---------------------------------------------------------------- reading

    private function xml(ZipArchive $zip, string $name): ?SimpleXMLElement
    {
        $content = $zip->getFromName($name);
        if ($content === false || $content === '') {
            return null;
        }
        $xml = @simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET);

        return $xml ?: null;
    }

    private function firstSheetPath(ZipArchive $zip): string
    {
        $wb = $this->xml($zip, 'xl/workbook.xml');
        $rels = $this->xml($zip, 'xl/_rels/workbook.xml.rels');
        $id = $wb?->sheets->sheet[0]?->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? null;
        foreach ($rels->Relationship ?? [] as $rel) {
            if ((string) $rel['Id'] === (string) $id) {
                $target = ltrim((string) $rel['Target'], '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /** @return list<string> */
    private function sharedStrings(ZipArchive $zip): array
    {
        $xml = $this->xml($zip, 'xl/sharedStrings.xml');
        $out = [];
        foreach ($xml->si ?? [] as $si) {
            $out[] = $this->text($si);
        }

        return $out;
    }

    /** Text of a string item: plain <t>, or the runs of rich text. */
    private function text(?SimpleXMLElement $node): string
    {
        if (! $node) {
            return '';
        }
        if (isset($node->t)) {
            return (string) $node->t;
        }
        $s = '';
        foreach ($node->r as $run) {
            $s .= (string) $run->t;
        }

        return $s;
    }

    /** @return array<int, true> cell style indexes that show a date */
    private function dateStyles(ZipArchive $zip): array
    {
        $xml = $this->xml($zip, 'xl/styles.xml');
        if (! $xml) {
            return [];
        }
        $custom = [];
        foreach ($xml->numFmts->numFmt ?? [] as $f) {
            $code = preg_replace('/"[^"]*"|\[[^\]]*\]/', '', (string) $f['formatCode']);
            if (preg_match('/[dmy]/i', (string) $code)) {
                $custom[(int) $f['numFmtId']] = true;
            }
        }
        // By position (SimpleXML iteration keys are the tag name, not the position).
        $out = [];
        $pos = 0;
        foreach ($xml->cellXfs->xf ?? [] as $xf) {
            $id = (int) $xf['numFmtId'];
            if (($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47) || isset($custom[$id])) {
                $out[$pos] = true;
            }
            $pos++;
        }

        return $out;
    }

    private function serialToDate(float $serial): string
    {
        return Carbon::create(1899, 12, 30)->addDays((int) floor($serial))->format('d/m/Y');
    }

    private function number(string $raw): string
    {
        $f = (float) $raw;

        return floor($f) === $f && abs($f) < 1e15 ? (string) (int) $f : $raw;
    }

    private function columnIndex(string $ref): int
    {
        preg_match('/^[A-Z]+/', $ref, $m);
        $n = 0;
        foreach (str_split($m[0] ?? 'A') as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }
}
