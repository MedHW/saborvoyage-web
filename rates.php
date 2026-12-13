<?php
/* Taux de change pour l'affichage indicatif des prix (le site facture et encaisse toujours en dirhams, MAD).
   GET /rates.php  →  {base:"MAD", updated:"2026-12-13", src:"…", stale:false, rates:{EUR:0.0925, USD:…}}
   Source 1 : open.er-api.com (gratuit, sans clé, tous les MAD) ; source 2 : fawazahmed0/currency-api (jsDelivr).
   Mis en cache sur le serveur 30 minutes ; si les deux sources tombent, on renvoie le dernier cache (stale:true) ;
   s'il n'y en a pas, 503 et le site affiche les prix en MAD seulement (jamais un taux inventé). */
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=600');
const SV_CUR = ['EUR', 'USD', 'GBP', 'CAD', 'CHF', 'AUD', 'AED', 'SAR', 'QAR', 'KWD', 'SEK', 'NOK', 'DKK', 'JPY', 'CNY', 'TRY'];
const SV_TTL = 1800;
function out(array $a, int $code = 200): void { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function cache_file(): string {
    $root = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?: __DIR__), '/');
    foreach ([dirname($root) . '/sabor-private', dirname($root, 2) . '/sabor-private'] as $d) if (is_dir($d) && is_writable($d)) return $d . '/rates-cache.json';
    return rtrim(sys_get_temp_dir(), '/') . '/sv-rates-' . substr(md5($root), 0, 8) . '.json';
}
function http_json(string $url): ?array {
    $body = null;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_FOLLOWLOCATION => true, CURLOPT_USERAGENT => 'SaborVoyages-rates/1']);
        $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
        if ($code !== 200) $body = null;
    } elseif (ini_get('allow_url_fopen')) {
        $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 6, 'header' => "User-Agent: SaborVoyages-rates/1\r\n"]]));
    }
    $j = $body ? json_decode((string)$body, true) : null;
    return is_array($j) ? $j : null;
}
/** Devuelve ['updated'=>, 'src'=>, 'rates'=>[EUR=>…]] (1 MAD = x devise) o null. */
function fetch_rates(): ?array {
    $j = http_json('https://open.er-api.com/v6/latest/MAD');
    if ($j && ($j['result'] ?? '') === 'success' && is_array($j['rates'] ?? null))
        return ['updated' => gmdate('Y-m-d', (int)($j['time_last_update_unix'] ?? time())), 'src' => 'open.er-api.com', 'rates' => $j['rates']];
    $j = http_json('https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/mad.json');
    if ($j && is_array($j['mad'] ?? null)) return ['updated' => (string)($j['date'] ?? gmdate('Y-m-d')), 'src' => 'currency-api (jsDelivr)', 'rates' => array_change_key_case($j['mad'], CASE_UPPER)];
    return null;
}
function clean_rates(array $raw): ?array {
    $o = [];
    foreach (SV_CUR as $c) { $v = $raw[$c] ?? null; if (is_numeric($v) && (float)$v > 0) $o[$c] = (float)$v; }
    // contrôle de vraisemblance : 1 MAD vaut entre 0,05 et 0,2 EUR / USD ; sinon on rejette la réponse
    foreach (['EUR', 'USD'] as $c) if (!isset($o[$c]) || $o[$c] < 0.05 || $o[$c] > 0.2) return null;
    return $o;
}
$f = cache_file();
$cached = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
if (is_array($cached) && isset($cached['ts'], $cached['rates']) && time() - (int)$cached['ts'] < SV_TTL)
    out(['base' => 'MAD', 'updated' => $cached['updated'], 'src' => $cached['src'], 'stale' => false, 'rates' => $cached['rates']]);
$new = fetch_rates();
$rates = $new ? clean_rates($new['rates']) : null;
if ($new && $rates) {
    $row = ['ts' => time(), 'updated' => $new['updated'], 'src' => $new['src'], 'rates' => $rates];
    @file_put_contents($f, json_encode($row), LOCK_EX);
    out(['base' => 'MAD', 'updated' => $row['updated'], 'src' => $row['src'], 'stale' => false, 'rates' => $rates]);
}
if (is_array($cached) && !empty($cached['rates'])) // respaldo: último valor bueno
    out(['base' => 'MAD', 'updated' => $cached['updated'], 'src' => $cached['src'], 'stale' => true, 'rates' => $cached['rates']]);
out(['error' => 'unavailable'], 503);
