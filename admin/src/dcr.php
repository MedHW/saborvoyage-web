<?php
require_once __DIR__ . '/langx.php';
/* DCR · Département de Création de Réservations.
   Réservations prises en dehors du site (téléphone, WhatsApp, comptoir). Elles vont dans la même table `bookings`
   (details.ext = 1, passerelle « manual »), donc elles apparaissent dans les calendriers et dans l'application
   avec un cadre jaune, mais : aucun paiement en ligne, aucune facture ni message client automatique, et rien de ce
   que le client doit payer n'est compté comme encaissé (paid_c = 0 : tout le montant est « à régler sur place »).
   Droits : propriétaire et gestionnaire créent ; lecture seule voit la liste ; réception crée (comptoir) sans voir les montants.
   Les lieux viennent toujours de la liste (catalogue ou Google), jamais d'un texte libre. */

const DCR_KINDS = ['transfer' => 'Transfert', 'exc' => 'Excursion', 'acc' => 'Logement', 'chauf' => 'Chauffeur privé'];

function dcr_clean(string $s, int $max = 120): string { return trim(mb_substr(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s), 0, $max)); }

/** Un lieu choisi dans la liste (catalogue, Google) : le serveur retrouve ses coordonnées lui-même. Jamais de texte libre. */
function dcr_place($raw, string $what, bool $need = true): ?array {
    $p = is_array($raw) ? $raw : json_decode((string)$raw, true);
    if (!is_array($p) || (string)($p['id'] ?? '') === '') { if ($need) throw new BookingError($what . ' : choisissez le lieu dans la liste.'); return null; }
    $o = resolve_place($p, $what); $base = loc_base()[$o['id']] ?? null;
    if ($base) { $o['name'] = $base['name']; $o['type'] = $base['type']; } elseif ($o['type'] === 'air') $o['type'] = 'addr';
    return array_intersect_key($o, array_flip(['id', 'name', 'city', 'type', 'lat', 'lng', 'src', 'alert'])) + ['map' => 'https://www.google.com/maps/search/?api=1&query=' . $o['lat'] . ',' . $o['lng']];
}
/** Étapes d'une réservation que l'on peut confier à un chauffeur. */
function dcr_events(string $ref, string $k, bool $ret): array { return $k === 'acc' ? [] : ($k === 'exc' ? [$ref] : ($ret ? [$ref . '-out', $ref . '-back'] : [$ref . '-out'])); }
/** Confie le service au chauffeur choisi et le prévient, comme depuis l'application. */
function dcr_assign(string $ref, string $who, array $u): bool {
    $b = booking_get($ref); if (!$b || $who === '') return false; $d = json_decode((string)$b['details'], true) ?: [];
    $as = ['username' => (string)$u['username'], 'name' => (string)($u['name'] ?? ''), 'role' => 'boss', 'level' => 'edit', 'cals' => 'tr,ex,ac']; $ok = true;
    foreach (dcr_events($ref, $b['kind'], ($d['trip'] ?? '') === 'ret') as $ev) {
        [$done] = tc_assign($as, $ev, $who); $ok = $ok && $done;
        if ($done && ($dr = app_driver_user($who)) && ($sv = array_values(array_filter(app_services(str_ends_with($ev, '-back') ? (string)$d['rdate'] : (string)$b['starts_on']), fn($x) => $x['id'] === $ev)))) {
            $x = $sv[0]; app_notify((int)$dr['id'], 'assign', app_t('assign', app_lang_of($dr), ($x['time'] !== '' ? $x['time'] . ' ' : '') . ($x['from'] ?? $x['label'] ?? '')), app_summary($x), $ev, 'asg:' . $ev . ':' . $dr['id'] . ':' . time(), tc_label($as));
        }
    }
    return $ok;
}

/** Crée une réservation externe. Lève BookingError si une donnée est invalide. Retourne la référence. */
function dcr_create(array $in, array $u): string {
    ensure_booking_schema();
    $k = (string)($in['kind'] ?? ''); if (!isset(DCR_KINDS[$k])) throw new BookingError('Type de réservation inconnu.');
    $name = dcr_clean((string)($in['name'] ?? ''), 80); if ($name === '') throw new BookingError('Indiquez le nom du client.');
    $phone = dcr_clean((string)($in['phone'] ?? ''), 30);
    $email = trim((string)($in['email'] ?? '')); if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new BookingError('Adresse e-mail invalide.');
    $total = (int)round(max(0, min(1000000, (float)str_replace(',', '.', (string)($in['price'] ?? '0')))) * 100);
    $note = dcr_clean((string)($in['note'] ?? ''), 400); $lang = site_lang(is_string($in['lang'] ?? null) ? $in['lang'] : '');
    if (ok_date($in['date'] ?? '') < today_ma()) throw new BookingError('Cette date est déjà passée.');
    $d = ['ext' => 1, 'ext_by' => (string)($u['username'] ?? ''), 'ext_src' => dcr_clean((string)($in['src'] ?? ''), 40)];
    $item = ''; $unit = ''; $label = '';
    if ($k === 'transfer') {
        $date = ok_date($in['date'] ?? ''); $time = ok_time($in['time'] ?? ''); $ends = $date;
        $pax = max(1, min(30, (int)($in['pax'] ?? 2)));
        $f = dcr_place($in['from'] ?? '', 'Départ'); $t = dcr_place($in['to'] ?? '', 'Arrivée');
        if ($f['id'] === $t['id']) throw new BookingError('Le départ et l\'arrivée sont identiques.');
        $d += ['date' => $date, 'time' => $time, 'trip' => 'one', 'passengers' => $pax, 'from' => $f, 'to' => $t, 'vehicle_label' => dcr_clean((string)($in['vehicle'] ?? ''), 40), 'flight' => dcr_clean((string)($in['flight'] ?? ''), 20), 'km' => haversine_km([$f['lat'], $f['lng']], [$t['lat'], $t['lng']]), 'child_seats' => max(0, min(6, (int)($in['seats'] ?? 0)))];
        if (!empty($in['rdate'])) { $d['trip'] = 'ret'; $d['rdate'] = ok_date($in['rdate']); $d['rtime'] = ok_time($in['rtime'] ?? ''); if ($d['rdate'] . $d['rtime'] <= $date . $time) throw new BookingError('Le retour doit être après l\'aller.'); $ends = max($date, $d['rdate']); }
        $item = 'transfer'; $label = 'Transfert · ' . $f['name'] . ' → ' . $t['name'];
    } elseif ($k === 'chauf') {
        $date = ok_date($in['date'] ?? ''); $time = ok_time($in['time'] ?? ''); $ends = $date;
        $hours = max(1, min(14, (int)($in['hours'] ?? 4))); $pax = max(1, min(8, (int)($in['pax'] ?? 2)));
        $pick = dcr_place($in['from'] ?? '', 'Prise en charge'); $from = $pick['name'];
        $d += ['city' => $pick['city'], 'map' => $pick['map'], 'date' => $date, 'time' => $time, 'hours' => $hours, 'dur' => $hours . ' h', 'km_incl' => 0, 'pax' => $pax, 'pick' => $pick];
        $item = 'chauf'; $label = 'Chauffeur privé · ' . $hours . ' h · ' . $from;
    } elseif ($k === 'exc') {
        $x = null; foreach (doc_all()['exc'] as $e) if (($e['id'] ?? '') === ($in['item'] ?? '')) $x = $e;
        if (!$x) throw new BookingError('Choisissez une excursion.');
        $date = ok_date($in['date'] ?? ''); $ends = $date; $people = max(1, min(40, (int)($in['pax'] ?? 2)));
        $slot = (string)($in['time'] ?? ''); if ($slot !== '') ok_time($slot);
        $lf = exc_left($x, $date); if ($lf !== null && $people > $lf) throw new BookingError($lf ? 'Il reste ' . $lf . ' place(s) ce jour-là. Pour en ajouter, changez « Places par jour » dans la fiche.' : 'Ce jour est complet. Pour ajouter des places, changez « Places par jour » dans la fiche.');
        $hp = dcr_place($in['hotel'] ?? '', 'Prise en charge', false);
        $mode = in_array($in['mode'] ?? '', ['priv', 'grp'], true) ? $in['mode'] : '';
        $d += ['people' => $people, 'hotel' => $hp ? $hp['name'] : '', 'pickup' => $hp, 'slot_label' => $slot, 'mode' => $mode, 'date' => $date];
        $item = (string)$x['id']; $label = (string)($x['n'] ?? $x['id']) . ($mode === 'priv' ? ' · Privée' : ($mode === 'grp' ? ' · En groupe' : ''));
    } else {
        $acc = null; $un = null;
        foreach (doc_all()['acc'] as $r) if (($r['id'] ?? '') === ($in['item'] ?? '')) { $acc = $r; foreach ($r['units'] ?? [] as $x) if (($x['id'] ?? '') === ($in['unit'] ?? '')) $un = $x; }
        if (!$acc || !$un) throw new BookingError('Choisissez un logement.');
        $date = ok_date($in['date'] ?? ''); $ends = ok_date($in['end'] ?? '');
        $n = nights_between($date, $ends); if ($n < 1 || $n > 90) throw new BookingError('Durée de séjour invalide (1 à 90 nuits).');
        if ($c = acc_clash((string)$acc['id'], (string)$un['id'], $date, $ends, '')) throw new BookingError('Logement déjà occupé du ' . $c['a'] . ' au ' . $c['b'] . '.');
        $arr = (string)($in['time'] ?? '15:00'); $arr = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $arr) ? $arr : '15:00';
        $d += ['arr' => $arr, 'checkin' => '15:00', 'checkout' => '11:00', 'nights' => $n, 'guests' => max(1, min(20, (int)($in['pax'] ?? 2)))];
        $item = (string)$acc['id']; $unit = (string)$un['id']; $label = (string)$acc['name'] . ' · ' . (string)($un['n'] ?? '');
    }
    $ref = new_ref($k); $now = now_utc();
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_c,is_test) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, $k, 'paid', 'full', 'MAD', $total, 0, 'MAD', 0, $name, $email, $phone, $lang, $item, $unit, $label, $date, $ends, json_encode($d, JSON_UNESCAPED_UNICODE), 'manual', $note, client_ip(), $now, $now, 0, 0]);
    if ($k === 'acc') { try { block_calendar(booking_get($ref)); } catch (Throwable $e) {} }
    audit('reservation_externe', $u, 'booking', $ref, DCR_KINDS[$k] . ' créée à la main (hors site) pour ' . $name . '.');
    if (function_exists('app_rev_bump')) app_rev_bump();
    return $ref;
}

/** Annule une réservation externe (elle n'est jamais effacée). */
function dcr_cancel(string $ref, array $u): bool {
    $b = q("SELECT * FROM bookings WHERE ref=? AND gateway='manual' AND status='paid'", [$ref])->fetch();
    if (!$b) return false;
    q("UPDATE bookings SET status='cancelled', updated_at=? WHERE id=?", [now_utc(), $b['id']]);
    if ($b['kind'] === 'acc') { try { unblock_calendar($b); } catch (Throwable $e) {} }
    if (function_exists('app_booking_closed')) app_booking_closed($b);   // le chauffeur attribué est prévenu
    audit('reservation_externe_annulee', $u, 'booking', $ref, 'Réservation externe annulée.');
    if (function_exists('app_rev_bump')) app_rev_bump();
    return true;
}

/** Dernière saisie (gardée si une donnée est refusée). */
function dcr_v(array $o, string $n, string $def = ''): string { return isset($o[$n]) && is_string($o[$n]) ? $o[$n] : $def; }
function dcr_form(string $k, array $o): string {
    $f = fn(string $l, string $n, string $t = 'text', string $x = '', string $def = '') => field($l, $n, $t, $x, dcr_v($o, $n, $def));
    $sel = function (string $l, string $n, array $op) use ($o) { $s = '<label class="sv-f"><span>' . $l . '</span><select name="' . $n . '">'; foreach ($op as $v => $t) $s .= '<option value="' . h((string)$v) . '"' . (dcr_v($o, $n) === (string)$v ? ' selected' : '') . '>' . h($t) . '</option>'; return $s . '</select></label>'; };
    $place = function (string $l, string $n, bool $need = true) use ($o) {   // le champ visible sert à chercher ; seul un lieu choisi dans la liste est envoyé
        $j = dcr_v($o, $n); $p = json_decode($j, true); $nm = is_array($p) ? (string)($p['name'] ?? '') : ''; if ($nm === '') $j = '';
        return '<div class="sv-f dc-pl full"><label for="dc-' . $n . '"><span>' . $l . '</span></label><input id="dc-' . $n . '" type="text" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="dcl-' . $n . '" autocomplete="off" placeholder="Hôtel, riad, adresse ou aéroport" value="' . h($nm) . '"' . ($need ? ' required' : '') . '><input type="hidden" name="' . $n . '" value="' . h($j) . '"><ul id="dcl-' . $n . '" role="listbox" hidden></ul></div>';
    };
    $min = 'required min="' . today_ma() . '"'; $sec = fn(string $t) => '<h3 class="full">' . $t . '</h3>';
    $b = $sec('Service');
    if ($k === 'transfer') {
        $b .= $place('Départ', 'from') . $place('Arrivée', 'to') . '<div class="dc-map" data-map="from,to"></div>' . $f('Date', 'date', 'date', $min) . $f('Heure', 'time', 'time', 'required')
            . $f('Personnes', 'pax', 'number', 'min="1" max="30" required', '2') . $f('Sièges enfant', 'seats', 'number', 'min="0" max="6"', '0') . $f('Numéro de vol (facultatif)', 'flight', 'text', 'maxlength="20"') . $f('Véhicule (facultatif)', 'vehicle', 'text', 'maxlength="40"')
            . '<details class="full dc-ret"' . (dcr_v($o, 'rdate') !== '' ? ' open' : '') . '><summary>Ajouter un retour</summary><div class="dc-2">' . $f('Date du retour', 'rdate', 'date', 'min="' . today_ma() . '"') . $f('Heure du retour', 'rtime', 'time') . '</div></details>';
    } elseif ($k === 'chauf') {
        $b .= $place('Prise en charge', 'from') . '<div class="dc-map" data-map="from"></div>' . $f('Date', 'date', 'date', $min) . $f('Heure', 'time', 'time', 'required') . $f('Durée (heures)', 'hours', 'number', 'min="1" max="14" required', '4') . $f('Personnes', 'pax', 'number', 'min="1" max="8" required', '2');
    } elseif ($k === 'exc') {
        $op = ['' => 'Choisir…']; foreach (doc_all()['exc'] as $e) $op[(string)$e['id']] = (string)($e['n'] ?? $e['id']);
        $b .= $sel('Excursion', 'item', $op) . $sel('Formule', 'mode', ['' => 'Non précisée', 'grp' => 'En groupe', 'priv' => 'Privée']) . $place('Prise en charge (facultatif)', 'hotel', false) . '<div class="dc-map" data-map="hotel"></div>' . $f('Date', 'date', 'date', $min) . $f('Heure de départ (facultatif)', 'time', 'time') . $f('Personnes', 'pax', 'number', 'min="1" max="40" required', '2');
    } else {
        $op = ['' => 'Choisir…']; foreach (doc_all()['acc'] as $r) foreach ($r['units'] ?? [] as $x) $op[$r['id'] . '|' . ($x['id'] ?? '')] = (string)$r['name'] . ' · ' . (string)($x['n'] ?? '');
        $b .= $sel('Logement', 'acc', $op) . $f('Personnes', 'pax', 'number', 'min="1" max="20" required', '2') . $f('Arrivée', 'date', 'date', $min) . $f('Départ', 'end', 'date', $min) . $f('Heure d\'arrivée', 'time', 'time', '', '15:00');
    }
    $b .= $sec('Client') . $f('Nom du client', 'name', 'text', 'required maxlength="80" autocomplete="off"') . $f('Téléphone', 'phone', 'tel', 'maxlength="30" autocomplete="off" placeholder="+212 6…"') . $f('E-mail (facultatif)', 'email', 'email', 'autocomplete="off"') . $sel('Langue du client', 'lang', ['fr' => 'Français', 'en' => 'English', 'es' => 'Español', 'ar' => 'العربية'])
        . $sec('Suivi') . $f('Prix total en MAD, à régler sur place', 'price', 'text', 'inputmode="decimal"', '0') . $sel('Origine', 'src', ['WhatsApp' => 'WhatsApp', 'Téléphone' => 'Téléphone', 'Comptoir' => 'Comptoir', 'Autre' => 'Autre']);
    if ($k !== 'acc') $b .= $sel('Chauffeur', 'who', ['' => 'À attribuer plus tard'] + array_combine($n = array_column(q("SELECT * FROM cal_users WHERE role='driver' AND active=1 ORDER BY name")->fetchAll(), 'name'), $n));
    $b .= '<label class="sv-f full"><span>Note pour l\'équipe</span><textarea name="note" rows="2" maxlength="400">' . h(dcr_v($o, 'note')) . '</textarea></label>';
    return '<form method="post" action="/reservations-externes?k=' . h($k) . '" class="sv-card g2 dc-f" style="max-width:820px"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="create"><input type="hidden" name="once" value="' . bin2hex(random_bytes(8)) . '"><input type="hidden" name="kind" value="' . h($k) . '">' . $b . '<button class="sv-btn">Créer la réservation</button></form>';
}

function dcr_page(array $u): never {
    ensure_booking_schema(); ensure_tc_schema();
    $rcp = ($u['role'] ?? '') === 'reception'; $edit = can_edit($u); $err = ''; $old = [];
    $k = isset(DCR_KINDS[$_GET['k'] ?? '']) ? $_GET['k'] : 'transfer'; $self = '/reservations-externes?k=' . $k;
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!$edit) { http_response_code(403); $err = 'Votre rôle ne permet pas de créer une réservation.'; }
        elseif (!csrf_ok($_POST['csrf'] ?? null)) { $err = 'Session expirée : vérifiez et envoyez de nouveau.'; $old = $_POST; }
        else {
            $go = function (string $m, string $r = '') use ($self) { $_SESSION['dcr_ok'] = [$m, $r]; header('Location: ' . $self, true, 303); exit; };
            if (($_POST['do'] ?? '') === 'cancel') $go(dcr_cancel((string)($_POST['ref'] ?? ''), $u) ? 'Réservation annulée. Elle reste dans l\'historique.' : 'Réservation introuvable ou déjà annulée.');
            $once = (string)($_POST['once'] ?? ''); $seen = $_SESSION['dcr_once'] ?? [];
            if ($once !== '' && isset($seen[$once])) $go('Réservation déjà enregistrée.', $seen[$once]);   // double clic ou page rechargée
            try {
                $in = $_POST; $old = $_POST; $in['kind'] = $k;
                if ($k === 'acc') [$in['item'], $in['unit']] = array_pad(explode('|', (string)($in['acc'] ?? ''), 2), 2, '');
                $ref = dcr_create($in, $u); $_SESSION['dcr_once'] = array_slice($seen + [$once => $ref], -20, null, true);
                $who = dcr_clean((string)($in['who'] ?? ''), 60); $as = $who === '' || dcr_assign($ref, $who, $u);
                $go('Réservation créée.' . ($who === '' ? '' : ($as ? ' Le chauffeur est prévenu.' : ' Le chauffeur n\'a pas pu être attribué.')), $ref);
            } catch (BookingError $e) { $err = $e->getMessage(); }
        }
    }
    $ok = $_SESSION['dcr_ok'] ?? null; unset($_SESSION['dcr_ok']);
    $tabs = ''; foreach (DCR_KINDS as $c => $l) $tabs .= '<a href="/reservations-externes?k=' . $c . '"' . ($c === $k ? ' class="on" aria-current="page"' : '') . '>' . h($l) . '</a>';
    $rows = ''; $all = q("SELECT * FROM bookings WHERE gateway='manual' ORDER BY CASE WHEN ends_on>=? THEN 0 ELSE 1 END, CASE WHEN ends_on>=? THEN starts_on END, starts_on DESC, id DESC LIMIT 60", [today_ma(), today_ma()])->fetchAll();
    $evs = []; foreach ($all as $b) { $evs[] = $b['ref']; $evs[] = $b['ref'] . '-out'; } $as = tc_assignments($evs);
    foreach ($all as $b) {
        $d = json_decode((string)$b['details'], true) ?: []; $on = $b['status'] === 'paid'; $ref = h($b['ref']); $n = bk_pax((string)$b['kind'], $d); $dw = $as[$b['ref'] . '-out'] ?? $as[$b['ref']] ?? '';
        $tm = (string)($d['time'] ?? $d['slot_label'] ?? $d['arr'] ?? '');
        $meta = array_filter([$b['customer_name'], $n ? $n . ' pers.' : '', $dw, $rcp ? '' : money((int)$b['total_c'])]);
        $rows .= '<li class="dc-r' . ($on ? '' : ' off') . '"><div class="dc-w"><b>' . h(date('d/m', strtotime((string)$b['starts_on']))) . '</b><span>' . h($tm) . '</span></div><div class="dc-m"><b>' . h($b['item_label']) . '</b><span>' . h(implode(' · ', $meta)) . '</span><small>' . ($rcp ? $ref : '<a href="/reservations/' . $ref . '">' . $ref . '</a>') . '</small></div>'
            . ($on && $edit && $b['ends_on'] >= today_ma() ? '<form method="post" action="' . $self . '" class="dc-x" data-n="' . h($b['customer_name']) . '" data-l="' . h($b['item_label']) . '"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="cancel"><input type="hidden" name="ref" value="' . $ref . '"><button class="sv-btn ghost">Annuler</button></form>' : ($on ? '' : '<span class="dc-off">Annulée</span>')) . '</li>';
    }
    $inner = '<link rel="stylesheet" href="/assets/dcr.css?v=' . av('dcr.css') . '"><link rel="stylesheet" href="/assets/route.css?v=' . av('route.css') . '"><div class="dc"><h1>Réservations externes</h1><p class="dc-ban">Réservations prises hors du site. Elles portent un cadre jaune dans les calendriers et l\'application. Avec un e-mail, le client reçoit seulement le rappel de la veille.</p>'
        . ($ok ? '<p class="rs-note ok" role="status">' . h($ok[0]) . ($ok[1] !== '' ? ' <b>' . h($ok[1]) . '</b>' : '') . '</p>' : '') . ($err ? '<p class="rs-note bad" role="alert">' . h($err) . '</p>' : '')
        . ($edit ? '<nav class="dc-k" aria-label="Type de service">' . $tabs . '</nav>' . dcr_form($k, $old) : '<p class="hint">Lecture seule.</p>')
        . '<h2>Réservations externes enregistrées</h2>' . ($rows ? '<ul class="dc-l">' . $rows . '</ul>' : '<p class="hint">Aucune pour le moment.</p>')
        . '<dialog class="dc-d" aria-labelledby="dc-dt"><h2 id="dc-dt">Annuler cette réservation ?</h2><p><b></b><span></span></p><p class="hint">Elle disparaît des calendriers et de l\'application. L\'historique la conserve.</p><div><button type="button" class="sv-btn ghost" value="no">Garder</button><button type="button" class="sv-btn danger" value="yes">Annuler la réservation</button></div></dialog></div>'
        . '<script src="/assets/loc.js?v=' . av('loc.js') . '"></script><script>window.SV_MAPLIB="/assets/maplibre/";</script><script src="/assets/route.js?v=' . av('route.js') . '"></script><script defer src="/assets/dcr.js?v=' . av('dcr.js') . '"></script>';
    $GLOBALS['sv_csp_map'] = true;
    shell($u, '/reservations-externes', 'Réservations externes', $inner);
}

/** GET /api/lieux?q=… | ?id=… : recherche d'adresses Google pour l'administration. Passe par places.php du site : la clé reste sur le serveur. */
function dcr_places_api(): never {
    $s = preg_replace('/[^A-Za-z0-9-]/', '', (string)($_GET['s'] ?? '')); $l = in_array($_GET['l'] ?? '', ['fr', 'en', 'es'], true) ? $_GET['l'] : 'fr';
    $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_GET['id'] ?? '')); $qs = $id !== '' ? ['id' => $id] : ['q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 120)];
    session_write_close();
    /* Sans détour par le réseau : places.php est dans le même hébergement (le serveur n'arrive pas toujours à s'appeler lui-même par https). Il répond et s'arrête. */
    $pp = dirname(__DIR__, 2) . '/places.php';
    if (empty(cfg()['places_url']) && is_file($pp)) { $_GET = $qs + ['s' => $s, 'l' => $l]; $_SERVER['HTTP_REFERER'] = ''; require $pp; exit; }
    try { $r = http_call('GET', rtrim((string)(cfg()['places_url'] ?? cfg()['public_url'] ?? 'https://saborvoyage.com/'), '/') . '/places.php?' . http_build_query($qs + ['s' => $s, 'l' => $l]), null, null); } catch (Throwable $e) { json_out(['error' => 'off'], 503); }
    is_array($r['json']) && $r['code'] === 200 ? json_out($r['json']) : json_out(['error' => 'off'], 503);
}
