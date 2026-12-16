<?php
declare(strict_types=1);
/* Calendrier d'équipe : comptes, connexion, événements (trajets groupés, excursions, logements), attribution.
   Uso: SV_DSN=... SV_USER=... SV_PASS=... php admin/tests/teamcal_test.php   (sin variables: SQLite temporal). Escribe admin/config.local.php solo si no existe y lo borra. */
$root = dirname(__DIR__);
$conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_tc_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret', 'payments' => ['gateway' => 'payzone']], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'notify', 'teamcal'] as $f) require "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }

create_schema(); ensure_booking_schema(); ensure_tc_schema();
db()->exec('DELETE FROM bookings'); db()->exec('DELETE FROM cal_users'); db()->exec('DELETE FROM cal_assign');

$day = ics_add_days(today_ma(), 3);
$mk = function (string $kind, string $name, array $d, string $a, string $b, string $gw = 'payzone', string $status = 'paid') {
    $ref = new_ref($kind);
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_c) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, $kind, $status, 'full', 'MAD', 48000, 48000, 'MAD', 48000, $name, 'c@example.com', '+212600000000', 'fr', 'x', 'u1', 'Aéroport → Hôtel', $a, $b, json_encode($d), $gw, '', '127.0.0.1', now_utc(), now_utc(), 48000]);
    return $ref;
};
$tr = fn(string $n, string $t, string $gw = 'payzone', string $st = 'paid', bool $ret = false) => $mk('transfer', $n, ['date' => $day, 'time' => $t, 'from' => ['name' => 'Aéroport'], 'to' => ['name' => 'Hôtel'], 'trip' => $ret ? 'ret' : 'one', 'rdate' => ics_add_days($day, 2), 'rtime' => '15:00', 'passengers' => 3, 'km' => 12], $day, $ret ? ics_add_days($day, 2) : $day, $gw, $st);
$r1 = $tr('A', '10:00'); $r2 = $tr('B', '10:15', 'payzone', 'paid', true); $tr('TEST', '10:30', 'sandbox'); $tr('Annulée', '10:45', 'payzone', 'cancelled'); $tr('Pending', '11:00', 'payzone', 'pending');
$ex = $mk('exc', 'Ex', ['people' => 4, 'hotel' => 'Riad'], $day, $day);
$ac = $mk('acc', 'Ac', ['guests' => 2, 'nights' => 3], $day, ics_add_days($day, 3));

$ev = tc_events('tr', $day, ics_add_days($day, 6));
ok(count($ev) === 3, 'trajets : 2 aller + 1 retour, sans TEST / annulé / en attente (' . count($ev) . ')');
ok(count(array_filter($ev, fn($e) => $e['back'])) === 1 && array_values(array_filter($ev, fn($e) => $e['back']))[0]['date'] === ics_add_days($day, 2), 'le retour tombe à la date du retour');
ok($ev[0]['min'] >= 15 && $ev[0]['min'] % 15 === 0, 'durée en quarts d\'heure, minimum 15 min');
ok(count(tc_events('tr', ics_add_days($day, 1), ics_add_days($day, 1))) === 0, 'hors période : vide');
ok(count(tc_events('ex', $day, $day)) === 1 && tc_events('ex', $day, $day)[0]['pax'] === 4, 'excursions');
$a = tc_events('ac', ics_add_days($day, 1), ics_add_days($day, 7));
ok(count($a) === 1 && $a[0]['nights'] === 3, 'logements : séjour qui chevauche la semaine');

q('INSERT INTO cal_users (username,name,pass_hash,cals,level,created_at) VALUES (?,?,?,?,?,?)', ['badr', 'Badr', pw_hash('motdepasse123'), tc_cals_clean(['ac', 'tr', 'zzz']), 'edit', gmdate('Y-m-d H:i:s')]);
ok(tc_cals_clean(['ac', 'tr', 'zzz']) === 'tr,ac', 'liste de calendriers nettoyée et ordonnée');
[$u, $e] = tc_login('Badr', 'motdepasse123'); ok($u !== null, 'connexion correcte (identifiant insensible à la casse)');
[$u2] = tc_login('badr', 'mauvais'); ok($u2 === null, 'mauvais mot de passe refusé');
[$u3] = tc_login('inconnu', 'x'); ok($u3 === null, 'utilisateur inconnu refusé');
q('UPDATE cal_users SET active=0'); [$u4] = tc_login('badr', 'motdepasse123'); ok($u4 === null, 'compte désactivé refusé'); q('UPDATE cal_users SET active=1');
db()->exec('DELETE FROM attempts');

[$good, $who] = tc_assign($u, $r1 . '-out', '  Youssef <b>x</b> ');
ok($good && $who === 'Youssef x', 'attribution (HTML retiré)');
$ev = tc_events('tr', $day, $day); $one = array_values(array_filter($ev, fn($e) => $e['id'] === $r1 . '-out'))[0];
ok($one['who'] === 'Youssef x', 'l\'attribution ressort dans l\'événement');
ok(in_array('Youssef x', tc_people(), true) && in_array('Badr', tc_people(), true), 'noms proposés : comptes + noms déjà utilisés');
[$g2] = tc_assign($u, $r1 . '-out', ''); ok($g2 && tc_events('tr', $day, $day)[0]['who'] === '', 'attribution retirée');
[$g3] = tc_assign($u, 'SV-ZZZZZZZ-out', 'X'); ok(!$g3, 'réservation inconnue refusée');
$testRef = q("SELECT ref FROM bookings WHERE gateway='sandbox'")->fetch()['ref'];
[$g4] = tc_assign($u, $testRef . '-out', 'X'); ok(!$g4, 'réservation TEST refusée');

/* couleurs : une teinte différente par chauffeur, stable */
db()->exec('DELETE FROM cal_colors');
$c1 = tc_colors(['Anna', 'Bruno', 'Chloé']);
ok(count(array_unique($c1)) === 3, 'trois chauffeurs = trois couleurs différentes');
ok(tc_colors(['Anna', 'Bruno', 'Chloé']) === $c1 && tc_colors(['Bruno'])['Bruno'] === $c1['Bruno'], 'les couleurs restent fixes');
$many = []; for ($i = 0; $i < count(TC_PALETTE); $i++) $many[] = "D$i";
ok(count(array_unique(tc_colors($many))) >= count(TC_PALETTE) - 3, 'jusqu\'à ' . count(TC_PALETTE) . ' chauffeurs : teintes toutes distinctes (hors les 3 déjà pris)');
ok(in_array('Anna', tc_people(), true), 'un chauffeur ajouté sans compte est proposé dans les attributions');

/* tâches : permission par personne, reprise unique */
ok(!tc_can_tasks($u), 'tâches : refusées par défaut');
q('UPDATE cal_users SET tasks=1'); $u = q('SELECT * FROM cal_users WHERE username=?', ['badr'])->fetch();
ok(tc_can_tasks($u), 'tâches : accordées par la case cochée');
db()->exec('DELETE FROM cal_tasks');
$seedN = count(json_decode((string)file_get_contents($root . '/src/tasks_seed.json'), true)['tasks']);
$l0 = tc_tasks_list(); ok(count($l0) >= 1 && $l0[0]['by'] !== '', 'première ouverture : tâches reprises (' . count($l0) . ')');
[$ok1] = tc_tasks_do($u, 'add', ['text' => '  Appeler le garage ', 'term' => 'short']); [$ok2] = tc_tasks_do($u, 'add', ['text' => '', 'term' => 'short']); [$ok3] = tc_tasks_do($u, 'add', ['text' => 'x', 'term' => 'zzz']);
ok($ok1 && !$ok2 && !$ok3, 'ajout : texte vide ou terme inconnu refusés');
$mine1 = array_values(array_filter(tc_tasks_list(), fn($t) => $t['text'] === 'Appeler le garage'))[0] ?? null;
ok($mine1 && $mine1['by'] === 'Badr' && $mine1['state'] === 'todo', 'tâche signée du nom affiché');
[$ok4] = tc_tasks_do($u, 'upd', ['id' => $mine1['id'], 'state' => 'done']); [$ok5] = tc_tasks_do($u, 'upd', ['id' => $mine1['id'], 'state' => 'zzz']);
ok($ok4 && !$ok5, 'changement d\'état : valeurs inconnues refusées');
[$ok6] = tc_tasks_do($u, 'del', ['id' => '_boot']); ok(!$ok6, 'la ligne technique n\'est pas supprimable');
[$ok7] = tc_tasks_do($u, 'del', ['id' => $mine1['id']]); ok($ok7 && count(tc_tasks_list()) === count($l0), 'suppression');
$n = count(tc_tasks_list()); db()->exec("DELETE FROM cal_tasks WHERE id<>'_boot'"); ok(count(tc_tasks_list()) === 0, 'liste vidée : elle ne se remplit pas de nouveau toute seule');
ok(photo_url('ph-0123456789abcdef', '/p/') === '/p/ph-0123456789abcdef.jpg' && photo_url('../etc/passwd') === '', 'photo : nom de fichier contrôlé');
echo $fail ? "\n$fail échec(s)\n" : "\nTout est bon\n";
exit($fail ? 1 : 0);
