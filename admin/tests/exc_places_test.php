<?php
declare(strict_types=1);
/* Places par jour des excursions : le jour se ferme seul, le serveur refuse au-delà, le site public ne reçoit que ce qu'il doit savoir.
   Uso: php admin/tests/exc_places_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : admin/config.local.php existe.\n"); exit(2); }
$dsn = getenv('SV_DSN') ?: 'sqlite:' . sys_get_temp_dir() . '/sv_pl_' . getmypid() . '.db';
register_shutdown_function(function () use ($conf) { @unlink($conf); });
file_put_contents($conf, '<?php return ' . var_export(['dsn' => $dsn, 'user' => getenv('SV_USER') ?: null, 'pass' => getenv('SV_PASS') ?: null, 'secret' => 'test-secret', 'payments' => ['gateway' => 'sandbox', 'min_form_ms' => 0, 'ip_hourly' => 500], 'notify_email' => 't@example.com', 'mail_from' => 'n@example.com'], true) . ';');
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis', 'notify', 'support', 'teamcal', 'app'] as $f) require_once "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test'; $fail = 0;
function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema(); ensure_bureau_schema(); promo_ensure(); dgm_schema();
foreach (['docs', 'meta', 'bookings'] as $t) { try { db()->exec("DELETE FROM $t"); } catch (Throwable $e) {} }
foreach (['mad_unit' => 'mad', 'exc_fix900_v1' => '1'] as $k => $v) { try { nt_meta_set($k, $v); } catch (Throwable $e) {} }
$fiche = ['o' => 1, 'n' => 'Sortie test', 'p' => 500, 'g' => 300, 't' => 'exc', 's' => 'Court.', 'cap' => 12];
doc_put('exc', 'sortie', $fiche, 't'); doc_put('exc', 'libre', ['cap' => 0, 'n' => 'Sans limite'] + $fiche, 't');
$d = gmdate('Y-m-d', time() + 20 * 86400); $d2 = gmdate('Y-m-d', time() + 21 * 86400); $x = ['id' => 'sortie'] + $fiche;
$book = function (int $n, string $mail, string $mode = 'grp', string $item = 'sortie') use ($d) {
    try { $r = booking_create(['kind' => 'exc', 'item' => $item, 'd' => $d, 'n' => $n, 'mode' => $mode, 'pay' => 'full', 'accepted' => true, 'el' => 99999, 'website' => '', 'lang' => 'fr', 'customer' => ['name' => 'Client Test', 'email' => $mail, 'phone' => '+212600000000']])['ref'];
        q('UPDATE bookings SET is_test=0, gateway=? WHERE ref=?', ['payzone', $r]); return $r; }   // la passerelle de test marque TEST : ici on simule de vraies réservations
    catch (BookingError $e) { return $e->extra['code'] ?? $e->getMessage(); }
};
$pay = fn(string $ref) => q("UPDATE bookings SET status='paid', paid_c=due_c, updated_at=? WHERE ref=?", [now_utc(), $ref]);
ok(exc_left($x, $d) === 12 && exc_left(['cap' => 0] + $x, $d) === null, 'jour vide : 12 places ; sans « places par jour » : pas de limite');
$a = $book(5, 'a@example.com'); ok(str_starts_with($a, 'SV-'), 'première réservation acceptée (' . $a . ')');
ok(exc_left($x, $d) === 7, 'un paiement en cours retient ses places');
$a2 = $book(6, 'A@example.com'); ok(str_starts_with($a2, 'SV-') && exc_left($x, $d) === 6, 'le même client qui recommence ne retient pas ses places deux fois'); $pay($a2);
$b = $book(3, 'b@example.com', 'priv'); $pay($b); ok(exc_left($x, $d) === 3, 'groupe et privé partagent les places du jour');
ok($book(4, 'c@example.com') === 'seats', '4 personnes pour 3 places : refusé');
$c = $book(3, 'c@example.com'); ok(str_starts_with($c, 'SV-') && exc_left($x, $d) === 0, 'les 3 dernières places se vendent'); $pay($c);
ok($book(1, 'z@example.com') === 'full', 'jour complet : refusé par le serveur');
ok(str_starts_with($book(4, 'z@example.com', 'grp', 'libre'), 'SV-'), 'une fiche sans limite reste ouverte');
$pub = json_decode(json_encode(exc_places_public($x)), true);
ok($pub['d'][$d]['l'] === 0 && $pub['z']['l'] === 12, 'site public : jour complet annoncé');
ok(!isset(array_column(catalogue()['exc'], null, 'id')['sortie']['cap']) && array_column(catalogue()['exc'], null, 'id')['sortie']['lim'] === true, 'le catalogue public ne donne pas le total de places');
ok(exc_seat_state(100, 40) === [] && exc_seat_state(100, 50) === ['p' => 50] && exc_seat_state(100, 72) === ['p' => 30] && exc_seat_state(100, 88) === ['l' => 12, 'p' => 10] && exc_seat_state(100, 97) === ['l' => 3], 'seuils : rien au-dessus de 50 %, puis pourcentage, puis nombre exact');
/* annulation et changement de date */
q("UPDATE bookings SET status='cancelled' WHERE ref=?", [$b]); ok(exc_left($x, $d) === 3, 'une annulation libère les places');
q("UPDATE bookings SET starts_on=?, ends_on=? WHERE ref=?", [$d2, $d2, $c]); ok(exc_left($x, $d) === 6 && exc_left($x, $d2) === 9, 'un changement de date déplace les places');
$try = function (int $n) use ($c, $d) { $bk = booking_get($c); $bk['d']['people'] = $n; try { dgm_seats($bk, ['date' => $d], 'fr'); return true; } catch (BookingError $e) { return false; } };
ok($try(6) && !$try(7), 'le client ne peut pas déplacer sa réservation vers un jour sans assez de places');
/* deux clients au même instant */
q('DELETE FROM bookings'); $r1 = $book(8, 'm@example.com'); $id1 = (int)booking_get($r1)['id'];
ok(exc_left($x, $d, 'X', '', $id1) === 12 && exc_left($x, $d, 'X', '', $id1 + 1) === 4, 'réservations simultanées : la plus ancienne passe avant');
q("UPDATE bookings SET updated_at='2020-01-01 00:00:00'"); ok(exc_left($x, $d) === 12, 'un paiement abandonné rend les places');
/* paiement terminé trop tard */
$r2 = $book(12, 'n@example.com'); $pay($r2); $bk = booking_get($r1);
booking_apply_result($bk, ['final' => true, 'ok' => true, 'amount_c' => (int)$bk['charge_c'], 'currency' => 'MAD', 'tx' => 'T1', 'raw' => []]);
ok(str_starts_with((string)booking_get($r1)['note'], 'PLACES DÉPASSÉES'), 'paiement tardif sur un jour complet : l\'équipe est prévenue');
q('DELETE FROM bookings');
echo $fail ? "$fail échecs\n" : "OK\n"; exit($fail ? 1 : 0);
