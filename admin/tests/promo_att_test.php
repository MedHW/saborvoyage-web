<?php
declare(strict_types=1);
/* Aucun code promo sur les attractions (serveur). Uso: php admin/tests/promo_att_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_pa_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema();
foreach (['docs', 'meta'] as $t) { try { db()->exec("DELETE FROM $t"); } catch (Throwable $e) {} }
db()->exec('CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL)');
q('INSERT INTO meta (k,v) VALUES (?,?)', ['base_mad', 'test']);
promo_ensure();
doc_put('exc', 'att1', ['n' => 'Attraction', 'p' => 100, 't' => 'att'], 't');
doc_put('exc', 'exc1', ['n' => 'Excursion', 'p' => 400, 't' => 'exc'], 't');
q("INSERT INTO promo_campaigns (name,list_id,type,value,scope,created_at) VALUES ('T',0,'pct',20,'transfer,acc,exc,chauf',?)", [now_utc()]);
$cid = (int)db()->lastInsertId();
promo_issue($cid, '', '', 'fr', 'LAMYA20');
$th = function (callable $f) { try { $f(); return null; } catch (BookingError $e) { return $e; } };
$e = $th(fn() => promo_validate('LAMYA20', 'exc', 'a@b.co', 100000, '', 'full', 'att1')); ok($e && ($e->getMessage() !== '') && str_contains($e->getMessage(), 'fiche'), 'validate : refusé sur une attraction');
$e = $th(fn() => promo_validate('LAMYA20', 'exc', 'a@b.co', 100000, '', 'full', 'exc1')); ok($e === null, 'validate : accepté sur une excursion');
$e = $th(fn() => promo_api_check(['code' => 'LAMYA20', 'kind' => 'exc', 'item' => 'att1', 'email' => 'a@b.co'])); ok($e !== null, 'check : refusé sur une attraction');
$e = $th(fn() => promo_api_check(['code' => 'LAMYA20', 'kind' => 'exc', 'item' => 'exc1', 'email' => 'a@b.co'])); ok($e === null, 'check : accepté sur une excursion');
/* interruptor general: apaga todos los códigos (también los ilimitados), y al reencender todo sigue igual */
q("INSERT INTO promo_campaigns (name,list_id,type,value,scope,unlimited,created_at) VALUES ('U',0,'pct',10,'transfer,exc',1,?)", [now_utc()]);
promo_issue((int)db()->lastInsertId(), '', '', 'fr', 'AMBA10');
nt_meta_set('promo_off', '1');
foreach (['LAMYA20', 'AMBA10'] as $c) {
    $e = $th(fn() => promo_validate($c, 'exc', 'a@b.co', 100000, '', 'full', 'exc1')); ok($e && ($e->extra['code'] ?? '') === 'promo_off', "apagado : validate rechaza $c");
    $e = $th(fn() => promo_api_check(['code' => $c, 'kind' => 'exc', 'item' => 'exc1', 'email' => 'a@b.co'])); ok($e && ($e->extra['code'] ?? '') === 'promo_off', "apagado : check rechaza $c");
}
ok((int)q("SELECT COUNT(*) c FROM promo_tries")->fetch()['c'] === 0, 'apagado : no cuenta como intento fallido');
nt_meta_set('promo_off', '0');
foreach (['LAMYA20', 'AMBA10'] as $c) { $e = $th(fn() => promo_validate($c, 'exc', 'a@b.co', 100000, '', 'full', 'exc1')); ok($e === null, "reencendido : $c vale como antes"); }
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
