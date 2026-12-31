<?php
declare(strict_types=1);
/* Publicité (« Ads ») : ce que l'on prévoit (étude) et ce qui se passe vraiment (réel), par plateforme et par campagne.
   Réservé à la direction (propriétaire et gestionnaire) : montants, dépenses et revenus. Contrôle fait ICI, sur le serveur.

   Comment une réservation est reliée à une annonce, sans cookie ni traceur d'un tiers :
   1) chaque campagne a un code court (« oa-transfert ») ; le lien de l'annonce porte ?ad=<code> ;
   2) track.js garde ce code dans l'onglet (sessionStorage, comme l'identifiant de visite) et le joint aux évènements anonymes ;
   3) à la réservation, le navigateur renvoie le code : le serveur le note sur la réservation SEULEMENT s'il correspond à une campagne ;
   4) la dépense, les affichages et les clics viennent de la plateforme : saisis à la main ou importés depuis son fichier CSV.
   Rien n'est envoyé à la plateforme. L'envoi de conversions (pixel ou API) reste éteint tant que la direction ne le décide pas.

   Tables : ad_camp (campagnes), ad_day (chiffres de la plateforme, par jour), ad_visit (visite anonyme arrivée par une annonce).
   Colonnes ajoutées à bookings : ad_code, ad_ref. Voir docs/DATA_DICTIONARY.md. */

/** Plateformes. Ajouter une ligne suffit pour en ouvrir une autre : le reste (liens, import, calculs) est commun. */
const ADS_PLATFORMS = [
    'openai' => ['n' => 'ChatGPT', 'utm' => 'chatgpt', 'cur' => 'USD', 'macro' => '{ad_id}', 'pre' => 'oa'],
    'google' => ['n' => 'Google', 'utm' => 'google', 'cur' => 'EUR', 'macro' => '{creative}', 'pre' => 'go'],
    'meta'   => ['n' => 'Instagram · Facebook', 'utm' => 'meta', 'cur' => 'EUR', 'macro' => '{{ad.id}}', 'pre' => 'me'],
    'tiktok' => ['n' => 'TikTok', 'utm' => 'tiktok', 'cur' => 'USD', 'macro' => '__CID__', 'pre' => 'tt'],
];
/** Service visé : libellé, page d'arrivée par défaut, type de réservation correspondant. */
const ADS_SERVICES = ['transfer' => ['Transferts', '/transfert'], 'acc' => ['Logements', '/#logements'], 'exc' => ['Excursions', '/#excursions'], 'chauf' => ['Chauffeur privé', '/'], 'rent' => ['Location de voitures', '/location-voitures'], 'all' => ['Tout le site', '/']];
const ADS_STATUS = ['draft', 'live', 'paused', 'ended'];
const ADS_CURS = ['USD', 'EUR', 'MAD'];

function ads_can(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager'], true); }

function ads_schema(): void {
    static $ok = false; if ($ok) return;
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $txt = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
    $p = db();
    try { $p->query('SELECT 1 FROM ad_camp LIMIT 1'); } catch (Throwable $e) {
        $p->exec("CREATE TABLE IF NOT EXISTS ad_camp (id $ai, platform VARCHAR(12) NOT NULL, code VARCHAR(40) NOT NULL, name VARCHAR(120) NOT NULL DEFAULT '', ext_id VARCHAR(64) NOT NULL DEFAULT '', service VARCHAR(10) NOT NULL DEFAULT 'all', landing VARCHAR(160) NOT NULL DEFAULT '/', cur CHAR(3) NOT NULL DEFAULT 'USD', budget_c INT NOT NULL DEFAULT 0, starts VARCHAR(10) NOT NULL DEFAULT '', ends VARCHAR(10) NOT NULL DEFAULT '', status VARCHAR(8) NOT NULL DEFAULT 'draft', plan $txt NULL, created_by VARCHAR(64) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL DEFAULT '', updated_at VARCHAR(19) NOT NULL DEFAULT '')$eng");
        try { $p->exec('CREATE UNIQUE INDEX idx_ad_code ON ad_camp (code)'); } catch (Throwable $e2) {}
    }
    try { $p->query('SELECT 1 FROM ad_day LIMIT 1'); } catch (Throwable $e) {
        $p->exec("CREATE TABLE IF NOT EXISTS ad_day (camp_id INT NOT NULL, d VARCHAR(10) NOT NULL, imp INT NOT NULL DEFAULT 0, clicks INT NOT NULL DEFAULT 0, spend_c INT NOT NULL DEFAULT 0, conv INT NOT NULL DEFAULT 0, src VARCHAR(6) NOT NULL DEFAULT 'manual', by_user VARCHAR(64) NOT NULL DEFAULT '', updated_at VARCHAR(19) NOT NULL DEFAULT '', PRIMARY KEY (camp_id, d))$eng");
    }
    try { $p->query('SELECT 1 FROM ad_visit LIMIT 1'); } catch (Throwable $e) {
        $p->exec("CREATE TABLE IF NOT EXISTS ad_visit (sid VARCHAR(20) NOT NULL PRIMARY KEY, d VARCHAR(10) NOT NULL, code VARCHAR(40) NOT NULL, adid VARCHAR(40) NOT NULL DEFAULT '')$eng");
        try { $p->exec('CREATE INDEX idx_ad_visit ON ad_visit (code, d)'); } catch (Throwable $e2) {}
    }
    try { $p->query('SELECT ad_code FROM bookings LIMIT 1'); } catch (Throwable $e) {
        try { $p->exec("ALTER TABLE bookings ADD COLUMN ad_code VARCHAR(40) NOT NULL DEFAULT ''"); $p->exec("ALTER TABLE bookings ADD COLUMN ad_ref VARCHAR(40) NOT NULL DEFAULT ''"); } catch (Throwable $e2) {}
    }
    $ok = true;
}

/* ---------- Réglages (taux de change saisis à la main, part qui reste par service) ---------- */
function ads_conf(): array {
    $d = ['usd' => 10.0, 'eur' => 10.8, 'margin' => ['transfer' => 25, 'acc' => 20, 'exc' => 30, 'chauf' => 25, 'rent' => 20], 'min_clicks' => 100];
    try { $j = json_decode((string)nt_meta_get('ads_conf'), true); } catch (Throwable $e) { $j = null; }
    return is_array($j) ? ads_conf_clean($j, $d) : $d;
}
function ads_conf_clean(array $in, array $d): array {
    $num = fn($v, $lo, $hi, $def) => is_numeric($v) && (float)$v >= $lo && (float)$v <= $hi ? round((float)$v, 2) : $def;
    $o = ['usd' => $num($in['usd'] ?? null, 1, 100, $d['usd']), 'eur' => $num($in['eur'] ?? null, 1, 100, $d['eur']), 'margin' => [], 'min_clicks' => (int)$num($in['min_clicks'] ?? null, 10, 100000, $d['min_clicks'])];
    foreach ($d['margin'] as $k => $v) $o['margin'][$k] = (int)$num($in['margin'][$k] ?? null, 1, 100, $v);
    return $o;
}
/** Dirhams pour 1 unité de la monnaie de la plateforme. */
function ads_rate(string $cur, array $conf): float { return $cur === 'MAD' ? 1.0 : ($cur === 'EUR' ? (float)$conf['eur'] : (float)$conf['usd']); }

/* ---------- Codes de campagne ---------- */
function ads_code_ok(string $c): bool { return (bool)preg_match('/^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/', $c); }
/** Sans accents ni majuscules (ne dépend pas de la langue du serveur). */
function ads_plain(string $s): string {
    return strtolower(strtr($s, ['à' => 'a', 'â' => 'a', 'á' => 'a', 'ä' => 'a', 'ã' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'À' => 'a', 'Â' => 'a', 'Á' => 'a', 'Ç' => 'c', 'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Í' => 'i', 'Î' => 'i', 'Ñ' => 'n', 'Ó' => 'o', 'Ô' => 'o', 'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'œ' => 'oe', '’' => '']));
}
function ads_slug(string $s): string {
    $s = ads_plain($s);
    return trim(substr(trim((string)preg_replace('/[^a-z0-9]+/', '-', $s), '-'), 0, 30), '-');
}
/** Code connu → campagne. Mis en cache pour la requête : appelé à chaque lot d'évènements. */
function ads_known(string $code, bool $fresh = false): ?array {
    static $m = null;
    if ($fresh) $m = null;
    if (!ads_code_ok($code)) return null;
    if ($m === null) { $m = []; try { ads_schema(); foreach (q('SELECT id, code, platform FROM ad_camp')->fetchAll() as $r) $m[$r['code']] = $r; } catch (Throwable $e) {} }
    return $m[$code] ?? null;
}
/** Visite anonyme arrivée par une annonce (appelé par stats_ingest). Un code inconnu est ignoré : personne ne peut inventer une campagne. */
function ads_note_visit(string $sid, array $j, string $day): void {
    try {
        $code = is_string($j['a'] ?? null) ? strtolower($j['a']) : '';
        if ($code === '' || !ads_known($code)) return;
        if (q('SELECT 1 FROM ad_visit WHERE sid=?', [$sid])->fetch()) return;
        q('INSERT INTO ad_visit (sid,d,code,adid) VALUES (?,?,?,?)', [$sid, $day, $code, st_clip($j['ai'] ?? '', 40, '/[^a-z0-9_\-]/i')]);
    } catch (Throwable $e) {}
}
/** Réservation créée depuis une visite d'annonce (appelé par booking_create). Ne bloque jamais une réservation. */
function ads_tag_booking(string $ref, array $in): void {
    try {
        $code = is_string($in['ad'] ?? null) ? strtolower(trim($in['ad'])) : '';
        if ($code === '' || !ads_known($code)) return;
        q('UPDATE bookings SET ad_code=?, ad_ref=? WHERE ref=?', [$code, st_clip($in['adid'] ?? '', 40, '/[^a-z0-9_\-]/i'), $ref]);
    } catch (Throwable $e) {}
}

/* ---------- Liens ---------- */
/** Adresse d'arrivée de l'annonce : page du site + ?ad=<code> (le « # » éventuel reste à la fin). */
function ads_url(array $c, string $lang = ''): string {
    $land = (string)$c['landing']; $hash = '';
    if (($i = strpos($land, '#')) !== false) { $hash = substr($land, $i); $land = substr($land, 0, $i); }
    $pre = in_array($lang, ['en', 'es', 'ar'], true) ? '/' . $lang : '';
    return rtrim(public_base(), '/') . $pre . ($land === '' ? '/' : $land) . (str_contains($land, '?') ? '&' : '?') . 'ad=' . $c['code'] . $hash;
}
/** Paramètres à coller dans la plateforme (« Landing page query parameters ») quand elle les ajoute elle-même au lien. */
function ads_params(array $c): string {
    $p = ADS_PLATFORMS[$c['platform']] ?? ADS_PLATFORMS['openai'];
    return 'ad=' . $c['code'] . '&utm_source=' . $p['utm'] . '&utm_medium=cpc&utm_campaign=' . $c['code'] . '&adid=' . $p['macro'];
}

/* ---------- Lecture d'un fichier de la plateforme (CSV) ---------- */
function ads_num(string $s): float {
    $s = trim((string)preg_replace('/[^\d,.\-]/u', '', $s));
    if ($s === '' || $s === '-') return 0.0;
    $c = strrpos($s, ','); $p = strrpos($s, '.');
    if ($c !== false && $p !== false) $s = $c > $p ? str_replace(',', '.', str_replace('.', '', $s)) : str_replace(',', '', $s);
    elseif ($c !== false) $s = preg_match('/^-?\d{1,3}(,\d{3})+$/', $s) ? str_replace(',', '', $s) : str_replace(',', '.', $s);
    elseif (preg_match('/^-?\d{1,3}(\.\d{3}){2,}$/', $s)) $s = str_replace('.', '', $s);
    return (float)$s;
}
/** Date d'une cellule → AAAA-MM-JJ, ou '' si ce n'est pas une date (ligne « Total », vide…). $dmy : le jour est écrit avant le mois (5/1/2027 = 5 janvier). */
function ads_date(string $s, bool $dmy = false): string {
    $s = trim($s);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? "$m[1]-$m[2]-$m[3]" : '';
    if (preg_match('#^(\d{1,2})[/.](\d{1,2})[/.](\d{4})$#', $s, $m)) {
        [$mo, $da] = (int)$m[1] > 12 || ($dmy && (int)$m[2] <= 12) ? [(int)$m[2], (int)$m[1]] : [(int)$m[1], (int)$m[2]];
        return checkdate($mo, $da, (int)$m[3]) ? sprintf('%04d-%02d-%02d', (int)$m[3], $mo, $da) : '';
    }
    if (preg_match('/[a-z]{3}/i', $s) && preg_match('/\d{4}/', $s) && ($t = strtotime($s . ' UTC')) !== false) return gmdate('Y-m-d', $t);
    return '';
}
/** @return array{rows: list<array{d:string,camp:string,imp:int,clicks:int,spend_c:int,conv:int}>, skipped:int, error:string, cols:array<string,string>} */
function ads_parse_csv(string $text): array {
    $out = ['rows' => [], 'skipped' => 0, 'error' => '', 'cols' => []];
    /* Google Ads exporte volontiers en UTF-16 (« Excel .csv ») et met deux lignes de titre avant les colonnes. */
    if (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) $text = (string)mb_convert_encoding($text, 'UTF-8', 'UTF-16');
    $text = (string)preg_replace('/^\xEF\xBB\xBF/', '', $text);
    $lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', $text) ?: [], fn($l) => trim($l) !== ''));
    $dcol = ['date', 'day', 'jour', 'fecha', 'dia', 'reportingdate', 'datestart', 'startdate'];
    for ($h = 0; $h < min(8, count($lines)); $h++) {
        $cells = array_map(fn($x) => (string)preg_replace('/[^a-z0-9]/', '', ads_plain((string)$x)), preg_split('/[,;\t]/', $lines[$h]) ?: []);
        if (count($cells) > 1 && array_intersect($cells, $dcol)) { $lines = array_slice($lines, $h); break; }
    }
    if (count($lines) < 2) { $out['error'] = 'empty'; return $out; }
    $sep = ','; $best = 0; foreach ([',', ';', "\t"] as $s) { $n = substr_count($lines[0], $s); if ($n > $best) { $best = $n; $sep = $s; } }
    $norm = fn(string $h): string => (string)preg_replace('/[^a-z0-9]/', '', ads_plain($h));
    $want = [
        'd' => ['date', 'day', 'jour', 'fecha', 'dia', 'reportingdate', 'datestart', 'startdate'],
        'cid' => ['campaignid', 'idcampagne', 'idcampana', 'idcampaign'],
        'cname' => ['campaignname', 'campaign', 'campagne', 'nomdelacampagne', 'campana', 'nombredelacampana'],
        'imp' => ['impressions', 'impr', 'impresiones', 'affichages'],
        'clicks' => ['clicks', 'clics', 'linkclicks'],
        'spend' => ['spend', 'cost', 'amountspent', 'depense', 'depenses', 'cout', 'gasto', 'coste', 'importegastado'],
        'conv' => ['conversions', 'conv', 'conversiones', 'ordercreated', 'purchases'],
    ];
    $head = array_map($norm, str_getcsv($lines[0], $sep, '"', ''));
    $col = [];
    foreach ($want as $k => $names) {
        foreach ($head as $i => $h) if (!isset($col[$k]) && in_array($h, $names, true) && !in_array($i, $col, true)) $col[$k] = $i;
        if (!isset($col[$k])) foreach ($head as $i => $h) if (!isset($col[$k]) && !in_array($i, $col, true)) foreach ($names as $nm) if (strlen($nm) > 3 && str_starts_with($h, $nm) && !preg_match('/^(cost|cout|coste)per|rate|taux|tasa|value|valeur|valor|sales|roas/', $h)) { $col[$k] = $i; break; }
    }
    if (!isset($col['d'])) { $out['error'] = 'nodate'; return $out; }
    if (!isset($col['spend']) && !isset($col['clicks']) && !isset($col['imp'])) { $out['error'] = 'nocols'; return $out; }
    $raw = str_getcsv($lines[0], $sep, '"', '');
    foreach ($col as $k => $i) $out['cols'][$k] = trim((string)$raw[$i]);
    /* 5/1/2027 : janvier ou mai ? Une date du fichier qui ne peut se lire que d'une façon tranche pour toutes ; sinon, un fichier en français ou en espagnol met le jour d'abord. */
    $dmy = in_array($head[$col['d']], ['jour', 'fecha', 'dia'], true);
    foreach (array_slice($lines, 1, 400) as $l) if (preg_match('#^(\d{1,2})[/.](\d{1,2})[/.]\d{4}$#', trim((string)(str_getcsv($l, $sep, '"', '')[$col['d']] ?? '')), $m)) { if ((int)$m[1] > 12) { $dmy = true; break; } if ((int)$m[2] > 12) { $dmy = false; break; } }
    $acc = [];
    for ($n = 1; $n < count($lines) && $n <= 20000; $n++) {
        $r = str_getcsv($lines[$n], $sep, '"', '');
        $d = ads_date((string)($r[$col['d']] ?? ''), $dmy);
        if ($d === '') { $out['skipped']++; continue; }
        $camp = trim((string)(isset($col['cid']) ? ($r[$col['cid']] ?? '') : ''));
        $name = trim((string)(isset($col['cname']) ? ($r[$col['cname']] ?? '') : ''));
        $key = $d . '|' . ($camp !== '' ? $camp : $name);
        $acc[$key] ??= ['d' => $d, 'camp' => $camp, 'name' => $name, 'imp' => 0, 'clicks' => 0, 'spend_c' => 0, 'conv' => 0];
        foreach (['imp', 'clicks', 'conv'] as $k) if (isset($col[$k])) $acc[$key][$k] += max(0, (int)round(ads_num((string)($r[$col[$k]] ?? ''))));
        if (isset($col['spend'])) $acc[$key]['spend_c'] += max(0, (int)round(ads_num((string)($r[$col['spend']] ?? '')) * 100));
    }
    $out['rows'] = array_values($acc);
    if (!$out['rows']) $out['error'] = 'norows';
    return $out;
}
/** Associe chaque ligne à une campagne : identifiant de la plateforme, nom, code ; sinon la campagne choisie à l'écran. */
function ads_import(string $platform, string $csv, int $fallback, bool $commit, array $u): array {
    $p = ads_parse_csv($csv);
    if ($p['error'] !== '') return ['ok' => false, 'error' => $p['error']];
    $camps = q('SELECT * FROM ad_camp WHERE platform=?', [$platform])->fetchAll();
    $byExt = []; $byName = []; $byId = [];
    foreach ($camps as $c) { $byId[(int)$c['id']] = $c; if ($c['ext_id'] !== '') $byExt[strtolower($c['ext_id'])] = $c; $byName[mb_strtolower($c['name'])][] = $c; $byName[$c['code']][] = $c; }
    /* deux campagnes du même nom : on ne devine pas ; celle choisie à l'écran si elle en fait partie, sinon la ligne est signalée */
    $named = function (string $k) use ($byName, $fallback): ?array { $l = $byName[$k] ?? []; if (count($l) === 1) return $l[0]; foreach ($l as $c) if ((int)$c['id'] === $fallback) return $c; return null; };
    $sum = []; $unknown = []; $todo = [];
    foreach ($p['rows'] as $r) {
        $c = $byExt[strtolower($r['camp'])] ?? $named(mb_strtolower($r['name'])) ?? $named(strtolower($r['camp']));
        if (!$c && $r['camp'] === '' && $r['name'] === '' && isset($byId[$fallback])) $c = $byId[$fallback];
        if (!$c && count($camps) === 1 && $r['camp'] === '' && $r['name'] === '') $c = $camps[0];
        if (!$c) { $k = $r['name'] !== '' ? $r['name'] : ($r['camp'] !== '' ? $r['camp'] : '—'); $unknown[$k] = ($unknown[$k] ?? 0) + 1; continue; }
        $id = (int)$c['id'];
        $sum[$id] ??= ['id' => $id, 'name' => $c['name'], 'cur' => $c['cur'], 'days' => 0, 'imp' => 0, 'clicks' => 0, 'spend' => 0.0, 'conv' => 0, 'from' => $r['d'], 'to' => $r['d']];
        $sum[$id]['days']++; $sum[$id]['imp'] += $r['imp']; $sum[$id]['clicks'] += $r['clicks']; $sum[$id]['spend'] += $r['spend_c'] / 100; $sum[$id]['conv'] += $r['conv'];
        $sum[$id]['from'] = min($sum[$id]['from'], $r['d']); $sum[$id]['to'] = max($sum[$id]['to'], $r['d']);
        $todo[] = [$id, $r];
    }
    if ($commit && $todo) {
        foreach ($todo as [$id, $r]) ads_day_put($id, $r['d'], $r['imp'], $r['clicks'], $r['spend_c'], $r['conv'], 'csv', (string)$u['username']);
        audit('ads_import', $u, 'ads', $platform, count($todo) . ' jours importés depuis un fichier');
    }
    $un = []; foreach ($unknown as $k => $n) $un[] = ['name' => mb_substr((string)$k, 0, 80), 'rows' => $n];
    return ['ok' => true, 'saved' => $commit && $todo, 'camps' => array_values($sum), 'unknown' => $un, 'skipped' => $p['skipped'], 'cols' => $p['cols'], 'rows' => count($todo)];
}
function ads_day_put(int $camp, string $d, int $imp, int $clicks, int $spendC, int $conv, string $src, string $by): void {
    $v = [max(0, $imp), max(0, $clicks), max(0, $spendC), max(0, $conv), $src, $by, now_utc(), $camp, $d];
    if (q('SELECT 1 FROM ad_day WHERE camp_id=? AND d=?', [$camp, $d])->fetch()) q('UPDATE ad_day SET imp=?, clicks=?, spend_c=?, conv=?, src=?, by_user=?, updated_at=? WHERE camp_id=? AND d=?', $v);
    else q('INSERT INTO ad_day (imp,clicks,spend_c,conv,src,by_user,updated_at,camp_id,d) VALUES (?,?,?,?,?,?,?,?,?)', $v);
}

/* ---------- Données de la page ---------- */
function ads_ok_day($v): string { return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : ''; }
/** Nos propres chiffres, pour que l'étude parte du réel : panier moyen par service et part des visites du site qui paient. */
function ads_own(): array {
    $o = ['basket' => [], 'conv' => null, 'visits' => 0];
    try {
        $since = gmdate('Y-m-d H:i:s', time() - 86400 * 365);
        foreach (q("SELECT kind, COUNT(*) n, AVG(total_c) a FROM bookings WHERE status='paid' AND " . SV_SQL_REAL . ' AND created_at>=? GROUP BY kind', [$since])->fetchAll() as $r)
            $o['basket'][$r['kind']] = ['n' => (int)$r['n'], 'mad' => (int)round((float)$r['a'] / 100)];
    } catch (Throwable $e) {}
    try {
        ensure_stats_schema(); $d = gmdate('Y-m-d', time() - 86400 * 90);
        $v = st_n('SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d>=?', [$d]); $p = st_n("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d>=? AND t='pd' AND x NOT LIKE '%|test'", [$d]);
        $o['visits'] = $v; if ($v >= 200) $o['conv'] = round(100 * $p / $v, 2);
    } catch (Throwable $e) {}
    return $o;
}
function ads_data(string $platform, string $from, string $to): array {
    ads_schema(); ensure_booking_schema(); try { ensure_stats_schema(); } catch (Throwable $e) {}
    if (!isset(ADS_PLATFORMS[$platform])) $platform = 'openai';
    $conf = ads_conf();
    $today = today_ma();
    if ($to === '' || $to > $today) $to = $today;
    if ($from === '' || $from > $to) $from = gmdate('Y-m-d', strtotime($to . ' 12:00 UTC') - 86400 * 29);
    $zero = ['imp' => 0, 'clicks' => 0, 'spend' => 0.0, 'spend_mad' => 0.0, 'conv_p' => 0, 'visits' => 0, 'started' => 0, 'topay' => 0, 'contacts' => 0, 'bookings' => 0, 'value_mad' => 0.0, 'paid_mad' => 0.0, 'margin_mad' => 0.0, 'lost' => 0];
    $camps = []; $byCode = [];
    foreach (q('SELECT * FROM ad_camp WHERE platform=? ORDER BY id DESC', [$platform])->fetchAll() as $c) {
        $c['id'] = (int)$c['id'];
        $row = ['id' => $c['id'], 'code' => $c['code'], 'name' => $c['name'], 'ext_id' => $c['ext_id'], 'service' => $c['service'], 'landing' => $c['landing'], 'cur' => $c['cur'], 'budget' => $c['budget_c'] / 100,
            'starts' => $c['starts'], 'ends' => $c['ends'], 'status' => $c['status'], 'plan' => json_decode((string)$c['plan'], true) ?: null,
            'url' => ads_url($c), 'params' => ads_params($c), 'rate' => ads_rate($c['cur'], $conf), 'real' => $zero, 'days' => []];
        $camps[$c['id']] = $row; $byCode[$c['code']] = $c['id'];
    }
    $series = [];
    $day = function (string $d) use (&$series): void { $series[$d] ??= ['d' => $d, 'spend_mad' => 0.0, 'clicks' => 0, 'visits' => 0, 'bookings' => 0, 'value_mad' => 0.0]; };
    if ($camps) {
        $in = implode(',', array_map('intval', array_keys($camps)));
        foreach (q("SELECT * FROM ad_day WHERE camp_id IN ($in) AND d>=? AND d<=? ORDER BY d DESC", [$from, $to])->fetchAll() as $r) {
            $c = &$camps[(int)$r['camp_id']]; $sp = (int)$r['spend_c'] / 100; $mad = $sp * $c['rate'];
            $c['real']['imp'] += (int)$r['imp']; $c['real']['clicks'] += (int)$r['clicks']; $c['real']['spend'] += $sp; $c['real']['spend_mad'] += $mad; $c['real']['conv_p'] += (int)$r['conv'];
            $c['days'][] = ['d' => $r['d'], 'imp' => (int)$r['imp'], 'clicks' => (int)$r['clicks'], 'spend' => $sp, 'conv' => (int)$r['conv'], 'src' => $r['src']];
            $day($r['d']); $series[$r['d']]['spend_mad'] += $mad; $series[$r['d']]['clicks'] += (int)$r['clicks'];
            unset($c);
        }
        $codes = array_keys($byCode); $ph = implode(',', array_fill(0, count($codes), '?'));
        $team = ''; try { st_team_schema(); $team = ' AND v.sid NOT IN (SELECT sid FROM st_ex)'; } catch (Throwable $e) {}
        try {
            foreach (q("SELECT v.code, v.d, COUNT(*) n FROM ad_visit v WHERE v.code IN ($ph) AND v.d>=? AND v.d<=?$team GROUP BY v.code, v.d", [...$codes, $from, $to])->fetchAll() as $r) {
                $camps[$byCode[$r['code']]]['real']['visits'] += (int)$r['n']; $day($r['d']); $series[$r['d']]['visits'] += (int)$r['n'];
            }
            foreach (['started' => "e.t='bo'", 'topay' => "e.t='st' AND e.s='go'", 'contacts' => "e.t='ct'"] as $k => $w)
                foreach (q("SELECT v.code, COUNT(DISTINCT v.sid) n FROM ad_visit v JOIN st_ev e ON e.sid=v.sid WHERE v.code IN ($ph) AND v.d>=? AND v.d<=? AND $w$team GROUP BY v.code", [...$codes, $from, $to])->fetchAll() as $r)
                    $camps[$byCode[$r['code']]]['real'][$k] += (int)$r['n'];
        } catch (Throwable $e) {}
    }
    /* Réservations : la vérité vient de la table des réservations (paiement vérifié par le serveur), jamais du navigateur ni de la plateforme. */
    $last = [];
    if ($byCode) {
        $codes = array_keys($byCode); $ph = implode(',', array_fill(0, count($codes), '?'));
        $rows = q("SELECT ref, kind, status, total_c, paid_c, item_label, ad_code, created_at FROM bookings WHERE ad_code IN ($ph) AND " . SV_SQL_REAL . " AND status IN ('paid','refunded','cancelled') AND created_at>=? AND created_at<=? ORDER BY id DESC", [...$codes, $from . ' 00:00:00', $to . ' 23:59:59'])->fetchAll();
        foreach ($rows as $b) {
            $c = &$camps[$byCode[$b['ad_code']]]; $d = substr((string)$b['created_at'], 0, 10);
            if ($b['status'] === 'paid') {
                $val = (int)$b['total_c'] / 100; $m = (int)($conf['margin'][$b['kind']] ?? 25);
                $c['real']['bookings']++; $c['real']['value_mad'] += $val; $c['real']['paid_mad'] += (int)$b['paid_c'] / 100; $c['real']['margin_mad'] += $val * $m / 100;
                $day($d); $series[$d]['bookings']++; $series[$d]['value_mad'] += $val;
            } else $c['real']['lost']++;
            if (count($last) < 12) $last[] = ['ref' => $b['ref'], 'kind' => $b['kind'], 'label' => mb_substr((string)$b['item_label'], 0, 70), 'total' => (int)$b['total_c'] / 100, 'status' => $b['status'], 'd' => $d, 'camp' => $c['name']];
            unset($c);
        }
    }
    $total = $zero; foreach ($camps as $c) foreach ($zero as $k => $_) $total[$k] += $c['real'][$k];
    ksort($series);
    $plats = []; foreach (ADS_PLATFORMS as $k => $p) $plats[$k] = ['n' => $p['n'], 'cur' => $p['cur'], 'pre' => $p['pre']];
    try { foreach (q('SELECT platform, COUNT(*) n FROM ad_camp GROUP BY platform')->fetchAll() as $r) if (isset($plats[$r['platform']])) $plats[$r['platform']]['camps'] = (int)$r['n']; } catch (Throwable $e) {}
    $svc = []; foreach (ADS_SERVICES as $k => $s) $svc[$k] = ['n' => $s[0], 'land' => $s[1]];
    return ['p' => $platform, 'platforms' => $plats, 'services' => $svc, 'conf' => $conf, 'range' => ['from' => $from, 'to' => $to], 'today' => $today, 'own' => ads_own(),
        'camps' => array_values($camps), 'total' => $total, 'series' => array_values($series), 'last' => $last, 'site' => rtrim(public_base(), '/')];
}

/* ---------- Écritures ---------- */
function ads_in(): array {
    $raw = (string)file_get_contents('php://input');
    $j = strlen($raw) <= 2_000_000 ? json_decode($raw, true) : null;
    if (!is_array($j)) json_out(['error' => 'json'], 400);
    return $j;
}
function ads_camp_save(array $in, array $u): array {
    $id = (int)($in['id'] ?? 0);
    $old = $id ? q('SELECT * FROM ad_camp WHERE id=?', [$id])->fetch() : null;
    if ($id && !$old) return ['error' => 'Campagne introuvable.'];
    $platform = $old ? $old['platform'] : (string)($in['platform'] ?? '');
    if (!isset(ADS_PLATFORMS[$platform])) return ['error' => 'Plateforme inconnue.'];
    $name = s_clean($in['name'] ?? '', 120);
    if (mb_strlen($name) < 2) return ['error' => 'Donnez un nom à la campagne.'];
    $service = isset(ADS_SERVICES[$in['service'] ?? '']) ? (string)$in['service'] : 'all';
    $land = trim((string)($in['landing'] ?? ''));
    if ($land === '') $land = ADS_SERVICES[$service][1];
    if (!preg_match('#^/[A-Za-z0-9/_\-.%]{0,120}(\#[A-Za-z0-9_\-]{1,40})?$#', $land) || str_starts_with($land, '//')) return ['error' => 'La page d\'arrivée doit être une page du site, par exemple /transfert.'];
    $cur = in_array($in['cur'] ?? '', ADS_CURS, true) ? (string)$in['cur'] : ADS_PLATFORMS[$platform]['cur'];
    $status = in_array($in['status'] ?? '', ADS_STATUS, true) ? (string)$in['status'] : 'draft';
    $budget = max(0, min(100000000, (int)round((float)($in['budget'] ?? 0) * 100)));
    $starts = ads_ok_day($in['starts'] ?? ''); $ends = ads_ok_day($in['ends'] ?? '');
    $ext = st_clip($in['ext_id'] ?? '', 64, '/[^A-Za-z0-9_\-:.]/');
    if ($old) {
        q('UPDATE ad_camp SET name=?, ext_id=?, service=?, landing=?, cur=?, budget_c=?, starts=?, ends=?, status=?, updated_at=? WHERE id=?', [$name, $ext, $service, $land, $cur, $budget, $starts, $ends, $status, now_utc(), $id]);
        audit('ads_campagne', $u, 'ads', (string)$old['code'], 'Campagne modifiée : ' . $name);
        return ['ok' => true, 'id' => $id];
    }
    /* le code ne change plus jamais après la création : les liens déjà publiés doivent continuer à compter */
    $base = ADS_PLATFORMS[$platform]['pre'] . '-' . (ads_slug($name) ?: 'campagne'); $code = $base;
    /* « once » (bouton « campagne conseillée ») : deux appuis, ou un appui dont la réponse s'est perdue, ne créent jamais un double */
    if (!empty($in['once']) && ($had = q('SELECT id, code FROM ad_camp WHERE code=?', [$code])->fetch())) return ['ok' => true, 'id' => (int)$had['id'], 'code' => (string)$had['code'], 'existing' => true];
    for ($i = 2; $i < 200 && q('SELECT 1 FROM ad_camp WHERE code=?', [$code])->fetch(); $i++) $code = substr($base, 0, 34) . '-' . $i;
    if (!ads_code_ok($code)) return ['error' => 'Nom de campagne invalide.'];
    q('INSERT INTO ad_camp (platform,code,name,ext_id,service,landing,cur,budget_c,starts,ends,status,plan,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$platform, $code, $name, $ext, $service, $land, $cur, $budget, $starts, $ends, $status, is_array($in['plan'] ?? null) ? json_encode(ads_plan_clean($in['plan'])) : null, (string)$u['username'], now_utc(), now_utc()]);
    $new = (int)db()->lastInsertId();   // avant le journal, qui insère lui aussi
    audit('ads_campagne', $u, 'ads', $code, 'Campagne créée : ' . $name);
    return ['ok' => true, 'id' => $new, 'code' => $code];
}
/** Hypothèses de l'étude gardées avec la campagne, pour comparer ensuite « prévu » et « réel ». */
function ads_plan_clean(array $p): array {
    $n = fn($k, $lo, $hi) => is_numeric($p[$k] ?? null) ? max($lo, min($hi, round((float)$p[$k], 3))) : $lo;
    return ['budget' => $n('budget', 0, 100000), 'days' => (int)$n('days', 1, 365), 'cpc' => $n('cpc', 0.01, 100), 'conv' => $n('conv', 0.01, 100), 'basket' => (int)$n('basket', 1, 1000000), 'margin' => (int)$n('margin', 1, 100),
        'svc' => isset(ADS_SERVICES[$p['svc'] ?? '']) ? (string)$p['svc'] : 'all', 'at' => today_ma()];
}
function ads_route(array $u, string $path, string $method): never {
    /* Direction uniquement. Un compte « lecture seule », la réception ou le support n'entrent pas, même avec l'adresse exacte. */
    if (!ads_can($u)) {
        if ($path !== '/ads' || $method !== 'GET') json_out(['error' => 'forbidden'], 403);
        http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Cette page est réservée à la direction.</p>');
    }
    ads_schema();
    if ($path === '/ads' && $method === 'GET') ads_page($u);
    header('Cache-Control: no-store');
    if ($path === '/ads/data' && $method === 'GET') {
        $d = ads_data((string)($_GET['p'] ?? 'openai'), ads_ok_day($_GET['from'] ?? ''), ads_ok_day($_GET['to'] ?? ''));
        /* D'un coup d'œil : chaque plateforme qui a des campagnes, sur la même période. Mêmes règles de calcul, rien de plus. */
        $d['sum'] = [];
        foreach ($d['platforms'] as $k => $pl) if (!empty($pl['camps'])) {
            $t = $k === $d['p'] ? $d['total'] : ads_data($k, $d['range']['from'], $d['range']['to'])['total'];
            $d['sum'][] = ['p' => $k, 'n' => $pl['n'], 'spend_mad' => $t['spend_mad'], 'clicks' => $t['clicks'], 'visits' => $t['visits'], 'bookings' => $t['bookings'], 'value_mad' => $t['value_mad'], 'margin_mad' => $t['margin_mad']];
        }
        json_out($d);
    }
    if ($method !== 'POST') json_out(['error' => 'introuvable'], 404);
    if (!csrf_ok($_SERVER['HTTP_X_CSRF'] ?? null)) json_out(['error' => 'Session expirée : rechargez la page.'], 403);
    $in = ads_in();
    if ($path === '/ads/camp') { $r = ads_camp_save($in, $u); json_out($r, isset($r['error']) ? 422 : 200); }
    if ($path === '/ads/camp/delete') {
        $c = q('SELECT * FROM ad_camp WHERE id=?', [(int)($in['id'] ?? 0)])->fetch();
        if (!$c) json_out(['error' => 'Campagne introuvable.'], 404);
        q('DELETE FROM ad_day WHERE camp_id=?', [$c['id']]); q('DELETE FROM ad_camp WHERE id=?', [$c['id']]);
        audit('ads_campagne_supprimee', $u, 'ads', (string)$c['code'], 'Campagne supprimée : ' . $c['name'] . ' (les réservations gardent leur marque)');
        json_out(['ok' => true]);
    }
    if ($path === '/ads/plan') {
        $c = q('SELECT * FROM ad_camp WHERE id=?', [(int)($in['id'] ?? 0)])->fetch();
        if (!$c) json_out(['error' => 'Campagne introuvable.'], 404);
        q('UPDATE ad_camp SET plan=?, updated_at=? WHERE id=?', [json_encode(ads_plan_clean(is_array($in['plan'] ?? null) ? $in['plan'] : [])), now_utc(), $c['id']]);
        audit('ads_etude', $u, 'ads', (string)$c['code'], 'Étude enregistrée comme plan');
        json_out(['ok' => true]);
    }
    if ($path === '/ads/day') {
        $c = q('SELECT * FROM ad_camp WHERE id=?', [(int)($in['id'] ?? 0)])->fetch(); $d = ads_ok_day($in['d'] ?? '');
        if (!$c) json_out(['error' => 'Choisissez une campagne.'], 422);
        if ($d === '' || $d > today_ma()) json_out(['error' => 'Date invalide.'], 422);
        if (!empty($in['delete'])) { q('DELETE FROM ad_day WHERE camp_id=? AND d=?', [$c['id'], $d]); audit('ads_jour', $u, 'ads', (string)$c['code'], "Jour $d effacé"); json_out(['ok' => true]); }
        $sp = (int)round(max(0, min(10000000, (float)($in['spend'] ?? 0))) * 100);
        ads_day_put((int)$c['id'], $d, (int)($in['imp'] ?? 0), (int)($in['clicks'] ?? 0), $sp, (int)($in['conv'] ?? 0), 'manual', (string)$u['username']);
        audit('ads_jour', $u, 'ads', (string)$c['code'], "Jour $d : " . number_format($sp / 100, 2, ',', ' ') . ' ' . $c['cur'] . ', ' . (int)($in['clicks'] ?? 0) . ' clics');
        json_out(['ok' => true]);
    }
    if ($path === '/ads/import') {
        $pl = isset(ADS_PLATFORMS[$in['p'] ?? '']) ? (string)$in['p'] : 'openai';
        $r = ads_import($pl, (string)($in['csv'] ?? ''), (int)($in['id'] ?? 0), !empty($in['commit']), $u);
        json_out($r, $r['ok'] ? 200 : 422);
    }
    if ($path === '/ads/conf') {
        $c = ads_conf_clean($in, ads_conf()); nt_meta_set('ads_conf', (string)json_encode($c));
        audit('ads_reglages', $u, 'ads', '', 'Taux et marges de la publicité modifiés');
        json_out(['ok' => true, 'conf' => $c]);
    }
    json_out(['error' => 'introuvable'], 404);
}
function ads_page(array $u): never {
    $boot = json_encode(['csrf' => csrf(), 'role' => $u['role']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self'; frame-ancestors " . frame_anc() . "; form-action 'self'; base-uri 'none'");
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Publicité · Sabor Voyage</title>'
       . '<link rel="icon" href="/assets/logo-v2.png"><link rel="stylesheet" href="/assets/base.css?v=' . av('base.css') . '"><link rel="stylesheet" href="/assets/panel.css?v=' . av('panel.css') . '">' . ui_css() . '<link rel="stylesheet" href="/assets/ads.css?v=' . av('ads.css') . '"></head>'
       . '<body class="' . ui_body('pn-page ad-page') . '">' . topbar($u, 'ads') . '<main class="ad" id="ad"><noscript>JavaScript est nécessaire pour afficher cette page.</noscript></main>'
       . '<script>window.ADBOOT=' . $boot . ';</script><script src="/assets/ads.js?v=' . av('ads.js') . '"></script>' . adm_js() . '</body></html>';
    exit;
}
