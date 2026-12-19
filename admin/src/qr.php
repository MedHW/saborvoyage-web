<?php
declare(strict_types=1);
/* Código QR sin librerías ni servicios externos (el enlace nunca sale del servidor).
   Modo bytes, corrección M, versiones 1 a 6 (hasta 106 caracteres). Algoritmo estándar ISO/IEC 18004. */

function qr_gf_tables(): array {
    static $t = null; if ($t) return $t;
    $exp = array_fill(0, 512, 0); $log = array_fill(0, 256, 0); $x = 1;
    for ($i = 0; $i < 255; $i++) { $exp[$i] = $x; $log[$x] = $i; $x <<= 1; if ($x & 0x100) $x ^= 0x11D; }
    for ($i = 255; $i < 512; $i++) $exp[$i] = $exp[$i - 255];
    return $t = [$exp, $log];
}
function qr_rs(array $data, int $n): array {
    [$exp, $log] = qr_gf_tables();
    $gen = [1];
    for ($i = 0; $i < $n; $i++) { // gen *= (x - a^i)
        $next = array_fill(0, count($gen) + 1, 0);
        foreach ($gen as $j => $c) { $next[$j] ^= $c; if ($c) $next[$j + 1] ^= $exp[$log[$c] + $i]; }
        $gen = $next;
    }
    $res = array_fill(0, $n, 0);
    foreach ($data as $b) {
        $f = $b ^ array_shift($res); $res[] = 0;
        if ($f) for ($j = 0; $j < $n; $j++) $res[$j] ^= $exp[$log[$gen[$j + 1]] + $log[$f]];
    }
    return $res;
}
/** Matriz de módulos (true = oscuro). */
function qr_matrix(string $text): array {
    // versión => [bloques, datos por bloque, EC por bloque]
    $V = [1 => [1, 16, 10], 2 => [1, 28, 16], 3 => [1, 44, 26], 4 => [2, 32, 18], 5 => [2, 43, 24], 6 => [4, 27, 16]];
    $align = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34]];
    $len = strlen($text); $ver = 0;
    foreach ($V as $v => [$nb, $dc, $ec]) if ($len + 2 <= $nb * $dc) { $ver = $v; break; }
    if (!$ver) throw new InvalidArgumentException('QR: texto demasiado largo');
    [$nb, $dc, $ecn] = $V[$ver]; $total = $nb * $dc;
    $bits = '0100' . str_pad(decbin($len), 8, '0', STR_PAD_LEFT);
    foreach (str_split($text) as $ch) $bits .= str_pad(decbin(ord($ch)), 8, '0', STR_PAD_LEFT);
    $bits .= str_repeat('0', min(4, $total * 8 - strlen($bits)));
    $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
    $cw = array_map('bindec', str_split($bits, 8));
    for ($p = 0xEC; count($cw) < $total; $p = $p === 0xEC ? 0x11 : 0xEC) $cw[] = $p;
    $blocks = array_chunk($cw, $dc); $ecs = array_map(fn($b) => qr_rs($b, $ecn), $blocks);
    $final = [];
    for ($i = 0; $i < $dc; $i++) foreach ($blocks as $b) $final[] = $b[$i];
    for ($i = 0; $i < $ecn; $i++) foreach ($ecs as $e) $final[] = $e[$i];
    $stream = ''; foreach ($final as $b) $stream .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
    $stream .= $ver >= 2 ? str_repeat('0', 7) : '';

    $n = 17 + 4 * $ver;
    $M = array_fill(0, $n, array_fill(0, $n, false)); $F = array_fill(0, $n, array_fill(0, $n, false)); // F = módulo de función
    $set = function (int $x, int $y, bool $d) use (&$M, &$F, $n) { if ($x >= 0 && $y >= 0 && $x < $n && $y < $n) { $M[$y][$x] = $d; $F[$y][$x] = true; } };
    for ($i = 0; $i < $n; $i++) { $set(6, $i, $i % 2 === 0); $set($i, 6, $i % 2 === 0); }
    foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) // buscadores con separador
        for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) { $d = max(abs($dx), abs($dy)); $set($cx + $dx, $cy + $dy, $d !== 2 && $d !== 4); }
    foreach ($align[$ver] as $i => $ay) foreach ($align[$ver] as $j => $ax) {
        if (($i === 0 && $j === 0) || ($i === 0 && $j === count($align[$ver]) - 1) || ($i === count($align[$ver]) - 1 && $j === 0)) continue;
        for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) $set($ax + $dx, $ay + $dy, max(abs($dx), abs($dy)) !== 1);
    }
    $fmt = function (int $mask) use ($set, $n) {
        $d = $mask; $r = $d; for ($i = 0; $i < 10; $i++) $r = ($r << 1) ^ (($r >> 9) * 0x537);
        $bits = (($d << 10) | $r) ^ 0x5412; $b = fn($i) => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) $set(8, $i, $b($i));
        $set(8, 7, $b(6)); $set(8, 8, $b(7)); $set(7, 8, $b(8));
        for ($i = 9; $i < 15; $i++) $set(14 - $i, 8, $b($i));
        for ($i = 0; $i < 8; $i++) $set($n - 1 - $i, 8, $b($i));
        for ($i = 8; $i < 15; $i++) $set(8, $n - 15 + $i, $b($i));
        $set(8, $n - 8, true);
    };
    $fmt(0); // reserva las zonas
    $data = $M; $k = 0; $len2 = strlen($stream);
    for ($right = $n - 1; $right >= 1; $right -= 2) {
        if ($right === 6) $right = 5;
        for ($v = 0; $v < $n; $v++) for ($j = 0; $j < 2; $j++) {
            $x = $right - $j; $up = (($right + 1) & 2) === 0; $y = $up ? $n - 1 - $v : $v;
            if (!$F[$y][$x] && $k < $len2) { $data[$y][$x] = $stream[$k++] === '1'; }
        }
    }
    $masks = [fn($x, $y) => ($x + $y) % 2 === 0, fn($x, $y) => $y % 2 === 0, fn($x, $y) => $x % 3 === 0, fn($x, $y) => ($x + $y) % 3 === 0,
        fn($x, $y) => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0, fn($x, $y) => $x * $y % 2 + $x * $y % 3 === 0, fn($x, $y) => ($x * $y % 2 + $x * $y % 3) % 2 === 0, fn($x, $y) => (($x + $y) % 2 + $x * $y % 3) % 2 === 0];
    $best = null; $bestS = PHP_INT_MAX;
    foreach ($masks as $mi => $mf) {
        $M = $data;
        for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++) if (!$F[$y][$x] && $mf($x, $y)) $M[$y][$x] = !$M[$y][$x];
        $fmt($mi);
        $s = qr_penalty($M, $n);
        if ($s < $bestS) { $bestS = $s; $best = $M; }
    }
    return $best;
}
function qr_penalty(array $M, int $n): int {
    $s = 0;
    foreach ([false, true] as $tr) {
        for ($a = 0; $a < $n; $a++) {
            $row = []; for ($b = 0; $b < $n; $b++) $row[] = $tr ? $M[$b][$a] : $M[$a][$b];
            $run = 1; for ($i = 1; $i <= $n; $i++) { if ($i < $n && $row[$i] === $row[$i - 1]) $run++; else { if ($run >= 5) $s += 3 + $run - 5; $run = 1; } }
            $str = implode('', array_map(fn($b) => $b ? '1' : '0', $row));
            foreach (['10111010000', '00001011101'] as $pat) $s += 40 * substr_count_overlap($str, $pat);
        }
    }
    for ($y = 0; $y < $n - 1; $y++) for ($x = 0; $x < $n - 1; $x++) if ($M[$y][$x] === $M[$y][$x + 1] && $M[$y][$x] === $M[$y + 1][$x] && $M[$y][$x] === $M[$y + 1][$x + 1]) $s += 3;
    $dark = 0; foreach ($M as $r) foreach ($r as $c) if ($c) $dark++;
    return $s + 10 * (int)floor(abs($dark * 20 - $n * $n * 10) / ($n * $n));
}
function substr_count_overlap(string $h, string $p): int { $c = 0; $o = 0; while (($i = strpos($h, $p, $o)) !== false) { $c++; $o = $i + 1; } return $c; }
/** SVG listo para insertar (borde de 4 módulos, tinta sobre papel). */
function qr_svg(string $text, int $px = 220): string {
    $m = qr_matrix($text); $n = count($m); $q = 4; $d = '';
    for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++) if ($m[$y][$x]) $d .= 'M' . ($x + $q) . ',' . ($y + $q) . 'h1v1h-1z';
    $s = $n + 2 * $q;
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $s . ' ' . $s . '" width="' . $px . '" height="' . $px . '" shape-rendering="crispEdges" role="img" aria-label="QR"><rect width="' . $s . '" height="' . $s . '" fill="#fff"/><path d="' . $d . '" fill="#1C1B18"/></svg>';
}
