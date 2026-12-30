<?php
declare(strict_types=1);
/* Rang Ménage: logique (étapes, états, droits) et murs HTTP, en entrant avec CHAQUE rôle.
   Comprueba la matriz de páginas, que ningún importe ni correo llega a quien no toca, y los cruces entre cuentas (administración ↔ app).
   Uso: php admin/tests/perms_test.php   (SQLite temporal; con SV_DSN/SV_USER/SV_PASS/SV_RESET=1, MariaDB como en CI) */
$root = dirname(__DIR__); $cal = dirname($root) . '/calendar'; $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe (serveur réel ?).\n"); exit(2); }
$tmp = sys_get_temp_dir() . '/sv_clean_' . getmypid(); mkdir($tmp);
$pa = (int)(getenv('SV_PORT') ?: 8797); $pc = $pa + 1; $A = "http://127.0.0.1:$pa"; $C = "http://127.0.0.1:$pc";
file_put_contents($conf, '<?php return ' . var_export(['dsn' => getenv('SV_DSN') ?: "sqlite:$tmp/t.db", 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null,
    'secret' => 'test-secret', 'essai_env' => true, 'admin_url' => $A, 'calendar_url' => $C, 'public_url' => 'https://saborvoyage.test/', 'payments' => ['gateway' => 'none'], 'notify_email' => 't@example.com', 'mail_from' => 'n@example.com', 'files_dir' => "$tmp/files", 'gs_fixture' => "$root/tests/gs_fixture"], true) . ';');
$srv = [];
register_shutdown_function(function () use ($conf, &$srv, $tmp) { @unlink($conf); foreach ($srv as $s) proc_terminate($s); foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir((string)$f) : @unlink((string)$f); @rmdir($tmp); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis'] as $f) require_once "$root/src/$f.php";
foreach (['notify', 'support', 'passkey', 'teamcal', 'app', 'vehicle', 'tgdrv', 'cv', 'clean', 'clean_views'] as $f) require_once "$root/src/$f.php";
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
$adm('jefe', 'owner'); $adm('gestor', 'manager'); $adm('lector', 'viewer'); $adm('soloresa', 'viewer', 'resa'); $adm('nada', 'viewer', '-'); $adm('recep', 'reception');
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
    function put(string $url, array $body, string $csrf): array {
        curl_setopt_array($this->ch, [CURLOPT_URL => $url, CURLOPT_CUSTOMREQUEST => 'PUT', CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF: ' . $csrf]]);
        $b = (string)curl_exec($this->ch); curl_setopt($this->ch, CURLOPT_CUSTOMREQUEST, null); return [(int)curl_getinfo($this->ch, CURLINFO_HTTP_CODE), $b, json_decode($b, true)];
    }
    function post(string $url, array $body, string $csrf): array {   // POST JSON con la cabecera X-CSRF, como el panel
        curl_setopt_array($this->ch, [CURLOPT_URL => $url, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF: ' . $csrf]]);
        $b = (string)curl_exec($this->ch); return [(int)curl_getinfo($this->ch, CURLINFO_HTTP_CODE), $b, json_decode($b, true)];
    }
    function csrf(string $url): string { return preg_match('/name="csrf" value="([^"]+)"/', $this->go($url)[1], $m) ? $m[1] : ''; }
}
function admin(string $as): Nav { global $A; $n = new Nav; $n->go("$A/__in?as=$as"); return $n; }
function app(string $u, ?Nav $n = null, string $pw = PW): Nav { global $C, $code; $n ??= new Nav; $code = $n->go("$C/app/api/login", ['_json' => true, 'username' => $u, 'password' => $pw, 'keep' => true])[0]; return $n; }
function web(string $u, ?Nav $n = null, string $pw = PW): Nav { global $C, $code; $n ??= new Nav; $code = $n->go("$C/login", ['csrf' => $n->csrf("$C/login"), 'username' => $u, 'password' => $pw])[0]; return $n; }
function leaks(string $b): string { $z = preg_replace('/\s|&nbsp;|\x{202f}|\x{00a0}|\\\\u202f|\\\\u00a0/u', '', $b) ?? $b; return (str_contains($b, 'leakmail') ? 'correo ' : '') . (preg_match('/7771(?!\d)|777100|2222(?!\d)|222200|5549|554900/', $z) ? 'importe ' : ''); }

/* ---------- Personas del ménage ---------- */
$cu('limpia', 'clean'); $cu('limpia2', 'clean');
$U = fn(string $un) => q('SELECT * FROM cal_users WHERE username=?', [$un])->fetch();
$K1 = 'majorelle--u1'; $K2 = 'majorelle--u2'; $today = today_ma(); $d = fn(int $n) => date('Y-m-d', strtotime("$today $n days"));
ok(isset(cl_apts()[$K1]) && isset(cl_apts()[$K2]), 'seed · los apartamentos de prueba existen');
$bk = function (string $key, string $a, string $b) use ($now) { [$it, $un] = explode('--', $key);
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_c) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [new_ref('acc'), 'acc', 'paid', 'full', 'MAD', 777100, 777100, 'MAD', 777100, 'Marca Dupont', 'secreto@leakmail.test', '+212698765432', 'fr', $it, $un, 'Apt', $a, $b, json_encode(['guests' => 2]), 'payzone', '', '127.0.0.1', $now, $now, 777100]); };
db()->exec("DELETE FROM bookings WHERE kind='acc'");

/* ---------- 1. Estado calculado ---------- */
ok(cl_state($K1)['state'] === 'ready', 'estado · sin reservas = listo');
$bk($K1, $d(-1), $d(2)); $s = cl_state($K1); ok($s['state'] === 'occupied' && $s['until'] === $d(2), 'estado · ocupado hasta la salida');
db()->exec("DELETE FROM bookings WHERE kind='acc'"); $bk($K1, $d(-3), $d(-1)); $bk($K1, $d(3), $d(5));
$s = cl_state($K1); ok($s['state'] === 'clean' && $s['next'] === $d(3), 'estado · salió y no hay limpieza = falta limpiar; muestra la próxima entrada');
$bk($K2, $d(2), $d(4)); ok(cl_state($K2)['state'] === 'ready' && cl_state($K2)['next'] === $d(2), 'estado · libre con entrada futura = listo');
ok(cl_task_create($U('mohamed'), $K1, $today, '11:30', '14:30', (int)$U('limpia')['id']) === '', 'tarea · la dirección crea un ménage');
ok(cl_task_create($U('mohamed'), 'nope--x', $today, '11:30', '14:30', 0) === 'apt' && cl_task_create($U('mohamed'), $K1, 'x', '11:30', '14:30', 0) === 'time' && cl_task_create($U('mohamed'), $K1, $today, '14:30', '11:30', 0) === 'time' && cl_task_create($U('mohamed'), $K1, $today, '11:30', '14:30', (int)$U('chofer')['id']) === 'who', 'tarea · apartamento, horas y persona inválidos se rechazan (un chófer no puede ser asignado)');
$T1 = (int)q("SELECT id FROM cl_task WHERE apt=? AND uid=?", [$K1, $U('limpia')['id']])->fetch()['id'];
$fut = cl_task_create($U('mohamed'), $K1, $d(1), '11:30', '14:30', (int)$U('limpia')['id']); $TF = (int)q("SELECT MAX(id) m FROM cl_task")->fetch()['m'];

ok((int)q("SELECT COUNT(*) c FROM app_msg WHERE user_id=? AND kind='clean'", [$U('limpia')['id']])->fetch()['c'] >= 1 && !str_contains((string)q("SELECT body FROM app_msg WHERE kind='clean' LIMIT 1")->fetch()['body'], 'Dupont'), 'aviso · la persona asignada recibe el aviso, sin datos de clientes');

/* ---------- 2. Etapas: orden, dueño, contenido ---------- */
$a = fn(array $u, int $id, string $act, array $in = []) => clean_act($u, $id, $act, $in)[1];
ok($a($U('limpia'), $T1, 'start') === 'order' && $a($U('limpia'), $T1, 'issues') === 'order' && $a($U('limpia'), $T1, 'zzz') === 'order', 'etapas · no se salta ninguna');
ok($a($U('limpia2'), $T1, 'out') === 'notmine' && $a($U('chofer'), $T1, 'out') === 'forbidden' && $a($U('coordi'), $T1, 'out') === 'forbidden', 'etapas · solo la persona asignada; chófer y coordinación, nada');
ok($a($U('limpia'), $TF, 'out') === 'early', 'etapas · no antes del día previsto');
ok($a($U('limpia'), $T1, 'out') === '' && $a($U('limpia'), $T1, 'out') === 'order', 'etapas · un segundo envío no repite la etapa');
ok($a($U('limpia'), $T1, 'start') === '' && $a($U('limpia'), $T1, 'clean') === '', 'etapas · llegada y ménage');
db()->exec("DELETE FROM cl_apt"); q('INSERT INTO cl_apt (apt,eq,access,note,updated_at,updated_by) VALUES (?,?,?,?,?,?)', [$K1, json_encode(['ac', 'pool', 'nada']), 'Caja de llaves 1234', 'Nota', $now, 't']);
$ch = cl_checks_for($K1); ok(in_array('e_ac', array_column($ch, 'k'), true) && in_array('e_pool', array_column($ch, 'k'), true) && !in_array('e_nada', array_column($ch, 'k'), true) && in_array('c_products', array_column($ch, 'k'), true), 'controles · base + un control por equipamiento activo de ESTE apartamento');
ok(!in_array('e_ac', array_column(cl_checks_for($K2), 'k'), true), 'controles · otro apartamento no hereda el equipamiento');
ok($a($U('limpia'), $T1, 'checks', ['checks' => ['c_products' => 1]]) === 'checks', 'controles · hay que contestar a todos');
$all = []; foreach ($ch as $c) $all[$c['k']] = 1; $all['e_pool'] = 0;
ok($a($U('limpia'), $T1, 'checks', ['checks' => $all + ['hack' => 1]]) === '' && !isset(json_decode((string)cl_task_row($T1)['checks'], true)['hack']) && json_decode((string)cl_task_row($T1)['checks'], true)['e_pool'] === 0, 'controles · guardados; claves inventadas ignoradas; «falta» se conserva');
ok($a($U('limpia'), $T1, 'issues', ['kinds' => ['other'], 'note' => '']) === 'note', 'problemas · «Autre» exige descripción');
ok($a($U('limpia'), $T1, 'issues', ['kinds' => ['leak', 'access', 'inventado', 'other'], 'note' => 'Grifo', 'block' => 1]) === '', 'problemas · varios a la vez');
$iss = q('SELECT * FROM cl_issue WHERE apt=?', [$K1])->fetchAll(); ok(count($iss) === 1 && $iss[0]['kinds'] === 'leak,access,other' && (int)$iss[0]['block'] === 1, 'problemas · se guardan los válidos, sin los inventados');
ok(cl_task_row($T1)['state'] === 'done' && $a($U('limpia'), $T1, 'out') === 'done', 'etapas · terminado: nada más se envía');
ok(cl_state($K1)['state'] === 'inactive', 'estado · un problema que bloquea deja el apartamento inactivo aunque esté limpio');
q('UPDATE cl_issue SET solved_at=? WHERE apt=?', [$now, $K1]); ok(cl_state($K1)['state'] === 'ready' || cl_state($K1)['state'] === 'clean', 'estado · resuelto vuelve a estar disponible');
ok(cl_state($K1)['state'] === 'ready', 'estado · ménage hecho tras la salida = listo');
$v = cl_task_view(cl_task_row($T1), cl_apts()); ok(!str_contains(json_encode(clean_day_payload($U('limpia'), $today)), 'Dupont') && leaks(json_encode(clean_day_payload($U('limpia'), $today))) === '', 'payload · ni clientes ni importes');

/* ---------- 3. Muros HTTP: la app ---------- */
cl_task_create($U('mohamed'), $K2, $today, '12:00', '15:00', (int)$U('limpia2')['id']); $T2 = (int)q("SELECT MAX(id) m FROM cl_task")->fetch()['m'];
cl_task_create($U('mohamed'), $K1, $today, '16:00', '18:00', (int)$U('limpia')['id']); $T3 = (int)q("SELECT MAX(id) m FROM cl_task")->fetch()['m'];
$g = app('limpia'); ok($code === 200, "app · la persona de ménage entra → $code");
[$c, $t, $j] = $g->go("$C/app/api/day"); ok($c === 200 && ($j['role'] ?? '') === 'clean' && ($j['tabs'] ?? []) === ['day', 'acc'], 'app · día: rol clean, solo pestañas Jour y Compte');
ok(array_column($j['tasks'] ?? [], 'id') === [$T3] || in_array($T3, array_column($j['tasks'] ?? [], 'id'), true), 'app · ve su tarea');
ok(!in_array($T2, array_column($j['tasks'] ?? [], 'id'), true) && !str_contains($t, 'Dupont') && leaks($t) === '' && ($j['services'] ?? null) === [], 'app · ni la tarea de otra persona, ni clientes, ni importes, ni servicios');
$g2 = app('limpia2'); [, $t2, $j2] = $g2->go("$C/app/api/day"); ok(in_array($T2, array_column($j2['tasks'] ?? [], 'id'), true) && !in_array($T3, array_column($j2['tasks'] ?? [], 'id'), true), 'app · la otra persona ve solo lo suyo');
$GETS = ['range?from=' . $today . '&to=' . $today, 'search?q=Marca', 'feed?d=' . $today, 'inbox', 'fleet', 'crew', 'cars', 'bank', 'reviews', 'guesser', 'loc', 'chat', 'veh', "task?ev=$rT-out", 'file?id=1', 'admin/link'];
foreach ($GETS as $p) { [$c, $t] = $g->go("$C/app/api/$p"); ok($c === 403 && !str_contains($t, 'Dupont') && leaks($t) === '', "app · ménage · GET $p → $c"); }
$POSTS = ['assign' => ['ev' => "$rT-out", 'who' => 'Chofer'], 'start' => ['ev' => "$rT-out"], 'finish' => ['ev' => "$rT-out"], 'task' => ['ev' => "$rT-out", 'act' => 'start'], 'msg' => ['to' => 1, 'body' => 'x'], 'note' => ['ev' => "$rT-out", 'text' => 'x'], 'issue' => ['ev' => "$rT-out"], 'time' => ['ev' => "$rT-out", 't' => '10:00'], 'cico' => ['ev' => "$rA-in"],
    'driver/create' => ['name' => 'Intruso'], 'driver/fleet' => ['id' => 1, 'on' => 1], 'pw/ask' => [], 'poli/role' => ['role' => 'boss'], 'read' => ['id' => 1], 'chat' => ['to' => 1, 'body' => 'x'], 'bank/collab' => ['x' => 1], 'collect' => ['ev' => "$rT-out"], 'ping' => ['ev' => "$rT-out"], 'guesser/event' => ['do' => 'add', 'title' => 'x', 'd1' => '2027-03-01'], 'car/add' => ['name' => 'x']];
foreach ($POSTS as $p => $b) { [$c, $t] = $g->go("$C/app/api/$p", ['_json' => true] + $b); ok($c === 403 && leaks($t) === '', "app · ménage · POST $p → $c"); }
ok((int)q("SELECT COUNT(*) c FROM cal_users WHERE name='Intruso'")->fetch()['c'] === 0, 'app · ménage · nada se creó por la puerta de atrás');
[$c] = $g->go("$C/app/api/clean/act", ['_json' => true, 'id' => $T2, 'act' => 'out']); ok($c === 403 && cl_task_row($T2)['stage'] === 'out', "app · no puede tocar el ménage de otra persona → $c");
[$c, , $ja] = $g->go("$C/app/api/clean/act", ['_json' => true, 'id' => $T3, 'act' => 'out']); ok($c === 200 && ($ja['task']['stage'] ?? '') === 'start', "app · hace su etapa → $c");
[$c] = $g->go("$C/app/api/clean/act", ['_json' => true, 'id' => $T3, 'act' => 'out']); ok($c === 409, "app · etapa repetida → $c");
ok((new Nav)->go("$C/app/api/clean/act", ['_json' => true, 'id' => $T3, 'act' => 'start'])[0] === 401, 'app · sin sesión → 401');
[$c] = (new Nav)->go("$C/app/api/clean/act", ['id' => $T3, 'act' => 'start']); ok($c !== 200, 'app · sin la cabecera de la app no pasa');
foreach (['chofer', 'lidercoch', 'coordi', 'mohamed', 'recep.app'] as $un) { $o = app($un); [$c, $t] = $o->go("$C/app/api/clean/act", ['_json' => true, 'id' => $T3, 'act' => 'start']); ok($c !== 200 && cl_task_row($T3)['stage'] === 'start', "app · $un no puede usar el ménage de otro → $c"); [, $t, $oj] = $o->go("$C/app/api/day"); ok(!str_contains($t, '"tasks"') && ($oj['role'] ?? '') !== 'clean', "app · $un · su día no cambia"); }
/* ---------- 4. Calendario web ---------- */
$w = web('limpia'); [$c, $t] = $w->go("$C/"); ok(!str_contains($t, 'Dupont') && !str_contains($t, 'Marca') && leaks($t) === '', 'web · el ménage no abre el calendario');
[$c] = $w->go("$C/api/events?from=$today&to=$today"); ok($c === 401 || $c === 404 || $c === 403, "web · ni la API del calendario → $c");
$w = new Nav; [$c, $t] = $w->go("$C/login", ['csrf' => $w->csrf("$C/login"), 'username' => 'limpia', 'password' => PW]); [$c2, $t2] = $w->go("$C/"); ok(!str_contains($t2, 'Marca') && ($c2 === 200 ? str_contains($t2, 'name="password"') : true), 'web · tras entrar sigue en la pantalla de acceso');
/* ---------- 5. Administración: solo la dirección ---------- */
foreach (['jefe' => true, 'gestor' => true, 'recep' => false, 'lector' => false, 'soloresa' => false, 'nada' => false] as $as => $yes) {
    $b = admin($as); foreach (['/appartements', "/appartements/fiche?k=$K1", '/appartements/reglages'] as $p) { [$c, $t] = $b->go($A . $p); ok($yes ? $c === 200 : ($c !== 200 && !str_contains($t, 'Majorelle') && !str_contains($t, 'Mohamed')), "admin · $as · $p → $c"); } }
foreach (['/appartements', "/appartements/fiche?k=$K1"] as $p) { [$c, $t] = (new Nav)->go($A . $p); ok($c !== 200 && !str_contains($t, 'Majorelle'), "admin · sin sesión · $p → $c"); }
foreach (['recep', 'lector', 'soloresa', 'nada'] as $as) { $b = admin($as); [$c] = $b->go("$A/appartements/fiche?k=$K1", ['csrf' => 'x', 'do' => 'block', 'note' => 'x']); [$c2] = $b->go("$A/appartements/planifier", ['csrf' => 'x']); [$c3] = $b->go("$A/appartements/reglages", ['csrf' => 'x']);
    ok($c !== 200 && $c2 !== 200 && $c3 !== 200 && (int)q("SELECT COUNT(*) c FROM cl_issue WHERE note='x'")->fetch()['c'] === 0, "admin · $as no puede escribir en Appartements ($c/$c2/$c3)"); }
$b = admin('gestor'); $tok = $b->csrf("$A/appartements");
[$c] = $b->go("$A/appartements/fiche?k=$K2", ['csrf' => 'malo', 'do' => 'block']); ok($c === 403, "admin · sin token CSRF válido → $c");
[$c] = $b->go("$A/appartements/fiche?k=$K2", ['csrf' => $tok, 'do' => 'save', 'eq' => ['tv', 'wifi', 'inventado'], 'access' => 'Código X', 'note' => 'Hola']); $r = cl_apt_row($K2); ok($r['eq'] === ['tv', 'wifi'] && $r['access'] === 'Código X', 'admin · la dirección guarda equipamiento (solo claves válidas) y acceso');
[$c] = $b->go("$A/appartements/fiche?k=$K2", ['csrf' => $tok, 'do' => 'block', 'note' => 'Corte de agua']); ok(cl_state($K2)['state'] === 'inactive', 'admin · desactivar manualmente');
$iid = (int)cl_state($K2)['issues'][0]['id']; $b->go("$A/appartements/fiche?k=$K2", ['csrf' => $tok, 'do' => 'solve', 'id' => $iid]); ok(cl_state($K2)['state'] !== 'inactive', 'admin · marcar resuelto lo reactiva');
$b->go("$A/appartements/reglages", ['csrf' => $tok, 'checks' => [['k' => 'products', 'l' => ['Productos', 'Products', 'Productos', 'مواد']]], 'problems' => [['k' => 'leak', 'l' => ['Fuite', 'Leak', 'Fuga', 'تسرب'], 'block' => 1]], 'equipment' => [['k' => 'tv', 'l' => ['TV', 'TV', 'TV', 'تلفاز']]], 'checks_new' => ['Nuevo', '', '', ''], 'problems_new' => ['', '', '', '']]);
$cf = cl_cfg(); ok(count($cf['checks']) === 2 && count($cf['problems']) === 1 && $cf['problems'][0]['block'] === 1 && count(cl_problem_list()) === 2 && cl_problem_list()[1]['k'] === 'other' && $cf['checks'][1]['l'][1] === 'Nuevo', 'admin · las listas se editan; «Autre» siempre queda la última; faltantes en otros idiomas se rellenan');
$cfgBad = $b->go("$A/appartements/reglages", ['csrf' => $tok, 'checks' => [], 'problems' => [], 'equipment' => []]); ok(count(cl_cfg()['checks']) === 2, 'admin · una lista vacía no borra los ajustes');
[$c, $t] = $b->go("$A/appartements"); ok($c === 200 && str_contains($t, 'Majorelle') && !str_contains($t, 'leakmail') && leaks($t) === '', 'admin · lista de apartamentos sin datos de clientes');
/* ---------- 6. Équipe: el rango Ménage ---------- */
ok(isset(TC_ROLES['clean']) && tc_role($U('limpia')) === 'clean' && app_role($U('limpia')) === 'clean' && app_tabs($U('limpia')) === ['day', 'acc'], 'rango · reconocido; nunca cae en «coordination»');
$o = admin('jefe'); [$c, $t] = $o->go("$A/users"); ok($c === 200 && str_contains($t, 'Ménage'), 'Équipe · el propietario ve el grupo Ménage');
[$c, $t] = admin('recep')->go("$A/users"); ok($c === 403, 'Équipe · recepción sigue sin acceso');
$o = admin('jefe'); $tk = $o->csrf("$A/users/new?role=clean");
[$c] = $o->go("$A/users/new?role=clean", ['csrf' => $tk, 'role' => 'clean', 'name' => 'Nueva Limpieza', 'username' => 'nueva.limpia', 'password' => 'Clave-Fuerte-2026-xy']);
$nu = q("SELECT * FROM cal_users WHERE username='nueva.limpia'")->fetch(); ok($nu && $nu['role'] === 'clean' && $nu['cals'] === '' && (int)$nu['tasks'] === 0, 'Équipe · el propietario crea una cuenta Ménage (sin calendarios ni tareas)');
$n2 = app('nueva.limpia', null, 'Clave-Fuerte-2026-xy'); [, , $nj] = $n2->go("$C/app/api/day"); ok(($nj['role'] ?? '') === 'clean' && $nj['tasks'] === [], 'Équipe · la cuenta nueva entra en la app y solo ve su pantalla');
[$c] = admin('recep')->go("$A/users/new?role=clean", ['csrf' => 'x', 'role' => 'clean', 'name' => 'Intruso', 'username' => 'intruso.limpia', 'password' => 'Clave-Fuerte-2026-xy']); ok($c === 403 && !q("SELECT 1 FROM cal_users WHERE username='intruso.limpia'")->fetch(), 'Équipe · recepción no puede crear cuentas Ménage');
/* simulacro (entorno de pruebas): «poli» cambia a Ménage y recibe limpiezas de prueba; nadie más puede usar el selector */
ok(poli_create('Clave-Poli-2026-xy') === null, 'simulacro · se crea el usuario de prueba');
$pg = app('poli', null, 'Clave-Poli-2026-xy'); [$c] = $pg->go("$C/app/api/poli/role", ['_json' => true, 'role' => 'clean']); [, , $pj] = $pg->go("$C/app/api/day");
ok($c === 200 && ($pj['role'] ?? '') === 'clean' && count($pj['tasks']) === 3 && ($pj['me']['poli']['role'] ?? '') === 'clean', 'simulacro · poli pasa a Ménage y ve tres limpiezas de prueba, con su selector para volver');
[$c] = $pg->go("$C/app/api/clean/act", ['_json' => true, 'id' => $pj['tasks'][0]['id'], 'act' => 'out']); ok($c === 200, 'simulacro · puede hacer la primera etapa');
[$c] = $pg->go("$C/app/api/poli/role", ['_json' => true, 'role' => 'driver']); [, , $pj2] = $pg->go("$C/app/api/day"); ok($c === 200 && ($pj2['role'] ?? '') === 'driver', 'simulacro · y vuelve a chófer');
[$c] = $g->go("$C/app/api/poli/role", ['_json' => true, 'role' => 'boss']); ok($c === 403 && tc_role($U('limpia')) === 'clean', 'simulacro · una cuenta Ménage real no puede cambiar de rol');
[$c, $t] = $g->go("$C/app/api/logout", ['_json' => true]); ok($c === 200 && $g->go("$C/app/api/day")[0] === 401, 'app · cerrar sesión funciona');

echo $fail ? "\n$fail/$n FALLOS\n" : "\nOK: $n comprobaciones\n"; exit($fail ? 1 : 0);
