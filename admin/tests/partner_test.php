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
ok(str_contains($b, 'Proposée à Atlas Découverte') && str_contains($b, '4 321 MAD'), 'propriétaire : la réservation montre « En attente »');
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
[, $b] = $j->go("$A/reservations/$rT"); ok(str_contains($b, 'Atlas Découverte a accepté') && str_contains($b, 'atlas@partner.test'), 'propriétaire : la réservation montre « Confirmée »');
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

echo $fail ? "\n$fail échec(s) sur $n\n" : "Sous-traitance : $n vérifications, tout est bon.\n";
if (getenv('SV_KEEP')) { echo "Serveur ouvert : $A (Ctrl+C pour fermer)\n"; while (true) sleep(60); }
exit($fail ? 1 : 0);
