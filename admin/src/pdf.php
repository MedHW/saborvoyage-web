<?php
declare(strict_types=1);
/* Generador de PDF minimo (sin librerias): A4, Helvetica, rectangulos, lineas, un logo JPEG.
   Solo lo que necesita una factura. Texto en WinAnsi (cp1252): francés, español, inglés y el símbolo €. */

class SvPdf {
    const W = 595.28, H = 841.89;
    private array $pages = [];
    private int $cur = -1;
    private ?array $img = null;
    /** operaciones dibujadas por pagina: sirven para generar la vista previa SVG con la MISMA geometria que el PDF */
    private array $ops = [];
    public string $title = '';
    private const WR = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
    private const WB = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];

    static function enc(string $s): string {
        $s = str_replace(["\u{2019}", "\u{2018}", "\u{202F}", "\u{00A0}", "\u{2192}", "\u{2013}", "\u{2014}", "\u{2026}"], ["'", "'", ' ', ' ', '->', '-', '-', '...'], $s);
        $o = @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $s);
        return $o === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $o;
    }
    /** ancho en puntos de un texto ya en cp1252 */
    function width(string $e, float $size, bool $bold = false): float {
        $t = $bold ? self::WB : self::WR; $w = 0;
        for ($i = 0, $n = strlen($e); $i < $n; $i++) {
            $c = ord($e[$i]);
            if ($c >= 32 && $c <= 126) $w += $t[$c - 32];
            elseif ($c === 0x80 || $c === 0xB7) $w += 556;   // € ·
            elseif ($c >= 192) $w += in_array($c, [198, 230], true) ? 889 : 580; // letras acentuadas (aprox. a la base)
            else $w += 556;
        }
        return $w * $size / 1000;
    }
    function addPage(): void { $this->pages[] = ''; $this->ops[] = []; $this->cur = count($this->pages) - 1; }
    function pageCount(): int { return count($this->pages); }
    private function col(array $c): string { return sprintf('%.3F %.3F %.3F', $c[0] / 255, $c[1] / 255, $c[2] / 255); }
    function rect(float $x, float $y, float $w, float $h, ?array $fill, ?array $stroke = null, float $lw = 0.6): void {
        $o = '';
        if ($fill) $o .= $this->col($fill) . ' rg ';
        if ($stroke) $o .= $this->col($stroke) . ' RG ' . $lw . ' w ';
        $op = $fill && $stroke ? 'B' : ($fill ? 'f' : 'S');
        $this->ops[$this->cur][] = ['r', $x, $y, $w, $h, $fill, $stroke, $lw];
        $this->pages[$this->cur] .= sprintf("%s%.2F %.2F %.2F %.2F re %s\n", $o, $x, self::H - $y - $h, $w, $h, $op);
    }
    function line(float $x1, float $y1, float $x2, float $y2, array $c = [200, 200, 200], float $lw = 0.6): void {
        $this->ops[$this->cur][] = ['l', $x1, $y1, $x2, $y2, $c, $lw];
        $this->pages[$this->cur] .= sprintf("%s RG %.2F w %.2F %.2F m %.2F %.2F l S\n", $this->col($c), $lw, $x1, self::H - $y1, $x2, self::H - $y2);
    }
    /** y = linea base medida desde arriba. align: l, r, c (x es el borde derecho/centro) */
    function text(float $x, float $y, string $s, float $size = 10, bool $bold = false, array $c = [30, 30, 30], string $align = 'l'): void {
        $e = self::enc($s); $w = $this->width($e, $size, $bold);
        if ($align === 'r') $x -= $w; elseif ($align === 'c') $x -= $w / 2;
        $this->ops[$this->cur][] = ['t', $x, $y, $s, $size, $bold, $c, $w];
        $e = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $e);
        $this->pages[$this->cur] .= sprintf("BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $this->col($c), $bold ? 'F2' : 'F1', $size, $x, self::H - $y, $e);
    }
    /** parte un texto en lineas que caben en $maxW */
    function wrap(string $s, float $maxW, float $size, bool $bold = false): array {
        $out = [];
        foreach (preg_split('/\R/u', $s) as $para) {
            $line = '';
            foreach (preg_split('/\s+/u', trim($para)) as $w) {
                if ($w === '') continue;
                $try = $line === '' ? $w : $line . ' ' . $w;
                if ($line !== '' && $this->width(self::enc($try), $size, $bold) > $maxW) { $out[] = $line; $line = $w; } else $line = $try;
            }
            $out[] = $line;
        }
        return $out;
    }
    function image(string $jpeg, int $pw, int $ph, float $x, float $y, float $w, float $h): void {
        $this->img = ['d' => $jpeg, 'w' => $pw, 'h' => $ph];
        $this->ops[$this->cur][] = ['i', $x, $y, $w, $h];
        $this->pages[$this->cur] .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /Im1 Do Q\n", $w, $h, $x, self::H - $y - $h);
    }

    /** Vista previa de una pagina en SVG (coordenadas y tamaño idénticos al PDF). Se muestra como imagen: sin scripts posibles. */
    function svg(int $page = 0): string {
        $col = fn(?array $c) => $c ? sprintf('#%02x%02x%02x', $c[0], $c[1], $c[2]) : 'none';
        $x = fn(string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $o = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . self::W . ' ' . self::H . '" width="' . self::W . '" height="' . self::H . '"><rect width="100%" height="100%" fill="#fff"/>';
        foreach ($this->ops[$page] ?? [] as $d) {
            if ($d[0] === 'r') $o .= sprintf('<rect x="%.2F" y="%.2F" width="%.2F" height="%.2F" fill="%s" stroke="%s" stroke-width="%.2F"/>', $d[1], $d[2], $d[3], $d[4], $col($d[5]), $col($d[6]), $d[7]);
            elseif ($d[0] === 'l') $o .= sprintf('<line x1="%.2F" y1="%.2F" x2="%.2F" y2="%.2F" stroke="%s" stroke-width="%.2F"/>', $d[1], $d[2], $d[3], $d[4], $col($d[5]), $d[6]);
            elseif ($d[0] === 't') {
                $s = str_replace(["\u{202F}", "\u{00A0}"], ' ', $d[3]);
                $o .= sprintf('<text x="%.2F" y="%.2F" font-family="Helvetica,Arial,sans-serif" font-size="%.2F" font-weight="%s" fill="%s" textLength="%.2F" lengthAdjust="spacingAndGlyphs" xml:space="preserve">%s</text>', $d[1], $d[2], $d[4], $d[5] ? 'bold' : 'normal', $col($d[6]), $d[7], $x($s));
            } elseif ($d[0] === 'i' && $this->img) $o .= sprintf('<image x="%.2F" y="%.2F" width="%.2F" height="%.2F" href="data:image/jpeg;base64,%s"/>', $d[1], $d[2], $d[3], $d[4], base64_encode($this->img['d']));
        }
        return $o . '</svg>';
    }
    function output(string $title = ''): string {
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = []; $n = 5 + ($this->img ? 1 : 0);
        $first = $n;
        foreach ($this->pages as $i => $_) $kids[] = ($first + $i * 2) . ' 0 R';
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $res = '<< /Font << /F1 3 0 R /F2 4 0 R >>' . ($this->img ? ' /XObject << /Im1 5 0 R >>' : '') . ' >>';
        if ($this->img) $objs[5] = ['<< /Type /XObject /Subtype /Image /Width ' . $this->img['w'] . ' /Height ' . $this->img['h'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($this->img['d']) . ' >>', $this->img['d']];
        foreach ($this->pages as $i => $content) {
            $po = $first + $i * 2;
            $objs[$po] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::W . ' ' . self::H . '] /Resources ' . $res . ' /Contents ' . ($po + 1) . ' 0 R >>';
            $objs[$po + 1] = ['<< /Length ' . strlen($content) . ' >>', $content];
        }
        $info = $first + count($this->pages) * 2;
        $objs[$info] = '<< /Title (' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::enc($title)) . ') /Producer (Sabor Voyage) >>';
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $off = [];
        ksort($objs);
        foreach ($objs as $id => $o) {
            $off[$id] = strlen($out);
            $out .= $id . " 0 obj\n" . (is_array($o) ? $o[0] . "\nstream\n" . $o[1] . "\nendstream" : $o) . "\nendobj\n";
        }
        $x = strlen($out); $max = max(array_keys($objs));
        $out .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) $out .= isset($off[$i]) ? sprintf("%010d 00000 n \n", $off[$i]) : "0000000000 65535 f \n";
        return $out . "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R /Info $info 0 R >>\nstartxref\n$x\n%%EOF";
    }
}

/** Logo en JPEG, aplanado sobre el verde de la cabecera (sin transparencia). null si GD no esta. */
function pdf_logo_jpeg(array $bg = [16, 32, 26]): ?array {
    if (!function_exists('imagecreatefrompng')) return null;
    foreach ([__DIR__ . '/../assets/logo-v2.png', __DIR__ . '/../../img/logo-v2.png'] as $f) {
        if (!is_file($f)) continue;
        $src = @imagecreatefrompng($f); if (!$src) continue;
        $w = imagesx($src); $h = imagesy($src); $tw = min(600, $w); $th = (int)round($h * $tw / $w);
        $dst = imagecreatetruecolor($tw, $th);
        imagefill($dst, 0, 0, imagecolorallocate($dst, $bg[0], $bg[1], $bg[2]));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
        ob_start(); imagejpeg($dst, null, 90); $j = (string)ob_get_clean();
        return $j ? ['d' => $j, 'w' => $tw, 'h' => $th] : null;
    }
    return null;
}
