<?php
declare(strict_types=1);
/* Description d'excursion trop longue (Ouzoud) : découpée une seule fois en court / fiche / non compris. Uso: php admin/tests/exc_short_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_es_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema();
foreach (['docs', 'meta'] as $t) { try { db()->exec("DELETE FROM $t"); } catch (Throwable $e) {} }
db()->exec('CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL)');
$long = "Partez à la découverte des majestueuses cascades d’Ouzoud, l’une des plus belles merveilles naturelles du Maroc. Admirez leurs impressionnantes chutes d’eau de 110 mètres, au cœur d’un paysage verdoyant et préservé. Explorez les sentiers pittoresques, observez les singes magots en liberté. Une excursion incontournable au départ de Marrakech. Informations pratiques: Durée : environ 11 à 12 heures. Chaussures de marche confortables recommandées. Non compris dans le prix: Guide montagne. Déjeuner et boissons. Dépenses personnelles. Pourboires facultatifs.";
doc_put('exc', 'ouzoud', ['n' => 'Ouzoud', 'p' => 430, 'p0' => 1, 's' => $long, 'inc' => 'Transport, guide', 't' => 'exc'], 't');
doc_put('exc', 'essaouira', ['n' => 'Essaouira', 'p' => 430, 's' => 'Le port et la médina.', 't' => 'exc'], 't');
exc_short_migrate();
$o = doc_get('exc', 'ouzoud');
ok(mb_strlen($o['s']) <= 150 && str_starts_with($o['s'], 'Partez'), 'Ouzoud : texte de carte court (' . mb_strlen($o['s']) . ' car.)');
ok(isset($o['more']) && mb_strlen($o['more']) <= 420 && str_starts_with($o['more'], 'Admirez'), 'Ouzoud : suite dans la fiche');
ok(($o['ninc'] ?? '') === "Guide montagne\nDéjeuner et boissons\nDépenses personnelles\nPourboires facultatifs", 'Ouzoud : « Non compris » extrait en liste');
ok(!str_contains($o['more'] . $o['s'], 'Informations pratiques') && $o['p'] === 430 && $o['inc'] === 'Transport, guide', 'prix et « compris » intacts');
ok(q('SELECT v FROM meta WHERE k=?', ['bak_exc_s_ouzoud'])->fetchColumn() === $long, 'texte d\'origine sauvegardé');
ok(doc_get('exc', 'essaouira')['s'] === 'Le port et la médina.', 'texte court non touché');
$o['s'] = 'Modifié à la main.'; doc_put('exc', 'ouzoud', $o, 't');
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
