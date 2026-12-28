<?php
/* Test de connexion : ouvrir  https://saborvoyage.com/places.php?diag=1
   Recherche d'adresses Google Places (New) pour le formulaire de transfert, sans passer par l'admin.
   La clé n'est PAS dans le dépôt : elle est lue dans un fichier hors du site public :
     ~/sabor-private/config.php   (à côté de public_html)   →   <?php return ['google_key' => 'AIza…', 'places_daily' => 500];
   Sans ce fichier, répond 503 « off » et le site utilise OpenStreetMap.
   GET ?q=…&s=session[&lat=&lng=]  → {r:[{id,name,sub,city,type}]}      GET ?id=…&s=session → {lat,lng,city} */
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
function out($a, int $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
/* Où chercher sabor-private : à côté de public_html (cas normal), sinon dans le dossier personnel (home) ou à côté du site.
   Hostinger place le site dans ~/domains/<domaine>/public_html : « à côté » = ~/domains/<domaine>/sabor-private. */
function sv_dirs(): array {
    $root = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?: __DIR__), '/');
    $c = [dirname($root) . '/sabor-private', dirname($root, 2) . '/sabor-private', dirname($root, 3) . '/sabor-private'];
    $home = getenv('HOME'); if ($home) $c[] = rtrim($home, '/') . '/sabor-private';
    if (function_exists('posix_getpwuid') && function_exists('posix_getuid')) { $pw = @posix_getpwuid(posix_getuid()); if (!empty($pw['dir'])) $c[] = rtrim($pw['dir'], '/') . '/sabor-private'; }
    return array_values(array_unique($c));
}
$dir = null; foreach (sv_dirs() as $d) if (is_file("$d/config.php")) { $dir = $d; break; }
$cfg = $dir ? (@include "$dir/config.php") : [];
if (!is_array($cfg)) $cfg = [];
$key = trim((string)($cfg['google_key'] ?? ''), " \t\n\r\0\x0B'\"");
if ($dir === null) $dir = sv_dirs()[0];
/* Appel HTTPS : file_get_contents si allow_url_fopen est actif, sinon cURL (certains hébergements coupent le premier) */
function sv_http(string $url, ?string $body, array $hdr, array &$meta = []): ?array {
    $meta = ['status' => 0, 'via' => '', 'err' => ''];
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_HTTPHEADER => $hdr]);
        if ($body !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, $body); }
        $r = curl_exec($ch); $meta['via'] = 'curl'; $meta['status'] = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $meta['err'] = curl_error($ch); curl_close($ch);
    } elseif (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create(['http' => ['method' => $body === null ? 'GET' : 'POST', 'header' => implode("\r\n", $hdr), 'content' => $body ?? '', 'timeout' => 6, 'ignore_errors' => true]]);
        $r = @file_get_contents($url, false, $ctx); $meta['via'] = 'fopen';
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) $meta['status'] = (int)$m[1];
        if ($r === false) $meta['err'] = 'file_get_contents';
    } else { $meta['err'] = 'ni cURL ni allow_url_fopen'; return null; }
    $j = $r ? json_decode((string)$r, true) : null; return is_array($j) ? $j : null;
}
/* Traduit la réponse d'erreur de Google en cause claire */
function sv_why(?array $j, array $meta): array {
    $e = $j['error'] ?? null; $st = (string)($e['status'] ?? ''); $msg = (string)($e['message'] ?? '');
    $rs = ''; foreach ($e['details'] ?? [] as $d) if (!empty($d['reason'])) { $rs = (string)$d['reason']; break; }
    $low = strtolower($msg);
    if ($j === null) return ['network', "Le serveur n'a pas pu joindre Google (" . ($meta['err'] ?: 'pas de réponse') . ').', 'El servidor no pudo llegar a Google (' . ($meta['err'] ?: 'sin respuesta') . '). Pregunta a Hostinger si bloquean conexiones salientes.'];
    if ($rs === 'API_KEY_INVALID' || ($st === 'INVALID_ARGUMENT' && str_contains($low, 'api key'))) return ['key', 'Clé refusée par Google : elle est mal copiée ou supprimée.', 'Google rechaza la clave: está mal copiada o borrada. Cópiala de nuevo entera (empieza por AIza) en config.php.'];
    if ($rs === 'SERVICE_DISABLED' || str_contains($low, 'has not been used') || str_contains($low, 'is disabled')) return ['api', "Places API (New) n'est pas activée dans le projet Google.", 'Falta activar «Places API (New)» en el proyecto de Google Cloud (Biblioteca de APIs → Places API (New) → Habilitar). Ojo: la antigua «Places API» no sirve.'];
    if ($rs === 'API_KEY_SERVICE_BLOCKED' || str_contains($low, 'are blocked')) return ['restrict_api', 'La clé est limitée à d\'autres API.', 'La clave tiene «Restricciones de API» y Places API (New) no está en la lista. Añádela o pon «No restringir clave».'];
    if ($rs === 'API_KEY_IP_ADDRESS_BLOCKED' || str_contains($low, 'ip address')) return ['restrict_ip', "La clé est limitée à des adresses IP qui n'incluent pas ce serveur.", 'La clave tiene restricción por IP y la IP de este servidor no está permitida. Quita la restricción (o usa «Ninguna») y vuelve a probar.'];
    if ($rs === 'API_KEY_HTTP_REFERRER_BLOCKED' || str_contains($low, 'referer') || str_contains($low, 'referrer')) return ['restrict_web', 'La clé est limitée aux sites web (référents).', 'La clave tiene restricción «Sitios web». Este servicio llama desde el servidor, no desde el navegador: cámbiala a «Ninguna» o «Direcciones IP».'];
    if (str_contains($low, 'billing') || $rs === 'BILLING_DISABLED') return ['billing', 'Aucun compte de facturation actif sur le projet.', 'El proyecto no tiene facturación activa. Aunque hayas puesto la tarjeta, debe estar VINCULADA a ESTE proyecto (Facturación → Vincular cuenta de facturación).'];
    if ($st === 'RESOURCE_EXHAUSTED' || ($meta['status'] ?? 0) === 429) return ['quota', 'Quota Google dépassé.', 'Se superó la cuota de Google. Espera o sube la cuota en Google Cloud.'];
    if ($st === 'PERMISSION_DENIED') return ['denied', 'Google refuse : ' . $msg, 'Google deniega el acceso: ' . $msg];
    return ['other', 'Réponse inattendue de Google : ' . ($msg ?: ('HTTP ' . ($meta['status'] ?? '?'))), 'Respuesta inesperada de Google: ' . ($msg ?: ('HTTP ' . ($meta['status'] ?? '?')))];
}
/* ---------- Diagnostic : places.php?diag=1 (ne montre jamais la clé) ---------- */
if (isset($_GET['diag'])) {
    header_remove('Content-Type'); header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
    $rows = []; $ok = true; $add = function (bool $good, string $t, string $es, string $fr = '') use (&$rows, &$ok) { if (!$good) $ok = false; $rows[] = [$good, $t, $es, $fr]; };
    $tmp = sys_get_temp_dir() . '/sv-diag-' . sha1(__FILE__); $busy = is_file($tmp) && filemtime($tmp) > time() - 15;
    if ($busy) { $add(false, 'Patience', 'Espera 15 segundos entre pruebas y recarga.', 'Attendez 15 secondes entre deux tests.'); }
    else {
        @touch($tmp);
        $found = null; $lines = []; foreach (sv_dirs() as $d) { $e = is_file("$d/config.php"); $lines[] = ($e ? '✔ ' : '✘ ') . $d . '/config.php'; if ($e && !$found) $found = $d; }
        $add($found !== null, '1. Fichier config.php', $found ? 'Encontrado.' : 'NO se encuentra. Debe estar en una de estas rutas (la primera es la normal):', $found ? 'Trouvé.' : 'Introuvable. Il doit être dans l\'un de ces chemins :');
        $rows[count($rows) - 1][] = implode("\n", $lines);
        if ($found) {
            $add(is_readable("$found/config.php"), '2. Lecture', 'El servidor puede leerlo.', 'Lisible.');
            $raw = (string)($cfg['google_key'] ?? '');
            $add($raw !== '', '3. Clé dans le fichier', $raw !== '' ? 'Hay una clave («google_key»).' : 'El archivo existe pero no devuelve una «google_key». Debe ser: <?php return [\'google_key\' => \'AIza…\', \'places_daily\' => 500];', $raw !== '' ? 'Clé présente.' : '');
            if ($raw !== '') {
                $fmt = preg_match('/^AIza[0-9A-Za-z_\-]{35}$/', $key) === 1;
                $add($fmt, '4. Format de la clé', $fmt ? 'Formato correcto (AIza…, 39 caracteres). Longitud: ' . strlen($key) : 'Formato raro (' . strlen($key) . ' caracteres; debería ser 39 y empezar por AIza). Revisa que no falte ni sobre nada al copiarla.', $fmt ? 'Format correct.' : 'Format inhabituel.');
                if ($raw !== $key) $add(false, 'Espacios o comillas', 'La clave tenía espacios o comillas de más: se limpian solas, pero revísalo.', '');
                $meta = []; $sess = bin2hex(random_bytes(8));
                $j = sv_http('https://places.googleapis.com/v1/places:autocomplete', json_encode(['input' => 'Jemaa el Fna', 'includedRegionCodes' => ['ma'], 'languageCode' => 'fr', 'sessionToken' => $sess]),
                    ['Content-Type: application/json', 'X-Goog-Api-Key: ' . $key, 'X-Goog-FieldMask: suggestions.placePrediction.placeId'], $meta);
                $pid = $j['suggestions'][0]['placePrediction']['placeId'] ?? null;
                if ($pid) {
                    $add(true, '5. Places API (New) · Autocomplete', 'Funciona: Google respondió con resultados.', 'Fonctionne.');
                    $meta2 = []; $j2 = sv_http('https://places.googleapis.com/v1/places/' . $pid . '?languageCode=fr&sessionToken=' . $sess, null, ['X-Goog-Api-Key: ' . $key, 'X-Goog-FieldMask: location'], $meta2);
                    if (isset($j2['location'])) $add(true, '6. Places API (New) · Detalles', 'Funciona: coordenadas recibidas.', 'Fonctionne.');
                    else { $w = sv_why($j2, $meta2); $add(false, '6. Places API (New) · Detalles', $w[2], $w[1]); }
                } else { $w = sv_why($j, $meta); $add(false, '5. Places API (New) · Autocomplete', $w[2], $w[1]); $rows[count($rows) - 1][] = 'Code: ' . ($j['error']['status'] ?? $meta['status']) . ' · ' . ($j['error']['details'][0]['reason'] ?? ''); }
            }
        }
    }
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Test Google</title><style>body{font:16px/1.5 system-ui,sans-serif;max-width:720px;margin:24px auto;padding:0 16px;color:#1b2420}h1{font-size:22px}.r{border:1px solid #e6e0d2;border-left:6px solid #1f7a4d;border-radius:10px;padding:10px 14px;margin:10px 0;background:#fff}.r.no{border-left-color:#c0392b}.r b{display:block}.r small{color:#5d6a63;display:block}pre{margin:6px 0 0;font-size:12px;white-space:pre-wrap;word-break:break-all;color:#5d6a63}.v{padding:12px 14px;border-radius:10px;font-weight:600;background:' . ($ok ? '#e4f4ea' : '#fdeaea') . '}</style><h1>Sabor Voyage · prueba de Google / test Google</h1>';
    echo '<p class="v">' . ($ok ? '✔ Todo conectado. Google Places funciona. / Tout est connecté.' : '✘ Hay un problema: mira la primera línea roja. / Un problème : voyez la première ligne rouge.') . '</p>';
    foreach ($rows as $r) { echo '<div class="r' . ($r[0] ? '' : ' no') . '"><b>' . ($r[0] ? '✔ ' : '✘ ') . htmlspecialchars($r[1]) . '</b>' . htmlspecialchars($r[2]) . ($r[3] !== '' ? '<small>' . htmlspecialchars($r[3]) . '</small>' : '') . (isset($r[4]) ? '<pre>' . htmlspecialchars($r[4]) . '</pre>' : '') . '</div>'; }
    echo '<p><small>La clave nunca se muestra. Esta página no gasta casi nada (2 llamadas).</small></p>'; exit;
}
if ($key === '') out(['error' => 'off'], 503);
/* uniquement depuis le site (www et sans www comptent pour le même site) */
$nw = fn(string $h): string => preg_replace('/^www\./', '', strtolower($h));
$ref = (string)($_SERVER['HTTP_REFERER'] ?? ''); $host = preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
if ($ref !== '' && $nw((string)parse_url($ref, PHP_URL_HOST)) !== $nw($host)) out(['error' => 'origin'], 403);
$cache = "$dir/cache"; if (!is_dir($cache)) @mkdir($cache, 0700, true);
$get = function (string $k, int $days) use ($cache) { $f = "$cache/" . sha1($k) . '.json';
    return (is_file($f) && filemtime($f) > time() - $days * 86400) ? json_decode((string)file_get_contents($f), true) : null; };
$put = function (string $k, $v) use ($cache) { @file_put_contents("$cache/" . sha1($k) . '.json', json_encode($v, JSON_UNESCAPED_UNICODE)); };
/* plafond d'appels Google par jour (évite toute surprise de facturation) */
$spend = function () use ($cache, $cfg) { $f = "$cache/use-" . gmdate('Y-m-d') . '.txt'; $h = fopen($f, 'c+'); flock($h, LOCK_EX);
    $n = (int)stream_get_contents($h); if ($n >= (int)($cfg['places_daily'] ?? 500)) { flock($h, LOCK_UN); fclose($h); out(['error' => 'quota'], 503); }
    ftruncate($h, 0); rewind($h); fwrite($h, (string)($n + 1)); flock($h, LOCK_UN); fclose($h); };
$http = function (string $url, ?string $body, string $mask) use ($key): ?array {
    $meta = []; $j = sv_http($url, $body, ['Content-Type: application/json', 'X-Goog-Api-Key: ' . $key, 'X-Goog-FieldMask: ' . $mask], $meta);
    if (isset($j['error']) || $j === null) { $w = sv_why($j, $meta); out(['error' => 'google', 'why' => $w[0]], 502); }
    return $j; };
$sess = preg_replace('/[^A-Za-z0-9-]/', '', (string)($_GET['s'] ?? ''));
/* Langue des résultats : celle de la page */
const SV_LANGS = ['fr', 'en', 'es', 'ar', 'de', 'ru', 'zh', 'ja', 'ko'];
$lang = (string)($_GET['l'] ?? 'fr'); if (!in_array($lang, SV_LANGS, true)) $lang = 'fr';
/* Étiquette du type de lieu, dans la langue de la page (comme Uber : « Ville », « Gare », « Hôtel »…) */
const SV_KIND = [
    'city'  => ['fr' => 'Ville',       'en' => 'City',          'es' => 'Ciudad',        'ar' => 'مدينة', 'de' => 'Stadt', 'ru' => 'Город', 'zh' => '城市', 'ja' => '都市', 'ko' => '도시'],
    'zone'  => ['fr' => 'Quartier',    'en' => 'Neighbourhood', 'es' => 'Barrio',        'ar' => 'حي', 'de' => 'Viertel', 'ru' => 'Район', 'zh' => '街区', 'ja' => 'エリア', 'ko' => '지역'],
    'rail'  => ['fr' => 'Gare',        'en' => 'Station',       'es' => 'Estación',      'ar' => 'محطة', 'de' => 'Bahnhof', 'ru' => 'Вокзал', 'zh' => '车站', 'ja' => '駅', 'ko' => '역'],
    'port'  => ['fr' => 'Port',        'en' => 'Port',          'es' => 'Puerto',        'ar' => 'ميناء', 'de' => 'Hafen', 'ru' => 'Порт', 'zh' => '港口', 'ja' => '港', 'ko' => '항구'],
    'hotel' => ['fr' => 'Hôtel',       'en' => 'Hotel',         'es' => 'Hotel',         'ar' => 'فندق', 'de' => 'Hotel', 'ru' => 'Отель', 'zh' => '酒店', 'ja' => 'ホテル', 'ko' => '호텔'],
    'site'  => ['fr' => 'Site',        'en' => 'Place',         'es' => 'Lugar',         'ar' => 'موقع', 'de' => 'Ort', 'ru' => 'Место', 'zh' => '地点', 'ja' => 'スポット', 'ko' => '장소'],
    'addr'  => ['fr' => 'Adresse',     'en' => 'Address',       'es' => 'Dirección',     'ar' => 'عنوان', 'de' => 'Adresse', 'ru' => 'Адрес', 'zh' => '地址', 'ja' => '住所', 'ko' => '주소'],
];
/* Types Google → type du site. Un aéroport renvoie null : les aéroports viennent de notre liste, avec leur code. */
function sv_type(array $t): ?string {
    $has = fn(array $x) => (bool)array_intersect($t, $x);
    if ($has(['airport', 'international_airport'])) return null;
    if ($has(['train_station', 'transit_station', 'bus_station', 'subway_station', 'light_rail_station'])) return 'rail';
    if ($has(['ferry_terminal', 'marina'])) return 'port';
    if ($has(['lodging', 'hotel', 'guest_house', 'bed_and_breakfast', 'resort_hotel', 'hostel', 'motel', 'inn', 'extended_stay_hotel', 'campground', 'camping_cabin'])) return 'hotel';
    if ($has(['locality', 'administrative_area_level_1', 'administrative_area_level_2', 'administrative_area_level_3'])) return 'city';
    if ($has(['sublocality', 'sublocality_level_1', 'neighborhood', 'political'])) return 'zone';
    if ($has(['tourist_attraction', 'point_of_interest', 'park', 'museum', 'establishment', 'natural_feature'])) return 'site';
    return 'addr';
}
if (isset($_GET['q'])) {
    $q = trim(preg_replace('/\s+/u', ' ', mb_substr((string)$_GET['q'], 0, 120)));
    if (mb_strlen($q) < 3) out(['r' => []]);
    /* Pas de biais autour de l'autre bout du trajet : pour « Ouarzazate → Marrakech », il repoussait Marrakech.
       Google reste limité au Maroc (includedRegionCodes) et classe par pertinence. */
    $ck = 'a2|' . $lang . '|' . mb_strtolower($q);
    if (($hit = $get($ck, 7)) !== null) out(['r' => $hit]);
    $spend();
    $body = ['input' => $q, 'includedRegionCodes' => ['ma'], 'languageCode' => $lang, 'regionCode' => 'MA'];
    if ($sess) $body['sessionToken'] = $sess;
    $j = $http(($cfg['places_base'] ?? 'https://places.googleapis.com') . '/v1/places:autocomplete', json_encode($body), 'suggestions.placePrediction.placeId,suggestions.placePrediction.structuredFormat,suggestions.placePrediction.types');
    $r = []; $seen = [];
    foreach ($j['suggestions'] ?? [] as $sg) { $p = $sg['placePrediction'] ?? null; if (!$p || empty($p['placeId'])) continue;
        $type = sv_type($p['types'] ?? []); if ($type === null) continue;
        $name = (string)($p['structuredFormat']['mainText']['text'] ?? ''); if ($name === '') continue;
        $sec = (string)($p['structuredFormat']['secondaryText']['text'] ?? '');
        $parts = array_values(array_filter(array_map('trim', explode(',', $sec)), fn($x) => $x !== '' && !preg_match('/^(maroc|morocco|marruecos|المغرب)$/iu', $x)));
        $k = mb_strtolower($name . '|' . implode(',', $parts)); if (isset($seen[$k])) continue; $seen[$k] = 1;
        $city = $type === 'city' ? $name : ($parts ? end($parts) : 'Maroc');
        $r[] = ['id' => 'g:' . $p['placeId'], 'name' => $name, 'sub' => implode(' · ', $parts), 'city' => $city, 'type' => $type === 'hotel' ? 'hotel' : 'addr', 'kind' => SV_KIND[$type][$lang], 'k' => $type];
        if (count($r) >= 6) break; }
    if ($r) $put($ck, $r);
    out(['r' => $r]);
}
$id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_GET['id'] ?? ''));
if ($id === '') out(['error' => 'id'], 400);
if (($hit = $get('d2|' . $id . '|' . ($_GET['l'] ?? 'fr'), 30)) !== null) out($hit);
$spend();
$lang = (string)($_GET['l'] ?? 'fr'); if (!in_array($lang, SV_LANGS, true)) $lang = 'fr';
$j = $http(($cfg['places_base'] ?? 'https://places.googleapis.com') . '/v1/places/' . $id . '?languageCode=' . $lang . ($sess ? '&sessionToken=' . $sess : ''), null, 'location,addressComponents');
$loc = $j['location'] ?? null;
if (!$loc) out(['error' => 'google'], 502);
/* la ville : « locality » d'abord, puis la préfecture seulement si Google ne donne pas de ville */
$city = '';
foreach (['locality', 'administrative_area_level_2', 'administrative_area_level_1'] as $want) {
    foreach ($j['addressComponents'] ?? [] as $ac) if (in_array($want, $ac['types'] ?? [], true)) { $city = (string)($ac['longText'] ?? ''); break 2; } }
$city = preg_replace('/^(Préfecture|Prefecture|Province|Prefectura|عمالة|إقليم)\s+(de |du |d\'|of )?/iu', '', $city);
$res = ['lat' => round((float)$loc['latitude'], 6), 'lng' => round((float)$loc['longitude'], 6), 'city' => $city];
$put('d2|' . $id . '|' . ($_GET['l'] ?? 'fr'), $res); out($res);
