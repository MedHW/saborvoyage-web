<?php
declare(strict_types=1);
require_once __DIR__ . '/langx.php';
/* Réservations d'ESSAI (équipe) · pour répéter face à face avec les chauffeurs, la réception et la direction.
   Elles vivent dans la même table `bookings` et suivent exactement le même chemin qu'une réservation réelle (calendriers, attribution,
   avis au chauffeur, application, service par étapes), mais portent is_test=1 + details.test_demo=1 : jamais dans la comptabilité,
   les statistiques réelles, les factures réelles, les commissions des ambassadeurs, les gains des chauffeurs ni les avis Telegram.
   SOLO EXISTEN EN EL ENTORNO DE PRUEBAS (essai.saborvoyage.com y sus admin-essai / calendar-essai, con su propia base de datos): en el sitio real la
   página /essais da 404 y el código se rechaza como cualquier código inexistente. Dos entradas :
   · l'application / l'admin, par un PROPRIÉTAIRE (page /essais) ;
   · le site de test, avec le code PRUEBAREALSIMO.
   Seules les réservations portant le marqueur test_demo / app_demo peuvent être supprimées ici, et définitivement : une réservation réelle
   ou marquée TEST à la main n'est jamais touchée (règle du 24-12 : on n'efface pas de réservations réelles). */

const ESSAI_CODE = 'PRUEBAREALSIMO';
const ESSAI_WEB_MAX = 300;     // réservations d'essai du site gardées au plus par 24 h
const ESSAI_WEB_IP = 60;        // et par adresse IP et par heure

/* ---------- Acceso a la WEB de pruebas (essai.*): PIN pedido una vez por móvil y comprobado en el servidor al reservar ----------
   Solo protege la web pública de pruebas: no tiene nada que ver con las cuentas del admin ni de la app. El PIN se guarda como hash
   (meta essai_pin); mientras un propietario no lo cambie en Essais vale el de arranque, también guardado solo como hash. */
const ESSAI_PIN_SEED = '$2y$10$BvzisSOSnk2c9UpwpToXsu6u.VmXgV2PNQmh/kqbhQ5NqPeoYzmt.';
function essai_pin_hash(): string { try { $v = q('SELECT v FROM meta WHERE k=?', ['essai_pin'])->fetch(); if ($v && $v['v'] !== '') return (string)$v['v']; } catch (Throwable $e) {} return ESSAI_PIN_SEED; }
function essai_pin_token(): string { return hash_hmac('sha256', 'essai-access', (string)(cfg()['secret'] ?? '') . '|' . essai_pin_hash()); }
function essai_key_ok(?string $k): bool { return essai_env() && is_string($k) && $k !== '' && hash_equals(essai_pin_token(), $k); }
function essai_pin_set(string $pin): void {
    if (!preg_match('/^\d{4,8}$/', $pin)) throw new BookingError('Le code d\'accès compte de 4 à 8 chiffres.');
    $h = password_hash($pin, PASSWORD_BCRYPT);
    if (q('SELECT 1 FROM meta WHERE k=?', ['essai_pin'])->fetch()) q('UPDATE meta SET v=? WHERE k=?', [$h, 'essai_pin']); else q('INSERT INTO meta (k,v) VALUES (?,?)', ['essai_pin', $h]);
}
/** POST /api/essai/access : {pin} → {ok,key} ; {key} → {ok} (comprobación). Intentos limitados por conexión y en total. */
function essai_access_api(array $in): array {
    if (!essai_env()) json_out(['error' => 'not found'], 404);
    if (isset($in['key'])) return ['ok' => essai_key_ok((string)$in['key'])];
    $ik = 'essai_ip:' . substr(sha1(client_ip()), 0, 12); $iv = explode('|', (string)(q('SELECT v FROM meta WHERE k=?', [$ik])->fetch()['v'] ?? '0|0')); $ic = (int)$iv[0]; $iw = (int)($iv[1] ?? 0);
    if ($iw < time() - 900) { $ic = 0; $iw = time(); }
    if ($ic >= 20) throw new BookingError('Trop d\'essais. Réessayez dans quelques minutes.', 429);
    $iv2 = ($ic + 1) . '|' . $iw; if (q('SELECT 1 FROM meta WHERE k=?', [$ik])->fetch()) q('UPDATE meta SET v=? WHERE k=?', [$iv2, $ik]); else q('INSERT INTO meta (k,v) VALUES (?,?)', [$ik, $iv2]);
    $n = (int)(q('SELECT v FROM meta WHERE k=?', ['essai_pin_try'])->fetch()['v'] ?? 0); $w = (int)(q('SELECT v FROM meta WHERE k=?', ['essai_pin_win'])->fetch()['v'] ?? 0);
    if ($w < time() - 3600) { $n = 0; $w = time(); }
    if ($n >= 60) throw new BookingError('Trop d\'essais. Réessayez plus tard.', 429);
    foreach ([['essai_pin_try', (string)($n + 1)], ['essai_pin_win', (string)$w]] as [$k, $v]) { if (q('SELECT 1 FROM meta WHERE k=?', [$k])->fetch()) q('UPDATE meta SET v=? WHERE k=?', [$v, $k]); else q('INSERT INTO meta (k,v) VALUES (?,?)', [$k, $v]); }
    $pin = preg_replace('/\D/', '', (string)($in['pin'] ?? ''));
    if ($pin === '' || !password_verify($pin, essai_pin_hash())) throw new BookingError('Code incorrect.', 403);
    return ['ok' => true, 'key' => essai_pin_token()];
}

/** Interruptor interno: mientras se crea un ensayo desde /essais no se aplican los plazos mínimos de reserva (para poder ensayar «dentro de 10 minutos»). Nunca lo activa la web pública. */
function essai_bypass(?bool $set = null): bool { static $on = false; if ($set !== null) $on = $set; return $on; }
function essai_is_code(string $c): bool { return $c === ESSAI_CODE; }
function essai_active(): bool { return essai_env(); }   // el código solo vale en el entorno de pruebas (nunca en el sitio real)
/** Le code ne marche que pendant le mode essai ; sinon il se comporte comme n'importe quel code inconnu (aucune piste), et le nombre d'essais est borné. */
function essai_gate(): void {
    if (!essai_active()) promo_fail();
    $n = (int)q("SELECT COUNT(*) c FROM bookings WHERE is_test=1 AND details LIKE '%\"test_web\":1%' AND created_at>?", [gmdate('Y-m-d H:i:s', time() - 86400)])->fetch()['c'];
    $i = (int)q("SELECT COUNT(*) c FROM bookings WHERE is_test=1 AND details LIKE '%\"test_web\":1%' AND ip=? AND created_at>?", [client_ip(), gmdate('Y-m-d H:i:s', time() - 3600)])->fetch()['c'];
    if ($n >= ESSAI_WEB_MAX || $i >= ESSAI_WEB_IP) throw new BookingError('Trop de demandes, réessayez plus tard.', 429);
}
/** Réponse de /api/promo/check pour le code d'essai : aucune remise, le site affiche seulement que c'est un essai. */
function essai_check_reply(): array { essai_gate(); return ['ok' => true, 'code' => ESSAI_CODE, 'type' => 'test', 'value' => 0, 'full_only' => false, 'scope' => array_keys(B_KIND), 'min_pay' => 0]; }

/** Réservation d'essai prise depuis le site : même prix, mêmes contrôles et mêmes suites qu'une vraie, mais sans paiement et sans message de plus à un tiers. */
function essai_web_finish(array $p, string $mode, int $due, string $name, string $mail, string $tel, string $lang, string $ref, string $ip): array {
    $now = now_utc();
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,promo_code,is_test)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, $p['kind'], 'pending', $mode, 'MAD', $p['total_c'], $due, 'MAD', $due, $name, $mail, $tel, $lang, $p['item_id'], $p['unit_id'], mb_substr($p['label'], 0, 200), $p['starts'], $p['ends'],
       json_encode($p['details'], JSON_UNESCAPED_UNICODE), 'essai', !empty($p['details']['test_web']) ? 'Essai depuis le site (code ' . ESSAI_CODE . ')' : 'Essai créé depuis l\'administration', $ip, $now, $now, !empty($p['details']['test_web']) ? ESSAI_CODE : '', 1]);
    $b = booking_get($ref);
    audit('essai_cree', null, 'booking', $ref, B_KIND[$p['kind']] . ' d\'essai ' . (!empty($p['details']['test_web']) ? 'prise depuis le site' : 'créée depuis l\'administration') . ' · ' . $name);
    booking_apply_result($b, ['final' => true, 'ok' => true, 'amount_c' => $due, 'currency' => 'MAD', 'tx' => 'ESSAI-' . $ref, 'raw' => ['essai' => 1]]);
    if (function_exists('app_rev_bump')) app_rev_bump();
    return ['ref' => $ref, 'k' => book_k($ref), 'pay_url' => public_base() . lang_prefix($lang) . '/paiement/' . $ref . '/' . book_k($ref), 'test' => true];
}

/* ---------- Suppression définitive (uniquement ce qui porte le marqueur d'essai) ---------- */
function essai_marked(array $b): bool { return (int)$b['is_test'] === 1 && (strpos((string)$b['details'], '"test_demo":1') !== false || strpos((string)$b['details'], '"app_demo":1') !== false); }
/** Efface une réservation d'essai et tout ce qu'elle a produit (service, photos, chat, avis, gains, factures TEST…). Renvoie false si elle n'est pas un essai. */
function essai_purge(string $ref, ?array $u): bool {
    ensure_booking_schema();
    $b = booking_get($ref);
    if (!$b || !essai_marked($b)) return false;
    try { if ((int)q('SELECT COUNT(*) c FROM invoices WHERE booking_id=? AND test=0', [$b['id']])->fetch()['c'] > 0) return false; } catch (Throwable $e) {}   // jamais de pièce comptable réelle
    $evs = [$ref, $ref . '-out', $ref . '-back', $ref . '-co'];
    $in = implode(',', array_fill(0, count($evs), '?'));
    try { foreach (q("SELECT name FROM app_file WHERE ev IN ($in)", $evs)->fetchAll() as $f) { $path = function_exists('app_file_path') ? app_file_path((string)$f['name']) : null; if ($path && is_file($path)) @unlink($path); } } catch (Throwable $e) {}
    $del = function (string $sql, array $a) { try { q($sql, $a); } catch (Throwable $e) { /* table absente (installation plus ancienne) */ } };
    foreach (['app_rec', 'app_file', 'app_task', 'app_svc', 'app_veh', 'app_msg', 'app_chat', 'cal_assign', 'bank_vals', 'bank_collab', 'bank_lines'] as $t) $del("DELETE FROM $t WHERE ev IN ($in)", $evs);
    $del('DELETE FROM bank_lines WHERE ref=?', [$ref]);
    $del('DELETE FROM bk_log WHERE ref=?', [$ref]);
    $del('DELETE FROM mods WHERE ref=?', [$ref]);
    $del('DELETE FROM invoices WHERE booking_id=? AND test=1', [$b['id']]);
    $del('DELETE FROM payments WHERE booking_id=?', [$b['id']]);
    $del('DELETE FROM pay_tokens WHERE booking_id=?', [$b['id']]);
    $del('DELETE FROM st_bk WHERE ref=?', [$ref]);
    $del('DELETE FROM st_ev WHERE x=? OR x=?', [$ref, $ref . '|test']);
    $del('DELETE FROM bookings WHERE id=?', [$b['id']]);
    audit('essai_supprime', $u, 'booking', $ref, 'Réservation d\'essai supprimée (' . $b['item_label'] . ').');
    return true;
}
function essai_rows(): array {
    ensure_booking_schema();
    return q("SELECT * FROM bookings WHERE is_test=1 AND (details LIKE '%\"test_demo\":1%' OR details LIKE '%\"app_demo\":1%') ORDER BY id DESC LIMIT 200")->fetchAll();
}
function essai_purge_all(?array $u): int { $n = 0; foreach (essai_rows() as $b) if (essai_purge((string)$b['ref'], $u)) $n++; if ($n && function_exists('app_rev_bump')) app_rev_bump(); return $n; }

/* ---------- Création depuis l'admin / l'application ---------- */
/** Véhicule demandé, ou le premier de la flotte qui convient au nombre de personnes. */
function essai_vehicle(string $id, int $pax): string {
    $fl = doc_all()['fleet'];
    foreach ($fl as $v) if ($id !== '' && $v['id'] === $id) return $id;
    foreach ($fl as $v) if ((int)($v['seats'] ?? 0) >= $pax && (int)($v['min'] ?? 1) <= $pax) return (string)$v['id'];
    return (string)($fl[0]['id'] ?? '');
}
function essai_place(string $id, string $what): array {
    $b = loc_base()[$id] ?? null; if (!$b) throw new BookingError($what . ' : choisissez un lieu de la liste.');
    return ['id' => $b['id'], 'name' => $b['name'], 'city' => $b['city'], 'type' => $b['type'], 'lat' => $b['lat'], 'lng' => $b['lng']];
}
/** Crée un essai en suivant EXACTEMENT le chemin de la réservation du site (prix, contrôles, paiement simulé, factures TEST, suites), sans anti-bots ni délais minimum. */
function essai_create(array $in, array $u): string {
    ensure_booking_schema();
    $k = (string)($in['kind'] ?? 'transfer'); if (!isset(DCR_KINDS[$k])) throw new BookingError('Type inconnu.');
    $mail = trim((string)($in['email'] ?? '')); if ($mail === '') $mail = manager_mail(); if ($mail === '') $mail = 'saborvoyage@gmail.com';
    $w = ['kind' => $k, 'accepted' => true, 'method' => 'card', 'pay' => ($in['pay'] ?? '') === 'dep' ? 'dep' : 'full', 'lang' => site_lang(is_string($in['lang'] ?? null) ? $in['lang'] : ''),
          'customer' => ['name' => dcr_clean((string)($in['name'] ?? ''), 60) ?: 'Client', 'email' => $mail, 'phone' => (string)($in['phone'] ?? '') !== '' ? (string)$in['phone'] : '+212600000000']];
    $date = (string)($in['date'] ?? ''); $time = (string)($in['time'] ?? ''); $pax = (int)($in['pax'] ?? 2);
    if ($k === 'transfer') {
        $f = essai_place((string)($in['from'] ?? ''), 'Départ'); $t = essai_place((string)($in['to'] ?? ''), 'Arrivée');
        if ($f['id'] === $t['id']) throw new BookingError('Le départ et l\'arrivée sont identiques.');
        $w += ['tkind' => ($f['type'] === 'air' || $t['type'] === 'air') ? 'air' : 'city', 'from' => $f, 'to' => $t, 'd' => $date, 't' => $time, 'n' => $pax, 'vehicle' => essai_vehicle((string)($in['vehicle'] ?? ''), $pax), 'flight' => (string)($in['flight'] ?? ''), 'trip' => 'one'];
        if (!empty($in['rdate'])) $w += ['trip' => 'ret', 'rd' => $in['rdate'], 'rt' => (string)($in['rtime'] ?? '')];
    } elseif ($k === 'chauf') {
        $p = essai_place((string)($in['from2'] ?? $in['from'] ?? ''), 'Prise en charge');
        $w += ['city' => $p['city'], 'dur' => (string)($in['dur'] ?? 'd5'), 'pick' => $p, 'd' => $date, 't' => $time, 'pax' => $pax, 'sign' => dcr_clean((string)($in['name'] ?? ''), 60)];
    } elseif ($k === 'exc') {
        $x = null; foreach (doc_all()['exc'] as $e) if (($e['id'] ?? '') === ($in['item'] ?? '')) $x = $e;
        if (!$x) throw new BookingError('Choisissez une excursion.');
        $slot = (string)($in['slot'] ?? ''); if ($slot === '' && !empty($x['slots'][0][0])) $slot = (string)$x['slots'][0][0];   // horaire par défaut de la fiche
        $w += ['item' => (string)$x['id'], 'd' => $date, 'n' => $pax, 'mode' => (string)($in['mode'] ?? ''), 'slot' => $slot];
        $hid = (string)($in['hotel'] ?? ''); if ($hid === '' && ($x['pick'] ?? '') === 'geo') $hid = isset(loc_base()['mk-jemaa']) ? 'mk-jemaa' : '';
        if ($hid !== '') { $h = essai_place($hid, 'Prise en charge'); $w += ['pickup' => $h, 'hotel' => $h['name']]; }
    } else {
        [$item, $unit] = array_pad(explode('|', (string)($in['acc'] ?? ''), 2), 2, '');
        $w += ['item' => $item, 'unit' => $unit, 'a' => $date, 'b' => (string)($in['end'] ?? ''), 'arr' => $time !== '' ? $time : '15:00'];
    }
    if ($k !== 'acc') { /* idioma, fecha pasada, etc.: los valida price_booking como en la web */ }
    $r = booking_create($w, $u);
    $b = booking_get($r['ref']);
    if ((string)($in['note'] ?? '') !== '') q('UPDATE bookings SET note=? WHERE id=?', ['ESSAI · ' . dcr_clean((string)$in['note'], 300), $b['id']]);
    return (string)$r['ref'];
}

/* ---------- Page (propriétaires seulement : le contrôle est ici, côté serveur) ---------- */
/** Copie, en lecture seule, le catalogue PUBLIC du site réel (logements, excursions complètes comprises, véhicules, lieux, tarifs, textes) dans la base d'essai.
 *  Un seul GET vers admin.saborvoyage.com/api/catalogue : jamais d'écriture là-bas, ni de clients, réservations ou calendriers. Retourne le nombre de fiches copiées. */
function essai_import_catalogue(array $u, ?string $json = null): int {
    if (!essai_env()) throw new BookingError('Réservé à l\'environnement d\'essai.', 403);
    if ($json === null) {
        $r = http_call('GET', 'https://admin.saborvoyage.com/api/catalogue', null, null);
        if ($r['code'] !== 200 || !is_array($r['json'])) throw new BookingError('Le catalogue réel est injoignable pour le moment.');
        $d = $r['json'];
    } else $d = json_decode($json, true);
    if (!is_array($d)) throw new BookingError('Catalogue illisible.');
    $n = 0;
    foreach (['acc', 'exc', 'fleet', 'loc', 'tarif', 'crew'] as $k) {
        foreach ((array)($d[$k] ?? []) as $it) {
            if (!is_array($it) || !preg_match('/^[A-Za-z0-9_.\-]{1,80}$/', (string)($it['id'] ?? ''))) continue;
            $id = (string)$it['id']; unset($it['id']); doc_put($k, $id, $it, $u['username'] ?? 'essai'); $n++;
        }
    }
    foreach (['site', 'txt'] as $k) if (!empty($d[$k]) && is_array($d[$k])) { doc_put($k, $k, $d[$k], $u['username'] ?? 'essai'); $n++; }
    audit('essai_catalogue', $u, 'docs', (string)$n);
    return $n;
}

function essai_page(array $u): never {
    if (!essai_env()) { http_response_code(404); exit('Introuvable'); }   // en el sitio real esta página no existe
    if (($u['role'] ?? '') !== 'owner') { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Cette page est réservée aux propriétaires.</p>'); }
    ensure_booking_schema(); ensure_tc_schema();
    $self = '/essais'; $err = ''; $ok = $_SESSION['essai_ok'] ?? ''; unset($_SESSION['essai_ok']);
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $go = function (string $m) use ($self) { $_SESSION['essai_ok'] = $m; header('Location: ' . $self, true, 303); exit; };
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée : vérifiez et envoyez de nouveau.';
        else {
            $do = (string)($_POST['do'] ?? '');
            if ($do === 'purge') {
                $go(essai_purge((string)($_POST['ref'] ?? ''), $u) ? 'Essai supprimé.' : 'Essai introuvable.');
            } elseif ($do === 'purge_all') {
                $go(essai_purge_all($u) . ' essai(s) supprimé(s).');
            } elseif ($do === 'pin') {
                try { essai_pin_set(preg_replace('/\D/', '', (string)($_POST['pin'] ?? ''))); $go('Code d\'accès du site de test modifié.'); } catch (BookingError $x) { $err = $x->getMessage(); }
            } elseif ($do === 'poli') {
                $e = poli_create((string)($_POST['pw'] ?? '')); if ($e) $err = $e; else $go('Utilisateur « poli » prêt : il change de rôle en haut à droite de l\'application de test.');
            } elseif ($do === 'catalogue') {
                try { $go('Catalogue réel copié : ' . essai_import_catalogue($u) . ' fiches (lecture seule, rien n\'est modifié sur le site réel).'); } catch (BookingError $e) { $err = $e->getMessage(); }
            } elseif ($do === 'create') {
                try {
                    $ref = essai_create($_POST, $u); $who = dcr_clean((string)($_POST['who'] ?? ''), 60);
                    $as = $who === '' || dcr_assign($ref, $who, $u);
                    $go('Essai créé : ' . $ref . ($who === '' ? '.' : ($as ? '. Le chauffeur est prévenu.' : '. Le chauffeur n\'a pas pu être attribué.')));
                } catch (BookingError $e) { $err = $e->getMessage(); }
            }
        }
    }
    $cat = loc_base(); $opt = function (string $sel = '') use ($cat) { $s = ''; foreach ($cat as $c) $s .= '<option value="' . h($c['id']) . '"' . ($c['id'] === $sel ? ' selected' : '') . '>' . h($c['name']) . ' · ' . h($c['city']) . '</option>'; return $s; };
    $t = time() + 3600; $t = (int)(ceil($t / 300) * 300); $tz = new DateTimeZone('Africa/Casablanca'); $d0 = (new DateTime('@' . $t))->setTimezone($tz);
    $drv = array_column(q("SELECT name FROM cal_users WHERE role='driver' AND active=1 ORDER BY name")->fetchAll(), 'name');
    $dopt = '<option value="">À attribuer plus tard</option>'; foreach ($drv as $n) $dopt .= '<option>' . h($n) . '</option>';
    $exc = ''; foreach (doc_all()['exc'] as $e) $exc .= '<option value="' . h((string)$e['id']) . '">' . h((string)($e['n'] ?? $e['id'])) . '</option>';
    $acc = ''; foreach (doc_all()['acc'] as $r) foreach ($r['units'] ?? [] as $x) $acc .= '<option value="' . h($r['id'] . '|' . ($x['id'] ?? '')) . '">' . h((string)$r['name'] . ' · ' . (string)($x['n'] ?? '')) . '</option>';
    $csrf = '<input type="hidden" name="csrf" value="' . h(csrf()) . '">';
    $sel = fn(string $l, string $n, string $o) => '<label class="sv-f"><span>' . $l . '</span><select name="' . $n . '">' . $o . '</select></label>';
    $fld = fn(string $l, string $n, string $type = 'text', string $x = '', string $v = '') => field($l, $n, $type, $x, $v);
    $fleet = ''; foreach (doc_all()['fleet'] as $v) $fleet .= '<option value="' . h((string)$v['id']) . '">' . h((string)($v['n'] ?? $v['id'])) . '</option>';
    $durs = ''; foreach (CHAUF_LABEL as $c => $l) $durs .= '<option value="' . h($c) . '"' . ($c === 'd5' ? ' selected' : '') . '>' . h($l) . '</option>';
    $g = fn(string $kinds, string $html) => '<div class="full es-g" data-k="' . $kinds . '" style="display:contents">' . $html . '</div>';
    $form = '<form method="post" action="' . $self . '" class="sv-card g2" style="max-width:820px" id="es-f">' . $csrf . '<input type="hidden" name="do" value="create">'
        . $sel('Service', 'kind', '<option value="transfer">Transfert</option><option value="chauf">Chauffeur privé</option><option value="exc">Excursion</option><option value="acc">Logement</option>')
        . $g('transfer', $sel('Départ', 'from', $opt('rak')) . $sel('Arrivée', 'to', $opt(isset($cat['mk-jemaa']) ? 'mk-jemaa' : '')) . $sel('Véhicule', 'vehicle', $fleet) . $fld('Numéro de vol (facultatif)', 'flight', 'text', 'maxlength="20"')
            . $fld('Retour : date (facultatif)', 'rdate', 'date', '') . $fld('Retour : heure', 'rtime', 'time', ''))
        . $g('chauf', $sel('Prise en charge', 'from2', $opt('mk-jemaa')) . $sel('Durée', 'dur', $durs))
        . $g('exc', $sel('Excursion', 'item', '<option value="">—</option>' . $exc) . $sel('Formule', 'mode', '<option value="grp">En groupe</option><option value="priv">Privée</option>'))
        . $g('acc', $sel('Logement', 'acc', '<option value="">—</option>' . $acc) . $fld('Départ du logement', 'end', 'date', '', (clone $d0)->modify('+2 days')->format('Y-m-d')))
        . $fld('Date (arrivée pour un logement)', 'date', 'date', 'required', $d0->format('Y-m-d')) . $fld('Heure', 'time', 'time', 'required', $d0->format('H:i'))
        . $fld('Personnes', 'pax', 'number', 'min="1" max="30" required', '2') . $sel('Paiement du client', 'pay', '<option value="full">Tout payé en ligne</option><option value="dep">Acompte 30 % (reste à régler sur place)</option>')
        . $fld('Nom du client', 'name', 'text', 'maxlength="60"', 'Client') . $fld('Téléphone', 'phone', 'tel', 'maxlength="30"', '+212600000000')
        . $fld('E-mail du client (les messages de l\'essai partent ici)', 'email', 'email', 'autocomplete="off"', manager_mail()) . $sel('Langue du client', 'lang', '<option value="fr">Français</option><option value="en">English</option><option value="es">Español</option><option value="ar">العربية</option>')
        . $sel('Chauffeur', 'who', $dopt) . '<button class="sv-btn">Créer l\'essai</button></form>'
        . '<script>(function(){var f=document.getElementById("es-f");if(!f)return;var k=f.elements.kind;function up(){f.querySelectorAll(".es-g").forEach(function(g){var on=g.dataset.k===k.value;g.style.display=on?"contents":"none";g.querySelectorAll("select,input").forEach(function(e){e.disabled=!on})});var fr=f.elements.from2;if(fr)fr.disabled=k.value!=="chauf"}k.addEventListener("change",up);up()})()</script>';
    $rows = '';
    foreach (essai_rows() as $b) {
        $d = json_decode((string)$b['details'], true) ?: [];
        $rows .= '<li class="dc-r"><div class="dc-w"><b>' . h(date('d/m', strtotime((string)$b['starts_on']))) . '</b><span>' . h((string)($d['time'] ?? $d['slot_label'] ?? $d['arr'] ?? '')) . '</span></div><div class="dc-m"><b>' . h((string)$b['item_label']) . '</b><span>' . h($b['ref'] . ' · ' . $b['customer_name'] . (!empty($d['test_web']) ? ' · site' : '')) . '</span></div>'
            . '<a class="sv-btn ghost" href="' . h(dgm_manage_url($b)) . '" target="_blank" rel="noopener">Lien client</a><form method="post" action="' . $self . '" class="dc-x" onsubmit="return confirm(\'Supprimer cet essai pour toujours ?\')">' . $csrf . '<input type="hidden" name="do" value="purge"><input type="hidden" name="ref" value="' . h($b['ref']) . '"><button class="sv-btn ghost">Supprimer</button></form></li>';
    }
    $inner = '<link rel="stylesheet" href="/assets/dcr.css?v=' . av('dcr.css') . '"><div class="dc"><h1>Réservations d\'essai</h1>'
        . '<p class="dc-ban">Pour répéter avec l\'équipe. Elles fonctionnent comme les vraies (attribution, service par étapes, avis) mais ne comptent nulle part : ni comptabilité, ni statistiques, ni commissions, ni message à un client réel.</p>'
        . ($ok ? '<p class="rs-note ok" role="status">' . h($ok) . '</p>' : '') . ($err ? '<p class="rs-note bad" role="alert">' . h($err) . '</p>' : '')
        . '<p class="hint">Entorno de pruebas: aquí el código <b>' . h(ESSAI_CODE) . '</b> funciona en la web de pruebas, sin pagos, correos ni Telegram reales.</p>'
        . '<form method="post" action="' . $self . '" class="sv-card" style="max-width:820px;margin:0 0 14px">' . $csrf . '<input type="hidden" name="do" value="catalogue"><p class="hint">Mêmes logements, excursions (complètes aujourd\'hui comprises), véhicules et prix que le site réel. Copie en lecture seule : ni clients ni réservations.</p><button class="sv-btn ghost">Charger le catalogue réel</button></form>'
        . '<form method="post" action="' . $self . '" class="sv-card" style="max-width:820px;margin:0 0 14px">' . $csrf . '<input type="hidden" name="do" value="poli"><p class="hint">Utilisateur <b>poli</b> : un seul compte de test, uniquement sur ce site de test, qui change de rôle (chauffeur, gestionnaires, coordination, direction) en haut à droite de l\'application. Choisissez son mot de passe (10 caractères minimum).</p><input name="pw" type="password" autocomplete="new-password" minlength="10" placeholder="Mot de passe de poli" style="max-width:260px"> <button class="sv-btn ghost">Créer / réinitialiser poli</button></form>'
        . '<form method="post" action="' . $self . '" class="sv-card" style="max-width:820px;margin:0 0 14px">' . $csrf . '<input type="hidden" name="do" value="pin"><p class="hint">Code d\'accès à la <b>web</b> de test (essai.saborvoyage.com), demandé une fois par téléphone. Il ne concerne ni l\'administration ni l\'application.</p><input name="pin" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" placeholder="Nouveau code (4 à 8 chiffres)" autocomplete="off" style="max-width:260px"> <button class="sv-btn ghost">Changer le code</button></form>'
        . '<h2>Créer un essai</h2>' . $form
        . '<h2>Essais en cours</h2>' . ($rows ? '<ul class="dc-l">' . $rows . '</ul><form method="post" action="' . $self . '" onsubmit="return confirm(\'Supprimer tous les essais pour toujours ?\')">' . $csrf . '<input type="hidden" name="do" value="purge_all"><button class="sv-btn ghost">Tout supprimer</button></form>' : '<p class="hint">Aucun essai.</p>')
        . '</div>';
    shell($u, '/essais', 'Réservations d\'essai', $inner);
}
