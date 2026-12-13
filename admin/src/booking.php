<?php
declare(strict_types=1);
/* Reservas: esquema, precio calculado en el servidor, creacion, confirmacion de pago (idempotente),
   correos y bloqueo de calendario. El navegador nunca decide si una reserva esta pagada:
   solo la verificacion servidor-a-servidor con la pasarela (src/pay.php) cambia el estado. */

const B_STATUS = ['pending' => 'En attente de paiement', 'paid' => 'Payée', 'failed' => 'Paiement refusé', 'expired' => 'Expirée', 'cancelled' => 'Annulée', 'refunded' => 'Remboursée'];
const B_KIND = ['transfer' => 'Transfert', 'acc' => 'Logement', 'exc' => 'Excursion'];

function pay_cfg(): array {
    $c = cfg()['payments'] ?? [];
    return $c + ['gateway' => 'none', 'currency' => 'EUR', 'eur_mad' => 10.8, 'hold_minutes' => 30, 'expire_minutes' => 120, 'deposit_pct' => 30];
}
function app_secret(): string {
    $c = cfg();
    return (string)($c['secret'] ?? hash('sha256', ($c['dsn'] ?? '') . ($c['pass'] ?? '') . ($c['user'] ?? '')));
}
function book_k(string $ref): string { return substr(hash_hmac('sha256', 'bk|' . $ref, app_secret()), 0, 20); }
function admin_base(): string {
    $b = cfg()['admin_url'] ?? '';
    if ($b) return rtrim($b, '/');
    return (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'admin.saborvoyage.com');
}
function public_base(): string { return rtrim(cfg()['public_url'] ?? 'https://saborvoyage.com/', '/'); }
function money(int $c, string $cur = 'EUR'): string { return number_format($c / 100, 2, ',', ' ') . ' ' . ($cur === 'EUR' ? '€' : $cur); }
function today_ma(): string { return (new DateTime('now', new DateTimeZone('Africa/Casablanca')))->format('Y-m-d'); }
function now_utc(): string { return gmdate('Y-m-d H:i:s'); }

/* ---------- Esquema ---------- */
function create_booking_schema(): void {
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $txt = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $p = db();
    $p->exec("CREATE TABLE IF NOT EXISTS bookings (id $ai, ref VARCHAR(20) NOT NULL UNIQUE, kind VARCHAR(12) NOT NULL, status VARCHAR(12) NOT NULL, pay_mode VARCHAR(4) NOT NULL,
      currency VARCHAR(3) NOT NULL DEFAULT 'EUR', total_c INT NOT NULL, due_c INT NOT NULL, paid_c INT NOT NULL DEFAULT 0, refunded_c INT NOT NULL DEFAULT 0,
      charge_currency VARCHAR(3) NOT NULL DEFAULT 'EUR', charge_c INT NOT NULL DEFAULT 0,
      customer_name VARCHAR(120) NOT NULL, email VARCHAR(160) NOT NULL, phone VARCHAR(40) NOT NULL, lang VARCHAR(2) NOT NULL DEFAULT 'fr',
      item_id VARCHAR(64) NOT NULL DEFAULT '', unit_id VARCHAR(64) NOT NULL DEFAULT '', item_label VARCHAR(200) NOT NULL DEFAULT '', starts_on VARCHAR(10) NOT NULL DEFAULT '', ends_on VARCHAR(10) NOT NULL DEFAULT '',
      details $txt, gateway VARCHAR(16) NOT NULL DEFAULT '', gw_token VARCHAR(80) NOT NULL DEFAULT '', gw_ctoken VARCHAR(80) NOT NULL DEFAULT '', gw_tx VARCHAR(80) NOT NULL DEFAULT '',
      balance_paid_at VARCHAR(19) NULL, note $txt, ip VARCHAR(45) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL, updated_at VARCHAR(19) NOT NULL, paid_at VARCHAR(19) NULL)$eng");
    foreach (['CREATE INDEX idx_bookings_status ON bookings (status, created_at)', 'CREATE INDEX idx_bookings_tok ON bookings (gw_token)'] as $ix) { try { $p->exec($ix); } catch (Throwable $e) {} }
    $p->exec("CREATE TABLE IF NOT EXISTS payments (id $ai, booking_id INT NOT NULL, gateway VARCHAR(16) NOT NULL, status VARCHAR(16) NOT NULL, amount_c INT NOT NULL DEFAULT 0, currency VARCHAR(3) NOT NULL DEFAULT 'EUR', tx VARCHAR(80) NOT NULL DEFAULT '', raw $txt, created_at VARCHAR(19) NOT NULL)$eng");
    try { $p->exec('CREATE INDEX idx_payments_b ON payments (booking_id)'); } catch (Throwable $e) {}
}
function ensure_booking_schema(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try { db()->query('SELECT 1 FROM bookings LIMIT 1'); return; } catch (Throwable $e) {}
    try { create_booking_schema(); } catch (Throwable $e) { /* indice ya existente en carrera: ignorar */ }
}

/* ---------- Utilidades ---------- */
class BookingError extends Exception { public int $http; public array $extra;
    function __construct(string $m, int $http = 400, array $extra = []) { parent::__construct($m); $this->http = $http; $this->extra = $extra; } }

function s_clean($v, int $max): string { return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$v)), 0, $max); }
function ok_date($v): string {
    $v = (string)$v;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4))) throw new BookingError('Date invalide.');
    return $v;
}
function ok_time($v): string { $v = (string)$v; if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) throw new BookingError('Heure invalide.'); return $v; }
function nights_between(string $a, string $b): int { return (int)round((strtotime($b . ' 12:00 UTC') - strtotime($a . ' 12:00 UTC')) / 86400); }
function new_ref(string $kind): string {
    $al = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    for ($t = 0; $t < 20; $t++) {
        $r = 'SV-' . ['transfer' => 'T', 'acc' => 'L', 'exc' => 'E'][$kind];
        for ($i = 0; $i < 6; $i++) $r .= $al[random_int(0, strlen($al) - 1)];
        if (!q('SELECT 1 FROM bookings WHERE ref=?', [$r])->fetch()) return $r;
    }
    throw new BookingError('Réessayez.', 500);
}
function haversine_km(array $a, array $b): int {
    $r = fn($x) => $x * M_PI / 180; $dl = $r($b[0] - $a[0]); $dn = $r($b[1] - $a[1]);
    $h = sin($dl / 2) ** 2 + cos($r($a[0])) * cos($r($b[0])) * sin($dn / 2) ** 2;
    return max(3, (int)round(2 * 6371 * asin(sqrt($h)) * 1.3));
}
function ok_place($p): array {
    if (!is_array($p)) throw new BookingError('Lieu invalide.');
    $la = round((float)($p['lat'] ?? 0), 4); $ln = round((float)($p['lng'] ?? 0), 4);
    if (!($la > 20 && $la < 37 && $ln > -18 && $ln < 0)) throw new BookingError('Lieu hors du Maroc.');
    $name = s_clean($p['name'] ?? '', 80);
    if ($name === '') throw new BookingError('Lieu invalide.');
    return ['name' => $name, 'city' => s_clean($p['city'] ?? '', 60), 'type' => s_clean($p['type'] ?? '', 12), 'lat' => $la, 'lng' => $ln];
}

/* ---------- Precio y validacion (todo se recalcula aqui; lo del navegador solo se compara) ---------- */
function price_booking(array $in): array {
    $kind = (string)($in['kind'] ?? '');
    $today = today_ma();
    if ($kind === 'acc') {
        $r = null; foreach (doc_all()['acc'] as $x) if ($x['id'] === ($in['item'] ?? '')) $r = $x;
        if (!$r) throw new BookingError('Logement introuvable.', 404);
        $u = null; foreach ($r['units'] ?? [] as $x) if (($x['id'] ?? '') === ($in['unit'] ?? '')) $u = $x;
        if (!$u || (float)($u['p'] ?? 0) <= 0) throw new BookingError('Appartement introuvable.', 404);
        $a = ok_date($in['a'] ?? ''); $b = ok_date($in['b'] ?? '');
        $n = nights_between($a, $b);
        if ($a < $today) throw new BookingError('La date d\'arrivée est passée.');
        if ($n < 1 || $n > 60) throw new BookingError('Durée de séjour invalide (1 à 60 nuits).');
        if ($c = acc_clash($r['id'], $u['id'], $a, $b, '')) throw new BookingError('Ce logement est déjà réservé du ' . $c['a'] . ' au ' . $c['b'] . '.', 409, ['code' => 'dates']);
        return ['kind' => 'acc', 'item_id' => $r['id'], 'unit_id' => $u['id'], 'label' => $r['name'] . ' · ' . $u['n'], 'starts' => $a, 'ends' => $b,
                'total_c' => (int)round((float)$u['p'] * 100) * $n, 'details' => ['nights' => $n, 'unit_price' => (float)$u['p'], 'guests' => max(1, min(20, (int)($in['n'] ?? 2)))]];
    }
    if ($kind === 'exc') {
        $x = null; foreach (doc_all()['exc'] as $e) if ($e['id'] === ($in['item'] ?? '')) $x = $e;
        if (!$x || (float)($x['p'] ?? 0) <= 0) throw new BookingError('Excursion introuvable.', 404);
        $d = ok_date($in['d'] ?? ''); $n = (int)($in['n'] ?? 0);
        if ($d < $today) throw new BookingError('La date est passée.');
        if ($n < 1 || $n > 20) throw new BookingError('Nombre de personnes invalide.');
        return ['kind' => 'exc', 'item_id' => $x['id'], 'unit_id' => '', 'label' => $x['n'], 'starts' => $d, 'ends' => $d,
                'total_c' => (int)round((float)$x['p'] * 100) * $n, 'details' => ['people' => $n, 'unit_price' => (float)$x['p'], 'hotel' => s_clean($in['hotel'] ?? '', 160)]];
    }
    if ($kind === 'transfer') {
        $tk = ($in['tkind'] ?? '') === 'city' ? 'city' : 'air';
        $from = ok_place($in['from'] ?? null); $to = ok_place($in['to'] ?? null);
        $d = ok_date($in['d'] ?? ''); $t = ok_time($in['t'] ?? '');
        $ret = ($in['trip'] ?? '') === 'ret';
        $rd = $ret ? ok_date($in['rd'] ?? '') : ''; $rt = $ret ? ok_time($in['rt'] ?? '') : '';
        if ($d < $today) throw new BookingError('La date est passée.');
        if ($ret && $rd . $rt <= $d . $t) throw new BookingError('Le retour doit être après l\'aller.');
        $n = (int)($in['n'] ?? 0);
        if ($n < 1 || $n > 8) throw new BookingError('Pour plus de 8 personnes, contactez-nous.', 400, ['code' => 'group']);
        $v = null; foreach (doc_all()['fleet'] as $f) if ($f['id'] === ($in['vehicle'] ?? '')) $v = $f;
        if (!$v || (int)($v['seats'] ?? 0) < $n) throw new BookingError('Véhicule indisponible pour ce nombre de passagers.');
        $km = haversine_km([$from['lat'], $from['lng']], [$to['lat'], $to['lng']]);
        $conf = doc_get('tarif', 'conf') ?? [];
        if (!empty($conf['road'])) {
            try {
                $hit = q('SELECT km FROM dist_cache WHERE k=?', [implode(',', [$from['lat'], $from['lng'], $to['lat'], $to['lng']])])->fetch();
                if ($hit) $km = (int)$hit['km'];
            } catch (Throwable $e) {}
        }
        $bands = doc_get('tarif', $tk)['bands'] ?? [];
        usort($bands, fn($a, $b) => $a['km'] <=> $b['km']);
        $band = null; foreach ($bands as $b0) if ($km <= $b0['km']) { $band = $b0; break; }
        if (!$band) throw new BookingError('Trajet trop long pour un prix fixe : contactez-nous.', 400, ['code' => 'far']);
        $p = (float)($band['p'][$v['id']] ?? 0);
        if ($p <= 0) throw new BookingError('Ce véhicule n\'est pas proposé sur ce trajet.');
        $one = (int)round($p * 100);
        return ['kind' => 'transfer', 'item_id' => $v['id'], 'unit_id' => '', 'label' => $from['name'] . ' → ' . $to['name'] . ($ret ? ' (aller-retour)' : ''), 'starts' => $d, 'ends' => $ret ? $rd : $d,
                'total_c' => $one * ($ret ? 2 : 1),
                'details' => ['tkind' => $tk, 'from' => $from, 'to' => $to, 'date' => $d, 'time' => $t, 'trip' => $ret ? 'ret' : 'one', 'rdate' => $rd, 'rtime' => $rt, 'passengers' => $n,
                              'vehicle' => $v['id'], 'vehicle_label' => $v['n'], 'flight' => s_clean($in['flight'] ?? '', 20), 'child_seats' => max(0, min(4, (int)($in['seat'] ?? 0))), 'km' => $km, 'one_way_c' => $one]];
    }
    throw new BookingError('Type de réservation inconnu.');
}

/** Fechas ocupadas: calendario (Airbnb, Booking, manual, web) + reservas web pagadas o en curso de pago. */
function acc_clash(string $acc, string $unit, string $a, string $b, string $exceptRef): ?array {
    $cal = doc_get('cal', $acc . '--' . $unit)['blocks'] ?? [];
    foreach ($cal as $k) if (($k['t'] ?? '') !== $exceptRef && $k['a'] < $b && $a < $k['b']) return $k;
    $hold = gmdate('Y-m-d H:i:s', time() - 60 * (int)pay_cfg()['hold_minutes']);
    $r = q("SELECT ref, starts_on a, ends_on b FROM bookings WHERE kind='acc' AND item_id=? AND unit_id=? AND ref<>? AND starts_on<? AND ?<ends_on AND (status='paid' OR (status='pending' AND created_at>?)) LIMIT 1",
           [$acc, $unit, $exceptRef, $b, $a, $hold])->fetch();
    return $r ?: null;
}

/* ---------- Creacion ---------- */
function booking_create(array $in): array {
    ensure_booking_schema();
    $pc = pay_cfg();
    if ($pc['gateway'] === 'none') throw new BookingError('Le paiement en ligne n\'est pas encore ouvert.', 503, ['code' => 'closed']);
    $ip = client_ip();
    if ((int)q('SELECT COUNT(*) c FROM bookings WHERE ip=? AND created_at>?', [$ip, gmdate('Y-m-d H:i:s', time() - 3600)])->fetch()['c'] >= 15)
        throw new BookingError('Trop de demandes, réessayez plus tard.', 429);
    $c = is_array($in['customer'] ?? null) ? $in['customer'] : [];
    $name = s_clean($c['name'] ?? '', 120); $mail = s_clean($c['email'] ?? '', 160); $tel = s_clean($c['phone'] ?? '', 40);
    if (mb_strlen($name) < 2) throw new BookingError('Indiquez votre nom.');
    if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) throw new BookingError('Vérifiez l\'adresse e-mail.');
    if (strlen(preg_replace('/\D/', '', $tel)) < 6) throw new BookingError('Indiquez un numéro de téléphone.');
    if (empty($in['accepted'])) throw new BookingError('Il faut accepter les conditions générales de vente.');
    $mode = ($in['pay'] ?? '') === 'dep' ? 'dep' : 'full';
    $p = price_booking($in);
    if (isset($in['expect']) && (int)round((float)$in['expect'] * 100) !== $p['total_c'])
        throw new BookingError('Le prix a changé.', 409, ['code' => 'price', 'total' => $p['total_c'] / 100]);
    $due = $mode === 'dep' ? (int)round($p['total_c'] * (int)$pc['deposit_pct'] / 100) : $p['total_c'];
    $cur = strtoupper((string)$pc['currency']);
    $charge = $cur === 'MAD' ? (int)round($due * (float)$pc['eur_mad']) : $due;
    $lang = in_array($in['lang'] ?? '', ['fr', 'en', 'es'], true) ? $in['lang'] : 'fr';
    $ref = new_ref($p['kind']);
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, $p['kind'], 'pending', $mode, 'EUR', $p['total_c'], $due, $cur, $charge, $name, $mail, $tel, $lang, $p['item_id'], $p['unit_id'], mb_substr($p['label'], 0, 200), $p['starts'], $p['ends'],
       json_encode($p['details'], JSON_UNESCAPED_UNICODE), $pc['gateway'], '', $ip, now_utc(), now_utc()]);
    $b = booking_get($ref);
    audit('reservation_creee', null, 'booking', $ref, B_KIND[$p['kind']] . ' · ' . money($p['total_c']) . ' · à payer en ligne ' . money($due) . ($mode === 'dep' ? ' (acompte)' : '') . ' · ' . $name);
    try {
        $g = gw_create($b);
    } catch (Throwable $e) {
        q("UPDATE bookings SET status='failed', note=?, updated_at=? WHERE id=?", ['Erreur passerelle : ' . mb_substr($e->getMessage(), 0, 300), now_utc(), $b['id']]);
        audit('passerelle_erreur', null, 'booking', $ref, mb_substr($e->getMessage(), 0, 500));
        throw new BookingError('Le service de paiement ne répond pas. Réessayez dans un instant.', 502, ['code' => 'gateway']);
    }
    q('UPDATE bookings SET gw_token=?, gw_ctoken=?, updated_at=? WHERE id=?', [$g['token'] ?? '', $g['ctoken'] ?? '', now_utc(), $b['id']]);
    return ['ref' => $ref, 'k' => book_k($ref), 'pay_url' => $g['url'], 'test' => $pc['gateway'] === 'sandbox'];
}

function booking_get(string $ref): ?array {
    $b = q('SELECT * FROM bookings WHERE ref=?', [$ref])->fetch();
    if (!$b) return null;
    $b['d'] = json_decode((string)$b['details'], true) ?: [];
    return $b;
}
function booking_view_status(array $b): string {
    if ($b['status'] === 'pending' && strtotime($b['created_at'] . ' UTC') < time() - 60 * (int)pay_cfg()['expire_minutes']) return 'expired';
    return $b['status'];
}

/** Nuevo intento de pago sobre una reserva pendiente o rechazada (mismo importe). */
function booking_retry(array $b): array {
    if (!in_array(booking_view_status($b), ['pending', 'failed', 'expired'], true)) throw new BookingError('Cette réservation n\'attend plus de paiement.', 409);
    if ($b['kind'] === 'acc' && ($c = acc_clash($b['item_id'], $b['unit_id'], $b['starts_on'], $b['ends_on'], $b['ref']))) throw new BookingError('Ces dates ne sont plus disponibles.', 409, ['code' => 'dates']);
    $g = gw_create($b);
    q("UPDATE bookings SET status='pending', gw_token=?, gw_ctoken=?, updated_at=? WHERE id=? AND status<>'paid'", [$g['token'] ?? '', $g['ctoken'] ?? '', now_utc(), $b['id']]);
    audit('paiement_nouvel_essai', null, 'booking', $b['ref'], '');
    return ['ref' => $b['ref'], 'k' => book_k($b['ref']), 'pay_url' => $g['url'], 'test' => pay_cfg()['gateway'] === 'sandbox'];
}

/* ---------- Confirmacion (idempotente) ----------
   $r viene de gw_status(): ya verificado contra la pasarela, nunca del navegador. */
function booking_apply_result(array $b, array $r): string {
    $ref = $b['ref'];
    if (empty($r['final'])) return $b['status'];
    q('INSERT INTO payments (booking_id,gateway,status,amount_c,currency,tx,raw,created_at) VALUES (?,?,?,?,?,?,?,?)',
      [$b['id'], $b['gateway'], !empty($r['ok']) ? 'success' : (!empty($r['final']) ? 'failed' : 'pending'), (int)($r['amount_c'] ?? 0), (string)($r['currency'] ?? ''), mb_substr((string)($r['tx'] ?? ''), 0, 80), mb_substr(json_encode($r['raw'] ?? null, JSON_UNESCAPED_UNICODE), 0, 8000), now_utc()]);
    if (empty($r['ok'])) {
        $n = q("UPDATE bookings SET status='failed', updated_at=? WHERE id=? AND status='pending'", [now_utc(), $b['id']])->rowCount();
        if ($n) audit('paiement_refuse', null, 'booking', $ref, 'Code ' . ($r['code'] ?? '?'));
        return 'failed';
    }
    // importe y moneda tienen que coincidir exactamente con lo que se pidio
    if ((int)$r['amount_c'] !== (int)$b['charge_c'] || strtoupper((string)$r['currency']) !== strtoupper($b['charge_currency'])) {
        q('UPDATE bookings SET note=?, updated_at=? WHERE id=?', ['ANOMALIE : montant reçu ' . ($r['amount_c'] ?? '?') . ' ' . ($r['currency'] ?? '') . ' au lieu de ' . $b['charge_c'] . ' ' . $b['charge_currency'] . '. Vérifier dans Payzone.', now_utc(), $b['id']]);
        audit('paiement_anomalie', null, 'booking', $ref, 'Montant ou devise différents de ceux demandés. Réservation NON confirmée.');
        notify_manager($b, 'ANOMALIE de paiement', 'Un paiement a été signalé pour ' . $ref . ' mais le montant ne correspond pas. Réservation non confirmée : vérifiez dans l\'espace Payzone.');
        return $b['status'];
    }
    $n = q("UPDATE bookings SET status='paid', paid_c=due_c, paid_at=?, gw_tx=?, updated_at=? WHERE id=? AND status IN ('pending','failed')", [now_utc(), mb_substr((string)($r['tx'] ?? ''), 0, 80), now_utc(), $b['id']])->rowCount();
    if (!$n) {
        $cur = q('SELECT status FROM bookings WHERE id=?', [$b['id']])->fetch()['status'];
        if ($cur === 'cancelled' || $cur === 'refunded') audit('paiement_sur_annulee', null, 'booking', $ref, 'Paiement reçu sur une réservation ' . $cur . '. À rembourser.');
        return $cur; // ya pagada: notificacion duplicada, no se repite nada
    }
    $b = booking_get($ref);
    audit('paiement_ok', null, 'booking', $ref, money((int)$b['paid_c']) . ' encaissés (' . $b['gateway'] . ', transaction ' . ($b['gw_tx'] ?: '—') . ')');
    $conflict = false;
    if ($b['kind'] === 'acc') $conflict = block_calendar($b);
    if ($conflict) {
        q('UPDATE bookings SET note=?, updated_at=? WHERE id=?', ['CONFLIT DE DATES : ces dates sont aussi bloquées par une autre réservation. Contacter le client (relogement ou remboursement).', now_utc(), $b['id']]);
        audit('conflit_dates', null, 'booking', $ref, 'Paiement reçu mais dates déjà occupées.');
    }
    try { send_voucher($b); } catch (Throwable $e) { audit('email_erreur', null, 'booking', $ref, mb_substr($e->getMessage(), 0, 300)); }
    try { notify_manager($b, $conflict ? 'Réservation payée (CONFLIT DE DATES)' : 'Nouvelle réservation payée', ($conflict ? "ATTENTION : dates déjà occupées, contactez le client.\n" : '') . 'Détails dans l\'administration.'); } catch (Throwable $e) {}
    return 'paid';
}

/** Anade las fechas al calendario del apartamento (iCal exportado a Airbnb/Booking). Devuelve true si habia conflicto. */
function block_calendar(array $b): bool {
    $key = $b['item_id'] . '--' . $b['unit_id'];
    $doc = doc_get('cal', $key) ?? [];
    $blocks = $doc['blocks'] ?? [];
    foreach ($blocks as $k) if (($k['t'] ?? '') === $b['ref']) return false;
    $conflict = false;
    foreach ($blocks as $k) if ($k['a'] < $b['ends_on'] && $b['starts_on'] < $k['b']) $conflict = true;
    $blocks[] = ['a' => $b['starts_on'], 'b' => $b['ends_on'], 'src' => 'site', 't' => $b['ref']];
    $doc['blocks'] = $blocks; $doc['urls'] = $doc['urls'] ?? ['airbnb' => '', 'booking' => '', 'autre' => ''];
    doc_put('cal', $key, $doc, 'reservation');
    return $conflict;
}
function unblock_calendar(array $b): void {
    if ($b['kind'] !== 'acc') return;
    $key = $b['item_id'] . '--' . $b['unit_id'];
    $doc = doc_get('cal', $key);
    if (!$doc) return;
    $doc['blocks'] = array_values(array_filter($doc['blocks'] ?? [], fn($k) => ($k['t'] ?? '') !== $b['ref'] || ($k['src'] ?? '') !== 'site'));
    doc_put('cal', $key, $doc, 'reservation');
}

/** Llamado por la notificacion del servidor o por la vuelta del navegador: SIEMPRE pregunta a la pasarela. */
function booking_reconcile(array $b): string {
    if (!in_array($b['status'], ['pending', 'failed'], true)) return $b['status'];
    $r = gw_status($b);
    if ($r === null) return $b['status'];
    return booking_apply_result($b, $r);
}

/* ---------- Correos ---------- */
function mail_send(string $to, string $subject, string $text, string $html, string $replyTo = ''): bool {
    $c = cfg(); $from = $c['mail_from'] ?? 'noreply@saborvoyage.com';
    $bd = 'sv' . bin2hex(random_bytes(8));
    $h = "From: Sabor Voyages <$from>\r\n" . ($replyTo ? "Reply-To: $replyTo\r\n" : '') . "MIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"$bd\"";
    $body = "--$bd\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
          . "--$bd\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$bd--";
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $h);
}
function manager_mail(): string { return (string)(cfg()['notify_email'] ?? (doc_get('site', 'main')['mail'] ?? '')); }
function notify_manager(array $b, string $title, string $msg): void {
    $to = manager_mail(); if (!$to) return;
    $t = ($b['gateway'] === 'sandbox' ? '[TEST] ' : '') . $title . ' · ' . $b['ref'];
    $text = "$msg\n\nRéférence : {$b['ref']}\n" . B_KIND[$b['kind']] . ' : ' . $b['item_label'] . "\nClient : {$b['customer_name']} · {$b['phone']} · {$b['email']}\nTotal " . money((int)$b['total_c']) . ' · payé en ligne ' . money((int)$b['paid_c']) . "\n\n" . admin_base() . '/reservations/' . $b['ref'];
    mail_send($to, $t, $text, '<pre style="font:14px/1.5 sans-serif;white-space:pre-wrap">' . h($text) . '</pre>');
}
function voucher_lines(array $b): array {
    $d = $b['d'];
    $L = [['Référence', $b['ref']], ['Service', B_KIND[$b['kind']] . ' · ' . $b['item_label']]];
    if ($b['kind'] === 'transfer') {
        $L[] = ['Prise en charge', $d['from']['name'] . ', ' . $d['date'] . ' à ' . $d['time']];
        $L[] = ['Destination', $d['to']['name']];
        if ($d['trip'] === 'ret') $L[] = ['Retour', $d['rdate'] . ' à ' . $d['rtime']];
        $L[] = ['Véhicule', $d['vehicle_label'] . ' · ' . $d['passengers'] . ' passager(s)' . ($d['child_seats'] ? ' · ' . $d['child_seats'] . ' siège(s) enfant' : '')];
        if ($d['flight']) $L[] = ['Vol', $d['flight']];
    } elseif ($b['kind'] === 'acc') {
        $L[] = ['Séjour', 'du ' . $b['starts_on'] . ' au ' . $b['ends_on'] . ' (' . $d['nights'] . ' nuit(s))'];
    } else {
        $L[] = ['Date', $b['starts_on'] . ' · ' . $d['people'] . ' personne(s)'];
        if (!empty($d['hotel'])) $L[] = ['Prise en charge', $d['hotel']];
    }
    $L[] = ['Total', money((int)$b['total_c'])];
    $L[] = ['Payé en ligne', money((int)$b['paid_c'])];
    $bal = (int)$b['total_c'] - (int)$b['paid_c'];
    if ($bal > 0) $L[] = ['Reste à régler sur place', money($bal)];
    return $L;
}
function send_voucher(array $b): void {
    $test = $b['gateway'] === 'sandbox';
    $site = doc_get('site', 'main') ?? [];
    $L = voucher_lines($b);
    $text = ($test ? "[TEST - aucun paiement réel]\n\n" : '') . "Bonjour {$b['customer_name']},\n\nVotre réservation est confirmée. Voici votre bon.\n\n";
    foreach ($L as $l) $text .= $l[0] . ' : ' . $l[1] . "\n";
    $text .= "\nUne question ? WhatsApp " . ($site['tel1'] ?? '') . "\nAnnulation et remboursement : " . public_base() . "/#annulation\n\nSabor Voyages · Keep travel simple\n";
    $rows = ''; foreach ($L as $l) $rows .= '<tr><td style="padding:6px 12px 6px 0;color:#666">' . h($l[0]) . '</td><td style="padding:6px 0"><b>' . h($l[1]) . '</b></td></tr>';
    $html = '<div style="font:15px/1.5 Arial,sans-serif;max-width:560px;margin:auto;color:#222">' . ($test ? '<p style="background:#fff3cd;padding:10px;border-radius:8px">MODE TEST : aucun paiement réel.</p>' : '')
      . '<h2 style="color:#10201A">Réservation confirmée</h2><p>Bonjour ' . h($b['customer_name']) . ', voici votre bon de réservation.</p><table>' . $rows . '</table>'
      . '<p>Une question ? WhatsApp ' . h($site['tel1'] ?? '') . '<br><a href="' . h(public_base()) . '/#annulation">Annulation et remboursement</a></p><p style="color:#888">Sabor Voyages · Keep travel simple</p></div>';
    mail_send($b['email'], ($test ? '[TEST] ' : '') . 'Votre réservation ' . $b['ref'] . ' est confirmée', $text, $html, manager_mail());
}
function voucher_text(array $b): string {
    $t = "Sabor Voyages · réservation confirmée\n";
    foreach (voucher_lines($b) as $l) $t .= $l[0] . ' : ' . $l[1] . "\n";
    return $t;
}
