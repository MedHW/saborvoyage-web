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
    'secret' => 'test-secret', 'admin_url' => $A, 'calendar_url' => $C, 'public_url' => 'https://saborvoyage.test/', 'payments' => ['gateway' => 'none'], 'notify_email' => 't@example.com', 'mail_from' => 'n@example.com'], true) . ';');
$srv = [];
register_shutdown_function(function () use ($conf, &$srv, $tmp) { @unlink($conf); foreach ($srv as $s) proc_terminate($s); array_map('unlink', glob("$tmp/*")); @rmdir($tmp); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis'] as $f) require_once "$root/src/$f.php";
foreach (['notify', 'support', 'passkey', 'teamcal', 'app', 'vehicle', 'tgdrv'] as $f) require_once "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $fail = 0; $n = 0;
function ok(bool $c, string $w): void { global $fail, $n; $n++; if (!$c) { $fail++; echo " FAIL $w\n"; } elseif (getenv('SV_V')) echo "  ok  $w\n"; }

$wipe = function () { if (!getenv('SV_RESET') || !is_mysql()) return; db()->exec('SET FOREIGN_KEY_CHECKS=0'); foreach (db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) db()->exec("DROP TABLE `$t`"); };
$wipe();
create_schema(); ensure_booking_schema(); ensure_bureau_schema(); promo_ensure(); mad_mark(); ensure_tc_schema(); ensure_app_schema();
$seed = json_decode(file_get_contents("$root/src/seed.json"), true);
foreach (['acc', 'exc', 'fleet', 'loc', 'tarif'] as $k) foreach ($seed[$k] ?? [] as $i => $d) { $id = $d['id']; unset($d['id']); $d['o'] = $i; doc_put($k, $id, $d, 'install'); }
db()->exec('DELETE FROM bookings'); db()->exec('DELETE FROM users'); db()->exec('DELETE FROM cal_users');

/* ---------- Personas ---------- */
const PW = 'clave-de-prueba-1'; $now = gmdate('Y-m-d H:i:s');
$adm = function (string $u, string $role, ?string $scope = null) use ($now) { q('INSERT INTO users (username,name,role,pass_hash,created_at,scope) VALUES (?,?,?,?,?,?)', [$u, ucfirst($u), $role, pw_hash(PW), $now, $scope]); };
$cu = function (string $u, string $role, string $cals = '', string $level = 'view', string $scope = '') use ($now) { q('INSERT INTO cal_users (username,name,pass_hash,cals,level,tasks,role,scope,created_at) VALUES (?,?,?,?,?,?,?,?,?)', [$u, ucfirst($u), pw_hash(PW), $cals, $level, 0, $role, $scope, $now]); };
$adm('jefe', 'owner'); $adm('lector', 'viewer'); $adm('soloresa', 'viewer', 'resa'); $adm('nada', 'viewer', '-'); $adm('recep', 'reception');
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
        $j = is_array($body) && ($body['_json'] ?? false); unset($body['_json']);
        curl_setopt_array($this->ch, [CURLOPT_URL => $url, CURLOPT_HTTPHEADER => $j ? ['Content-Type: application/json', 'X-SV-App: 1'] : []]);
        if ($body === null) curl_setopt($this->ch, CURLOPT_HTTPGET, true); else curl_setopt_array($this->ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $j ? json_encode($body ?: new stdClass) : http_build_query($body)]);
        $b = (string)curl_exec($this->ch); return [(int)curl_getinfo($this->ch, CURLINFO_HTTP_CODE), $b, json_decode($b, true)];
    }
    function csrf(string $url): string { return preg_match('/name="csrf" value="([^"]+)"/', $this->go($url)[1], $m) ? $m[1] : ''; }
}
function admin(string $as): Nav { global $A; $n = new Nav; $n->go("$A/__in?as=$as"); return $n; }
function app(string $u, ?Nav $n = null, string $pw = PW): Nav { global $C, $code; $n ??= new Nav; $code = $n->go("$C/app/api/login", ['_json' => true, 'username' => $u, 'password' => $pw, 'keep' => true])[0]; return $n; }
function web(string $u, ?Nav $n = null, string $pw = PW): Nav { global $C, $code; $n ??= new Nav; $code = $n->go("$C/login", ['csrf' => $n->csrf("$C/login"), 'username' => $u, 'password' => $pw])[0]; return $n; }
function leaks(string $b): string { $z = preg_replace('/\s|&nbsp;|\x{202f}|\x{00a0}|\\\\u202f|\\\\u00a0/u', '', $b) ?? $b; return (str_contains($b, 'leakmail') ? 'correo ' : '') . (preg_match('/7771(?!\d)|777100|2222(?!\d)|222200|5549|554900/', $z) ? 'importe ' : ''); }

/* ---------- 1. Administración: quién abre qué ---------- */
$pages = ['/reservations', "/reservations/$rT", '/reservations.csv', '/clients', '/stats', '/bureaucratie', '/promos', '/ambassadeurs', '/moyens-paiement', '/telegram', '/calendriers', '/trash', '/log', '/users', '/taches', '/a-venir', '/contenu', '/chauffeur', '/reservations-externes', '/users/roles'];
$open = [   // lo que cada uno SÍ puede abrir; todo lo demás debe negarse
    'jefe' => $pages,
    'recep' => ['/contenu', '/users', '/reservations-externes'],
    'soloresa' => ['/reservations', "/reservations/$rT", '/clients', '/reservations-externes'],   // sin exportación
    'nada' => [],
];
foreach ($open as $as => $yes) { $b = admin($as);
    foreach ($pages as $p) { [$c, $t] = $b->go($A . $p); ok(in_array($p, $yes, true) ? $c === 200 : $c !== 200, "admin · $as · $p → $c"); if (!in_array($p, $yes, true)) ok(leaks($t) === '' && !str_contains($t, 'Dupont'), "admin · $as · $p sin datos en la negativa"); } }
$b = new Nav; foreach ($pages as $p) { [$c, $t] = $b->go($A . $p); ok($c !== 200 && !str_contains($t, 'Dupont'), "admin · sin sesión · $p → $c"); }
$b = admin('recep'); [, $t] = $b->go("$A/users"); ok(!str_contains($t, 'Jefe') && str_contains($t, 'Chofer'), 'recepción solo ve a los chóferes en Équipe');
$uid = fn(string $t, string $u) => (int)q("SELECT id FROM $t WHERE username=?", [$u])->fetch()['id'];
ok($b->go("$A/users/a/" . $uid('users', 'jefe'))[0] === 403 && $b->go("$A/users/c/" . $uid('cal_users', 'coordi'))[0] === 403, 'recepción no abre la ficha de dirección ni de coordinación');
$b = admin('lector'); foreach (['/calendriers', '/telegram', '/promos', '/users'] as $p) { [, $t] = $b->go($A . $p); ok(!preg_match('/\.ics\?|[?&]t=[A-Za-z0-9_-]{16,}/', $t), "lectura · $p sin enlaces secretos"); }
$sc = $uid('users', 'nada'); [$c] = $b->go("$A/users/a/$sc", ['do' => 'role', 'role' => 'owner', 'csrf' => 'x']); ok(q('SELECT role FROM users WHERE id=?', [$sc])->fetch()['role'] === 'viewer', 'lectura no cambia roles');

$csrf = admin('lector'); [$c, $t] = $csrf->go("$A/reservations-externes", ['do' => 'create', 'kind' => 'transfer', 'csrf' => 'x']); ok($c === 403, 'lectura no crea reservas externas');
foreach (['jefe' => true, 'recep' => true, 'lector' => false, 'soloresa' => false, 'nada' => false] as $as => $y) ok((admin($as)->go("$A/api/lieux?q=x")[0] !== 403) === $y, "búsqueda de lugares · $as");
$b = admin('recep'); [, $t] = $b->go("$A/reservations-externes"); ok(leaks($t) === '', 'recepción: reservas externas sin importes');

/* ---------- 2. App: cada uno solo lo suyo ---------- */
$want = ['mohamed' => ['admin', true, true, true], 'recep' => ['admin', true, false, true], 'coordi' => ['admin', false, false, false], 'chofer' => ['driver', false, false, false]];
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
$wipe();   // la base se comparte con las demás pruebas
echo $fail ? "\n$fail fallo(s) de $n.\n" : "Todo correcto ($n comprobaciones).\n"; exit($fail ? 1 : 0);
