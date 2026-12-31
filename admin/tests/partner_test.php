<?php
declare(strict_types=1);
/* Sous-traitance à un partenaire : QUI peut proposer un service (direction uniquement, vérifié par HTTP avec chaque rôle),
   ce que le lien public montre et ne montre jamais (montant payé par le client, e-mail ; téléphone seulement après l'accord),
   l'accord (une seule fois, preuve conservée, deux e-mails), le refus, le retrait et l'extinction du lien.
   Usage : php admin/tests/partner_test.php   (SQLite temporaire ; SV_DSN/SV_USER/SV_PASS/SV_RESET=1 pour MariaDB) */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe (serveur réel ?).\n"); exit(2); }
$tmp = sys_get_temp_dir() . '/sv_ptn_' . getmypid(); mkdir($tmp);
$pa = (int)(getenv('SV_PORT') ?: 8797); $A = "http://127.0.0.1:$pa";
file_put_contents($conf, '<?php return ' . var_export(['dsn' => getenv('SV_DSN') ?: "sqlite:$tmp/t.db", 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null,
    'secret' => 'test-secret', 'admin_url' => $A, 'calendar_url' => 'http://127.0.0.1:1', 'public_url' => 'https://saborvoyage.test/', 'payments' => ['gateway' => 'none'], 'notify_email' => 't@example.com', 'mail_from' => 'n@example.com',
    'files_dir' => "$tmp/files", 'mail_off' => true, 'rate_limit_off' => true, 'cors' => 'https://saborvoyage.test'], true) . ';');
$srv = [];
register_shutdown_function(function () use ($conf, &$srv, $tmp) { @unlink($conf); foreach ($srv as $s) proc_terminate($s); if (getenv('SV_KEEP')) return; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir((string)$f) : @unlink((string)$f); @rmdir($tmp); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis', 'notify', 'support', 'passkey', 'teamcal', 'app', 'qr', 'partner'] as $f) require_once "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $fail = 0; $n = 0;
function ok(bool $c, string $w): void { global $fail, $n; $n++; if (!$c) { $fail++; echo " FAIL $w\n"; } elseif (getenv('SV_V')) echo "  ok  $w\n"; }

if (getenv('SV_RESET') && is_mysql()) { db()->exec('SET FOREIGN_KEY_CHECKS=0'); foreach (db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) db()->exec("DROP TABLE `$t`"); }
create_schema(); ensure_booking_schema(); ensure_bureau_schema(); promo_ensure(); mad_mark(); ensure_tc_schema(); ensure_app_schema(); ptn_schema();
db()->exec('DELETE FROM bookings'); db()->exec('DELETE FROM users'); db()->exec('DELETE FROM partner_offers');

/* ---------- Personnes et réservations (marques faciles à chercher dans les réponses) ---------- */
const PW = 'clave-de-prueba-1'; $now = gmdate('Y-m-d H:i:s');
$adm = function (string $u, string $role, ?string $scope = null) use ($now) { q('INSERT INTO users (username,name,role,pass_hash,created_at,scope) VALUES (?,?,?,?,?,?)', [$u, ucfirst($u), $role, pw_hash(PW), $now, $scope]); };
$adm('jefe', 'owner'); $adm('gestor', 'manager'); $adm('lector', 'viewer'); $adm('soloresa', 'viewer', 'resa'); $adm('nada', 'viewer', '-'); $adm('recep', 'reception');
$day = gmdate('Y-m-d', time() + 5 * 86400); $past = gmdate('Y-m-d', time() - 3 * 86400);
$mk = function (string $kind, array $d, string $label, string $on, string $status = 'paid') use ($now) {
    $ref = new_ref($kind);
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,paid_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, $kind, $status, 'full', 'MAD', 777100, 777100, 777100, 'MAD', 777100, 'Marca Dupont', 'secreto@leakmail.test', '+212698765432', 'en', 'x', 'u1', $label, $on, $on, json_encode($d), 'payzone', '', '127.0.0.1', $now, $now]);
    return $ref;
};
$T = fn(string $on) => ['date' => $on, 'time' => '14:35', 'trip' => 'one', 'passengers' => 2, 'child_seats' => 1, 'vehicle_label' => 'Berline', 'flight' => 'AT771', 'km' => 12, 'tkind' => 'air',
    'from' => ['name' => 'Aéroport Menara', 'city' => 'Marrakech', 'src' => 'cat'], 'to' => ['name' => 'Riad Zitoun', 'city' => 'Marrakech', 'src' => 'g']];
$rT = $mk('transfer', $T($day), 'Aéroport → Riad', $day); $rE = $mk('exc', ['date' => $day, 'time' => '09:00', 'people' => 3, 'hotel' => 'Riad Atlas'], 'Vallée Ourika', $day);
$rOld = $mk('transfer', $T($past), 'Trajet passé', $past); $rPend = $mk('transfer', $T($day), 'Non payée', $day, 'pending');

/* ---------- Serveur ---------- */
file_put_contents("$tmp/adm.php", '<?php $r=' . var_export($root, true) . ';$p=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH);
if($p==="/__in"){require "$r/src/lib.php";start_session();$u=q("SELECT id FROM users WHERE username=?",[$_GET["as"]])->fetch();$_SESSION=["uid"=>$u["id"],"full"=>true,"seen"=>time()];echo "ok";exit;}
$f=$r.$p;if($p!=="/"&&is_file($f)&&!str_ends_with($p,".php"))return false;require "$r/index.php";');
$srv[] = proc_open([PHP_BINARY, '-d', 'sendmail_path=/bin/true', '-S', "127.0.0.1:$pa", '-t', $root, "$tmp/adm.php"], [1 => ['file', "$tmp/adm.log", 'w'], 2 => ['file', "$tmp/adm.log", 'w']], $pp, $root);
for ($i = 0; $i < 60; $i++) { if (@fsockopen('127.0.0.1', $pa)) break; usleep(100000); }
final class Nav {
    private $ch; public string $csrf = '';
    function __construct() { $this->ch = curl_init(); curl_setopt_array($this->ch, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_PROXY => '', CURLOPT_HEADER => true, CURLOPT_USERAGENT => 'Mozilla/5.0 Test Navigateur']); }
    /** $body : null = GET · ['_json' => true, …] = JSON · autre tableau = formulaire (le csrf de la session est ajouté). */
    function go(string $url, ?array $body = null, array $hdr = []): array {
        if ($body === null) curl_setopt_array($this->ch, [CURLOPT_URL => $url, CURLOPT_HTTPGET => true, CURLOPT_HTTPHEADER => $hdr]);
        elseif (!empty($body['_json'])) { unset($body['_json']); curl_setopt_array($this->ch, [CURLOPT_URL => $url, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body ?: new stdClass), CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $hdr)]); }
        else curl_setopt_array($this->ch, [CURLOPT_URL => $url, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($body + ['csrf' => $this->csrf]), CURLOPT_HTTPHEADER => $hdr]);
        $raw = (string)curl_exec($this->ch); $hs = (int)curl_getinfo($this->ch, CURLINFO_HEADER_SIZE); $b = substr($raw, $hs);
        return [(int)curl_getinfo($this->ch, CURLINFO_HTTP_CODE), $b, json_decode($b, true), substr($raw, 0, $hs)];
    }
}
function admin(string $as): Nav { global $A; $n = new Nav; $n->go("$A/__in?as=$as"); $h = $n->go("$A/account")[1]; if (preg_match('/name="csrf" value="([^"]+)"/', $h, $m)) $n->csrf = $m[1]; return $n; }
$offers = fn(string $ref) => q('SELECT * FROM partner_offers WHERE ref=? ORDER BY id', [$ref])->fetchAll();
$mails = fn() => (int)q("SELECT COUNT(*) c FROM audit WHERE action='mail_send'")->fetch()['c'];
$pub = new Nav;   // le partenaire : aucun compte, aucune session

/* ---------- 1. Qui peut sous-traiter : la direction ; tous les autres sont refusés, page et écriture ---------- */
$anon = new Nav;
ok($anon->go("$A/reservations/$rT/sous-traiter")[0] !== 200 && !$offers($rT), 'sans session : rien');
foreach (['lector', 'soloresa', 'nada', 'recep'] as $who) {
    $x = admin($who);
    [$c1, $b1] = $x->go("$A/reservations/$rT/sous-traiter");
    [$c2] = $x->go("$A/reservations/$rT/sous-traiter", ['do' => 'create', 'price' => '4321', 'partner' => "Intrus $who"]);
    ok($c1 === 403 && !str_contains($b1, 'ptn-price') && $c2 === 403 && !$offers($rT), "$who : page et création refusées ($c1/$c2)");
    [, $b3] = $x->go("$A/reservations/$rT");
    ok(!str_contains($b3, 'sous-traiter') && !str_contains($b3, 'Sous-traiter'), "$who : pas de bouton dans la réservation");
}
$g = admin('gestor'); $j = admin('jefe');
[$c, $b] = $g->go("$A/reservations/$rT");
ok($c === 200 && str_contains($b, "/reservations/$rT/sous-traiter") && str_contains($b, 'Sous-traiter à un partenaire'), 'gestionnaire : le bouton est dans la réservation');
[$c, $b] = $g->go("$A/reservations/$rT/sous-traiter");
ok($c === 200 && str_contains($b, 'ptn-price') && str_contains($b, 'Créer le lien'), 'gestionnaire : ouvre le formulaire');
[$c] = (function () use ($A, $rT) { $x = admin('gestor'); $x->csrf = 'faux'; return $x->go("$A/reservations/$rT/sous-traiter", ['do' => 'create', 'price' => '4321']); })();
ok(!$offers($rT), 'sans jeton de formulaire valable : rien n\'est créé');
$g->go("$A/reservations/$rT/sous-traiter", ['do' => 'create', 'price' => '0', 'partner' => 'Zéro']);
ok(!$offers($rT), 'montant vide ou nul : refusé');
$g->go("$A/reservations/$rPend/sous-traiter", ['do' => 'create', 'price' => '500']);
ok(!$offers($rPend), 'réservation non payée : refusée');

/* ---------- 2. Création, lien et ce que voit le partenaire ---------- */
[$c] = $g->go("$A/reservations/$rT/sous-traiter", ['do' => 'create', 'price' => '4 321', 'partner' => 'Atlas Découverte', 'descr' => ptn_t('fr')['desc']['transfer']]);
$o = $offers($rT)[0] ?? null; $tok = (string)($o['token'] ?? '');
ok($o && preg_match('/^[A-Za-z0-9_-]{43}$/', $tok) === 1 && (int)$o['price_c'] === 432100 && $o['status'] === 'open' && $o['descr'] === '' && $o['created_by'] === 'gestor', 'proposition créée : jeton de 43 caractères, montant, auteur');
[$c, $b] = $g->go("$A/reservations/$rT/sous-traiter");
ok($c === 200 && str_contains($b, 'ptn-cv') && str_contains($b, "saborvoyage.test\\/p\\/$tok") === false && str_contains($b, "/p/$tok"), 'gestionnaire : écran du lien avec image et QR');
[, $b] = $j->go("$A/reservations/$rT");
ok(str_contains($b, 'Déléguée à') && str_contains($b, 'Atlas Découverte') && str_contains($b, 'En attente de réponse') && str_contains($b, '4 321 MAD'), 'propriétaire : la réservation montre « En attente »');
foreach (['lector', 'soloresa', 'recep'] as $who) { [, $b] = admin($who)->go("$A/reservations/$rT"); ok(!str_contains($b, 'Atlas') && !str_contains($b, '4 321') && !str_contains($b, $tok), "$who : ni partenaire, ni montant, ni lien dans la réservation"); }

[$c, $raw, $s, $hd] = $pub->go("$A/api/p/$tok?l=fr", null, ['Origin: https://saborvoyage.test']);
ok($c === 200 && ($s['status'] ?? '') === 'wait' && $s['price'] === '4 321' && $s['title'] === 'Aéroport → Riad' && count($s['cond']) === 6, 'lien public : mission en attente, montant du partenaire');
ok(stripos($hd, 'Access-Control-Allow-Origin: https://saborvoyage.test') !== false && stripos($hd, 'no-store') !== false, 'lien public : autorisé pour le site, jamais mis en cache');
ok(str_contains($raw, 'Marca Dupont') && str_contains($raw, 'Riad Zitoun') && str_contains($raw, 'AT771'), 'lien public : nom du client, lieux et vol');
ok(!str_contains($raw, 'leakmail') && !str_contains($raw, '698765432') && !str_contains($raw, '7771') && !str_contains($raw, '7 771') && !str_contains($raw, $rT), 'lien public : ni e-mail, ni téléphone, ni prix payé, ni référence de réservation');
[, $raw, $s] = $pub->go("$A/api/p/$tok?l=ar");
ok(($s['dir'] ?? '') === 'rtl' && $s['t']['accept'] === 'قبول المهمة', 'lien public : arabe, de droite à gauche');
[, , $s] = $pub->go("$A/api/p/$tok?l=en"); ok(str_contains($s['desc'], 'Private transfer'), 'texte par défaut : suit la langue du partenaire');
[$c, $raw] = $pub->go("$A/api/p/" . str_repeat('A', 43));
ok($c === 404 && !str_contains($raw, 'Marca') && !str_contains($raw, 'price'), 'jeton inconnu : 404, aucune donnée');
[$c, $raw] = $pub->go("$A/api/p/" . substr($tok, 0, 42)); ok($c !== 200 && !str_contains($raw, 'Marca'), 'jeton tronqué : rien');

/* ---------- 3. Accord : case, e-mail, une seule fois, preuve et e-mails ---------- */
$m0 = $mails();
[$c] = $pub->go("$A/api/p/$tok", ['_json' => true, 'do' => 'accept', 'email' => 'atlas@partner.test', 'l' => 'fr']); ok($c === 422, 'accord sans case cochée : refusé');
[$c] = $pub->go("$A/api/p/$tok", ['_json' => true, 'do' => 'accept', 'agree' => true, 'email' => 'pas-un-email', 'l' => 'fr']); ok($c === 422, 'accord avec e-mail invalide : refusé');
ok($offers($rT)[0]['status'] === 'open' && $mails() === $m0, 'rien n\'est enregistré ni envoyé tant que l\'accord n\'est pas valable');
[$c, $raw, $s] = $pub->go("$A/api/p/$tok", ['_json' => true, 'do' => 'accept', 'agree' => true, 'email' => ' Atlas@Partner.test ', 'l' => 'es']);
$o = $offers($rT)[0];
ok($c === 200 && $s['status'] === 'ok' && $o['status'] === 'accepted' && $o['acc_email'] === 'atlas@partner.test' && $o['acc_ip'] === '127.0.0.1' && $o['acc_lang'] === 'es' && $o['acc_at'] !== null, 'accord : enregistré avec date, e-mail, IP et langue');
ok(str_contains($raw, '+212698765432') && !str_contains($raw, 'leakmail') && !str_contains($raw, '7771'), 'après l\'accord : le téléphone du client apparaît, rien d\'autre');
ok($mails() === $m0 + 2, 'accord : un e-mail au partenaire et un à l\'agence');
$lm = array_column(q("SELECT detail FROM audit WHERE action='mail_send' ORDER BY id DESC LIMIT 2")->fetchAll(), 'detail');
ok(count(array_filter($lm, fn($d) => str_starts_with($d, 'atlas@partner.test |') && str_contains($d, 'Servicio confirmado'))) === 1 && count(array_filter($lm, fn($d) => str_contains($d, 'saborvoyage@gmail.com') || str_contains($d, company_mail()))) === 1, 'e-mails : partenaire dans sa langue, agence à son adresse');
ok((int)q("SELECT COUNT(*) c FROM audit WHERE action='soustraitance_acceptee' AND ref=?", [$rT])->fetch()['c'] === 1, 'accord : inscrit dans l\'historique de la réservation');
[$c, , $s] = $pub->go("$A/api/p/$tok", ['_json' => true, 'do' => 'accept', 'agree' => true, 'email' => 'autre@partner.test', 'l' => 'fr']);
ok($c === 200 && $s['status'] === 'ok' && $offers($rT)[0]['acc_email'] === 'atlas@partner.test' && $mails() === $m0 + 2, 'second accord : sans effet, pas de nouvel e-mail');
[, , $s] = $pub->go("$A/api/p/$tok", ['_json' => true, 'do' => 'decline', 'l' => 'fr']); ok($s['status'] === 'ok' && $offers($rT)[0]['status'] === 'accepted', 'refus après accord : sans effet');
[, $b] = $j->go("$A/reservations/$rT"); ok(str_contains($b, '>Acceptée<') && str_contains($b, 'Atlas Découverte') && str_contains($b, 'atlas@partner.test') && str_contains($b, 'Réservation déléguée'), 'propriétaire : la réservation montre le tiers et son accord');
$g->go("$A/reservations/$rT/sous-traiter", ['do' => 'create', 'price' => '100', 'partner' => 'Autre']);
ok(count($offers($rT)) === 1, 'mission acceptée : pas de seconde proposition sans retrait');

/* ---------- 4. Retrait : direction uniquement ; le lien ne montre plus rien ; le partenaire qui avait accepté est prévenu ---------- */
foreach (['lector', 'recep'] as $who) { [$c] = admin($who)->go("$A/reservations/$rT/sous-traiter", ['do' => 'withdraw']); ok($c === 403 && $offers($rT)[0]['status'] === 'accepted', "$who : retrait refusé"); }
$m1 = $mails();
$j->go("$A/reservations/$rT/sous-traiter", ['do' => 'withdraw']);
ok($offers($rT)[0]['status'] === 'withdrawn' && $mails() === $m1 + 1, 'propriétaire : mission retirée, e-mail d\'annulation au partenaire');
[$c, $raw, $s] = $pub->go("$A/api/p/$tok?l=fr");
ok($c === 200 && $s['status'] === 'off' && !str_contains($raw, 'Marca') && !str_contains($raw, 'Riad') && !str_contains($raw, '4 321') && !isset($s['price']), 'lien retiré : « plus disponible », aucune donnée');
[$c] = $pub->go("$A/api/p/$tok", ['_json' => true, 'do' => 'accept', 'agree' => true, 'email' => 'atlas@partner.test', 'l' => 'fr']); ok($c === 410 && $offers($rT)[0]['status'] === 'withdrawn', 'lien retiré : l\'accord est refusé');
$j->go("$A/reservations/$rT/sous-traiter", ['do' => 'create', 'price' => '900', 'partner' => 'Second']);
$j->go("$A/reservations/$rT/sous-traiter", ['do' => 'create', 'price' => '950', 'partner' => 'Troisième']);
$os = $offers($rT); ok(count($os) === 3 && $os[1]['status'] === 'withdrawn' && $os[2]['status'] === 'open' && $os[1]['token'] !== $os[2]['token'], 'nouvelle proposition : l\'ancienne ouverte est retirée, le jeton change');

/* ---------- 5. Refus du partenaire, service passé, réservation annulée ---------- */
$j->go("$A/reservations/$rE/sous-traiter", ['do' => 'create', 'price' => '700', 'partner' => 'Ourika Tours', 'descr' => 'Texte libre de la direction']);
$tE = $offers($rE)[0]['token'];
[, $raw, $s] = $pub->go("$A/api/p/$tE?l=fr"); ok($s['status'] === 'wait' && $s['desc'] === 'Texte libre de la direction' && str_contains($raw, 'Riad Atlas') && str_contains($raw, 'Vallée Ourika'), 'excursion : texte de la direction, prise en charge et destination');
$m2 = $mails();
[, , $s] = $pub->go("$A/api/p/$tE", ['_json' => true, 'do' => 'decline', 'l' => 'fr']);
ok($s['status'] === 'off' && $offers($rE)[0]['status'] === 'declined' && $mails() === $m2 + 1, 'refus du partenaire : lien fermé, l\'agence est prévenue');
[, $b] = $j->go("$A/reservations/$rE"); ok(str_contains($b, 'ne peut pas assurer le service') && str_contains($b, 'Sous-traiter à un partenaire'), 'après un refus : la réservation le dit et propose de recommencer');
$j->go("$A/reservations/$rOld/sous-traiter", ['do' => 'create', 'price' => '300', 'partner' => 'Tard']);
$tO = $offers($rOld)[0]['token'];
[, $raw, $s] = $pub->go("$A/api/p/$tO?l=fr"); ok($s['status'] === 'off' && !str_contains($raw, 'Marca'), 'service déjà passé : le lien non accepté s\'éteint seul');
$tC = $offers($rT)[2]['token']; q("UPDATE bookings SET status='cancelled' WHERE ref=?", [$rT]);
[, $raw, $s] = $pub->go("$A/api/p/$tC?l=fr"); ok($s['status'] === 'off' && !str_contains($raw, 'Marca'), 'réservation annulée : le lien ne montre plus rien');

/* ---------- 6. Transfert arrivé par un autre canal (saisi à la main) : même parcours, mêmes données, mêmes droits ---------- */
require_once "$root/src/dcr.php";
$own = q("SELECT * FROM users WHERE username='jefe'")->fetch();
$rX = dcr_create(['kind' => 'transfer', 'name' => 'Externa Lopez', 'phone' => '+34611222333', 'email' => 'externa@leakmail.test', 'date' => $day, 'time' => '10:30', 'pax' => 3, 'flight' => 'IB3300',
    'from' => ['id' => 'rak', 'name' => 'x'], 'to' => json_encode(['id' => 'mk-jemaa', 'name' => 'x', 'lat' => 0, 'lng' => 0]), 'price' => '300', 'src' => 'WhatsApp'], $own);
$bX = booking_get($rX); $fromX = (string)$bX['d']['from']['name']; $toX = (string)$bX['d']['to']['name'];
[$c, $b] = $j->go("$A/reservations/$rX"); ok($c === 200 && str_contains($b, 'Sous-traiter à un partenaire'), 'réservation externe : la direction voit le bouton');
foreach (['lector', 'recep'] as $who) { $nv = admin($who); [, $b] = $nv->go("$A/reservations/$rX"); [$c2] = $nv->go("$A/reservations/$rX/sous-traiter", ['do' => 'create', 'price' => '200']);
    ok(!str_contains($b, 'sous-traiter') && $c2 === 403 && !$offers($rX), "réservation externe · $who : ni bouton ni création"); }
[$c, $b] = $j->go("$A/reservations/$rX/sous-traiter"); ok($c === 200 && str_contains($b, 'name="price"') && str_contains($b, 'data-total="300"'), 'réservation externe : formulaire du montant');
$j->go("$A/reservations/$rX/sous-traiter", ['do' => 'create', 'price' => '220', 'partner' => 'Canal Autre']);
$oX = $offers($rX); ok(count($oX) === 1 && $oX[0]['status'] === 'open' && (int)$oX[0]['price_c'] === 22000, 'réservation externe : proposition créée');
$tX = $oX[0]['token'];
[$c, $raw, $s] = $pub->go("$A/api/p/$tX?l=fr");
ok($c === 200 && $s['status'] === 'wait' && str_contains($raw, $fromX) && str_contains($raw, $toX) && str_contains($raw, '10:30') && str_contains($raw, 'IB3300') && str_contains($raw, 'Externa'), 'réservation externe : le partenaire voit le trajet, l\'heure, le vol et le client');
ok(!str_contains($raw, 'externa@') && !str_contains($raw, '611222333') && !str_contains($raw, '"300') && !str_contains($raw, $rX) && !str_contains($raw, 'WhatsApp'), 'réservation externe : ni e-mail, ni téléphone, ni prix du client, ni référence, ni canal d\'origine');
[, $raw, $s] = $pub->go("$A/api/p/$tX", ['_json' => true, 'do' => 'accept', 'agree' => true, 'email' => 'canal@partner.test', 'l' => 'fr']);
ok($s['status'] === 'ok' && $offers($rX)[0]['status'] === 'accepted' && str_contains($raw, '611222333'), 'réservation externe : accord enregistré, téléphone du client montré ensuite');
dcr_cancel($rX, $own);
[, $raw, $s] = $pub->go("$A/api/p/$tX?l=fr"); ok($s['status'] === 'off' && !str_contains($raw, 'Externa'), 'réservation externe annulée : le lien ne montre plus rien');

/* ---------- 7. Liste de partenaires : chacun son lien, son tour et son délai ; le service passe seul au suivant ---------- */
$rL = $mk('transfer', $T($day), 'Liste Aéroport', $day); $rL2 = $mk('transfer', $T($day), 'Liste deux', $day); $rL3 = $mk('transfer', $T($day), 'Liste trois', $day);
$st = fn(string $ref) => implode(',', array_column($offers($ref), 'status'));
$three = ['do' => 'create', 'price' => '640', 'mins' => '60', 'partner' => ['Alfa Cars', 'Bravo Trans', 'Charlie'], 'contact' => ['alfa@partner.test', '0661 22 33 44', '']];
foreach (['lector', 'soloresa', 'nada', 'recep'] as $who) { [$c] = admin($who)->go("$A/reservations/$rL/sous-traiter", $three); ok($c === 403 && !$offers($rL), "liste · $who : création refusée"); }
$j->go("$A/reservations/$rL/sous-traiter", ['do' => 'create', 'price' => '640', 'partner' => ['Alfa', 'Bravo'], 'contact' => ['pas un contact', '']]); ok(!$offers($rL), 'liste : contact illisible refusé');
$j->go("$A/reservations/$rL/sous-traiter", ['do' => 'create', 'price' => '640', 'partner' => ['Alfa', ''], 'contact' => ['', '+212661000000']]); ok(!$offers($rL), 'liste : chaque partenaire doit avoir un nom');
$j->go("$A/reservations/$rL/sous-traiter", ['do' => 'create', 'price' => '640', 'partner' => array_fill(0, 9, 'P'), 'contact' => array_fill(0, 9, '')]); ok(!$offers($rL), 'liste : pas plus de 8 partenaires');
$m0 = $mails();
$g->go("$A/reservations/$rL/sous-traiter", $three);
$os = $offers($rL); $tk = array_column($os, 'token');
ok(count($os) === 3 && $st($rL) === 'open,queued,queued' && count(array_unique($tk)) === 3 && count(array_unique(array_column($os, 'grp'))) === 1 && (int)$os[0]['mins'] === 60 && $os[1]['contact'] === '+212661223344', 'gestionnaire : trois liens différents, le premier ouvert, les autres en file');
ok($mails() === $m0 + 1, 'liste : le premier partenaire, dont l\'e-mail est connu, reçoit son lien');
[$c, $b] = $g->go("$A/reservations/$rL/sous-traiter"); ok($c === 200 && substr_count($b, '<canvas') === 3 && str_contains($b, $tk[0]) && str_contains($b, $tk[2]) && str_contains($b, 'data-left='), 'direction : une image et un lien par partenaire, compte à rebours');
[, $b] = $g->go("$A/reservations/$rL"); ok(str_contains($b, 'Alfa Cars') && str_contains($b, '1 sur 3'), 'direction : la réservation dit à qui c\'est proposé');
foreach (['lector', 'recep'] as $who) { [, $b] = admin($who)->go("$A/reservations/$rL"); ok(!str_contains($b, 'Alfa Cars') && !str_contains($b, 'Bravo') && !str_contains($b, $tk[0]), "liste · $who : aucun nom de partenaire ni lien dans la réservation"); }
[$c, $raw, $s] = $pub->go("$A/api/p/{$tk[0]}?l=fr");
ok($s['status'] === 'wait' && $s['left'] > 3500 && $s['left'] <= 3600 && !empty($s['until']) && str_contains($raw, 'Marca'), 'premier partenaire : mission complète et temps restant');
[$c, $raw, $s] = $pub->go("$A/api/p/{$tk[1]}?l=fr");
ok($s['status'] === 'queue' && $s['left'] > 3500 && $s['price'] === '640' && !str_contains($raw, 'Marca') && !str_contains($raw, '698765432') && !str_contains($raw, 'leakmail') && !isset($s['cond']), 'deuxième partenaire : pas encore son tour, ni nom ni téléphone du client');
[, , $s] = $pub->go("$A/api/p/{$tk[2]}?l=ar"); ok($s['status'] === 'queue' && $s['left'] > 7100 && $s['dir'] === 'rtl', 'troisième partenaire : son tour au plus tard deux délais après');
[$c] = $pub->go("$A/api/p/{$tk[1]}", ['_json' => true, 'do' => 'accept', 'agree' => true, 'email' => 'bravo@partner.test', 'l' => 'fr']); ok($c === 410 && $st($rL) === 'open,queued,queued', 'en file : impossible d\'accepter avant son tour');
$pub->go("$A/api/p/{$tk[1]}", ['_json' => true, 'do' => 'decline', 'l' => 'fr']); ok($st($rL) === 'open,queued,queued', 'en file : décliner avant son tour ne change rien');
/* le délai du premier passe */
$m1 = $mails(); q('UPDATE partner_offers SET expires_at=? WHERE token=?', [gmdate('Y-m-d H:i:s', time() - 5), $tk[0]]);
[$c, $raw, $s] = $pub->go("$A/api/p/{$tk[0]}?l=fr");
ok($c === 200 && $s['status'] === 'late' && !str_contains($raw, 'Marca') && !str_contains($raw, 'Menara') && !isset($s['price']), 'délai dépassé : le lien du premier ne montre plus rien');
$os = $offers($rL); ok($st($rL) === 'expired,open,queued' && $os[1]['expires_at'] > gmdate('Y-m-d H:i:s', time() + 3500) && $mails() === $m1 + 1, 'délai dépassé : le deuxième prend son tour avec son propre délai, l\'agence est prévenue');
[$c] = $pub->go("$A/api/p/{$tk[0]}", ['_json' => true, 'do' => 'accept', 'agree' => true, 'email' => 'alfa@partner.test', 'l' => 'fr']); ok($c === 410 && $st($rL) === 'expired,open,queued', 'délai dépassé : l\'accord tardif est refusé');
[, $raw, $s] = $pub->go("$A/api/p/{$tk[1]}?l=fr"); ok($s['status'] === 'wait' && str_contains($raw, 'Marca') && $s['left'] > 3500, 'deuxième partenaire : c\'est son tour, mission complète');
/* le deuxième décline : le troisième prend son tour tout de suite */
$m2 = $mails(); $pub->go("$A/api/p/{$tk[1]}", ['_json' => true, 'do' => 'decline', 'l' => 'fr']);
ok($st($rL) === 'expired,declined,open' && $mails() === $m2 + 1, 'refus : le troisième prend son tour sans attendre, l\'agence est prévenue');
[, $raw, $s] = $pub->go("$A/api/p/{$tk[2]}", ['_json' => true, 'do' => 'accept', 'agree' => true, 'email' => 'charlie@partner.test', 'l' => 'fr']);
ok($s['status'] === 'ok' && $st($rL) === 'expired,declined,accepted' && str_contains($raw, '698765432'), 'troisième partenaire : accord enregistré');
/* le premier accepte : les suivants ne sont plus sollicités */
$j->go("$A/reservations/$rL2/sous-traiter", ['do' => 'create', 'price' => '500', 'mins' => '30', 'partner' => ['Delta', 'Echo'], 'contact' => ['', '']]);
$t2 = array_column($offers($rL2), 'token'); ok((int)$offers($rL2)[0]['mins'] === 30, 'liste : délai choisi par la direction');
$pub->go("$A/api/p/{$t2[0]}", ['_json' => true, 'do' => 'accept', 'agree' => true, 'email' => 'delta@partner.test', 'l' => 'fr']);
[, $raw, $s] = $pub->go("$A/api/p/{$t2[1]}?l=fr"); ok($st($rL2) === 'accepted,withdrawn' && $s['status'] === 'off' && !str_contains($raw, 'Liste deux'), 'premier accord : le lien du suivant s\'éteint');
$m3 = $mails(); $j->go("$A/reservations/$rL2/sous-traiter", ['do' => 'withdraw']); ok($st($rL2) === 'withdrawn,withdrawn' && $mails() === $m3 + 1, 'retrait d\'une liste : tout est fermé, le partenaire qui avait accepté est prévenu');
/* personne ne répond : la liste s'épuise ; la tâche planifiée suffit, sans que personne n'ouvre rien */
$j->go("$A/reservations/$rL3/sous-traiter", ['do' => 'create', 'price' => '410', 'mins' => '15', 'partner' => ['Fox', 'Golf'], 'contact' => ['', '']]);
$m4 = $mails(); $old = gmdate('Y-m-d H:i:s', time() - 5);
q("UPDATE partner_offers SET expires_at=? WHERE ref=? AND status='open'", [$old, $rL3]); ptn_tick_all();
ok($st($rL3) === 'expired,open' && $mails() === $m4 + 1, 'tâche planifiée : le tour passe sans que personne n\'ouvre de page');
ptn_tick_all(); ok($st($rL3) === 'expired,open', 'tâche planifiée : un tour en cours n\'est pas touché');
q("UPDATE partner_offers SET expires_at=? WHERE ref=? AND status='open'", [$old, $rL3]); ptn_tick_all();
ok($st($rL3) === 'expired,expired' && $mails() === $m4 + 2, 'liste épuisée : l\'agence est prévenue');
[, $b] = $j->go("$A/reservations/$rL3"); ok(str_contains($b, 'Aucun partenaire de la liste') && str_contains($b, 'Sous-traiter à un partenaire'), 'liste épuisée : la réservation le dit et propose de recommencer');
[, $b] = admin('lector')->go("$A/reservations/$rL3"); ok(!str_contains($b, 'Fox') && !str_contains($b, 'Golf') && !str_contains($b, 'Aucun partenaire de la liste'), 'liste épuisée · lector : rien, historique compris');
/* un seul partenaire : pas de délai, comme avant ; une nouvelle liste retire l'ancienne */
$j->go("$A/reservations/$rL3/sous-traiter", ['do' => 'create', 'price' => '410', 'partner' => 'Solo', 'contact' => '']);
$o1 = $offers($rL3)[2]; [, , $s] = $pub->go("$A/api/p/{$o1['token']}?l=fr"); ok((int)$o1['mins'] === 60 && $s['status'] === 'wait' && $s['left'] > 3500 && $s['left'] <= 3600 && !empty($s['until']), 'un seul partenaire : 1 h par défaut, compte à rebours');
q('UPDATE partner_offers SET expires_at=? WHERE id=?', [$old, $o1['id']]); $m6 = $mails();
[, $raw, $s] = $pub->go("$A/api/p/{$o1['token']}?l=fr"); ok($s['status'] === 'late' && !str_contains($raw, 'Marca') && $offers($rL3)[2]['status'] === 'expired' && $mails() === $m6 + 1, 'un seul partenaire : délai dépassé, lien éteint, l\'agence est prévenue');
$j->go("$A/reservations/$rL3/sous-traiter", ['do' => 'create', 'price' => '410', 'mins' => '0', 'partner' => 'Sans limite', 'contact' => '']);
$o1 = $offers($rL3)[3]; [, , $s] = $pub->go("$A/api/p/{$o1['token']}?l=fr"); ok((int)$o1['mins'] === 0 && $o1['expires_at'] === null && $s['status'] === 'wait' && !isset($s['left']), 'un seul partenaire, « sans délai » choisi : aucun délai');
/* mise à jour unique des propositions déjà ouvertes sans délai : 1 h à partir de maintenant, une seule fois */
ok(ptn_migrate_timer() === 0 && (int)$offers($rL3)[3]['mins'] === 0, 'mise à jour déjà faite : une proposition « sans délai » le reste');
nt_meta_set('ptn_timer_v1', ''); $nb = ptn_migrate_timer(); $o1 = $offers($rL3)[3];
ok($nb === 1 && (int)$o1['mins'] === 60 && $o1['status'] === 'open' && $o1['expires_at'] > gmdate('Y-m-d H:i:s', time() + 3500) && $st($rL) === 'expired,declined,accepted', 'mise à jour : la proposition ouverte reçoit 1 h à partir de maintenant, les autres ne bougent pas');
[, , $s] = $pub->go("$A/api/p/{$o1['token']}?l=fr"); ok($s['status'] === 'wait' && $s['left'] > 3500, 'mise à jour : le lien déjà envoyé reste valable et montre le compte à rebours');
$j->go("$A/reservations/$rL3/sous-traiter", ['do' => 'create', 'price' => '420', 'mins' => '60', 'partner' => ['Hotel', 'India'], 'contact' => ['', '']]);
ok($st($rL3) === 'expired,expired,expired,withdrawn,open,queued', 'nouvelle liste : la proposition précédente est retirée');
q("UPDATE bookings SET status='cancelled' WHERE ref=?", [$rL3]); q("UPDATE partner_offers SET expires_at=? WHERE ref=? AND status='open'", [$old, $rL3]); $m5 = $mails(); ptn_tick_all();
[, $raw, $s] = $pub->go("$A/api/p/" . $offers($rL3)[5]['token'] . '?l=fr'); ok($s['status'] === 'off' && $mails() === $m5 && !str_contains($raw, 'Liste trois'), 'réservation annulée : la liste se fige, aucun lien ne montre rien, aucun e-mail');

/* ---------- 8. Langue du lien, choisie par la direction pour chaque partenaire ---------- */
$j->go("$A/reservations/$rL2/sous-traiter", ['do' => 'create', 'price' => '500', 'mins' => '60', 'partner' => ['Arabe', 'Espagnol', 'Bizarre'], 'contact' => ['', 'es@partner.test', ''], 'lang' => ['ar', 'es', 'xx']]);
$ol = array_slice($offers($rL2), -3); ok(array_column($ol, 'lang') === ['ar', 'es', 'fr'], 'langue : enregistrée pour chaque partenaire, valeur inconnue = français');
[, , $s] = $pub->go("$A/api/p/{$ol[0]['token']}"); ok($s['lang'] === 'ar' && $s['dir'] === 'rtl' && $s['status'] === 'wait', 'langue : le lien s\'ouvre dans la langue choisie, sans rien demander');
[, , $s] = $pub->go("$A/api/p/{$ol[0]['token']}?n=en"); ok($s['lang'] === 'ar', 'langue : celle du lien passe avant celle du navigateur');
[, , $s] = $pub->go("$A/api/p/{$ol[0]['token']}?l=en"); ok($s['lang'] === 'en' && $s['dir'] === 'ltr', 'langue : le partenaire peut toujours en changer sur la page');
[, , $s] = $pub->go("$A/api/p/{$ol[1]['token']}"); ok($s['lang'] === 'es' && $s['status'] === 'queue', 'langue : chaque partenaire de la liste a la sienne');
[, $b] = $j->go("$A/reservations/$rL2/sous-traiter"); ok(str_contains($b, 'تعرض عليكم') && str_contains($b, 'Sabor Voyage le propone un servicio') && str_contains($b, '"rtl":true'), 'langue : message et image de chacun dans sa langue');
q("UPDATE partner_offers SET lang='' WHERE id=?", [$ol[0]['id']]);
[, , $s] = $pub->go("$A/api/p/{$ol[0]['token']}?n=es"); [, , $s2] = $pub->go("$A/api/p/{$ol[0]['token']}"); ok($s['lang'] === 'es' && $s2['lang'] === 'fr', 'ancien lien sans langue : celle du navigateur, sinon français');
$m7 = $mails(); $pub->go("$A/api/p/{$ol[0]['token']}", ['_json' => true, 'do' => 'decline', 'l' => 'fr']);
$lm = q("SELECT detail FROM audit WHERE action='mail_send' ORDER BY id DESC LIMIT 2")->fetchAll();
ok($mails() === $m7 + 2 && str_contains(json_encode($lm, JSON_UNESCAPED_UNICODE), 'Servicio propuesto'), 'langue : l\'e-mail du tour suivant part dans la langue du partenaire');

/* ---------- 9. Proposition en cours : ajouter du temps, ajouter un partenaire ; le premier qui accepte l'emporte ---------- */
$rM = $mk('transfer', $T($day), 'Plus Un', $day); $rN = $mk('transfer', $T($day), 'Plus Deux', $day);
$j->go("$A/reservations/$rM/sous-traiter", ['do' => 'create', 'price' => '300', 'partner' => 'Premier', 'contact' => '']);
$o0 = $offers($rM)[0]; $e0 = $o0['expires_at'];
foreach (['lector', 'soloresa', 'nada', 'recep'] as $who) { $nv = admin($who);
    [$c1] = $nv->go("$A/reservations/$rM/sous-traiter", ['do' => 'extend', 'id' => $o0['id'], 'add' => '60']);
    [$c2] = $nv->go("$A/reservations/$rM/sous-traiter", ['do' => 'add', 'partner' => 'Intrus', 'contact' => '', 'mode' => 'now']);
    ok($c1 === 403 && $c2 === 403 && count($offers($rM)) === 1 && $offers($rM)[0]['expires_at'] === $e0, "$who : ni temps en plus ni partenaire ajouté"); }
$g->go("$A/reservations/$rM/sous-traiter", ['do' => 'extend', 'id' => $o0['id'], 'add' => '30']);
$e1 = $offers($rM)[0]['expires_at']; [, , $s] = $pub->go("$A/api/p/{$o0['token']}?l=fr");
ok(strtotime($e1) - strtotime($e0) === 1800 && $s['left'] > 5300 && $s['left'] <= 5400, 'gestionnaire : +30 min, le compte à rebours du partenaire suit');
$j->go("$A/reservations/$rM/sous-traiter", ['do' => 'extend', 'id' => $o0['id'], 'add' => '999']); $j->go("$A/reservations/$rN/sous-traiter", ['do' => 'extend', 'id' => $o0['id'], 'add' => '60']);
ok($offers($rM)[0]['expires_at'] === $e1, 'temps en plus : durée inconnue ou autre réservation, rien ne change');
$j->go("$A/reservations/$rM/sous-traiter", ['do' => 'add', 'partner' => 'Rapide', 'contact' => '0662 11 22 33', 'lang' => 'es', 'mode' => 'now']);
$j->go("$A/reservations/$rM/sous-traiter", ['do' => 'add', 'partner' => 'Tardif', 'contact' => '', 'mode' => 'queue']);
$om = $offers($rM); ok($st($rM) === 'open,open,queued' && count(array_unique(array_column($om, 'token'))) === 3 && $om[1]['lang'] === 'es' && (int)$om[1]['price_c'] === 30000 && $om[1]['expires_at'] > gmdate('Y-m-d H:i:s', time() + 3500) && count(array_unique(array_column($om, 'grp'))) === 1,
    'partenaire ajouté : son propre lien, ouvert en même temps, même montant ; un autre attend son tour');
[, , $sa] = $pub->go("$A/api/p/{$om[0]['token']}?l=fr"); [, , $sb] = $pub->go("$A/api/p/{$om[1]['token']}"); [, , $sc] = $pub->go("$A/api/p/{$om[2]['token']}?l=fr");
ok($sa['status'] === 'wait' && $sb['status'] === 'wait' && $sb['lang'] === 'es' && $sc['status'] === 'queue', 'deux partenaires peuvent accepter en même temps, le troisième attend');
[, $b] = $j->go("$A/reservations/$rM"); ok(str_contains($b, 'Premier, Rapide') && str_contains($b, 'le premier qui accepte'), 'direction : la réservation nomme ceux qui ont le lien ouvert');
[, $b] = admin('lector')->go("$A/reservations/$rM"); ok(!str_contains($b, 'Rapide') && !str_contains($b, 'Premier,'), 'lector : toujours rien');
[, $raw, $s] = $pub->go("$A/api/p/{$om[1]['token']}", ['_json' => true, 'do' => 'accept', 'agree' => true, 'email' => 'rapide@partner.test', 'l' => 'es']);
ok($s['status'] === 'ok' && $st($rM) === 'withdrawn,accepted,withdrawn', 'le premier qui accepte garde le service : les autres liens se ferment, ouverts ou en file');
[$c, $raw, $s] = $pub->go("$A/api/p/{$om[0]['token']}?l=fr"); [, $raw2, $s2] = $pub->go("$A/api/p/{$om[2]['token']}?l=fr");
ok($s['status'] === 'off' && $s2['status'] === 'off' && !str_contains($raw . $raw2, 'Marca') && !str_contains($raw . $raw2, 'Plus Un'), 'les autres voient « plus disponible », sans aucune donnée');
[$c] = $pub->go("$A/api/p/{$om[0]['token']}", ['_json' => true, 'do' => 'accept', 'agree' => true, 'email' => 'premier@partner.test', 'l' => 'fr']); ok($c === 410 && $st($rM) === 'withdrawn,accepted,withdrawn', 'accord tardif de l\'autre : refusé, un seul gagnant');
$j->go("$A/reservations/$rM/sous-traiter", ['do' => 'add', 'partner' => 'Trop tard', 'contact' => '', 'mode' => 'now']); ok(count($offers($rM)) === 3, 'après un accord : plus d\'ajout');
/* deux liens ouverts : le suivant de la file ne prend son tour que lorsque plus personne n'a le lien */
$j->go("$A/reservations/$rN/sous-traiter", ['do' => 'create', 'price' => '300', 'mins' => '60', 'partner' => ['Un', 'File'], 'contact' => ['', '']]);
$j->go("$A/reservations/$rN/sous-traiter", ['do' => 'add', 'partner' => 'Deux', 'contact' => '', 'mode' => 'now']);
ok($st($rN) === 'open,queued,open', 'ajout en même temps sur une liste');
$m8 = $mails(); q("UPDATE partner_offers SET expires_at=? WHERE ref=? AND partner='Un'", [$old, $rN]); ptn_tick_all();
ok($st($rN) === 'expired,queued,open' && $mails() === $m8 + 1, 'un délai passe mais un autre lien est encore ouvert : la file n\'avance pas');
$j->go("$A/reservations/$rN/sous-traiter", ['do' => 'extend', 'id' => $offers($rN)[0]['id'], 'add' => '60']); ok($st($rN) === 'expired,queued,open', 'temps en plus sur un lien déjà éteint : refusé');
$pub->go("$A/api/p/" . $offers($rN)[2]['token'], ['_json' => true, 'do' => 'decline', 'l' => 'fr']);
ok($st($rN) === 'expired,open,declined', 'plus aucun lien ouvert : le suivant de la file prend son tour');

/* ---------- 10. Réservation marquée « sous-traitée » (liste, calendrier, application) et lien rouvert ---------- */
$mk0 = ptn_marks([$rM, $rN, $rPend]);
ok(($mk0[$rM] ?? null) === ['st' => 'ok', 'who' => 'Rapide', 'th' => true] && ($mk0[$rN]['st'] ?? '') === 'wait' && $mk0[$rN]['who'] === 'File' && !isset($mk0[$rPend]), 'marque : acceptée avec son nom, en attente avec le sien, rien sans proposition');
[, $b] = $j->go("$A/reservations/$rM"); ok(str_contains($b, 'ptn-st fr g') && str_contains($b, 'Gérée par un tiers') && str_contains($b, 'Rapide'), 'direction : la fiche porte le cadre du tiers');
[, $b] = $j->go("$A/reservations/$rN"); ok(str_contains($b, 'ptn-st fr w') && str_contains($b, 'Réservation déléguée') && str_contains($b, 'Retirer la délégation'), 'direction : cadre « en attente » tant que personne n\'a accepté');
[, $b] = $j->go("$A/reservations"); ok(str_contains($b, 'ptn-chip ok') && str_contains($b, 'Rapide') && str_contains($b, 'ptn-chip wait') && str_contains($b, '<span>Déléguée</span>'), 'direction : la liste marque les réservations sous-traitées');
foreach (['lector', 'soloresa', 'recep'] as $who) { [, $b] = admin($who)->go("$A/reservations"); [, $b2] = admin($who)->go("$A/reservations/$rM");
    ok(!str_contains($b . $b2, 'ptn-chip') && !str_contains($b . $b2, 'ptn-rib') && !str_contains($b . $b2, 'Rapide') && !str_contains($b . $b2, 'sous-traiter') && !str_contains($b . $b2, 'rapide@partner.test'), "$who : ni marque, ni nom, ni lien du partenaire"); }
$cf = gmdate('Y-m-d', time() + 86400); $ct = gmdate('Y-m-d', time() + 20 * 86400);
[$c, $raw] = $j->go("$A/calendriers/cal.json?from=$cf&to=$ct"); [$cg, $rawg] = $g->go("$A/calendriers/cal.json?from=$cf&to=$ct");
ok($c === 200 && str_contains($raw, '"ptn":{"st":"ok","who":"Rapide"') && str_contains($rawg, '"ptn":{"st":"ok"'), 'calendrier de la direction : la marque suit le service');
foreach (['lector', 'recep'] as $who) { [, $raw] = admin($who)->go("$A/calendriers/cal.json?from=$cf&to=$ct"); ok(!str_contains($raw, '"ptn"') && !str_contains($raw, 'Rapide'), "$who : calendrier sans la marque"); }
$sv = array_values(array_filter(app_services_range($cf, $ct, null, null), fn($x) => ($x['ref'] ?? '') === $rM));
ok($sv && ($sv[0]['ptn']['st'] ?? '') === 'ok' && (app_public($sv[0], true, true)['ptn']['who'] ?? '') === 'Rapide', 'application, direction : le service porte la marque');
ok($sv && !isset(app_public($sv[0], true, false)['ptn']) && !isset(app_public($sv[0], false, false, true)['ptn']) && !isset(app_public($sv[0], false)['ptn']), 'application : ni la réception, ni un chauffeur, ni un lecteur ne la reçoivent');
/* personne n'a répondu : la tentative reste visible et le lien se rouvre, le même */
q("UPDATE partner_offers SET expires_at=? WHERE ref=? AND status='open'", [$old, $rN]); ptn_tick_all(); $on = $offers($rN);
ok($st($rN) === 'expired,expired,declined' && (ptn_marks([$rN])[$rN]['st'] ?? '') === 'no', 'plus personne : la marque devient « sans réponse »');
[, $b] = $j->go("$A/reservations/$rN/sous-traiter"); ok(str_contains($b, 'Rouvrir son lien') && str_contains($b, 'name="do" value="create"') && str_contains($b, 'Sans réponse'), 'direction : la tentative reste affichée, avec le formulaire dessous');
foreach (['lector', 'recep', 'nada'] as $who) { [$c] = admin($who)->go("$A/reservations/$rN/sous-traiter", ['do' => 'reopen', 'id' => $on[0]['id']]); ok($c === 403 && $st($rN) === 'expired,expired,declined', "$who : ne rouvre aucun lien"); }
$j->go("$A/reservations/$rN/sous-traiter", ['do' => 'reopen', 'id' => $on[2]['id']]); $j->go("$A/reservations/$rM/sous-traiter", ['do' => 'reopen', 'id' => $on[0]['id']]);
ok($st($rN) === 'expired,expired,declined', 'rouvrir : ni un lien décliné, ni depuis une autre réservation');
$g->go("$A/reservations/$rN/sous-traiter", ['do' => 'reopen', 'id' => $on[0]['id']]); $o2 = $offers($rN)[0]; [, , $s] = $pub->go("$A/api/p/{$on[0]['token']}?l=fr");
ok($st($rN) === 'open,expired,declined' && $o2['token'] === $on[0]['token'] && $o2['closed_at'] === null && $s['status'] === 'wait' && $s['left'] > 3500 && $s['left'] <= 3600, 'gestionnaire : le même lien revit, avec une heure');
[, $b] = $j->go("$A/reservations/$rN/sous-traiter"); ok(str_contains($b, 'ptn-url') && str_contains($b, $on[0]['token']) && str_contains($b, 'Envoyer par WhatsApp'), 'le lien est écrit sur la page, avec son bouton d\'envoi');

/* ---------- 11. « Gérée par un tiers » et sous-traitance : un seul cadre ---------- */
$tiers = fn(Nav $nv, string $ref, string $do) => $nv->go("$A/reservations/$ref/tiers", ['do' => $do, 'how' => 'none', 'j' => '1']);
$nth = fn(string $ref) => (int)q('SELECT COUNT(*) c FROM svc_third WHERE ref=?', [$ref])->fetch()['c'];
[$c] = $tiers($j, $rN, 'set'); ok($c === 200 && $nth($rN) > 0 && $st($rN) === 'open,expired,declined', 'marquer « gérée par un tiers » garde le lien déjà envoyé');
[, $b] = $j->go("$A/reservations/$rN"); ok(substr_count($b, 'class="ptn-st') === 1 && str_contains($b, 'Réservation déléguée') && str_contains($b, '>Un<') && str_contains($b, 'Voir les liens') && str_contains($b, 'Retirer la délégation') && str_contains($b, 'Encaissement'), 'direction : un seul cadre, avec le tiers, son lien et l\'encaissement');
[, $raw] = $j->go("$A/calendriers/cal.json?from=$cf&to=$ct"); ok(str_contains($raw, '"ptn":{"st":"wait","who":"Un","th":true}'), 'calendrier : tiers et partenaire sur la même marque');
[$c] = $tiers($j, $rE, 'set'); $m11 = ptn_marks([$rE])[$rE] ?? [];
ok($c === 200 && ($m11['st'] ?? '') === 'th', 'tiers marqué à la main, sans partenaire : la marque le dit');
[, $b] = $j->go("$A/reservations/$rE"); ok(str_contains($b, 'Déléguée à') && str_contains($b, 'Sans lien') && str_contains($b, 'Indiquer le tiers et son lien') && substr_count($b, 'class="ptn-st') === 1, 'direction : la fiche propose d\'indiquer le tiers');
foreach (['lector', 'recep'] as $who) { [, $b] = admin($who)->go("$A/reservations/$rE"); ok(!str_contains($b, 'Indiquer le tiers') && !str_contains($b, 'sous-traiter') && !str_contains($b, 'Ourika Tours'), "$who : ni lien ni nom du tiers"); }
$k0 = q('SELECT how,took,at_ts FROM svc_third WHERE ref=? ORDER BY ev', [$rE])->fetchAll();
$j->go("$A/reservations/$rE/sous-traiter", ['do' => 'create', 'price' => '650', 'mins' => '60', 'partner' => ['Atlas Tiers'], 'contact' => ['0661 00 11 22'], 'lang' => ['fr']]);
$oe = $offers($rE); $le = end($oe);
ok($le['status'] === 'open' && $le['partner'] === 'Atlas Tiers' && q('SELECT how,took,at_ts FROM svc_third WHERE ref=? ORDER BY ev', [$rE])->fetchAll() === $k0, 'réservation déjà chez un tiers : on ajoute son nom et son lien, l\'encaissement noté ne bouge pas');
[, $b] = $j->go("$A/reservations/$rE"); ok(str_contains($b, 'Atlas Tiers') && str_contains($b, '650 MAD') && str_contains($b, 'En attente de réponse'), 'la fiche montre alors le tiers, son montant et l\'état du lien');
foreach (['lector', 'recep'] as $who) { [$c] = $tiers(admin($who), $rE, 'undo'); ok($c === 403 && $nth($rE) > 0, "$who : ne reprend pas un service confié à un tiers"); }
[$c] = $tiers($j, $rE, 'undo'); $oe = $offers($rE); ok($c === 200 && $nth($rE) === 0 && end($oe)['status'] === 'open', 'reprendre avec son équipe : le service revient, la proposition reste à retirer à part');

/* ---------- 12. Un partenaire accepte : la réservation passe seule « gérée par un tiers », sans encaissement ---------- */
$la = end($oe); $bal0 = q('SELECT balance_paid_at,balance_how,paid_c FROM bookings WHERE ref=?', [$rE])->fetch();
ensure_tc_schema(); q('DELETE FROM cal_assign WHERE ev=?', [$rE]); try { svc_assign(third_as(['username' => 'jefe', 'name' => 'Jefe']), $rE, 'Chofer Casa'); } catch (Throwable $e) {}
$had = (string)(q('SELECT who FROM cal_assign WHERE ev=?', [$rE])->fetch()['who'] ?? '');
[, , $s] = $pub->go("$A/api/p/{$la['token']}", ['_json' => true, 'do' => 'accept', 'agree' => true, 'email' => 'atlas@partner.test', 'l' => 'fr']);
$t12 = q('SELECT * FROM svc_third WHERE ref=?', [$rE])->fetchAll();
ok($s['status'] === 'ok' && count($t12) === 1 && (int)$t12[0]['took'] === 0 && in_array($t12[0]['how'], ['', 'none'], true) && str_starts_with($t12[0]['by_name'], 'Partenaire · Atlas Tiers'), 'accord du partenaire : la réservation passe « gérée par un tiers »');
ok(q('SELECT balance_paid_at,balance_how,paid_c FROM bookings WHERE ref=?', [$rE])->fetch() === $bal0, 'aucun encaissement n\'est noté');
ok((string)(q('SELECT who FROM cal_assign WHERE ev=?', [$rE])->fetch()['who'] ?? '') === '' && $t12[0]['drv'] === $had, 'le service ne demande plus de chauffeur ; celui qui était prévu est retenu');
[, $b] = $j->go("$A/reservations/$rE"); ok(substr_count($b, 'class="ptn-st') === 1 && str_contains($b, '>Acceptée<') && str_contains($b, 'Atlas Tiers'), 'fiche : un seul cadre, tiers et lien accepté');
$j->go("$A/reservations/$rE/sous-traiter", ['do' => 'withdraw']);
ok($nth($rE) === 0 && (string)(q('SELECT who FROM cal_assign WHERE ev=?', [$rE])->fetch()['who'] ?? '') === $had, 'mission retirée : le service revient à l\'équipe, avec son chauffeur');
/* marquée à la main avec un encaissement : retirer la mission n'y touche pas */
$rH = $mk('transfer', $T($day), 'Tiers main', $day); $tiers($j, $rH, 'set');
$j->go("$A/reservations/$rH/sous-traiter", ['do' => 'create', 'price' => '200', 'mins' => '60', 'partner' => ['Main'], 'contact' => [''], 'lang' => ['fr']]); $oh = $offers($rH);
$pub->go("$A/api/p/{$oh[0]['token']}", ['_json' => true, 'do' => 'accept', 'agree' => true, 'email' => 'main@partner.test', 'l' => 'fr']); $n0 = $nth($rH);
$j->go("$A/reservations/$rH/sous-traiter", ['do' => 'withdraw']); ok($n0 > 0 && $nth($rH) === $n0, 'tiers marqué à la main : retirer la mission ne défait pas la marque');

/* ---------- 13. Sans partenaire : « Assigner un partenaire » en haut de la fiche, avant les chauffeurs ---------- */
$rQ = $mk('transfer', $T($day), 'Sans partenaire', $day);
[, $b] = $j->go("$A/reservations/$rQ"); $pp = strpos($b, 'class="ptn-pick"'); $pc = strpos($b, 'id="chauffeur"');
ok($pp !== false && ($pc === false || $pp < $pc) && str_contains($b, "/reservations/$rQ/sous-traiter"), 'direction : la porte du partenaire est au-dessus de la liste des chauffeurs');
[, $b] = $g->go("$A/reservations/$rQ"); ok(str_contains($b, 'class="ptn-pick"'), 'gestionnaire : aussi');
foreach (['lector', 'soloresa', 'recep'] as $who) { [, $b] = admin($who)->go("$A/reservations/$rQ"); ok(!str_contains($b, 'ptn-pick') && !str_contains($b, 'sous-traiter'), "$who : pas de porte vers le partenaire"); }
[, $b] = $j->go("$A/reservations/$rOld"); ok(!str_contains($b, 'class="ptn-pick"'), 'service passé : pas de porte');

/* ---------- 14. « Retirer la délégation » : un geste, le lien s'éteint, la marque tombe partout, le service revient à l'équipe ---------- */
$rR = $mk('transfer', $T($day), 'Reprise Interne', $day);
$j->go("$A/reservations/$rR/sous-traiter", ['do' => 'create', 'price' => '500', 'mins' => '60', 'partner' => ['Sahara Reprise'], 'contact' => ['0661 00 33 44'], 'lang' => ['fr']]);
$or = $offers($rR); $tr = (string)end($or)['token'];
ok((ptn_marks([$rR])[$rR]['st'] ?? '') === 'wait', 'dès la création du lien, la réservation est marquée déléguée');
[, $b] = $j->go("$A/reservations"); ok((bool)preg_match('/rs-row[^"]* ptn-wait.{0,1500}Déléguée<\/span> · <span class="notranslate">Sahara Reprise<\/span> · <span>en attente/s', $b), 'liste des réservations : « Déléguée · nom · en attente » dès le lien');
$lastSt = function (string $r) use ($offers) { $x = $offers($r); return (string)(end($x)['status'] ?? ''); };
$dayUrl = $day === today_ma() ? "$A/aujourdhui" : ($day === ics_add_days(today_ma(), 1) ? "$A/aujourdhui?j=demain" : '');
foreach (['lector', 'soloresa', 'recep'] as $who) {
    [$c] = admin($who)->go("$A/reservations/$rR/sous-traiter", ['do' => 'release']); ok($c === 403 && $lastSt($rR) === 'open', "$who : retirer la délégation est refusé");
    [, $b] = admin($who)->go("$A/reservations"); ok(!str_contains($b, 'Sahara Reprise') && !str_contains($b, 'ptn-chip'), "$who : liste sans marque ni nom");
    [, $b] = admin($who)->go("$A/"); ok(!str_contains($b, 'Sahara Reprise') && !str_contains($b, 'ptn-chip'), "$who : accueil sans marque ni nom");
}
[$c, $b] = $j->go("$A/reservations/$rR/sous-traiter", ['do' => 'release']);
ok($lastSt($rR) === 'withdrawn' && !isset(ptn_marks([$rR])[$rR]), 'direction : délégation retirée, plus de marque');
[, , $s] = $pub->go("$A/api/p/$tr"); ok(($s['status'] ?? '') !== 'open' && !str_contains(json_encode($s), 'Reprise Interne'), 'le lien retiré ne montre plus rien');
[, $b] = $j->go("$A/reservations/$rR"); ok(!str_contains($b, 'Réservation déléguée') && str_contains($b, 'class="ptn-pick"'), 'la fiche redevient interne et propose de nouveau un partenaire');
[$c] = $j->go("$A/reservations/$rR/sous-traiter", ['do' => 'release']); ok(!q('SELECT 1 FROM svc_third WHERE ref=?', [$rR])->fetch(), 'retirer deux fois ne casse rien');
/* acceptée (donc passée « tiers » toute seule) puis retirée : tout revient */
$j->go("$A/reservations/$rR/sous-traiter", ['do' => 'create', 'price' => '500', 'mins' => '60', 'partner' => ['Sahara Reprise'], 'contact' => ['0661 00 33 44'], 'lang' => ['fr']]);
$or = $offers($rR); $tr = (string)end($or)['token'];
$pub->go("$A/api/p/$tr", ['_json' => true, 'do' => 'accept', 'agree' => true, 'email' => 'sahara@partner.test', 'l' => 'fr']);
ok((bool)q('SELECT 1 FROM svc_third WHERE ref=?', [$rR])->fetch() && (ptn_marks([$rR])[$rR]['st'] ?? '') === 'ok', 'acceptée : déléguée et tenue par le tiers');
$j->go("$A/reservations/$rR/sous-traiter", ['do' => 'release']);
ok(!q('SELECT 1 FROM svc_third WHERE ref=?', [$rR])->fetch() && !isset(ptn_marks([$rR])[$rR]) && $lastSt($rR) === 'withdrawn', 'retirer une délégation acceptée : lien éteint, plus de tiers, service interne');
/* tiers noté à la main, sans partenaire : le même bouton la rend à l'équipe */
$tiers($j, $rR, 'set'); ok((ptn_marks([$rR])[$rR]['st'] ?? '') === 'th', 'tiers à la main : marquée déléguée');
$j->go("$A/reservations/$rR/sous-traiter", ['do' => 'release']); ok(!q('SELECT 1 FROM svc_third WHERE ref=?', [$rR])->fetch(), 'tiers à la main : « Retirer la délégation » la rend à l\'équipe');

/* ---------- 15. En direct : le partenaire répond, la direction et la gestion le savent tout de suite ---------- */
$rV = $mk('transfer', $T($day), 'Direct Live', $day);
$live = function (Nav $nv, int $since) use ($A) { [$c, $raw] = $nv->go("$A/reservations/delegations.json?since=$since"); return [$c, json_decode((string)$raw, true) ?: [], (string)$raw]; };
[$c, $l0] = $live($j, -1); ok($c === 200 && isset($l0['v']) && ($l0['ev'] ?? []) === [], 'direction : première lecture, un simple repère, aucun avis ancien');
$v0 = (int)$l0['v']; $msg0 = (int)q("SELECT COUNT(*) c FROM app_msg WHERE kind='ptn'")->fetch()['c'];
$j->go("$A/reservations/$rV/sous-traiter", ['do' => 'create', 'price' => '777', 'mins' => '60', 'partner' => ['Zagora Live'], 'contact' => ['0661 00 55 66'], 'lang' => ['fr']]);
$ov = $offers($rV); $tv = (string)end($ov)['token'];
[, $h0] = $j->go("$A/reservations/$rV"); preg_match('/id="ptn-v" data-v="([a-f0-9]+)"/', $h0, $m0);
ok(!empty($m0[1]) && str_contains($h0, 'ptn-live.js'), 'fiche : empreinte et script des avis en direct');
$pub->go("$A/api/p/$tv", ['_json' => true, 'do' => 'accept', 'agree' => true, 'email' => 'zagora@partner.test', 'l' => 'fr']);
[$c, $l1, $raw] = $live($j, $v0); $e1 = $l1['ev'][0] ?? [];
ok($c === 200 && count($l1['ev']) === 1 && $e1['ref'] === $rV && $e1['k'] === 'acc' && $e1['who'] === 'Zagora Live' && !str_contains($raw, '777') && !str_contains($raw, $tv) && !str_contains($raw, 'zagora@'), 'direction : l\'accord arrive, avec le nom du partenaire, sans montant, sans lien, sans e-mail');
[, $h1] = $j->go("$A/reservations/$rV"); preg_match('/id="ptn-v" data-v="([a-f0-9]+)"/', $h1, $m1);
ok(!empty($m1[1]) && $m1[1] !== $m0[1] && str_contains($h1, '>Acceptée<'), 'fiche : l\'empreinte change, l\'état passe à « Acceptée »');
[$c, $l2, $raw] = $live($g, $v0); ok($c === 200 && ($l2['ev'][0]['who'] ?? '') === 'Zagora Live', 'gestionnaire : comme la direction');
if (q("SELECT 1 FROM users WHERE username='gestion1'")->fetch() === false) q("INSERT INTO users (username,name,role,pass_hash,created_at) VALUES ('gestion1','Gestion Un','gestion',?,?)", [pw_hash('clave-larga-gestion-1'), gmdate('Y-m-d H:i:s')]);
$gs = admin('gestion1'); [$c, $l3, $raw] = $live($gs, $v0);
ok($c === 200 && count($l3['ev'] ?? []) === 1 && $l3['ev'][0]['ref'] === $rV && $l3['ev'][0]['who'] === '' && !str_contains($raw, 'Zagora') && !str_contains($raw, '777'), 'gestion : prévenue de la réservation acceptée, sans nom du partenaire ni montant');
[, $hg] = $gs->go("$A/reservations/$rV"); ok(!str_contains($hg, 'Zagora') && !str_contains($hg, 'sous-traiter') && str_contains($hg, 'ptn-v'), 'gestion : la fiche se relit seule, sans partenaire ni lien');
foreach (['lector', 'soloresa', 'recep', 'nada'] as $who) { [$c, , $raw] = $live(admin($who), 0); ok($c !== 200 && !str_contains($raw, 'Zagora') && !str_contains($raw, $rV), "$who : aucun avis en direct ($c)"); }
[$c, , $raw] = $live($pub, 0); ok($c !== 200 && !str_contains($raw, 'Zagora'), 'sans session : rien');
for ($w8 = 0; $w8 < 40 && !q("SELECT 1 FROM app_msg WHERE dkey LIKE ?", ['ptn:' . end($ov)['id'] . ':%'])->fetch(); $w8++) usleep(100000);   // l'avis part après la réponse au partenaire
$mm = q("SELECT m.title,m.body,u.username,u.role FROM app_msg m JOIN cal_users u ON u.id=m.user_id WHERE m.kind='ptn' AND m.dkey LIKE ?", ['ptn:' . end($ov)['id'] . ':%'])->fetchAll();
ok(count($mm) === count(array_filter(app_bosses(), 'tc_sees_money')) && !array_filter($mm, fn($x) => $x['role'] !== 'boss') && (!$mm || (str_contains($mm[0]['body'], 'Zagora Live') && !str_contains($mm[0]['body'], '777'))), 'application : un avis par membre de la direction qui voit les montants, personne d\'autre');
/* refus : aussi vite */
$rW = $mk('transfer', $T($day), 'Direct Refus', $day);
$j->go("$A/reservations/$rW/sous-traiter", ['do' => 'create', 'price' => '300', 'mins' => '60', 'partner' => ['Refus Live'], 'contact' => ['0661 00 77 88'], 'lang' => ['fr']]);
$ow = $offers($rW); $v1 = (int)$live($j, -1)[1]['v'];
$pub->go("$A/api/p/" . end($ow)['token'], ['_json' => true, 'do' => 'decline', 'l' => 'fr']);
[, $l4] = $live($j, $v1); ok(($l4['ev'][0]['k'] ?? '') === 'dec' && $l4['ev'][0]['ref'] === $rW, 'refus : l\'avis arrive de la même façon');
/* délai dépassé : constaté par la lecture en direct elle-même */
$rX = $mk('transfer', $T($day), 'Direct Délai', $day);
$j->go("$A/reservations/$rX/sous-traiter", ['do' => 'create', 'price' => '300', 'mins' => '60', 'partner' => ['Délai Live'], 'contact' => ['0661 00 99 00'], 'lang' => ['fr']]);
$v2 = (int)$live($j, -1)[1]['v']; q("UPDATE partner_offers SET expires_at=? WHERE ref=? AND status='open'", [gmdate('Y-m-d H:i:s', time() - 5), $rX]);
[, $l5] = $live($j, $v2); ok(($l5['ev'][0]['k'] ?? '') === 'exp' && $l5['ev'][0]['ref'] === $rX, 'délai dépassé : l\'avis arrive dès la lecture suivante');

echo $fail ? "\n$fail échec(s) sur $n\n" : "Sous-traitance : $n vérifications, tout est bon.\n";
if (getenv('SV_KEEP')) { echo "Serveur ouvert : $A (Ctrl+C pour fermer)\n"; while (true) sleep(60); }
exit($fail ? 1 : 0);
