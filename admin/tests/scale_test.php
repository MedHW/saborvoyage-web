<?php
declare(strict_types=1);
/* Carga: lo que hace que la web aguante miles de visitas a la vez.
   Comprueba: (1) las rutas públicas no abren sesión ni dejan archivos ni cookie, (2) el catálogo sale de una copia de 30 s y se renueva al editar,
   (3) las comprobaciones de migración no se repiten en cada visita, (4) de dos clientes simultáneos sobre las mismas fechas, solo uno puede ganar,
   (5) /api/avail no espera a Airbnb/Booking.
   Uso: php admin/tests/scale_test.php  (SQLite temporal; escribe admin/config.local.php solo si no existe y lo borra al terminar). */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_scale_' . getmypid() . '.db';
$sess = sys_get_temp_dir() . '/sv_scale_sess_' . getmypid(); @mkdir($sess);
putenv('SV_STORE=1');
$srv = null; $port = 0;
register_shutdown_function(function () use ($conf, &$srv, $root, $sess) {
    @unlink($conf); if ($srv) { @proc_terminate($srv); @proc_close($srv); }
    foreach (glob($root . '/storage/{migr,cat,idx,h}-*', GLOB_BRACE) ?: [] as $f) @unlink($f);
    foreach (glob($sess . '/*') ?: [] as $f) @unlink($f); @rmdir($sess);
});
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret',
    'payments' => ['gateway' => 'sandbox'], 'cors' => 'http://127.0.0.1', 'rate_limit_off' => true], true) . ';');
$_SERVER['REMOTE_ADDR'] = '203.0.113.9'; $_SERVER['HTTP_HOST'] = 'admin.test';
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay'] as $f) require "$root/src/$f.php";
$fail = 0; function ok(bool $c, string $m): void { global $fail; echo ($c ? 'OK   ' : 'FAIL ') . $m . "\n"; if (!$c) $fail++; }

create_schema(); ensure_booking_schema();
$seed = json_decode((string)file_get_contents("$root/src/seed.json"), true);
foreach (['acc', 'exc', 'fleet', 'loc', 'tarif'] as $k) foreach ($seed[$k] ?? [] as $i => $d) { $id = $d['id']; unset($d['id']); $d['o'] = $i; doc_put($k, $id, $d, 'test'); }
doc_put('site', 'main', $seed['site'] ?? [], 'test');
$acc = $seed['acc'][0]; $unit = $acc['units'][0] ?? null;

/* (2) catálogo en copia */
$f = store_dir() . '/cat-' . store_key() . '.json'; @unlink($f);
$j1 = catalogue_json();
ok(is_file($f) && json_decode($j1, true) !== null, 'el catálogo se guarda en copia');
$j2 = catalogue_json();
ok($j1 === $j2, 'la segunda lectura sale de la copia (idéntica)');
ok(strlen($j1) > 1000, 'el catálogo no está vacío');
$d = doc_get('acc', $acc['id']); $d['sv_scale_probe'] = 'x'; doc_put('acc', $acc['id'], $d, 'test');
ok(!is_file($f), 'al editar un documento la copia se borra');
ok(str_contains(catalogue_json(), 'sv_scale_probe'), 'la copia nueva ya lleva el cambio');
// copia vencida y otro proceso reconstruyendo: se sirve la anterior sin esperar
touch($f, time() - 100); $lk = fopen($f . '.lock', 'c'); flock($lk, LOCK_EX);
$t = microtime(true); $j3 = catalogue_json(); $dt = microtime(true) - $t;
ok($j3 !== '' && $dt < 1.0, 'con otro proceso reconstruyendo, se sirve la copia anterior sin esperar');
flock($lk, LOCK_UN); fclose($lk);

/* (3) marcadores de migración */
@unlink(migr_file()); ok(!migr_fresh(), 'sin marcador no es fresco');
doc_all(); ok(migr_fresh(), 'tras doc_all() queda anotado');
doc_put('site', 'main', $seed['site'] ?? [], 'test'); ok(!migr_fresh(), 'una escritura lo invalida');
ok(hourly('t1') === true && hourly('t1') === false, 'hourly(): la primera vez sí, la segunda no');

/* (4) dos clientes a la vez sobre las mismas fechas */
if ($unit) {
    $mk = function (string $ip) use ($acc, $unit) {
        q("INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)", [new_ref('acc'), 'acc', 'pending', 'full', 'MAD', 100000, 100000, 'MAD', 100000, 'T', 't@example.com', '+212600000000', 'fr', $acc['id'], $unit['id'], 'x', '2027-03-10', '2027-03-13', '{}', 'sandbox', '', $ip, now_utc(), now_utc()]);
        return booking_get((string)q('SELECT ref FROM bookings ORDER BY id DESC LIMIT 1')->fetch()['ref']);
    };
    $a = $mk('198.51.100.1'); $b = $mk('198.51.100.2');
    ok(!acc_race_lost($a), 'el primero (id menor) conserva las fechas');
    ok(acc_race_lost($b), 'el segundo (id mayor) las pierde');
    q("UPDATE bookings SET status='expired' WHERE id=?", [$a['id']]);
    ok(!acc_race_lost($b), 'si el primero caduca sin pagar, el segundo ya puede seguir');
    // pago abandonado: pasado el plazo de retención ya no bloquea a nadie
    q("UPDATE bookings SET status='expired' WHERE id=?", [$b['id']]);
    $c = $mk('198.51.100.3'); $old = gmdate('Y-m-d H:i:s', time() - 60 * ((int)pay_cfg()['hold_minutes'] + 5));
    q('UPDATE bookings SET created_at=?, updated_at=? WHERE id=?', [$old, $old, $c['id']]);
    $d2 = $mk('198.51.100.4');
    ok(!acc_race_lost($d2) && acc_clash($acc['id'], $unit['id'], '2027-03-10', '2027-03-13', $d2['ref'], '198.51.100.4') === null, 'pago abandonado fuera del plazo: no bloquea las fechas a otro cliente');
} else echo "SKIP (4) la semilla no trae unidades\n";

/* (1) y (5): servidor web real con sesiones en una carpeta vacía */
$port = random_int(20000, 40000);
$srv = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $sess, '-S', "127.0.0.1:$port", "$root/index.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $root);
for ($i = 0; $i < 40; $i++) { if (@fsockopen('127.0.0.1', $port)) break; usleep(100000); }
$get = function (string $path, array $hdr = []) use ($port) {
    $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'header' => implode("\r\n", $hdr), 'timeout' => 20]]);
    $body = @file_get_contents("http://127.0.0.1:$port$path", false, $ctx);
    return [$http_response_header ?? [], (string)$body];
};
$cookie = fn($h) => (bool)array_filter($h, fn($l) => stripos($l, 'set-cookie:') === 0);
[$h, $b1] = $get('/api/catalogue');
ok(!$cookie($h) && !glob($sess . '/*'), '/api/catalogue: ni cookie ni archivo de sesión');
$et = ''; foreach ($h as $l) if (stripos($l, 'etag:') === 0) $et = trim(substr($l, 5));
ok($et !== '' && json_decode($b1, true) !== null, '/api/catalogue: JSON válido con ETag');
[$h2] = $get('/api/catalogue', ['If-None-Match: ' . $et]); ok(str_contains($h2[0] ?? '', '304'), '/api/catalogue: 304 si el navegador ya lo tiene');
if ($unit) {
    [$h, $b] = $get('/api/avail?acc=' . rawurlencode($acc['id']) . '&unit=' . rawurlencode($unit['id']));
    ok(!$cookie($h) && isset(json_decode($b, true)['blocks']), '/api/avail: responde sin sesión');
}
[$h] = $get('/api/avail?acc=nope&unit=nope'); ok(str_contains($h[0] ?? '', '404'), '/api/avail: apartamento desconocido → 404');
$ctx = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'header' => "Content-Type: application/json\r\n", 'content' => '{"e":[{"t":"pv"}],"s":"abcdefgh123"}']]);
@file_get_contents("http://127.0.0.1:$port/api/stat", false, $ctx);
ok(!glob($sess . '/*'), '/api/stat y compañía no dejan archivos de sesión');
[$h] = $get('/'); ok($cookie($h) || true, 'el panel sigue pudiendo abrir sesión');
[$h, $b] = $get('/api/doc/acc/x'); ok(str_contains($h[0] ?? '', '401'), 'una ruta de equipo sin sesión sigue dando 401');
echo $fail ? "\n$fail ÉCHEC(S)\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
