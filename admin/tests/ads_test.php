<?php
declare(strict_types=1);
/* Publicité (/ads) : lecture du fichier de la plateforme, lien campagne → visite → réservation, et QUI peut ouvrir la section.
   Entre par HTTP avec chaque rôle de l'administration : seuls le propriétaire et le gestionnaire passent ; tout le reste reçoit 403, pages et données.
   Usage : php admin/tests/ads_test.php   (SQLite temporaire ; SV_KEEP=1 laisse le serveur ouvert pour regarder la page) */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe (serveur réel ?).\n"); exit(2); }
$tmp = sys_get_temp_dir() . '/sv_ads_' . getmypid(); mkdir($tmp);
$pa = (int)(getenv('SV_PORT') ?: 8795); $A = "http://127.0.0.1:$pa";
file_put_contents($conf, '<?php return ' . var_export(['dsn' => getenv('SV_DSN') ?: "sqlite:$tmp/t.db", 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null,
    'secret' => 'test-secret', 'admin_url' => $A, 'calendar_url' => 'http://127.0.0.1:1', 'public_url' => 'https://saborvoyage.test/', 'payments' => ['gateway' => 'none'], 'notify_email' => 't@example.com', 'mail_from' => 'n@example.com', 'files_dir' => "$tmp/files"], true) . ';');
$srv = [];
register_shutdown_function(function () use ($conf, &$srv, $tmp) { @unlink($conf); foreach ($srv as $s) proc_terminate($s); foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir((string)$f) : @unlink((string)$f); @rmdir($tmp); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'ads', 'avis', 'notify', 'support', 'passkey', 'teamcal', 'app'] as $f) require_once "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $fail = 0; $n = 0;
function ok(bool $c, string $w): void { global $fail, $n; $n++; if (!$c) { $fail++; echo " FAIL $w\n"; } elseif (getenv('SV_V')) echo "  ok  $w\n"; }

if (getenv('SV_RESET') && is_mysql()) { db()->exec('SET FOREIGN_KEY_CHECKS=0'); foreach (db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) db()->exec("DROP TABLE `$t`"); }
create_schema(); ensure_booking_schema(); ensure_bureau_schema(); promo_ensure(); mad_mark(); ensure_tc_schema(); ensure_app_schema(); ensure_stats_schema(); ads_schema();
db()->exec('DELETE FROM bookings'); db()->exec('DELETE FROM users');

/* ---------- 1. Lecture des nombres, des dates et du fichier ---------- */
ok(ads_num('$1,234.56') === 1234.56 && ads_num('1.234,56 €') === 1234.56 && ads_num('12,5') === 12.5 && ads_num('1,234') === 1234.0 && ads_num('') === 0.0, 'nombres : formats américain et européen');
ok(ads_date('2027-01-05') === '2027-01-05' && ads_date('1/5/2027') === '2027-01-05' && ads_date('25/01/2027') === '2027-01-25' && ads_date('Jan 5, 2027') === '2027-01-05' && ads_date('Total') === '' && ads_date('2027-02-31') === '', 'dates : ISO, américaine, européenne, texte, invalides');
$csv = "Date,Campaign name,Ad name,Impressions,Clicks,Spend (USD),CTR,Avg CPC,Conversions\n2027-01-05,Transferts RAK,Annonce A,1000,20,\"$12.50\",2%,0.63,1\n2027-01-05,Transferts RAK,Annonce B,500,10,\$7.50,2%,0.75,0\n2027-01-06,Transferts RAK,Annonce A,\"1,200\",30,\$20.00,2.5%,0.67,2\nTotal,,,2700,60,\$40.00,,,3\n2027-01-06,Inconnue,X,10,1,\$1.00,,,0\n";
$p = ads_parse_csv($csv);
ok($p['error'] === '' && count($p['rows']) === 3 && $p['skipped'] === 1, 'fichier : 3 jours-campagne, ligne Total ignorée');
$r5 = array_values(array_filter($p['rows'], fn($r) => $r['d'] === '2027-01-05'))[0] ?? [];
ok(($r5['imp'] ?? 0) === 1500 && ($r5['clicks'] ?? 0) === 30 && ($r5['spend_c'] ?? 0) === 2000 && ($r5['conv'] ?? 0) === 1, 'fichier : les annonces d\'un même jour s\'additionnent');
$fr = ads_parse_csv("\xEF\xBB\xBFJour;Dépense;Clics;Affichages\n05/01/2027;12,50;20;1 000\n");
ok($fr['error'] === '' && $fr['rows'][0]['d'] === '2027-01-05' && $fr['rows'][0]['spend_c'] === 1250 && $fr['rows'][0]['imp'] === 1000, 'fichier : point-virgule, virgule décimale, en-têtes en français');
ok(ads_parse_csv("a,b\n1,2\n")['error'] === 'nodate' && ads_parse_csv('')['error'] === 'empty', 'fichier : erreurs claires');
ok(ads_code_ok('oa-transferts') && !ads_code_ok('Oa') && !ads_code_ok('a') && !ads_code_ok("x'--") && ads_slug('Transferts aéroport Marrakech !') === 'transferts-aeroport-marrakech', 'codes de campagne');

/* ---------- 2. Serveur et personnes ---------- */
const PW = 'clave-de-prueba-1'; $now = gmdate('Y-m-d H:i:s');
$adm = function (string $u, string $role, ?string $scope = null) use ($now) { q('INSERT INTO users (username,name,role,pass_hash,created_at,scope) VALUES (?,?,?,?,?,?)', [$u, ucfirst($u), $role, pw_hash(PW), $now, $scope]); };
$adm('jefe', 'owner'); $adm('gestor', 'manager'); $adm('lector', 'viewer'); $adm('solostats', 'viewer', 'stats,resa,promos'); $adm('nada', 'viewer', '-'); $adm('recep', 'reception'); $adm('recepstats', 'reception', 'resa,stats');
file_put_contents("$tmp/adm.php", '<?php $r=' . var_export($root, true) . ';$p=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH);
if($p==="/__in"){require "$r/src/lib.php";start_session();$u=q("SELECT id FROM users WHERE username=?",[$_GET["as"]])->fetch();$_SESSION=["uid"=>$u["id"],"full"=>true,"seen"=>time()];echo "ok";exit;}
$f=$r.$p;if($p!=="/"&&is_file($f)&&!str_ends_with($p,".php"))return false;require "$r/index.php";');
$srv[] = proc_open([PHP_BINARY, '-d', 'sendmail_path=/bin/true', '-S', "127.0.0.1:$pa", '-t', $root, "$tmp/adm.php"], [1 => ['file', "$tmp/adm.log", 'w'], 2 => ['file', "$tmp/adm.log", 'w']], $pp, $root);
for ($i = 0; $i < 60; $i++) { if (@fsockopen('127.0.0.1', $pa)) break; usleep(100000); }
final class Nav {
    private $ch; public string $csrf = '';
    function __construct() { $this->ch = curl_init(); curl_setopt_array($this->ch, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_PROXY => '', CURLOPT_USERAGENT => 'Mozilla/5.0 (X11; Linux x86_64) Test Navigateur']); }
    function go(string $url, ?array $json = null, bool $csrf = true): array {
        if ($json === null) curl_setopt_array($this->ch, [CURLOPT_URL => $url, CURLOPT_HTTPGET => true, CURLOPT_HTTPHEADER => []]);
        else curl_setopt_array($this->ch, [CURLOPT_URL => $url, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($json ?: new stdClass), CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $csrf ? ['X-CSRF: ' . $this->csrf] : [])]);
        $b = (string)curl_exec($this->ch); return [(int)curl_getinfo($this->ch, CURLINFO_HTTP_CODE), $b, json_decode($b, true)];
    }
}
function admin(string $as): Nav { global $A; $n = new Nav; $n->go("$A/__in?as=$as"); $h = $n->go("$A/account")[1]; if (preg_match('/name="csrf" value="([^"]+)"/', $h, $m)) $n->csrf = $m[1]; return $n; }

/* ---------- 3. Qui ouvre la section : direction oui, tous les autres non (page, données, écritures) ---------- */
$anon = new Nav;
ok($anon->go("$A/ads")[0] !== 200 && !is_array($anon->go("$A/ads/data")[2] ?? null), 'sans session : rien');
foreach (['jefe' => true, 'gestor' => true, 'lector' => false, 'solostats' => false, 'nada' => false, 'recep' => false, 'recepstats' => false] as $who => $may) {
    $x = admin($who);
    [$c1, $b1] = $x->go("$A/ads"); [$c2, , $j2] = $x->go("$A/ads/data");
    [$c3] = $x->go("$A/ads/camp", ['platform' => 'openai', 'name' => "Intrus $who"]);
    [$c4] = $x->go("$A/ads/import", ['p' => 'openai', 'csv' => $csv, 'commit' => true]);
    [$c5] = $x->go("$A/ads/conf", ['usd' => 55]);
    $home = $x->go("$A/account")[1]; $srch = $x->go("$A/recherche?q=publicit")[1];
    if ($may) {
        ok($c1 === 200 && str_contains($b1, 'id="ad"') && $c2 === 200 && isset($j2['camps']), "$who : ouvre la page et les données");
        ok(str_contains($home, 'href="/ads"') && str_contains($srch, 'href="/ads"'), "$who : la section est dans son menu et sa recherche");
    } else {
        ok($c1 === 403 && !str_contains($b1, 'id="ad"') && $c2 === 403 && !isset($j2['camps']), "$who : page et données refusées ($c1/$c2)");
        ok($c3 === 403 && $c4 === 403 && $c5 === 403, "$who : écritures refusées ($c3/$c4/$c5)");
        ok(!str_contains($home, 'href="/ads"') && !str_contains($srch, 'href="/ads"'), "$who : la section n'apparaît ni dans le menu ni dans la recherche");
    }
}
ok((int)q("SELECT COUNT(*) c FROM ad_camp")->fetch()['c'] === 2 && ads_conf()['usd'] === 55.0, 'seules les écritures de la direction ont eu lieu');
db()->exec('DELETE FROM ad_camp'); db()->exec('DELETE FROM ad_day'); nt_meta_set('ads_conf', '');

/* ---------- 4. Campagne, lien, visite, réservation, dépense ---------- */
$j = admin('jefe');
[$c, , $r] = $j->go("$A/ads/camp", ['platform' => 'openai', 'name' => 'Transferts RAK', 'service' => 'transfer', 'budget' => 25], false);
ok($c === 403, 'sans jeton de session (CSRF) : refusé');
[$c, , $r] = $j->go("$A/ads/camp", ['platform' => 'openai', 'name' => 'Transferts RAK', 'service' => 'transfer', 'budget' => 25]);
$code = $r['code'] ?? ''; $cid = (int)($r['id'] ?? 0);
ok($c === 200 && $code === 'oa-transferts-rak', "campagne créée, code $code");
[, , $r2] = $j->go("$A/ads/camp", ['platform' => 'openai', 'name' => 'Transferts RAK', 'service' => 'acc']);
ok(($r2['code'] ?? '') === 'oa-transferts-rak-2', 'deux campagnes du même nom : codes différents');
ok($j->go("$A/ads/camp", ['platform' => 'openai', 'name' => 'X', 'landing' => 'https://evil.test/'])[0] === 422 && $j->go("$A/ads/camp", ['platform' => 'openai', 'name' => 'Bonne', 'landing' => '//evil.test'])[0] === 422, 'page d\'arrivée : uniquement une page du site');
$d = $j->go("$A/ads/data")[2]; $cc = array_values(array_filter($d['camps'], fn($x) => $x['id'] === $cid))[0];
ok($cc['url'] === 'https://saborvoyage.test/transfert?ad=oa-transferts-rak' && str_contains($cc['params'], 'utm_source=chatgpt') && str_contains($cc['params'], '{ad_id}'), 'lien et paramètres de la campagne');
ok(ads_url(['landing' => '/#logements', 'code' => 'oa-x1'], 'en') === 'https://saborvoyage.test/en/?ad=oa-x1#logements', 'lien avec ancre et langue');

/* visites : le site public envoie le code ; un code inconnu ne crée rien */
$pub = new Nav; $today = today_ma();
$ev = fn(string $sid, string $a, array $e) => $pub->go("$A/api/stat", ['s' => $sid, 'd' => 'm', 'l' => 'fr', 'r' => 'ads', 'a' => $a, 'ai' => 'ad_77', 'e' => $e], false);
$ev('aaaaaaaaa1', $code, [['t' => 'pv', 'k' => 'tr'], ['t' => 'bo', 'k' => 'tr'], ['t' => 'st', 's' => 'go', 'k' => 'tr']]);
$ev('aaaaaaaaa1', $code, [['t' => 'dw', 'k' => 'tr', 'v' => 20]]);
$ev('aaaaaaaaa2', $code, [['t' => 'pv', 'k' => 'tr'], ['t' => 'ct', 's' => 'wa']]);
$ev('aaaaaaaaa3', 'oa-inventee', [['t' => 'pv', 'k' => 'tr']]);
$ev('aaaaaaaaa4', "x' OR 1=1 --", [['t' => 'pv', 'k' => 'tr']]);
ok((int)q('SELECT COUNT(*) c FROM ad_visit')->fetch()['c'] === 2 && q('SELECT adid FROM ad_visit WHERE sid=?', ['aaaaaaaaa1'])->fetch()['adid'] === 'ad_77', 'visites : une par visite, codes inconnus ignorés');

/* réservations : payée réelle (compte), de test (ne compte pas), en attente (ne compte pas), remboursée (signalée), code inventé (pas de marque) */
$mk = function (string $status, int $total, int $paid, int $test, string $ad) use ($now, $today) {
    $ref = new_ref('transfer');
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_c,is_test) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, 'transfer', $status, 'full', 'MAD', $total, $total, 'MAD', $total, 'Marca Dupont', 'secreto@leakmail.test', '+212698765432', 'fr', 'transfer', '', 'Aéroport → Riad', $today, $today, '{}', 'payzone', '', '127.0.0.1', $now, $now, $paid, $test]);
    ads_tag_booking($ref, ['ad' => $ad, 'adid' => 'ad_77']);
    return $ref;
};
$b1 = $mk('paid', 40000, 40000, 0, $code); $mk('paid', 99900, 99900, 1, $code); $mk('pending', 50000, 0, 0, $code); $mk('refunded', 30000, 0, 0, $code); $b5 = $mk('paid', 70000, 70000, 0, 'oa-inventee');
ok(q('SELECT ad_code, ad_ref FROM bookings WHERE ref=?', [$b1])->fetch() == ['ad_code' => $code, 'ad_ref' => 'ad_77'] && q('SELECT ad_code FROM bookings WHERE ref=?', [$b5])->fetch()['ad_code'] === '', 'la réservation garde la campagne ; un code inventé ne marque rien');

/* dépense : une journée à la main, puis le fichier (aperçu sans rien écrire, puis enregistrement) */
ok($j->go("$A/ads/day", ['id' => $cid, 'd' => $today, 'spend' => 10, 'clicks' => 20, 'imp' => 900])[0] === 200 && $j->go("$A/ads/day", ['id' => $cid, 'd' => '2999-01-01', 'spend' => 1])[0] === 422, 'journée saisie ; date future refusée');
[, , $amb] = $j->go("$A/ads/import", ['p' => 'openai', 'csv' => $csv, 'commit' => true]);
ok($amb['rows'] === 0 && count($amb['unknown']) === 2 && (int)q('SELECT COUNT(*) c FROM ad_day')->fetch()['c'] === 1, 'deux campagnes du même nom et aucune choisie : rien n\'est deviné');
[$c, , $pv] = $j->go("$A/ads/import", ['p' => 'openai', 'csv' => $csv, 'id' => $cid]);
ok($c === 200 && $pv['saved'] === false && $pv['rows'] === 2 && $pv['camps'][0]['clicks'] === 60 && $pv['unknown'][0]['name'] === 'Inconnue' && (int)q('SELECT COUNT(*) c FROM ad_day')->fetch()['c'] === 1, 'aperçu du fichier : rien n\'est écrit, campagne inconnue signalée');
[$c, , $pv] = $j->go("$A/ads/import", ['p' => 'openai', 'csv' => $csv, 'id' => $cid, 'commit' => true]);
ok($c === 200 && $pv['saved'] === true && (int)q('SELECT COUNT(*) c FROM ad_day')->fetch()['c'] === 3, 'fichier enregistré');
$j->go("$A/ads/import", ['p' => 'openai', 'csv' => $csv, 'id' => $cid, 'commit' => true]);
ok((int)q('SELECT COUNT(*) c FROM ad_day')->fetch()['c'] === 3 && (int)q("SELECT spend_c FROM ad_day WHERE d='2027-01-05'")->fetch()['spend_c'] === 2000, 'importer deux fois le même fichier ne double rien');
ok($j->go("$A/ads/import", ['p' => 'openai', 'csv' => "a,b\n1,2"])[0] === 422, 'fichier illisible : erreur, rien d\'écrit');

/* ---------- 5. Le calcul du réel ---------- */
$d = $j->go("$A/ads/data?from=$today&to=$today")[2]; $cc = array_values(array_filter($d['camps'], fn($x) => $x['id'] === $cid))[0]; $R = $cc['real'];
ok($R['clicks'] === 20 && abs($R['spend'] - 10) < .001 && abs($R['spend_mad'] - 100) < .001, 'dépense du jour convertie en dirhams (10 $ = 100 MAD)');
ok($R['visits'] === 2 && $R['started'] === 1 && $R['topay'] === 1 && $R['contacts'] === 1, 'parcours : visites, réservation commencée, paiement ouvert, contact');
ok($R['bookings'] === 1 && abs($R['value_mad'] - 400) < .001 && abs($R['margin_mad'] - 100) < .001 && $R['lost'] === 1, 'une seule réservation réelle et payée compte ; marge 25 % ; la remboursée est signalée à part');
ok(count($d['last']) === 2 && !str_contains(json_encode($d), 'leakmail') && !str_contains(json_encode($d), 'Dupont') && !str_contains(json_encode($d), '698765432'), 'aucune donnée personnelle de client dans la page');
ok($j->go("$A/ads/plan", ['id' => $cid, 'plan' => ['budget' => 25, 'days' => 30, 'cpc' => 0.6, 'conv' => 1, 'basket' => 350, 'margin' => 25, 'svc' => 'transfer', 'evil' => '<script>']])[0] === 200, 'étude enregistrée');
$pl = json_decode((string)q('SELECT plan FROM ad_camp WHERE id=?', [$cid])->fetch()['plan'], true);
ok($pl['cpc'] === 0.6 && $pl['days'] === 30 && !isset($pl['evil']), 'plan nettoyé par le serveur');
ok($j->go("$A/ads/conf", ['usd' => 9.5, 'eur' => 10.9, 'min_clicks' => 50, 'margin' => ['transfer' => 30, 'acc' => 999]])[0] === 200 && ads_conf()['usd'] === 9.5 && ads_conf()['margin']['transfer'] === 30 && ads_conf()['margin']['acc'] === 20, 'réglages : valeurs hors bornes ignorées');
/* une visite du réseau de l'équipe ne compte pas */
st_mark(['aaaaaaaaa2'], 'test');
ok($j->go("$A/ads/data?from=$today&to=$today")[2]['total']['visits'] === 1, 'visite de l\'équipe exclue');
/* supprimer la campagne : les jours partent, la réservation garde sa marque */
ok($j->go("$A/ads/camp/delete", ['id' => $cid])[0] === 200 && (int)q('SELECT COUNT(*) c FROM ad_day')->fetch()['c'] === 0 && q('SELECT ad_code FROM bookings WHERE ref=?', [$b1])->fetch()['ad_code'] === $code, 'campagne supprimée proprement');
/* ---------- Google Ads à côté de ChatGPT : chacun son lien, sa visite, sa réservation et son argent ---------- */
[, , $g] = $j->go("$A/ads/camp", ['platform' => 'google', 'name' => 'Excursions Marrakech', 'service' => 'exc', 'landing' => '/excursion/trois-vallees', 'budget' => 15, 'status' => 'live']);
$gc = (string)($g['code'] ?? ''); [, , $gd] = $j->go("$A/ads/data?p=google&from=$today&to=$today"); $gcamp = $gd['camps'][0] ?? [];
ok($gc === 'go-excursions-marrakech' && ($gcamp['url'] ?? '') === 'https://saborvoyage.test/excursion/trois-vallees?ad=go-excursions-marrakech' && str_contains($gcamp['params'] ?? '', 'utm_source=google') && str_contains($gcamp['params'] ?? '', '{creative}'), 'google : lien propre et paramètres pour le suffixe d\'URL finale');
$ev('gggggggggg1', $gc, [['t' => 'pv', 'k' => 'ex'], ['t' => 'bo', 'k' => 'ex']]); $ev('gggggggggg2', $gc, [['t' => 'pv', 'k' => 'ex']]);
ads_known('', true);   // ce test tient dans un seul processus : on relit les campagnes, comme le fait chaque requête réelle
$gref = $mk('paid', 98000, 98000, 0, $gc);
$gcsv = "Rapport de campagnes\n1 janv. 2027 - 31 janv. 2027\nJour,Campagne,Clics,Impr.,Coût,Conversions\n$today,Excursions Marrakech,40,\"2 000\",\"120,50\",\"1,00\"\nTotal : compte,,40,2000,\"120,50\",\"1,00\"\n";
$gp = ads_parse_csv($gcsv);
ok($gp['error'] === '' && count($gp['rows']) === 1 && $gp['rows'][0]['clicks'] === 40 && $gp['rows'][0]['spend_c'] === 12050 && $gp['rows'][0]['imp'] === 2000, 'google : fichier avec lignes de titre, « Impr. », « Coût » et ligne Total');
$g16 = "\xFF\xFE" . mb_convert_encoding("Day\tCampaign\tClicks\tImpr.\tCost\n$today\tExcursions Marrakech\t40\t2000\t120.50\n", 'UTF-16LE', 'UTF-8');
ok(count(ads_parse_csv($g16)['rows']) === 1 && ads_parse_csv($g16)['rows'][0]['spend_c'] === 12050, 'google : fichier « Excel .csv » en UTF-16 avec tabulations');
[$c] = $j->go("$A/ads/import", ['p' => 'google', 'csv' => $gcsv, 'commit' => true]);
[, , $gd] = $j->go("$A/ads/data?p=google&from=$today&to=$today"); [, , $od] = $j->go("$A/ads/data?p=openai&from=$today&to=$today");
$sum = []; foreach ($od['sum'] ?? [] as $r) $sum[$r['p']] = $r;
ok($c === 200 && $gd['total']['visits'] === 2 && $gd['total']['bookings'] === 1 && abs($gd['total']['value_mad'] - 980) < 0.01 && abs($gd['total']['spend'] - 120.5) < 0.01 && $gd['total']['clicks'] === 40, 'google : visites, réservation payée, argent et dépense dans son onglet');
ok(isset($sum['google'], $sum['openai']) && $sum['google']['bookings'] === 1 && $sum['google']['visits'] === 2 && abs($sum['google']['value_mad'] - 980) < 0.01 && $sum['openai']['bookings'] === $od['total']['bookings'] && $sum['openai']['visits'] === $od['total']['visits']
    && !in_array($gref, array_column($od['last'], 'ref'), true) && in_array($gref, array_column($gd['last'], 'ref'), true), 'd\'un coup d\'œil : chaque plateforme séparée, rien ne se mélange');
foreach (['lector', 'recep', 'nada'] as $as) { [$c, $b] = admin($as)->go("$A/ads/data?p=google"); ok($c === 403 && json_decode($b, true) === null || ($c === 403 && !isset(json_decode($b, true)['sum'])), "google · $as → $c, sans données"); ok(!str_contains($b, 'go-excursions') && !str_contains($b, 'value_mad'), "google · $as : rien ne fuit"); }

/* ---------- Bouton « Préparer la campagne conseillée » : un seul envoi, jamais de double, le code ne bouge pas ---------- */
$sug = ['platform' => 'openai', 'name' => 'Excursions depuis Marrakech', 'service' => 'exc', 'budget' => 25, 'status' => 'draft', 'once' => true, 'plan' => ['svc' => 'exc', 'budget' => 25, 'days' => 10, 'cpc' => .6, 'conv' => 2, 'basket' => 900, 'margin' => 30, 'cur' => 'USD']];
[$c1, , $s1] = $j->go("$A/ads/camp", $sug); [$c2, , $s2] = $j->go("$A/ads/camp", $sug); [, , $s3] = admin('gestor')->go("$A/ads/camp", $sug);
$nb = (int)q("SELECT COUNT(*) c FROM ad_camp WHERE code LIKE 'oa-excursions-depuis-marrakech%'")->fetch()['c'];
ok($c1 === 200 && ($s1['code'] ?? '') === 'oa-excursions-depuis-marrakech' && empty($s1['existing']), 'campagne conseillée : créée avec le code attendu');
ok($c2 === 200 && ($s2['id'] ?? 0) === $s1['id'] && !empty($s2['existing']) && ($s3['id'] ?? 0) === $s1['id'] && $nb === 1, 'campagne conseillée : un deuxième appui (ou une autre personne) retrouve la même, sans double');
ok(str_contains((string)q('SELECT plan FROM ad_camp WHERE id=?', [$s1['id']])->fetch()['plan'], '"days":10'), 'campagne conseillée : le plan est enregistré dans le même envoi');
[$c4, , $s4] = $j->go("$A/ads/camp", ['platform' => 'openai', 'name' => 'Excursions depuis Marrakech', 'service' => 'exc']);
ok($c4 === 200 && ($s4['code'] ?? '') === 'oa-excursions-depuis-marrakech-2', 'sans « once », une campagne du même nom reste possible, avec son propre code');
foreach (['lector', 'recep', 'nada'] as $as) { [$c] = admin($as)->go("$A/ads/camp", $sug); ok($c === 403, "campagne conseillée · $as → $c"); }
[$c] = $j->go("$A/ads/camp", $sug, false); ok($c === 403, 'campagne conseillée : refusée sans jeton de session');

ok((int)q("SELECT COUNT(*) c FROM audit WHERE action LIKE 'ads_%'")->fetch()['c'] >= 6, 'chaque écriture est dans le journal d\'activité');

echo $fail ? "ads_test : $fail échec(s) sur $n\n" : "ads_test : $n vérifications OK\n";
if (getenv('SV_KEEP')) { echo "Serveur : $A/__in?as=jefe puis $A/ads\n"; sleep((int)getenv('SV_KEEP')); }
exit($fail ? 1 : 0);
