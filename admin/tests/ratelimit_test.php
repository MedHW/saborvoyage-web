<?php
declare(strict_types=1);
/* Freno de peticiones: rate_limit() cuenta por cubo e IP y responde 429 al pasar el maximo.
   Uso: php admin/tests/ratelimit_test.php  (SQLite temporal; escribe admin/config.local.php solo si no existe). */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_rl_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
require "$root/src/lib.php";
$fail = 0; function ok(bool $c, string $m): void { global $fail; echo ($c ? 'OK   ' : 'FAIL ') . $m . "\n"; if (!$c) $fail++; }
// json_out termina con exit: se prueba en un proceso hijo por cada intento
$run = function (string $ip, string $bucket) use ($root, $dsn) {
    $code = 'chdir(' . var_export($root, true) . '); $_SERVER["REMOTE_ADDR"]=' . var_export($ip, true) . '; require ' . var_export("$root/src/lib.php", true) . '; rate_limit(' . var_export($bucket, true) . ',3,60); echo "PASS";';
    return trim((string)shell_exec('SV_DSN=' . escapeshellarg($dsn) . ' php -r ' . escapeshellarg($code) . ' 2>/dev/null'));
};
$r = []; for ($i = 0; $i < 5; $i++) $r[] = $run('203.0.113.7', 'x');
ok(array_slice($r, 0, 3) === ['PASS', 'PASS', 'PASS'], 'los 3 primeros pasan');
ok(str_contains($r[3], 'Trop de requ') && !str_contains($r[3], 'PASS'), 'el 4.º recibe 429 (' . substr($r[3], 0, 40) . ')');
ok($run('198.51.100.1', 'x') === 'PASS', 'otra IP no se ve afectada');
ok($run('203.0.113.7', 'y') === 'PASS', 'otro cubo no se ve afectado');
echo $fail ? "\n$fail ÉCHEC(S)\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
