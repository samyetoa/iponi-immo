<?php

namespace App\Support;

/**
 * A tiny PDF writer for text-only documents (A4, Helvetica). Enough for receipts, without a PDF library.
 */
class SimplePdf
{
    /** @var list<list<array{x: float, y: float, size: float, bold: bool, text: string, gray: float}>> */
    private array $pages = [];

    /** Page being drawn on; null = the last one. */
    private ?int $cur = null;

    public function __construct(public readonly float $width = 595, public readonly float $height = 842) {}

    /** Page sizes in points, portrait or landscape. */
    public static function sized(string $paper = 'A4', bool $landscape = false): static
    {
        [$w, $h] = strtoupper($paper) === 'LETTER' ? [612, 792] : [595, 842];

        return $landscape ? new static($h, $w) : new static($w, $h);
    }

    /** @return array{0: float, 1: float, 2: float} */
    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = preg_replace('/(.)/', '$1$1', $hex);
        }
        if (! preg_match('/^[0-9a-f]{6}$/i', $hex)) {
            return [0, 0.44, 0.89];
        }

        return [hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255];
    }

    /** Filled rectangle (bottom-left origin). */
    public function rect(float $x, float $y, float $w, float $h, array $rgb): static
    {
        if (! $this->pages) {
            $this->addPage();
        }
        $this->pages[$this->cur ?? array_key_last($this->pages)][] = ['x' => $x, 'y' => $y, 'size' => 0, 'bold' => false, 'gray' => 0, 'rgb' => $rgb, 'text' => '__RECT__:'.$w.':'.$h];

        return $this;
    }

    /** Right-aligned text; width is estimated from Helvetica's average glyph width. */
    public function textRight(float $xRight, float $y, string $text, float $size = 11, bool $bold = false, float $gray = 0, ?array $rgb = null): static
    {
        return $this->text($xRight - $this->approxWidth($text, $size, $bold), $y, $text, $size, $bold, $gray, $rgb);
    }

    public function approxWidth(string $text, float $size, bool $bold = false): float
    {
        return mb_strlen($text) * $size * ($bold ? 0.56 : 0.52);
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    /** Draw on an earlier page (for "Page 2 of 3" footers); addPage() goes back to the newest. */
    public function onPage(int $index): static
    {
        $this->cur = $index;

        return $this;
    }

    public function addPage(): static
    {
        $this->pages[] = [];
        $this->cur = null;

        return $this;
    }

    public function text(float $x, float $y, string $text, float $size = 11, bool $bold = false, float $gray = 0, ?array $rgb = null): static
    {
        if (! $this->pages) {
            $this->addPage();
        }
        $this->pages[$this->cur ?? array_key_last($this->pages)][] = compact('x', 'y', 'size', 'bold', 'text', 'gray', 'rgb');

        return $this;
    }

    /** A thin horizontal rule. */
    public function rule(float $y, float $from = 50, float $to = 545): static
    {
        return $this->text($from, $y, '__RULE__:'.$to, 1);
    }

    public function render(): string
    {
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        $n = 5; // 3 = Helvetica, 4 = Helvetica-Bold
        foreach ($this->pages ?: [[]] as $items) {
            $content = $this->content($items);
            $contentNo = $n++;
            $pageNo = $n++;
            $objects[$contentNo] = '<< /Length '.strlen($content)." >>\nstream\n{$content}\nendstream";
            $objects[$pageNo] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$this->width} {$this->height}] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$contentNo} 0 R >>";
            $kids[] = "{$pageNo} 0 R";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        ksort($objects);

        $out = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $no => $body) {
            $offsets[$no] = strlen($out);
            $out .= "{$no} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($out);
        $out .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $out .= sprintf("%010d 00000 n \n", $offset);
        }
        $out .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return $out;
    }

    /**
     * @param  list<array{x: float, y: float, size: float, bold: bool, text: string, gray: float}>  $items
     */
    private function content(array $items): string
    {
        $c = '';
        foreach ($items as $i) {
            if (str_starts_with($i['text'], '__RULE__:')) {
                $to = (float) substr($i['text'], 9);
                $c .= sprintf("0.85 G 0.6 w %.2f %.2f m %.2f %.2f l S\n", $i['x'], $i['y'], $to, $i['y']);

                continue;
            }
            if (str_starts_with($i['text'], '__RECT__:')) {
                [, $w, $h] = explode(':', $i['text']);
                $c .= sprintf("%.3f %.3f %.3f rg %.2f %.2f %.2f %.2f re f\n", ...[...$i['rgb'], $i['x'], $i['y'], (float) $w, (float) $h]);

                continue;
            }
            $fill = ($i['rgb'] ?? null) ? sprintf('%.3f %.3f %.3f rg', ...$i['rgb']) : sprintf('%.2f g', $i['gray']);
            $c .= sprintf("BT /%s %.1f Tf %s %.2f %.2f Td (%s) Tj ET\n", $i['bold'] ? 'F2' : 'F1', $i['size'], $fill, $i['x'], $i['y'], $this->escape($i['text']));
        }

        return $c;
    }

    private function escape(string $text): string
    {
        $text = str_replace(["\u{202F}", "\u{00A0}"], ' ', $text);
        $latin = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        $latin = $latin === false ? preg_replace('/[^\x20-\x7E]/', '?', $text) : $latin;

        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $latin);
    }
}
