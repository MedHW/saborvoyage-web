<?php
declare(strict_types=1);
/* Trajet sur mesure et « Aujourd'hui » : qui crée un lien (direction et gestion, vérifié par HTTP avec chaque rôle), ce que le lien montre,
   le prix qui vient toujours du serveur, un seul paiement par lien, retrait et date passée ; la page du jour et ses fiches, rôle par rôle.
   Usage : php admin/tests/quote_test.php   (SQLite temporaire ; SV_DSN/SV_USER/SV_PASS/SV_RESET=1 pour MariaDB) */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe (serveur réel ?).\n"); exit(2); }
$tmp = sys_get_temp_dir() . '/sv_quo_' . getmypid(); mkdir($tmp);
$pa = (int)(getenv('SV_PORT') ?: 8798); $A = "http://127.0.0.1:$pa";
file_put_contents($conf, '<?php return ' . var_export(['dsn' => getenv('SV_DSN') ?: "sqlite:$tmp/t.db", 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null,
    'secret' => 'test-secret', 'admin_url' => $A, 'calendar_url' => 'http://127.0.0.1:1', 'public_url' => 'https://saborvoyage.test/', 'payments' => ['gateway' => 'sandbox', 'min_form_ms' => 0, 'ip_hourly' => 500], 'notify_email' => 't@example.com', 'mail_from' => 'n@example.com',
    'files_dir' => "$tmp/files", 'mail_off' => true, 'rate_limit_off' => true, 'cors' => 'https://saborvoyage.test'], true) . ';');
$srv = [];
register_shutdown_function(function () use ($conf, &$srv, $tmp) { @unlink($conf); foreach ($srv as $s) proc_terminate($s); if (getenv('SV_KEEP')) return; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir((string)$f) : @unlink((string)$f); @rmdir($tmp); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis', 'notify', 'support', 'passkey', 'teamcal', 'app', 'qr', 'partner', 'dcr', 'quote'] as $f) require_once "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $fail = 0; $n = 0;
function ok(bool $c, string $w): void { global $fail, $n; $n++; if (!$c) { $fail++; echo " FAIL $w\n"; } elseif (getenv('SV_V')) echo "  ok  $w\n"; }

if (getenv('SV_RESET') && is_mysql()) { db()->exec('SET FOREIGN_KEY_CHECKS=0'); foreach (db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) db()->exec("DROP TABLE `$t`"); }
create_schema(); ensure_booking_schema(); ensure_bureau_schema(); promo_ensure(); mad_mark(); ensure_tc_schema(); ensure_app_schema(); ptn_schema(); quo_schema();
db()->exec('DELETE FROM bookings'); db()->exec('DELETE FROM users'); db()->exec('DELETE FROM trip_quotes');

/* ---------- Personnes et réservations (marques faciles à chercher dans les réponses) ---------- */
const PW = 'clave-de-prueba-1'; $now = gmdate('Y-m-d H:i:s');
$adm = function (string $u, string $role, ?string $scope = null) use ($now) { q('INSERT INTO users (username,name,role,pass_hash,created_at,scope) VALUES (?,?,?,?,?,?)', [$u, ucfirst($u), $role, pw_hash(PW), $now, $scope]); };
$adm('jefe', 'owner'); $adm('gestor', 'manager'); $adm('lector', 'viewer'); $adm('soloresa', 'viewer', 'resa'); $adm('nada', 'viewer', '-'); $adm('recep', 'reception'); $adm('gest', 'gestion');
$day = gmdate('Y-m-d', time() + 5 * 86400); $past = gmdate('Y-m-d', time() - 3 * 86400);
$mk = function (string $kind, array $d, string $label, string $on, string $status = 'paid') use ($now) {
    $ref = new_ref($kind);
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,paid_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, $kind, $status, 'full', 'MAD', 777100, 777100, 777100, 'MAD', 777100, 'Marca Dupont', 'secreto@leakmail.test', '+212698765432', 'en', 'x', 'u1', $label, $on, $on, json_encode($d), 'payzone', '', '127.0.0.1', $now, $now]);
    return $ref;
};
$T = fn(string $on) => ['date' => $on, 'time' => '14:35', 'trip' => 'one', 'passengers' => 2, 'child_seats' => 1, 'vehicle_label' => 'Berline', 'flight' => 'AT771', 'km' => 12, 'tkind' => 'air',
    'from' => ['name' => 'Aéroport Menara', 'city' => 'Marrakech', 'src' => 'cat'], 'to' => ['name' => 'Riad Zitoun', 'city' => 'Marrakech', 'src' => 'g']];
$rT = $mk('transfer', $T($day), 'Aéroport → Riad', $day); $rE = $mk('exc', ['date' => $day, 'time' => '09:00', 'people' => 3, 'hotel' => 'Riad Atlas'], 'Vallée Ourika', $day);
$rOld = $mk('transfer', $T($past), 'Trajet passé', $past); $rPend = $mk('transfer', $T($day), 'Non payée', $day, 'pending');

/* ---------- Serveur ---------- */
file_put_contents("$tmp/adm.php", '<?php $r=' . var_export($root, true) . ';$p=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH);
if($p==="/__in"){require "$r/src/lib.php";start_session();$u=q("SELECT id FROM users WHERE username=?",[$_GET["as"]])->fetch();$_SESSION=["uid"=>$u["id"],"full"=>true,"seen"=>time()];echo "ok";exit;}
$f=$r.$p;if($p!=="/"&&is_file($f)&&!str_ends_with($p,".php"))return false;require "$r/index.php";');
$srv[] = proc_open([PHP_BINARY, '-d', 'sendmail_path=/bin/true', '-S', "127.0.0.1:$pa", '-t', $root, "$tmp/adm.php"], [1 => ['file', "$tmp/adm.log", 'w'], 2 => ['file', "$tmp/adm.log", 'w']], $pp, $root);
for ($i = 0; $i < 60; $i++) { if (@fsockopen('127.0.0.1', $pa)) break; usleep(100000); }
final class Nav {
    private $ch; public string $csrf = '';
    function __construct() { $this->ch = curl_init(); curl_setopt_array($this->ch, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_PROXY => '', CURLOPT_HEADER => true, CURLOPT_USERAGENT => 'Mozilla/5.0 Test Navigateur']); }
    /** $body : null = GET · ['_json' => true, …] = JSON · autre tableau = formulaire (le csrf de la session est ajouté). */
    function go(string $url, ?array $body = null, array $hdr = []): array {
        if ($body === null) curl_setopt_array($this->ch, [CURLOPT_URL => $url, CURLOPT_HTTPGET => true, CURLOPT_HTTPHEADER => $hdr]);
        elseif (!empty($body['_json'])) { unset($body['_json']); curl_setopt_array($this->ch, [CURLOPT_URL => $url, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body ?: new stdClass), CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $hdr)]); }
        else curl_setopt_array($this->ch, [CURLOPT_URL => $url, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($body + ['csrf' => $this->csrf]), CURLOPT_HTTPHEADER => $hdr]);
        $raw = (string)curl_exec($this->ch); $hs = (int)curl_getinfo($this->ch, CURLINFO_HEADER_SIZE); $b = substr($raw, $hs);
        return [(int)curl_getinfo($this->ch, CURLINFO_HTTP_CODE), $b, json_decode($b, true), substr($raw, 0, $hs)];
    }
}
function admin(string $as): Nav { global $A; $n = new Nav; $n->go("$A/__in?as=$as"); $h = $n->go("$A/account")[1]; if (preg_match('/name="csrf" value="([^"]+)"/', $h, $m)) $n->csrf = $m[1]; return $n; }
$rk = fn(string $id) => json_encode(loc_base()[$id] ?? null); $air = null; $riad = null;
foreach (loc_base() as $id => $l) { if ($l['type'] === 'air' && $air === null) $air = $l; elseif ($l['type'] !== 'air' && $riad === null) $riad = $l; }
$F = ['from' => json_encode($air), 'to' => json_encode($riad), 'date' => $day, 'time' => '10:30', 'pax' => '4', 'price' => '4 200', 'vehicle' => '', 'lang' => 'es'];
$nq = fn() => (int)q('SELECT COUNT(*) c FROM trip_quotes')->fetch()['c']; $last = fn() => q('SELECT * FROM trip_quotes ORDER BY id DESC LIMIT 1')->fetch();

/* ---------- 1. Qui crée un lien ---------- */
$anon = new Nav; $anon->go("$A/sur-mesure", $F); ok($anon->go("$A/sur-mesure")[0] !== 200 && $nq() === 0, 'sans session : rien');
foreach (['lector', 'nada'] as $w) ok(admin($w)->go("$A/api/lieux?q=x")[0] === 403, "$w : recherche d'adresses fermée");
foreach (['lector', 'soloresa', 'nada', 'recep'] as $w) { $x = admin($w); [$c1, $b1] = $x->go("$A/sur-mesure"); [$c2] = $x->go("$A/sur-mesure", $F); ok($c1 === 403 && !str_contains($b1, 'name="price"') && $c2 === 403 && $nq() === 0, "$w : page et création refusées ($c1/$c2)"); ok(!str_contains($x->go("$A/account")[1], '"/sur-mesure"'), "$w : absent du menu"); }
$EX = "$A/reservations-externes"; $SM = "$A/sur-mesure"; $PL = ['pay' => 'lien', 'do' => 'create'];
foreach (['jefe', 'gestor', 'gest'] as $w) { $x = admin($w); [$c1, $b1] = $x->go($SM); $n0 = $nq(); [$c2] = $x->go($SM, $PL + $F + ['once' => "o$w"]); $x->go($SM, $PL + $F + ['once' => "o$w"]);
    ok($c1 === 200 && str_contains($b1, 'name="price"') && $c2 === 303 && $nq() === $n0 + 1, "$w : crée un lien, le double clic n'en fait pas deux ($c1/$c2)"); ok($x->go("$A/api/lieux?q=marrakech")[0] !== 403, "$w : recherche d'adresses"); }
/* Deux pages distinctes (1-janv.) : « Externes » = service géré hors du site, sans Payzone ; « Liens de paiement » = trajet sur mesure payé en ligne. Direction et gestion voient la même page Externes (la gestion sans montants, sans annuler). */
$nm = fn() => (int)q("SELECT COUNT(*) c FROM bookings WHERE gateway='manual'")->fetch()['c'];
$own = admin('jefe'); $R = ['do' => 'create', 'name' => 'Externe Secret', 'phone' => '+33600000000'] + $F; $own->go("$EX?k=transfer", $R); ok($nm() === 1, 'direction : réservation réglée sur place'); $rx = q("SELECT * FROM bookings WHERE gateway='manual'")->fetch();
[, $b] = $own->go($EX); ok(str_contains($b, 'Externe Secret') && str_contains($b, 'name="name"') && !str_contains($b, 'value="lien"') && !str_contains($b, 'Liens envoyés') && !str_contains($b, '4 200'), 'direction : externes seulement, aucun lien de paiement sur cette page');
[, $b] = $own->go($SM); ok(str_contains($b, 'Liens envoyés') && !str_contains($b, 'Externe Secret') && !str_contains($b, 'name="name"'), 'direction : liens de paiement sur leur page');
$g = admin('gest'); [$c, $b] = $g->go($EX); ok($c === 200 && str_contains($b, 'Externe Secret') && str_contains($b, $rx['ref']) && str_contains($b, 'name="name"') && str_contains($b, 'k=exc') && !str_contains($b, 'value="lien"'), 'gestion : la même page Externes que la direction');
ok(!str_contains($b, '4 200') && !str_contains($b, 'value="cancel"') && !str_contains($b, 'class="dc-x"'), 'gestion : pas de montant ni de bouton Annuler');
$n1 = $nm(); $g->go("$EX?k=transfer", ['do' => 'create', 'name' => 'Par Gestion', 'once' => 'gg'] + $R); ok($nm() === $n1 + 1, 'gestion : crée une réservation externe');
$n0 = $nq(); foreach ([['do' => 'cancel', 'ref' => $rx['ref']], ['do' => 'cancel', 'pay' => 'lien', 'ref' => $rx['ref']]] as $i => $z) { [$c] = $g->go($EX, $z + $R); ok($c === 403 && booking_get($rx['ref'])['status'] === 'paid' && $nq() === $n0, "gestion : annuler refusé #$i ($c)"); }
foreach (['recep', 'lector', 'soloresa', 'nada'] as $w) { $x = admin($w); [, $b] = $x->go($EX); if (preg_match('/name="csrf" value="([^"]+)"/', $b, $m)) $x->csrf = $m[1]; [$c] = $x->go($EX, $PL + $F); ok(!str_contains($b, 'value="lien"') && !str_contains($b, 'Liens envoyés') && !str_contains($b, '/t/') && $c === 403 && $nq() === $n0, "$w : ni liens ni choix « En ligne » ($c)"); }
foreach (['jefe', 'gest'] as $w) ok(str_contains($m = admin($w)->go("$A/account")[1], '"/sur-mesure"') && str_contains($m, '"/reservations-externes"'), "$w : deux entrées au menu, Externes et Liens de paiement");
$n0 = $nq(); $g->go("$A/sur-mesure", $F + ['once' => 'vieux']); ok($nq() === $n0 + 1, 'un ancien formulaire resté ouvert crée encore son lien');
$n0 = $nq(); $g->go("$A/sur-mesure", ['csrf' => 'faux'] + $F); ok($nq() === $n0, 'jeton de formulaire faux : rien');
foreach (['price' => '10', 'pax' => '0', 'date' => $past, 'time' => '99:99', 'from' => '{"id":"inventé"}', 'to' => json_encode($air)] as $k => $v) { $g->go("$A/sur-mesure", [$k => $v] + $F); ok($nq() === $n0, "saisie refusée : $k"); }

/* ---------- 2. Le lien public ---------- */
$o = $last(); $tk = $o['token']; $pub = new Nav; $api = fn(string $t, string $q = '') => $pub->go("$A/api/t/$t$q", null, ['Origin: https://saborvoyage.test']);
ok(preg_match('/^[A-Za-z0-9_-]{22}$/', $tk) === 1 && (int)$o['price_c'] === 420000, 'jeton de 22 caractères, prix enregistré');
[$c, $b, $j, $h] = $api($tk); ok($c === 200 && $j['status'] === 'open' && $j['lang'] === 'es' && $j['expect'] == 4200 && $j['pax'] === 4 && stripos($h, 'noindex') !== false && stripos($h, 'Access-Control-Allow-Origin: https://saborvoyage.test') !== false, 'le client voit son trajet, dans sa langue');
ok(!str_contains($b, 'gest') && !str_contains($b, 'created') && !str_contains($b, '"lat"'), 'ni auteur ni donnée interne'); ok($api($tk, '?l=ar')[2]['dir'] === 'rtl', 'arabe de droite à gauche');
[$c, $b, $j] = $api(str_repeat('A', 22)); ok($c === 404 && $j['status'] === 'off' && !isset($j['price']), 'jeton inventé : rien');

/* ---------- 3. Payer ---------- */
$buy = fn(string $t, array $x = []) => $pub->go("$A/api/booking", $x + ['_json' => true, 'kind' => 'quote', 'quote' => $t, 'pay' => 'dep', 'method' => 'card', 'expect' => 4200, 'expect_due' => 4200, 'customer' => ['name' => 'Lucas Petit', 'email' => 'lucas@example.com', 'phone' => '+33612345678'], 'accepted' => true, 'lang' => 'es', 'el' => 9000, 'website' => '']);
[$c, $b, $j] = $buy($tk, ['total' => 1, 'price' => 1, 'total_c' => 100]); $ref1 = $j['ref'] ?? ''; $bk = booking_get((string)$ref1);
ok($bk && $bk['kind'] === 'transfer' && (int)$bk['total_c'] === 420000 && (int)$bk['due_c'] === 420000 && $bk['pay_mode'] === 'full' && $bk['lang'] === 'es', "réservation au prix du serveur, tout en ligne ($c " . substr($b, 0, 160) . ')');
[$c, , $j] = $buy($tk, ['expect' => 1]); ok($c !== 200 || empty($j['pay_url']) || (int)booking_get($j['ref'])['total_c'] === 420000, 'un prix truqué ne passe jamais');
[$c, , $j] = $buy($tk); $ref2 = $j['ref']; ok($ref2 !== $ref1 && booking_get($ref1)['status'] === 'expired' && booking_get($ref2)['status'] === 'pending', 'un nouvel essai remplace le précédent');
q("UPDATE bookings SET status='paid', paid_c=due_c, paid_at=? WHERE ref=?", [gmdate('Y-m-d H:i:s'), $ref2]);
[$c, , $j] = $api($tk); ok($j['status'] === 'paid' && !isset($j['price']) && !isset($j['from']), 'payé : le lien se ferme'); [$c, , $j] = $buy($tk); ok($c === 410 && empty($j['pay_url']), "payé : impossible de payer deux fois ($c)");
[, $b] = $g->go($SM); ok(str_contains($b, "/reservations/$ref2") && str_contains($b, 'Payé'), 'la liste montre qui a payé'); $g->go($EX, ['do' => 'close', 'id' => $o['id']]); ok($last()['status'] === 'open', 'un lien payé ne se retire pas');
q('UPDATE bookings SET is_test=0, gateway=? WHERE ref=?', ['payzone', $ref2]); ok(count(array_filter(tc_events('tr', $day, $day), fn($e) => $e['ref'] === $ref2)) === 1, 'le trajet payé arrive au calendrier'); ok(str_contains($g->go("$A/reservations/$ref2")[1], 'svc-as'), 'et attend son chauffeur');

/* ---------- 4. Retrait et date passée ---------- */
$g->go("$A/sur-mesure", $F); $o = $last(); admin('recep')->go($EX, ['do' => 'close', 'id' => $o['id']]); ok($last()['status'] === 'open', 'la réception ne retire rien');
$g->go($EX, ['do' => 'close', 'id' => $o['id']]); [$c, , $j] = $api($o['token']); ok($j['status'] === 'off' && !isset($j['price']) && $buy($o['token'])[0] === 410, 'retiré : ni prix ni paiement');
$g->go("$A/sur-mesure", $F); $o = $last(); q('UPDATE trip_quotes SET starts=? WHERE id=?', [$past . ' 10:00', $o['id']]); ok($api($o['token'])[2]['status'] === 'late' && $buy($o['token'])[0] === 410, 'date passée : le lien s\'éteint');

/* ---------- 5. Aujourd'hui ---------- */
$t0 = today_ma(); $rD = $mk('transfer', $T($t0), 'Aéroport → Riad', $t0); $mk('exc', ['date' => $t0, 'time' => '09:00', 'people' => 3, 'hotel' => 'Riad Atlas'], 'Vallée Ourika', $t0);
foreach (['jefe', 'gestor', 'gest'] as $w) { $x = admin($w); foreach (['/', '/aujourdhui', '/aujourdhui?j=demain'] as $p) { [$c, $b] = $x->go($A . $p); ok($c === 200 && str_contains($b, 'class="dy"') && !str_contains($b, 'leakmail'), "$w : $p s'ouvre, sans e-mail"); } [, $b] = $x->go("$A/"); ok(str_contains($b, 'data-o="' . $rD . '-out"') && str_contains($b, 'Choisir le chauffeur'), "$w : le trajet du jour demande un chauffeur"); }
foreach (['lector', 'soloresa', 'nada', 'recep'] as $w) { $x = admin($w); [$c, $b] = $x->go("$A/aujourdhui"); ok($c !== 200 && !str_contains($b, 'Dupont'), "$w : la journée est fermée ($c)"); ok($x->go("$A/accueil")[0] !== 200, "$w : la vue d'ensemble aussi"); ok(!str_contains($x->go("$A/")[1], 'class="dy"'), "$w : son accueil ne change pas"); }
ok($g->go("$A/accueil")[0] === 403 && admin('jefe')->go("$A/accueil")[0] === 200, 'vue d\'ensemble : direction, pas la gestion');
q("INSERT INTO cal_users (username,name,role,pass_hash,active,created_at) VALUES ('karim','Karim','driver','x',1,?)", [$now]);
[$c, , $j] = $g->go("$A/reservations/$rD/chauffeur", ['_json' => true, 'csrf' => $g->csrf, 'ev' => "$rD-out", 'who' => 'Karim']); ok(!empty($j['ok']), "gestion attribue depuis la fiche ($c)");
[, $b] = $g->go("$A/"); ok(preg_match('/data-o="' . $rD . '-out".*?<em class="notranslate">Karim<\/em>/s', $b) === 1, 'le nom du chauffeur apparaît');
app_set_state(app_find("$rD-out"), 'doing', 'Karim'); [, $b] = $g->go("$A/"); ok(preg_match('/c-doing"><h2>.*?' . $rD . '-out.*?c-done"/s', $b) === 1, 'parti : colonne « En cours »');
app_set_state(app_find("$rD-out"), 'done', 'Karim'); [, $b] = $g->go("$A/"); ok(preg_match('/dy-c c-done"><h2>.*?' . $rD . '-out/s', $b) === 1, 'fini : colonne « Terminés »');
/* ---------- 6. « Gérée par un tiers » : direction et gestion, l'argent compté une seule fois, retour en arrière ---------- */
$due = function (string $kind, array $d, string $label) use ($mk, $t0): string { $r = $mk($kind, $d, $label, $t0); q('UPDATE bookings SET paid_c=77100, charge_c=77100, paid_at=? WHERE ref=?', [gmdate('Y-m-d H:i:s'), $r]); return $r; };
$jf = admin('jefe'); $th = fn(Nav $x, string $r, string $do, string $how = '', array $m = []) => $x->go("$A/reservations/$r/tiers", $m + ['j' => '1', 'do' => $do, 'how' => $how]);
$bk = fn(string $r) => q('SELECT * FROM bookings WHERE ref=?', [$r])->fetch(); $isT = fn(string $r) => (bool)third_of($r); $day1 = gmdate('Y-m-d'); $hand = fn() => money_split($day1, $day1)['hand_total'];
$x1 = $due('transfer', $T($t0), 'Tiers 1');
foreach (['lector', 'soloresa', 'nada', 'recep'] as $w) { $x = admin($w); [$c] = $th($x, $x1, 'set', 'cash'); ok($c !== 200 && !$isT($x1) && $bk($x1)['balance_paid_at'] === null, "tiers · $w ne peut pas ($c)"); }
ok((new Nav)->go("$A/reservations/$x1/tiers", ['do' => 'set', 'how' => 'cash'])[0] !== 200 && !$isT($x1), 'tiers · sans session non');
ok($th($jf, $x1, 'set', 'cash', ['csrf' => 'faux'])[0] === 403 && !$isT($x1), 'tiers · sans jeton non'); ok($th($jf, $x1, 'set', 'or')[0] === 409 && $th($jf, $x1, 'set', '')[0] === 409 && !$isT($x1), 'tiers · il faut dire comment');
[, $b] = $jf->go("$A/"); [, $b2] = $g->go("$A/"); ok(str_contains($b, 'data-th="set"') && str_contains($b2, 'data-th="set"'), 'tiers · bouton pour la direction et la gestion');
$g->go("$A/reservations/$x1/chauffeur", ['_json' => true, 'csrf' => $g->csrf, 'ev' => "$x1-out", 'who' => 'Karim']); $h0 = $hand();
[$c, $b] = $th($jf, $x1, 'set', 'cash'); $r = $bk($x1); ok($c === 200 && $isT($x1) && $r['balance_how'] === 'cash' && $hand() === $h0 + 700000, "tiers · espèces : compté une fois ($c $b)");
ok($th($jf, $x1, 'set', 'card')[0] === 409 && $hand() === $h0 + 700000, 'tiers · pas deux fois'); ok((q('SELECT who FROM cal_assign WHERE ev=?', ["$x1-out"])->fetch()['who'] ?? '') === '', 'tiers · le chauffeur est libéré');
$s = app_find("$x1-out"); ok($s['state'] === 'done' && !$s['nodrv'] && !$s['late'] && $s['rest'] === '', 'tiers · ni alerte ni reste dans l\'application');
[, $b] = $g->go("$A/"); ok(preg_match('/dy-c c-done"><h2>.*?' . $x1 . '-out/s', $b) === 1, 'tiers · la gestion le voit terminé');
[$c, , $j] = $g->go("$A/reservations/$x1/chauffeur", ['_json' => true, 'csrf' => $g->csrf, 'ev' => "$x1-out", 'who' => 'Karim']); ok($c === 400, 'tiers · plus de chauffeur à attribuer');
$miss = fn(string $r) => count(array_filter(invoices_missing(200), fn($z) => $z[0]['ref'] === $r && $z[1] === 'balance')); ok($miss($x1) === 0, 'tiers · la facture attend');
foreach (['lector', 'recep', 'nada'] as $w) { $th(admin($w), $x1, 'undo'); ok($isT($x1), "tiers · $w n'annule pas"); }
[$c] = $th($jf, $x1, 'undo'); $r = $bk($x1); ok($c === 200 && !$isT($x1) && $r['balance_paid_at'] === null && $r['balance_how'] === null && $hand() === $h0 && app_find("$x1-out")['who'] === 'Karim' && app_find("$x1-out")['state'] === 'todo', 'tiers · annuler remet tout, chauffeur compris');
$th($jf, $x1, 'set', 'third'); $r = $bk($x1); ok($r['balance_how'] === 'third' && $hand() === $h0 && app_find("$x1-out")['rest'] === '', 'tiers · le tiers garde l\'argent : rien dans nos comptes');
q('UPDATE svc_third SET at_ts=? WHERE ref=?', ['2026-01-01 00:00:00', $x1]); ok($miss($x1) === 0, 'tiers · et jamais de facture'); q('UPDATE svc_third SET at_ts=? WHERE ref=?', [$r['balance_paid_at'], $x1]); $th($jf, $x1, 'undo'); ok($bk($x1)['balance_paid_at'] === null, 'tiers · et cela s\'annule');
$th($jf, $x1, 'set', 'cash'); [$c] = admin('lector')->go("$A/reservations/$x1/chauffeur", ['_json' => true, 'csrf' => 'x', 'ev' => "$x1-out", 'who' => 'Karim', 'back' => 1]); ok($c === 403 && $isT($x1), 'tiers · lecture seule ne reprend pas');
[$c, , $j] = $jf->go("$A/calendriers/assign", ['_json' => true, 'csrf' => $jf->csrf, 'ev' => "$x1-out", 'who' => 'Karim']); ok($c === 409 && !empty($j['back']) && $isT($x1), 'tiers · calendrier : demande d\'abord');
[$c] = $jf->go("$A/reservations/$x1/chauffeur", ['_json' => true, 'csrf' => $jf->csrf, 'ev' => "$x1-out", 'who' => 'Personne', 'back' => 1]); ok($c === 400 && $isT($x1), 'tiers · un nom inconnu ne défait rien');
[$c] = $jf->go("$A/reservations/$x1/chauffeur", ['_json' => true, 'csrf' => $jf->csrf, 'ev' => "$x1-out", 'who' => 'Karim', 'back' => 1]); ok($c === 200 && !$isT($x1) && app_find("$x1-out")['who'] === 'Karim' && app_find("$x1-out")['state'] === 'todo' && $bk($x1)['balance_paid_at'] === null, 'tiers · choisir un chauffeur la reprend');
$gm = admin('gestor'); $th($gm, $x1, 'set', 'none'); ok($isT($x1) && $bk($x1)['balance_paid_at'] === null && app_find("$x1-out")['rest'] !== '', 'tiers · pas encore encaissée : le reste demeure'); $th($gm, $x1, 'undo');
$th($jf, $x1, 'set', 'card'); $w0 = gmdate('Y-m-d H:i:s', time() - 3600); q('UPDATE svc_third SET at_ts=? WHERE ref=?', [$w0, $x1]); q('UPDATE bookings SET balance_paid_at=? WHERE ref=?', [$w0, $x1]); ok($miss($x1) === 1, 'tiers · après le délai, la facture part');
invoices_sweep(200); [$c, $b] = $th($jf, $x1, 'undo'); ok($c === 200 && !$isT($x1) && $bk($x1)['balance_how'] === 'card' && str_contains($b, 'facture'), 'tiers · facture émise : l\'encaissement reste, et c\'est dit');
$x2 = $due('exc', ['date' => $t0, 'time' => '09:00', 'people' => 3, 'hotel' => 'Riad Atlas'], 'Tiers 2'); app_set_state(app_find($x2), 'doing', 'Karim'); ok($th($jf, $x2, 'set', 'third')[0] === 409 && $th($jf, $x2, 'set', 'none')[0] === 409 && !$isT($x2), 'tiers · chauffeur déjà parti : pas de tiers');
foreach (['recep', 'lector', 'nada'] as $w) ok($th(admin($w), $x2, 'set', 'cash')[0] === 403 && $bk($x2)['balance_paid_at'] === null, "tiers · $w ne peut pas noter un encaissement");
$h2 = $hand(); ok($th(admin('gest'), $x2, 'set', 'cash')[0] === 409 && $bk($x2)['balance_paid_at'] === null && $hand() === $h2, 'tiers · la gestion ne note pas l\'encaissement d\'un service commencé');
[$c, $b] = $th($gm, $x2, 'set', 'cash'); ok($c === 200 && !$isT($x2) && $bk($x2)['balance_how'] === 'cash' && $hand() === $h2 + 700000 && app_find("$x2")['state'] === 'doing', "tiers · service commencé : l'encaissement se note, le chauffeur reste ($c)");
ok($th($jf, $x2, 'set', 'cash')[0] === 409 && $hand() === $h2 + 700000, 'tiers · service commencé : encaissé une seule fois');
$x6 = $due('exc', ['date' => $t0, 'time' => '09:00', 'people' => 3, 'hotel' => 'Riad Atlas'], 'Tiers 6'); app_set_state(app_find($x6), 'done', 'Karim'); $h3 = $hand();
ok($th($jf, $x6, 'set', 'third')[0] === 409 && !$isT($x6), 'tiers · service terminé : pas de tiers'); ok($th($jf, $x6, 'set', 'card')[0] === 200 && !$isT($x6) && $bk($x6)['balance_how'] === 'card' && $hand() === $h3 + 700000 && app_find($x6)['state'] === 'done', 'tiers · service terminé : encaissement noté, service intact');
ok(!str_contains($jf->go("$A/reservations/$x6")[1], 'class="rs-t3"'), 'tiers · service terminé : plus de question « tiers » dans la fiche');
$x3 = $mk('rent', ['time' => '10:00', 'rtime' => '10:00', 'cat' => 'eco'], 'Économique', $t0); ok($th($jf, $x3, 'set')[0] === 200 && $isT($x3) && $bk($x3)['balance_paid_at'] === null, 'tiers · déjà payée : une touche, aucun encaissement'); ok(str_contains($jf->go("$A/reservations/$x3")[1], 'value="release"') && str_contains($g->go("$A/reservations/$x3")[1], 'value="undo"') && !str_contains(admin('lector')->go("$A/reservations/$x3")[1], 'value="undo"'), 'tiers · retour possible depuis la réservation, pas en lecture seule');
$x5 = $due('transfer', $T($t0), 'Tiers 5'); $h1 = $hand(); $g->go("$A/reservations/$x5", ['do' => 'balance', 'how' => 'cash']); ok($bk($x5)['balance_paid_at'] === null, 'gestion · l\'encaissement ordinaire reste fermé'); ok($th($g, $x5, 'autre')[0] !== 200, 'gestion · aucune autre action'); ok($th($g, $x5, 'set', 'transfer')[0] === 200 && $bk($x5)['balance_how'] === 'transfer' && $hand() === $h1 + 700000, 'tiers · la gestion le marque'); ok($th($g, $x5, 'undo')[0] === 200 && !$isT($x5) && $hand() === $h1, 'tiers · et revient en arrière');
$x4 = $due('transfer', $T($t0), 'Tiers 4'); q("INSERT INTO partner_offers (ref,token,partner,price_c,status,created_at) VALUES (?,?,?,?,'open',?)", [$x4, str_repeat('b', 43), 'Atlas', 10000, $now]); ok($th($jf, $x4, 'set', 'cash')[0] === 200 && $isT($x4) && q("SELECT status FROM partner_offers WHERE ref=?", [$x4])->fetch()['status'] === 'open', 'tiers · proposition ouverte à un partenaire : la réservation se marque et le lien reste (un seul cadre les réunit)');
echo $fail ? "$fail / $n en échec\n" : "OK · $n vérifications\n"; exit($fail ? 1 : 0);
