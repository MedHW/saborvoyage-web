<?php
declare(strict_types=1);
/* Répertoire des partenaires (Terrain > Partenaires): droits par rôle sur le serveur, validation, filtres, archivage.
   Uso: php admin/tests/partners_test.php   (SQLite temporal; con SV_DSN/SV_USER/SV_PASS/SV_RESET=1, MariaDB como en CI) */
$root = dirname(__DIR__); $cal = dirname($root) . '/calendar'; $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe (serveur réel ?).\n"); exit(2); }
$tmp = sys_get_temp_dir() . '/sv_ptdir_' . getmypid(); mkdir($tmp);
$pa = (int)(getenv('SV_PORT') ?: 8797); $pc = $pa + 1; $A = "http://127.0.0.1:$pa"; $C = "http://127.0.0.1:$pc";
file_put_contents($conf, '<?php return ' . var_export(['dsn' => getenv('SV_DSN') ?: "sqlite:$tmp/t.db", 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null,
    'secret' => 'test-secret', 'essai_env' => true, 'admin_url' => $A, 'calendar_url' => $C, 'public_url' => 'https://saborvoyage.test/', 'payments' => ['gateway' => 'none'], 'notify_email' => 't@example.com', 'mail_from' => 'n@example.com', 'files_dir' => "$tmp/files", 'gs_fixture' => "$root/tests/gs_fixture"], true) . ';');
$srv = [];
register_shutdown_function(function () use ($conf, &$srv, $tmp) { @unlink($conf); foreach ($srv as $s) proc_terminate($s); foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir((string)$f) : @unlink((string)$f); @rmdir($tmp); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis'] as $f) require_once "$root/src/$f.php";
foreach (['notify', 'support', 'passkey', 'teamcal', 'app', 'vehicle', 'tgdrv', 'cv', 'clean', 'clean_views', 'partners'] as $f) require_once "$root/src/$f.php";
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
$adm('jefe', 'owner'); $adm('gestor', 'manager'); $adm('lector', 'viewer'); $adm('soloresa', 'viewer', 'resa'); $adm('nada', 'viewer', '-'); $adm('recep', 'reception'); $adm('gestion', 'gestion');
$cu('mohamed', 'boss', 'tr,ex,ac', 'edit'); $cu('recep.app', 'boss', 'tr,ex,ac', 'edit'); $cu('coordi', 'coord', 'tr', 'edit');
$cu('chofer', 'driver'); $cu('otro', 'driver'); $cu('vehdrv', 'driver'); $cu('lidercoch', 'driver'); veh_schema(); db()->exec("UPDATE cal_users SET fleet=1 WHERE username='lidercoch'");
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
/* ---------- Pruebas ---------- */
pd_schema();
$cust = 'secreto-de-cliente@leakmail.test';
foreach (['jefe' => true, 'gestor' => true, 'recep' => false, 'gestion' => false, 'lector' => false, 'soloresa' => false, 'nada' => false] as $as => $yes) {
    $b = admin($as); foreach (['/partenaires', '/partenaires/fiche'] as $p) { [$c, $x] = $b->go($A . $p); ok($yes ? $c === 200 : ($c !== 200 && !str_contains($x, 'Ajouter un partenaire')), "admin · $as · $p → $c"); } }
foreach (['/partenaires', '/partenaires/fiche'] as $p) { [$c] = (new Nav)->go($A . $p); ok($c !== 200, "admin · sin sesión · $p → $c"); }
$o = admin('gestor'); $tok = $o->csrf("$A/partenaires/fiche");
ok($tok !== '', 'admin · la ficha da un token CSRF');
[$c] = $o->go("$A/partenaires/fiche", ['csrf' => 'malo', 'do' => 'save', 'name' => 'Intruso']); ok($c === 403 && !q("SELECT 1 FROM pd_partners WHERE name='Intruso'")->fetch(), "admin · sin CSRF válido no se guarda ($c)");
foreach (['recep', 'gestion', 'lector', 'soloresa', 'nada'] as $as) { $b = admin($as); [$c] = $b->go("$A/partenaires/fiche", ['csrf' => 'x', 'do' => 'save', 'name' => 'Colado ' . $as]); ok($c !== 200 && $c !== 303 && !q('SELECT 1 FROM pd_partners WHERE name=?', ['Colado ' . $as])->fetch(), "admin · $as no puede escribir ($c)"); }
[$c] = $o->go("$A/partenaires/fiche", ['csrf' => $tok, 'do' => 'save', 'name' => '', 'city' => 'Marrakech']); ok(!q("SELECT 1 FROM pd_partners WHERE city='Marrakech'")->fetch(), 'admin · el nombre es obligatorio');
[$c] = $o->go("$A/partenaires/fiche", ['csrf' => $tok, 'do' => 'save', 'name' => 'Atlas Bus', 'city' => 'Marrakech', 'person' => 'Karim', 'phone' => '+212 661 00 00 00', 'email' => 'atlas@example.com', 'caps' => ['50', '999'], 'vehs' => ['bus', 'tanque'], 'hosts' => 'Groupes, groupes, Familles', 'acts' => 'Quad, Cuisine', 'note' => 'Bon']);
$r = q("SELECT * FROM pd_partners WHERE name='Atlas Bus'")->fetch();
ok($r && $r['caps'] === '50' && $r['vehs'] === 'bus' && $r['hosts'] === 'Groupes,Familles' && $r['acts'] === 'Quad,Cuisine' && (int)$r['active'] === 1, 'admin · se guarda con etiquetas válidas (se descartan las inventadas y los duplicados)');
$o->go("$A/partenaires/fiche", ['csrf' => $tok, 'do' => 'save', 'name' => 'Sahara 4x4', 'city' => 'Merzouga', 'caps' => ['6'], 'vehs' => ['4x4'], 'acts' => 'Dunes']);
$o->go("$A/partenaires/fiche", ['csrf' => $tok, 'do' => 'save', 'name' => 'Mauvais mail', 'city' => 'Agadir', 'email' => 'no-es-correo']); ok(!q("SELECT 1 FROM pd_partners WHERE name='Mauvais mail'")->fetch(), 'admin · un correo inválido se rechaza');
$o->go("$A/partenaires/fiche", ['csrf' => $tok, 'do' => 'save', 'name' => '<script>alert(1)</script>', 'city' => 'Fès']); [, $x] = $o->go("$A/partenaires"); ok(!str_contains($x, '<script>alert(1)'), 'admin · el texto se escapa');
[$c, $x] = $o->go("$A/partenaires"); ok($c === 200 && str_contains($x, 'Atlas Bus') && str_contains($x, 'Sahara 4x4'), 'admin · la lista muestra las fichas');
[, $x] = $o->go("$A/partenaires?city=Merzouga"); ok(str_contains($x, 'Sahara 4x4') && !str_contains($x, 'Atlas Bus'), 'filtro por ciudad');
[, $x] = $o->go("$A/partenaires?cap=50"); ok(str_contains($x, 'Atlas Bus') && !str_contains($x, 'Sahara 4x4'), 'filtro por capacidad');
[, $x] = $o->go("$A/partenaires?veh=4x4"); ok(str_contains($x, 'Sahara 4x4') && !str_contains($x, 'Atlas Bus'), 'filtro por vehículo');
[, $x] = $o->go("$A/partenaires?q=quad"); ok(str_contains($x, 'Atlas Bus') && !str_contains($x, 'Sahara 4x4'), 'búsqueda por actividad');
$id = (int)$r['id']; $o->go("$A/partenaires/fiche", ['csrf' => $tok, 'do' => 'archive', 'id' => $id]);
[, $x] = $o->go("$A/partenaires"); ok(!str_contains($x, 'Atlas Bus'), 'archivar la saca de la lista'); [, $x] = $o->go("$A/partenaires?arch=1"); ok(str_contains($x, 'Atlas Bus'), 'y la deja en archivadas');
$o->go("$A/partenaires/fiche", ['csrf' => $tok, 'do' => 'restore', 'id' => $id]); ok((int)q('SELECT active FROM pd_partners WHERE id=?', [$id])->fetch()['active'] === 1, 'rétablir la devuelve');
$o->go("$A/partenaires/fiche", ['csrf' => $tok, 'do' => 'save', 'id' => $id, 'name' => 'Atlas Bus 2', 'city' => 'Marrakech']); ok(q('SELECT name FROM pd_partners WHERE id=?', [$id])->fetch()['name'] === 'Atlas Bus 2' && (int)q("SELECT COUNT(*) c FROM pd_partners WHERE name LIKE 'Atlas%'")->fetch()['c'] === 1, 'editar actualiza la misma ficha');
foreach (['recep', 'gestion', 'lector', 'soloresa', 'nada'] as $as) { [, $x] = admin($as)->go("$A/partenaires?q=Atlas"); ok(!str_contains($x, 'Atlas') && !str_contains($x, 'atlas@example.com'), "admin · $as no ve datos de partners"); }
[, $x] = admin("gestor")->go("$A/"); ok(str_contains($x, "/partenaires"), 'menú · la dirección ve la entrada Partenaires'); [, $x] = admin("recep")->go("$A/reservations"); ok(!str_contains($x, "/partenaires"), 'menú · recepción no la ve');
[$c, $x] = (new Nav)->go("$C/partenaires"); ok(!str_contains($x, "Ajouter un partenaire"), "calendario/app · no expone la ruta ($c)");
echo $fail ? "\n$fail/$n FALLOS\n" : "\nOK: $n comprobaciones\n"; exit($fail ? 1 : 0);
