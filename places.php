<?php
/* Recherche d'adresses Google Places (New) pour le formulaire de transfert, sans passer par l'admin.
   La clé n'est PAS dans le dépôt : elle est lue dans un fichier hors du site public :
     ~/sabor-private/config.php   (à côté de public_html)   →   <?php return ['google_key' => 'AIza…', 'places_daily' => 500];
   Sans ce fichier, répond 503 « off » et le site utilise OpenStreetMap.
   GET ?q=…&s=session[&lat=&lng=]  → {r:[{id,name,sub,city,type}]}      GET ?id=…&s=session → {lat,lng,city} */
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
function out($a, int $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
$dir = dirname($_SERVER['DOCUMENT_ROOT'] ?: __DIR__) . '/sabor-private';
$cfg = is_file("$dir/config.php") ? (include "$dir/config.php") : [];
$key = is_array($cfg) ? (string)($cfg['google_key'] ?? '') : '';
if ($key === '') out(['error' => 'off'], 503);
/* uniquement depuis le site */
$ref = (string)($_SERVER['HTTP_REFERER'] ?? ''); $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
if ($ref !== '' && strtolower((string)parse_url($ref, PHP_URL_HOST)) !== $host) out(['error' => 'origin'], 403);
$cache = "$dir/cache"; if (!is_dir($cache)) @mkdir($cache, 0700, true);
$get = function (string $k, int $days) use ($cache) { $f = "$cache/" . sha1($k) . '.json';
    return (is_file($f) && filemtime($f) > time() - $days * 86400) ? json_decode((string)file_get_contents($f), true) : null; };
$put = function (string $k, $v) use ($cache) { @file_put_contents("$cache/" . sha1($k) . '.json', json_encode($v, JSON_UNESCAPED_UNICODE)); };
/* plafond d'appels Google par jour (évite toute surprise de facturation) */
$spend = function () use ($cache, $cfg) { $f = "$cache/use-" . gmdate('Y-m-d') . '.txt'; $h = fopen($f, 'c+'); flock($h, LOCK_EX);
    $n = (int)stream_get_contents($h); if ($n >= (int)($cfg['places_daily'] ?? 500)) { flock($h, LOCK_UN); fclose($h); out(['error' => 'quota'], 503); }
    ftruncate($h, 0); rewind($h); fwrite($h, (string)($n + 1)); flock($h, LOCK_UN); fclose($h); };
$http = function (string $url, ?string $body, string $mask) use ($key): ?array {
    $hdr = ['Content-Type: application/json', 'X-Goog-Api-Key: ' . $key, 'X-Goog-FieldMask: ' . $mask];
    $ctx = stream_context_create(['http' => ['method' => $body === null ? 'GET' : 'POST', 'header' => implode("\r\n", $hdr), 'content' => $body ?? '', 'timeout' => 5, 'ignore_errors' => true]]);
    $r = @file_get_contents($url, false, $ctx); $j = $r ? json_decode($r, true) : null; return is_array($j) ? $j : null; };
$sess = preg_replace('/[^A-Za-z0-9-]/', '', (string)($_GET['s'] ?? ''));
if (isset($_GET['q'])) {
    $q = trim(mb_substr((string)$_GET['q'], 0, 120));
    if (mb_strlen($q) < 3) out(['r' => []]);
    $la = (float)($_GET['lat'] ?? 0); $ln = (float)($_GET['lng'] ?? 0);
    $near = ($la > 20 && $la < 37 && $ln > -18 && $ln < 0) ? [round($la, 1), round($ln, 1)] : null;
    $ck = 'a|' . mb_strtolower($q) . '|' . ($near ? implode(',', $near) : '');
    if (($hit = $get($ck, 7)) !== null) out(['r' => $hit]);
    $spend();
    $body = ['input' => $q, 'includedRegionCodes' => ['ma'], 'languageCode' => 'fr'];
    if ($sess) $body['sessionToken'] = $sess;
    if ($near) $body['locationBias'] = ['circle' => ['center' => ['latitude' => $near[0], 'longitude' => $near[1]], 'radius' => 50000.0]];
    $j = $http('https://places.googleapis.com/v1/places:autocomplete', json_encode($body), 'suggestions.placePrediction.placeId,suggestions.placePrediction.structuredFormat,suggestions.placePrediction.types');
    if ($j === null || isset($j['error'])) out(['error' => 'google'], 502);
    $r = [];
    foreach ($j['suggestions'] ?? [] as $sg) { $p = $sg['placePrediction'] ?? null; if (!$p || empty($p['placeId'])) continue;
        $sec = (string)($p['structuredFormat']['secondaryText']['text'] ?? '');
        $parts = array_values(array_filter(array_map('trim', explode(',', $sec)), fn($x) => $x !== '' && !preg_match('/^(maroc|morocco|المغرب)$/iu', $x)));
        $t = $p['types'] ?? [];
        $r[] = ['id' => 'g:' . $p['placeId'], 'name' => (string)($p['structuredFormat']['mainText']['text'] ?? ''), 'sub' => implode(' · ', $parts),
            'city' => $parts ? end($parts) : 'Maroc', 'type' => array_intersect($t, ['lodging', 'hotel', 'guest_house', 'bed_and_breakfast', 'resort_hotel']) ? 'hotel' : 'addr'];
        if (count($r) >= 6) break; }
    $put($ck, $r); out(['r' => $r]);
}
$id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_GET['id'] ?? ''));
if ($id === '') out(['error' => 'id'], 400);
if (($hit = $get('d|' . $id, 30)) !== null) out($hit);
$spend();
$j = $http('https://places.googleapis.com/v1/places/' . $id . '?languageCode=fr' . ($sess ? '&sessionToken=' . $sess : ''), null, 'location,addressComponents');
$loc = $j['location'] ?? null;
if (!$loc) out(['error' => 'google'], 502);
$city = '';
foreach ($j['addressComponents'] ?? [] as $ac) if (array_intersect($ac['types'] ?? [], ['locality', 'administrative_area_level_2'])) { $city = (string)($ac['longText'] ?? ''); break; }
$res = ['lat' => round((float)$loc['latitude'], 6), 'lng' => round((float)$loc['longitude'], 6), 'city' => $city];
$put('d|' . $id, $res); out($res);
