<?php
/* DCR · Département de Création de Réservations.
   Réservations prises en dehors du site (téléphone, WhatsApp, comptoir). Elles vont dans la même table `bookings`
   (details.ext = 1, passerelle « manual »), donc elles apparaissent dans les calendriers et dans l'application
   avec un cadre jaune, mais : aucun paiement en ligne, aucune facture ni message client automatique, et rien de ce
   que le client doit payer n'est compté comme encaissé (paid_c = 0 : tout le montant est « à régler sur place »).
   Droits : propriétaire et gestionnaire créent ; lecture seule voit la liste ; réception crée (comptoir). */

const DCR_KINDS = ['transfer' => 'Transfert', 'exc' => 'Excursion', 'acc' => 'Logement', 'chauf' => 'Chauffeur privé'];

function dcr_clean(string $s, int $max = 120): string { return trim(mb_substr(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s), 0, $max)); }

/** Crée une réservation externe. Lève BookingError si une donnée est invalide. Retourne la référence. */
function dcr_create(array $in, array $u): string {
    ensure_booking_schema();
    $k = (string)($in['kind'] ?? ''); if (!isset(DCR_KINDS[$k])) throw new BookingError('Type de réservation inconnu.');
    $name = dcr_clean((string)($in['name'] ?? ''), 80); if ($name === '') throw new BookingError('Indiquez le nom du client.');
    $phone = dcr_clean((string)($in['phone'] ?? ''), 30);
    $email = trim((string)($in['email'] ?? '')); if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new BookingError('Adresse e-mail invalide.');
    $total = (int)round(max(0, min(1000000, (float)str_replace(',', '.', (string)($in['price'] ?? '0')))) * 100);
    $note = dcr_clean((string)($in['note'] ?? ''), 400);
    $d = ['ext' => 1, 'ext_by' => (string)($u['username'] ?? ''), 'ext_src' => dcr_clean((string)($in['src'] ?? ''), 40)];
    $item = ''; $unit = ''; $label = '';
    if ($k === 'transfer') {
        $date = ok_date($in['date'] ?? ''); $time = ok_time($in['time'] ?? ''); $ends = $date;
        $pax = max(1, min(30, (int)($in['pax'] ?? 2)));
        $f = ['name' => dcr_clean((string)($in['from'] ?? ''), 120), 'type' => ($in['from_t'] ?? '') === 'air' ? 'air' : 'city'];
        $t = ['name' => dcr_clean((string)($in['to'] ?? ''), 120), 'type' => ($in['to_t'] ?? '') === 'air' ? 'air' : 'city'];
        if ($f['name'] === '' || $t['name'] === '') throw new BookingError('Indiquez le départ et l\'arrivée.');
        $d += ['date' => $date, 'time' => $time, 'trip' => 'one', 'passengers' => $pax, 'from' => $f, 'to' => $t, 'vehicle_label' => dcr_clean((string)($in['vehicle'] ?? ''), 40), 'flight' => dcr_clean((string)($in['flight'] ?? ''), 20), 'km' => 0, 'child_seats' => 0];
        if (!empty($in['rdate'])) { $d['trip'] = 'ret'; $d['rdate'] = ok_date($in['rdate']); $d['rtime'] = ok_time($in['rtime'] ?? ''); $ends = max($date, $d['rdate']); }
        $item = 'transfer'; $label = 'Transfert · ' . $f['name'] . ' → ' . $t['name'];
    } elseif ($k === 'chauf') {
        $date = ok_date($in['date'] ?? ''); $time = ok_time($in['time'] ?? ''); $ends = $date;
        $hours = max(1, min(14, (int)($in['hours'] ?? 4))); $pax = max(1, min(8, (int)($in['pax'] ?? 2)));
        $from = dcr_clean((string)($in['from'] ?? ''), 120); if ($from === '') throw new BookingError('Indiquez le lieu de prise en charge.');
        $d += ['date' => $date, 'time' => $time, 'hours' => $hours, 'dur' => $hours . ' h', 'km_incl' => 0, 'pax' => $pax, 'pick' => ['name' => $from]];
        $item = 'chauf'; $label = 'Chauffeur privé · ' . $hours . ' h · ' . $from;
    } elseif ($k === 'exc') {
        $x = null; foreach (doc_all()['exc'] as $e) if (($e['id'] ?? '') === ($in['item'] ?? '')) $x = $e;
        if (!$x) throw new BookingError('Choisissez une excursion.');
        $date = ok_date($in['date'] ?? ''); $ends = $date; $people = max(1, min(40, (int)($in['pax'] ?? 2)));
        $slot = (string)($in['time'] ?? ''); if ($slot !== '') ok_time($slot);
        $mode = in_array($in['mode'] ?? '', ['priv', 'grp'], true) ? $in['mode'] : '';
        $d += ['people' => $people, 'hotel' => dcr_clean((string)($in['hotel'] ?? ''), 120), 'slot_label' => $slot, 'mode' => $mode, 'date' => $date];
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
      [$ref, $k, 'paid', 'full', 'MAD', $total, 0, 'MAD', 0, $name, $email, $phone, 'fr', $item, $unit, $label, $date, $ends, json_encode($d, JSON_UNESCAPED_UNICODE), 'manual', $note, client_ip(), $now, $now, 0, 0]);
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
    audit('reservation_externe_annulee', $u, 'booking', $ref, 'Réservation externe annulée.');
    if (function_exists('app_rev_bump')) app_rev_bump();
    return true;
}

function dcr_form(string $k): string {
    $sel = function (string $n, array $o) { $s = '<select name="' . $n . '">'; foreach ($o as $v => $l) $s .= '<option value="' . h((string)$v) . '">' . h($l) . '</option>'; return $s . '</select>'; };
    $f = function (string $l, string $n, string $t = 'text', string $x = '') { $v = ''; if (preg_match('/\bvalue="([^"]*)"/', $x, $m)) { $v = $m[1]; $x = str_replace($m[0], '', $x); } return field($l, $n, $t, $x, $v); };
    $b = '<input type="hidden" name="kind" value="' . h($k) . '">';
    if ($k === 'transfer') {
        $b .= $f('Date', 'date', 'date', 'required') . $f('Heure', 'time', 'time', 'required') . $f('Personnes', 'pax', 'number', 'min="1" max="30" value="2"')
            . $f('Départ', 'from', 'text', 'required') . '<label class="sv-f"><span>Le départ est</span>' . $sel('from_t', ['city' => 'Une adresse en ville', 'air' => 'Un aéroport']) . '</label>'
            . $f('Arrivée', 'to', 'text', 'required') . '<label class="sv-f"><span>L\'arrivée est</span>' . $sel('to_t', ['city' => 'Une adresse en ville', 'air' => 'Un aéroport']) . '</label>'
            . $f('Numéro de vol (facultatif)', 'flight') . $f('Retour : date (facultatif)', 'rdate', 'date') . $f('Retour : heure', 'rtime', 'time');
    } elseif ($k === 'chauf') {
        $b .= $f('Date', 'date', 'date', 'required') . $f('Heure', 'time', 'time', 'required') . $f('Durée (heures)', 'hours', 'number', 'min="1" max="14" value="4"') . $f('Personnes', 'pax', 'number', 'min="1" max="8" value="2"') . $f('Prise en charge', 'from', 'text', 'required');
    } elseif ($k === 'exc') {
        $o = ['' => '—']; foreach (doc_all()['exc'] as $e) $o[(string)$e['id']] = (string)($e['n'] ?? $e['id']);
        $b .= '<label class="sv-f"><span>Excursion</span>' . $sel('item', $o) . '</label>' . $f('Date', 'date', 'date', 'required') . $f('Heure de départ (facultatif)', 'time', 'time') . $f('Personnes', 'pax', 'number', 'min="1" max="40" value="2"')
            . '<label class="sv-f"><span>Formule</span>' . $sel('mode', ['' => '—', 'grp' => 'En groupe', 'priv' => 'Privée']) . '</label>' . $f('Hôtel ou lieu de prise en charge', 'hotel');
    } else {
        $o = []; foreach (doc_all()['acc'] as $r) foreach ($r['units'] ?? [] as $x) $o[$r['id'] . '|' . ($x['id'] ?? '')] = (string)$r['name'] . ' · ' . (string)($x['n'] ?? '');
        $b .= '<label class="sv-f"><span>Logement</span>' . $sel('acc', $o) . '</label>' . $f('Arrivée', 'date', 'date', 'required') . $f('Départ', 'end', 'date', 'required') . $f('Heure d\'arrivée', 'time', 'time', 'value="15:00"') . $f('Personnes', 'pax', 'number', 'min="1" max="20" value="2"');
    }
    return '<form method="post" class="sv-card" style="max-width:560px"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="create">' . $b
        . $f('Client', 'name', 'text', 'required') . $f('Téléphone', 'phone', 'tel') . $f('E-mail (facultatif : rappel de la veille)', 'email', 'email') . $f('Prix total (MAD, à régler sur place)', 'price', 'text', 'inputmode="decimal" value="0"')
        . $f('Origine (WhatsApp, téléphone, comptoir…)', 'src') . $f('Note', 'note') . '<button class="sv-btn">Créer la réservation</button></form>';
}

function dcr_page(array $u): never {
    ensure_booking_schema();
    $rcp = ($u['role'] ?? '') === 'reception'; $edit = can_edit($u); $msg = ''; $err = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!$edit) { http_response_code(403); $err = 'Votre rôle ne permet pas de créer une réservation.'; }
        elseif (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée : rechargez la page.';
        else {
            try {
                if (($_POST['do'] ?? '') === 'cancel') $msg = dcr_cancel((string)($_POST['ref'] ?? ''), $u) ? 'Réservation annulée.' : 'Introuvable.';
                else {
                    $in = $_POST;
                    if (($in['kind'] ?? '') === 'acc') { [$in['item'], $in['unit']] = array_pad(explode('|', (string)($in['acc'] ?? ''), 2), 2, ''); }
                    $msg = 'Réservation créée : ' . dcr_create($in, $u) . '. Elle apparaît dans les calendriers et dans l\'application.';
                }
            } catch (BookingError $e) { $err = $e->getMessage(); }
        }
    }
    $k = isset(DCR_KINDS[$_GET['k'] ?? '']) ? $_GET['k'] : 'transfer';
    $tabs = ''; foreach (DCR_KINDS as $c => $l) $tabs .= '<a class="sv-btn' . ($c === $k ? '' : ' ghost') . '" href="/reservations-externes?k=' . $c . '">' . h($l) . '</a> ';
    $rows = '';
    foreach (q("SELECT * FROM bookings WHERE gateway='manual' ORDER BY id DESC LIMIT 100")->fetchAll() as $b) {
        $cx = $b['status'] === 'paid' && $edit ? '<form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="cancel"><input type="hidden" name="ref" value="' . h($b['ref']) . '"><button class="sv-btn ghost">Annuler</button></form>' : h(B_STATUS[$b['status']] ?? $b['status']);
        $rows .= '<tr><td>' . ($rcp ? h($b['ref']) : '<a href="/reservations/' . h($b['ref']) . '">' . h($b['ref']) . '</a>') . '</td><td>' . h(DCR_KINDS[$b['kind']] ?? $b['kind']) . '</td><td>' . h($b['customer_name']) . '</td><td>' . h($b['item_label']) . '</td><td>' . h($b['starts_on']) . '</td>'
            . ($rcp ? '' : '<td>' . h(money((int)$b['total_c'])) . '</td>') . '<td>' . $cx . '</td></tr>';
    }
    $inner = '<h1>Réservations externes</h1><p class="hint">Réservations prises hors du site. Cadre jaune dans les calendriers et dans l\'application ; aucun paiement ni message automatique au client.</p>'
        . ($msg ? '<p class="sv-ok">' . h($msg) . '</p>' : '') . ($err ? '<p class="sv-err">' . h($err) . '</p>' : '')
        . ($edit ? '<p>' . $tabs . '</p>' . dcr_form($k) : '<p class="hint">Lecture seule.</p>')
        . '<h2>Dernières réservations externes</h2><table class="sv-t"><tr><th>Réf.</th><th>Type</th><th>Client</th><th>Service</th><th>Date</th>' . ($rcp ? '' : '<th>Prix</th>') . '<th></th></tr>' . ($rows ?: '<tr><td colspan="7">Aucune pour le moment.</td></tr>') . '</table>';
    shell($u, '/reservations-externes', 'Réservations externes', $inner);
}
