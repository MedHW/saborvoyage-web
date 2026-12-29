<?php
declare(strict_types=1);
require_once __DIR__ . '/langx.php';

/* Position Google Maps de cada alojamiento (doc `acc` → geo:{lat,lng,url}).
   - geo_clean(): limpia el campo recibido del navegador (solo Marruecos, números válidos, URL https corta).
   - geo_resolve(): sigue un enlace corto de Google Maps (maps.app.goo.gl…) y devuelve la posición. SOLO hosts de Google, nunca una IP ni otro dominio.
   - acc_map_row(): fila «Localisation» con enlace para los correos (confirmación, recordatorio) y el panel de reservas. */

function geo_in_morocco(float $lat, float $lng): bool { return $lat > 20.0 && $lat < 36.5 && $lng > -18.0 && $lng < -0.5; }

function geo_clean(mixed $g): ?array {
    if (!is_array($g) || !is_numeric($g['lat'] ?? null) || !is_numeric($g['lng'] ?? null)) return null;
    $lat = (float)$g['lat']; $lng = (float)$g['lng'];
    if (!geo_in_morocco($lat, $lng)) return null;
    $u = trim((string)($g['url'] ?? ''));
    if (strlen($u) > 300 || !preg_match('#^https://[^\s<>"\']+$#i', $u) || !geo_host_ok((string)parse_url($u, PHP_URL_HOST))) $u = '';
    return ['lat' => round($lat, 6), 'lng' => round($lng, 6), 'url' => $u];
}

/** Hosts de Google autorizados (enlaces de Maps y enlaces cortos). */
function geo_host_ok(string $h): bool {
    $h = strtolower($h);
    if ($h === '' || filter_var($h, FILTER_VALIDATE_IP)) return false;
    return (bool)preg_match('/(^|\.)(google\.[a-z.]{2,6}|goo\.gl|g\.co|maps\.app\.goo\.gl|app\.goo\.gl)$/', $h);
}

/** Lee lat/lng de una URL o de un texto de Google Maps. */
function geo_parse(string $t): ?array {
    $t = urldecode($t);
    foreach (['/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/', '/@(-?\d+\.\d+),(-?\d+\.\d+)/', '/[?&](?:q|query|ll|destination|center)=(-?\d+\.\d+)[, +](-?\d+\.\d+)/', '/\[null,null,(-?\d+\.\d+),(-?\d+\.\d+)\]/'] as $re)
        if (preg_match($re, $t, $m) && geo_in_morocco((float)$m[1], (float)$m[2])) return ['lat' => (float)$m[1], 'lng' => (float)$m[2]];
    return null;
}

/** Sigue las redirecciones de un enlace de Google Maps (máx. 6 saltos) y busca la posición. Devuelve ['lat','lng','url'] o null. */
function geo_resolve(string $url): ?array {
    if (!function_exists('curl_init')) return null;
    $url = trim($url);
    for ($hop = 0; $hop < 6; $hop++) {
        $p = parse_url($url);
        if (!$p || ($p['scheme'] ?? '') !== 'https' || !geo_host_ok((string)($p['host'] ?? '')) || isset($p['user']) || (isset($p['port']) && (int)$p['port'] !== 443)) return null;
        if ($g = geo_parse($url)) return $g + ['url' => $url];
        $loc = ''; $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; SaborVoyage-Admin/1.0)', CURLOPT_HTTPHEADER => ['Accept-Language: fr,en;q=0.8'],
            CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$loc) { if (stripos($h, 'location:') === 0) $loc = trim(substr($h, 9)); return strlen($h); },
            CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$body) { $body .= $d; return strlen($body) > 600000 ? 0 : strlen($d); }]);
        curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
        if (in_array($code, [301, 302, 303, 307, 308], true) && $loc !== '') {
            $url = preg_match('#^https?://#i', $loc) ? $loc : 'https://' . $p['host'] . '/' . ltrim($loc, '/');
            continue;
        }
        if ($g = geo_parse($body)) return $g + ['url' => $url];
        return null;
    }
    return null;
}

function acc_geo(string $itemId): ?array {
    foreach (doc_all()['acc'] as $r) if (($r['id'] ?? '') === $itemId) return geo_clean($r['geo'] ?? null);
    return null;
}
function acc_map_url(array $b): ?string {
    if (($b['kind'] ?? '') !== 'acc') return null;
    $g = null;
    foreach (doc_all()['acc'] as $r) if (($r['id'] ?? '') === ($b['item_id'] ?? '')) {   // el apartamento puede tener su propia posición; si no, la de la residencia
        foreach ($r['units'] ?? [] as $u) if (($u['id'] ?? '') === ($b['unit_id'] ?? null)) $g = geo_clean($u['geo'] ?? null);
        $g = $g ?: geo_clean($r['geo'] ?? null);
    }
    return $g ? 'https://www.google.com/maps/search/?api=1&query=' . $g['lat'] . ',' . $g['lng'] : null;
}
/** Fila [etiqueta, texto del enlace, URL] para el bono, el recordatorio y el panel. null si el alojamiento no tiene posición. */
function acc_map_row(array $b, string $lang = 'fr'): ?array {
    $u = acc_map_url($b); if (!$u) return null;
    static $W = ['fr' => ['Localisation', 'Ouvrir dans Google Maps'], 'en' => ['Location', 'Open in Google Maps'], 'es' => ['Ubicación', 'Abrir en Google Maps'], 'ar' => ['الموقع', 'فتح في خرائط Google']];
    $w = $W[$lang] ?? langx('map')[$lang] ?? $W['fr'];
    return [$w[0], $w[1], $u];
}
