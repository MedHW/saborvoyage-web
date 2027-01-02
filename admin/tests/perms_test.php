<?php
declare(strict_types=1);
/* Permisos de extremo a extremo por HTTP: administración, calendario web y app, entrando con CADA rol.
   Comprueba la matriz de páginas, que ningún importe ni correo llega a quien no toca, y los cruces entre cuentas (administración ↔ app).
   Uso: php admin/tests/perms_test.php   (SQLite temporal; con SV_DSN/SV_USER/SV_PASS/SV_RESET=1, MariaDB como en CI) */
$root = dirname(__DIR__); $cal = dirname($root) . '/calendar'; $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe (serveur réel ?).\n"); exit(2); }
$tmp = sys_get_temp_dir() . '/sv_perms_' . getmypid(); mkdir($tmp);
$pa = (int)(getenv('SV_PORT') ?: 8791); $pc = $pa + 1; $A = "http://127.0.0.1:$pa"; $C = "http://127.0.0.1:$pc";
file_put_contents($conf, '<?php return ' . var_export(['dsn' => getenv('SV_DSN') ?: "sqlite:$tmp/t.db", 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null,
    'secret' => 'test-secret', 'essai_env' => true, 'admin_url' => $A, 'calendar_url' => $C, 'public_url' => 'https://saborvoyage.test/', 'payments' => ['gateway' => 'none'], 'notify_email' => 't@example.com', 'mail_from' => 'n@example.com', 'files_dir' => "$tmp/files", 'gs_fixture' => "$root/tests/gs_fixture"], true) . ';');
$srv = [];
register_shutdown_function(function () use ($conf, &$srv, $tmp) { @unlink($conf); foreach ($srv as $s) proc_terminate($s); foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir((string)$f) : @unlink((string)$f); @rmdir($tmp); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis'] as $f) require_once "$root/src/$f.php";
foreach (['notify', 'support', 'passkey', 'teamcal', 'app', 'vehicle', 'tgdrv', 'cv', 'trajets'] as $f) require_once "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $fail = 0; $n = 0;
function ok(bool $c, string $w): void { global $fail, $n; $n++; if (!$c) { $fail++; echo " FAIL $w\n"; } elseif (getenv('SV_V')) echo "  ok  $w\n"; }

$wipe = function () { if (!getenv('SV_RESET') || !is_mysql()) return; db()->exec('SET FOREIGN_KEY_CHECKS=0'); foreach (db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) db()->exec("DROP TABLE `$t`"); };
$wipe();
create_schema(); ensure_booking_schema(); ensure_bureau_schema(); promo_ensure(); mad_mark(); ensure_tc_schema(); ensure_app_schema();
$seed = json_decode(file_get_contents("$root/src/seed.json"), true);
foreach (['acc', 'exc', 'fleet', 'loc', 'tarif'] as $k) foreach ($seed[$k] ?? [] as $i => $d) { $id = $d['id']; unset($d['id']); $d['o'] = $i; doc_put($k, $id, $d, 'install'); }
db()->exec('DELETE FROM bookings'); db()->exec('DELETE FROM users'); db()->exec('DELETE FROM cal_users');
doc_put('exc', 'att-px', ['n' => 'Attraction PX', 'p' => 321, 't' => 'att', 'o' => 99], 'install'); doc_put('px', 'x-att-px--u', ['days' => ['2099-01-01' => 77777], 'seasons' => []], 'install');   // calendrier de prix d'une attraction

/* ---------- Personas ---------- */
const PW = 'clave-de-prueba-1'; $now = gmdate('Y-m-d H:i:s');
$adm = function (string $u, string $role, ?string $scope = null) use ($now) { q('INSERT INTO users (username,name,role,pass_hash,created_at,scope) VALUES (?,?,?,?,?,?)', [$u, ucfirst($u), $role, pw_hash(PW), $now, $scope]); };
$cu = function (string $u, string $role, string $cals = '', string $level = 'view', string $scope = '') use ($now) { q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at) VALUES (?,?,?,?,?,?,?,?,?)', [$u, ucfirst($u), pw_hash(PW), $cals, $level, 0, $role, $scope, $now]); };
$adm('jefe', 'owner'); $adm('gestor', 'manager'); $adm('lector', 'viewer'); $adm('soloresa', 'viewer', 'resa'); $adm('nada', 'viewer', '-'); $adm('recep', 'reception'); $adm('gest', 'gestion');
$cu('mohamed', 'boss', 'tr,ex,ac', 'edit'); $cu('recep.app', 'boss', 'tr,ex,ac', 'edit'); $cu('coordi', 'coord', 'tr', 'edit');
$cu('chofer', 'driver'); $cu('otro', 'driver'); $cu('vehdrv', 'driver'); $cu('lidercoch', 'driver'); veh_schema(); db()->exec("UPDATE cal_users SET fleet=1 WHERE username='lidercoch'");
/* ---------- Reservas con marcas fáciles de buscar ---------- */
$day = app_now()->format('Y-m-d');
$mk = function (string $kind, array $d, string $item) use ($day, $now) {
    $ref = new_ref($kind); $end = gmdate('Y-m-d', strtotime($day) + 86400);
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, $kind, 'paid', 'dep', 'MAD', 777100, 222200, 'MAD', 222200, 'Marca Dupont', 'secreto@leakmail.test', '+212698765432', 'fr', $item, 'u1', 'Servicio', $day, $kind === 'acc' ? $end : $day, json_encode($d), 'payzone', '', '127.0.0.1', $now, $now]);
    return $ref;
};
$P = ['date' => $day, 'time' => '23:50', 'people' => 2, 'from' => ['name' => 'Aéroport', 'lat' => 31.6, 'lng' => -8.03, 'city' => 'Marrakech'], 'to' => ['name' => 'Hôtel', 'lat' => 31.63, 'lng' => -8.0, 'city' => 'Marrakech']];
$rT = $mk('transfer', $P, 'x'); $rT2 = $mk('transfer', $P, 'x'); $rE = $mk('exc', ['date' => $day, 'time' => '09:00', 'people' => 3, 'hotel' => 'Riad'], 'agafay'); $rA = $mk('acc', ['guests' => 2], 'x');
q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', ["$rT-out", 'Chofer', 'x', $now]); q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', ["$rT2-out", 'Otro', 'x', $now]);

/* ---------- Servidores ---------- */
/* la doble verificación tiene su propia prueba: aquí se abre la sesión completa con un atajo que solo existe en este directorio temporal */
file_put_contents("$tmp/adm.php", '<?php $r=' . var_export($root, true) . ';$p=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH);
if($p==="/__in"){require "$r/src/lib.php";start_session();$u=q("SELECT id FROM users WHERE username=?",[$_GET["as"]])->fetch();$_SESSION=["uid"=>$u["id"],"full"=>true,"seen"=>time()];echo "ok";exit;}
$f=$r.$p;if($p!=="/"&&is_file($f)&&!str_ends_with($p,".php"))return false;require "$r/index.php";');
file_put_contents("$tmp/cal.php", '<?php $r=' . var_export($cal, true) . ';$p=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH);$f=$r.$p;if($p!=="/"&&is_file($f)&&!str_ends_with($p,".php"))return false;require "$r/index.php";');
foreach ([[$pa, $root, 'adm.php'], [$pc, $cal, 'cal.php']] as [$p, $dir, $f]) {
    $srv[] = proc_open([PHP_BINARY, '-d', 'sendmail_path=/bin/true', '-S', "127.0.0.1:$p", '-t', $dir, "$tmp/$f"], [1 => ['file', "$tmp/$f.log", 'w'], 2 => ['file', "$tmp/$f.log", 'w']], $pp, $dir);
    for ($i = 0; $i < 60; $i++) { if (@fsockopen('127.0.0.1', $p)) break; usleep(100000); }
}
final class Nav {   // un navegador: conserva sus cookies
    private $ch;
    function __construct() { $this->ch = curl_init(); curl_setopt_array($this->ch, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_PROXY => '']); }
    function go(string $url, $body = null): array {
        $j = is_array($body) && ($body['_json'] ?? false); unset($body['_json']); $xh = is_array($body) ? (array)($body['_hdr'] ?? []) : []; if (is_array($body)) unset($body['_hdr']);
        curl_setopt_array($this->ch, [CURLOPT_URL => $url, CURLOPT_HTTPHEADER => array_merge($j ? ['Content-Type: application/json', 'X-SV-App: 1'] : [], $xh)]);
        if ($body === null) curl_setopt($this->ch, CURLOPT_HTTPGET, true); else curl_setopt_array($this->ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $j ? json_encode($body ?: new stdClass) : http_build_query($body)]);
        $b = (string)curl_exec($this->ch); return [(int)curl_getinfo($this->ch, CURLINFO_HTTP_CODE), $b, json_decode($b, true)];
    }
    function put(string $url, array $body, string $csrf): array {
        curl_setopt_array($this->ch, [CURLOPT_URL => $url, CURLOPT_CUSTOMREQUEST => 'PUT', CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF: ' . $csrf]]);
        $b = (string)curl_exec($this->ch); curl_setopt($this->ch, CURLOPT_CUSTOMREQUEST, null); return [(int)curl_getinfo($this->ch, CURLINFO_HTTP_CODE), $b, json_decode($b, true)];
    }
    function del(string $url, string $csrf): int { curl_setopt_array($this->ch, [CURLOPT_URL => $url, CURLOPT_CUSTOMREQUEST => 'DELETE', CURLOPT_HTTPHEADER => ['X-CSRF: ' . $csrf]]); curl_exec($this->ch); curl_setopt($this->ch, CURLOPT_CUSTOMREQUEST, null); return (int)curl_getinfo($this->ch, CURLINFO_HTTP_CODE); }
    function post(string $url, array $body, string $csrf): array {   // POST JSON con la cabecera X-CSRF, como el panel
        curl_setopt_array($this->ch, [CURLOPT_URL => $url, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF: ' . $csrf]]);
        $b = (string)curl_exec($this->ch); return [(int)curl_getinfo($this->ch, CURLINFO_HTTP_CODE), $b, json_decode($b, true)];
    }
    function csrf(string $url): string { return preg_match('/name="csrf" value="([^"]+)"/', $this->go($url)[1], $m) ? $m[1] : ''; }
}
function admin(string $as): Nav { global $A; $n = new Nav; $n->go("$A/__in?as=$as"); return $n; }
function app(string $u, ?Nav $n = null, string $pw = PW): Nav { global $C, $code; $n ??= new Nav; $code = $n->go("$C/app/api/login", ['_json' => true, 'username' => $u, 'password' => $pw, 'keep' => true])[0]; return $n; }
function web(string $u, ?Nav $n = null, string $pw = PW): Nav { global $C, $code; $n ??= new Nav; $code = $n->go("$C/login", ['csrf' => $n->csrf("$C/login"), 'username' => $u, 'password' => $pw])[0]; return $n; }
function leaks(string $b): string { $b = preg_replace('/\?v=\d+/', '', $b) ?? $b;   /* la fecha de un archivo no es un importe */
    $z = preg_replace('/\s|&nbsp;|\x{202f}|\x{00a0}|\\\\u202f|\\\\u00a0/u', '', $b) ?? $b; return (str_contains($b, 'leakmail') ? 'correo ' : '') . (preg_match('/7771(?!\d)|777100|2222(?!\d)|222200|5549|554900/', $z) ? 'importe ' : ''); }

/* ---------- 1. Administración: quién abre qué ---------- */
$rV = $mk('rent', ['cat' => 'eco', 'gear' => 'a', 'models' => 'Dacia Sandero', 'pick' => ['name' => 'Aéroport'], 'date' => $day, 'time' => '09:00', 'rdate' => $day, 'rtime' => '18:00', 'days' => 1, 'franchise_eur' => 500, 'min_age' => 23, 'lic_years' => 2], 'eco'); q("UPDATE bookings SET customer_name='Rosa Locatis', email='rosa@leakmail.test' WHERE ref=?", [$rV]);   // contrat de location : mêmes droits que la réservation
$pages = ["/reservations/$rV/contrat.pdf", '/encaissements', '/encaissements/payzone', '/encaissements/hors-payzone', '/notifications', '/notifications/new.json', '/trash/versions', '/vehicules', '/reservations', "/reservations/$rT", '/reservations.csv', '/clients', '/stats', '/ads', '/ads/data', '/bureaucratie', '/promos', '/ambassadeurs', '/moyens-paiement', '/telegram', '/calendriers', "/calendriers/cal.json?from=$day&to=$day", '/synchronisation', '/trash', '/log', '/log/resume', '/users', '/taches', '/a-venir', '/contenu', '/chauffeur', '/location', '/reservations-externes', '/users/roles', '/suivi', '/essais', '/guesser', '/guesser/data', '/avis-clients'];
$open = [   // lo que cada uno SÍ puede abrir; todo lo demás debe negarse
    'jefe' => $pages,
    'recep' => ['/contenu', '/reservations-externes'],
    'soloresa' => ["/reservations/$rV/contrat.pdf", '/reservations', "/reservations/$rT", '/clients', '/reservations-externes'],   // sin exportación
    'gest' => ['/contenu', '/reservations', "/reservations/$rT", '/encaissements', '/encaissements/payzone', '/encaissements/hors-payzone', '/bureaucratie', '/vehicules', '/calendriers', "/calendriers/cal.json?from=$day&to=$day", '/guesser', '/guesser/data', '/appartements', '/reservations-externes'],   // externas: solo enlaces de pago (quote_test)
    'nada' => [],
];
ok((new Nav)->go("$A/api/booking/$rV/contrat.pdf?k=malo")[0] === 404 && !str_starts_with((new Nav)->go("$A/reservations/$rV/contrat.pdf")[1], '%PDF'), 'contrat : ni clé fausse ni visiteur');
foreach (['chofer', 'recep.app'] as $w) { $b = web($w); ok(!str_starts_with($b->go("$C/reservations/$rV/contrat.pdf")[1], '%PDF') && !str_starts_with($b->go("$A/reservations/$rV/contrat.pdf")[1], '%PDF'), "contrat · $w : refusé"); }
foreach ($open as $as => $yes) { $b = admin($as);
    foreach ($pages as $p) { [$c, $t] = $b->go($A . $p); ok(in_array($p, $yes, true) ? $c === 200 : $c !== 200, "admin · $as · $p → $c"); if (!in_array($p, $yes, true)) ok(leaks($t) === '' && !str_contains($t, 'Dupont'), "admin · $as · $p sin datos en la negativa"); } }
/* Menú: cada enlace que ve un rol se abre (200) y lo que no puede abrir no aparece; dinero recibido solo dirección, notificaciones de pago solo propietario */
$menu = fn(Nav $b, string $p) => preg_match('~<header class="n3">.*?</dialog>~s', $b->go($A . $p)[1], $m) && preg_match_all('~href="(/[^"]*)"~', $m[0], $h) ? array_values(array_unique($h[1])) : [];
/* Gestion (30-dic, Khadija y Yassine): lo suyo abre; lo demás, cerrado en el servidor, también por POST/PUT */
$gg = admin('gest'); $gl = $menu($gg, '/'); ok(count($gl) > 0, 'gestion · tiene menú');
foreach ($gl as $l) if ($l !== '/logout') ok(($c = $gg->go($A . $l)[0]) === 200, "gestion · menú · $l se abre ($c)");
foreach (['/stats', '/users', '/promos', '/ads', '/clients', '/recherche', '/trash', '/log', '/log/resume', '/notifications', '/suivi', '/gains', '/reservations.csv', '/bureaucratie/factures.csv', '/bureaucratie/fiscal', '/bureaucratie/emails', '/chauffeur', '/location', '/ambassadeurs', '/telegram', '/moyens-paiement', '/synchronisation', '/essais', '/api/doc/site/main', '/api/doc/tarif/air', '/api/doc/tarif/chauf', '/api/doc/fleet/x'] as $p) { ok(!in_array($p, $gl, true) && $gg->go($A . $p)[0] !== 200, "gestion · $p cerrado y fuera del menú"); }
ok(str_contains($gg->go("$A/")[1], 'Réservations') && $gg->go("$A/")[0] === 200, 'gestion · inicio sencillo');
[, $pgR] = $gg->go("$A/reservations/$rT"); ok(!str_contains($pgR, 'value="balance"') && !str_contains($pgR, 'value="refund"') && !str_contains($pgR, 'value="cancel"') && !str_contains($pgR, 'value="done"') && str_contains($pgR, 'value="note"'), 'gestion · la reserva no muestra botones cerrados, sí la nota');
ok(!str_contains($gg->go("$A/vehicules")[1], 'value="add"') && !str_contains($gg->go("$A/calendriers")[1], 'cdr-add"') && !str_contains($gg->go("$A/calendriers")[1], 'href="/synchronisation"') && !str_contains($gg->go("$A/")[1], 'data-n3find'), 'gestion · vehículos, calendario y menú sin controles cerrados');
ok($gg->go("$A/bureaucratie/")[0] === 200 && !str_contains($gg->go("$A/bureaucratie/factures")[1], '/bureaucratie/fiscal'), 'gestion · facturas con la barra «/bureaucratie/» y sin pestañas cerradas');
$tkg = $gg->csrf("$A/reservations/$rT"); $st0 = q('SELECT status, paid_c, note FROM bookings WHERE ref=?', [$rT])->fetch();
foreach ([['do' => 'balance', 'how' => 'cash'], ['do' => 'cancel'], ['do' => 'refund'], ['do' => 'done'], ['do' => 'remind'], ['do' => 'mark_test'], ['do' => 'invoice']] as $pb) ok($gg->go("$A/reservations/$rT", $pb + ['csrf' => $tkg])[0] === 403, 'gestion · POST cerrado: ' . $pb['do']);
$st1 = q('SELECT status, paid_c FROM bookings WHERE ref=?', [$rT])->fetch(); ok($st1['status'] === $st0['status'] && (int)$st1['paid_c'] === (int)$st0['paid_c'], 'gestion · la reserva no cambió de estado ni de cobro');
ok($gg->go("$A/reservations/$rT", ['do' => 'note', 'note' => 'nota gestion', 'csrf' => $tkg])[0] === 303 && q('SELECT note FROM bookings WHERE ref=?', [$rT])->fetch()['note'] === 'nota gestion', 'gestion · puede dejar una nota interna');
foreach (['/users/new', '/api/doc/exc/agafay', '/promos', '/bureaucratie/facture/FA-2026-001', '/encaissements', '/stats', '/appartements/reglages', '/appartements/planifier', '/vehicules'] as $pp) ok($gg->go($A . $pp, ['do' => 'x', 'csrf' => $tkg])[0] === 403, "gestion · POST $pp cerrado");
/* Contenu para Coordination (1-ene, Mohamed): añade y modifica logements, excursiones y atracciones con sus precios; no borra; tarifas de transfers, textos, ajustes, flash y promos siguen cerrados */
[$c, $t] = $gg->go("$A/contenu"); ok($c === 200 && str_contains($t, '"role":"gestion"') && str_contains($t, 'agafay') && str_contains($t, 'majorelle'), "gestion · Contenu se abre con logements y excursiones ($c)");
preg_match('/window\.SVBOOT=(\{.*?\});<\/script>/s', $t, $bm); $bt = json_decode($bm[1] ?? '', true); $sv = $bt['SV'] ?? [];
ok(is_array($bt) && !array_filter([$sv['site'] ?? [], $sv['txt'] ?? [], $sv['rev'] ?? [], $sv['flash'] ?? []]) && ($bt['cron'] ?? 'x') === '' && ($bt['avis']['t'] ?? 'x') === '', 'gestion · Contenu no recibe ajustes, textos, avis, flash ni enlaces con ficha secreta');
$gx0 = doc_get('exc', 'agafay'); $gx = $gx0; $gx['zz_prix'] = 1234; ok($gg->put("$A/api/doc/exc/agafay", $gx, $tkg)[0] === 200 && (int)(doc_get('exc', 'agafay')['zz_prix'] ?? 0) === 1234, 'gestion · modifica una excursión (precio incluido)');
$gg->put("$A/api/doc/exc/agafay", $gx0, $tkg);
ok($gg->put("$A/api/doc/exc/nueva-coordi", ['n' => 'Nueva de Coordination', 'p' => 300, 'type' => 'exc'], $tkg)[0] === 200 && (doc_get('exc', 'nueva-coordi')['n'] ?? '') === 'Nueva de Coordination', 'gestion · añade una excursión');
ok($gg->put("$A/api/doc/acc/casa-coordi", ['n' => 'Casa de Coordination', 'units' => [['id' => 'u1', 'n' => 'Apt 1', 'p' => 700]]], $tkg)[0] === 200 && doc_get('acc', 'casa-coordi') !== null, 'gestion · añade un apartamento');
ok($gg->go("$A/api/doc/px/casa-coordi--u1")[0] !== 403 && $gg->put("$A/api/doc/px/casa-coordi--u1", ['days' => [], 'seasons' => []], $tkg)[0] === 200, 'gestion · calendario de precios abierto');
$dc = $gg->del("$A/api/doc/exc/nueva-coordi", $tkg);
ok($dc === 403 && doc_get('exc', 'nueva-coordi') !== null, "gestion · no borra contenido ($dc)");
/* Página Equipo del sitio (1-ene, Badr): solo dirección escribe; una persona oculta no sale nunca en el catálogo público; campos desconocidos fuera */
$cj = admin('jefe'); $ctk = $cj->csrf("$A/account"); $crew = fn(string $fn, array $x = []) => $x + ['fn' => $fn, 'ln' => 'Prueba', 'age' => 34, 'l' => ['ar', 'fr', 'xx'], 'lv' => 'diamant', 'ph' => 'a:' . str_repeat('ab', 10)];
ok($cj->put("$A/api/doc/crew/visible", $crew('Visible', ['tel' => '0600000000', 'ph' => '"><script>']), $ctk)[0] === 200 && doc_get('crew', 'visible') == ['o' => 0, 'fn' => 'Visible', 'ln' => 'Prueba', 'age' => 34, 'l' => ['fr', 'ar'], 'lv' => 'diamant', 'ph' => ''], 'equipo · dirección guarda y el servidor deja solo campos conocidos');
ok($cj->put("$A/api/doc/crew/oculta", $crew('Ocultisima', ['off' => true]), $ctk)[0] === 200 && !empty(doc_get('crew', 'oculta')['off']), 'equipo · ficha oculta');
ok($cj->put("$A/api/doc/crew/vacia", ['age' => 30], $ctk)[0] === 400 && doc_get('crew', 'vacia') === null, 'equipo · sin nombre no se guarda');
$cat = json_encode(catalogue(), JSON_UNESCAPED_UNICODE); ok(str_contains($cat, 'Visible') && !str_contains($cat, 'Ocultisima') && array_column(json_decode($cat, true)['crew'], 'id') === ['visible'], 'equipo · el catálogo público solo lleva a las personas visibles');
foreach (['gest', 'recep', 'lector', 'soloresa', 'nada'] as $as) { $nv = admin($as); $tk0 = $nv->csrf("$A/account") ?: $nv->csrf("$A/contenu");
    ok($nv->put("$A/api/doc/crew/visible", $crew('Cambiada'), $tk0)[0] === 403 && $nv->put("$A/api/doc/crew/nueva", $crew('Nueva'), $tk0)[0] === 403 && $nv->del("$A/api/doc/crew/visible", $tk0) === 403 && doc_get('crew', 'visible')['fn'] === 'Visible' && doc_get('crew', 'nueva') === null, "equipo · $as no crea, cambia ni borra");
    if ($as !== 'lector') ok(!str_contains($nv->go("$A/contenu")[1], 'Ocultisima'), "equipo · $as no recibe las fichas"); }
foreach (['chofer', 'coordi'] as $as) { $nv = web($as); ok($nv->put("$A/api/doc/crew/visible", $crew('Cambiada'), 'x')[0] !== 200 && doc_get('crew', 'visible')['fn'] === 'Visible', "equipo · $as (app) no escribe"); }
ok($cj->del("$A/api/doc/crew/oculta", $ctk) === 200 && doc_get('crew', 'oculta') === null && doc_title('crew', $crew('Ana'), 'x') === 'Ana Prueba', 'equipo · dirección borra (a la papelera)');
doc_del('crew', 'visible');
foreach (['chauf', 'rent', 'prix'] as $rf) if (is_file("$root/src/$rf.php")) require_once "$root/src/$rf.php";
/* Modifications para Coordination (1-ene, Mohamed): ve las peticiones de los clientes y las confirma o rechaza; modificar o anular en lugar del cliente sigue siendo del propietario */
foreach (['dgm', 'dgm_views'] as $rf) require_once "$root/src/$rf.php"; dgm_schema();
$bM = booking_get($rT); $curM = dgm_values($bM); $fM = isset($curM['time']) ? 'time' : array_key_first($curM); $oldM = (string)$curM[$fM]; $newM = $fM === 'time' ? ($oldM === '10:15' ? '10:45' : '10:15') : $oldM . ' bis';
$mkM = fn() => dgm_insert($rT, 'change', 'request', 'pending', [['f' => $fM, 'old' => $oldM, 'new' => $newM]], 'Prueba', 'client');
$m1 = $mkM(); $midOf = fn(array $m) => (int)q('SELECT id FROM mods WHERE ref=? AND n=?', [$rT, (int)$m['n']])->fetch()['id']; $id1 = $midOf($m1); $stM = fn(int $id) => (string)q('SELECT status FROM mods WHERE id=?', [$id])->fetch()['status'];
[$c, $tm] = $gg->go("$A/modifications"); ok($c === 200 && str_contains($tm, 'Modifications') && str_contains($gg->go("$A/prix")[1], 'href="/modifications"'), "modifications · Coordination abre la sección y la tiene en su menú ($c)");
[$c, $tm] = $gg->go("$A/modifications/$rT"); ok($c === 200 && str_contains($tm, 'name="do" value="approve"') || ($c === 200 && str_contains($tm, 'approve')), "modifications · Coordination ve la petición con sus botones ($c)");
ok(!str_contains($tm, 'value="manual"') && !str_contains($tm, 'value="mcancel"'), 'modifications · sin el formulario de modificar o anular en lugar del cliente');
$tkm = $gg->csrf("$A/modifications/$rT");
foreach (['manual', 'mcancel'] as $dm) ok($gg->go("$A/modifications/$rT", ['do' => $dm, 'csrf' => $tkm, 'rf' => 'full', 'f' => [$fM => $newM], 'reason' => 'x'])[0] === 403 && booking_get($rT)['status'] === $bM['status'] && dgm_values(booking_get($rT))[$fM] === $oldM, "modifications · Coordination no puede «{$dm}» (propietario)");
foreach (['recep', 'nada'] as $as) { $nv = admin($as); ok($nv->go("$A/modifications")[0] !== 200 && $nv->go("$A/modifications/$rT", ['do' => 'reject', 'id' => $id1, 'csrf' => $nv->csrf("$A/account") ?: 'x'])[0] !== 303 && $stM($id1) === 'pending', "modifications · $as sigue fuera"); }
$nv = admin('lector'); ok($nv->go("$A/modifications/$rT", ['do' => 'approve', 'id' => $id1, 'csrf' => $nv->csrf("$A/modifications/$rT")])[0] === 403 && $stM($id1) === 'pending', 'modifications · lectura sigue sin decidir');
ok($gg->go("$A/modifications/$rT", ['do' => 'reject', 'id' => $id1, 'note' => 'No es posible', 'csrf' => $tkm])[0] === 302 && $stM($id1) === 'rejected' && dgm_values(booking_get($rT))[$fM] === $oldM, 'modifications · Coordination rechaza una petición y la reserva no cambia');
$m2 = $mkM(); $id2 = $midOf($m2); $tot0 = (int)booking_get($rT)['total_c']; $paid0 = (int)booking_get($rT)['paid_c'];
[$c] = $gg->go("$A/modifications/$rT", ['do' => 'approve', 'id' => $id2, 'csrf' => $gg->csrf("$A/modifications/$rT")]); $bA = booking_get($rT);
ok($c !== 403 && (($stM($id2) === 'applied' && dgm_values($bA)[$fM] === $newM) || $stM($id2) === 'pending') && (int)$bA['paid_c'] === $paid0 && $bA['status'] === $bM['status'], "modifications · Coordination puede confirmar; no se cobra ni se reembolsa nada ($c, " . $stM($id2) . ')');
ok($stM($id2) === 'applied', 'modifications · la petición confirmada queda aplicada');
q('DELETE FROM mods WHERE ref=?', [$rT]); $d0 = $bM['d']; q('UPDATE bookings SET details=?, starts_on=?, ends_on=?, total_c=? WHERE ref=?', [json_encode($d0, JSON_UNESCAPED_UNICODE), $bM['starts_on'], $bM['ends_on'], $tot0, $rT]);
/* Interruptores «Prix modifiables» por rol (1-ene, Mohamed): los enciende y apaga solo un propietario en Équipe › Qui voit quoi; de momento Coordination = excursiones, atracciones y apartamentos */
/* Journal: el resumen de contenido es texto plano, sin IP ni reservas, y lo ve solo el propietario */
$jw = admin('jefe'); audit('modification', ['id' => 1, 'username' => 'badrtest'], 'exc', 'att-px', "p : 321 → 400"); audit('paiement_ok', ['id' => 1, 'username' => 'x'], 'booking', 'SV-ZZZZZZZ', 'secreto-reserva');
[$jc, $jt] = $jw->go("$A/log/resume?days=1"); ok($jc === 200 && str_contains((string)$jt, 'badrtest') && str_contains((string)$jt, '321 → 400'), "journal · el propietario ve quién cambió qué ($jc)"); ok(!str_contains((string)$jt, 'SV-ZZZZZZZ') && !str_contains((string)$jt, '127.0.0.1'), 'journal · sin reservas ni IP');
$ow = admin('jefe'); $sw = function (string $svc, bool $on, ?Nav $as = null) use ($ow, $A) { $n = $as ?? $ow; return $n->go("$A/users/roles", ['do' => 'pxr', 'role' => 'gestion', 'svc' => $svc, 'on' => $on ? '1' : '0', 'csrf' => $n->csrf("$A/account")])[0]; };
ok(pxr_list('gestion') === ['exc', 'att', 'acc'], 'interruptores · de partida: excursiones, atracciones y apartamentos');
[$c, $rp] = $ow->go("$A/users/roles"); ok($c === 200 && substr_count($rp, 'class="pxr-sw') >= 12 && str_contains($rp, 'id="r-gestion"') && preg_match('/name="svc" value="trf".{0,200}aria-checked="false"/s', $rp) === 1 && preg_match('/name="svc" value="exc".{0,200}aria-checked="true"/s', $rp) === 1, "interruptores · el propietario los ve en la ficha del rol ($c)");
ok(str_contains($ow->go("$A/users")[1], 'href="/users/roles#r-gestion"'), 'interruptores · en Équipe, el nombre del rol lleva a su ficha');
foreach (['gest', 'recep', 'gestor', 'lector'] as $as) { $c = $sw('trf', true, admin($as)); ok($c !== 303 && pxr_list('gestion') === ['exc', 'att', 'acc'], "interruptores · $as no puede cambiarlos ($c)"); }
ok($ow->go("$A/users/roles", ['do' => 'pxr', 'role' => 'admin', 'svc' => 'trf', 'on' => '0', 'csrf' => $ow->csrf("$A/account")])[0] === 403 && $ow->go("$A/users/roles", ['do' => 'pxr', 'role' => 'gestion', 'svc' => 'todo', 'on' => '1', 'csrf' => $ow->csrf("$A/account")])[0] === 403, 'interruptores · ni otro rol ni un servicio inventado');
/* apagados (de partida): transfers, chófer privado y alquiler cerrados del todo */
[, $t] = $gg->go("$A/contenu"); ok(!str_contains($t, '"fleet":[{') && !str_contains($t, '"tarif":[{') && str_contains($t, '"pxr":["exc","att","acc"]'), 'interruptores · apagado: Contenu no trae vehículos ni tarifas de transfers');
$taX = doc_get('tarif', 'air'); ok($gg->put("$A/api/doc/tarif/air", ['zz' => 5] + $taX, $tkg)[0] === 403 && !isset(doc_get('tarif', 'air')['zz']) && $gg->put("$A/api/doc/loc/lugar-x", ['n' => 'x', 't' => 'hotel'], $tkg)[0] === 403 && doc_get('loc', 'lugar-x') === null, 'interruptores · apagado: no toca tarifas ni lugares de transfer');
ok($gg->go("$A/chauffeur")[0] === 403 && $gg->go("$A/location")[0] === 403 && $gg->go("$A/chauffeur", ['csrf' => $tkg, 'on' => '1', 'slogan' => 'No debería'])[0] === 403 && (doc_get('tarif', 'chauf')['slogan'] ?? '') !== 'No debería', 'interruptores · apagado: chófer privado y alquiler cerrados (leer y guardar)');
ok(!str_contains($gg->go("$A/prix")[1], 'href="/chauffeur"') && !str_contains($gg->go("$A/prix")[1], 'href="/location"'), 'interruptores · apagado: no salen en su menú');
$rk = null; foreach (gp_items() as $gi) if (str_starts_with($gi['key'], 'rc:')) { $rk = $gi; break; }
if ($rk) { nt_meta_set('gst_pct', '200'); $gg->go("$A/prix", ['do' => 'price', 'key' => $rk['key'], 'price' => $rk['p'] + 10, 'csrf' => $gg->csrf("$A/prix")]); $rn = null; foreach (gp_items() as $gi) if ($gi['key'] === $rk['key']) $rn = $gi; ok($rn['p'] === $rk['p'], 'interruptores · apagado: el precio de alquiler no se cambia desde Prix'); q("DELETE FROM meta WHERE k IN ('gst_pct','gst_ref')"); }
/* apartamentos apagado: conserva la ficha, no el precio; ni apartamento ni residencia nuevos */
ok($sw('acc', false) === 303 && pxr_list('gestion') === ['exc', 'att'], 'interruptores · el propietario apaga apartamentos');
$am0 = doc_get('acc', 'majorelle'); $am = $am0; $p0 = $am['units'][0]['p']; $am['units'][0]['p'] = $p0 + 500; $am['about'] = 'Texto nuevo de Coordination';
ok($gg->put("$A/api/doc/acc/majorelle", $am, $tkg)[0] === 200 && doc_get('acc', 'majorelle')['units'][0]['p'] == $p0 && doc_get('acc', 'majorelle')['about'] === 'Texto nuevo de Coordination', 'interruptores · apartamentos apagado: guarda el texto y el precio vuelve al de antes');
$am2 = $am0; $am2['units'][] = ['id' => 'uzz', 'n' => 'Nuevo', 'p' => 1]; ok($gg->put("$A/api/doc/acc/majorelle", $am2, $tkg)[0] === 403 && count(doc_get('acc', 'majorelle')['units']) === count($am0['units']), 'interruptores · apartamentos apagado: no añade un apartamento con precio');
ok($gg->put("$A/api/doc/acc/casa-zz", ['name' => 'Casa', 'units' => [['id' => 'u1', 'n' => 'A', 'p' => 1]]], $tkg)[0] === 403 && doc_get('acc', 'casa-zz') === null, 'interruptores · apartamentos apagado: no crea residencia');
ok($gg->put("$A/api/doc/px/majorelle--u1", ['days' => ['2099-01-01' => 1], 'seasons' => []], $tkg)[0] === 403, 'interruptores · apartamentos apagado: calendario de precios cerrado');
nt_meta_set('gst_pct', '200'); $ak = 'acc:majorelle:' . $am0['units'][0]['id']; $gg->go("$A/prix", ['do' => 'price', 'key' => $ak, 'price' => $p0 + 10, 'csrf' => $gg->csrf("$A/prix")]); ok(doc_get('acc', 'majorelle')['units'][0]['p'] == $p0, 'interruptores · apartamentos apagado: tampoco desde Prix'); q("DELETE FROM meta WHERE k IN ('gst_pct','gst_ref')");
doc_put('acc', 'majorelle', $am0, 't'); ok($sw('acc', true) === 303 && in_array('acc', pxr_list('gestion'), true), 'interruptores · el propietario vuelve a encender apartamentos');
$am = $am0; $am['units'][0]['p'] = $p0 + 500; ok($gg->put("$A/api/doc/acc/majorelle", $am, $tkg)[0] === 200 && doc_get('acc', 'majorelle')['units'][0]['p'] == $p0 + 500, 'interruptores · apartamentos encendido: cambia el precio'); doc_put('acc', 'majorelle', $am0, 't');
/* excursiones apagado y atracciones encendido: cada una por su interruptor */
$sw('exc', false); $ex0 = doc_get('exc', 'agafay'); $ex = $ex0; $ex['p'] = 1; $ex['g'] = 1; $ex['promo'] = ['on' => true, 'pct' => 90]; $ex['s'] = 'Frase nueva'; $ex['t'] = 'att';
ok($gg->put("$A/api/doc/exc/agafay", $ex, $tkg)[0] === 200 && ($nx = doc_get('exc', 'agafay')) && ($nx['p'] ?? null) == ($ex0['p'] ?? null) && ($nx['g'] ?? null) == ($ex0['g'] ?? null) && ($nx['promo'] ?? null) == ($ex0['promo'] ?? null) && ($nx['t'] ?? null) == ($ex0['t'] ?? null) && $nx['s'] === 'Frase nueva', 'interruptores · excursiones apagado: precio, grupo, promoción y tipo vuelven a los de antes; el texto se guarda');
ok($gg->put("$A/api/doc/exc/exc-zz", ['n' => 'Nueva', 'p' => 1], $tkg)[0] === 403 && doc_get('exc', 'exc-zz') === null && $gg->put("$A/api/doc/px/x-agafay--u", ['days' => ['2099-01-01' => 1], 'seasons' => []], $tkg)[0] === 403, 'interruptores · excursiones apagado: ni excursión nueva ni calendario de precios');
$at0 = doc_get('exc', 'att-px'); ok($gg->put("$A/api/doc/exc/att-px", ['p' => 333] + $at0, $tkg)[0] === 200 && (int)doc_get('exc', 'att-px')['p'] === 333 && $gg->put("$A/api/doc/px/x-att-px--u", doc_get('px', 'x-att-px--u'), $tkg)[0] === 200, 'interruptores · atracciones encendido: su precio y su calendario sí');
doc_put('exc', 'agafay', $ex0, 't'); doc_put('exc', 'att-px', $at0, 't'); $sw('exc', true);
ok(pxr_list('gestion') === ['exc', 'att', 'acc'] && q("SELECT 1 FROM audit WHERE action='role_prix'")->fetch() !== false, 'interruptores · cada cambio queda en el registro');
/* encendidos por el propietario: transfers, chófer privado y alquiler */
$sw('trf', true); $sw('chauf', true); $sw('rent', true); [, $t] = $gg->go("$A/contenu");
/* transfers, chófer privado y alquiler (1-ene, «cualquier tipo de servicio»): añade y modifica, no borra; la curva de precios sigue siendo de dirección */
ok(str_contains($t, '"fleet":[{') && str_contains($t, '"tarif":[{'), 'gestion · Contenu trae vehículos y tarifas de transfers');
ok($gg->put("$A/api/doc/loc/lugar-coordi", ['n' => 'Lugar de Coordination', 't' => 'hotel', 'ref' => 'x', 'o' => 99], $tkg)[0] === 200 && doc_get('loc', 'lugar-coordi') !== null && $gg->del("$A/api/doc/loc/lugar-coordi", $tkg) === 403 && doc_get('loc', 'lugar-coordi') !== null, 'gestion · añade un lugar de transfer y no lo borra');
$ta0 = doc_get('tarif', 'air'); ok($ta0 !== null && $gg->put("$A/api/doc/tarif/air", ['zz' => 7] + $ta0, $tkg)[0] === 200 && (int)(doc_get('tarif', 'air')['zz'] ?? 0) === 7, 'gestion · modifica las tarifas de transfer'); doc_put('tarif', 'air', $ta0, 't');
$fl0 = doc_all()['fleet'][0] ?? null; ok($fl0 && $gg->put("$A/api/doc/fleet/" . $fl0['id'], ['zz' => 7] + $fl0, $tkg)[0] === 200, 'gestion · modifica un vehículo de transfer'); if ($fl0) { $fid = $fl0['id']; unset($fl0['id']); doc_put('fleet', $fid, $fl0, 't'); }
foreach (['/chauffeur', '/location'] as $sp) { [$c, $tp] = $gg->go($A . $sp); ok($c === 200 && str_contains($tp, 'name="csrf"'), "gestion · $sp se abre con su formulario ($c)"); }
[$c] = $gg->go("$A/chauffeur", ['csrf' => $gg->csrf("$A/chauffeur"), 'on' => '1', 'slogan' => 'Eslogan de Coordination']); ok($c === 200 && (doc_get('tarif', 'chauf')['slogan'] ?? '') === 'Eslogan de Coordination', "gestion · guarda chófer privado ($c)");
q("DELETE FROM docs WHERE id='lugar-coordi'");
$cvT = doc_get('tarif', 'conf') ?? []; ok($gg->put("$A/api/doc/tarif/conf", $cvT + ['curve' => ['min' => 5, 'on' => false]], $tkg)[0] !== 200 || (doc_get('tarif', 'conf')['curve'] ?? null) == ($cvT['curve'] ?? null), 'interruptores · transfers encendido: la curva de precios sigue siendo de dirección');
$sw('trf', false); $sw('chauf', false); $sw('rent', false); ok(pxr_list('gestion') === ['exc', 'att', 'acc'] && $gg->go("$A/chauffeur")[0] === 403 && $gg->go("$A/api/doc/tarif/air")[0] === 403, 'interruptores · al apagarlos se cierran al instante');
foreach (['lector', 'soloresa', 'nada', 'recep'] as $as) { $nv = admin($as); ok($nv->put("$A/api/doc/tarif/air", ['zz' => 9] + $ta0, $nv->csrf("$A/account") ?: 'x')[0] === 403 && !isset(doc_get('tarif', 'air')['zz']), "transfers · $as sigue sin tocar tarifas"); $cc = $nv->go("$A/chauffeur", ['csrf' => $nv->csrf("$A/account") ?: 'x', 'on' => '1', 'slogan' => 'Intruso'])[0]; ok((doc_get('tarif', 'chauf')['slogan'] ?? '') !== 'Intruso', "chófer privado · $as no guarda ($cc)"); }
foreach (['site/main', 'txt/x', 'rev/x', 'sg/main', 'flash/x'] as $kd) ok($gg->put("$A/api/doc/$kd", ['n' => 'x'], $tkg)[0] === 403 && $gg->go("$A/api/doc/$kd")[0] === 403, "gestion · documento $kd cerrado (leer y escribir)");
foreach (['/api/promos', '/api/users', '/api/trash', '/api/avis/import'] as $ap) ok($gg->post($A . $ap, ['x' => 1], $tkg)[0] === 403, "gestion · API $ap cerrada");
foreach (['lector', 'soloresa', 'nada'] as $as) { $nv = admin($as); ok($nv->put("$A/api/doc/exc/agafay", ['n' => 'x'], $nv->csrf("$A/account") ?: 'x')[0] === 403, "contenido · $as sigue sin poder escribir"); }
$rq = admin('recep'); ok($rq->put("$A/api/doc/exc/agafay", ['n' => 'x'], $rq->csrf("$A/contenu"))[0] === 403 && (doc_get('exc', 'agafay')['n'] ?? '') !== 'x', 'contenido · recepción sigue sin tocar excursiones');
q("DELETE FROM docs WHERE id IN ('nueva-coordi','casa-coordi','casa-coordi--u1')");
/* interruptor «Désactiver tous les codes promo»: solo quien ya gestiona promos; el servidor lo decide */
nt_meta_set('promo_off', '0');
foreach (['gestion' => $gg, 'lector' => admin('lector')] as $w => $nv) { $nv->go("$A/promos", ['do' => 'pause', 'off' => '1', 'csrf' => $nv->csrf("$A/account") ?: 'x']); ok(nt_meta_get('promo_off') === '0', "promos · $w no puede apagar todos los códigos"); }
$rp = admin('recep'); $rp->go("$A/promos", ['do' => 'pause', 'off' => '1', 'csrf' => $rp->csrf("$A/account") ?: 'x']); ok(nt_meta_get('promo_off') === '0', 'promos · recepción no puede apagar todos los códigos');
$jp = admin('jefe'); $jp->go("$A/promos", ['do' => 'pause', 'off' => '1', 'csrf' => 'malo']); ok(nt_meta_get('promo_off') === '0', 'promos · sin token CSRF no se apaga');
$jp->go("$A/promos", ['do' => 'pause', 'off' => '1', 'csrf' => $jp->csrf("$A/promos")]); ok(nt_meta_get('promo_off') === '1', 'promos · dirección puede apagar');
ok(str_contains($jp->go("$A/promos")[1], 'Réactiver les codes promo'), 'promos · la pantalla muestra «Réactiver»');
$jp->go("$A/promos", ['do' => 'pause', 'off' => '0', 'csrf' => $jp->csrf("$A/promos")]); ok(nt_meta_get('promo_off') === '0', 'promos · y volver a encender');
[$cg1, $tg1] = $gg->go("$A/guesser/data"); ok($cg1 === 200 && str_contains($tg1, 'days'), 'gestion · Guesser abre');
ok(admin('gestor')->go("$A/guesser/data")[0] === 403, 'gestion · el gestor normal sigue sin Guesser');
/* Prix et pauses: fourchette fijada por el propietario, comprobada en el servidor */
$pu = fn() => (int)doc_get('acc', 'majorelle')['units'][0]['p']; $p0 = $pu(); $gtk = $gg->csrf("$A/prix");
ok($gg->go("$A/prix")[0] === 200 && $gtk !== '', 'precios · gestion abre /prix');
$gg->go("$A/prix", ['do' => 'price', 'key' => 'acc:majorelle:u1', 'price' => $p0 + 10, 'csrf' => $gtk]); ok($pu() === $p0, 'precios · sin porcentaje fijado no cambia nada');
$jt = admin('jefe')->csrf("$A/prix"); $jb = admin('jefe'); $jt = $jb->csrf("$A/prix");
foreach (['gest' => $gg, 'gestor' => admin('gestor')] as $w => $nv) $nv->go("$A/prix", ['do' => 'pct', 'pct' => 500, 'csrf' => $nv->csrf("$A/prix") ?: 'x']);
$jb->go("$A/prix", ['do' => 'pct', 'pct' => 200, 'csrf' => $jt]);
$gg->go("$A/prix", ['do' => 'price', 'key' => 'acc:majorelle:u1', 'price' => $p0 * 3, 'csrf' => $gtk]); ok($pu() === $p0, 'precios · fuera de la fourchette (x3) rechazado');
$gg->go("$A/prix", ['do' => 'price', 'key' => 'acc:majorelle:u1', 'price' => intdiv($p0, 3), 'csrf' => $gtk]); ok($pu() === $p0, 'precios · por debajo de la fourchette rechazado');
$gg->go("$A/prix", ['do' => 'price', 'key' => 'acc:majorelle:u1', 'price' => $p0 + 100, 'csrf' => 'malo']); ok($pu() === $p0, 'precios · sin token no cambia');
$gg->go("$A/prix", ['do' => 'price', 'key' => 'acc:majorelle:u1', 'price' => $p0 + 100, 'csrf' => $gtk]); ok($pu() === $p0 + 100, 'precios · dentro de la fourchette (200 %) cambia');
$gg->go("$A/prix", ['do' => 'price', 'key' => 'acc:majorelle:u1', 'price' => $p0 * 2 + 1, 'csrf' => $gtk]); ok($pu() === $p0 + 100, 'precios · la referencia es el precio original, no el último');
$gg->go("$A/prix", ['do' => 'price', 'key' => 'site:main', 'price' => 5, 'csrf' => $gtk]); $gg->go("$A/prix", ['do' => 'pct', 'pct' => 500, 'csrf' => $gtk]);
$pp = (int)(q("SELECT v FROM meta WHERE k='gst_pct'")->fetch()['v'] ?? 0); ok($pp === 200, 'precios · solo el propietario cambia el porcentaje');
ok(q("SELECT 1 FROM audit WHERE action='prix_gestion'")->fetch() !== false, 'precios · queda en el registro de actividad');
$exs = doc_get('exc', 'agafay'); $sold0 = !empty($exs['soldout']);
$gg->go("$A/prix", ['do' => $sold0 ? 'resume' : 'pause', 'key' => 'ps:exc:agafay', 'csrf' => $gtk]); ok(!empty(doc_get('exc', 'agafay')['soldout']) === !$sold0, 'pausas · gestion pone o quita la pausa de una excursión');
$gg->go("$A/prix", ['do' => 'pause', 'key' => 'acc:majorelle:u1', 'csrf' => $gtk]); ok(empty(doc_get('acc', 'majorelle')['units'][0]['off']), 'pausas · una clave de precio no sirve para pausar');
$gg->go("$A/prix", ['do' => 'pause', 'key' => 'ps:acc:majorelle:u1', 'csrf' => $gtk]); ok(svc_paused('ps:acc:majorelle:u1') && empty(doc_get('acc', 'majorelle')['units'][0]['off']), 'pausas · gestion pausa un apartamento (guardado fuera del documento)');
$pe = $jb->go("$A/api/doc/acc/majorelle"); $ed = doc_get('acc', 'majorelle'); $jb->put("$A/api/doc/acc/majorelle", $ed, $jb->csrf("$A/prix")); ok(svc_paused('ps:acc:majorelle:u1'), 'pausas · el editor completo guarda el logement y la pausa sigue');
$qa = ['kind' => 'acc', 'item' => 'majorelle', 'unit' => 'u1', 'a' => gmdate('Y-m-d', strtotime('+200 days')), 'b' => gmdate('Y-m-d', strtotime('+202 days'))];
try { price_booking($qa); $blk = false; } catch (BookingError $e) { $blk = ($e->getMessage() !== '' && str_contains($e->getMessage(), 'temporairement')); } ok($blk, 'pausas · una reserva de un apartamento en pausa se rechaza en el servidor');
$gg->go("$A/prix", ['do' => 'resume', 'key' => 'ps:acc:majorelle:u1', 'csrf' => $gtk]); ok(!svc_paused('ps:acc:majorelle:u1'), 'pausas · y lo remite en venta');
$gg->go("$A/prix", ['do' => 'pause', 'key' => 'ps:tf:air', 'csrf' => $gtk]); ok(svc_paused('ps:tf:air'), 'pausas · transferts aéroport en pausa');
$gg->go("$A/prix", ['do' => 'resume', 'key' => 'ps:tf:air', 'csrf' => $gtk]); ok(!svc_paused('ps:tf:air'), 'pausas · transferts reanudados');
$gg->go("$A/prix", ['do' => 'pause', 'key' => 'ps:tf:../x', 'csrf' => $gtk]); $gg->go("$A/prix", ['do' => 'pause', 'key' => 'ps:chauf', 'csrf' => $gtk]); ok(doc_get('tarif', 'chauf')['on'] === false, 'pausas · chófer privado en pausa'); $gg->go("$A/prix", ['do' => 'resume', 'key' => 'ps:chauf', 'csrf' => $gtk]);
$pb0 = (int)doc_get('tarif', 'air')['bands'][0]['p']['berline'];
$gg->go("$A/prix", ['do' => 'price', 'key' => 'tb:air:0:berline', 'price' => $pb0 * 3, 'csrf' => $gtk]); ok((int)doc_get('tarif', 'air')['bands'][0]['p']['berline'] === $pb0, 'precios · transfer: ni siquiera fuera de la fourchette se mueve');
$gg->go("$A/prix", ['do' => 'price', 'key' => 'tb:air:0:berline', 'price' => $pb0 + 20, 'csrf' => $gtk]); ok((int)doc_get('tarif', 'air')['bands'][0]['p']['berline'] === $pb0, 'precios · los precios de transfers están cerrados para Gestion (decisión 30-dic)');
$gg->go("$A/prix", ['do' => 'price', 'key' => 'tb:air:99:berline', 'price' => 10, 'csrf' => $gtk]); $gg->go("$A/prix", ['do' => 'price', 'key' => 'tb:air:0:inventado', 'price' => 10, 'csrf' => $gtk]); ok(!isset(doc_get('tarif', 'air')['bands'][99]) && !isset(doc_get('tarif', 'air')['bands'][0]['p']['inventado']), 'precios · una clave inventada no crea nada');
app('gest'); ok($code === 401 || $code === 403, "gestion · no entra en la app con su cuenta web ($code)"); ok((new Nav)->go("$C/app/api/day")[0] === 401, 'gestion · app sin sesión 401');
/* courbe de prix de los transfers (Admin > Transferts > Courbe de prix): solo quien gestiona precios la cambia, y el servidor comprueba y normaliza los valores */
$cvBase = doc_get('tarif', 'conf') ?? []; unset($cvBase['curve']);
$cvPut = function (string $as, array $cv) use ($A, $cvBase) { $nv = admin($as); return $nv->put("$A/api/doc/tarif/conf", $cvBase + ['curve' => $cv], $nv->csrf("$A/account") ?: 'x')[0]; };
doc_put('tarif', 'conf', $cvBase, 't');
ok($cvPut('jefe', ['b' => 'abc', 'e' => 9, 'min' => 150, 'on' => true]) === 200 && (doc_get('tarif', 'conf')['curve']['b'] ?? 0) == 65 && (doc_get('tarif', 'conf')['curve']['e'] ?? 0) == 0.85 && (doc_get('tarif', 'conf')['curve']['min'] ?? 0) == 150, 'curva · el propietario la guarda y el servidor corrige valores absurdos');
ok($cvPut('gestor', ['min' => 160]) === 200 && (doc_get('tarif', 'conf')['curve']['min'] ?? 0) == 160, 'curva · dirección (manager) también');
$cvNow = doc_get('tarif', 'conf')['curve'];
foreach (['lector', 'soloresa', 'nada', 'recep', 'gest'] as $w) { $c = $cvPut($w, ['min' => 10, 'on' => false]); ok($c !== 200 && doc_get('tarif', 'conf')['curve'] == $cvNow, "curva · $w no puede cambiarla ($c)"); }
$nv = admin('jefe'); $nv->put("$A/api/doc/tarif/conf", $cvBase + ['short_price' => 55], $nv->csrf("$A/account") ?: 'x');
ok(doc_get('tarif', 'conf')['curve'] == $cvNow && (int)doc_get('tarif', 'conf')['short_price'] === 55, 'curva · un editor que reescribe el documento sin la clave no la borra');
doc_put('tarif', 'conf', $cvBase, 't');
$chp = doc_get('tarif', 'chauf'); $gg->go("$A/prix", ['do' => 'price', 'key' => 'ch:Marrakech:d2', 'price' => 400, 'csrf' => $gtk]); ok(doc_get('tarif', 'chauf') == $chp, 'precios · el chófer privado no se toca');
[$ct, $tt] = $gg->go("$A/aujourdhui"); ok($ct === 200 && str_contains($tt, 'À faire') && str_contains($tt, 'En cours') && str_contains($tt, 'Terminés') && !str_contains(leaks($tt), 'correo') && !preg_match('/7771(?!\d)|777100/', $tt), 'hoy · gestion ve pendientes, en curso y acabados; solo lo que queda por pagar, sin totales ni correos');
foreach (['gestor', 'jefe'] as $as) ok(admin($as)->go("$A/aujourdhui")[0] === 200, "hoy · $as la abre");
foreach (['recep', 'lector', 'nada'] as $as) ok(admin($as)->go("$A/aujourdhui")[0] !== 200, "hoy · $as no tiene esta página");
/* «Voir comme Gestion»: solo propietarios, solo lectura, con las barreras de Gestion */
$vb = admin('jefe'); $vt = $vb->csrf("$A/account");
foreach (['gestor' => admin('gestor'), 'gest' => $gg, 'recep' => admin('recep'), 'lector' => admin('lector')] as $w => $nv) { $nv->go("$A/voir-comme", ['csrf' => $nv->csrf("$A/account") ?: 'x']); ok(!str_contains($nv->go("$A/")[1], 'Vue Gestion'), "vista · $w no puede activarla"); }
$vb->go("$A/voir-comme", ['csrf' => 'malo']); ok(!str_contains($vb->go("$A/")[1], 'Vue Gestion'), 'vista · sin token no se activa');
[$cv] = $vb->go("$A/voir-comme", ['csrf' => $vt]); [, $hv] = $vb->go("$A/"); ok($cv === 303 && str_contains($hv, 'Vue Gestion') && str_contains($hv, 'lecture seule') && str_contains($hv, '/voir-comme/fin'), 'vista · el propietario la activa y se ve la banda para salir');
foreach (['/stats', '/users', '/promos', '/ads', '/clients', '/trash', '/notifications', '/reservations.csv', '/gains'] as $pv) ok($vb->go($A . $pv)[0] !== 200, "vista · $pv cerrado como para Gestion");
/* Trajets personnalisés : misma lista en dirección y Coordination; Coordination solo cambia precios y solo con el interruptor encendido */
$tp = function () { $c = doc_get('tarif', 'conf') ?? []; $c['special'] = [['from' => ['t' => 'city', 'v' => 'Agadir'], 'to' => ['t' => 'city', 'v' => 'Essaouira'], 'price' => 800, 'both' => true, 'on' => true]]; doc_put('tarif', 'conf', $c, 'test'); nt_meta_set('pxr_gestion', json_encode(['exc', 'att', 'acc'])); };
$tp(); $sg = trp_sig(trp_rules()[0]); $ow = admin('jefe'); $tq = fn($w) => $w->csrf("$A/account");
[$c1, $h1] = $ow->go("$A/trajets-perso"); [$c2, $h2] = $gg->go("$A/trajets-perso");
ok($c1 === 200 && $c2 === 200 && str_contains($h1, 'Essaouira') && str_contains($h2, 'Essaouira') && str_contains($h2, '800'), 'trayectos · dirección y Coordination ven la misma lista');
ok(!str_contains($h2, 'name="price"') && !str_contains($h2, 'value="del"') && str_contains($h1, 'value="del"'), 'trayectos · con el interruptor apagado Coordination solo lee');
foreach (['recep', 'lector', 'nada'] as $as) ok(admin($as)->go("$A/trajets-perso")[0] !== 200, "trayectos · $as no entra");
$gt = $tq($gg); ok($gg->go("$A/trajets-perso", ['csrf' => $gt, 'do' => 'price', 'sig' => $sg, 'price' => 900])[0] === 403 && trp_rules()[0]['price'] === 800, 'trayectos · Coordination no cambia el precio con el interruptor apagado (servidor)');
nt_meta_set('pxr_gestion', json_encode(['exc', 'att', 'acc', 'trf']));
ok(str_contains($gg->go("$A/trajets-perso")[1], 'name="price"') && !str_contains($gg->go("$A/trajets-perso")[1], 'value="del"'), 'trayectos · interruptor encendido: Coordination ve campos de precio, no borrar');
$gg->go("$A/trajets-perso", ['csrf' => $gt, 'do' => 'price', 'sig' => $sg, 'price' => 900]); ok(trp_rules()[0]['price'] === 900, 'trayectos · con el interruptor encendido cambia el precio');
foreach ([['do' => 'del', 'sig' => $sg], ['do' => 'on', 'sig' => $sg], ['do' => 'add', 'fk' => 'city', 'fv' => 'Fès', 'tk' => 'city', 'tv' => 'Rabat', 'price' => 400]] as $bd) $gg->go("$A/trajets-perso", ['csrf' => $gt] + $bd);
ok(count(trp_rules()) === 1 && trp_rules()[0]['on'] , 'trayectos · Coordination no borra, no desactiva ni añade');
$vb2 = admin('jefe'); $vb2->go("$A/voir-comme", ['csrf' => $vb2->csrf("$A/account")]); $gt2 = $vb2->csrf("$A/account");
$vb2->go("$A/trajets-perso", ['csrf' => $gt2, 'do' => 'price', 'sig' => $sg, 'price' => 1200]); ok(trp_rules()[0]['price'] === 900, 'trayectos · en «Voir comme Gestion» no se escribe nada');
$tp();
foreach (['/reservations', "/reservations/$rT", '/aujourdhui', '/prix', '/encaissements', '/appartements'] as $pv) ok($vb->go($A . $pv)[0] === 200, "vista · $pv abre como Gestion");
$tkv = $vb->csrf("$A/prix"); $pvv = $pu();
foreach ([['/prix', ['do' => 'price', 'key' => 'acc:majorelle:u1', 'price' => $pvv + 10]], ['/prix', ['do' => 'pct', 'pct' => 400]], ["/reservations/$rT", ['do' => 'note', 'note' => 'desde vista']], ["/reservations/$rT", ['do' => 'cancel']], ['/appartements/fiche?k=majorelle--u1', ['do' => 'issue', 'note' => 'desde vista']], ['/users/new', ['do' => 'x']]] as [$pp, $bd]) ok($vb->go($A . $pp, $bd + ['csrf' => $tkv])[0] === 403, "vista · POST $pp rechazado (solo lectura)");
ok($pu() === $pvv && q('SELECT note FROM bookings WHERE ref=?', [$rT])->fetch()['note'] !== 'desde vista' && !q("SELECT 1 FROM cl_issue WHERE note='desde vista'")->fetch(), 'vista · no se escribió nada');
ok($vb->put("$A/api/doc/exc/agafay", ['n' => 'x'], $tkv)[0] === 403, 'vista · PUT rechazado');
$vb->go("$A/voir-comme/fin", ['csrf' => $tkv]); [, $h2v] = $vb->go("$A/"); ok(!str_contains($h2v, 'Vue Gestion') && $vb->go("$A/stats")[0] === 200, 'vista · salir devuelve todos los permisos del propietario');
$vb->go("$A/voir-comme", ['csrf' => $vb->csrf("$A/account")]); (new Nav)->go("$A/voir-comme", ['csrf' => 'x']); ok(q("SELECT 1 FROM audit WHERE action='vue_gestion'")->fetch() !== false, 'vista · queda en el registro de actividad'); $vb->go("$A/voir-comme/fin", ['csrf' => $vb->csrf("$A/account")]);
/* Apartamento: limpio / por limpiar / problema en un gesto */
$fk = "$A/appartements/fiche?k=majorelle--u1"; $ftk = $gg->csrf($fk); ok($ftk !== '', 'apartamento · gestion abre la ficha');
$gg->go($fk, ['do' => 'issue', 'note' => 'Grifo roto', 'csrf' => $ftk]); ok((int)q("SELECT COUNT(*) c FROM cl_issue WHERE apt='majorelle--u1' AND note='Grifo roto' AND solved_at='' AND block=0")->fetch()['c'] === 1, 'apartamento · gestion señala un problema (no bloquea)');
$gg->go($fk, ['do' => 'mark_clean', 'csrf' => $ftk]); ok((int)q("SELECT COUNT(*) c FROM cl_task WHERE apt='majorelle--u1' AND state='todo'")->fetch()['c'] >= 1, 'apartamento · «por limpiar» crea el ménage de hoy');
$gg->go($fk, ['do' => 'mark_ready', 'csrf' => $ftk]); ok((int)q("SELECT COUNT(*) c FROM cl_task WHERE apt='majorelle--u1' AND state IN ('todo','doing')")->fetch()['c'] === 0 && (int)q("SELECT COUNT(*) c FROM cl_task WHERE apt='majorelle--u1' AND state='done'")->fetch()['c'] >= 1, 'apartamento · «propre et prêt» cierra los pendientes');
$gg->go($fk, ['do' => 'mark_ready', 'csrf' => 'malo']); $gg->go("$A/appartements/fiche?k=inventado", ['do' => 'mark_ready', 'csrf' => $ftk]); ok(!q("SELECT 1 FROM cl_task WHERE apt='inventado'")->fetch(), 'apartamento · apartamento inventado no crea nada');
foreach (['recep', 'lector', 'nada'] as $as) { $x = admin($as); $x->go($fk, ['do' => 'issue', 'note' => "intruso $as", 'csrf' => 'x']); ok(!q("SELECT 1 FROM cl_issue WHERE note=?", ["intruso $as"])->fetch(), "apartamento · $as no señala problemas"); }
foreach (['jefe' => '/', 'gestor' => '/', 'lector' => '/', 'soloresa' => '/', 'nada' => '/account', 'recep' => '/contenu'] as $as => $from) {
    $b = admin($as); $links = $menu($b, $from); ok(count($links) > 0, "menú · $as tiene menú");
    foreach ($links as $l) if ($l !== '/logout' && !($as === 'nada' && $l === '/')) ok(($c = $b->go($A . $l)[0]) === 200 || ($l === '/trajets' && $c === 302), "menú · $as · $l se abre ($c)");
    $dir = in_array($as, ['jefe', 'gestor'], true); $own = $as === 'jefe';
    foreach (['/encaissements', '/encaissements/payzone', '/encaissements/hors-payzone'] as $p) { [$c, $t] = $b->go($A . $p); ok(in_array($p, $links, true) === $dir && ($c === 200) === $dir && ($dir || (!str_contains($t, 'Dupont') && leaks($t) === '')), "cobros · $as · $p " . ($dir ? 'sí' : 'NO') . " ($c)"); }
    foreach (['/notifications', '/notifications/new.json'] as $p) { [$c, $t] = $b->go($A . $p); ok(($c === 200) === $own && ($own || (!str_contains($t, 'Dupont') && !str_contains($t, 'unseen'))), "notificaciones · $as · $p " . ($own ? 'sí' : 'NO') . " ($c)"); }
    ok(in_array('/notifications', $links, true) === $own && str_contains($b->go($A . $from)[1], 'data-own="1"') === $own, "notificaciones · $as · campana " . ($own ? 'sí' : 'NO'));
}
ok((new Nav)->go("$A/notifications/new.json")[0] !== 200 && (new Nav)->go("$A/encaissements/payzone")[0] !== 200, 'cobros y notificaciones · sin sesión no');
/* Papelera: borrar para siempre, solo el propietario; vaciar todo exige la palabra VIDER también en el servidor */
$del = function (string $k, string $id) { rev_save($k, $id, 'suppression', ['n' => "Papelera $id"], 'jefe'); }; $left = fn(string $id) => (int)q("SELECT COUNT(*) c FROM revisions WHERE doc_id=? AND action='suppression'", [$id])->fetch()['c'];
$del('exc', 'pap-1'); $del('exc', 'pap-2'); $del('fleet', 'pap-3');
foreach (['gestor', 'lector', 'recep', 'soloresa', 'nada'] as $as) { $b = admin($as); $tk = $b->csrf("$A/trash") ?: $b->csrf("$A/account");
    foreach ([['do' => 'purge', 'kind' => 'exc', 'id' => 'pap-1'], ['do' => 'purge_kind', 'kind' => 'exc'], ['do' => 'purge_all', 'word' => 'VIDER']] as $q) $b->go("$A/trash", $q + ['csrf' => $tk]);
    ok($left('pap-1') + $left('pap-2') + $left('pap-3') === 3, "papelera · $as no borra nada para siempre"); }
$b = admin('jefe'); $tk = $b->csrf("$A/trash");
$b->go("$A/trash", ['csrf' => 'malo', 'do' => 'purge_all', 'word' => 'VIDER']); $b->go("$A/trash", ['csrf' => $tk, 'do' => 'purge_all']); $b->go("$A/trash", ['csrf' => $tk, 'do' => 'purge_kind', 'kind' => 'inventado']);
ok($left('pap-1') + $left('pap-2') + $left('pap-3') === 3, 'papelera · sin token, sin la palabra o con una categoría falsa no se borra nada');
$b->go("$A/trash", ['csrf' => $tk, 'do' => 'purge', 'kind' => 'exc', 'id' => 'pap-1']); ok($left('pap-1') === 0 && $left('pap-2') === 1, 'papelera · el propietario borra un solo elemento');
$b->go("$A/trash", ['csrf' => $tk, 'do' => 'purge_kind', 'kind' => 'exc']); ok($left('pap-2') === 0 && $left('pap-3') === 1, 'papelera · el propietario vacía una categoría');
$b->go("$A/trash", ['csrf' => $tk, 'do' => 'purge_all', 'word' => 'vider']); ok($left('pap-3') === 0, 'papelera · el propietario lo vacía todo con VIDER');
/* Guesser: solo propietario; dirección (gestor), lectura, recepción y chófer reciben 403 también en la API y no pueden crear eventos */
foreach (['gestor', 'lector', 'recep', 'soloresa', 'nada'] as $as) { $g = admin($as); [$c, $t] = $g->go("$A/guesser/data"); ok($c === 403 && !str_contains($t, 'days'), "guesser · $as → $c en /guesser/data"); [$c2] = $g->go("$A/guesser/event", ['csrf' => 'x', 'd1' => '2027-03-01', 'title' => 'x']); ok($c2 === 403, "guesser · $as no crea eventos ($c2)"); }
/* Guesser en la app (botón propio): solo la propiedad (cuentas sembradas). Dirección sin ser propietaria, recepción, coordinación y chóferes: ni botón ni datos, tampoco escribiendo */
foreach (['mohamed' => true, 'recep.app' => false, 'coordi' => false, 'chofer' => false, 'lidercoch' => false] as $un => $yes) {
    $g = app($un); [, , $dj] = $g->go("$C/app/api/day"); [$c, $t, $gj] = $g->go("$C/app/api/guesser"); [$c2, $t2] = $g->go("$C/app/api/guesser/event", ['_json' => true, 'do' => 'add', 'title' => 'Intruso', 'd1' => '2027-03-01']);
    ok(in_array('gs', $dj['tabs'] ?? [], true) === $yes, "guesser app · $un · botón " . ($yes ? 'sí' : 'NO'));
    ok($yes ? ($c === 200 && count($gj['days'] ?? []) === 365) : ($c === 403 && !str_contains($t, 'days')), "guesser app · $un → $c en /app/api/guesser");
    ok($yes ? ($c2 === 200 && str_contains($t2, 'Intruso')) : ($c2 === 403 && !str_contains($t2, 'days')), "guesser app · $un · alta de evento → $c2");
}
ok((new Nav)->go("$C/app/api/guesser")[0] === 401, 'guesser app · sin sesión → 401');
/* Accueil de la app (journal del día): solo la propiedad. Recepción, coordinación, chóferes y jefe de conductores: ni pestaña ni datos. Los mensajes del journal son SOLO las conversaciones de quien mira. */
$fu = fn(string $un) => (int)q('SELECT id FROM cal_users WHERE username=?', [$un])->fetch()['id'];
q('INSERT INTO app_chat (driver_id,staff_id,from_id,from_name,from_role,body,ev,created_at) VALUES (?,?,?,?,?,?,?,?)', [$fu('chofer'), $fu('recep.app'), $fu('chofer'), 'Chofer', 'driver', 'FEEDAJENO solo recepcion', '', $now]);
q('INSERT INTO app_chat (driver_id,staff_id,from_id,from_name,from_role,body,ev,created_at) VALUES (?,?,?,?,?,?,?,?)', [$fu('chofer'), $fu('mohamed'), $fu('chofer'), 'Chofer', 'driver', 'FEEDPROPIO para mohamed', '', $now]);
foreach (['mohamed' => true, 'recep.app' => false, 'coordi' => false, 'chofer' => false, 'lidercoch' => false] as $un => $yes) {
    $g = app($un); [, , $dj] = $g->go("$C/app/api/day"); [$c, $t, $fj] = $g->go("$C/app/api/feed?d=$day");
    ok(in_array('home', $dj['tabs'] ?? [], true) === $yes, "accueil app · $un · pestaña " . ($yes ? 'sí' : 'NO'));
    ok($yes ? ($c === 200 && is_array($fj['events'] ?? null)) : ($c === 403 && !str_contains($t, 'events') && !str_contains($t, 'Marca')), "accueil app · $un → $c en /app/api/feed");
    if ($yes) {
        ok(str_contains($t, 'FEEDPROPIO') && !str_contains($t, 'FEEDAJENO'), 'accueil app · la propiedad ve sus conversaciones y ninguna ajena');
        ok(count(array_filter($fj['events'], fn($e) => $e['a'] === 'new')) >= 4 && str_contains($t, 'Marca Dupont'), 'accueil app · las reservas del día aparecen con su cliente');
        ok($g->go("$C/app/api/feed?d=2026-02-31")[0] === 400 && $g->go("$C/app/api/feed?d=1999-01-01")[0] === 400, 'accueil app · fecha imposible o fuera de rango → 400');
    }
}
ok((new Nav)->go("$C/app/api/feed")[0] === 401, 'accueil app · sin sesión → 401');
q("DELETE FROM app_chat WHERE body LIKE 'FEED%'");
ok((int)q("SELECT COUNT(*) c FROM gs_events WHERE title='Intruso'")->fetch()['c'] === 1, 'guesser app · solo la propiedad dejó su evento');
$g = app('mohamed'); [, , $gj] = $g->go("$C/app/api/guesser"); $eid = (int)(array_values(array_filter($gj['events'], fn($e) => $e['title'] === 'Intruso'))[0]['id'] ?? 0);
[$c, , $gj] = $g->go("$C/app/api/guesser/event", ['_json' => true, 'do' => 'del', 'id' => $eid]); ok($c === 200 && !array_filter($gj['events'], fn($e) => $e['title'] === 'Intruso'), 'guesser app · la propiedad borra su evento');
[$c] = $g->go("$C/app/api/guesser/event", ['_json' => true, 'do' => 'add', 'title' => '', 'd1' => 'x']); ok($c === 400, "guesser app · evento inválido → $c");
foreach (['guesser.js', 'guesser.css'] as $f) ok(md5_file("$root/assets/$f") === md5_file("$cal/assets/$f"), "guesser · $f idéntico en admin y calendar");
/* admin: el alta exige el token de la sesión */
$g = admin('jefe'); $tok = preg_match('/data-csrf="([^"]+)"/', $g->go("$A/guesser")[1], $mm) ? $mm[1] : '';
[$c] = $g->put("$A/guesser/event", ['do' => 'add', 'title' => 'x', 'd1' => '2027-03-01'], 'malo'); ok($c !== 200, "guesser admin · sin token válido → $c");
[$c, , $js] = admin('jefe')->go("$A/guesser/data"); ok($c === 200 && count($js['days'] ?? []) === 365 && min(array_column($js['days'], 's')) === 1 && max(array_column($js['days'], 's')) === 10 && count($js['hours']['air'] ?? []) === 24 && ($js['demo'] ?? null) === true, 'guesser · dirección recibe 365 días con nota 1–10 y 24 horas por lugar');
$tomG = $js['tomorrow']; $src = array_column($js['sources'], 'on', 'k');
ok(($js['wx'][$tomG] ?? null) === ['lo' => 7, 'hi' => 19, 'mm' => 6.5, 'sky' => 'rain'] && in_array(['k' => 'wx', 'n' => 'Pluie'], $js['days'][1]['w'], true), 'guesser · tiempo de mañana leído (mín, máx, lluvia) y la lluvia entra en la nota');
ok($js['hours']['air'][9] === 2 && $js['hours']['air'][10] === 0 && $js['hours']['air'][14] === 1 && $js['hours']['air'][22] === 1 && array_sum($js['hours']['air']) === 5 && $js['cancel'] === 1 && $js['units']['air'] === 'fl', 'guesser · vuelos por hora, sin el cancelado ni el repetido');
ok(in_array(array_sum($js['hours']['rail']), [9, 10], true) && $js['units']['rail'] === 'tn' && $js['ex'] === ['city'], 'guesser · trenes del día de la semana; solo la ciudad queda de ejemplo');
ok($js['traffic'] === ['min' => 25, 'base' => 18, 'lvl' => 1] && $src['flights'] && $src['rail'] && $src['weather'] && $src['traffic'], 'guesser · tráfico aeropuerto → centro y las cuatro fuentes encendidas');
ok(!str_contains(json_encode($js), 'fixture') && !str_contains(json_encode($js), 'key":'), 'guesser · ninguna clave viaja al navegador');
ok((int)nt_meta_get('gs:fln:' . gmdate('Y-m')) === 2 && (int)nt_meta_get('gs:trn:' . gmdate('Y-m-d')) === 1, 'guesser · una sola tanda de llamadas, el resto sale de la caché');
$b = new Nav; foreach ($pages as $p) { [$c, $t] = $b->go($A . $p); ok($c !== 200 && !str_contains($t, 'Dupont'), "admin · sin sesión · $p → $c"); }
/* Location de voitures: precios para quien gestiona el contenido; nombre y teléfono del cliente solo para quien ve reservas; guardar, solo quien puede editar */
$rV = $mk('rent', ['cat' => 'eco', 'gear' => 'a', 'date' => $day, 'time' => '23:50', 'rdate' => gmdate('Y-m-d', strtotime($day) + 86400), 'rtime' => '10:00', 'pick' => ['name' => 'Aéroport'], 'days' => 1], 'eco'); $adm('solocont', 'viewer', 'contenu');
[$c, $t] = admin('jefe')->go("$A/location"); ok($c === 200 && str_contains($t, 'Marca Dupont') && leaks($t) === '', 'location · dirección ve las entregas, sin importes de la reserva');
$b = admin('solocont'); [$c, $t] = $b->go("$A/location"); ok($c === 200 && !str_contains($t, 'Dupont') && !str_contains($t, '698765432') && !str_contains($t, $rV), 'location · cuenta de solo contenido: precios sí, clientes no');
$tok = preg_match('/name="csrf" value="([^"]+)"/', $t, $mm) ? $mm[1] : ''; [, $t] = $b->go("$A/location", ['csrf' => $tok, 'on' => 1, 'air' => ['rak'], 'min_age' => 77]); ok(str_contains($t, 'lecture seule') && doc_get('rent', 'conf') === null, 'location · lectura no puede guardar');
[$c] = admin('recep')->go("$A/location", ['on' => 1, 'air' => ['rak']]); ok($c !== 200 && doc_get('rent', 'conf') === null, "location · recepción tampoco escribiendo → $c");
q('DELETE FROM bookings WHERE ref=?', [$rV]); q("DELETE FROM users WHERE username='solocont'");
$b = admin('recep'); [$cu0, $t] = $b->go("$A/users"); ok($cu0 === 403 && !str_contains($t, 'Chofer') && !str_contains($t, 'Jefe'), 'recepción: Équipe cerrada (solo propietario y dirección gestionan cuentas)');
$uid = fn(string $t, string $u) => (int)q("SELECT id FROM $t WHERE username=?", [$u])->fetch()['id'];
ok($b->go("$A/users/a/" . $uid('users', 'jefe'))[0] === 403 && $b->go("$A/users/c/" . $uid('cal_users', 'coordi'))[0] === 403 && $b->go("$A/users/c/" . $uid('cal_users', 'chofer'))[0] === 403 && $b->go("$A/users/new")[0] === 403, 'recepción no abre ninguna ficha ni el alta de cuentas');
/* Calendrier de l'administration : TOUTES les réservations, mais montants et correos solo para quien toca (decidido en el servidor) */
foreach (['jefe' => [true, true], 'gestor' => [true, false], 'lector' => [false, false]] as $as => [$money, $mail]) {
    $cb = admin($as); [$c, $raw, $js] = $cb->go("$A/calendriers/cal.json?from=$day&to=" . gmdate('Y-m-d', strtotime($day) + 86400));
    ok($c === 200 && count($js['ev'] ?? []) >= 5, "calendrier · $as ve todas las reservas (" . count($js['ev'] ?? []) . ')');
    $kinds = array_unique(array_column($js['ev'] ?? [], 'kc')); ok(in_array('exc', $kinds, true) && in_array('ci', $kinds, true) && in_array('co', $kinds, true) && count(array_intersect(['ville', 'depart', 'arrive'], $kinds)) > 0, "calendrier · $as · trayectos, excursión, check-in y check-out");
    ok(str_contains($raw, 'Marca Dupont'), "calendrier · $as ve el cliente");
    ok(str_contains($raw, 'secreto@leakmail.test') === $mail, "calendrier · $as · correo del cliente " . ($mail ? 'sí' : 'NO'));
    ok((bool)array_filter($js['ev'] ?? [], fn($e) => isset($e['total']) || isset($e['rest'])) === $money, "calendrier · $as · importes " . ($money ? 'sí' : 'NO'));
    ok(in_array('Chofer', array_column($js['ev'] ?? [], 'who'), true), "calendrier · $as · trae el chófer asignado");
}
foreach (['recep', 'soloresa', 'nada'] as $as) { [$c, $raw] = admin($as)->go("$A/calendriers/cal.json?from=$day&to=$day"); ok($c !== 200 && !str_contains($raw, 'Dupont') && !str_contains($raw, 'leakmail'), "calendrier · $as no obtiene datos ($c)"); }
/* soutien limité à « Calendrier et synchronisation », sans « Réservations et clients » : le planning, sans téléphone, note, e-mail ni montant */
$adm('solocal', 'viewer', 'calendriers'); q("UPDATE bookings SET note='NOTA-INTERNA' WHERE ref=?", [$rT]);
[$c, $raw, $js] = admin('solocal')->go("$A/calendriers/cal.json?from=$day&to=$day");
ok($c === 200 && str_contains($raw, 'Marca Dupont') && !str_contains($raw, '698765432') && !str_contains($raw, 'NOTA-INTERNA') && leaks($raw) === '', 'calendrier · soutien sin «Réservations» ve el plan, sin teléfono, nota, correo ni importe');
[, $raw] = admin('lector')->go("$A/calendriers/cal.json?from=$day&to=$day"); ok(str_contains($raw, '698765432') && str_contains($raw, 'NOTA-INTERNA'), 'calendrier · lectura completa conserva teléfono y nota');
q("UPDATE bookings SET note='' WHERE ref=?", [$rT]);
foreach (['jefe' => 200, 'lector' => 200, 'recep' => 403, 'soloresa' => 403, 'nada' => 403] as $as => $want) { [$c, $raw, $js] = admin($as)->go("$A/calendriers/ver.json"); ok($c === $want && ($want !== 200 || (array_keys($js) === ['v'] && strlen($js['v']) === 12)), "calendrier · huella de cambios · $as ($c)"); }
[, , $v1] = admin('jefe')->go("$A/calendriers/ver.json"); q('UPDATE bookings SET updated_at=? WHERE ref=?', [gmdate('Y-m-d H:i:s', time() + 5), $rT]); [, , $v2] = admin('jefe')->go("$A/calendriers/ver.json"); ok($v1['v'] !== $v2['v'], 'calendrier · la huella cambia cuando cambia una reserva');
ok((new Nav)->go("$A/calendriers/ver.json")[0] !== 200, 'calendrier · huella sin sesión no');
[$c, $raw] = (new Nav)->go("$A/calendriers/cal.json?from=$day&to=$day"); ok($c !== 200 && !str_contains($raw, 'Dupont'), 'calendrier · sin sesión no hay datos');
foreach (['jefe', 'gestor', 'lector', 'recep', 'soloresa', 'nada'] as $as) { [$c, $raw, $js] = admin($as)->go("$A/live.json"); ok($c === 200 && is_array($js) && array_keys($js) === ['v'] && preg_match('/^[a-f0-9]{12}$/', $js['v']) === 1, "live · $as recibe solo una huella opaca ($c)"); }
[$c, $raw] = (new Nav)->go("$A/live.json"); ok($c !== 200 && !str_contains($raw, '"v"'), 'live · sin sesión no hay huella');
[, , $v1] = admin('jefe')->go("$A/live.json"); [, , $w1] = admin('jefe')->go("$A/calendriers/ver.json"); app_rev_bump(); [, , $v2] = admin('jefe')->go("$A/live.json"); [, , $w2] = admin('jefe')->go("$A/calendriers/ver.json"); ok($v1['v'] !== $v2['v'] && $w1['v'] !== $w2['v'], 'live · un cambio de la app mueve la huella del admin y la del calendario');
/* atribuir chófer desde el calendario del admin: solo dirección, con csrf, el servidor valida la persona y avisa al chófer */
$cdn = ['jefe' => admin('jefe'), 'gestor' => admin('gestor')]; $cdc = function (string $as) use ($cdn, $A): string { return preg_match('/"csrf":"([^"]+)"/', $cdn[$as]->go("$A/calendriers")[1] ?? '', $m) ? $m[1] : ''; };
[, , $cj] = admin('jefe')->go("$A/calendriers/cal.json?from=$day&to=$day"); $tev = null; foreach ($cj['ev'] ?? [] as $e) { if (in_array($e['kc'], ['ville', 'depart', 'arrive'], true)) { $tev = $e; break; } }
ok($tev !== null, 'asignar · hay un trayecto en el calendario');
if ($tev) {
    $asg = fn(string $as, array $b) => ($cdn[$as] ?? admin($as))->go("$A/calendriers/assign", ['_json' => true] + $b);
    foreach (['lector', 'recep', 'soloresa', 'nada'] as $as) { [$c] = $asg($as, ['csrf' => 'x', 'ev' => $tev['id'], 'who' => 'Otro']); ok($c === 403 || $c === 302 || $c === 401, "asignar · $as denegado ($c)"); }
    [$c] = (new Nav)->go("$A/calendriers/assign", ['_json' => true, 'csrf' => 'x', 'ev' => $tev['id'], 'who' => 'Otro']); ok($c !== 200, 'asignar · sin sesión no');
    [$c] = $asg('jefe', ['csrf' => 'mal', 'ev' => $tev['id'], 'who' => 'Otro']); ok($c === 403, 'asignar · csrf falso rechazado');
    $tk = $cdc('jefe'); ok($tk !== '', 'asignar · el panel trae su csrf');
    [$c] = $asg('jefe', ['csrf' => $tk, 'ev' => 'basura', 'who' => 'Otro']); ok($c !== 200, 'asignar · ev inválido rechazado');
    [$c] = $asg('jefe', ['csrf' => $tk, 'ev' => $tev['id'], 'who' => 'Inventado']); ok($c !== 200, 'asignar · persona fuera de la lista rechazada');
    [$c, , $r] = $asg('jefe', ['csrf' => $tk, 'ev' => $tev['id'], 'who' => 'Otro']); ok($c === 200 && ($r['ok'] ?? false) && ($r['who'] ?? '') === 'Otro', 'asignar · dirección asigna al chófer');
    ok((q('SELECT who FROM cal_assign WHERE ev=?', [$tev['id']])->fetch()['who'] ?? '') === 'Otro', 'asignar · queda guardado en el servidor');
    [, , $cj2] = admin('jefe')->go("$A/calendriers/cal.json?from=$day&to=$day"); $got = array_values(array_filter($cj2['ev'] ?? [], fn($e) => $e['id'] === $tev['id']))[0]['who'] ?? ''; ok($got === 'Otro', 'asignar · el calendario lo refleja');
    [$c, , $r] = $asg('jefe', ['csrf' => $tk, 'ev' => $tev['id'], 'who' => '']); ok($c === 200 && (q('SELECT who FROM cal_assign WHERE ev=?', [$tev['id']])->fetch()['who'] ?? '') === '', 'asignar · se puede retirar');
    [$c] = $asg('gestor', ['csrf' => $cdc('gestor'), 'ev' => $tev['id'], 'who' => 'Chofer']); ok($c === 200, 'asignar · el gestor (dirección con edición) también puede');
    /* servicio en manos de un tercero: la app no lo deja bloqueado, pero solo la dirección lo recupera al elegir chófer */
    third_schema(); $t3 = fn() => (bool)third_map([$tev['id']]); q('INSERT INTO svc_third (ev,ref,how,took,drv,by_name,at_ts) VALUES (?,?,?,?,?,?,?)', [$tev['id'], substr($tev['id'], 0, 10), '', 0, '', 'x', gmdate('Y-m-d H:i:s')]); q('DELETE FROM cal_assign WHERE ev=?', [$tev['id']]);
    $ap = fn(string $w, array $b) => app($w)->go("$C/app/api/assign", ['_json' => true, 'ev' => $tev['id'], 'who' => 'Chofer', 'd' => $day] + $b)[0];
    foreach (['chofer', 'coordi', 'recep.app'] as $w) { $c = $ap($w, ['back' => 1]); ok($c !== 200 && $t3(), "tercero · app · $w no lo recupera ($c)"); }
    $c = $ap('mohamed', []); ok($c === 400 && $t3(), "tercero · app · sin confirmarlo no cambia nada ($c)");
    $c = $ap('mohamed', ['back' => 1]); ok($c === 200 && !$t3() && (q('SELECT who FROM cal_assign WHERE ev=?', [$tev['id']])->fetch()['who'] ?? '') === 'Chofer', "tercero · app · dirección lo recupera eligiendo chófer ($c)");
    /* importe del chófer al asignar: solo el propietario lo ve, lo fija y lo recibe; el gestor asigna pero ni lo ve ni lo guarda */
    $gv = fn() => (function () use ($tev) { try { $r = q('SELECT amount_c FROM bank_vals WHERE ev=?', [$tev['id']])->fetch(); return $r ? (int)$r['amount_c'] : null; } catch (Throwable $e) { return null; } })();
    [$c, , $r] = $asg('gestor', ['csrf' => $cdc('gestor'), 'ev' => $tev['id'], 'who' => 'Chofer', 'gain' => '777']); ok($c === 200 && $gv() === null, 'gain · el gestor asigna pero no puede fijar el importe');
    [$c, , $r] = $asg('jefe', ['csrf' => $tk, 'ev' => $tev['id'], 'who' => 'Chofer', 'gain' => 'abc']); ok($c === 400 && $gv() === null, 'gain · importe inválido rechazado');
    [$c, , $r] = $asg('jefe', ['csrf' => $tk, 'ev' => $tev['id'], 'who' => 'Chofer', 'gain' => '65']); ok($c === 200 && $gv() === 6500, 'gain · el propietario fija 65 MAD al asignar');
    foreach (['jefe' => true, 'gestor' => false, 'lector' => false, 'recep' => false] as $as => $sees) { [, $raw] = admin($as)->go("$A/calendriers/cal.json?from=$day&to=$day"); ok(str_contains($raw, '"gain"') === $sees, "gain · $as " . ($sees ? 've' : 'NO ve') . ' el importe en el calendario'); }
}
/* tarea extra desde el calendario (trayecto o excursión): solo dirección; chófer obligatorio; ubicaciones del catálogo; gain solo del propietario; el chófer la recibe */
{
    $lb = array_values(loc_base()); $pl = fn($i) => ['id' => $lb[$i]['id'], 'name' => $lb[$i]['name']]; $tk = $cdc('jefe'); $tg = $cdc('gestor'); $ex = (string)(doc_all()['exc'][0]['id'] ?? '');
    $d2 = gmdate('Y-m-d', strtotime($day) + 3 * 86400);
    $add = fn(string $as, array $b) => ($cdn[$as] ?? admin($as))->go("$A/calendriers/add", ['_json' => true] + $b);
    $base = ['kind' => 'transfer', 'name' => 'Tarea extra PX', 'date' => $d2, 'time' => '10:30', 'pax' => 2, 'from' => $pl(0), 'to' => $pl(1), 'who' => 'Chofer', 'gain' => '120'];
    foreach (['lector', 'recep', 'soloresa', 'nada'] as $as) { [$c] = $add($as, ['csrf' => 'x'] + $base); ok($c !== 200, "tarea extra · $as denegado ($c)"); }
    [$c] = (new Nav)->go("$A/calendriers/add", ['_json' => true, 'csrf' => 'x'] + $base); ok($c !== 200, 'tarea extra · sin sesión no');
    [$c] = $add('jefe', ['csrf' => 'mal'] + $base); ok($c === 403, 'tarea extra · csrf falso rechazado');
    [$c] = $add('jefe', ['csrf' => $tk, 'who' => ''] + $base); ok($c === 400, 'tarea extra · sin chófer no');
    [$c] = $add('jefe', ['csrf' => $tk, 'who' => 'Inventado'] + $base); ok($c === 400, 'tarea extra · chófer inexistente no');
    [$c] = $add('jefe', ['csrf' => $tk, 'from' => ['id' => 'inventado', 'name' => 'Texto libre']] + $base); ok($c === 400, 'tarea extra · ubicación fuera del catálogo no');
    [$c] = $add('jefe', ['csrf' => $tk, 'gain' => 'abc'] + $base); ok($c === 400, 'tarea extra · gain inválido no');
    ok((int)q("SELECT COUNT(*) c FROM bookings WHERE customer_name='Tarea extra PX'")->fetch()['c'] === 0, 'tarea extra · ningún intento fallido deja reserva');
    [$c] = $add('gestor', ['csrf' => $tg] + $base); ok($c === 403, 'tarea extra · el gestor no puede fijar el gain');
    [$c, , $r] = $add('jefe', ['csrf' => $tk] + $base); $ref = (string)($r['ref'] ?? '');
    ok($c === 200 && ($r['ok'] ?? false) && $ref !== '', "tarea extra · el propietario crea el trayecto ($c)");
    ok((q('SELECT who FROM cal_assign WHERE ev=?', ["$ref-out"])->fetch()['who'] ?? '') === 'Chofer', 'tarea extra · queda asignada al chófer');
    ok((int)(q('SELECT amount_c FROM bank_vals WHERE ev=?', ["$ref-out"])->fetch()['amount_c'] ?? -1) === 12000, 'tarea extra · gain de 120 MAD en el banco del chófer');
    ok((int)q("SELECT COUNT(*) c FROM bookings WHERE ref=? AND gateway='manual' AND paid_c=0", [$ref])->fetch()['c'] === 1, 'tarea extra · reserva externa sin pago ni factura');
    [$c, , $r] = $add('jefe', ['csrf' => $tk, 'gain' => '', 'name' => 'Tarea tarif PX', 'time' => '18:45'] + $base); $ra = (string)($r['ref'] ?? '');
    ok($c === 200 && $ra !== '' && !q('SELECT 1 FROM bank_vals WHERE ev=?', ["$ra-out"])->fetch(), 'tarea extra · gain vacío: se crea y vale la tarifa automática');
    $ch = app('chofer'); [$c, , $js] = $ch->go("$C/app/api/day?d=$d2"); ok(str_contains(json_encode($js), $ref), 'tarea extra · la app del chófer asignado la recibe');
    $ot = app('otro'); [$c, $raw] = $ot->go("$C/app/api/day?d=$d2"); ok(!str_contains($raw, $ref), 'tarea extra · otro chófer no la ve');
    [$c, , $r] = $add('gestor', ['csrf' => $tg, 'gain' => ''] + $base); ok($c === 200 && (int)(q('SELECT COUNT(*) c FROM bank_vals WHERE ev=?', [($r['ref'] ?? '') . '-out'])->fetch()['c']) === 0, 'tarea extra · el gestor crea sin gain y no se guarda ninguno');
    if ($ex !== '') { [$c, , $r] = $add('jefe', ['csrf' => $tk, 'kind' => 'exc', 'item' => $ex, 'time' => '09:00', 'name' => 'Excursión extra PX'] + $base); ok($c === 200 && (int)(q('SELECT amount_c FROM bank_vals WHERE ev=?', [(string)($r['ref'] ?? '')])->fetch()['amount_c'] ?? -1) === 12000, "tarea extra · excursión con chófer y gain ($c)"); }
}
/* alojamiento desde el botón rojo (reserva hecha fuera de la web): solo dirección; sin chófer ni gain; cierra las noches en la web y en el iCal; al anularla se liberan */
{
    $tk = $cdc('jefe'); $tg = $cdc('gestor'); $a1 = gmdate('Y-m-d', strtotime($day) + 20 * 86400); $a2 = gmdate('Y-m-d', strtotime($day) + 23 * 86400);
    $add = fn(string $as, array $b) => ($cdn[$as] ?? admin($as))->go("$A/calendriers/add", ['_json' => true] + $b);
    $base = ['kind' => 'acc', 'acc' => 'majorelle|u2', 'name' => 'Estancia externa PX', 'date' => $a1, 'end' => $a2, 'pax' => 2, 'origin' => 'airbnb'];
    $nights = fn() => count(array_filter(doc_get('cal', 'majorelle--u2')['blocks'] ?? [], fn($k) => $k['a'] === $a1 && $k['b'] === $a2));
    foreach (['lector', 'recep', 'soloresa', 'nada'] as $as) { [$c] = $add($as, ['csrf' => 'x'] + $base); ok($c !== 200, "alojamiento extra · $as denegado ($c)"); }
    [$c] = (new Nav)->go("$A/calendriers/add", ['_json' => true, 'csrf' => 'x'] + $base); ok($c !== 200, 'alojamiento extra · sin sesión no');
    [$c] = $add('jefe', ['csrf' => 'mal'] + $base); ok($c === 403, 'alojamiento extra · csrf falso rechazado');
    [$c] = $add('jefe', ['csrf' => $tk, 'acc' => 'inventado|u9'] + $base); ok($c === 400, 'alojamiento extra · apartamento inexistente no');
    [$c] = $add('jefe', ['csrf' => $tk, 'origin' => 'texto libre'] + $base); ok($c === 400, 'alojamiento extra · origen fuera de la lista no');
    [$c] = $add('jefe', ['csrf' => $tk, 'end' => $a1] + $base); ok($c === 400, 'alojamiento extra · salida el mismo día no');
    ok((int)q("SELECT COUNT(*) c FROM bookings WHERE customer_name='Estancia externa PX'")->fetch()['c'] === 0 && $nights() === 0, 'alojamiento extra · ningún intento fallido deja reserva ni fechas cerradas');
    [$c, , $r] = $add('gestor', ['csrf' => $tg] + $base); $ref = (string)($r['ref'] ?? '');
    ok($c === 200 && ($r['ok'] ?? false) && $ref !== '', "alojamiento extra · el gestor lo crea sin chófer ni gain ($c)");
    ok((int)q("SELECT COUNT(*) c FROM bookings WHERE ref=? AND kind='acc' AND gateway='manual' AND paid_c=0 AND total_c=0", [$ref])->fetch()['c'] === 1, 'alojamiento extra · reserva externa sin pago');
    ok((int)q('SELECT COUNT(*) c FROM cal_assign WHERE ev LIKE ?', [$ref . '%'])->fetch()['c'] === 0 && (int)q('SELECT COUNT(*) c FROM bank_vals WHERE ev LIKE ?', [$ref . '%'])->fetch()['c'] === 0, 'alojamiento extra · sin chófer ni dinero');
    ok($nights() === 1, 'alojamiento extra · noches cerradas en el calendario del apartamento');
    [$c, , $av] = (new Nav)->go("$A/api/avail?acc=majorelle&unit=u2"); ok($c === 200 && in_array(['a' => $a1, 'b' => $a2], $av['blocks'] ?? [], false), 'alojamiento extra · la web pública ve esas noches ocupadas');
    ok(!str_contains(json_encode($av), 'Estancia') && !str_contains(json_encode($av), 'Airbnb'), 'alojamiento extra · la web no recibe ni nombre ni origen');
    $ics = ical_export('majorelle--u2', 'booking'); ok(str_contains($ics, 'DTSTART;VALUE=DATE:' . str_replace('-', '', $a1)) && str_contains($ics, 'DTEND;VALUE=DATE:' . str_replace('-', '', $a2)) && !str_contains($ics, 'Estancia'), 'alojamiento extra · sale en el iCal exportado, sin datos del cliente');
    ok(count(array_filter(doc_get('cal', 'majorelle--u1')['blocks'] ?? [], fn($k) => $k['a'] === $a1)) === 0, 'alojamiento extra · los otros apartamentos siguen libres');
    [$c, , $r2] = $add('jefe', ['csrf' => $tk, 'origin' => 'tel'] + $base); ok($c === 400 && str_contains((string)($r2['error'] ?? ''), 'occupé'), 'alojamiento extra · mismas fechas otra vez: avisa y no duplica');
    [$c, , $ev] = $cdn['jefe']->go("$A/calendriers/cal.json?from=$a1&to=$a2"); ok(str_contains(json_encode($ev), $ref), 'alojamiento extra · aparece en el calendario del admin');
    /* ocupación: una sola fuente (doc cal) para calendario del admin, Prix & saisons, web e iCal; origen correcto; sin nombres; permisos de /calendriers */
    $blk = array_values(array_filter(doc_get('cal', 'majorelle--u2')['blocks'] ?? [], fn($k) => ($k['t'] ?? '') === $ref))[0] ?? [];
    ok(($blk['src'] ?? '') === 'site' && ($blk['x'] ?? '') === 'Airbnb', 'ocupación · la fecha cerrada guarda que es externa y su origen');
    [$c] = $cdn['jefe']->post("$A/api/ical/block", ['key' => 'majorelle--u1', 'a' => $a1, 'b' => $a2, 't' => 'Nota privada PX'], $tk); ok($c === 200, "ocupación · el propietario bloquea a mano ($c)");
    [$c] = admin('lector')->post("$A/api/ical/block", ['key' => 'majorelle--u4', 'a' => $a1, 'b' => $a2], 'x'); ok($c !== 200 && !(doc_get('cal', 'majorelle--u4')['blocks'] ?? []), "ocupación · lectura no bloquea ($c)");
    $occ = fn(string $as) => ($cdn[$as] ?? admin($as))->go("$A/calendriers/occ.json?from=$a1&to=$a2");
    [$c, $raw, $oj] = $occ('jefe'); $ob = $oj['blocks'] ?? [];
    $f1 = array_values(array_filter($ob, fn($b) => $b['k'] === 'majorelle--u2' && $b['a'] === $a1))[0] ?? [];
    ok($c === 200 && ($f1['s'] ?? '') === 'ext' && ($f1['o'] ?? '') === 'Airbnb' && ($f1['ref'] ?? '') === $ref && ($f1['b'] ?? '') === $a2, 'ocupación · el calendario del admin recibe todas las noches de la reserva externa');
    ok(count(array_filter($ob, fn($b) => $b['k'] === 'majorelle--u1' && $b['s'] === 'manuel')) === 1, 'ocupación · el bloqueo a mano también sale');
    ok(!str_contains((string)$raw, 'Estancia externa') && !str_contains((string)$raw, 'leakmail') && !str_contains((string)$raw, '7771'), 'ocupación · sin nombre, correo ni importes');
    ok(count($oj['units'] ?? []) >= 2, 'ocupación · lista de apartamentos');
    foreach (['gestor' => 200, 'lector' => 200] as $as => $w) { [$c] = $occ($as); ok($c === $w, "ocupación · $as $c"); }
    foreach (['recep', 'soloresa', 'nada'] as $as) { [$c, $raw] = $occ($as); ok($c !== 200 && !str_contains((string)$raw, '"blocks"'), "ocupación · $as denegado ($c)"); }
    [$c, $raw] = (new Nav)->go("$A/calendriers/occ.json?from=$a1&to=$a2"); ok($c !== 200 && !str_contains((string)$raw, '"blocks"'), 'ocupación · sin sesión no');
    [, $pg0] = $cdn['jefe']->go("$A/contenu"); ok(str_contains((string)$pg0, '"x":"Airbnb"'), 'ocupación · Prix & saisons y Calendriers reciben la misma fecha con su origen');
    [$c, , $r3] = $cdn['jefe']->post("$A/api/ical/unblock", ['key' => 'majorelle--u2', 'a' => $a1, 'b' => $a2, 'src' => 'site', 't' => $ref], $tk);
    ok(($r3['why'] ?? '') === 'resa' && $nights() === 1, 'ocupación · las noches de una reserva en curso no se quitan a mano');
    $cdn['jefe']->post("$A/api/ical/unblock", ['key' => 'majorelle--u1', 'a' => $a1, 'b' => $a2, 'src' => 'manuel'], $tk);
    /* planning (admplan.js): la página dice a cada rol si puede bloquear, y el servidor lo decide de todos modos */
    $boot = function (string $as) use ($A, $cdn): array { [$c, $t] = ($cdn[$as] ?? admin($as))->go("$A/calendriers"); return [$c, (string)$t, preg_match('/"block":(true|false)/', (string)$t, $m) ? $m[1] : '']; };
    [$c, $t, $bk] = $boot('jefe'); ok($c === 200 && str_contains($t, 'id="cdr-plan"') && str_contains($t, '/assets/admplan.js') && $bk === 'true', 'planning · el propietario lo recibe y puede bloquear');
    [, , $bk] = $boot('gestor'); ok($bk === 'true', 'planning · el gestor puede bloquear');
    [$c, $t, $bk] = $boot('lector'); ok($c === 200 && $bk === 'false' && !str_contains($t, 'id="cdr-add"'), 'planning · lectura lo ve sin bloquear ni añadir');
    foreach (['recep', 'soloresa', 'nada'] as $as) { [$c, $t] = $boot($as); ok($c !== 200 || !str_contains($t, 'id="cdr-plan"'), "planning · $as no lo recibe ($c)"); }
    $gk = $cdc('gestor');
    [$c] = $cdn['gestor']->post("$A/api/ical/block", ['key' => 'majorelle--u3', 'a' => $a1, 'b' => $a2, 't' => 'Planning'], $gk); ok($c === 200 && count(doc_get('cal', 'majorelle--u3')['blocks'] ?? []) === 1, "planning · el gestor bloquea desde el planning ($c)");
    [$c] = $cdn['gestor']->post("$A/api/ical/block", ['key' => 'majorelle--u3', 'a' => $a1, 'b' => $a2], 'mal'); ok($c === 403, "planning · sin CSRF válido no se bloquea ($c)");
    foreach (['lector', 'soloresa', 'nada'] as $as) { [$c] = admin($as)->post("$A/api/ical/unblock", ['key' => 'majorelle--u3', 'a' => $a1, 'b' => $a2, 'src' => 'manuel'], 'x'); ok($c !== 200 && count(doc_get('cal', 'majorelle--u3')['blocks'] ?? []) === 1, "planning · $as no quita un bloqueo ($c)"); }
    [$c] = (new Nav)->post("$A/api/ical/unblock", ['key' => 'majorelle--u3', 'a' => $a1, 'b' => $a2, 'src' => 'manuel'], 'x'); ok($c !== 200 && count(doc_get('cal', 'majorelle--u3')['blocks'] ?? []) === 1, 'planning · sin sesión no se quita un bloqueo');
    [$c] = $cdn['gestor']->post("$A/api/ical/unblock", ['key' => 'majorelle--u3', 'a' => $a1, 'b' => $a2, 'src' => 'manuel'], $gk); ok($c === 200 && !(doc_get('cal', 'majorelle--u3')['blocks'] ?? []), "planning · el gestor quita su bloqueo ($c)");
    ok(count(array_filter(doc_get('cal', 'majorelle--u1')['blocks'] ?? [], fn($k) => $k['a'] === $a1)) === 0, 'ocupación · el bloqueo a mano sí se quita');
    [, $pg] = $cdn['jefe']->go("$A/reservations-externes?k=acc"); preg_match('/name="csrf" value="([^"]+)"/', (string)$pg, $mm);
    [$c] = admin('lector')->go("$A/reservations-externes?k=acc", ['do' => 'cancel', 'ref' => $ref, 'csrf' => 'x']); ok($nights() === 1, 'alojamiento extra · lectura no puede quitarlo');
    $cdn['jefe']->go("$A/reservations-externes?k=acc", ['do' => 'cancel', 'ref' => $ref, 'csrf' => $mm[1] ?? '']);
    ok($nights() === 0 && (q('SELECT status FROM bookings WHERE ref=?', [$ref])->fetch()['status'] ?? '') === 'cancelled', 'alojamiento extra · al anularlo las noches se liberan');
    [, , $av] = (new Nav)->go("$A/api/avail?acc=majorelle&unit=u2"); ok(!in_array(['a' => $a1, 'b' => $a2], $av['blocks'] ?? [], false), 'alojamiento extra · la web vuelve a ofrecer esas noches');
}
[$c, , $js] = admin('jefe')->go("$A/calendriers/next.json?after=" . gmdate('Y-m-d', strtotime($day) - 86400 * 30)); ok($c === 200 && ($js['next'] ?? '') === $day, 'calendrier · la prochaine réservation se retrouve (' . ($js['next'] ?? '—') . ')');
foreach (['recep', 'soloresa', 'nada'] as $as) { [$c, $raw] = admin($as)->go("$A/calendriers/next.json"); ok($c !== 200 && !str_contains($raw, '"next"'), "calendrier · $as sin next.json ($c)"); }
[$c] = (new Nav)->go("$A/calendriers/next.json"); ok($c !== 200, 'calendrier · sin sesión no hay next.json');
[, $t] = admin('lector')->go("$A/synchronisation"); ok(!preg_match('/\.ics\?|[?&]t=[A-Za-z0-9_-]{16,}/', $t) && !str_contains($t, 'wget'), 'sincronización · lectura sin enlaces ni comandos secretos');
[, $t] = admin('gestor')->go("$A/synchronisation"); ok(!str_contains($t, 'wget') && str_contains($t, '.ics?t='), 'sincronización · el gestor ve los enlaces pero no los comandos Cron');
[, $t] = admin('jefe')->go("$A/synchronisation"); ok(str_contains($t, '/ical/sync?t=') && str_contains($t, '/cron/rappels?t=') && str_contains($t, '/cron/app?t='), 'sincronización · el propietario ve los tres Cron');
$b = admin('lector'); foreach (['/calendriers', '/telegram', '/promos', '/users'] as $p) { [, $t] = $b->go($A . $p); ok(!preg_match('/\.ics\?|[?&]t=[A-Za-z0-9_-]{16,}/', $t), "lectura · $p sin enlaces secretos"); }
$sc = $uid('users', 'nada'); [$c] = $b->go("$A/users/a/$sc", ['do' => 'role', 'role' => 'owner', 'csrf' => 'x']); ok(q('SELECT role FROM users WHERE id=?', [$sc])->fetch()['role'] === 'viewer', 'lectura no cambia roles');

/* Reservas de ENSAYO: solo propietarios, comprobado en el servidor (no solo ocultando el botón) */
$tot0 = (int)q('SELECT COUNT(*) c FROM bookings')->fetch()['c'];
foreach (['gestor', 'recep', 'lector', 'soloresa', 'nada'] as $as) { $nv = admin($as); [$c, $t] = $nv->go("$A/essais"); ok($c === 403 || $c === 302, "essais · $as no abre la página ($c)");
    foreach ([['do' => 'create', 'kind' => 'transfer', 'from' => 'rak', 'to' => 'mk-jemaa', 'date' => $day, 'time' => '14:00'], ['do' => 'mode', 'min' => '60'], ['do' => 'purge_all'], ['do' => 'purge', 'ref' => $rT]] as $post) { $nv->go("$A/essais", $post + ['csrf' => 'x']); } }
ok((int)q('SELECT COUNT(*) c FROM bookings')->fetch()['c'] === $tot0, 'essais · ningún no-propietario crea ni borra nada');
ok(q('SELECT 1 FROM bookings WHERE ref=?', [$rT])->fetch() !== false, 'essais · una reserva real sobrevive a los intentos de borrado');
foreach (['jefe' => true, 'gestor' => true, 'lector' => false, 'recep' => false] as $w => $yes) {   // elegir chófer desde la lista: solo quien puede atribuir ve el botón
    [, $t] = admin($w)->go("$A/reservations"); ok($yes || !str_contains($t, 'class="rs-who'), "lista · $w " . ($yes ? 'puede' : 'NO') . ' elegir chófer');
}
[, $t] = admin('gestor')->go("$A/reservations"); ok(!str_contains($t, 'href="/essais"'), 'essais · el gestor ni siquiera ve el enlace del menú');
[, $t] = admin('jefe')->go("$A/reservations"); ok(str_contains($t, 'href="/essais"'), 'essais · el propietario sí lo ve');
$jb = admin('jefe'); $tk = $jb->csrf("$A/essais");
$jb->go("$A/essais", ['do' => 'create', 'kind' => 'transfer', 'from' => 'rak', 'to' => 'mk-jemaa', 'date' => $day, 'time' => '14:00', 'pax' => '2', 'name' => 'Cliente', 'price' => '300', 'csrf' => $tk]);
$er = q("SELECT * FROM bookings WHERE is_test=1 AND details LIKE '%test_demo%' ORDER BY id DESC LIMIT 1")->fetch(); ok($er !== false, 'essais · el propietario crea un ensayo');
$jb->go("$A/essais", ['do' => 'purge', 'ref' => $rT, 'csrf' => $tk]); ok(q('SELECT 1 FROM bookings WHERE ref=?', [$rT])->fetch() !== false, 'essais · el propietario tampoco puede borrar una reserva real');
$jb->go("$A/essais", ['do' => 'purge', 'ref' => $er['ref'], 'csrf' => $tk]); ok(q('SELECT 1 FROM bookings WHERE ref=?', [$er['ref']])->fetch() === false, 'essais · el propietario borra su ensayo');
$csrf = admin('lector'); [$c, $t] = $csrf->go("$A/reservations-externes", ['do' => 'create', 'kind' => 'transfer', 'csrf' => 'x']); ok($c === 403, 'lectura no crea reservas externas');
foreach (['jefe' => true, 'recep' => true, 'lector' => false, 'soloresa' => false, 'nada' => false] as $as => $y) ok((admin($as)->go("$A/api/lieux?q=x")[0] !== 403) === $y, "búsqueda de lugares · $as");
$b = admin('recep'); [, $t] = $b->go("$A/reservations-externes"); ok(leaks($t) === '', 'recepción: reservas externas sin importes');
/* calendrier de prix des attractions : réception ni ne le voit (page et API) ni ne le modifie ; le propriétaire oui */
$b = admin('recep'); [$c, $t] = $b->go("$A/contenu"); ok(!str_contains($t, 'x-att-px') && !str_contains($t, '77777') && !str_contains($t, 'Attraction PX'), 'recepción: la página Contenu no trae precios de atracciones');
[$c] = $b->go("$A/api/doc/px/x-att-px--u"); ok($c === 403, "recepción: no lee el calendario de precios de una atracción ($c)");
foreach (['jefe', 'gestor'] as $as) { [, $t] = admin($as)->go("$A/contenu"); ok(str_contains($t, 'x-att-px--u') && str_contains($t, '77777'), "calendrier des attractions · $as lo recibe en Contenu"); }
foreach (['lector', 'soloresa', 'nada'] as $as) { [$c, $raw] = admin($as)->go("$A/api/doc/px/x-att-px--u"); ok(!str_contains($raw, '77777'), "calendrier des attractions · $as sin precios ($c)"); }
/* places réservées par jour : direction et lecture du contenu, jamais la réception ni un compte limité ; le site public ne reçoit ni noms ni total */
$pxd = doc_get('exc', 'att-px'); doc_put('exc', 'att-px', ['cap' => 47] + $pxd, 'install');
foreach (['jefe' => true, 'gestor' => true, 'lector' => true, 'soloresa' => false, 'nada' => false, 'recep' => false] as $as => $y) { [$c, $raw] = admin($as)->go("$A/api/exc-places?exc=att-px"); ok(($c === 200) === $y && str_contains($raw, '"cap":47') === $y && leaks($raw) === '', "places par jour · $as ($c)"); }
[$c] = (new Nav)->go("$A/api/exc-places?exc=att-px"); ok($c === 401, "places par jour · sans session ($c)");
[$c, $raw] = (new Nav)->go("$A/api/places?exc=att-px"); ok($c === 200 && !str_contains($raw, '47') && leaks($raw) === '' && !str_contains($raw, 'Dupont'), "places par jour · site public sans total ni noms ($c)");
[$c, $raw] = (new Nav)->go("$A/api/catalogue"); if ($c === 200) ok(!str_contains($raw, '"cap":47'), 'catalogue public sans total de places');
/* pestaña Admin de la app: el enlace de la recepción abre la administración limitada, y ahí tampoco ve ni toca los precios */
$ap = app('recep'); [, , $lk] = $ap->go("$C/app/api/admin/link", ['_json' => true]); $sso = new Nav;
$tok = preg_match('/t=([a-f0-9]+)/', (string)($lk['url'] ?? ''), $mm) ? $mm[1] : ''; $sso->go("$A/sso?t=$tok");
[$c, $t] = $sso->go("$A/contenu"); ok($c === 200 && !str_contains($t, '77777') && !str_contains($t, 'x-att-px'), 'app · pestaña Admin de recepción: Contenu sin precios de atracciones');
[$c] = $sso->go("$A/api/exc-places?exc=att-px"); ok($c === 403, "app · pestaña Admin de recepción: plazas por día denegadas ($c)");
[$c] = $sso->go("$A/api/doc/px/x-att-px--u"); ok($c === 403, "app · pestaña Admin de recepción: API de precios de atracciones denegada ($c)");
[$c, $t] = $sso->go("$A/calendriers"); ok($c !== 200 || !str_contains((string)$t, 'id="cdr-plan"'), "app · pestaña Admin de recepción: sin planning ($c)");
[$c, $t] = $sso->go("$A/calendriers/occ.json"); ok($c !== 200 && !str_contains((string)$t, '"blocks"'), "app · pestaña Admin de recepción: sin ocupación ($c)");
foreach (['chofer', 'coordi', 'mohamed'] as $w) { $x = app($w); [$c] = $x->go("$C/app/api/admin/link", ['_json' => true]); ok($c === 403, "app · $w no obtiene enlace a la administración ($c)"); }
foreach (['chofer', 'coordi', 'mohamed', 'recep'] as $w) { [$c] = app($w)->go("$C/app/api/ptn/release", ['_json' => true, 'ref' => 'SV-TAAAAAA']); ok($c === 403, "app · $w no puede quitar una delegación ($c)"); }   // solo un propietario enlazado a su cuenta de administración (aquí nadie lo es)
/* Publicité (/ads) : importes y gasto, solo dirección. Ni la pestaña Admin de recepción ni una sesión de la app (chófer, coordinación, dirección de la app) abren la página o sus datos */
[$c, $t] = $sso->go("$A/ads"); [$c2, , $j2] = $sso->go("$A/ads/data"); ok($c === 403 && $c2 === 403 && !isset($j2['camps']) && !str_contains($t, 'id="ad"'), "app · pestaña Admin de recepción: Publicité denegada ($c/$c2)");
ok(!str_contains($sso->go("$A/contenu")[1], 'href="/ads"'), 'app · pestaña Admin de recepción: Publicité no está en su menú');
foreach (['chofer', 'coordi', 'mohamed', 'recep'] as $w) { $x = app($w); [$c, $t] = $x->go("$A/ads"); [$c2, , $j2] = $x->go("$A/ads/data"); ok($c !== 200 && $c2 !== 200 && !isset($j2['camps']), "app · sesión de $w: Publicité cerrada ($c/$c2)"); }
foreach (['gestor' => true, 'lector' => false] as $w => $may) { $x = admin($w); [$c] = $x->go("$A/ads"); [$c2, , $j2] = $x->go("$A/ads/data"); ok($may ? ($c === 200 && isset($j2['camps'])) : ($c === 403 && $c2 === 403 && !isset($j2['camps'])), "admin · $w · Publicité → $c/$c2"); }
/* Offres flash (/offres-flash): precios y fechas, solo dirección (propietario y gerente). Ni lectura, ni recepción, ni la app, ni la API genérica de documentos las abren o escriben */
doc_put('flash', 'fzz', ['cat' => 'exc', 'item' => 'agafay', 'unit' => '', 'from' => '2099-01-01', 'to' => '2099-01-05', 'mode' => 'pct', 'v' => 21, 'timer' => false, 'until' => '', 'label' => 'OFERTASECRETA', 'on' => true, 'o' => 1], 'install');
foreach (['jefe' => true, 'gestor' => true, 'lector' => false, 'recep' => false, 'soloresa' => false, 'nada' => false] as $as => $may) {
    $x = admin($as); [$c, $t] = $x->go("$A/offres-flash"); [$c2, , $j2] = $x->go("$A/offres-flash/data");
    ok($may ? ($c === 200 && str_contains($t, 'id="fl"') && isset($j2['offers'])) : ($c !== 200 && $c2 !== 200 && !isset($j2['offers']) && !str_contains($t, 'OFERTASECRETA')), "flash · admin $as · página y datos → $c/$c2");
    [$c3] = $x->go("$A/offres-flash/save", ['_json' => true, 'cat' => 'exc', 'item' => 'agafay', 'from' => '2099-02-01', 'to' => '2099-02-02', 'mode' => 'pct', 'v' => 10, 'on' => true]);
    ok(!$may ? $c3 !== 200 : true, "flash · admin $as · guardar sin CSRF no pasa ($c3)");
    [$c4] = $x->go("$A/api/doc/flash/fzz"); ok($c4 === 403 || $c4 === 404, "flash · admin $as · la API genérica de documentos no sirve flash ($c4)");
}
ok(!str_contains($sso->go("$A/contenu")[1], 'href="/offres-flash"'), 'flash · pestaña Admin de recepción: no está en su menú');
[$c, $t] = $sso->go("$A/offres-flash"); [$c2] = $sso->go("$A/offres-flash/data"); ok($c !== 200 && $c2 !== 200 && !str_contains($t, 'OFERTASECRETA'), "flash · app · pestaña Admin de recepción cerrada ($c/$c2)");
foreach (['chofer', 'coordi', 'mohamed', 'recep'] as $w) { $x = app($w); [$c] = $x->go("$A/offres-flash"); [$c2] = $x->go("$A/offres-flash/data"); ok($c !== 200 && $c2 !== 200, "flash · app · sesión de $w cerrada ($c/$c2)"); }
[$c, $t] = (new Nav)->go("$A/offres-flash/data"); ok($c !== 200 && !str_contains($t, 'OFERTASECRETA'), "flash · sin sesión → $c");
[$c, $raw] = (new Nav)->go("$A/api/catalogue"); $fj = json_decode($raw, true)['flash'][0] ?? []; ok($c === 200 && ($fj['v'] ?? 0) == 21 && ($fj['id'] ?? '') === 'fzz' && !array_key_exists('on', $fj) && !array_key_exists('o', $fj) && !array_key_exists('updated_by', $fj), 'flash · API pública: la oferta sale sin campos internos (activada, orden, autor)');
doc_del('flash', 'fzz');
/* hausses automatiques des logements (doc sg) : el motivo solo lo ve y lo edita dirección; la web pública y recepción solo reciben fechas y porcentaje */
doc_put('sg', 'main', ['rules' => [['id' => 'zz1', 'n' => 'MOTIVOSECRETO', 'a' => '2099-07-01', 'b' => '2099-08-31', 'pct' => 70, 'yr' => false, 'k' => 'ete', 'est' => false, 'from' => '']]], 'install');
[$c, $raw] = (new Nav)->go("$A/api/catalogue"); ok($c === 200 && !str_contains($raw, 'MOTIVOSECRETO') && str_contains($raw, '"pct":70'), 'hausses · API pública: porcentaje sí, motivo no');
foreach (['jefe', 'gestor', 'lector'] as $as) { [, $t] = admin($as)->go("$A/contenu"); ok(str_contains($t, 'MOTIVOSECRETO'), "hausses · $as ve el motivo en Contenu"); }
foreach (['recep', 'soloresa', 'nada', 'gest'] as $as) { [, $t] = admin($as)->go("$A/contenu"); ok(!str_contains($t, 'MOTIVOSECRETO'), "hausses · $as no ve el motivo en Contenu"); }
[, $t] = admin('recep')->go("$A/contenu"); ok(str_contains($t, '"pct":70'), 'hausses · recepción ve los precios ya majorados (porcentaje, sin motivo)');
foreach (['recep', 'soloresa', 'nada', 'lector', 'gest'] as $as) { [$c, $raw] = admin($as)->go("$A/api/doc/sg/main"); ok($c !== 200 || !str_contains($raw, 'MOTIVOSECRETO'), "hausses · $as no lee el doc ($c)"); }
foreach (['jefe' => 200, 'gestor' => 200, 'recep' => 403, 'lector' => 403, 'soloresa' => 403, 'nada' => 403] as $as => $want) {
    $b = admin($as); preg_match('/"csrf":"([^"]+)"/', $b->go("$A/contenu")[1] . $b->go("$A/")[1], $m);
    [$c] = $b->put("$A/api/doc/sg/main", ['rules' => [['n' => "Edit-$as", 'a' => '2099-01-01', 'b' => '2099-01-02', 'pct' => 11, 'yr' => false]]], $m[1] ?? '');
    ok($c === $want || ($want === 403 && in_array($c, [302, 401, 403], true)), "hausses · $as guarda con $want (recibe $c)");
    $d = doc_get('sg', 'main'); ok($want === 200 ? ($d['rules'][0]['n'] ?? '') === "Edit-$as" : ($d['rules'][0]['n'] ?? '') !== "Edit-$as", "hausses · $as: el doc " . ($want === 200 ? 'cambia' : 'no cambia'));
}
doc_put('sg', 'main', ['rules' => [['id' => 'zz1', 'n' => 'MOTIVOSECRETO', 'a' => '2099-07-01', 'b' => '2099-08-31', 'pct' => 70, 'yr' => false, 'k' => 'ete', 'est' => false, 'from' => '']]], 'install');
[$c] = $sso->go("$A/api/doc/sg/main"); ok($c === 403, "hausses · app, pestaña Admin de recepción: API denegada ($c)");
[, $t] = $sso->go("$A/contenu"); ok(!str_contains($t, 'MOTIVOSECRETO'), 'hausses · app, pestaña Admin de recepción: sin motivo');
foreach (['chofer', 'coordi'] as $w) { [$c, $raw] = app($w)->go("$C/app/api/admin/link", ['_json' => true]); ok(!str_contains($raw, 'MOTIVOSECRETO'), "hausses · app · $w sin motivo"); }


/* ---------- 2. App: cada uno solo lo suyo ---------- */
$want = ['mohamed' => ['admin', true, true, true], 'recep' => ['admin', true, false, false], 'coordi' => ['admin', false, false, false], 'chofer' => ['driver', false, false, false]];
foreach ($want as $w => [$role, $all, $money, $link]) {
    $b = app($w); ok($code === 200, "app · $w entra ($code)"); [, $t, $d] = $b->go("$C/app/api/day?d=$day"); $sv = $d['services'] ?? [];
    ok(($d['role'] ?? '') === $role, "app · $w rol {$role}"); $refs = implode(' ', array_column($sv, 'id'));
    if ($all) ok(str_contains($refs, $rT) && str_contains($refs, $rT2) && str_contains($refs, $rE) && str_contains($refs, $rA), "app · $w ve los tres calendarios");
    if ($w === 'coordi') ok(count($sv) >= 2 && !array_filter($sv, fn($x) => $x['cal'] !== 'tr'), 'app · coordinación solo ve trayectos');
    if ($w === 'chofer') { ok(count($sv) === 1 && str_contains($refs, $rT), 'app · chófer solo ve su servicio'); ok(!str_contains($t, 'leakmail') && !str_contains($t, $rT2), 'app · chófer sin correos ni servicios ajenos'); foreach ($sv as $x) ok(!isset($x['total']) && !isset($x['paid']), 'app · chófer sin total ni pagado'); }
    elseif (!$money) ok(leaks($t) === '', "app · $w sin importes ni correos: " . leaks($t));
    else ok(leaks($t) !== '', 'app · dirección sí ve importes');
    ok(($b->go("$C/app/api/admin/link", ['_json' => true])[0] === 200) === ($w === 'recep'), "app · $w enlace a la administración");
    ok(($b->go("$C/app/api/driver/create", ['_json' => true, 'name' => "Nuevo $w"])[0] !== 403) === $link, "app · $w crear chófer");
    foreach (['tr' => "$rT2-out", 'ex' => $rE] as $k => $ev) if (!$all && ($w !== 'coordi' || $k !== 'tr')) ok(in_array($b->go("$C/app/api/assign", ['_json' => true, 'ev' => $ev, 'd' => $day, 'who' => 'Chofer'])[0], [403, 404], true), "app · $w no asigna $k");
}
/* recherche dans l'app : exactement le périmètre du calendrier de chaque rôle */
foreach ($want as $w => [$role, $all, $money, $link]) {
    $b = app($w); [$c, $t, $d] = $b->go("$C/app/api/search?q=Dupont"); $ev = $d['events'] ?? []; $ids = implode(' ', array_column($ev, 'id'));
    ok($c === 200, "app · recherche $w ($c)");
    if ($all) ok(str_contains($ids, $rT) && str_contains($ids, $rE), "app · recherche $w trouve les trois calendriers");
    if ($w === 'coordi') ok(count($ev) >= 1 && !array_filter($ev, fn($x) => $x['cal'] !== 'tr'), 'app · recherche coordination : trajets seulement');
    if ($w === 'chofer') ok(count($ev) === 1 && str_contains($ids, $rT) && !str_contains($t, $rT2) && !str_contains($t, 'leakmail') && !str_contains($t, '"total"'), 'app · recherche chauffeur : seulement son service, sans e-mail ni montant');
    elseif (!$money) ok(leaks($t) === '', "app · recherche $w sans importes ni correos: " . leaks($t));
    ok(str_contains(json_encode($b->go("$C/app/api/search?q=zzzintrouvable")[2]), '"events":[]'), "app · recherche $w : rien d'inventé");
}
ok((new Nav)->go("$C/app/api/search?q=Dupont")[0] === 401, 'app · recherche sans session refusée');
/* jefe de conductores y estado del vehículo: cada rol, en servidor */
foreach (['mohamed' => [false, false], 'recep' => [false, false], 'coordi' => [false, false], 'chofer' => [false, true], 'lidercoch' => [true, true]] as $w => [$crew, $veh]) {
    $b = app($w); ok($code === 200, "app · $w entra (flota)");
    [$c1, $t1] = $b->go("$C/app/api/crew"); ok(($c1 === 200) === $crew, "app · $w flota (jefe) → $c1");
    if ($crew) { ok(leaks($t1) === '' && !str_contains($t1, 'total') && !str_contains($t1, 'paid') && !str_contains($t1, 'email'), 'app · jefe: la vista de flota sin importes ni correos'); }
    ok(($b->go("$C/app/api/veh")[0] === 200) === $veh, "app · $w lee su vehículo");
    ok(($b->go("$C/app/api/veh", ['_json' => true, 'phase' => 'check', 'km' => 1000])[0] === 200) === $veh, "app · $w declara vehículo");
    ok(($b->go("$C/app/api/fleet")[0] === 200) === in_array($w, ['mohamed', 'recep', 'coordi'], true), "app · $w mapa de dirección (el jefe NO)");
    $cf = $b->go("$C/app/api/driver/fleet", ['_json' => true, 'id' => $uid('cal_users', 'chofer'), 'on' => true])[0]; db()->exec("UPDATE cal_users SET fleet=0 WHERE username='chofer'");
    ok(($cf !== 403) === ($w === 'mohamed'), "app · $w nombrar jefe → $cf");
    [, , $dd] = $b->go("$C/app/api/day?d=$day"); ok(in_array('crew', $dd['tabs'] ?? [], true) === $crew, "app · $w pestaña Flota solo el jefe");
    ok(!in_array('adm', $dd['tabs'] ?? [], true) || in_array($w, ['mohamed', 'recep'], true), "app · $w sin pestaña Admin");
}
db()->exec("UPDATE cal_users SET fleet=0 WHERE username='chofer'");
/* ficha de coches: solo dirección da de alta; solo dirección y el jefe los leen */
foreach (['mohamed' => [true, true], 'recep' => [false, false], 'coordi' => [false, false], 'chofer' => [false, false], 'lidercoch' => [false, true]] as $w => [$add, $list]) {
    $b = app($w);
    ok(($b->go("$C/app/api/car/add", ['_json' => true, 'plate' => 'A-1234-' . strlen($w), 'label' => 'Test'])[0] === 200) === $add, "app · $w alta de coche");
    ok(($b->go("$C/app/api/cars")[0] === 200) === $list, "app · $w lista de coches");
    ok(($b->go("$C/app/api/car/off", ['_json' => true, 'id' => 999])[0] === 200) === $add, "app · $w baja de coche");
}
$mo = q("SELECT * FROM cal_users WHERE username='mohamed'")->fetch(); $rc = q("SELECT * FROM cal_users WHERE username='recep.app'")->fetch(); ok(veh_car_add($mo, 'B-777-26', 'Dos')[0] === true && veh_car_add($rc, 'C-1-1', '')[0] === false && veh_set_fleet($rc, (int)$mo['id'], true)[0] === false, 'coches y jefe: recepción no, dirección sí');
$cars = veh_cars(); ok(count($cars) >= 2, 'coches dados de alta'); $c1 = $cars[0]['id']; $c2 = $cars[1]['id'];
$vz2 = q("SELECT * FROM cal_users WHERE username='vehdrv'")->fetch();
ok(veh_log($vz2, '', 'check', ['km' => 5000, 'car_id' => $c1])[0] === true && veh_log($vz2, '', 'check', ['km' => 100, 'car_id' => $c2]) === [true, ''], 'km se compara por coche, no por chófer');
ok(veh_log($vz2, '', 'check', ['km' => 4000, 'car_id' => $c1]) === [true, 'lower'] && veh_log($vz2, '', 'check', ['km' => 1, 'car_id' => 99999])[0] === false, 'km menor en el mismo coche se marca; coche inexistente se rechaza');
ok((int)veh_last((int)$vz2['id'])['car_id'] === $c1, 'sin elegir coche usa el último');
/* quien solo es chófer o jefe no entra en la administración ni ve calendarios ajenos */
foreach (['chofer', 'lidercoch'] as $w) { $b = new Nav; [$c, $t] = $b->go("$A/login", ['csrf' => $b->csrf("$A/login"), 'username' => $w, 'password' => PW]); ok(!str_contains((string)($b->go("$A/")[1] ?? ''), 'Réservations') , "admin web · $w sin acceso"); [$c2] = $b->go("$A/reservations"); ok($c2 !== 200, "admin web · $w no abre reservas ($c2)"); }
$b = web('lidercoch'); [$c, $t] = $b->go("$C/api/events?c=ac&from=$day&to=$day"); ok($c === 403 || !str_contains($t, 'SV-'), 'web · jefe sin calendario de alojamientos'); [$c, $t] = $b->go("$C/api/events?c=tr&from=$day&to=$day"); ok(leaks($t) === '' && !str_contains($t, $rT2), 'web · jefe en trayectos: solo lo suyo, sin importes');
foreach (['crew', 'veh'] as $p) ok((new Nav)->go("$C/app/api/$p")[0] === 401, "app · sin sesión · $p");
$b = new Nav; foreach (["day?d=$day", 'fleet', 'chat', 'inbox', 'sync'] as $p) ok($b->go("$C/app/api/$p")[0] === 401, "app · sin sesión · $p");

/* ---------- 3. Calendario web ---------- */
foreach (['mohamed' => ['tr', 'ex', 'ac'], 'recep' => ['tr', 'ex', 'ac'], 'coordi' => ['tr'], 'chofer' => ['tr']] as $w => $cals) {
    $b = web($w); ok($code === 302, "web · $w entra ($code)");
    foreach (['tr', 'ex', 'ac'] as $k) { [$c, $t] = $b->go("$C/api/events?c=$k&from=$day&to=$day"); if (!in_array($k, $cals, true)) ok($c === 403 || !str_contains($t, 'SV-'), "web · $w · $k → $c");
        if ($w !== 'mohamed') ok(leaks($t) === '' || ($w === 'chofer' && !str_contains($t, 'leakmail') && !str_contains($t, $rT2)), "web · $w · $k sin importes ni correos"); }
}

/* ---------- 3b. Dossier d'un service : étapes du chauffeur, photos privées, validation ---------- */
$im = imagecreatetruecolor(320, 240); imagefill($im, 0, 0, imagecolorallocate($im, 200, 180, 150)); imagestring($im, 5, 20, 100, 'MANIFESTE Dupont ' . mt_rand(), imagecolorallocate($im, 0, 0, 0)); ob_start(); imagejpeg($im, null, 80); $jpg = 'data:image/jpeg;base64,' . base64_encode(ob_get_clean());
$rT3 = $mk('transfer', $P, 'x'); q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', ["$rT3-out", 'Chofer', 'x', $now]);
foreach (veh_cars() as $vc) veh_km_fix(['id' => null, 'username' => 'test'], $vc['id'], '45000', '');   /* les essais précédents ont laissé des kilométrages d'exemple */
$ev = "$rT3-out"; $cn = 0; $do = function (Nav $b, string $act, array $x = [], ?string $e = null) use ($C, $ev, &$cn) { if ($act === 'odo_start' && !isset($x['car']) && function_exists('veh_cars') && ($vc = veh_cars())) $x['car'] = (int)$vc[0]['id'];   /* unión 188+190: con coches dados de alta, el contador se apunta a UN coche */ return $b->go("$C/app/api/task", ['_json' => true, 'ev' => $e ?? $ev, 'act' => $act, 'cid' => 'perms-test-' . ++$cn] + $x); };
$dr = app('chofer'); $ot = app('otro');
ok($do($ot, 'start')[0] === 403, 'dossier · un autre chauffeur ne commence pas le service');
ok($do($dr, 'manifest', ['img' => $jpg])[0] === 409, 'dossier · rien avant de commencer');
ok($do($dr, 'start')[0] === 200, 'dossier · le chauffeur commence');
ok($do($dr, 'odo_start', ['km' => '45000', 'img' => $jpg])[0] === 409, 'dossier · pas de compteur avant le manifeste');
ok($do($dr, 'odo_start')[0] === 409 && $do($dr, 'odo_end', ['km' => 'x'])[0] === 409, 'dossier · hors de son tour : « order », même s\'il manque des champs');
ok($do($dr, 'manifest')[0] === 400, 'dossier · pas de manifeste sans photo');
ok($do($dr, 'manifest', ['img' => $jpg])[0] === 200, 'dossier · manifeste');
ok($do($dr, 'car', ['checks' => array_fill_keys(['oil', 'battery', 'brakes', 'adblue', 'washer', 'tyres', 'lights'], 0)])[0] === 409, 'dossier · pas de voiture avant le compteur');
ok($do($dr, 'odo_start', ['km' => '45000', 'img' => $jpg])[0] === 200, 'dossier · compteur');
$ck0 = ['dv' => 3, 'checks' => array_fill_keys(['oil', 'battery', 'brakes', 'adblue', 'washer', 'tyres', 'lights'], 0)]; ok($do($dr, 'car', $ck0)[0] === 409, 'dossier · la voiture vient après la route');
ok($do($dr, 'expense', ['cat' => 'fuel', 'amount' => '61,50', 'img' => $jpg, 'text' => 'Plein Dupont'])[0] === 200, 'dossier · dépense');
ok($do($dr, 'send', ['tip' => '33'])[0] === 409, 'dossier · pas d\'envoi avant la fin');
ok($do($dr, 'arrive')[0] === 200 && $do($dr, 'odo_end', ['km' => '44000', 'img' => $jpg])[0] === 400, 'dossier · compteur final inférieur refusé');
ok($do($dr, 'odo_end', ['km' => '45040', 'img' => $jpg])[0] === 200 && $do($dr, 'send', ['tip' => '33'])[0] === 409 && $do($ot, 'car', $ck0)[0] === 403 && $do($dr, 'car', $ck0)[0] === 200, 'dossier · voiture, juste avant le paiement');
ok($do($dr, 'send', ['tip' => '33', 'cur' => 'EUR', 'stars' => 4])[0] === 200, 'dossier · envoyé');
ok($do($dr, 'comment', ['text' => 'après'])[0] === 409, 'dossier · plus rien après l\'envoi');
$fid = (int)q("SELECT file FROM app_rec WHERE ev=? AND kind='manifest'", [$ev])->fetch()['file']; ok($fid > 0 && q('SELECT COUNT(*) c FROM app_rec WHERE ev=?', [$ev])->fetch()['c'] >= 9, 'dossier · tout est enregistré');
$see = ['mohamed' => [200, 'full', 200, 200], 'recep' => [200, 'stage', 403, 403], 'coordi' => [200, 'stage', 403, 403], 'chofer' => [200, 'own', 200, 403], 'otro' => [403, '', 403, 403]];
foreach ($see as $w => [$c1, $lv, $c2, $c3]) { $b = app($w);
    [$c, $t, $d] = $b->go("$C/app/api/task?ev=$ev"); ok($c === $c1 && ($d['task']['level'] ?? '') === $lv, "dossier · $w → $c " . ($d['task']['level'] ?? ''));
    if ($lv !== 'full' && $lv !== 'own') ok(!str_contains($t, 'recs') && !str_contains($t, '6150') && !str_contains($t, 'Plein') && !str_contains($t, '3300'), "dossier · $w sans frais, pourboire ni photos");
    ok($b->go("$C/app/api/file?id=$fid")[0] === $c2, "dossier · $w photo du manifeste → $c2");
    ok($b->go("$C/app/api/reviews")[0] === $c3, "dossier · $w liste à valider → $c3");
    if ($w !== 'mohamed') { ok($do($b, 'ok')[0] === 403 && $do($b, 'back', ['text' => 'x'])[0] === 403, "dossier · $w ne valide ni ne renvoie"); }
    if ($w !== 'chofer') ok(in_array($do($b, 'comment', ['text' => 'intrus'])[0], [403, 409], true), "dossier · $w n'écrit pas dans le dossier");
}
ok(q("SELECT status FROM app_task WHERE ev=?", [$ev])->fetch()['status'] === 'sent' && !q("SELECT 1 FROM app_rec WHERE ev=? AND body='intrus'", [$ev])->fetch(), 'dossier · intact après les tentatives');
/* pièces d'identité : jamais pour le chauffeur (même les siennes), recepción, coordinación ni un autre chauffeur ; la direction, avec trace */
$cd = q("SELECT * FROM cal_users WHERE username='chofer'")->fetch(); $idf = app_file_put($cd, 'idc', $ev, $jpg); $wdf = app_file_put($cd, 'wed', $ev, $jpg);
foreach (['mohamed' => 200, 'recep' => 403, 'coordi' => 403, 'chofer' => 403, 'otro' => 403] as $w => $c2) foreach ([$idf, $wdf] as $f) { [$c, , ] = app($w)->go("$C/app/api/file?id=$f"); ok($c === $c2, "documents clients · $w → $c2"); }
ok((int)q("SELECT COUNT(*) c FROM audit WHERE action='doc_ouvert'")->fetch()['c'] >= 2, 'documents clients · chaque ouverture laisse une trace');
$b = app('mohamed'); $b->go("$C/app/api/file?id=$idf"); ok(q("SELECT COUNT(*) c FROM audit WHERE action='doc_ouvert' AND username LIKE '%mohamed%'")->fetch()['c'] >= 1, 'documents clients · la trace nomme la personne');
foreach (['lector', 'soloresa', 'nada', 'recep'] as $as) { [$c, $t] = admin($as)->go("$A/suivi/photo?id=$idf"); ok($c !== 200 && !str_contains($t, 'JFIF'), "documents clients · suivi · $as → $c"); }
ok(admin('jefe')->go("$A/suivi/photo?id=$idf")[0] === 200, 'documents clients · suivi · la direction les ouvre');
foreach (['lector', 'soloresa', 'nada', 'recep'] as $as) ok(admin($as)->go("$A/suivi", ['docs_couple' => '1', 'csrf' => 'x'])[0] !== 302 && nt_meta_get('docs_couple') !== '1', "documents clients · interrupteur couple · $as ne peut pas l'allumer");
$jj = admin('jefe'); $tk = $jj->csrf("$A/suivi"); ok($jj->go("$A/suivi", ['docs_couple' => '1', 'csrf' => 'mauvais'])[0] === 403 && nt_meta_get('docs_couple') !== '1', 'documents clients · interrupteur couple · sans jeton, non');
ok($jj->go("$A/suivi", ['docs_couple' => '1', 'csrf' => $tk])[0] === 302 && nt_meta_get('docs_couple') === '1', 'documents clients · interrupteur couple · la direction l\'allume'); nt_meta_set('docs_couple', '0');
$b = new Nav; ok($b->go("$C/app/api/task?ev=$ev")[0] === 401 && $b->go("$C/app/api/file?id=$fid")[0] === 401 && $b->go("$C/app/api/reviews")[0] === 401, 'dossier · sans session');
[, $t, $d] = app('chofer')->go("$C/app/api/task?ev=$ev"); ok(!str_contains($t, '"lat":3') && !isset($d['task']['flags']), 'dossier · le chauffeur ne reçoit ni positions ni signalements');
foreach (['lector', 'soloresa', 'nada', 'recep'] as $as) { $b = admin($as);
    foreach (['/suivi', "/suivi/api?ev=$ev", "/suivi/photo?id=$fid"] as $p) { [$c, $t] = $b->go($A . $p); ok($c !== 200 && !str_contains($t, 'Plein') && !str_contains($t, 'JFIF'), "suivi · $as · $p → $c"); }
    [$c] = $b->go("$A/suivi/api", ['_json' => true, 'ev' => $ev, 'act' => 'ok', 'csrf' => 'x']); ok($c !== 200, "suivi · $as ne valide pas"); }
$b = new Nav; foreach (['/suivi', "/suivi/api?ev=$ev", "/suivi/photo?id=$fid"] as $p) ok($b->go($A . $p)[0] !== 200, "suivi · sans session · $p");
$j = admin('jefe'); [$c, $t] = $j->go("$A/suivi"); ok($c === 200 && str_contains($t, $ev), 'suivi · la direction voit le dossier'); ok($j->go("$A/suivi/photo?id=$fid")[0] === 200, 'suivi · la direction voit la photo');
ok($j->go("$A/suivi/api", ['_json' => true, 'ev' => $ev, 'act' => 'ok', 'csrf' => 'x'])[0] === 403, 'suivi · pas de validation sans jeton');
preg_match('/"csrf":"([^"]+)"/', $t, $m); [$c] = $j->go("$A/suivi/api", ['_json' => true, 'ev' => $ev, 'act' => 'back', 'text' => 'Photo floue', 'csrf' => $m[1] ?? '']); ok($c === 200, "suivi · la direction renvoie ($c)");
ok($do($dr, 'photo', ['img' => $jpg])[0] === 200 && $do($dr, 'send')[0] === 200, 'dossier · le chauffeur complète et renvoie');
[$c] = app('mohamed')->go("$C/app/api/task", ['_json' => true, 'ev' => $ev, 'act' => 'ok']); ok($c === 200 && q('SELECT status FROM app_task WHERE ev=?', [$ev])->fetch()['status'] === 'ok', "dossier · la direction valide ($c)");
ok($j->go("$A/suivi/api", ['_json' => true, 'ev' => $ev, 'act' => 'back', 'text' => 'x', 'csrf' => $m[1] ?? ''])[0] === 409, 'dossier · validé : définitif');
[, , $rv] = app('mohamed')->go("$C/app/api/reviews"); ok(!in_array($ev, array_column($rv['tasks'] ?? [], 'ev'), true), 'dossier · validé : ya no sale en «À valider» (al volver a entrar tampoco)');
[, , $rv2] = app('mohamed')->go("$C/app/api/day"); ok(($rv2['review'] ?? -1) === count($rv['tasks'] ?? []), 'dossier · el contador de «À valider» coincide con la lista');
ok(app('chofer')->go("$C/app/api/start", ['_json' => true, 'ev' => "$rT-out"])[0] !== 200, 'ancien bouton « commencer » fermé aux chauffeurs');

/* ---------- 3b. Dirección rellena en lugar del chófer: solo dirección con edición, nunca otro rol ---------- */
$cu('direct2', 'boss', 'tr,ex,ac', 'edit'); $cu('dirlect', 'boss', 'tr,ex,ac', 'view');
$rT4 = $mk('transfer', $P, 'x'); q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', ["$rT4-out", 'Chofer', 'x', $now]); $e4 = "$rT4-out"; $chk0 = array_fill_keys(['oil', 'battery', 'brakes', 'adblue', 'washer', 'tyres', 'lights'], 0);
foreach (['recep' => 403, 'coordi' => 403, 'dirlect' => 403, 'otro' => 403, 'lidercoch' => 403] as $w => $c2) ok($do(app($w), 'start', [], $e4)[0] === $c2, "dirección por el chófer · $w no puede actuar → $c2");
ok(!q('SELECT 1 FROM app_task WHERE ev=?', [$e4])->fetch(), 'dirección por el chófer · los intentos ajenos no dejan nada');
$dm = app('mohamed'); ok($do($dm, 'start', [], $e4)[0] === 200 && q('SELECT who FROM app_task WHERE ev=?', [$e4])->fetch()['who'] === 'Chofer', 'dirección por el chófer · dirección empieza, a nombre del chófer asignado');
ok($do($dm, 'manifest', ['img' => $jpg], $e4)[0] === 200 && $do($dr, 'manifest', ['img' => $jpg], $e4)[0] === 409, 'dirección por el chófer · el chófer llega tarde a la misma etapa: 409, sin pisar');
ok($do($dm, 'odo_start', ['km' => '45100', 'img' => $jpg], $e4)[0] === 200 && $do($dm, 'car', ['checks' => $chk0], $e4)[0] === 200 && $do($dm, 'arrive', [], $e4)[0] === 200 && $do($dm, 'odo_end', ['km' => '45120', 'img' => $jpg], $e4)[0] === 200, 'dirección por el chófer · etapas hechas por dirección');
ok($do($dm, 'send', [], $e4)[0] === 200 && q('SELECT status,who FROM app_task WHERE ev=?', [$e4])->fetch()['status'] === 'sent', 'dirección por el chófer · enviado');
$lg = (string)q("SELECT GROUP_CONCAT(by_name) g FROM app_rec WHERE ev=? AND kind='manifest'", [$e4])->fetch()['g']; ok(str_contains($lg, 'Direction · Mohamed') && !str_contains($lg, 'Chofer'), 'dirección por el chófer · queda con el nombre de dirección');
ok($do(app('direct2'), 'ok', [], $e4)[0] === 200 && q('SELECT status FROM app_task WHERE ev=?', [$e4])->fetch()['status'] === 'ok', 'dirección por el chófer · valida otra persona de dirección');
$rT5 = $mk('transfer', $P, 'x'); q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', ["$rT5-out", 'Chofer', 'x', $now]); $e5 = "$rT5-out";
q("UPDATE bookings SET customer_name='Autre Martin' WHERE ref IN (?,?)", [$rT4, $rT5]);   // la recherche de plus bas cuente «Dupont»
foreach (['start', 'manifest'] as $a5) $do($dm, $a5, $a5 === 'manifest' ? ['img' => $jpg] : [], $e5); foreach (['odo_start' => ['km' => '45130', 'img' => $jpg], 'car' => ['checks' => $chk0], 'arrive' => [], 'odo_end' => ['km' => '45140', 'img' => $jpg], 'send' => []] as $a5 => $x5) $do($dm, $a5, $x5, $e5);
foreach (['recep', 'coordi', 'otro'] as $w) ok(in_array($do(app($w), 'ok', [], $e5)[0], [403], true), "dirección por el chófer · $w no valida");
ok($do($dm, 'ok', [], $e5)[0] === 200 && q('SELECT status FROM app_task WHERE ev=?', [$e5])->fetch()['status'] === 'ok' && q("SELECT 1 FROM app_rec WHERE ev=? AND kind='ok' AND data LIKE '%same%'", [$e5])->fetch(), 'dirección por el chófer · quien lo rellenó puede validar y queda señalado');

/* ---------- 3c. Kilométrage : jamais le chiffre attendu au chauffeur ---------- */
$car = veh_cars()[0]['id']; veh_km_fix(['id' => null, 'username' => 'test'], $car, '54000', 'relevé');
$rK = $mk('transfer', $P + ['km' => 20], 'x'); q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', ["$rK-out", 'Otro', 'x', $now]); $ek = "$rK-out";
q("UPDATE cal_users SET active=1 WHERE username='otro'"); $od = app('otro'); $k = fn(string $act, array $x = []) => $do($od, $act, $x, $ek);
ok($k('start')[0] === 200 && $k('manifest', ['img' => $jpg])[0] === 200, 'km · service commencé');
ok($k('odo_start', ['km' => '54100', 'img' => $jpg, 'car' => 0])[1] !== '' && str_contains($k('odo_start', ['km' => '54100', 'img' => $jpg, 'car' => 0])[1], 'car_pick'), 'km · la voiture est obligatoire');
[$c, $t] = $k('odo_start', ['km' => '53990', 'img' => $jpg, 'car' => $car]); ok($c !== 200 && str_contains($t, 'km_low') && !str_contains($t, '54000') && !str_contains($t, '54 000'), 'km · en dessous du dernier relevé : refusé, sans le chiffre');
[$c, $t] = $od->go("$C/app/api/veh", ['_json' => true, 'phase' => 'check', 'km' => 10, 'car_id' => $car, 'strict' => false]); ok($c === 400 && str_contains($t, 'km_low') && !str_contains($t, '54000'), 'km · saisie manuelle inférieure refusée aussi');
[$c, $t] = $k('odo_start', ['km' => '540100', 'img' => $jpg, 'car' => $car]); ok($c !== 200 && str_contains($t, 'km_check') && !str_contains($t, '54000'), 'km · grand écart : à confirmer');
[$c, $t] = $k('odo_start', ['km' => '54010', 'img' => $jpg, 'car' => $car]); ok($c === 200 && !str_contains($t, '54000') && !str_contains($t, 'km_no') && !str_contains($t, 'km_ask'), 'km · chiffre cohérent accepté, sans fuite');
ok($k('car', ['checks' => array_fill_keys(VEH_CHECKS, 0)])[0] === 200 && $k('arrive')[0] === 200, 'km · en route puis arrivé');
[$c, $t] = $k('odo_end', ['km' => '54015', 'img' => $jpg]); ok($c !== 200 && str_contains($t, 'km_short') && !str_contains($t, '54030'), 'km · moins que la distance du trajet : vérifier');
ok($k('odo_end', ['km' => '54015', 'img' => $jpg])[0] === 200, 'km · le même chiffre renvoyé passe');
ok(in_array('km_short', task_view(task_get($ek), 'full')['flags'], true) && !in_array('km_low', task_view(task_get($ek), 'full')['flags'], true), 'km · signalé à la direction');
[, $t] = $od->go("$C/app/api/task?ev=$ek"); ok(!str_contains($t, '"short"') && !str_contains($t, 'flags') && !str_contains($t, '540100') && !str_contains($t, '53990'), 'km · le chauffeur ne reçoit ni signalement ni essais refusés');
[, $t, $d] = $od->go("$C/app/api/veh"); ok(!array_filter($d['history'] ?? [], fn($r) => $r['km'] !== null), 'km · l\'historique du chauffeur ne contient aucun kilométrage');
ok(veh_floor($car) === 54015, 'km · la voiture retient 54 015');
veh_km_fix(['id' => null, 'username' => 'test'], $car, '999999', ''); veh_km_fix(['id' => null, 'username' => 'test'], $car, '54020', 'erreur');
ok(veh_floor($car) === 54020 && (int)q('SELECT COUNT(*) c FROM app_veh WHERE car_id=? AND km=999999', [$car])->fetch()['c'] === 1, 'km · correction de la direction, l\'ancien chiffre reste');
/* envoi arrivé après coup (sans réseau) : accepté et signalé */
$rL = $mk('transfer', $P, 'x'); q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', ["$rL-out", 'Otro', 'x', $now]); $ek = "$rL-out";
$k = fn(string $act, array $x = []) => $do($od, $act, $x, $ek);
$k('start'); $k('manifest', ['img' => $jpg]); ok($k('odo_start', ['km' => '100', 'img' => $jpg, 'car' => $car, 'ago' => 3600])[0] === 200 && in_array('km_low', task_view(task_get($ek), 'full')['flags'], true) && veh_floor($car) === 54020, 'km · hors réseau : accepté, signalé, sans abaisser le compteur');
/* voiture : dernier état relevé, proposé à la confirmation ; le chef des chauffeurs est prévenu d'un nouveau problème */
$car2 = veh_cars()[1]['id']; veh_km_fix(['id' => null, 'username' => 'test'], $car2, '60000', '');
$chief = (int)q("SELECT id FROM cal_users WHERE username='lidercoch'")->fetch()['id']; $nm = fn() => (int)q('SELECT COUNT(*) c FROM app_msg WHERE user_id=? AND dkey LIKE ?', [$chief, 'veh:%'])->fetch()['c']; $n0 = $nm();
$bad = array_fill_keys(VEH_CHECKS, 0); $bad['brakes'] = 2;
ok($od->go("$C/app/api/veh", ['_json' => true, 'phase' => 'check', 'car_id' => $car2, 'note' => 'Frein qui grince'] + $bad)[0] === 200 && $nm() === $n0 + 1, 'voiture · problème signalé au chef');
$od->go("$C/app/api/veh", ['_json' => true, 'phase' => 'check', 'car_id' => $car2, 'note' => 'Frein qui grince'] + $bad); ok($nm() === $n0 + 1, 'voiture · même problème confirmé : pas de nouvelle alerte');
ok((veh_state($car2)['checks']['brakes'] ?? 0) === 2, 'voiture · dernier état retenu');
[, $t, $d] = $od->go("$C/app/api/veh"); $cz = array_column($d['cars'] ?? [], null, 'id'); ok(($cz[$car2]['state']['checks']['brakes'] ?? 0) === 2 && !str_contains($t, '60000'), 'voiture · le chauffeur reçoit l\'état, pas le compteur');
[, , $d] = app('lidercoch')->go("$C/app/api/cars"); $cz = array_column($d['cars'] ?? [], null, 'id'); ok(($cz[$car2]['last']['brakes'] ?? 0) === 2 && ($cz[$car2]['last']['km'] ?? 0) === 60000, 'voiture · le chef voit état et kilométrage');
$rM = $mk('transfer', $P, 'x'); q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', ["$rM-out", 'Otro', 'x', $now]); $ek = "$rM-out";
$k = fn(string $act, array $x = []) => $do($od, $act, $x, $ek);
$k('start'); $k('manifest', ['img' => $jpg]); ok($k('odo_start', ['km' => '54150', 'img' => $jpg, 'car' => $car])[0] === 200, 'voiture · compteur pris sur la première');
[$c, $t] = $k('car', ['checks' => $bad, 'text' => 'Frein', 'car' => $car2]); ok($c !== 200 && str_contains($t, 'km_low') && !str_contains($t, '60000'), 'voiture · changer de voiture recompare le compteur');
veh_km_fix(['id' => null, 'username' => 'test'], $car2, '54000', '');
ok($k('car', ['checks' => $bad, 'text' => 'Frein', 'car' => $car2])[0] === 200 && (int)task_get($ek)['car_id'] === $car2, 'voiture · corrigée à l\'étape voiture');

/* pannes : une seule par point, réglée par le chef ou la direction seulement, jamais effacée */
$od->go("$C/app/api/veh", ['_json' => true, 'phase' => 'check', 'car_id' => $car2, 'note' => 'Frein'] + $bad);
ok(array_column(veh_faults($car2), 'item') === ['brakes'], 'panne · plusieurs déclarations, une seule panne ouverte');
foreach (['otro' => false, 'recep' => false, 'coordi' => false, 'lidercoch' => true] as $w => $y) { $b = $w === 'otro' ? $od : app($w); [$c] = $b->go("$C/app/api/car/fix", ['_json' => true, 'id' => $car2, 'item' => 'brakes']); ok(($c === 200) === $y, "panne · $w régler → $c"); }
ok(veh_faults($car2) === [] && veh_state($car2)['checks']['brakes'] === 0 && veh_fixed($car2)[0]['item'] === 'brakes' && (int)q('SELECT COUNT(*) c FROM app_veh WHERE car_id=? AND brakes=2', [$car2])->fetch()['c'] >= 3, 'panne · réglée : le point revient à bien, l\'historique reste');
[$c] = app('mohamed')->go("$C/app/api/car/fix", ['_json' => true, 'id' => $car2, 'item' => 'brakes']); ok($c === 409, 'panne · déjà réglée');
$od->go("$C/app/api/veh", ['_json' => true, 'phase' => 'check', 'car_id' => $car2, 'note' => 'Encore'] + $bad); ok(count(veh_faults($car2)) === 1, 'panne · un nouveau signalement la rouvre');
foreach (['recep' => false, 'jefe' => true] as $as => $y) { $x = admin($as); $x->go("$A/vehicules", ['csrf' => $x->csrf("$A/vehicules"), 'do' => 'fix', 'id' => $car2, 'item' => 'brakes']); ok((veh_faults($car2) === []) === $y, "admin · régler · $as"); }

/* chauffeur privé : les km de la réservation sont le maximum inclus, jamais un minimum à parcourir */
$rH = $mk('chauf', ['date' => $day, 'time' => '23:50', 'hours' => 4, 'dur' => '4h', 'km_incl' => 100, 'pax' => 2, 'pick' => ['name' => 'Riad', 'city' => 'Marrakech', 'lat' => 31.6, 'lng' => -8.0]], 'x'); q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', ["$rH-out", 'Otro', 'x', $now]); $ek = "$rH-out";
$k = fn(string $act, array $x = []) => $do($od, $act, $x, $ek); $km0 = veh_floor($car) + 10;
$k('start'); $k('manifest', ['img' => $jpg]); $k('odo_start', ['km' => (string)$km0, 'img' => $jpg, 'car' => $car]); $k('car', ['checks' => array_fill_keys(VEH_CHECKS, 0)]); $k('arrive');
ok((task_get($ek)['kind'] ?? '') === 'chauf' && $k('odo_end', ['km' => (string)($km0 - 1), 'img' => $jpg])[0] !== 200 && $k('odo_end', ['km' => (string)($km0 + 3), 'img' => $jpg])[0] === 200 && !in_array('km_short', task_view(task_get($ek), 'full')['flags'], true), 'km · chauffeur privé : moins que les km inclus passe sans avis, moins qu\'au départ non');
q('DELETE FROM bookings WHERE ref=?', [$rH]);   // ne pas peser sur la recherche, plus bas


foreach (['jefe' => true, 'recep' => false, 'lector' => false] as $as => $y) { [$c, $t] = admin($as)->go("$A/vehicules"); ok(($c === 200 && str_contains($t, 'Corriger le kilométrage') && str_contains($t, 'refusé')) === $y, "admin · fiche voiture · $as → $c"); }
$j2 = admin('jefe'); $j2->go("$A/vehicules", ['csrf' => $j2->csrf("$A/vehicules"), 'do' => 'km', 'id' => $car, 'km' => '54 100', 'why' => 'x']); ok(veh_floor($car) === 54100, 'admin · correction enregistrée');
$rx = admin('recep'); $rx->go("$A/vehicules", ['csrf' => 'x', 'do' => 'km', 'id' => $car, 'km' => '1']); ok(veh_floor($car) === 54100, 'admin · recepción no corrige');

/* ---------- 4. Cruces ---------- */
$n1 = web('mohamed'); app('chofer', $n1); [, , $d] = $n1->go("$C/app/api/day?d=$day"); ok(($d['role'] ?? '') === 'driver', 'navegador compartido: la app pasa a quien acaba de entrar');
$n1 = new Nav; $k = $n1->csrf("$C/login"); app('mohamed', $n1); $n1->go("$C/login", ['csrf' => $k, 'username' => 'coordi', 'password' => PW]);   // la página de entrada seguía abierta en otra pestaña
 [, , $d] = $n1->go("$C/app/api/day?d=$day"); ok(($d['me']['name'] ?? '') === 'Coordi', 'navegador compartido: entrar en la web cierra la app de la persona anterior');

$ch = $uid('cal_users', 'chofer'); $boss = q('SELECT * FROM cal_users WHERE id=?', [$uid('cal_users', 'mohamed')])->fetch();
q('INSERT INTO app_msg (user_id,dkey,ev,kind,title,body,created_at) VALUES (?,?,?,?,?,?,?)', [$ch, 'prueba', "$rT-out", 'assign', 'x', 'Marca Dupont', $now]);
tc_assign($boss, "$rT-out", 'Otro'); ok(!q('SELECT 1 FROM app_msg WHERE user_id=? AND body=?', [$ch, 'Marca Dupont'])->fetch(), 'reasignado: los avisos del servicio desaparecen para el chófer anterior');
$b = app('chofer'); [, $t] = $b->go("$C/app/api/day?d=$day"); ok(!str_contains($t, $rT), 'reasignado: el chófer anterior deja de ver el servicio');

$a = app('recep'); $w = web('recep'); $x = admin('recep'); $jefe = admin('jefe'); $id = $uid('users', 'recep');
$post = fn(array $f) => $jefe->go("$A/users/a/$id", $f + ['csrf' => $jefe->csrf("$A/users/a/$id")]);
$alive = fn() => [$a->go("$C/app/api/day?d=$day")[0], $w->go("$C/api/events?c=tr&from=$day&to=$day")[0], $x->go("$A/contenu")[0]];
ok($alive() === [200, 200, 200], 'recepción activa en los tres sitios: ' . implode(',', $alive()));
$post(['do' => 'toggle']); $r = $alive(); ok($r[0] === 401 && $r[1] === 401 && $r[2] !== 200, 'desactivada en la administración: fuera de los tres sitios al instante ' . implode(',', $r));
app('recep'); ok($code !== 200, 'desactivada: la app no la deja entrar'); app('recep.app'); ok($code !== 200, 'desactivada: tampoco con .app');
$post(['do' => 'toggle']); $a = app('recep'); $w = web('recep'); $x = admin('recep'); ok($alive() === [200, 200, 200], 'reactivada: vuelve a entrar');
q("UPDATE cal_users SET active=1 WHERE username='recep.app'");
$post(['do' => 'role', 'role' => 'viewer']); $r = $alive(); ok($r[0] === 401 && $r[1] === 401, 'pasa a lectura: pierde el acceso de la app ' . implode(',', $r));
ok($x->go("$A/reservations")[0] !== 200 && $x->go("$A/stats")[0] !== 200, 'pasa a lectura: empieza sin ninguna sección');
$post(['do' => 'role', 'role' => 'reception']); $a = app('recep'); $w = web('recep'); $x = admin('recep');
$post(['do' => 'setpw', 'password' => 'otra-clave-22']); $r = $alive(); ok($r[0] === 401 && $r[1] === 401 && $r[2] !== 200, 'clave cambiada: se cierran sus sesiones abiertas ' . implode(',', $r));
app('recep', null, 'otra-clave-22'); ok($code === 200, 'clave nueva válida en la app'); web('recep', null, 'otra-clave-22'); ok($code === 302, 'clave nueva válida en el calendario'); app('recep'); ok($code !== 200, 'clave antigua rechazada');
$b = app('chofer'); $jefe->go("$A/users/c/$ch", ['do' => 'toggle', 'csrf' => $jefe->csrf("$A/users/c/$ch")]); ok($b->go("$C/app/api/day?d=$day")[0] === 401, 'chófer desactivado: fuera al instante');

$vz = q("SELECT * FROM cal_users WHERE username='vehdrv'")->fetch();
/* --- vehículo: solo añadir, solo el chófer sobre sí mismo --- */
ok(veh_log($vz, '', 'check', ['km' => 1000, 'oil' => 0])[0] === true && veh_log($boss, '', 'check', ['km' => 1])[0] === false, 'vehículo: solo un chófer declara');
ok(veh_log($vz, '', 'start', [])[0] === false && veh_log($vz, '', 'end', ['km' => -3])[0] === false && veh_log($vz, '', 'check', ['oil' => 5])[0] === false && veh_log($vz, '', 'check', ['km' => 'abc'])[0] === false, 'vehículo: km obligatorio al empezar/acabar y valores válidos');
ok(veh_log($vz, 'zzz-no', 'check', ['km' => 5])[0] === false, 'vehículo: no sobre un servicio ajeno o inexistente');
ok(veh_log($vz, '', 'check', ['km' => 900]) === [true, 'lower'], 'vehículo: km menor se registra y queda señalado');
ok(veh_log($vz, '', 'check', ['km' => 1200, 'km_photo' => '../x'])[0] === false && veh_log($vz, '', 'check', ['km' => 1200, 'km_photo' => '42'])[0] === true, 'vehículo: foto solo por id numérico');
ok(count(veh_history((int)$vz["id"])) >= 3 && veh_fleet_view($vz) === [] && veh_set_fleet($vz, (int)$vz['id'], true)[0] === false, 'vehículo: historial acumulado; sin jefe no hay vista de flota ni autonombramiento');
ok(veh_set_fleet($boss, (int)$vz['id'], true)[0] === true && app_is_fleet(q('SELECT * FROM cal_users WHERE id=?', [$vz['id']])->fetch()) && !app_is_fleet($boss), 'jefe: lo nombra la dirección y solo un chófer puede serlo');
veh_set_fleet($boss, (int)$vz['id'], false);
/* ---------- Clave corta (menos de 10): no abre nada, ni en la app ni en la web ---------- */
$cu('corta', 'driver'); q("UPDATE cal_users SET pass_hash=? WHERE username='corta'", [pw_hash('1234')]);
$w1 = new Nav; $r = $w1->go("$C/app/api/login", ['_json' => true, 'username' => 'corta', 'password' => '1234', 'keep' => true]);
ok($r[0] === 401 && ($r[2]['error'] ?? '') === 'weak', 'clave corta: la app no entra (weak)');
foreach (['day', 'sync', 'bank', 'fleet'] as $ep) ok($w1->go("$C/app/api/$ep")[0] === 401, "clave corta: /app/api/$ep negado (401)");
$w4 = new Nav; $r = $w4->go("$C/login", ['csrf' => $w4->csrf("$C/login"), 'username' => 'corta', 'password' => '1234']);
ok(str_contains($r[1], 'trop courte') && $w4->go("$C/api/events?c=tr&from=$day&to=$day")[0] === 401, 'clave corta: la web tampoco abre sesión y avisa');
q("UPDATE cal_users SET pass_hash=? WHERE username='corta'", [pw_hash('clave-larga-ok-1')]);
$w5 = new Nav; $r = $w5->go("$C/app/api/login", ['_json' => true, 'username' => 'corta', 'password' => 'clave-larga-ok-1', 'keep' => true]); ok($r[0] === 200 && $w5->go("$C/app/api/day")[0] === 200, 'clave de 10 o más: entra');
q("DELETE FROM cal_users WHERE username='corta'");
$w5 = web('coordi'); $r = $w5->go("$C/password", ['csrf' => $w5->csrf("$C/password"), 'cur' => PW, 'new' => 'corta2', 'rep' => 'corta2']); ok(str_contains($r[1], 'class="er"') && !str_contains($r[1], 'class="ok"'), 'la web rechaza una clave nueva de menos de 10');

/* ---------- Un chófer no cambia su contraseña: la pide a la administración ---------- */
$cu('pide', 'driver'); $cu('jefa', 'driver'); q("UPDATE cal_users SET fleet=1 WHERE username='jefa'");
$row = fn(string $u) => q('SELECT * FROM cal_users WHERE username=?', [$u])->fetch(); $av = fn() => (int)q("SELECT COUNT(*) c FROM app_msg WHERE kind='pwreq'")->fetch()['c'];
foreach (['pide', 'jefa'] as $w) {
    $h0 = $row($w)['pass_hash']; $b = web($w); [, $t] = $b->go("$C/password"); $tk = $b->csrf("$C/password");
    ok(!str_contains($t, 'type="password"') && !str_contains($t, 'name="new"'), "contraseña · $w: la web no ofrece cambiarla");
    $b->go("$C/password", ['csrf' => 'malo', 'cur' => PW, 'new' => 'otra-clave-larga-9', 'rep' => 'otra-clave-larga-9']); ok($row($w)['pw_req'] === '', "contraseña · $w: sin csrf no se pide");
    $b->go("$C/password", ['csrf' => $tk, 'cur' => PW, 'new' => 'otra-clave-larga-9', 'rep' => 'otra-clave-larga-9']);
    ok($row($w)['pass_hash'] === $h0, "contraseña · $w: el envío directo no la cambia"); ok($row($w)['pw_req'] !== '', "contraseña · $w: petición registrada desde la web");
}
q("UPDATE cal_users SET pw_req='' WHERE username IN ('pide','jefa')"); q("DELETE FROM app_msg WHERE kind='pwreq'");
foreach (['mohamed', 'recep', 'coordi'] as $w) ok(app($w, null, $w === 'recep' ? 'otra-clave-22' : PW)->go("$C/app/api/pw/ask", ['_json' => true])[0] === 403, "contraseña · $w no usa la petición de chófer");
ok((new Nav)->go("$C/app/api/pw/ask", ['_json' => true])[0] === 401 && $av() === 0, 'contraseña · sin sesión no se pide');
$b = app('pide'); [, , $d] = $b->go("$C/app/api/day?d=$day"); ok(($d['me']['pwreq'] ?? null) === false, 'contraseña · la app parte sin petición');
ok($b->go("$C/app/api/pw/ask", ['_json' => true, 'id' => (int)$row('jefa')['id']])[0] === 200 && $row('pide')['pw_req'] !== '' && $row('jefa')['pw_req'] === '', 'contraseña · cada chófer pide solo la suya');
$n1 = $av(); $b->go("$C/app/api/pw/ask", ['_json' => true]); ok($n1 > 0 && $av() === $n1, "contraseña · dirección avisada una sola vez ($n1)");
ok(!q("SELECT 1 FROM app_msg m JOIN cal_users c ON c.id=m.user_id WHERE m.kind='pwreq' AND c.role<>'boss'")->fetch(), 'contraseña · el aviso solo llega a dirección');
[, , $d] = $b->go("$C/app/api/day?d=$day"); ok(($d['me']['pwreq'] ?? null) === true, 'contraseña · la app muestra la petición enviada');
foreach (['mohamed' => true, 'coordi' => null, 'pide' => null] as $w => $y) { [, , $d] = ($w === 'pide' ? $b : app($w))->go("$C/app/api/day?d=$day"); $p = null; foreach ($d['drivers'] ?? [] as $x) if ((int)$x['id'] === (int)$row('pide')['id']) $p = $x['pwreq'] ?? null; ok($p === $y, "contraseña · $w " . ($y ? 've' : 'no recibe') . ' la petición en la app'); }
$pid = (int)$row('pide')['id']; $j = admin('jefe'); [, $t] = $j->go("$A/users/c/$pid"); ok(str_contains($t, 'Demande un nouveau mot de passe'), 'contraseña · la ficha en Équipe lo señala');
$np = 'nueva-clave-del-jefe-7'; $j->go("$A/users/c/$pid", ['do' => 'setpw', 'csrf' => $j->csrf("$A/users/c/$pid"), 'password' => $np]);
ok($row('pide')['pw_req'] === '' && $b->go("$C/app/api/day?d=$day")[0] === 401, 'contraseña · al cambiarla dirección, petición cerrada y sesiones fuera');
app('pide'); ok($code !== 200, 'contraseña · la antigua ya no entra'); app('pide', null, $np); ok($code === 200, 'contraseña · la nueva entra');
q("DELETE FROM cal_users WHERE username IN ('pide','jefa')");

/* ---------- Campañas promo: papelera y borrado definitivo, solo dirección, comprobado en el servidor ---------- */
q("INSERT INTO promo_campaigns (name,list_id,type,value,scope,active,unlimited,partner,comm_bp,created_at) VALUES ('Camp Papelera',0,'pct',10,'transfer',1,1,'Zoe',1000,'2026-12-01')");
$cid = (int)q("SELECT id FROM promo_campaigns WHERE name='Camp Papelera'")->fetch()['id'];
q("INSERT INTO promo_codes (campaign_id,code,created_at) VALUES (?,?,?)", [$cid, 'PAPELERA2345', '2026-12-01']);
q("UPDATE bookings SET promo_code='PAPELERA2345', promo_c=1000 WHERE ref=?", [$rT2]);
$tr = fn() => q('SELECT trashed_at FROM promo_campaigns WHERE id=?', [$cid])->fetch()['trashed_at'];
[$rep0] = amb_report(); $zoe0 = array_values(array_filter($rep0, fn($r) => $r['name'] === 'Zoe'))[0] ?? null;
foreach (['recep', 'lector', 'soloresa', 'nada'] as $as) {
    $nv = admin($as); $tok = $nv->csrf("$A/promos/c/$cid");
    foreach (['trash', 'purge', 'restore'] as $do) $nv->go("$A/promos/c/$cid", ['do' => $do, 'confirm' => 'SUPPRIMER', 'csrf' => $tok]);
    ok($tr() === null && (int)q('SELECT COUNT(*) c FROM promo_campaigns WHERE id=?', [$cid])->fetch()['c'] === 1, "campaña · $as no puede borrar (servidor)");
    [, $pg] = $nv->go("$A/promos/c/$cid"); ok(!str_contains($pg, 'value="trash"'), "campaña · $as no ve el botón");
}
[, $pg] = admin('recep')->go("$A/promos"); ok(!str_contains($pg, 'value="trash"'), 'lista de campañas · recepción sin botón Supprimer');
[, $pg] = admin('gestor')->go("$A/promos"); ok(str_contains($pg, 'value="trash"'), 'lista de campañas · gestor con botón Supprimer');
$jb = admin('gestor'); $tok = $jb->csrf("$A/promos/c/$cid");
$jb->go("$A/promos/c/$cid", ['do' => 'trash', 'csrf' => $tok]);
ok($tr() !== null, 'campaña · gestor la manda a la papelera');
ok(promo_find('PAPELERA2345') === null, 'papelera: el código deja de valer');
[, $pg] = $jb->go("$A/promos/corbeille"); ok(str_contains($pg, 'Camp Papelera'), 'la papelera la lista');
[, $pg] = $jb->go("$A/promos"); ok(!str_contains($pg, 'Camp Papelera'), 'ya no sale entre las campañas');
$jb->go("$A/promos/c/$cid", ['do' => 'restore', 'csrf' => $tok]); ok($tr() === null && promo_find('PAPELERA2345') !== null, 'restaurar: el código vuelve a valer');
$jb->go("$A/promos/c/$cid", ['do' => 'purge', 'confirm' => 'SUPPRIMER', 'csrf' => $tok]); ok((int)q('SELECT COUNT(*) c FROM promo_campaigns WHERE id=?', [$cid])->fetch()['c'] === 1, 'no se borra del todo sin pasar por la papelera');
$jb->go("$A/promos/c/$cid", ['do' => 'trash', 'csrf' => $tok]);
$jb->go("$A/promos/c/$cid", ['do' => 'purge', 'confirm' => 'x', 'csrf' => $tok]); ok((int)q('SELECT COUNT(*) c FROM promo_campaigns WHERE id=?', [$cid])->fetch()['c'] === 1, 'sin escribir SUPPRIMER no se borra');
$jb->go("$A/promos/c/$cid", ['do' => 'purge', 'confirm' => 'SUPPRIMER', 'csrf' => $tok]);
ok((int)q('SELECT COUNT(*) c FROM promo_campaigns WHERE id=?', [$cid])->fetch()['c'] === 0 && (int)q('SELECT COUNT(*) c FROM promo_codes WHERE campaign_id=?', [$cid])->fetch()['c'] === 0, 'borrado definitivo: campaña y códigos fuera');
ok(promo_find('PAPELERA2345') === null && promo_custom_error('PAPELERA2345') !== '', 'el código no vale ni se puede reutilizar');
[$rep1] = amb_report(); $zoe1 = array_values(array_filter($rep1, fn($r) => $r['name'] === 'Zoe'))[0] ?? null;
ok($zoe0 !== null && $zoe1 !== null && $zoe0['n'] === $zoe1['n'] && $zoe0['comm_c'] === $zoe1['comm_c'] && $zoe0['saved_c'] === $zoe1['saved_c'], 'ambassadeurs: importes y comisión idénticos tras borrar');
ok((int)q('SELECT COUNT(*) c FROM bookings WHERE ref=? AND promo_c=1000', [$rT2])->fetch()['c'] === 1, 'la reserva conserva su descuento');
/* ---------- Recherche de l'administration ---------- */
$ref = $rT;
$res = ['jefe' => true, 'gestor' => true, 'lector' => true, 'soloresa' => true, 'nada' => false, 'recep' => false];
foreach ($res as $u => $canResa) {
    $nv = admin($u);
    [$c, $b] = $nv->go("$A/recherche?q=Dupont");
    $sees = str_contains($b, '/reservations/' . $ref);
    ok($c === 200 && $sees === $canResa, "recherche $u : réservations " . ($canResa ? 'visibles' : 'invisibles') . " (code $c)");
    [$c, $b] = $nv->go("$A/recherche?q=$ref");
    ok($canResa ? $c === 303 : !str_contains($b, '/reservations/' . $ref) && $c !== 303, "recherche $u : référence exacte " . ($canResa ? 'ouvre' : 'ne fuit pas'));
    ok(leaks($b) === '' || $canResa, "recherche $u : aucune fuite montant/mail");
}
foreach ([['recep', 'statist', '/stats'], ['recep', 'factures', '/bureaucratie'], ['nada', 'villa', '/contenu'], ['gestor', 'utilisateurs', '/users'], ['lector', 'logs', '/log'], ['jefe', 'statist', '/stats']] as [$u, $w, $h]) {
    [$c, $b] = admin($u)->go("$A/recherche?q=" . rawurlencode($w)); $row = str_contains($b, 'class="sr-r" href="' . $h . '"');
    ok($row === ($u === 'jefe'), "recherche $u « $w » : page $h " . ($u === 'jefe' ? 'proposée' : 'absente'));
}
/* coches: sección del admin y muñequito, solo dirección */
foreach (['jefe' => true, 'gestor' => false, 'lector' => false, 'soloresa' => false, 'nada' => false, 'recep' => false] as $as => $y) {
    $b = admin($as); [$c, $html] = $b->go("$A/vehicules"); ok(($c === 200) === $y, "admin · $as sección Véhicules → $c");
    [, $home] = $b->go("$A/account"); ok(str_contains($home, 'href="/vehicules"') === $y, "admin · $as enlace Véhicules en el menú");
    $tk = $b->csrf("$A/account"); $b->go("$A/vehicules", ['do' => 'add', 'csrf' => $tk, 'plate' => 'Z-' . strtoupper($as), 'label' => 'Prueba', 'emoji' => '🦊']);
    ok((bool)q('SELECT 1 FROM app_car WHERE plate=?', ['Z-' . strtoupper($as)])->fetch() === $y, "admin · $as alta de coche");
}
$zid = (int)q("SELECT id FROM app_car WHERE plate='Z-JEFE'")->fetch()['id']; $car = fn() => q('SELECT * FROM app_car WHERE id=?', [$zid])->fetch();
$b = admin('jefe'); $tk = $b->csrf("$A/vehicules");
$b->go("$A/vehicules", ['do' => 'save', 'id' => $zid, 'csrf' => 'malo', 'plate' => 'Z-JEFE', 'label' => 'X', 'emoji' => '🐪']); ok($car()['emoji'] === '🦊', 'admin · sin csrf no cambia');
$b->go("$A/vehicules", ['do' => 'save', 'id' => $zid, 'csrf' => $tk, 'plate' => 'Z-JEFE', 'label' => 'Vito', 'emoji' => '<b>']); ok($car()['emoji'] === '🦊', 'admin · muñequito fuera de la lista rechazado');
$b->go("$A/vehicules", ['do' => 'save', 'id' => $zid, 'csrf' => $tk, 'plate' => 'Z-NUEVA', 'label' => 'Vito', 'emoji' => '🐪']); ok($car()['emoji'] === '🐪' && $car()['plate'] === 'Z-NUEVA' && $car()['label'] === 'Vito', 'admin · cambiar nombre, matrícula y muñequito');
foreach (['mohamed' => true, 'recep.app' => false, 'coordi' => false, 'chofer' => false, 'lidercoch' => false] as $w => $y) { $x = app($w); ok(($x->go("$C/app/api/car/emoji", ['_json' => true, 'id' => $zid, 'emoji' => '🦁'])[0] === 200) === $y, "app · $w cambiar muñequito"); }
[, , $d] = app('lidercoch')->go("$C/app/api/cars"); ok(in_array('🦁', array_column($d['cars'] ?? [], 'emoji'), true), 'app · el jefe ve el muñequito');
$b = admin('jefe'); $b->go("$A/vehicules", ['do' => 'off', 'id' => $zid, 'csrf' => $b->csrf("$A/vehicules")]); ok((int)$car()['active'] === 0, 'admin · retirar desactiva, no borra');

/* ---------- Cuentas: solo propietarios, en el admin. La app (dirección incluida) no gestiona cuentas (28-dic) ---------- */
foreach (['chofer', 'recep.app'] as $un0) q("UPDATE cal_users SET pass_hash=?, active=1 WHERE username=?", [pw_hash(PW), $un0]);
$cu('dir2', 'boss', 'tr,ex,ac', 'edit'); $cu('coord2', 'coord', 'tr', 'edit'); $cu('victima', 'driver'); $cu('badr', 'boss', 'tr,ex,ac', 'edit'); $cu('bajo', 'driver');
$vid = $uid('cal_users', 'victima'); $pwOf = fn(string $un) => (string)q('SELECT pass_hash FROM cal_users WHERE username=?', [$un])->fetch()['pass_hash'];
$kindOf = fn(string $un) => (string)q('SELECT role FROM cal_users WHERE username=?', [$un])->fetch()['role'];
$j = fn(Nav $n, string $ep, array $x) => $n->go("$C/app/api/$ep", ['_json' => true] + $x);
$moh = $uid('cal_users', 'mohamed'); $badr = $uid('cal_users', 'badr'); $dir2 = $uid('cal_users', 'dir2'); $d2 = app('dir2');
$hv = $pwOf('victima'); $h0 = $pwOf('mohamed');
foreach (['dir2' => 'dirección', 'mohamed' => 'propiedad en la app', 'coord2' => 'coordinación', 'chofer' => 'chófer', 'recep.app' => 'recepción'] as $w => $lbl) { $n2 = app($w);
    foreach ([['team/pw', ['password' => 'otra-clave-99']], ['team/del', []], ['team/rank', ['rank' => 'coord']]] as [$ep, $x])
        ok($j($n2, $ep, ['id' => $vid] + $x)[0] >= 400 && $pwOf('victima') === $hv && $kindOf('victima') === 'driver' && (int)q('SELECT active FROM cal_users WHERE id=?', [$vid])->fetch()['active'] === 1, "$lbl: la app no gestiona cuentas ($ep)");
    [, , $dd] = $n2->go("$C/app/api/day?d=$day"); ok(!isset($dd['accts']), "$lbl: la app no recibe lista de cuentas");
}
ok($pwOf('mohamed') === $h0, 'propiedad intacta');
ok($j($d2, 'driver/create', ['name' => 'Nuevo Chofer', 'username' => 'nuevochofer', 'password' => 'clave-larga-ok-1', 'role' => 'boss'])[0] === 200 && $kindOf('nuevochofer') === 'driver', 'dirección crea chóferes (aunque pida otro rango, solo se crea un chófer)');
ok(!q("SELECT 1 FROM users WHERE username='nuevochofer'")->fetch(), 'dirección no crea cuentas de la administración');
/* administración: solo propietario en Équipe */
foreach (['gestor', 'lector', 'recep'] as $as) { $nb = admin($as); ok($nb->go("$A/users")[0] === 403 && $nb->go("$A/users/new")[0] === 403, "admin · $as no abre Équipe"); }
$ob = admin('jefe'); ok($ob->go("$A/users")[0] === 200, 'admin · propietario abre Équipe');
$ob->go("$A/users/c/" . $uid('cal_users', 'otro'), ['do' => 'del', 'csrf' => $ob->csrf("$A/users/c/" . $uid('cal_users', 'otro'))]);
$orow = q("SELECT * FROM cal_users WHERE username='otro'")->fetch(); ok($orow && (int)$orow['active'] === 0 && $orow['removed_at'] !== '', 'admin · «retirar» del propietario conserva la fila');
q("UPDATE cal_users SET active=1, removed_at='' WHERE username='otro'");
/* rangos: solo el propietario (en Équipe) */
$ob->go("$A/users/c/$vid", ['do' => 'rank', 'rank' => 'coord', 'csrf' => $ob->csrf("$A/users/c/$vid")]); ok($kindOf('victima') === 'coord', 'admin · el propietario cambia el rango de un chófer');
$ob->go("$A/users/c/$moh", ['do' => 'rank', 'rank' => 'driver', 'csrf' => $ob->csrf("$A/users/c/$moh")]); ok($kindOf('mohamed') === 'boss', 'admin · la propiedad no se baja por este selector');
q("UPDATE cal_users SET role='driver' WHERE username='victima'");
/* recepción → coordinación (Khadija): mismo usuario e historial, ningún permiso de recepción, sesiones cortadas */
$adm('khad', 'reception'); $cu('khad.app', 'boss', 'tr,ex,ac', 'edit'); q("UPDATE users SET pass_hash=? WHERE username='khad'", [pw_hash(PW)]);
$kw = admin('khad'); $ka = app('khad'); ok($code === 200 && $ka->go("$C/app/api/admin/link", ['_json' => true])[0] === 200 && $kw->go("$A/contenu")[0] === 200, 'recepción previa: entra en admin y app');
$kid = $uid('users', 'khad'); $gb = admin('gestor'); [$cg] = $gb->go("$A/users/a/$kid", ['do' => 'rank', 'rank' => 'coord', 'csrf' => 'x']); ok($cg === 403 && $kindOf('khad.app') === 'boss', 'gestor no cambia rangos');
$ob = admin('jefe'); $ob->go("$A/users/a/$kid", ['do' => 'rank', 'rank' => 'coord', 'csrf' => $ob->csrf("$A/users/a/$kid")]);
ok(q("SELECT 1 FROM cal_users WHERE username='khad' AND role='coord'")->fetch() && !q("SELECT 1 FROM cal_users WHERE username='khad.app'")->fetch(), 'Khadija: la cuenta pasa a coordinación conservando el usuario');
ok($kw->go("$A/contenu")[0] !== 200 && $ka->go("$C/app/api/day?d=$day")[0] === 401, 'Khadija: sesiones de admin y app cortadas');
ok(!q("SELECT 1 FROM users WHERE username='khad' AND active=1")->fetch() && !q("SELECT 1 FROM users WHERE role='reception' AND username LIKE 'khad%' AND active=1")->fetch(), 'Khadija: sin cuenta de recepción activa');
$kw = admin('khad'); ok($kw->go("$A/contenu")[0] !== 200 && $kw->go("$A/users")[0] !== 200, 'Khadija: no entra al admin');
$ka = app('khad'); ok($code === 200, 'Khadija entra por la app con el mismo usuario'); [, , $kd] = $ka->go("$C/app/api/day?d=$day");
ok(($kd['role'] ?? '') !== 'driver' && $ka->go("$C/app/api/admin/link", ['_json' => true])[0] === 403 && $ka->go("$C/app/api/driver/create", ['_json' => true, 'name' => 'Xx Yy', 'username' => 'xxyy', 'password' => 'clave-larga-ok-1'])[0] === 403 && empty($kd['accts']) && empty($kd['admin_url']), 'Khadija coordinación: sin enlace al admin, sin gestión de cuentas');
foreach (['/contenu', '/reservations', '/users'] as $pg) ok(admin('khad')->go($A . $pg)[0] !== 200, "Khadija coordinación: $pg cerrado");
/* Khadija (coordinación): calendarios de trayectos, logements y excursiones, asignar y confirmar check-in/out; nada más (27-dic) */
$kh = q("SELECT * FROM cal_users WHERE username='khad'")->fetch(); ok($kh && $kh['role'] === 'coord' && (int)$kh['cico'] === 1 && $kh['cals'] === 'tr,ex,ac' && $kh['level'] === 'edit', 'Khadija: coordinación con los tres calendarios, asignar y confirmar check-in/out');
$ka = app('khad'); [, $kt, $kd] = $ka->go("$C/app/api/day?d=$day"); $kref = implode(' ', array_column($kd['services'] ?? [], 'id'));
ok(!empty($kd['cico']) && str_contains($kref, $rA) && str_contains($kref, $rT) && str_contains($kref, $rE) && leaks($kt) === '', 'Khadija: ve trayectos, logements y excursiones, sin importes ni correos');
ok($j($ka, 'assign', ['ev' => "$rT2-out", 'd' => $day, 'who' => 'Chofer'])[0] === 200, 'Khadija: asigna chóferes');
ok($j($ka, 'cico', ['ev' => "$rT-out", 'd' => $day])[0] === 409 && $j($ka, 'cico', ['ev' => $rE, 'd' => $day])[0] === 409, 'Khadija: «confirmar» no vale para trayectos ni excursiones');
ok($j($ka, 'cico', ['ev' => $rA, 'd' => $day])[0] === 200, 'Khadija confirma un check-in');
$sv = q('SELECT * FROM app_svc WHERE ev=?', [$rA])->fetch(); ok($sv && $sv['state'] === 'done' && $sv['end_how'] === 'cico' && $sv['by_user'] === 'khad' && $sv['ended_at'] !== null, 'check-in confirmado: guarda su nombre y la hora');
ok($j($ka, 'cico', ['ev' => $rA, 'd' => $day])[0] === 409, 'ya confirmado: no se repite');
ok(q("SELECT 1 FROM audit WHERE action='app_cico'")->fetch() !== false, 'confirmación en el registro de actividad');
foreach (['coordi' => 'coordinación sin permiso', 'chofer' => 'chófer', 'dir2' => 'dirección (no es su tarea)'] as $w => $lbl) { $x = app($w); ok(in_array($j($x, 'cico', ['ev' => $rA . '-co', 'd' => gmdate('Y-m-d', strtotime($day) + 86400)])[0], [403, 404], true), "$lbl no confirma check-in/out"); }
ok(!q("SELECT 1 FROM app_svc WHERE ev=?", [$rA . '-co'])->fetch(), 'nadie sin permiso dejó marca de check-out');
/* Guesser para coordinación (30-dic): solo con la casilla «gs» y solo en la app; sin ella, o tras bajar de rango, 403 */
$ka = app('khad'); [$c0] = $ka->go("$C/app/api/guesser"); ok($c0 === 403, 'Guesser · Khadija sin casilla → 403');
q("UPDATE cal_users SET gs=1 WHERE username='khad'"); $ka = app('khad'); [, , $dj] = $ka->go("$C/app/api/day"); [$c1, , $gj] = $ka->go("$C/app/api/guesser");
ok(in_array('gs', $dj['tabs'] ?? [], true) && $c1 === 200 && count($gj['days'] ?? []) === 365, 'Guesser · Khadija con casilla: botón y datos');
ok($ka->go("$C/app/api/admin/link", ['_json' => true])[0] === 403 && admin('khad')->go("$A/guesser/data")[0] !== 200 && admin('khad')->go("$A/stats")[0] !== 200, 'Guesser · Khadija con casilla: sin pestaña Admin ni estadísticas');
q("UPDATE cal_users SET level='view' WHERE username='khad'"); [$c2] = app('khad')->go("$C/app/api/guesser"); ok($c2 === 403, 'Guesser · en solo lectura se cierra');
q("UPDATE cal_users SET level='edit', gs=0 WHERE username='khad'"); [$c3] = app('khad')->go("$C/app/api/guesser"); ok($c3 === 403, 'Guesser · casilla quitada → 403');
$tid = $uid('cal_users', 'khad'); ok($j($ka, 'team/pw', ['id' => $tid, 'password' => 'otra-clave-99'])[0] >= 400 && $j($ka, 'driver/create', ['name' => 'Aa Bb', 'username' => 'aabb', 'password' => 'clave-larga-ok-1'])[0] === 403 && $ka->go("$C/app/api/reviews")[0] === 403, 'Khadija: sin cuentas, sin validar el trabajo de chóferes');
/* ---------- Ficha de un apartamento: info propia (descripción, repère, posición) ---------- */
$accDoc = fn() => doc_get('acc', 'majorelle');
$base = $accDoc(); $u0 = $base['units'][0]; $ph0 = $u0['ph']; $p0 = $u0['p'];
$edit = $base; $edit['units'][0]['about'] = str_repeat('é', 300); $edit['units'][0]['loc'] = ' Corail 27 '; $edit['units'][0]['geo'] = ['lat' => 31.6, 'lng' => -8.0, 'url' => 'https://evil.test/x'];
$edit['units'][1]['geo'] = ['lat' => 48.8, 'lng' => 2.3, 'url' => ''];   // fuera de Marruecos
$edit['units'][0] += ['lead' => 99, 'cut' => 12, 'from' => '2031-02-31', 'ahead' => 6];   // regla de reserva del apartamento (pestaña Disponibilité): el servidor la limpia
foreach (['jefe' => 200, 'recep' => 200, 'lector' => 403, 'soloresa' => 403, 'nada' => 403] as $as => $want) {
    $b = admin($as); preg_match('/"csrf":"([^"]+)"/', $b->go("$A/logements")[1] . $b->go("$A/contenu")[1], $m);
    $payload = $edit; $payload['units'][0]['n'] = "U-$as";
    [$c] = $b->put("$A/api/doc/acc/majorelle", $payload, $m[1] ?? '');
    ok($c === $want, "ficha de apartamento · $as guarda con $want (recibe $c)");
    $d = $accDoc(); $u = $d['units'][0];
    if ($want === 200) {
        ok($u['n'] === "U-$as" && $u['ph'] === $ph0 && $u['p'] === $p0, "ficha de apartamento · $as: fotos y precio intactos");
        ok(mb_strlen($u['about']) === 220 && $u['loc'] === 'Corail 27', "ficha de apartamento · $as: descripción y repère limpiados");
        ok(($u['geo']['lat'] ?? 0) == 31.6 && $u['geo']['url'] === '', "ficha de apartamento · $as: posición con URL ajena descartada");
        ok(!isset($d['units'][1]['geo']), "ficha de apartamento · $as: posición fuera de Marruecos descartada");
        ok(($u['lead'] ?? 0) === 30 && !isset($u['cut']) && !isset($u['from']) && ($u['ahead'] ?? 0) === 6, "disponibilidad · $as: regla guardada y limpiada (30 días máx., fecha imposible descartada)");
    } else ok(($u['n'] ?? '') !== "U-$as", "ficha de apartamento · $as no cambia nada");
}
doc_put('acc', 'majorelle', $base, 'test');
/* ---------- Disponibilité (règle de réservation par appartement) : chófer, coordinación y pestaña Admin de la app ---------- */
$rule = $base; $rule['units'][0] += ['lead' => 5, 'ahead' => 3]; $ruleSet = fn() => isset($accDoc()['units'][0]['lead']) || isset($accDoc()['units'][0]['ahead']);
foreach (['chofer', 'lidercoch', 'coordi'] as $w) {   // sesión de la app: ni abre el admin ni guarda la regla
    $x = app($w); [$c] = $x->put("$A/api/doc/acc/majorelle", $rule, 'x'); [$c2, $t2] = $x->go("$A/contenu"); [$c3, , $lk] = $x->go("$C/app/api/admin/link", ['_json' => true]);
    ok($c !== 200 && !$ruleSet(), "disponibilidad · app, sesión de $w: no guarda la regla ($c)");
    ok(!str_contains((string)$t2, 'dispo.js') && !str_contains((string)$t2, 'sv-tabs'), "disponibilidad · app, sesión de $w: no abre Contenu ($c2)");
    ok($c3 !== 200 || empty($lk['url']), "disponibilidad · app, $w: sin enlace a la pestaña Admin ($c3)");
}
foreach (['chofer', 'lidercoch'] as $w) {   // un chófer que prueba su clave en el admin web
    $b = new Nav; $b->go("$A/login", ['csrf' => $b->csrf("$A/login"), 'username' => $w, 'password' => PW]); [$c] = $b->put("$A/api/doc/acc/majorelle", $rule, 'x');
    ok($c !== 200 && !$ruleSet(), "disponibilidad · admin web, $w: no guarda la regla ($c)");
}
foreach (['recep'] as $w) {   // pestaña Admin de la app (recepción limitada): abre la pestaña y guarda; el servidor limpia. La del propietario abre su propia cuenta del admin, ya probada arriba como «jefe»
    $ap = app($w); [, , $lk] = $ap->go("$C/app/api/admin/link", ['_json' => true]); $sso = new Nav;
    $sso->go("$A/sso?t=" . (preg_match('/t=([a-f0-9]+)/', (string)($lk['url'] ?? ''), $mm) ? $mm[1] : ''));
    [$c, $t] = $sso->go("$A/contenu"); preg_match('/"csrf":"([^"]+)"/', (string)$t, $m);
    ok($c === 200 && str_contains((string)$t, '/assets/dispo.js'), "disponibilidad · app, pestaña Admin de $w: la pantalla carga ($c)");
    $pl = $base; $pl['units'][0] += ['lead' => 77, 'from' => 'mañana', 'ahead' => 3]; [$c] = $sso->put("$A/api/doc/acc/majorelle", $pl, $m[1] ?? ''); $u = $accDoc()['units'][0];
    ok($c === 200 && ($u['lead'] ?? 0) === 30 && !isset($u['from']) && ($u['ahead'] ?? 0) === 3 && $u['ph'] === $ph0 && $u['p'] === $p0, "disponibilidad · app, pestaña Admin de $w: guarda la regla limpiada, fotos y precio intactos ($c)");
    if ($w === 'recep') { [$c] = $sso->go("$A/api/doc/sg/main"); [$c2] = $sso->go("$A/reservations"); ok($c === 403, "disponibilidad · app, pestaña Admin de recepción: sigue sin ver nada más ($c/$c2)"); }
    doc_put('acc', 'majorelle', $base, 'test');
}

/* ---------- Nombre de usuario de un chófer: solo lo cambian los propietarios (26-dic) ---------- */
$cu('viejo', 'driver'); $vid = $uid('cal_users', 'viejo'); $vu = "$A/users/c/$vid"; $un = fn() => (string)q('SELECT username FROM cal_users WHERE id=?', [$vid])->fetch()['username'];
q("INSERT INTO app_svc (ev,state,by_user) VALUES ('sv-viejo','done','viejo')");
foreach (['gestor', 'lector', 'soloresa', 'recep'] as $w) { $x = admin($w); [$cx] = $x->go($vu, ['do' => 'login', 'username' => 'robado', 'csrf' => $x->csrf("$A/account")]); ok($un() === 'viejo' && $cx !== 200, "usuario · $w no lo cambia ($cx)"); }
foreach (['chofer', 'mohamed', 'khad', 'recep.app'] as $w) { $x = app($w); $x->go($vu, ['do' => 'login', 'username' => 'robado', 'csrf' => 'x']); ok($un() === 'viejo', "usuario · cuenta de la app $w no lo cambia"); }
$x = new Nav; $x->go($vu, ['do' => 'login', 'username' => 'robado']); ok($un() === 'viejo', 'usuario · sin sesión no se cambia');
$xj = admin('jefe'); $xj->go($vu, ['do' => 'login', 'username' => 'robado', 'csrf' => 'malo']); ok($un() === 'viejo', 'usuario · sin csrf no se cambia');
$ren = fn(string $n, string $p = '') => $xj->go($p ?: $vu, ['do' => 'login', 'username' => $n, 'csrf' => $xj->csrf($vu)]);
foreach (['jefe' => 'propietario del admin', 'badr' => 'propietario de la app', 'chofer' => 'otro chófer', 'recep' => 'recepción', 'algo.app' => 'sufijo .app', 'ab' => 'corto', 'con espacio' => 'espacios', 'x<b>y' => 'etiquetas'] as $nu => $lbl) { $ren($nu); ok($un() === 'viejo', "usuario · rechazado: $lbl"); }
foreach (['mohamed', 'recep.app', 'dir2'] as $w) { $i2 = $uid('cal_users', $w); $ren('cambiado', "$A/users/c/$i2"); ok(q('SELECT username FROM cal_users WHERE id=?', [$i2])->fetch()['username'] === $w, "usuario · $w (no es chófer) no se toca"); }
$va = app('viejo'); $ren('Apellido.Viejo'); ok($un() === 'apellido.viejo', 'usuario · el propietario lo cambia, en minúsculas');
ok($va->go("$C/app/api/day?d=$day")[0] === 200, 'usuario · su sesión sigue abierta');
app('viejo'); ok($code !== 200, 'usuario · el antiguo ya no entra'); $va = app('apellido.viejo'); ok($code === 200, 'usuario · el nuevo entra con la misma clave');
ok(q("SELECT by_user FROM app_svc WHERE ev='sv-viejo'")->fetch()['by_user'] === 'apellido.viejo', 'usuario · sus servicios siguen siendo suyos');
q("DELETE FROM app_svc WHERE ev='sv-viejo'");
/* nombre de pila, foto y color arriba a la derecha: cada uno recibe solo lo suyo y nunca su identificador */
q("UPDATE cal_users SET name='Karim Mohamed', photo='ph-0123456789abcdef' WHERE id=?", [$vid]); $md = $va->go("$C/app/api/day?d=$day")[2]['me'] ?? [];
ok(($md['first'] ?? '') === 'Karim' && ($md['photo'] ?? '') === '/assets/ph/ph-0123456789abcdef.jpg' && preg_match('/^#[0-9A-Fa-f]{6}$/', $md['color'] ?? ''), 'cabecera · nombre de pila, foto y color');
q("UPDATE users SET name='' WHERE username='gestor'"); $tg = admin('gestor')->go("$A/account")[1]; preg_match('#<details class="n3-w">.*?</details>#s', $tg, $mw); ok(isset($mw[0]) && !str_contains($mw[0], 'gestor'), 'cabecera · sin nombre no se enseña el identificador');


/* ---------- Interruptor «Exclure des codes promo» por ficha ---------- */
$accId = array_key_first(array_column($seed['acc'], null, 'id')); $accs = array_column($seed['acc'], null, 'id'); $a = $accs[$accId]; $excs = array_column($seed['exc'], null, 'id'); $eid = array_key_first($excs); $e = $excs[$eid];
unset($a['id'], $e['id']);
$e['t'] = 'exc'; unset($e['nocode']); doc_put('exc', $eid, $e, 't'); ok(!promo_is_att('exc', $eid), 'excursión sin interruptor: acepta códigos');
$e['nocode'] = true; doc_put('exc', $eid, $e, 't'); ok(promo_is_att('exc', $eid), 'excursión con interruptor: sin códigos');
$e['t'] = 'att'; unset($e['nocode']); doc_put('exc', $eid, $e, 't'); ok(promo_is_att('exc', $eid), 'atracción sin decisión: sigue excluida');
$e['nocode'] = false; doc_put('exc', $eid, $e, 't'); ok(!promo_is_att('exc', $eid), 'atracción con códigos permitidos explícitamente');
unset($a['nocode']); doc_put('acc', $accId, $a, 't'); ok(!promo_is_att('acc', $accId), 'logement sin interruptor: acepta códigos');
$a['nocode'] = true; doc_put('acc', $accId, $a, 't'); ok(promo_is_att('acc', $accId), 'logement con interruptor: sin códigos');
$xp = ['p' => 100, 'promo' => ['on' => true, 'pct' => 50]];
ok(exc_price($xp, '2026-12-27')['pct'] == 50, 'promoción fija activa sin interruptor');
ok(exc_price($xp + ['nocode' => true], '2026-12-27')['pct'] == 0, 'Promotions desactivado: tampoco promoción fija');
ok(exc_price($xp + ['nocode' => false], '2026-12-27')['pct'] == 50, 'Promotions activado: promoción fija normal');
/* ---------- Letra Y: marcar el saldo como cobrado en mano. Solo dirección, decidido en el servidor ---------- */
ensure_collect_columns();
$yb = function () use ($mk, $P) { $r = $mk('transfer', $P, 'x'); q('UPDATE bookings SET paid_c=222200 WHERE ref=?', [$r]); return $r; };
$paidAt = fn(string $r) => q('SELECT balance_paid_at, balance_how FROM bookings WHERE ref=?', [$r])->fetch();
$y1 = $yb();
ok((new Nav)->go("$C/app/api/collect", ['_json' => true, 'ref' => $y1, 'how' => 'cash'])[0] === 401, 'cobro · app sin sesión → 401');
foreach (['chofer', 'otro', 'coordi', 'recep.app', 'lidercoch'] as $who) { [$c, $t] = app($who)->go("$C/app/api/collect", ['_json' => true, 'ref' => $y1, 'how' => 'cash']); ok($c === 403 && leaks($t) === '' && $paidAt($y1)['balance_paid_at'] === null, "cobro · app · $who no puede marcar ($c)"); }
$mo = app('mohamed');
ok($mo->go("$C/app/api/collect?ref=$y1&how=cash")[0] === 405 && $mo->go("$C/app/api/collect", ['_json' => true, 'ref' => $y1, 'how' => 'bitcoin'])[0] === 400 && $mo->go("$C/app/api/collect", ['_json' => true, 'ref' => 'SV-XXXXXXX', 'how' => 'cash'])[0] === 404 && $paidAt($y1)['balance_paid_at'] === null, 'cobro · app · dirección: ni por GET, ni forma inventada, ni reserva inexistente');
[$c] = $mo->go("$C/app/api/collect", ['_json' => true, 'ref' => $y1, 'how' => 'cash']); ok($c === 200 && $paidAt($y1)['balance_how'] === 'cash', "cobro · app · dirección marca en efectivo ($c)");
ok($mo->go("$C/app/api/collect", ['_json' => true, 'ref' => $y1, 'how' => 'card'])[0] === 409 && $paidAt($y1)['balance_how'] === 'cash', 'cobro · app · no se cobra dos veces');
$y2 = $yb(); $y3 = $yb(); $jf = admin('jefe'); $tok = $jf->csrf("$A/reservations/$y2");
foreach (['lector', 'soloresa', 'recep', 'nada'] as $who) { $b = admin($who); $k = $b->csrf("$A/reservations/$y2") ?: $tok; [$c, $t] = $b->go("$A/reservations/$y2", ['csrf' => $k, 'do' => 'balance', 'how' => 'cash']); if ($c === 303) $t = $b->go("$A/reservations/$y2")[1];
    ok($paidAt($y2)['balance_paid_at'] === null && !str_contains($t, 'rs-col'), "cobro · admin · $who no puede marcar ni ve el botón ($c)"); }
ok(str_contains($jf->go("$A/reservations/$y2")[1], 'rs-col'), 'cobro · admin · dirección ve el bloque de cobro');
$jf->go("$A/reservations/$y2", ['csrf' => $tok, 'do' => 'balance']); ok($paidAt($y2)['balance_paid_at'] === null, 'cobro · admin · sin forma de cobro no se marca');
$jf->go("$A/reservations/$y2", ['csrf' => 'falso', 'do' => 'balance', 'how' => 'card']); ok($paidAt($y2)['balance_paid_at'] === null, 'cobro · admin · sin el testigo de sesión no se marca');
$jf->go("$A/reservations/$y2", ['csrf' => $tok, 'do' => 'balance', 'how' => 'card']); ok($paidAt($y2)['balance_how'] === 'card' && !str_contains($jf->go("$A/reservations/$y2")[1], 'rs-col'), 'cobro · admin · propietario marca con datáfono y el bloque desaparece');
$ge = admin('gestor'); $ge->go("$A/reservations/$y3", ['csrf' => $ge->csrf("$A/reservations/$y3"), 'do' => 'balance', 'how' => 'transfer']); ok($paidAt($y3)['balance_how'] === 'transfer', 'cobro · admin · gestor marca por transferencia');

/* ---------- Équipe: enlace de descarga de la app (solo propietario, servidor) ---------- */
$ob = admin('jefe'); [, $pgE] = $ob->go("$A/users"); ok(str_contains($pgE, 'Application de l\'équipe') && str_contains($pgE, 'play.google.com/apps/internaltest'), 'Équipe: el propietario ve el bloque de descarga con el enlace');
$tkE = $ob->csrf("$A/users");
foreach (['gestor', 'recep', 'lector'] as $as) { $nb = admin($as); [$cE, $tE] = $nb->go("$A/users"); ok(!str_contains($tE, 'Application de l\'équipe') && !str_contains($tE, 'internaltest'), "Équipe · $as no ve el bloque ($cE)"); $nb->go("$A/users", ['do' => 'applink', 'link' => 'https://evil.example/x', 'csrf' => $nb->csrf("$A/users") ?: 'x']); ok(nt_meta_get('app_dl_url') === null || nt_meta_get('app_dl_url') === '', "Équipe · $as no puede cambiar el enlace"); }
$ob->go("$A/users", ['do' => 'applink', 'link' => 'javascript:alert(1)', 'csrf' => $tkE]); ok((nt_meta_get('app_dl_url') ?? '') === '', 'enlace no https rechazado');
$ob->go("$A/users", ['do' => 'applink', 'link' => 'https://play.google.com/store/apps/details?id=x.y', 'csrf' => $tkE]); [, $pgE] = $ob->go("$A/users"); ok(str_contains($pgE, 'details?id=x.y') || str_contains($pgE, 'details?id=x.y'), 'el propietario cambia el enlace');
/* ---------- «poli»: persona de prueba que salta de rol, SOLO en essai (aquí essai_env = true; en lo real lo cubre essai_test con SV_ES_PROD=1) ---------- */
ok(poli_create('short') !== null && q("SELECT 1 FROM cal_users WHERE username='poli'")->fetch() === false, 'poli: clave corta rechazada');
ok(poli_create('clave-de-poli-1') === null, 'poli: creado');
foreach (['chofer', 'mohamed', 'recep.app', 'coordi'] as $w) { $b = app($w); [$c] = $b->go("$C/app/api/poli/role", ['_json' => true, 'role' => 'boss']); ok($c === 403 && q('SELECT role FROM cal_users WHERE username=?', [$w])->fetch()['role'] !== 'poli', "poli · $w no puede usar el salto de rol ($c)"); }
$pb = app('poli', null, 'clave-de-poli-1'); ok($code === 200, 'poli entra');
[, , $d0] = $pb->go("$C/app/api/day?d=$day"); ok(($d0['me']['poli']['role'] ?? '') === 'driver' && isset($d0['me']['poli']['opts']['stays']), 'poli ve el selector, empieza de chófer');
[$c] = $pb->go("$C/app/api/poli/role", ['_json' => true, 'role' => 'owner']); ok($c === 403, 'poli: un rol fuera de la lista se rechaza');
foreach (['driver' => [false, 'driver'], 'stays' => [false, 'viewer'], 'tours' => [false, 'viewer'], 'coord' => [true, 'admin'], 'boss' => [true, 'admin']] as $r => [$fleetOk, $app]) {
    [$c] = $pb->go("$C/app/api/poli/role", ['_json' => true, 'role' => $r]); ok($c === 200, "poli → $r");
    [, , $dd] = $pb->go("$C/app/api/day?d=$day"); ok(($dd['role'] ?? '') === $app && ($dd['me']['poli']['role'] ?? '') === $r, "poli como $r: la app lo ve como $app");
    [$cf] = $pb->go("$C/app/api/fleet"); ok(($cf === 200) === ($r === 'boss' || $r === 'coord'), "poli como $r: mapa de dirección según rol ($cf)");
}
[$c] = $pb->go("$C/app/api/poli/role", ['_json' => true, 'role' => 'driver']);
[, , $dd] = $pb->go("$C/app/api/day?d=$day"); ok(!in_array('adm', $dd['tabs'] ?? [], true) && ($dd['me']['poli']['role'] ?? '') === 'driver', 'poli vuelve a chófer: sin pestaña Admin');
/* ---------- Sesión de la app: no caduca sola, y el jeton de la app instalada no abre nada de más (28-dic) ---------- */
$hd = function (string $path, ?string $tok, $body = null, ?string $cookie = null) use ($C): array {   // un aparato sin cookies: solo la cabecera que se indique
    $ch = curl_init($C . $path); $h = ['X-SV-App: 1', 'Content-Type: application/json']; if ($tok !== null) $h[] = 'X-SV-Token: ' . $tok; if ($cookie !== null) $h[] = 'Cookie: ' . APP_COOKIE . '=' . $cookie;
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_PROXY => '', CURLOPT_HEADER => true]); if ($body !== null) curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body ?: new stdClass)]);
    $r = (string)curl_exec($ch); $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE); return [(int)curl_getinfo($ch, CURLINFO_HTTP_CODE), json_decode(substr($r, $hs), true), substr($r, 0, $hs)];
};
$uidOf = fn(string $un) => (int)q('SELECT id FROM cal_users WHERE username=?', [$un])->fetch()['id'];
$toks = [];
foreach (['mohamed' => 'mohamed', 'recep' => 'recep.app', 'coordi' => 'coordi', 'chofer' => 'chofer', 'otro' => 'otro'] as $lg => $un) {
    [$c, $j, $hh] = $hd('/app/api/login', null, ['username' => $lg, 'password' => PW, 'native' => true]); $tk = (string)($j['tok'] ?? ''); $toks[$lg] = $tk; $id = $uidOf($un);
    ok($c === 200 && preg_match('/^[a-f0-9]{64}$/', $tk) === 1, "sesión · $lg · la app instalada recibe su jeton");
    ok(preg_match('/svapp=[a-f0-9]{64}; expires=[^;]+; Max-Age=3[0-9]{7};/i', $hh) === 1 && stripos($hh, 'HttpOnly') !== false && stripos($hh, 'SameSite=Strict') !== false, "sesión · $lg · cookie de larga duración, ilegible por la página");
    q('UPDATE app_dev SET seen_at=? WHERE tok=?', [gmdate('Y-m-d H:i:s', time() - 500 * 86400), hash('sha256', $tk)]);   // 500 días sin abrir la app
    [$c, $j] = $hd("/app/api/day?d=$day", $tk); ok($c === 200 && (int)($j['me']['id'] ?? 0) === $id, "sesión · $lg · sigue dentro tras 500 días, y como él mismo");
    [$c, $j, $hh] = $hd("/app/api/day?d=$day", null, null, $tk); ok($c === 200 && (int)($j['me']['id'] ?? 0) === $id, "sesión · $lg · con la cookie sola también");
}
/* cada rol, con el jeton en la cabecera, abre exactamente lo mismo que con la cookie */
foreach (['mohamed' => [200, 403], 'recep' => [200, 200], 'coordi' => [200, 403], 'chofer' => [403, 403]] as $lg => [$fleet, $link]) {
    ok($hd('/app/api/fleet', $toks[$lg])[0] === $fleet, "sesión · $lg · flota → $fleet");
    ok($hd('/app/api/admin/link', $toks[$lg], [])[0] === $link, "sesión · $lg · enlace al admin → $link");
    $strip = function ($x) { unset($x['now']); return json_encode($x); };
    ok($strip($hd("/app/api/day?d=$day", $toks[$lg])[1]) === $strip($hd("/app/api/day?d=$day", null, null, $toks[$lg])[1]), "sesión · $lg · con el jeton ve exactamente lo mismo que con la cookie, nada más");
    ok(in_array('adm', (array)($hd("/app/api/day?d=$day", $toks[$lg])[1]['tabs'] ?? []), true) === in_array($lg, ['mohamed', 'recep'], true), "sesión · $lg · pestaña Admin solo propietario y recepción");
}
ok($hd("/app/api/day?d=$day", str_repeat('0', 64))[0] === 401 && $hd("/app/api/day?d=$day", 'x')[0] === 401 && $hd("/app/api/day?d=$day", null)[0] === 401, 'sesión · jeton inventado, mal formado o ausente → 401');
[$c, $j] = $hd("/app/api/day?d=$day", $toks['mohamed'], null, $toks['chofer']); ok($c === 200 && (int)$j['me']['id'] === $uidOf('chofer'), 'sesión · si hay cookie, manda la cookie: nunca se mezclan dos personas');
[$c, $j] = $hd('/app/api/login', null, ['username' => 'chofer', 'password' => PW, 'keep' => true]); ok($c === 200 && !isset($j['tok']), 'sesión · en la web el jeton nunca llega a la página');
[$c, $j, $hh] = $hd('/app/api/login', null, ['username' => 'chofer', 'password' => PW, 'keep' => false]); ok($c === 200 && preg_match('/svapp=[a-f0-9]{64}; path=/i', $hh) === 1, 'sesión · sin «Rester connecté» (navegador compartido): cookie que se borra al cerrar');
preg_match('/svapp=([a-f0-9]{64})/', $hh, $mm); q('UPDATE app_dev SET seen_at=? WHERE tok=?', [gmdate('Y-m-d H:i:s', time() - 13 * 3600), hash('sha256', $mm[1])]);
ok($hd("/app/api/day?d=$day", null, null, $mm[1])[0] === 401, 'sesión · sin «Rester connecté»: se cierra a las 12 h');
/* lo que SÍ cierra una sesión sin caducidad */
ok($hd('/app/api/logout', $toks['otro'], [])[0] === 200 && $hd("/app/api/day?d=$day", $toks['otro'])[0] === 401, 'sesión · «Se déconnecter» la cierra');
app_revoke_all($uidOf('coordi')); ok($hd("/app/api/day?d=$day", $toks['coordi'])[0] === 401, 'sesión · cortar los aparatos en Équipe la cierra');
q('UPDATE cal_users SET active=0 WHERE username=?', ['chofer']); ok($hd("/app/api/day?d=$day", $toks['chofer'])[0] === 401, 'sesión · cuenta desactivada: fuera aunque el jeton siga guardado'); q('UPDATE cal_users SET active=1 WHERE username=?', ['chofer']);
q("UPDATE users SET active=0 WHERE username='recep'"); ok($hd("/app/api/day?d=$day", $toks['recep'])[0] === 401, 'sesión · recepción desactivada en el admin: su app se cierra'); q("UPDATE users SET active=1 WHERE username='recep'");
/* Todo este bloque se pasa DOS veces: en el entorno de pruebas y como sitio real (essai_env = false) */
$modo = function (bool $e) use ($conf): void { file_put_contents($conf, str_replace("'essai_env' => " . ($e ? 'false' : 'true'), "'essai_env' => " . ($e ? 'true' : 'false'), (string)file_get_contents($conf))); usleep(3100000); };   // OPcache relee el archivo cuando han pasado MÁS de 2 s enteros: con 2,5 s fallaba a ratos
foreach ([true, false] as $essai) { $modo($essai); db()->exec('DELETE FROM attempts'); $f0 = $fail;
[$gc, , $gj] = app('mohamed')->go("$C/app/api/guesser"); ok($gc === 200 && ($gj['demo'] ?? null) === $essai, 'modo · el servidor está en ' . ($essai ? 'pruebas' : 'lo real') . " ($gc)");   // las curvas de ejemplo de Guesser solo existen en pruebas
foreach (['recep.app', 'coordi', 'chofer'] as $un) ok(app($un)->go("$C/app/api/guesser")[0] === 403, "modo · Guesser cerrado para $un en " . ($essai ? 'pruebas' : 'lo real'));
/* ---------- Propietarios: Admin directo desde la app, sin clave ni código (28-dic). Solo ellos, cada uno a SU cuenta ---------- */
foreach (['admin2', 'admin'] as $an) { if (!q('SELECT 1 FROM users WHERE username=?', [$an])->fetch()) $adm($an, 'owner'); q("UPDATE users SET role='owner', active=1 WHERE username=?", [$an]); }
if (!q("SELECT 1 FROM cal_users WHERE username='badr'")->fetch()) $cu('badr', 'boss', 'tr,ex,ac', 'edit'); q("UPDATE cal_users SET pass_hash=?, role='boss', active=1 WHERE username='badr'", [pw_hash(PW)]);
$sso = function (string $lg) use ($C, $A): array {   // [código del enlace, navegador que lo abre, usuario que queda dentro del admin]
    $x = app($lg); [$c, , $j] = $x->go("$C/app/api/admin/link", ['_json' => true]); $nb = new Nav;
    if ($c === 200) $nb->go((string)$j['url']);
    return [$c, $nb, (string)($j['url'] ?? '')];
};
$inAs = function (Nav $b) use ($A): string { return $b->go("$A/users")[0] === 200 ? 'owner' : ($b->go("$A/contenu")[0] === 200 ? 'limited' : 'out'); };
[$c, $nv, $url] = $sso('mohamed'); ok($c === 200 && $inAs($nv) === 'owner', 'propietario · mohamed abre el admin completo desde la app, sin clave ni código');
ok((int)q("SELECT COUNT(*) c FROM audit WHERE action='login' AND username='admin2' AND detail LIKE '%application%'")->fetch()['c'] >= 1, 'propietario · la entrada queda en el registro, a nombre de admin2');
$again = new Nav; $again->go($url); ok($inAs($again) === 'out', 'propietario · el enlace vale una sola vez');
[$c, $nv] = $sso('badr'); ok($c === 200 && $inAs($nv) === 'owner' && (int)q("SELECT COUNT(*) c FROM audit WHERE action='login' AND username='admin' AND detail LIKE '%application%'")->fetch()['c'] >= 1, 'propietario · badr entra en SU cuenta (admin), no en la de Mohamed');
foreach (['coordi', 'chofer', 'otro'] as $w) { [$c, $nv] = $sso($w); ok($c === 403 && $inAs($nv) === 'out', "propietario · $w no obtiene enlace ni entra ($c)"); }
[$c, $nv] = $sso('recep'); ok($c === 200 && $inAs($nv) === 'limited', 'propietario · recepción sigue entrando solo a su parte limitada');
$dm = json_decode((string)app('mohamed')->go("$C/app/api/day?d=$day")[1], true); $dc = json_decode((string)app('coordi')->go("$C/app/api/day?d=$day")[1], true); $dr = json_decode((string)app('chofer')->go("$C/app/api/day?d=$day")[1], true);
ok(!empty($dm['admin_sso']) && empty($dc['admin_sso']) && empty($dc['admin_url']) && empty($dr['admin_sso']) && empty($dr['admin_url']), 'propietario · solo a él le dice la app que el Admin entra directo');
/* «Toda la reserva» desde la ficha de la app: la referencia viaja con el enlace; nunca una dirección libre y nunca para recepción */
$rf = (string)q("SELECT ref FROM bookings ORDER BY id DESC LIMIT 1")->fetch()['ref'];
$adm1 = function (string $lg, array $in) use ($C): array { [$c, , $j] = app($lg)->go("$C/app/api/admin/link", ['_json' => true] + $in); $u = (string)($j['url'] ?? ''); $nb = new Nav; if ($u === '') return [$c, '', $u]; $h = curl_init($u); curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true]); $r = (string)curl_exec($h); return [$c, preg_match('/^Location: (\S+)/mi', $r, $m) ? $m[1] : '', $u]; };
ok($adm1('mohamed', ['r' => $rf])[1] === "/reservations/$rf", 'ficha · el propietario llega a su reserva'); ok($adm1('mohamed', ['r' => $rf, 'at' => 'd'])[1] === "/reservations/$rf/sous-traiter", 'ficha · el propietario llega a delegar');
foreach (['//evil.example', '../users', 'SV-ABC', "$rf/../../users", "$rf\n", ['x']] as $bad) ok($adm1('mohamed', ['r' => $bad])[1] === '/', 'ficha · referencia rara → inicio');
ok($adm1('recep', ['r' => $rf])[1] === '/contenu', 'ficha · recepción sigue yendo solo a su parte'); foreach (['coordi', 'chofer'] as $w) ok($adm1($w, ['r' => $rf])[0] === 403, "ficha · $w sin enlace");
/* una dirección con poder de dirección pero que no es propietaria: nada */
if ($essai) $cu('mohamed2', 'boss', 'tr,ex,ac', 'edit'); [$c, $nv] = $sso('mohamed2'); ok($c === 403 && $inAs($nv) === 'out', 'propietario · otra cuenta de dirección no hereda la entrada directa');
/* la cuenta de administración manda: desactivada o sin rango de propietario, no hay entrada */
q("UPDATE users SET active=0 WHERE username='admin2'"); [$c, $nv] = $sso('mohamed'); ok($c === 403 && $inAs($nv) === 'out', 'propietario · cuenta de administración desactivada: no entra'); q("UPDATE users SET active=1 WHERE username='admin2'");
q("UPDATE users SET role='manager' WHERE username='admin2'"); [$c, $nv] = $sso('mohamed'); ok($c === 403 && $inAs($nv) === 'out', 'propietario · si deja de ser propietario en el admin: no entra'); q("UPDATE users SET role='owner' WHERE username='admin2'");
/* un enlace fabricado para otro propietario que no es de los dos, o caducado, no abre nada */
app('mohamed'); $devOk = (string)q("SELECT tok FROM app_dev d JOIN cal_users c ON c.id=d.user_id WHERE c.username='mohamed' ORDER BY d.id DESC LIMIT 1")->fetch()['tok'];   // aparato válido: lo que se rechaza es el resto
$t1 = bin2hex(random_bytes(24)); nt_meta_set(sso_key('asso:', $t1), (int)q("SELECT id FROM users WHERE username='jefe'")->fetch()['id'] . '|' . (time() + 60) . '|' . $devOk); $f1 = new Nav; $f1->go("$A/sso?t=$t1"); ok($inAs($f1) === 'out', 'propietario · un jeton para otro propietario (no ligado a la app) se rechaza a la llegada');
$t2 = bin2hex(random_bytes(24)); nt_meta_set(sso_key('asso:', $t2), (int)q("SELECT id FROM users WHERE username='admin2'")->fetch()['id'] . '|' . (time() - 1) . '|' . $devOk); $f2 = new Nav; $f2->go("$A/sso?t=$t2"); ok($inAs($f2) === 'out', 'propietario · un enlace caducado no abre nada');
$f3 = new Nav; $f3->go("$A/sso?t=" . str_repeat('a', 48)); ok($inAs($f3) === 'out', 'propietario · un enlace inventado no abre nada');
/* el interruptor cierra de verdad la entrada directa si algún día hay que apagarla */
$um = q("SELECT * FROM cal_users WHERE username='mohamed'")->fetch();
ok(APP_OWNER_SSO_REAL === true && app_owner_admin($um, false) === null && app_owner_admin($um, true) !== null && app_owner_admin(q("SELECT * FROM cal_users WHERE username='coordi'")->fetch(), true) === null && app_owner_admin(q("SELECT * FROM cal_users WHERE username='recep.app'")->fetch(), true) === null, 'propietario · en la web real está apagado; encendido, solo los dos propietarios');
/* navegador compartido: recepción con su admin abierto; entra el propietario por la app → queda SOLO el propietario, y al revés */
$sh = app('recep'); [, , $j] = $sh->go("$C/app/api/admin/link", ['_json' => true]); $sh->go((string)$j['url']); ok($inAs($sh) === 'limited', 'compartido · recepción dentro de su admin');
app('mohamed', $sh); [, , $j] = $sh->go("$C/app/api/admin/link", ['_json' => true]); $sh->go((string)$j['url']); ok($inAs($sh) === 'owner', 'compartido · entra el propietario: admin completo');
app('recep', $sh); [, , $j] = $sh->go("$C/app/api/admin/link", ['_json' => true]); $sh->go((string)$j['url']); ok($inAs($sh) === 'limited' && $sh->go("$A/reservations")[0] !== 200 && $sh->go("$A/stats")[0] !== 200, 'compartido · vuelve recepción al mismo navegador: solo lo suyo, nada del propietario');
app('chofer', $sh); ok($sh->go("$C/app/api/admin/link", ['_json' => true])[0] === 403, 'compartido · entra un chófer en ese navegador: sin enlace al admin');

/* el Admin abierto desde la app se cierra con ella, en ese aparato */
$dentro = function (string $lg) use ($C): Nav { $x = app($lg); [, , $j] = $x->go("$C/app/api/admin/link", ['_json' => true]); $x->go((string)$j['url']); return $x; };
foreach (['mohamed' => 'owner', 'badr' => 'owner', 'recep' => 'limited'] as $lg => $niv) {
    $cu1 = $lg === 'recep' ? 'recep.app' : $lg;
    $x = $dentro($lg); $y = $dentro($lg); ok($inAs($x) === $niv && $inAs($y) === $niv, "cierre · $lg con el Admin abierto en dos aparatos");
    $x->go("$C/app/api/logout", ['_json' => true]); ok($inAs($x) === 'out' && $inAs($y) === $niv, "cierre · $lg sale de la app: su Admin se cierra en ese aparato, no en el otro");
    app('chofer', $y); ok($inAs($y) === 'out', "cierre · entra un chófer en el aparato de $lg sin que salga antes: el Admin queda cerrado");
    $x = $dentro($lg); app_revoke_all((int)q('SELECT id FROM cal_users WHERE username=?', [$cu1])->fetch()['id']); ok($inAs($x) === 'out', "cierre · aparato de $lg cortado en Équipe: el Admin se cierra");
    $x = $dentro($lg); q('UPDATE cal_users SET active=0 WHERE username=?', [$cu1]); ok($inAs($x) === 'out', "cierre · acceso de $lg desactivado: el Admin se cierra"); q('UPDATE cal_users SET active=1 WHERE username=?', [$cu1]);
}
$tx = app('mohamed'); [, , $j] = $tx->go("$C/app/api/admin/link", ['_json' => true]); $tx->go("$C/app/api/logout", ['_json' => true]); $tx->go((string)$j['url']); ok($inAs($tx) === 'out', 'cierre · un enlace pedido antes de salir ya no abre nada después');
db()->exec('DELETE FROM attempts');

/* ---------- Propietarios: una sola contraseña (la del admin vale en la app). Solo ellos, cada uno la SUYA ---------- */
$setA = function (string $an, string $pw) { q('UPDATE users SET pass_hash=? WHERE username=?', [pw_hash($pw), $an]); };
$who = function (Nav $b) use ($C, $day): string { $j = json_decode((string)$b->go("$C/app/api/day?d=$day")[1], true); return (string)($j['me']['name'] ?? ''); };
$N1 = 'nueva-clave-admin2'; $N2 = 'nueva-clave-admin1';
$old = app('mohamed'); ok($code === 200, 'una clave · mohamed entra con su clave de la app');
$setA('admin2', $N1); $setA('admin', $N2);
$b1 = app('mohamed', null, $N1); ok($code === 200 && $who($b1) === 'Mohamed', "una clave · la clave nueva del admin abre la app de mohamed ($code)");
ok($old->go("$C/app/api/day?d=$day")[0] === 401, 'una clave · al cambiar, los aparatos abiertos con la clave antigua se cierran');
app('mohamed'); ok($code === 401, 'una clave · la clave antigua de la app ya no vale');
$b2 = app('admin2', null, $N1); ok($code === 200 && $who($b2) === 'Mohamed', "una clave · escribir «admin2» abre la app de mohamed ($code)");
$b3 = app('admin', null, $N2); ok($code === 200 && $who($b3) === 'Badr', "una clave · escribir «admin» abre la app de badr, no la de mohamed ($code)");
app('badr', null, $N1); ok($code === 401, 'una clave · la clave de admin2 no abre la app de badr');
app('mohamed', null, $N2); ok($code === 401, 'una clave · la clave de admin no abre la app de mohamed');
app('admin2', null, 'otra-clave-mala'); ok($code === 401, 'una clave · una clave equivocada no entra');
foreach (['chofer', 'coordi', 'recep', 'otro', 'mohamed2'] as $w) { db()->exec('DELETE FROM attempts'); app($w, null, $N1); ok($code === 401, "una clave · la clave del propietario no abre la cuenta de $w"); app($w); ok($code === 200, "una clave · $w sigue entrando con la suya"); }
app('jefe'); ok($code === 401, 'una clave · otro propietario del admin, no ligado a la app, no entra en la app');
app('gestor'); ok($code === 401, 'una clave · un gestor del admin no entra en la app');
/* la cuenta de administración manda: desactivada o sin rango de propietario, su clave no abre la app */
db()->exec('DELETE FROM attempts'); $N3 = 'tercera-clave-admin2'; $setA('admin2', $N3);
q("UPDATE users SET active=0 WHERE username='admin2'"); app('mohamed', null, $N3); ok($code === 401, 'una clave · admin desactivado: su clave no abre la app'); q("UPDATE users SET active=1 WHERE username='admin2'");
q("UPDATE users SET role='manager' WHERE username='admin2'"); app('admin2', null, $N3); ok($code === 401, 'una clave · admin sin rango de propietario: su clave no abre la app'); q("UPDATE users SET role='owner' WHERE username='admin2'");
q("UPDATE cal_users SET active=0 WHERE username='mohamed'"); app('admin2', null, $N3); ok($code === 401, 'una clave · acceso de la app desactivado: la clave del admin no lo reabre'); q("UPDATE cal_users SET active=1 WHERE username='mohamed'");
db()->exec('DELETE FROM attempts'); $b4 = app('mohamed', null, $N3); ok($code === 200 && $who($b4) === 'Mohamed', 'una clave · con todo en regla, vuelve a entrar');
/* la clave de partida, cuya huella está en el código, nunca abre la app */
q('UPDATE users SET pass_hash=? WHERE username=?', [PK_ADMIN2_HASH, 'admin2']); ok(app_seed_hash(PK_ADMIN2_HASH) && !app_seed_hash(pw_hash(PW)), 'una clave · la huella de partida se reconoce');
app('mohamed', null, $N3); ok($code === 200 && q("SELECT pass_hash FROM cal_users WHERE username='mohamed'")->fetch()['pass_hash'] !== PK_ADMIN2_HASH, 'una clave · con la clave de partida en el admin, la app conserva la suya');
$setA('admin2', PW); $setA('admin', PW); q("UPDATE cal_users SET pass_hash=? WHERE username IN ('mohamed','badr')", [pw_hash(PW)]); db()->exec("DELETE FROM attempts");
if ($fail > $f0) echo ' ↑ fallos en modo ', $essai ? 'pruebas' : 'REAL', "\n";
}
$modo(true);

/* la app instalada puede enseñar el admin dentro; nadie más */
require_once "$root/src/views.php";
ok(app_native_origin('https://calendar.saborvoyage.com') === 'https://app.saborvoyage.com' && app_native_origin('https://calendar-essai.saborvoyage.com') === 'https://app.saborvoyage.com', 'marco · la app instalada tiene una sola dirección interna');
ok(app_native_origin('http://calendar.saborvoyage.com') === '' && app_native_origin('https://calendar.saborvoyage.com.evil.test/x') === '' && app_native_origin('https://evil.test') === '' && app_native_origin($C) === '', 'marco · ninguna otra dirección gana el derecho');
$ch = curl_init("$A/login"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_PROXY => '']); $lh = (string)curl_exec($ch);
ok(preg_match("/frame-ancestors 'self' " . preg_quote($C, '/') . ";/", $lh) === 1, 'marco · el admin solo se deja enmarcar por el calendario (y la app instalada en el dominio real)');

/* ---------- Pantallas de la app instalada (se actualiza sola): públicas, iguales para todos y sin nada privado ---------- */
[$uc, $ub, $uj] = (new Nav)->go("$C/app/www.json");
ok($uc === 200 && preg_match('/^[a-f0-9]{16}$/', (string)($uj['id'] ?? '')) === 1 && $uj['min'] >= 19, 'app instalada · el servidor dice cuál es la versión sin pedir sesión');
[$zc, $zb] = (new Nav)->go("$C/app/www/{$uj['id']}.zip"); ok($zc === 200 && hash('sha256', $zb) === $uj['sha256'], 'app instalada · la descarga coincide con su huella');
$zf = "$tmp/www.zip"; file_put_contents($zf, $zb); $z = new ZipArchive(); $z->open($zf); $zn = []; for ($i = 0; $i < $z->numFiles; $i++) $zn[] = $z->getNameIndex($i);
ok(in_array('assets/app.js', $zn, true) && !preg_grep('/\.php|config|storage|uploads|\.\./i', $zn), 'app instalada · dentro solo hay pantallas, ningún código del servidor ni archivo subido');
foreach (['0000000000000000.zip', '..%2f..%2fconfig.local.php', $uj['id'] . '.zip/x', ''] as $bad) { [$c, $b] = (new Nav)->go("$C/app/www/$bad"); ok(!str_starts_with($b, 'PK') && !str_contains($b, 'test-secret') && !str_contains($b, '<?php'), "app instalada · «/app/www/{$bad}» no entrega nada ($c)"); }
foreach (['mohamed', 'hamza'] as $w) { $a = app($w); ok($a->go("$C/app/www.json")[1] === $ub, "app instalada · $w recibe la misma versión que cualquiera"); }

require_once "$root/src/appshell.php";
/* Versión obligatoria: el paquete antiguo (se sirve desde https://localhost) recibe solo la tarjeta de actualizar; nunca más datos de los que ya tenía */
$old = function (string $u, string $path, string $ref = 'https://localhost/') use ($C): array {
    $rq = function (string $p, ?array $body, array $h) use ($C, $ref) { $x = curl_init("$C/app/api/$p"); curl_setopt_array($x, [CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '', CURLOPT_REFERER => $ref, CURLOPT_HTTPHEADER => array_merge(['X-SV-App: 1', 'Content-Type: application/json'], $h)] + ($body ? [CURLOPT_POSTFIELDS => json_encode($body)] : [])); return json_decode((string)curl_exec($x), true) ?: []; };
    $t = $rq('login', ['username' => $u, 'password' => PW, 'native' => true], [])['tok'] ?? ''; return $rq($path, null, ["X-SV-Token: $t"]);
};
$modo(false); db()->exec('DELETE FROM attempts');
foreach (['mohamed', 'recep', 'chofer', 'otro'] as $w) {
    $r = $old($w, 'day'); $bz = appshell_busy(q('SELECT * FROM cal_users WHERE username=?', [$w === 'recep' ? 'recep.app' : $w])->fetch());
    ok($bz ? $r['role'] === 'driver' : ($r['tabs'] === ['day'] && array_column($r['services'], 'id') === ['maj'] && $r['drivers'] === [] && $r['admin_url'] === ''), "versión obligatoria · $w con el paquete antiguo: " . ($bz ? 'tiene un servicio entre manos y sigue trabajando' : 'solo la tarjeta, sin datos'));
    ok(($old($w, 'day', 'https://app.saborvoyage.com/')['tabs'] ?? []) !== ['day'] && ($old($w, 'day', "$C/app")['tabs'] ?? []) !== ['day'], "versión obligatoria · $w con la app nueva o en la web: nada cambia");
}
ok($old('mohamed', 'search?q=Marca') === ['events' => []], 'versión obligatoria · el buscador del paquete antiguo tampoco contesta');
$modo(true); ok(($old('mohamed', 'day')['tabs'] ?? []) !== ['day'], 'versión obligatoria · en pruebas no se aplica');
ok(!appshell_old('https://localhost.evil.test/') && !appshell_old('') && appshell_old('https://localhost/index.html'), 'versión obligatoria · solo el paquete antiguo se reconoce como tal');

/* Opiniones de clientes: moderar es solo de la dirección (propietario y gestor); recepción, lectura y chófer, no; y el público solo ve lo publicado */
cv_schema(); db()->exec('DELETE FROM cv_rev');
$cvc = function (string $ref, string $state, string $code, string $txt) { q('INSERT INTO cv_rev (booking_ref,kind,item_id,tok,lang,svc_date,sent_at,exp_at,state,score,txt,shown,done_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
    [$ref, 'exc', 'agafay', hash('sha256', $code), 'fr', gmdate('Y-m-d'), gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s', time() + 86400 * 30), $state, $state === 'sent' ? null : 8, $txt, 'Marca D.', gmdate('Y-m-d H:i:s')]); return (int)db()->lastInsertId(); };
$cvH = $cvc($rE, 'hold', str_repeat('1', 32), 'Retenu pour test'); $cvP = $cvc($rA, 'pub', str_repeat('2', 32), 'Publié pour test'); $cvS = $cvc($rT, 'sent', str_repeat('3', 32), '');
foreach (['lector', 'soloresa', 'nada', 'recep'] as $as) { $b = admin($as);
    [$c, $t] = $b->go("$A/avis-clients"); ok($c !== 200 && !str_contains($t, 'Retenu pour test') && !str_contains($t, 'Dupont'), "avis clients · $as ne voit rien → $c");
    [$c2] = $b->go("$A/avis-clients", ['act' => 'hide', 'id' => $cvP, 'csrf' => 'x']); ok($c2 !== 200 && q('SELECT state FROM cv_rev WHERE id=?', [$cvP])->fetch()['state'] === 'pub', "avis clients · $as ne masque rien ($c2)");
    [$c3, $t3] = $b->go("$A/"); ok(!str_contains($t3, '/avis-clients'), "avis clients · $as : pas d'entrée dans le menu"); }
/* pestaña Admin de la app (sesión de recepción abierta por su enlace) y chófer/coordinación (sin enlace): tampoco ven ni tocan las opiniones */
[, , $lk2] = app('recep')->go("$C/app/api/admin/link", ['_json' => true]); $ss = new Nav; $ss->go("$A/sso?t=" . (preg_match('/t=([a-f0-9]+)/', (string)($lk2['url'] ?? ''), $m2) ? $m2[1] : ''));
ok($ss->go("$A/contenu")[0] === 200, 'avis clients · app · la sesión de la pestaña Admin de recepción está abierta');
[$c, $t] = $ss->go("$A/avis-clients"); ok($c !== 200 && !str_contains($t, 'Retenu pour test'), "avis clients · app · pestaña Admin de recepción: cerrado ($c)");
[$c] = $ss->go("$A/avis-clients", ['act' => 'hide', 'id' => $cvP, 'csrf' => 'x']); ok($c !== 200 && q('SELECT state FROM cv_rev WHERE id=?', [$cvP])->fetch()['state'] === 'pub', "avis clients · app · recepción no oculta nada ($c)");
foreach (['chofer', 'coordi'] as $w) { [$c] = app($w)->go("$C/app/api/admin/link", ['_json' => true]); ok($c === 403, "avis clients · app · $w sin acceso a la administración ($c)"); [$c2] = (new Nav)->go("$A/avis-clients"); ok($c2 !== 200, "avis clients · $w: la administración le exige sesión propia ($c2)"); }
$bn = new Nav; ok($bn->go("$A/avis-clients")[0] !== 200 && $bn->go("$A/avis-clients", ['act' => 'hide', 'id' => $cvP, 'csrf' => 'x'])[0] !== 200, 'avis clients · sans session : fermé');
$g = admin('gestor'); [$c, $t] = $g->go("$A/avis-clients?s=hold"); ok($c === 200 && str_contains($t, 'Retenu pour test'), 'avis clients · gestor voit les avis à vérifier');
[$c] = $g->go("$A/avis-clients", ['act' => 'show', 'id' => $cvH, 'csrf' => 'mauvais']); ok($c === 403 && q('SELECT state FROM cv_rev WHERE id=?', [$cvH])->fetch()['state'] === 'hold', 'avis clients · sans jeton CSRF : refusé');
$tk = $g->csrf("$A/avis-clients"); $g->go("$A/avis-clients", ['act' => 'hide', 'id' => $cvP, 'csrf' => $tk]);
ok(q('SELECT state FROM cv_rev WHERE id=?', [$cvP])->fetch()['state'] === 'off', 'avis clients · la direction masque');
$j = admin('jefe'); $tk = $j->csrf("$A/avis-clients"); $j->go("$A/avis-clients", ['act' => 'show', 'id' => $cvH, 'csrf' => $tk]);
ok(q('SELECT state FROM cv_rev WHERE id=?', [$cvH])->fetch()['state'] === 'pub', 'avis clients · le propriétaire approuve');
$j->go("$A/avis-clients", ['act' => 'settings', 'on' => '1', 'kinds' => ['acc'], 'csrf' => $tk]); ok(cv_since() !== '' && cv_kinds() === ['acc'], 'avis clients · réglage envoi automatique');
$j->go("$A/avis-clients", ['act' => 'settings', 'csrf' => $tk]); ok(cv_since() === '' && cv_kinds() === [], 'avis clients · réglage : on peut tout éteindre');
foreach (['lector', 'recep'] as $as) { $b = admin($as); $b->go("$A/avis-clients", ['act' => 'settings', 'on' => '1', 'csrf' => 'x']); ok(cv_since() === '', "avis clients · $as ne peut pas activer l'envoi"); }
/* público: solo lo publicado, sin referencia ni apellido; el enlace sirve una sola vez */
$pub = (new Nav)->go("$A/api/rv/public?k=exc&i=agafay"); $pj = json_decode($pub[1], true);
ok($pub[0] === 200 && ($pj['n'] ?? 0) === 1 && !str_contains($pub[1], 'SV-') && !str_contains($pub[1], 'Dupont') && !str_contains($pub[1], 'Publié pour test'), 'avis clients · API publique : seulement le publié, sans référence ni nom complet');
$st = (new Nav)->go("$A/api/rv/" . str_repeat('3', 32)); $sj = json_decode($st[1], true); ok($st[0] === 200 && ($sj['state'] ?? '') === 'open' && !str_contains($st[1], 'SV-') && !str_contains($st[1], 'Dupont') && !str_contains($st[1], 'leakmail'), 'avis clients · lien ouvert : état sans référence ni e-mail ni nom complet');
$nv = new Nav; [$c, $t] = $nv->go("$A/api/rv/" . str_repeat('3', 32), ['_json' => true, 'score' => 9, 'text' => 'Très bien', 'name' => 'a']); ok($c === 200 && str_contains($t, '"ok":true'), 'avis clients · publication par le lien');
[$c, $t] = (new Nav)->go("$A/api/rv/" . str_repeat('3', 32), ['_json' => true, 'score' => 1, 'text' => 'Deuxième', 'name' => 'a']); ok($c === 409, "avis clients · deuxième envoi avec le même lien : $c");
ok((new Nav)->go("$A/api/rv/" . str_repeat('9', 32))[0] === 200 && json_decode((new Nav)->go("$A/api/rv/" . str_repeat('9', 32))[1], true)['state'] === 'invalid', 'avis clients · lien inconnu : invalide');
ok(strlen(q('SELECT tok FROM cv_rev WHERE id=?', [$cvS])->fetch()['tok']) === 64, 'avis clients · seule la huella est stockée');
db()->exec('DELETE FROM cv_rev');

/* ---------- Cuenta única (30-dic): «Gestion» creada en Équipe entra en el admin web Y en la app con el mismo usuario y la misma clave, con los mismos límites ---------- */
$jf = admin('jefe'); $GP = 'gemela-clave-77'; $nw = $jf->csrf("$A/users/new?role=gestion");
ok($jf->go("$A/users/new?role=gestion", ['do' => 'create', 'role' => 'gestion', 'name' => 'Gemela Uno', 'username' => 'gemela', 'password' => $GP, 'csrf' => $nw])[0] === 303, 'cuenta única · el propietario crea a una persona Gestion');
$tw = q("SELECT * FROM cal_users WHERE username='gemela.app'")->fetch();
ok($tw && $tw['role'] === 'coord' && $tw['cals'] === 'tr,ex,ac' && $tw['level'] === 'edit' && (int)$tw['tasks'] === 1 && (int)$tw['cico'] === 1 && (int)$tw['gs'] === 1, 'cuenta única · el acceso de la app nace con los límites de Gestion (tareas y confirmar check-in/out abiertos, sin importes)');
$ga = app('gemela', null, $GP); ok($code === 200, "cuenta única · mismo usuario y clave abren la app ($code)");
[$c, $t] = $ga->go("$C/app/api/day?d=$day"); ok($c === 200 && !preg_match('/777100|7771(?!\d)|secreto@leakmail/', (string)$t), 'cuenta única · la app no muestra importes ni correos');
[$c] = $ga->go("$C/app/api/admin/link", ['_json' => true]); ok($c === 403, "cuenta única · sin enlace a la administración desde la app ($c)");
foreach (['/api/accounts', '/api/ptn/release'] as $pp) { [$c] = $ga->go("$C/app$pp", ['_json' => true, 'ref' => 'SV-TAAAAAA']); ok($c === 403 || $c === 404, "cuenta única · app $pp cerrado ($c)"); }
$gw = admin('gemela'); ok($gw->go("$A/aujourdhui")[0] === 200 && $gw->go("$A/stats")[0] !== 200 && $gw->go("$A/users")[0] !== 200, 'cuenta única · el admin web es el de Gestion y nada más');
$gid = $uid('users', 'gemela'); $tid = (int)$tw['id']; $gpost = fn(string $path, array $f) => $jf->go("$A$path", $f + ['csrf' => $jf->csrf("$A$path")]);
$gpost("/users/c/$tid", ['do' => 'rank', 'rank' => 'boss']); ok(q('SELECT role FROM cal_users WHERE id=?', [$tid])->fetch()['role'] === 'coord', 'cuenta única · el acceso gemelo no se asciende por separado a Dirección');
$gpost("/users/a/$gid", ['do' => 'toggle']); ok(app('gemela', null, $GP) && $code !== 200 && $ga->go("$C/app/api/day?d=$day")[0] !== 200, 'cuenta única · desactivada en el admin: fuera también de la app al instante');
$gpost("/users/a/$gid", ['do' => 'toggle']); app('gemela', null, $GP); ok($code === 200, 'cuenta única · reactivada: vuelve a entrar');
$gpost("/users/a/$gid", ['do' => 'setpw', 'password' => 'gemela-nueva-88']); app('gemela', null, $GP); ok($code !== 200, 'cuenta única · clave cambiada: la antigua ya no abre la app'); app('gemela', null, 'gemela-nueva-88'); ok($code === 200, 'cuenta única · y la nueva abre la app');
$gpost("/users/a/$gid", ['do' => 'role', 'role' => 'viewer']); app('gemela', null, 'gemela-nueva-88'); ok($code !== 200, 'cuenta única · si deja de ser Gestion, la app se cierra');
$gpost("/users/a/$gid", ['do' => 'role', 'role' => 'gestion']); app('gemela', null, 'gemela-nueva-88'); ok($code === 200, 'cuenta única · si vuelve a Gestion, entra con los mismos límites');
/* alta de una persona Gestion antigua sin app: botón de la ficha; con un doblón de nombre no se toca nada */
$adm('antigua', 'gestion'); $oid = $uid('users', 'antigua'); $gpost("/users/a/$oid", ['do' => 'twin']); ok(q("SELECT role FROM cal_users WHERE username='antigua.app'")->fetch()['role'] === 'coord', 'cuenta única · una cuenta Gestion ya existente recibe su acceso de app con un botón');
$adm('doblon', 'gestion'); $cu('doblon', 'coord', 'tr', 'edit'); $dd = $uid('users', 'doblon'); $gpost("/users/a/$dd", ['do' => 'twin']); ok(!q("SELECT 1 FROM cal_users WHERE username='doblon.app'")->fetch(), 'cuenta única · con una cuenta de app de igual nombre (doblón) no se crea nada solo');
/* 31-dic (Mohamed): el acceso de app de Gestion confirma check-in/out y ve las tareas; las cuentas gemelas ya creadas se ponen al día una sola vez, sin tocar nada más */
$ga2 = app('gemela', null, 'gemela-nueva-88'); [$c, $tj] = $ga2->go("$C/app/api/me", ['_json' => true]); ok(app_cico_ok(q("SELECT * FROM cal_users WHERE username='gemela.app'")->fetch()) && tc_can_tasks(q("SELECT * FROM cal_users WHERE username='gemela.app'")->fetch()), 'cuenta única · Gestion en la app: confirma check-in/out y tiene tareas');
q("UPDATE cal_users SET tasks=0, cico=0 WHERE username='antigua.app'"); $before = q("SELECT cals,level,gs,role FROM cal_users WHERE username='antigua.app'")->fetch(); db()->exec("DELETE FROM meta WHERE k='twin_gst_v2'"); twin_gst_migrate();
$aft = q("SELECT * FROM cal_users WHERE username='antigua.app'")->fetch(); ok((int)$aft['tasks'] === 1 && (int)$aft['cico'] === 1 && $aft['cals'] === $before['cals'] && $aft['level'] === $before['level'] && $aft['role'] === 'coord', 'cuenta única · migración: la cuenta gemela existente recibe tareas y check-in/out, nada más');
$dob = q("SELECT tasks,cico FROM cal_users WHERE username='doblon'")->fetch(); ok((int)$dob['tasks'] === 0 && (int)$dob['cico'] === 0, 'cuenta única · migración: la cuenta de app independiente (doblón) no se toca');
q("UPDATE cal_users SET tasks=0 WHERE username='antigua.app'"); twin_gst_migrate(); ok((int)q("SELECT tasks FROM cal_users WHERE username='antigua.app'")->fetch()['tasks'] === 0, 'cuenta única · la migración no se repite: un cambio posterior del propietario se respeta');
[$c] = $ga2->go("$C/app/api/admin/link", ['_json' => true]); ok($c === 403, 'cuenta única · con tareas y check-in sigue sin pestaña Admin');
/* entrada de una cuenta recién creada: mayúsculas y espacios en el usuario, clave pegada con espacio o salto de línea, en la app, el calendario y el admin web */
$nw2 = $jf->csrf("$A/users/new?role=gestion"); $jf->go("$A/users/new?role=gestion", ['do' => 'create', 'role' => 'gestion', 'name' => 'Pegada', 'username' => ' Pegada ', 'password' => "pegada-clave-12 \n", 'csrf' => $nw2]);
ok(q("SELECT 1 FROM users WHERE username='pegada'")->fetch() && q("SELECT 1 FROM cal_users WHERE username='pegada.app'")->fetch(), 'cuenta nueva · el usuario se guarda en minúsculas y sin espacios');
app(' PEGADA ', null, "pegada-clave-12\n"); ok($code === 200, 'cuenta nueva · app: usuario con mayúsculas/espacios y clave con salto de línea entran'); app('pegada', null, 'pegada-clave-12'); ok($code === 200, 'cuenta nueva · app: la clave limpia entra');
web('pegada', null, 'pegada-clave-12 '); ok($code === 302, 'cuenta nueva · calendario web: clave con espacio de más entra'); app('pegada', null, 'pegada-clave-99'); ok($code !== 200, 'cuenta nueva · una clave distinta sigue rechazada');

/* ---------- Recorrido real: el propietario crea a cada rol desde la pantalla de Équipe (login y 2FA reales, sin atajos) y la persona entra por primera vez ---------- */
db()->exec('DELETE FROM attempts');
$real = function (string $un, string $pw) use ($A): ?Nav {   // entrada real al admin web: clave + código de la app de autenticación (primer acceso: se registra)
    $n = new Nav; [$c1] = $n->go("$A/login", ['csrf' => $n->csrf("$A/login"), 'username' => $un, 'password' => $pw]);
    if ($c1 !== 302) return null;
    if ($n->go("$A/account")[0] === 200) return $n;   // rôle sans code (réception, Coordination « de momento ») : déjà dedans
    $row = q('SELECT totp_secret FROM users WHERE username=?', [mb_strtolower(trim($un))])->fetch(); if (!$row) return null;
    $tk = $n->csrf("$A/login/2fa"); $code = totp_code((string)$row['totp_secret'], intdiv(time(), 30));
    [$c2] = $n->go("$A/login/2fa", ['csrf' => $tk, 'code' => $code]); return $c2 === 302 ? $n : null;
};
$own = $real('jefe', PW); ok($own !== null && $own->go("$A/users")[0] === 200, 'recorrido real · el propietario entra con clave y código');
$mk2 = function (string $role, string $un, array $extra = []) use ($own, $A) { $k = $own->csrf("$A/users/new?role=$role"); return $own->go("$A/users/new?role=$role", ['do' => 'create', 'role' => $role, 'name' => ucfirst($un), 'username' => $un, 'password' => 'recorrido-clave-9', 'csrf' => $k] + $extra)[0]; };
$RP = 'recorrido-clave-9'; $rows = [];
/* Coordination sin código «de momento» (1-ene, Mohamed): solo ese rol y recepción; propietario, gestor y soporte siguen con código */
foreach (['gest' => true, 'jefe' => false, 'gestor' => false, 'lector' => false] as $un2 => $sin) { $n2 = new Nav; [$c1] = $n2->go("$A/login", ['csrf' => $n2->csrf("$A/login"), 'username' => $un2, 'password' => PW]); $in = $n2->go("$A/account")[0] === 200; ok($c1 === 302 && $in === $sin, "sin código · $un2: " . ($sin ? 'entra solo con usuario y clave' : 'sin el código no entra')); }
$n2 = new Nav; $n2->go("$A/login", ['csrf' => $n2->csrf("$A/login"), 'username' => 'gest', 'password' => 'clave-equivocada-1']); ok($n2->go("$A/account")[0] !== 200, 'sin código · Coordination con clave mala no entra');
$n2 = new Nav; $n2->go("$A/login", ['csrf' => $n2->csrf("$A/login"), 'username' => 'gest', 'password' => PW]); ok($n2->go("$A/users")[0] === 403 && $n2->go("$A/stats")[0] === 403 && $n2->go("$A/contenu")[0] === 200, 'sin código · Coordination dentro: mismos límites de siempre');
ok(!str_contains($own->go("$A/users/new?role=gestion")[1], '6 chiffres') && str_contains($own->go("$A/users/new?role=admin")[1], '6 chiffres'), 'sin código · el alta de Coordination ya no avisa del código; la de propietario sí');
foreach (['gestion' => ['rg_gestion', []], 'admin' => ['rg_owner', []], 'driver' => ['rg_driver', []], 'clean' => ['rg_clean', []]] as $role => [$un, $ex]) {
    ok($mk2($role, $un, $ex) === 303, "recorrido real · $role: alta desde la pantalla de Équipe");
    $web = $real($un, $RP); $webOk = $web !== null && $web->go("$A/")[0] === 200;
    app($un, null, $RP); $appOk = $code === 200; $calOk = (function () use ($un, $RP) { web($un, null, $RP); global $code; return $code === 302; })();
    $rows[$role] = [$webOk, $appOk];
    $needWeb = in_array($role, ['gestion', 'reception', 'support', 'admin'], true); $needApp = in_array($role, ['gestion', 'reception', 'coord', 'boss', 'driver', 'clean', 'admin'], true);
    ok($webOk === $needWeb, "recorrido real · $role: admin web " . ($webOk ? 'entra' : 'no entra') . ' (esperado ' . ($needWeb ? 'sí' : 'no') . ')');
    ok($appOk === $needApp, "recorrido real · $role: app " . ($appOk ? 'entra' : 'no entra') . ' (esperado ' . ($needApp ? 'sí' : 'no') . ')');
    if ($appOk && !in_array($role, ['boss'], true)) { [$c] = app($un, null, $RP)->go("$C/app/api/admin/link", ['_json' => true]); ok($c === 403 || ($role === 'reception' && $c === 200), "recorrido real · $role: pestaña Admin de la app " . ($c === 403 ? 'cerrada' : 'solo recepción por enlace')); }
    if ($appOk && $role === 'boss') { [$c] = app($un, null, $RP)->go("$C/app/api/admin/link", ['_json' => true]); ok($c === 403, 'recorrido real · dirección nueva (no propietaria): pestaña Admin cerrada'); }
}
/* cuatro roles (31-dic): ya no se crean Réception, Support, Dirección ni Coordination solo de app; el servidor lo rechaza aunque se fuerce el formulario */
foreach (['reception' => 'rg_x1', 'support' => 'rg_x2', 'boss' => 'rg_x3', 'coord' => 'rg_x4', 'stays' => 'rg_x5', 'tours' => 'rg_x6', 'manager' => 'rg_x7'] as $oldRole => $oldUn) { $mk2($oldRole, $oldUn, ['cals' => ['tr'], 'scope' => ['*']]); ok(!q('SELECT 1 FROM users WHERE username=?', [$oldUn])->fetch() && !q('SELECT 1 FROM cal_users WHERE username=?', [$oldUn])->fetch(), "cuatro roles · $oldRole ya no se puede crear"); }
$cardsPage = $own->go("$A/users/new")[1]; ok(str_contains($cardsPage, 'Coordination') && str_contains($cardsPage, 'Chauffeur') && str_contains($cardsPage, 'Ménage') && !str_contains($cardsPage, 'Support technique') && !str_contains($cardsPage, 'Réceptionniste') && !str_contains($cardsPage, 'Direction (application)'), 'cuatro roles · la pantalla de alta ofrece solo Propietario, Coordination, Chófer y Limpieza');
/* ancienne Coordination (solo app, como Yassine): el propietario le abre el admin con el mismo usuario y clave, sin cambiar sus derechos de app */
$cu('yassx', 'coord', 'tr,ex', 'edit'); $yid = $uid('cal_users', 'yassx'); $y0 = q('SELECT cals,level,tasks,cico,gs FROM cal_users WHERE id=?', [$yid])->fetch(); $yh = q('SELECT pass_hash FROM cal_users WHERE id=?', [$yid])->fetch()['pass_hash'];
ok(admin('gestor')->go("$A/users/c/$yid", ['do' => 'webopen', 'csrf' => 'x'])[0] === 403, 'cuatro roles · solo un propietario abre el admin a una Coordination antigua');
$own->go("$A/users/c/$yid", ['do' => 'webopen', 'csrf' => $own->csrf("$A/users/c/$yid")]); $yw = q("SELECT * FROM users WHERE username='yassx'")->fetch(); $ya = q('SELECT * FROM cal_users WHERE id=?', [$yid])->fetch();
ok($yw && $yw['role'] === 'gestion' && $yw['pass_hash'] === $yh && $ya['username'] === 'yassx.app' && $ya['cals'] === $y0['cals'] && $ya['level'] === $y0['level'] && (int)$ya['tasks'] === (int)$y0['tasks'] && (int)$ya['cico'] === (int)$y0['cico'] && (int)$ya['gs'] === (int)$y0['gs'], 'cuatro roles · la Coordination antigua pasa a cuenta única sin cambiar sus derechos de app');
app('yassx'); ok($code === 200, 'cuatro roles · sigue entrando en la app con el mismo usuario y clave'); $ywn = admin('yassx'); ok($ywn->go("$A/aujourdhui")[0] === 200 && $ywn->go("$A/stats")[0] !== 200 && $ywn->go("$A/users")[0] !== 200, 'cuatro roles · y en el admin entra solo como Coordination (nada más)');
$own->go("$A/users/c/$yid", ['do' => 'webopen', 'csrf' => $own->csrf("$A/users/c/$yid")]); ok((int)q("SELECT COUNT(*) c FROM users WHERE username='yassx'")->fetch()['c'] === 1, 'cuatro roles · pulsar dos veces no duplica');
/* ficha de una persona: clave con asteriscos, nunca una clave generada a la vista; cambiar desde la ventana (JSON) y guardar otros datos no toca la clave */
$gidp = $uid('users', 'gemela'); [, $fh] = $jf->go("$A/users/a/$gidp");
ok(str_contains($fh, '••••••••••') && str_contains($fh, 'data-pw-open') && !preg_match('/name="password"[^>]*value="[^"]/', $fh) && !str_contains($fh, 'Actualisez la page'), 'clave en la ficha · asteriscos y botón, sin clave generada a la vista');
$h1 = q('SELECT pass_hash FROM users WHERE id=?', [$gidp])->fetch()['pass_hash'];
$jf->go("$A/users/a/$gidp", ['do' => 'save', 'name' => 'Gemela Dos', 'csrf' => $jf->csrf("$A/users/a/$gidp")]); $jf->go("$A/users/a/$gidp"); $jf->go("$A/users/a/$gidp");
ok(q('SELECT pass_hash FROM users WHERE id=?', [$gidp])->fetch()['pass_hash'] === $h1, 'clave en la ficha · guardar otros datos o recargar nunca cambia la clave');
$tkj = $jf->csrf("$A/users/a/$gidp"); $X = ['_hdr' => ['X-Fetch: 1']];
[$cb, $bb, $jb2] = $jf->go("$A/users/a/$gidp", ['do' => 'setpw', 'password' => 'corta', 'csrf' => $tkj] + $X); ok($cb === 422 && ($jb2['ok'] ?? null) === false && pw_ok('gemela-nueva-88', q('SELECT pass_hash FROM users WHERE id=?', [$gidp])->fetch()['pass_hash']), "clave en la ficha · una clave corta se rechaza (JSON) y la anterior sigue valiendo ($cb)");
[$cb, $bb, $jb2] = $jf->go("$A/users/a/$gidp", ['do' => 'setpw', 'password' => 'otra-clave-nueva-5', 'csrf' => $tkj] + $X); ok($cb === 200 && ($jb2['ok'] ?? null) === true && !str_contains($bb, 'otra-clave-nueva-5') && !str_contains($bb, 'pass_hash'), 'clave en la ficha · cambio desde la ventana: JSON ok y la respuesta no devuelve la clave');
app('gemela', null, 'gemela-nueva-88'); ok($code !== 200, 'clave en la ficha · la clave vieja ya no vale'); app('gemela', null, 'otra-clave-nueva-5'); ok($code === 200, 'clave en la ficha · la nueva vale en la app'); ok(pw_ok('otra-clave-nueva-5', q('SELECT pass_hash FROM users WHERE id=?', [$gidp])->fetch()['pass_hash']) && !str_contains(q('SELECT pass_hash FROM users WHERE id=?', [$gidp])->fetch()['pass_hash'], 'otra-clave'), 'clave en la ficha · se guarda solo la huella cifrada, nunca en claro');
foreach (['gestor', 'recep', 'lector'] as $as) { [$c] = admin($as)->go("$A/users/a/$gidp", ['do' => 'setpw', 'password' => 'intruso-clave-12', 'csrf' => 'x'] + $X); ok($c === 403 && pw_ok('otra-clave-nueva-5', q('SELECT pass_hash FROM users WHERE id=?', [$gidp])->fetch()['pass_hash']), "clave en la ficha · $as no puede cambiarla ($c)"); }
[, $nf] = $jf->go("$A/users/new?role=gestion"); preg_match('/<input[^>]*name="password"[^>]*>/', $nf, $pm); ok(isset($pm[0]) && substr_count($pm[0], 'value=') === 1 && preg_match('/value="[A-Za-z0-9]{10}"/', $pm[0]) === 1, 'alta · el campo de clave trae la clave generada (un solo atributo value; antes salía vacío)');
/* propietario creado por un propietario (31-dic): entra también en la app con el mismo usuario y clave, como dirección, sin pestaña Admin ni nada de más ; los dos propietarios de origen no cambian */
$ot = q("SELECT * FROM cal_users WHERE username='rg_owner.app'")->fetch(); ok($ot && $ot['role'] === 'boss' && $ot['cals'] === 'tr,ex,ac' && $ot['level'] === 'edit', 'propietario nuevo · tiene su acceso de app (dirección) con el mismo usuario');
[$c] = app('rg_owner', null, $RP)->go("$C/app/api/admin/link", ['_json' => true]); ok($c === 403, 'propietario nuevo · en la app: sin pestaña Admin (reservada a los dos propietarios de origen)');
[$c] = app('rg_owner', null, $RP)->go("$C/app/api/feed", ['_json' => true]); ok($c === 403, "propietario nuevo · no abre el Accueil del día ni el Guesser de la app ($c)");
$ro = $uid('users', 'rg_owner'); $own->go("$A/users/a/$ro", ['do' => 'toggle', 'csrf' => $own->csrf("$A/users/a/$ro")]); app('rg_owner', null, $RP); ok($code !== 200, 'propietario nuevo · desactivado en el admin: fuera también de la app');
$own->go("$A/users/a/$ro", ['do' => 'toggle', 'csrf' => $own->csrf("$A/users/a/$ro")]); app('rg_owner', null, $RP); ok($code === 200, 'propietario nuevo · reactivado: vuelve a entrar');
$own->go("$A/users/a/$ro", ['do' => 'role', 'role' => 'viewer', 'csrf' => $own->csrf("$A/users/a/$ro")]); app('rg_owner', null, $RP); ok($code !== 200, 'propietario nuevo · si deja de ser propietario, la app se cierra');
$ob = admin('gestor'); [$c] = $ob->go("$A/users/c/" . (int)$ot['id'], ['do' => 'rank', 'rank' => 'driver', 'csrf' => 'x']); ok($c === 403 && q("SELECT role FROM cal_users WHERE username='rg_owner.app'")->fetch()['role'] === 'boss', 'propietario nuevo · nadie le baja el rango desde la app');
foreach (['mohamed'] as $so) { app($so); ok($code === 200, 'propietario nuevo · Mohamed (origen) sigue entrando igual en la app'); }
/* chóferes y limpieza: solo la app; el admin web no los reconoce */
foreach (['chofer', 'otro'] as $dv) { $wn = new Nav; $wn->go("$A/login", ['csrf' => $wn->csrf("$A/login"), 'username' => $dv, 'password' => PW]); ok($wn->go("$A/")[0] !== 200, "cuenta única · $dv no entra en el admin web"); }

/* ---------- Chef des chauffeurs (31-dic): creado en Équipe entra al instante, reparte servicios no empezados; nadie más puede ---------- */
$FP = 'chefclave-91x';
$nwc = $jf->csrf("$A/users/new?role=fleet");
ok(str_contains($jf->go("$A/users/new?role=fleet")[1], 'Chef des chauffeurs'), 'jefe de choferes · Équipe ofrece «Chef des chauffeurs»');
ok($jf->go("$A/users/new?role=fleet", ['do' => 'create', 'role' => 'fleet', 'name' => 'Chef Nuevo', 'username' => 'chefnuevo', 'password' => $FP, 'csrf' => $nwc])[0] === 303, 'jefe de choferes · el propietario lo crea en Équipe');
$cr = q("SELECT * FROM cal_users WHERE username='chefnuevo'")->fetch();
ok($cr && $cr['role'] === 'driver' && (int)$cr['fleet'] === 1 && $cr['pass_hash'] !== '', 'jefe de choferes · nace chófer marcado jefe, con clave');
ok($jf->go("$A/users/new?role=fleet", ['do' => 'create', 'role' => 'fleet', 'name' => 'Sin Clave', 'username' => '', 'password' => '', 'csrf' => $nwc])[0] === 303 && !q("SELECT 1 FROM cal_users WHERE name='Sin Clave'")->fetch(), 'jefe de choferes · sin usuario y clave no se crea');
$rc = admin('recep'); ok($rc->go("$A/users/new?role=fleet")[0] === 403, 'jefe de choferes · recepción no puede crearlo');
$cb = app('chefnuevo', null, $FP); ok($code === 200, "jefe de choferes · entra al instante en la app ($code)");
[, , $dd] = $cb->go("$C/app/api/day?d=$day"); ok(in_array('crew', $dd['tabs'] ?? [], true) && !in_array('adm', $dd['tabs'] ?? [], true), 'jefe de choferes · pestaña Flota, sin Admin');
[$c, $t, $pl] = $cb->go("$C/app/api/crew/plan"); ok($c === 200 && !empty($pl['services']), "jefe de choferes · ve los servicios por repartir ($c)");
ok(leaks($t) === '' && !str_contains($t, '"phone"') && !str_contains($t, 'total') && !str_contains($t, 'paid') && !str_contains($t, 'email') && !str_contains($t, '+212698765432'), 'jefe de choferes · el reparto sin importes, correos ni teléfonos de clientes');
ok(!array_filter($pl['services'], fn($x) => $x['id'] === $rA || str_ends_with($x['id'], '-co')), 'jefe de choferes · el reparto no incluye check-in/out de alojamientos');
ok(in_array('Chefnuevo', array_column($pl['drivers'], 'name'), true) || in_array('Chef Nuevo', array_column($pl['drivers'], 'name'), true), 'jefe de choferes · puede elegirse a sí mismo');
$as = fn(Nav $b, string $ev, string $who) => $b->go("$C/app/api/crew/assign", ['_json' => true, 'ev' => $ev, 'who' => $who]);
foreach (['mohamed', 'recep', 'coordi', 'chofer', 'otro'] as $w) { $bb = app($w); ok($bb->go("$C/app/api/crew/plan")[0] === 403 && $as($bb, "$rT2-out", 'Chofer')[0] === 403, "jefe de choferes · $w NO ve ni reparte (403)"); }
ok((new Nav)->go("$C/app/api/crew/plan")[0] === 401 && $as(new Nav, "$rT2-out", 'Chofer')[0] === 401, 'jefe de choferes · sin sesión: 401');
ok((int)($cb->go("$C/app/api/crew/assign", null)[0]) === 405, 'jefe de choferes · assign solo por POST');
$name = tc_label($cr);
[$c] = $as($cb, "$rT2-out", 'Chofer'); ok($c === 200 && q('SELECT who FROM cal_assign WHERE ev=?', ["$rT2-out"])->fetch()['who'] === 'Chofer', "jefe de choferes · reparte un trayecto a un chófer ($c)");
[$c] = $as($cb, "$rT2-out", $name); ok($c === 200 && q('SELECT who FROM cal_assign WHERE ev=?', ["$rT2-out"])->fetch()['who'] === $name, "jefe de choferes · se lo queda él ($c)");
[$c] = $as($cb, "$rT2-out", ''); ok($c === 200 && !q('SELECT 1 FROM cal_assign WHERE ev=?', ["$rT2-out"])->fetch(), "jefe de choferes · lo deja sin chófer ($c)");
[$c] = $as($cb, "$rT2-out", 'Mohamed'); ok($c === 400, "jefe de choferes · no se asigna a dirección ni a nombres inventados ($c)");
[$c] = $as($cb, "$rA-co", 'Chofer'); ok($c === 400, "jefe de choferes · no reparte check-out ($c)");
[$c] = $as($cb, "$rA", 'Chofer'); ok($c !== 200 && !q('SELECT 1 FROM cal_assign WHERE ev=?', [$rA])->fetch(), "jefe de choferes · no reparte alojamientos ($c)");
[$c] = $as($cb, 'SV-ZZZZZZZ-out', 'Chofer'); ok($c === 404, "jefe de choferes · servicio inexistente ($c)");
$before = (string)(q('SELECT who FROM cal_assign WHERE ev=?', ["$rT-out"])->fetch()['who'] ?? '');
q('INSERT INTO app_svc (ev,state,started_at,by_user) VALUES (?,?,?,?)', ["$rT-out", 'doing', $now, 'chofer']);
[$c] = $as($cb, "$rT-out", $before === 'Otro' ? 'Chofer' : 'Otro'); ok($c === 409 && (string)(q('SELECT who FROM cal_assign WHERE ev=?', ["$rT-out"])->fetch()['who'] ?? '') === $before, "jefe de choferes · un servicio ya empezado no cambia de chófer ($c)");
q('DELETE FROM app_svc WHERE ev=?', ["$rT-out"]);
ok(q("SELECT 1 FROM audit WHERE action='crew_assign'")->fetch() !== false, 'jefe de choferes · cada reparto queda en el registro');
$cb2 = app('chefnuevo', null, $FP); ok($cb2->go("$C/app/api/fleet")[0] === 403 && $cb2->go("$C/app/api/driver/fleet", ['_json' => true, 'id' => $uid('cal_users', 'chofer'), 'on' => true])[0] === 403 && $cb2->go("$C/app/api/accounts")[0] !== 200, 'jefe de choferes · no ve el mapa de dirección, no nombra jefes ni gestiona cuentas');
db()->exec("UPDATE cal_users SET active=0 WHERE username='chefnuevo'"); ok($as($cb, "$rT2-out", 'Chofer')[0] === 401, 'jefe de choferes · desactivado en Équipe: fuera al instante');

/* ---------- Chef des chauffeurs · promover a un chófer que ya existe (31-dic) ---------- */
$cu('promovido', 'driver'); $pid = $uid('cal_users', 'promovido'); $hist = q('SELECT pass_hash, created_at FROM cal_users WHERE id=?', [$pid])->fetch();
$lst = $jf->go("$A/users")[1]; ok(str_contains($lst, 'Chef des chauffeurs'), 'jefe de choferes · Équipe tiene apartado propio «Chef des chauffeurs»');
app('promovido'); ok($code === 200 && $as(app('promovido'), "$rT2-out", 'Chofer')[0] === 403, 'jefe existente · antes de promover no puede repartir');
$rcb = admin('recep'); $rcb->go("$A/users/c/$pid"); ok(($rcb->go("$A/users/c/$pid", ['do' => 'rank', 'rank' => 'fleet', 'csrf' => $rcb->csrf("$A/users/c/$pid")])[0]) !== 303 || (int)q('SELECT fleet FROM cal_users WHERE id=?', [$pid])->fetch()['fleet'] === 0, 'jefe existente · recepción no puede promover');
ok((int)q('SELECT fleet FROM cal_users WHERE id=?', [$pid])->fetch()['fleet'] === 0, 'jefe existente · recepción no cambió nada');
$jf->go("$A/users/c/$pid", ['do' => 'rank', 'rank' => 'fleet', 'csrf' => $jf->csrf("$A/users/c/$pid")]);
$af = q('SELECT * FROM cal_users WHERE id=?', [$pid])->fetch();
ok((int)$af['fleet'] === 1 && $af['role'] === 'driver' && $af['pass_hash'] === $hist['pass_hash'] && $af['created_at'] === $hist['created_at'] && $af['username'] === 'promovido', 'jefe existente · el propietario lo promueve y conserva usuario, clave e historial');
$pb = app('promovido'); ok($code === 200 && $pb->go("$C/app/api/crew/plan")[0] === 200, 'jefe existente · ya ve el reparto');
ok(str_contains($jf->go("$A/users")[1], 'Promovido'), 'jefe existente · sale en la lista');
$jf->go("$A/users/c/$pid", ['do' => 'rank', 'rank' => 'driver', 'csrf' => $jf->csrf("$A/users/c/$pid")]);
ok((int)q('SELECT fleet FROM cal_users WHERE id=?', [$pid])->fetch()['fleet'] === 0 && app('promovido')->go("$C/app/api/crew/plan")[0] === 403, 'jefe existente · quitarle el cargo le cierra el reparto al instante');

/* ---------- Alta sobre un nombre que ya tuvo otra cuenta (1-ene, «he creado a Khadija y no funciona») ---------- */
$KP = 'khadija-clave-2027';
$mkK = function (string $role, string $un, string $pw) use ($jf, $A) { $k = $jf->csrf("$A/users/new?role=$role"); return $jf->go("$A/users/new?role=$role", ['do' => 'create', 'role' => $role, 'name' => 'Khadija', 'username' => $un, 'password' => $pw, 'csrf' => $k, '_hdr' => ['X-Fetch: 1']]); };
$enters = function (string $un, string $pw) use (&$code, $C, $day) { $n = app($un, null, $pw); return $code === 200 && $n->go("$C/app/api/day?d=$day")[0] === 200; };
/* A · recepcionista antigua desactivada (usuario + usuario.app): el alta nueva con el mismo nombre entra */
q('INSERT INTO users (username,name,role,pass_hash,created_at,active) VALUES (?,?,?,?,?,0)', ['kha', 'Khadija vieja', 'reception', pw_hash('vieja-clave-000'), $now]);
q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at,active) VALUES (?,?,?,?,?,?,?,?,?,0)', ['kha.app', 'Khadija vieja', pw_hash('vieja-clave-000'), 'tr,ex,ac', 'edit', 0, 'boss', '', $now]);
$oldU = $uid('users', 'kha'); $oldC = $uid('cal_users', 'kha.app');
[$c, $t] = $mkK('gestion', 'kha', $KP); ok($c === 200 && str_contains((string)$t, '"ok":true'), "alta repetida · A · se crea aunque exista una cuenta antigua desactivada con ese nombre ($c)");
ok($enters('kha', $KP), 'alta repetida · A · la persona nueva entra en la app al instante');
$nk = q("SELECT * FROM cal_users WHERE username='kha.app'")->fetch(); ok($nk && (int)$nk['id'] !== $oldC && $nk['role'] === 'coord' && (int)$nk['active'] === 1, 'alta repetida · A · su acceso de app es nuevo y de Coordination (no hereda el de recepción)');
$ou = q('SELECT * FROM users WHERE id=?', [$oldU])->fetch(); $oc = q('SELECT * FROM cal_users WHERE id=?', [$oldC])->fetch();
ok($ou && !(int)$ou['active'] && $ou['username'] !== 'kha' && $oc && !(int)$oc['active'] && $oc['username'] === $ou['username'] . '.app', 'alta repetida · A · la cuenta antigua queda archivada, cerrada y con su historial');
app('kha', null, 'vieja-clave-000'); ok($code === 401, 'alta repetida · A · la clave antigua no abre nada');
app($ou['username'], null, 'vieja-clave-000'); ok($code === 401, 'alta repetida · A · la cuenta archivada tampoco entra');
$nkw = admin('kha'); ok($nkw->go("$A/users")[0] === 403 && $nkw->go("$A/stats")[0] === 403, 'alta repetida · A · en el admin web sigue siendo Coordination: sin Équipe ni estadísticas');
$nka = app('kha', null, $KP); ok($nka->go("$C/app/api/accounts")[0] !== 200 && !str_contains((string)$nka->go("$C/app/api/me")[1], '"admin_url":"http'), 'alta repetida · A · en la app no gestiona cuentas ni tiene pestaña Admin');
/* B · cuenta de app retirada del equipo (oculta en Équipe): el nombre vuelve a estar libre */
q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at,active,removed_at) VALUES (?,?,?,?,?,?,?,?,?,0,?)', ['khb', 'Retirada', pw_hash('vieja-clave-000'), 'tr', 'edit', 0, 'boss', '', $now, $now]);
[$c, $t] = $mkK('gestion', 'khb', $KP); ok($c === 200 && $enters('khb', $KP), "alta repetida · B · un nombre de una cuenta retirada se puede volver a usar y entra ($c)");
ok(q("SELECT role FROM cal_users WHERE username='khb.app'")->fetch()['role'] === 'coord' && !q("SELECT 1 FROM cal_users WHERE username='khb'")->fetch(), 'alta repetida · B · la retirada (dirección) no revive: la nueva es Coordination');
/* C · resto suelto «nombre.app» inactivo sin cuenta web: antes el alta decía «creado» y la app no abría */
q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at,active) VALUES (?,?,?,?,?,?,?,?,?,0)', ['khc.app', 'Resto', pw_hash('vieja-clave-000'), 'tr,ex,ac', 'edit', 0, 'boss', '', $now]);
[$c, $t] = $mkK('gestion', 'khc', $KP); ok($c === 200 && $enters('khc', $KP), "alta repetida · C · un resto «.app» inactivo no deja la cuenta nueva sin app ($c)");
ok(q("SELECT role FROM cal_users WHERE username='khc.app'")->fetch()['role'] === 'coord', 'alta repetida · C · el acceso nuevo es Coordination, no el resto de dirección');
/* D · cuenta ACTIVA con ese nombre: no se toca, y el aviso dice quién la tiene */
[$c, $t] = $mkK('gestion', 'coordi', $KP); ok($c === 422 && str_contains((string)$t, 'compte actif') && app('coordi')->go("$C/app/api/day?d=$day")[0] === 200, "alta repetida · D · un nombre de una cuenta activa se rechaza con aviso claro y esa cuenta sigue igual ($c)");
$cu('khd.app', 'boss', 'tr,ex,ac', 'edit'); [$c] = $mkK('gestion', 'khd', $KP); ok($c === 422 && !q("SELECT 1 FROM users WHERE username='khd'")->fetch() && app('khd.app')->go("$C/app/api/day?d=$day")[0] === 200, "alta repetida · D · un «.app» activo de otra persona no se pisa ni se crea media cuenta ($c)");
/* E · chófer y limpieza sobre un nombre retirado */
q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at,active,removed_at) VALUES (?,?,?,?,?,?,?,?,?,0,?)', ['khe', 'Chofer ido', pw_hash('vieja-clave-000'), '', 'view', 0, 'driver', '', $now, $now]);
$k = $jf->csrf("$A/users/new?role=driver"); [$c] = $jf->go("$A/users/new?role=driver", ['do' => 'create', 'role' => 'driver', 'name' => 'Chofer Nuevo K', 'username' => 'khe', 'password' => $KP, 'csrf' => $k, '_hdr' => ['X-Fetch: 1']]);
ok($c === 200 && $enters('khe', $KP), "alta repetida · E · chófer nuevo sobre un nombre retirado entra en la app ($c)"); ok(web('khe', null, $KP) && admin('khe')->go("$A/")[0] !== 200, 'alta repetida · E · el chófer sigue sin admin web');
/* F · usuario de 40 caracteres con rol de doble acceso: aviso, no media cuenta */
$long = str_repeat('k', 38); [$c] = $mkK('gestion', $long, $KP); ok($c === 422 && !q('SELECT 1 FROM users WHERE username=?', [$long])->fetch(), "alta repetida · F · identificador demasiado largo para «.app»: se avisa y no queda nada a medias ($c)");
/* G · la comprobación del servidor: si el acceso de la app no abre, no se dice «creado» */
require_once "$root/src/team_views.php";
ok(tm_can_enter('kha', $KP, 'gestion') === null && tm_can_enter('kha', 'otra-clave-mala', 'gestion') === 'administration' && tm_can_enter('khe', $KP, 'driver') === null, 'alta · la comprobación de entrada acierta con la clave buena y falla con la mala');
db()->exec("UPDATE cal_users SET active=0 WHERE username='kha.app'"); ok(tm_can_enter('kha', $KP, 'gestion') === 'application', 'alta · la comprobación detecta un acceso de app cerrado'); db()->exec("UPDATE cal_users SET active=1 WHERE username='kha.app'");

/* H · la Khadija ya creada a medias (cuenta web Gestion + resto «.app» de dirección cerrado): queda en regla sola, con su clave, y nunca con rango de dirección */
q('INSERT INTO users (username,name,role,pass_hash,created_at) VALUES (?,?,?,?,?)', ['khh', 'Khadija H', 'gestion', pw_hash($KP), $now]);
q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at,active) VALUES (?,?,?,?,?,?,?,?,?,0)', ['khh.app', 'Resto H', pw_hash('vieja-clave-000'), 'tr,ex,ac', 'edit', 1, 'boss', '', $now]);
app('khh', null, $KP); ok($code === 401, 'alta a medias · H · así estaba: creada, pero la app no abría');
q("DELETE FROM meta WHERE k='twin_heal_v1'"); twin_heal_migrate();
$hh = q("SELECT * FROM cal_users WHERE username='khh.app'")->fetch(); ok($hh && $hh['role'] === 'coord' && (int)$hh['active'] === 1 && $hh['name'] === 'Khadija H', 'alta a medias · H · la puesta al día le abre un acceso nuevo de Coordination');
ok($enters('khh', $KP), 'alta a medias · H · entra en la app con la clave que ya tenía, sin volver a crearla');
$hb = app('khh', null, $KP); ok($hb->go("$C/app/api/accounts")[0] !== 200 && !str_contains((string)$hb->go("$C/app/api/me")[1], '"admin_url":"http'), 'alta a medias · H · sin cuentas ni pestaña Admin (no hereda dirección)');
app('khh', null, 'vieja-clave-000'); ok($code === 401, 'alta a medias · H · la clave del resto antiguo no abre');
/* I · mismo caso arreglado desde la ficha: «Changer le mot de passe» */
q('INSERT INTO users (username,name,role,pass_hash,created_at) VALUES (?,?,?,?,?)', ['khi', 'Khadija I', 'gestion', pw_hash($KP), $now]);
q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at,active,removed_at) VALUES (?,?,?,?,?,?,?,?,?,0,?)', ['khi.app', 'Resto I', pw_hash('vieja-clave-000'), 'tr,ex,ac', 'edit', 1, 'boss', '', $now, $now]);
$ki = $uid('users', 'khi'); $jf->go("$A/users/a/$ki", ['do' => 'setpw', 'password' => 'nueva-clave-khi-1', 'csrf' => $jf->csrf("$A/users/a/$ki")]);
ok($enters('khi', 'nueva-clave-khi-1') && q("SELECT role FROM cal_users WHERE username='khi.app'")->fetch()['role'] === 'coord', 'alta a medias · I · cambiar la clave en la ficha deja la app abierta, como Coordination');
/* J · una cuenta de app aparte y activa con el mismo nombre no se duplica ni se toca */
ok(twin_heal(q("SELECT * FROM users WHERE username='doblon'")->fetch()) === 'doublon' && !q("SELECT 1 FROM cal_users WHERE username='doblon.app'")->fetch(), 'alta a medias · J · con cuenta de app aparte (doblón) no se crea otra');
/* K · desactivar sigue cerrando todo, al instante */
$jf->go("$A/users/a/$ki", ['do' => 'toggle', 'csrf' => $jf->csrf("$A/users/a/$ki")]); app('khi', null, 'nueva-clave-khi-1'); ok($code === 401, 'alta a medias · K · desactivada en Équipe: fuera de la app al instante');
$jf->go("$A/users/a/$ki", ['do' => 'toggle', 'csrf' => $jf->csrf("$A/users/a/$ki")]); ok($enters('khi', 'nueva-clave-khi-1'), 'alta a medias · K · reactivada: vuelve a entrar');
$wipe();   // la base se comparte con las demás pruebas
echo $fail ? "\n$fail fallo(s) de $n.\n" : "Todo correcto ($n comprobaciones).\n"; exit($fail ? 1 : 0);
