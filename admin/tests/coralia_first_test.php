<?php
declare(strict_types=1);
/* Coralia : la photo du salon passe en premier, une seule fois. Uso: php admin/tests/coralia_first_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_cf_' . getmypid() . '.db';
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
q('INSERT INTO meta (k,v) VALUES (?,?)', ['exc_att', 'test']);

foreach (['docs', 'meta'] as $t) { try { db()->exec("DELETE FROM $t"); } catch (Throwable $e) {} }
db()->exec('CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL)');
doc_put('acc', 'coralia', ['name' => 'Coralia', 'cover' => 'p161', 'o' => 1, 'units' => [['id' => 'u1', 'ph' => ['p159', 'p157', 'p158', 'p161']]]], 't');
doc_put('acc', 'cosy', ['name' => 'Cosy', 'cover' => 'p072', 'o' => 2, 'units' => [['id' => 'u1', 'ph' => ['p072']]]], 't');
coralia_first_migrate();
$c = doc_get('acc', 'coralia');
ok($c['cover'] === 'p157', 'couverture = salon');
ok($c['units'][0]['ph'] === ['p157', 'p159', 'p158', 'p161'], 'salon en premier, sans doublon, autres photos gardées');
ok(doc_get('acc', 'cosy')['cover'] === 'p072', 'autres logements intacts');
ok((bool)q('SELECT 1 FROM meta WHERE k=?', ['coralia_first'])->fetch(), 'marqueur posé');
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
