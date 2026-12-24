<?php
declare(strict_types=1);
/* Description d'excursion trop longue (Ouzoud) : textes réels du 24-12-2026, mis en forme une seule fois. Uso: php admin/tests/exc_short_test.php */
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
$real = json_decode(<<<'J'
{
 "ouzoud": "Partez à la découverte des majestueuses cascades d’Ouzoud, l’une des plus belles merveilles naturelles du Maroc. Admirez leurs impressionnantes chutes d’eau de 110 mètres, au cœur d’un paysage verdoyant et préservé. Explorez les sentiers pittoresques, observez les singes magots en liberté et profitez d’un moment de détente au pied des cascades. Une excursion incontournable au départ de Marrakech, entre nature, aventure et dépaysement.\n\nInformations pratiques:\nDurée : environ 11 à 12 heures.\nExcursion disponible en groupe ou en formule privée.\nChaussures de marche confortables recommandées.\nPrévoir de l’eau, des lunettes de soleil et une protection solaire.\nLes horaires sont indicatifs et peuvent varier selon les conditions de circulation et la météo.\n\nNon compris dans le prix:\nGuide montagne.\nDéjeuner et boissons.\nDépenses personnelles.\nPourboires facultatifs.",
 "quad-palmeraie": "Vivez une aventure inoubliable au cœur de la célèbre Palmeraie de Marrakech. Au guidon de votre quad, explorez les pistes désertiques, les paysages arides et les magnifiques oasis de palmiers, accompagné d’un guide expérimenté. Profitez de pauses photos dans un décor exceptionnel et savourez un authentique thé à la menthe marocain. Une expérience unique mêlant sensations fortes, découverte et traditions locales, accessible aux débutants comme aux conducteurs expérimentés.",
 "chez-ali-fantasia": "Fantasia\nChez Ali Marrakech\nVous vous demandez que faire à Marrakech le soir ? Plongez dans la magie de la meilleure Fantasia de Marrakech. Un authentique restaurant sous tentes berbères dans la Palmeraie offrant un dîner spectacle avec transfert gratuit. Savourez notre célèbre Méchoui tout en admirant le folklore marocain et le légendaire spectacle Tbourida."
}
J, true);
foreach ($real as $id => $s) doc_put('exc', $id, ['o' => 3, 'n' => $id, 'p' => 450, 'g' => 350, 'promo' => ['on' => true, 'pct' => 20], 's' => $s, 'prog' => [['8 h', str_repeat('étape trop longue ', 9)]], 'inc' => $id === 'chez-ali-fantasia' ? '' : 'Quad, casque', 't' => 'exc'], 't');
doc_put('exc', 'essaouira', ['n' => 'Essaouira', 'p' => 430, 's' => 'Le port et la médina.', 't' => 'exc'], 't');
$libre = "Titre collé\nEnvie d'évasion ? Une première phrase assez courte pour la carte. " . str_repeat('Une autre phrase de la fiche. ', 20) . "\n\nNon inclus :\n- Déjeuner\n- Pourboires";
$lid = 'une-excursion-au-nom-vraiment-tres-tres-long'; doc_put('exc', $lid, ['n' => 'Libre', 'p' => 100, 's' => $libre, 't' => 'exc'], 't');
$mono = str_repeat('mot sans ponctuation ', 30); doc_put('exc', 'mono', ['n' => 'Mono', 'p' => 100, 's' => $mono, 't' => 'exc'], 't');
doc_put('exc', 'montgolfiere-agafay', ['n' => 'M', 'p' => 1200, 's' => 'Court.', 'slots' => [['h1', 'h1,h1,Au lever du soleil, Deux heures après le lever du soleil']]], 't');
$before = doc_get('exc', 'essaouira');
exc_short_migrate();
foreach (array_merge(array_keys($real), [$lid, 'mono']) as $id) {
    $o = doc_get('exc', $id);
    ok($o['s'] !== '' && mb_strlen($o['s']) <= 150 && mb_strlen($o['more'] ?? '') <= 420, "$id : carte " . mb_strlen($o['s']) . ' car., fiche ' . mb_strlen($o['more'] ?? '') . ' car.');
}
$o = doc_get('exc', 'ouzoud');
ok($o['ninc'] === "Guide montagne\nDéjeuner et boissons\nDépenses personnelles\nPourboires facultatifs", 'Ouzoud : « Non compris » en liste');
ok($o['p'] === 450 && $o['g'] === 350 && $o['o'] === 3 && $o['promo']['pct'] === 20 && $o['inc'] === 'Quad, casque', 'prix, promotion, ordre et « compris » intacts');
ok(doc_get('exc', 'chez-ali-fantasia')['inc'] === "Dîner-spectacle\nTransfert", 'Chez Ali : « compris » vide complété');
$o = doc_get('exc', $lid);
ok(str_starts_with($o['s'], 'Une première phrase') && $o['ninc'] === "Déjeuner\nPourboires", 'fiche libre : titre et accroche retirés, liste extraite');
$bk = json_decode((string)q('SELECT v FROM meta WHERE k=?', ['bak_exc_ouzoud'])->fetchColumn(), true);
ok($bk['s'] === $real['ouzoud'] && count($bk['prog']) === 1, "fiche d'origine complète sauvegardée");
$pr = doc_get('exc', 'ouzoud')['prog'];
ok(count($pr) === 7 && max(array_map(fn($x) => mb_strlen($x[1]), $pr)) <= 90, 'Ouzoud : programme en 7 étapes d\'une ligne');
ok(doc_get('exc', 'essaouira') === $before, 'texte court non touché');
ok(array_column(doc_get('exc', 'montgolfiere-agafay')['slots'], 1) === ['Au lever du soleil', 'Deux heures après le lever du soleil'], 'montgolfière : deux horaires rétablis');
ok((bool)q('SELECT 1 FROM meta WHERE k=?', ['exc_short_v1'])->fetch(), 'marqueur posé : une seule fois');
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
