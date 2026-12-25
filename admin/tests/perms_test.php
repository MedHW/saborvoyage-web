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
    'secret' => 'test-secret', 'admin_url' => $A, 'calendar_url' => $C, 'public_url' => 'https://saborvoyage.test/', 'payments' => ['gateway' => 'none'], 'notify_email' => 't@example.com', 'mail_from' => 'n@example.com', 'files_dir' => "$tmp/files"], true) . ';');
$srv = [];
register_shutdown_function(function () use ($conf, &$srv, $tmp) { @unlink($conf); foreach ($srv as $s) proc_terminate($s); foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir((string)$f) : @unlink((string)$f); @rmdir($tmp); });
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
$pages = ['/reservations', "/reservations/$rT", '/reservations.csv', '/clients', '/stats', '/bureaucratie', '/promos', '/ambassadeurs', '/moyens-paiement', '/telegram', '/calendriers', '/trash', '/log', '/users', '/taches', '/a-venir', '/contenu', '/chauffeur', '/reservations-externes', '/users/roles', '/suivi'];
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

/* ---------- 3b. Dossier d'un service : étapes du chauffeur, photos privées, validation ---------- */
$im = imagecreatetruecolor(320, 240); imagefill($im, 0, 0, imagecolorallocate($im, 200, 180, 150)); imagestring($im, 5, 20, 100, 'MANIFESTE Dupont ' . mt_rand(), imagecolorallocate($im, 0, 0, 0)); ob_start(); imagejpeg($im, null, 80); $jpg = 'data:image/jpeg;base64,' . base64_encode(ob_get_clean());
$rT3 = $mk('transfer', $P, 'x'); q('INSERT INTO cal_assign (ev,who,by_user,updated_at) VALUES (?,?,?,?)', ["$rT3-out", 'Chofer', 'x', $now]);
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
ok($do($dr, 'arrive')[0] === 409, 'dossier · pas d\'arrivée avant l\'état de la voiture');
ok($do($dr, 'car', ['checks' => array_fill_keys(['oil', 'battery', 'brakes', 'adblue', 'washer', 'tyres', 'lights'], 0)])[0] === 200, 'dossier · voiture');
ok($do($dr, 'expense', ['cat' => 'fuel', 'amount' => '61,50', 'img' => $jpg, 'text' => 'Plein Dupont'])[0] === 200, 'dossier · dépense');
ok($do($dr, 'send', ['tip' => '33'])[0] === 409, 'dossier · pas d\'envoi avant la fin');
ok($do($dr, 'arrive')[0] === 200 && $do($dr, 'odo_end', ['km' => '44000', 'img' => $jpg])[0] === 400, 'dossier · compteur final inférieur refusé');
ok($do($dr, 'odo_end', ['km' => '45040', 'img' => $jpg])[0] === 200 && $do($dr, 'send', ['tip' => '33', 'cur' => 'EUR', 'stars' => 4])[0] === 200, 'dossier · envoyé');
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
ok(app('chofer')->go("$C/app/api/start", ['_json' => true, 'ev' => "$rT-out"])[0] !== 200, 'ancien bouton « commencer » fermé aux chauffeurs');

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
/* ---------- Clave corta (menos de 10): solo puede pedir su clave nueva, en la app y en la web ---------- */
$cu('corta', 'driver'); q("UPDATE cal_users SET pass_hash=? WHERE username='corta'", [pw_hash('1234')]);
$w1 = new Nav; $r = $w1->go("$C/app/api/login", ['_json' => true, 'username' => 'corta', 'password' => '1234', 'keep' => true]);
ok($r[0] === 200 && ($r[2]['weak'] ?? false) === true, 'clave corta: la app entra solo en modo cambio obligatorio');
foreach (['day', 'sync', 'bank', 'fleet', 'range?from=' . $day . '&to=' . $day] as $ep) ok($w1->go("$C/app/api/$ep")[0] === 401, "clave corta: /app/api/$ep negado (401)");
ok(str_contains($w1->go("$C/")[1], 'action="/login"') && !str_contains($w1->go("$C/")[1], 'Marca Dupont'), 'clave corta: el calendario web no se abre con ese aparato');
$r = $w1->go("$C/app/api/pwnew", ['_json' => true]); $np = (string)($r[2]['pw'] ?? '');
ok($r[0] === 200 && strlen($np) === 10, 'clave corta: pide su clave nueva de 10 caracteres');
ok($w1->go("$C/app/api/day")[0] === 200 && $w1->go("$C/app/api/pwnew", ['_json' => true])[0] === 403, 'tras cambiarla: la app funciona y ya no puede pedir otra sin clave');
$w2 = new Nav; ok($w2->go("$C/app/api/login", ['_json' => true, 'username' => 'corta', 'password' => '1234'])[0] === 401 && ($w2->go("$C/app/api/login", ['_json' => true, 'username' => 'corta', 'password' => $np])[2]['weak'] ?? false) === false, 'la clave corta ya no entra; la nueva sí, sin modo obligatorio');
$w3 = new Nav; $w3->go("$C/app/api/pwnew", ['_json' => true]); ok($w3->go("$C/app/api/pwnew", ['_json' => true])[0] === 401, 'pwnew sin sesión: 401');
q("UPDATE cal_users SET pass_hash=? WHERE username='corta'", [pw_hash('1234')]);
$w4 = new Nav; $w4->go("$C/login", ['csrf' => $w4->csrf("$C/login"), 'username' => 'corta', 'password' => '1234']);
$r = $w4->go("$C/"); ok(!str_contains($r[1], 'Marca Dupont') && $w4->go("$C/api/events?c=tr&from=$day&to=$day")[0] === 403, 'clave corta en la web: solo se puede cambiar la clave');
$r = $w4->go("$C/password"); ok($r[0] === 200 && str_contains($r[1], 'minlength="10"'), 'clave corta en la web: /password pide 10 caracteres');
$r = $w4->go("$C/password", ['csrf' => $w4->csrf("$C/password"), 'cur' => '1234', 'new' => 'corta2', 'rep' => 'corta2']); ok(!str_contains($r[1], 'class="ok"'), 'la web rechaza una clave nueva de menos de 10');
q("DELETE FROM cal_users WHERE username='corta'");
$wipe();   // la base se comparte con las demás pruebas
echo $fail ? "\n$fail fallo(s) de $n.\n" : "Todo correcto ($n comprobaciones).\n"; exit($fail ? 1 : 0);
