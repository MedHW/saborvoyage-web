<?php
declare(strict_types=1);
require_once __DIR__ . '/langx.php';
require_once __DIR__ . '/flash.php';   // ofertas flash: price_booking() y exc_price() las leen
/* Reservas: esquema, precio calculado en el servidor, creacion, confirmacion de pago (idempotente),
   correos y bloqueo de calendario. El navegador nunca decide si una reserva esta pagada:
   solo la verificacion servidor-a-servidor con la pasarela (src/pay.php) cambia el estado. */
require_once __DIR__ . "/geo.php";   // posición Google Maps de los alojamientos (enlace en el bono)

const B_STATUS = ['pending' => 'En attente de paiement', 'paid' => 'Payée', 'failed' => 'Paiement refusé', 'expired' => 'Expirée', 'cancelled' => 'Annulée', 'refunded' => 'Remboursée'];
const B_KIND = ['transfer' => 'Transfert', 'acc' => 'Logement', 'exc' => 'Excursion', 'chauf' => 'Chauffeur privé', 'rent' => 'Location de voiture'];
require_once __DIR__ . '/promo.php';
require_once __DIR__ . '/essai.php';
require_once __DIR__ . '/chauf.php';
require_once __DIR__ . '/rent.php';
require_once __DIR__ . '/ambassadors.php';

function pay_cfg(): array {
    $c = cfg()['payments'] ?? [];
    /* Monnaie de base de TOUT le site : le dirham (MAD). Prix, réservations, paiements Payzone et factures sont en MAD ; la conversion affichée au client est indicative. */
    $c['currency'] = 'MAD';
    return $c + ['gateway' => 'none', 'eur_mad' => 10.8, 'hold_minutes' => 15, 'expire_minutes' => 120, 'deposit_pct' => 30, 'retry_wait_minutes' => 15, 'min_form_ms' => 2500, 'ip_hourly' => 10, 'ip_pending_acc' => 2];
}
function app_secret(): string {
    $c = cfg();
    return (string)($c['secret'] ?? hash('sha256', ($c['dsn'] ?? '') . ($c['pass'] ?? '') . ($c['user'] ?? '')));
}
function book_k(string $ref): string { return substr(hash_hmac('sha256', 'bk|' . $ref, app_secret()), 0, 20); }
function ical_token(string $key): string { return substr(hash_hmac('sha256', 'ical|' . $key, app_secret()), 0, 24); }
function admin_base(): string {
    $b = cfg()['admin_url'] ?? '';
    if ($b) return rtrim($b, '/');
    return (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'admin.saborvoyage.com');
}
/** Idioma de la web que tenia el cliente al reservar: el que envia la pagina (ruta /en /es /ar); si falta o no vale, la ruta de la pagina de origen (Referer); si no, FR. */
function booking_lang(array $in): string {
    $ok = SITE_LANGS;
    $l = is_string($in['lang'] ?? null) ? strtolower(trim($in['lang'])) : '';
    if (preg_match('/^(fr|en|es|ar|de|ru|zh|ja|ko)([-_]|$)/', $l, $m)) $l = $m[1];
    if (in_array($l, $ok, true)) return $l;
    $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
    if ($ref !== '' && preg_match('#^https?://[^/]+/(en|es|ar|de|ru|zh|ja|ko)(/|$|\?)#i', $ref, $m)) return strtolower($m[1]);
    return 'fr';
}
/** Prefijo de ruta de la web publica para un idioma ('' para FR). */
function lang_prefix(string $lang): string { return $lang !== 'fr' && in_array($lang, SITE_LANGS, true) ? '/' . $lang : ''; }
function public_base(): string { return rtrim(cfg()['public_url'] ?? 'https://saborvoyage.com/', '/'); }
function money(int $c, string $cur = 'MAD'): string { return number_format($c / 100, 2, ',', ' ') . ' ' . ($cur === 'EUR' ? '€' : $cur); }
/** Clé du calendrier de prix d'une attraction (doc `px`) : une clé par formule. Le préfixe « x- » la sépare des logements. */
function exc_px_key(string $id, string $mode): string { return 'x-' . $id . ($mode === 'grp' ? '-g' : '') . '--u'; }
/** Prix de base par personne le jour $date : valeur par défaut de la fiche, ou prix du jour / de la saison du calendrier.
 *  Règle commune avec px.js : prix du jour > saison > prix par défaut. Sans date, c'est le prix par défaut. */
function exc_day_base(array $x, string $mode, string $date = ''): float {
    $def = (float)($mode === 'grp' && (float)($x['g'] ?? 0) > 0 ? $x['g'] : ($x['p'] ?? 0));
    if ($date === '' || $def <= 0) return $def;
    try { return px_night(doc_get('px', exc_px_key((string)$x['id'], $mode === 'grp' && (float)($x['g'] ?? 0) > 0 ? 'grp' : 'priv')), $def, $date); } catch (Throwable $e) { return $def; }
}
/** Jour fermé à la réservation (doc `px` de la formule privée/unique, liste `off`) : valable pour les deux formules. */
function exc_closed(array $x, string $date): bool {
    if ($date === '') return false;
    try { $d = doc_get('px', exc_px_key((string)$x['id'], 'priv')); return !empty($d['off'][$date]); } catch (Throwable $e) { return false; }
}
/* ---------- Lieu d'une activité qui se fait chez un hébergeur (cooking class) ----------
   Fiche : `host` = {acc, unit} (l'hébergement où elle a lieu d'habitude) et `alt` = {acc, unit, n, meet, mgeo} (lieu de remplacement).
   Si l'hébergement est pris ce jour-là (iCal, blocage ou réservation du site, jours d'arrivée et de départ compris), l'activité se fait au lieu de remplacement ;
   si les deux sont pris, le jour n'est pas vendu. Le lieu est écrit dans la réservation au moment de payer : une réservation existante ne change jamais de lieu. */
function exc_busy_on(string $acc, string $unit, string $date): bool {
    static $c = [];
    $k = $acc . '--' . $unit;
    if (!isset($c[$k])) { try { $c[$k] = avail_public($acc, $unit)['blocks']; } catch (Throwable $e) { $c[$k] = []; } }
    foreach ($c[$k] as $b) if (($b['a'] ?? '') <= $date && $date <= ($b['b'] ?? '')) return true;
    return false;
}
function exc_map_url(string $geo, string $name): string {
    if (preg_match('/^\s*(-?\d{1,2}(?:\.\d+)?)\s*[,;]\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', $geo, $m)) return 'https://www.google.com/maps/search/?api=1&query=' . $m[1] . ',' . $m[2];
    return $name !== '' ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($name) : '';
}
/** null = la fiche n'a pas de lieu par hébergement ; sinon ['k' => main|alt|none, 'name', 'meet', 'map']. */
function exc_place(array $x, string $date): ?array {
    $h = $x['host'] ?? null;
    if (!is_array($h) || empty($h['acc']) || $date === '') return null;
    $lines = preg_split('/\n+/', trim((string)($x['meet'] ?? ''))) ?: [];
    $main = ['k' => 'main', 'name' => (string)($lines[0] ?? ($x['w'] ?? '')), 'meet' => trim((string)($x['meet'] ?? '')), 'map' => exc_map_url((string)($x['mgeo'] ?? ''), (string)($lines[0] ?? ''))];
    if (!exc_busy_on((string)$h['acc'], (string)($h['unit'] ?? 'u1'), $date)) return $main;
    $a = $x['alt'] ?? null;
    if (is_array($a) && !empty($a['acc']) && !exc_busy_on((string)$a['acc'], (string)($a['unit'] ?? 'u1'), $date))
        return ['k' => 'alt', 'name' => (string)($a['n'] ?? ''), 'meet' => trim((string)($a['meet'] ?? $a['n'] ?? '')), 'map' => exc_map_url((string)($a['mgeo'] ?? ''), (string)($a['n'] ?? ''))];
    return ['k' => 'none', 'name' => '', 'meet' => '', 'map' => ''];
}
/* ---------- Places par jour (champ `cap` de la fiche ; vide = sans limite) ----------
   Toutes les personnes réservées ce jour-là comptent, en groupe ou en privé, y compris les réservations externes saisies par l'équipe. */
function exc_cap(array $x): int { return max(0, min(500, (int)($x['cap'] ?? 0))); }
/** Personnes déjà réservées par jour : ['2027-01-10' => 6, …]. Comptent les réservations payées et celles dont le paiement est en cours (délai hold_minutes).
 *  $exceptRef : la réservation que l'on modifie ; $exceptMail : le même client qui recommence un paiement abandonné ; $before : seulement les réservations plus anciennes que cet id. */
function exc_taken(string $id, string $from, string $to, string $exceptRef = '', string $exceptMail = '', int $before = 0): array {
    ensure_booking_schema();
    $hold = gmdate('Y-m-d H:i:s', time() - 60 * (int)pay_cfg()['hold_minutes']); $o = [];
    $rows = q("SELECT id, ref, status, email, starts_on, details FROM bookings WHERE kind='exc' AND item_id=? AND starts_on>=? AND starts_on<=? AND (status='paid' OR (status='pending' AND updated_at>?))" . (essai_env() ? '' : ' AND is_test=0'), [$id, $from, $to, $hold])->fetchAll();
    foreach ($rows as $r) {
        if ($r['ref'] === $exceptRef || ($before && (int)$r['id'] >= $before)) continue;
        if ($exceptMail !== '' && $r['status'] === 'pending' && mb_strtolower((string)$r['email']) === mb_strtolower($exceptMail)) continue;
        $d = json_decode((string)$r['details'], true) ?: [];
        $o[$r['starts_on']] = ($o[$r['starts_on']] ?? 0) + max(1, (int)($d['people'] ?? 1));
    }
    return $o;
}
/** Places encore libres ce jour-là, ou null si la fiche n'a pas de limite. */
function exc_left(array $x, string $date, string $exceptRef = '', string $exceptMail = '', int $before = 0): ?int {
    $cap = exc_cap($x); if (!$cap) return null;
    return max(0, $cap - (exc_taken((string)$x['id'], $date, $date, $exceptRef, $exceptMail, $before)[$date] ?? 0));
}
/** Refuse une réservation qui dépasse les places du jour. */
function exc_seat_check(?int $left, int $n, int $min = 1): void {
    if ($left === null || $n <= $left) return;
    if ($left < max(1, $min)) throw new BookingError('Complet ce jour-là. Choisissez une autre date.', 409, ['code' => 'full', 'left' => 0]);
    throw new BookingError($left === 1 ? 'Plus qu\'une place ce jour-là.' : 'Plus que ' . $left . ' places ce jour-là.', 409, ['code' => 'seats', 'left' => $left]);
}
/** Ce que le site public a le droit de savoir : le nombre exact seulement quand il limite le choix du client (20 places ou moins), sinon un pourcentage arrondi. */
function exc_seat_state(int $cap, int $taken): array {
    $left = max(0, $cap - $taken); $o = [];
    if ($left <= 20) $o['l'] = $left;
    if ($left >= 10 && $left * 2 <= $cap) $o['p'] = max(10, (int)round($left / $cap * 10) * 10);
    return $o;
}
function exc_places_public(array $x): array {
    $cap = exc_cap($x); $d = []; $z = (object)exc_seat_state($cap ?: 1, 0);
    if ($cap) foreach (exc_taken((string)$x['id'], today_ma(), gmdate('Y-m-d', time() + 460 * 86400)) as $k => $n) $d[$k] = (object)exc_seat_state($cap, $n);
    $o = ['z' => $cap ? $z : new stdClass(), 'd' => $cap ? (object)$d : new stdClass()];
    if (!empty($x['host']['acc'])) {   // lieu par jour : seulement les jours où il change (a = lieu de remplacement, x = aucun lieu libre)
        $pl = []; $t = today_ma();
        for ($i = 0; $i < 460; $i++) { $day = gmdate('Y-m-d', strtotime($t) + $i * 86400); $r = exc_place($x, $day); if ($r && $r['k'] !== 'main') $pl[$day] = $r['k'] === 'alt' ? 'a' : 'x'; }
        $o['pl'] = ['m' => (string)(preg_split('/\n+/', trim((string)($x['meet'] ?? '')))[0] ?? ''), 'a' => (string)($x['alt']['n'] ?? ''), 'd' => (object)$pl];
    }
    return $o;
}
/** Prix d'une excursion ou attraction, par personne, en centimes. La promotion fixe (sans code) s'applique à tous les clients
 *  quand elle est activée et que la date du jour est dans sa période (début et fin facultatifs). Même règle que K.eprice (kit.js). */
function exc_price(array $x, string $today, string $mode = '', string $date = ''): array {
    $base = (int)round(exc_day_base($x, $mode, $date) * 100);
    $pr = ($x['nocode'] ?? null) === true ? [] : ($x['promo'] ?? []);   // interruptor «Promotions» désactivé : pas de promotion fixe non plus
    $pct = 0;
    if (!empty($pr['on'])) {
        $v = (float)($pr['pct'] ?? 0);
        $from = (string)($pr['from'] ?? ''); $to = (string)($pr['to'] ?? '');
        if ($v >= 1 && $v <= 90 && ($from === '' || $today >= $from) && ($to === '' || $today <= $to)) $pct = $v;
    }
    $price = $pct ? (int)round($base * (100 - $pct) / 100) : $base; $fid = '';
    /* offre flash (flash.php) : seule la meilleure remise s'applique, sans cumul avec la promotion fixe */
    if ($date !== '' && $base > 0 && ($fo = flash_best('exc', (string)($x['id'] ?? ''), '', $date, $base / 100)) && $fo['pct'] > $pct + 1e-9) {
        $fp = ($fo['mode'] === 'fix') ? (int)round((float)$fo['v'] * 100) : flash_cents($base / 100, (float)$fo['v']);
        if ($fp < $price) { $price = $fp; $pct = round(100 * (1 - $fp / $base), 2); $fid = (string)$fo['id']; }
    }
    return ['base_c' => $base, 'pct' => $pct, 'price_c' => $price] + ($fid !== '' ? ['flash' => $fid] : []);
}
/** Formule privée à prix fixe : `p` est alors le prix pour 1 à `pn` personnes et `pe` les frais par voyageur supplémentaire.
 *  Sans `pe` dans la fiche, le prix privé reste par personne (fiches d'avant). Ne vaut jamais pour la formule en groupe. */
function exc_fix(array $x, string $mode): ?array {
    if ($mode === 'grp' && (float)($x['g'] ?? 0) > 0) return null;
    if (!isset($x['pe']) || !is_numeric($x['pe']) || (float)$x['pe'] < 0) return null;
    return ['incl' => max(1, min(20, (int)($x['pn'] ?? 1))), 'extra' => (float)$x['pe']];
}
/** Total d'une excursion pour $n personnes, en centimes : par personne, ou prix fixe + voyageurs supplémentaires (exc_fix).
 *  La promotion fixe s'applique aux deux montants. Même règle que K.etotal (kit.js). */
function exc_total(array $x, string $today, string $mode, string $date, int $n): array {
    $e = exc_price($x, $today, $mode, $date); $f = exc_fix($x, $mode);
    if (!$f) return $e + ['fix' => null, 'total_c' => $e['price_c'] * $n];
    $ex = max(0, $n - $f['incl']); $eb = (int)round($f['extra'] * 100);
    $ec = $e['pct'] ? (int)round($eb * (100 - $e['pct']) / 100) : $eb;
    return $e + ['fix' => ['incl' => $f['incl'], 'extra_n' => $ex, 'extra_c' => $ec], 'total_c' => $e['price_c'] + $ex * $ec];
}
function today_ma(): string { return (new DateTime('now', new DateTimeZone('Africa/Casablanca')))->format('Y-m-d'); }
/** Pause décidée par la gestion (acc, transferts) : gardée dans `meta`, hors des documents, pour qu'un enregistrement de l'éditeur complet ne la lève jamais. */
function svc_paused(string $key): bool {
    try { $r = q('SELECT v FROM meta WHERE k=?', ['gst_off'])->fetch(); $j = $r ? json_decode((string)$r['v'], true) : []; return is_array($j) && in_array($key, $j, true); } catch (Throwable $e) { return false; }
}
function now_utc(): string { return gmdate('Y-m-d H:i:s'); }

/* ---------- Esquema ---------- */
function create_booking_schema(): void {
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $txt = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $p = db();
    $p->exec("CREATE TABLE IF NOT EXISTS bookings (id $ai, ref VARCHAR(20) NOT NULL UNIQUE, kind VARCHAR(12) NOT NULL, status VARCHAR(12) NOT NULL, pay_mode VARCHAR(4) NOT NULL,
      currency VARCHAR(3) NOT NULL DEFAULT 'MAD', total_c INT NOT NULL, due_c INT NOT NULL, paid_c INT NOT NULL DEFAULT 0, refunded_c INT NOT NULL DEFAULT 0,
      charge_currency VARCHAR(3) NOT NULL DEFAULT 'MAD', charge_c INT NOT NULL DEFAULT 0,
      customer_name VARCHAR(120) NOT NULL, email VARCHAR(160) NOT NULL, phone VARCHAR(40) NOT NULL, lang VARCHAR(2) NOT NULL DEFAULT 'fr',
      item_id VARCHAR(64) NOT NULL DEFAULT '', unit_id VARCHAR(64) NOT NULL DEFAULT '', item_label VARCHAR(200) NOT NULL DEFAULT '', starts_on VARCHAR(10) NOT NULL DEFAULT '', ends_on VARCHAR(10) NOT NULL DEFAULT '',
      details $txt, gateway VARCHAR(16) NOT NULL DEFAULT '', gw_token VARCHAR(80) NOT NULL DEFAULT '', gw_ctoken VARCHAR(80) NOT NULL DEFAULT '', gw_tx VARCHAR(80) NOT NULL DEFAULT '',
      balance_paid_at VARCHAR(19) NULL, is_test TINYINT NOT NULL DEFAULT 0, note $txt, ip VARCHAR(45) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL, updated_at VARCHAR(19) NOT NULL, paid_at VARCHAR(19) NULL)$eng");
    foreach (['CREATE INDEX idx_bookings_status ON bookings (status, created_at)', 'CREATE INDEX idx_bookings_tok ON bookings (gw_token)', 'CREATE INDEX idx_bookings_item ON bookings (kind, item_id, starts_on)', 'CREATE INDEX idx_bookings_ip ON bookings (ip, created_at)'] as $ix) { try { $p->exec($ix); } catch (Throwable $e) {} }
    $p->exec("CREATE TABLE IF NOT EXISTS payments (id $ai, booking_id INT NOT NULL, gateway VARCHAR(16) NOT NULL, status VARCHAR(16) NOT NULL, amount_c INT NOT NULL DEFAULT 0, currency VARCHAR(3) NOT NULL DEFAULT 'EUR', tx VARCHAR(80) NOT NULL DEFAULT '', raw $txt, created_at VARCHAR(19) NOT NULL)$eng");
    try { $p->exec('CREATE INDEX idx_payments_b ON payments (booking_id)'); } catch (Throwable $e) {}
    // un registro por cada intento de pago abierto en la pasarela (un reintento no borra el anterior)
    $p->exec("CREATE TABLE IF NOT EXISTS pay_tokens (id $ai, booking_id INT NOT NULL, gateway VARCHAR(16) NOT NULL, token VARCHAR(80) NOT NULL, ctoken VARCHAR(80) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL)$eng");
    try { $p->exec('CREATE INDEX idx_pay_tokens_t ON pay_tokens (token)'); } catch (Throwable $e) {}
    $p->exec("CREATE TABLE IF NOT EXISTS geo_cache (k VARCHAR(80) NOT NULL PRIMARY KEY, lat DOUBLE NOT NULL, lng DOUBLE NOT NULL, ts VARCHAR(19) NOT NULL)$eng");
}
/** Reserva de PRUEBA: pasarela simulada (sandbox) o marcada como test (claves de test de Payzone, o a mano desde el admin). No cuenta en contabilidad ni estadisticas. */
function b_test(array $b): bool { return ($b['gateway'] ?? '') === 'sandbox' || !empty($b['is_test']); }
/* Condicion SQL: reservas REALES (en una consulta con alias: usar sql_real('b')).
   En el ENTORNO DE PRUEBAS toda la base es de ensayo: ahi no se oculta nada, para que el equipo vea sus simulacros en Accueil, Réservations,
   Clients, calendarios, estadísticas y ganancias igual que vería lo real. En el sitio real la condicion no cambia. */
define('SV_SQL_REAL', essai_env() ? '1=1' : "gateway<>'sandbox' AND is_test=0");
function sql_real(string $a = ''): string { if (essai_env()) return '1=1'; $p = $a === '' ? '' : $a . '.'; return "{$p}gateway<>'sandbox' AND {$p}is_test=0"; }
function ensure_test_column(): void {
    static $ok = false; if ($ok) return; $ok = true;
    try { db()->query('SELECT is_test FROM bookings LIMIT 1'); } catch (Throwable $e) {
        try { db()->exec('ALTER TABLE bookings ADD COLUMN is_test TINYINT NOT NULL DEFAULT 0'); } catch (Throwable $e2) {}
    }
}
/** Migracion UNICA pedida por el propietario (15-dic-2026): tres reservas del 14-dic pagadas con las claves de TEST de Payzone.
    Solo esos tres codigos exactos. Si alguna tiene factura de la serie REAL (FA-), se anula con un avoir completo (FA + AV = 0: numeracion correlativa intacta, sin ingreso real); sin correo al cliente. Idempotente: el marcador `test_mark_20261215`
    de la tabla meta impide repetirla, asi que si luego se quita la marca a mano, no vuelve a ponerse. */
const TEST_MARK_REFS = ['SV-THPB8AP', 'SV-TXQ3EXV', 'SV-T9TS7P3'];
function test_mark_migrate(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        $txt = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
        db()->exec("CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v $txt NOT NULL)" . (is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''));
        if (q('SELECT 1 FROM meta WHERE k=?', ['test_mark_20261215'])->fetch()) return;
        $in = implode(',', array_fill(0, count(TEST_MARK_REFS), '?'));
        $rows = q("SELECT id, ref, is_test, gateway FROM bookings WHERE ref IN ($in)", TEST_MARK_REFS)->fetchAll();
        if (!$rows) return;   // esta base aun no las tiene: se vuelve a mirar mas tarde
        $n = 0;
        foreach ($rows as $r) {
            if ((int)$r['is_test'] === 1 || $r['gateway'] === 'sandbox') continue;
            if (q('UPDATE bookings SET is_test=1, updated_at=? WHERE id=? AND is_test=0', [now_utc(), $r['id']])->rowCount() < 1) continue;
            try { q('UPDATE st_ev SET x=? WHERE x=?', [$r['ref'] . '|test', $r['ref']]); } catch (Throwable $e) {}
            audit('reservation_marquee_test', null, 'booking', $r['ref'], 'Marquée TEST par le système à la demande du propriétaire (paiement avec les identifiants de test de Payzone).');
            try { if (function_exists('invoice_credit')) { $rs = booking_test_credit(booking_get($r['ref']), null); if (isset($rs['err']) && !str_contains($rs['err'], 'Aucune facture')) error_log('test_mark_migrate ' . $r['ref'] . ': ' . $rs['err']); } } catch (Throwable $e) { error_log('test_mark_migrate avoir ' . $r['ref'] . ': ' . $e->getMessage()); }
            $n++;
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['test_mark_20261215', gmdate('Y-m-d H:i:s') . ' · ' . $n . '/' . count(TEST_MARK_REFS)]);
    } catch (Throwable $e) { error_log('test_mark_migrate: ' . $e->getMessage()); }
}
/* Reserva de PRUEBA para la app de chóferes (una sola vez, 19-dic): aeropuerto de Marrakech → Riad Garden, hoy (hora de Marruecos, UTC+1),
   en el próximo múltiplo de 5 min (sin margen). Nace is_test=1 (fuera de contabilidad y facturas) y con details.app_demo=1, único caso en que el calendario y la app la muestran. */
function app_demo_migrate(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        $txt = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
        db()->exec("CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v $txt NOT NULL)" . (is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''));
        if (q('SELECT 1 FROM meta WHERE k=?', ['app_demo_20261219'])->fetch()) return;
        if (gmdate('Y-m-d') > '2026-12-20') return;   // caduca: solo vale para la prueba de hoy
        $t = time() + 3600; $t = (int)(ceil($t / 300) * 300);   // ya: próximo múltiplo de 5 min, sin margen (la hora nunca bloquea Commencer)
        $day = gmdate('Y-m-d', $t); $hhmm = gmdate('H:i', $t);
        $ref = new_ref('transfer'); $now = now_utc();
        $d = ['date' => $day, 'time' => $hhmm, 'trip' => 'one', 'passengers' => 2, 'km' => 8, 'vehicle_label' => 'Berline', 'flight' => 'TEST', 'app_demo' => 1,
              'from' => ['name' => 'Aéroport Marrakech-Ménara (RAK)', 'lat' => 31.6069, 'lng' => -8.0363],
              'to' => ['name' => 'Riad Garden, Marrakech']];
        q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at,paid_c,is_test) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
          [$ref, 'transfer', 'paid', 'full', 'MAD', 0, 0, 'MAD', 0, 'TEST Sabor Voyage', 'saborvoyage@gmail.com', '+212661164990', 'fr', 'transfer', '', 'Transfert test · Aéroport → Riad Garden', $day, $day, json_encode($d, JSON_UNESCAPED_UNICODE), 'payzone', 'Réservation de TEST pour la app des chauffeurs', '127.0.0.1', $now, $now, 0, 1]);
        audit('reservation_test_app', null, 'booking', $ref, 'Réservation TEST créée pour essayer l\'application des chauffeurs (hors comptabilité).');
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['app_demo_20261219', gmdate('Y-m-d H:i:s') . ' · ' . $ref . ' · ' . $hhmm]);
    } catch (Throwable $e) { error_log('app_demo_migrate: ' . $e->getMessage()); }
}
/** Índices que faltaban en las bases ya creadas (consultas de plazas, disponibilidad y límite por IP). Se hace una vez; el marcador es un archivo, sin consultas. */
function booking_index_migrate(): void {
    $m = store_dir() . '/idx-' . store_key() . '-1.ok';
    if (store_on() && is_file($m)) return;
    try {
        db()->query('SELECT 1 FROM bookings LIMIT 1');   // sin tabla todavía: se hará cuando exista
        foreach (['CREATE INDEX idx_bookings_item ON bookings (kind, item_id, starts_on)', 'CREATE INDEX idx_bookings_ip ON bookings (ip, created_at)'] as $ix) { try { db()->exec($ix); } catch (Throwable $e) {} }
        if (store_on()) @file_put_contents($m, gmdate('c'));
    } catch (Throwable $e) {}
}
function ensure_booking_schema(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    ensure_test_column();
    booking_index_migrate();
    if (hourly('bk')) { register_shutdown_function('test_mark_migrate'); register_shutdown_function('app_demo_migrate'); }   // al final de la peticion: nunca retrasa ni rompe una reserva o un pago
    try { db()->query('SELECT 1 FROM bookings LIMIT 1'); db()->query('SELECT 1 FROM pay_tokens LIMIT 1'); db()->query('SELECT 1 FROM geo_cache LIMIT 1'); promo_ensure(); return; } catch (Throwable $e) {}
    try { create_booking_schema(); } catch (Throwable $e) { /* indice ya existente en carrera: ignorar */ }
    promo_ensure();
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
        $r = 'SV-' . ['transfer' => 'T', 'acc' => 'L', 'exc' => 'E', 'chauf' => 'C', 'rent' => 'V'][$kind];
        for ($i = 0; $i < 6; $i++) $r .= $al[random_int(0, strlen($al) - 1)];
        if (!q('SELECT 1 FROM bookings WHERE ref=?', [$r])->fetch()) return $r;
    }
    throw new BookingError('Réessayez.', 500);
}
function lead_label(int $m): string { return $m % 60 === 0 && $m >= 60 ? ($m / 60) . ' h' : $m . ' min'; }
function haversine_km(array $a, array $b): int {
    $r = fn($x) => $x * M_PI / 180; $dl = $r($b[0] - $a[0]); $dn = $r($b[1] - $a[1]);
    $h = sin($dl / 2) ** 2 + cos($r($a[0])) * cos($r($b[0])) * sin($dn / 2) ** 2;
    return max(3, (int)round(2 * 6371 * asin(sqrt($h)) * 1.3));
}
/* ---------- Lugares: las coordenadas que fijan el precio salen del SERVIDOR, no del navegador ---------- */
function loc_base(): array {
    static $m = null;
    if ($m !== null) return $m;
    $m = [];
    $f = __DIR__ . '/../assets/loc.js';
    $src = is_file($f) ? (string)file_get_contents($f) : '';
    // filas: ['id','Nombre','Ciudad','tipo',lat,lng,'palabras'],
    if (preg_match_all("/^\['([a-z0-9_-]+)','((?:[^'\\\\]|\\\\.)*)','((?:[^'\\\\]|\\\\.)*)','([a-z]+)',(-?\d+\.\d+),(-?\d+\.\d+),'(?:[^'\\\\]|\\\\.)*'\],?\s*$/m", $src, $r, PREG_SET_ORDER))
        foreach ($r as $x) $m[$x[1]] = ['id' => $x[1], 'name' => stripslashes($x[2]), 'city' => stripslashes($x[3]), 'type' => $x[4], 'lat' => (float)$x[5], 'lng' => (float)$x[6]];
    return $m;
}
/* ---------- Transferts : délai minimum, ville d'un point, distance par la route, prix au km ----------
   Tout est recalculé ici, côté serveur ; le navigateur ne fait qu'afficher le même calcul. */
const TARIF_DEFAULT_PAIRS = [['Marrakech', 'Casablanca', 230], ['Marrakech', 'Fès', 550]];
/* Trajets à prix spécial (admin : Transferts > Trajets spéciaux). Chaque extrémité est une VILLE entière (t='city', v=nom) ou un LIEU précis du catalogue (t='place', v=id). */
const TARIF_DEFAULT_SPECIAL = [['city', 'Taghazout', 'place', 'aga', 300, true]];
/* Courbe de prix unique (remplace les tranches fixes ET le prix au km entre villes) : berline = max(minimum (140, 190 si un bout est un aéroport), 65 + 15 × km^0,85), puis × coefficient du véhicule, arrondi à 5.
   Même règle dans transfer.js (curvePrice). Doc tarif/conf, clé « curve » : {on, b, c, e, a, min, m:{véhicule: coefficient}}. on = false rend les anciennes règles (tranches + tarif au km). */
const TARIF_CURVE = ['on' => true, 'b' => 65.0, 'c' => 15.0, 'e' => 0.85, 'a' => 0.0, 'min' => 140, 'amin' => 190, 'm' => ['minivan' => 1.28, 'classev' => 1.85, 'landcruiser' => 2.15]];
function curve_conf($raw): array {
    $r = is_array($raw) ? $raw : []; $d = TARIF_CURVE;
    $f = fn($k, $lo, $hi) => (is_numeric($x = str_replace(',', '.', (string)($r[$k] ?? $d[$k]))) && ($v = (float)$x) >= $lo && $v <= $hi) ? $v : $d[$k];
    $m = []; foreach (is_array($r['m'] ?? null) ? $r['m'] : $d['m'] as $vid => $x) { $x = (float)str_replace(',', '.', (string)$x); if ($x >= 0.5 && $x <= 10) $m[preg_replace('/[^a-z0-9_-]/i', '', (string)$vid)] = $x; }
    return ['on' => !in_array($r['on'] ?? true, [false, 0, '0', 'off', 'non'], true), 'b' => $f('b', 0, 2000), 'c' => $f('c', 0, 200), 'e' => $f('e', 0.3, 1.2), 'a' => $f('a', 0, 1000), 'min' => (int)round($f('min', 0, 5000)), 'amin' => (int)round($f('amin', 0, 5000)), 'm' => $m];
}
/** Prix d'un trajet avec la courbe : berline arrondie à 5 (avec minimum), puis coefficient du véhicule, arrondi à 5. $rf = tarif au km de la ville ÷ tarif de base (1 si inchangé). */
function curve_price(array $cv, float $km, bool $air, float $rf, float $m): int {
    $r5 = fn(float $x): int => (int)(round($x / 5) * 5);
    $base = max($air ? $cv['amin'] : $cv['min'], $r5(($cv['b'] + $cv['c'] * $km ** $cv['e'] + ($air ? $cv['a'] : 0)) * $rf));
    return $r5($base * $m);
}
function tarif_conf(): array {
    $c = doc_get('tarif', 'conf') ?? [];
    $n = fn($k, $d, $lo, $hi) => max($lo, min($hi, (int)round((float)str_replace(',', '.', (string)($c[$k] ?? $d)))));
    $rate = (float)str_replace(',', '.', (string)($c['rate'] ?? 7.7));
    $pairs = [];
    foreach (is_array($c['pairs'] ?? null) ? $c['pairs'] : array_map(fn($p) => ['a' => $p[0], 'b' => $p[1], 'km' => $p[2]], TARIF_DEFAULT_PAIRS) as $p) {
        $a = norm_txt((string)($p['a'] ?? '')); $b = norm_txt((string)($p['b'] ?? '')); $km = (int)round((float)($p['km'] ?? 0));
        if ($a !== '' && $b !== '' && $km > 0) $pairs[] = ['a' => $a, 'b' => $b, 'km' => $km];
    }
    $special = [];
    $sp0 = is_array($c['special'] ?? null) ? $c['special'] : array_map(fn($p) => ['from' => ['t' => $p[0], 'v' => $p[1]], 'to' => ['t' => $p[2], 'v' => $p[3]], 'price' => $p[4], 'both' => $p[5], 'on' => true], TARIF_DEFAULT_SPECIAL);
    foreach ($sp0 as $r) {
        $end = function ($e) {
            if (($e['t'] ?? '') === 'gid') { $v = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($e['v'] ?? '')); return strlen($v) < 8 ? null : ['t' => 'gid', 'v' => substr($v, 0, 200), 'n' => mb_substr(trim((string)($e['n'] ?? '')), 0, 80)]; }   /* un lieu Google précis (identifiant Google, rayon 400 m) */
            $t = ($e['t'] ?? '') === 'place' ? 'place' : 'city'; $v = $t === 'place' ? preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($e['v'] ?? ''))) : trim((string)($e['v'] ?? '')); return $v === '' ? null : ['t' => $t, 'v' => mb_substr($v, 0, 60)]; };
        $pv = []; foreach (is_array($r['pv'] ?? null) ? $r['pv'] : [] as $vid => $x) { $x = (int)round((float)str_replace(',', '.', (string)$x)); if ($x > 0 && $x < 100000) $pv[preg_replace('/[^a-z0-9_-]/i', '', (string)$vid)] = $x; }   /* prix par véhicule (sinon le prix unique de la règle) */
        $f = $end($r['from'] ?? []); $t = $end($r['to'] ?? []); $pr = (int)round((float)str_replace(',', '.', (string)($r['price'] ?? 0)));
        if ($f && $t && $pr > 0 && $pr < 100000) $special[] = ['from' => $f, 'to' => $t, 'price' => $pr, 'both' => !in_array($r['both'] ?? true, [false, 0, '0', 'off', 'non'], true), 'on' => !in_array($r['on'] ?? true, [false, 0, '0', 'off', 'non'], true)]
            + ($pv ? ['pv' => $pv] : []) + ($pv && is_array($r['tmp'] ?? null) && ($tp = array_filter(array_map('intval', (array)($r['tmp']['pv'] ?? [])), fn($x) => $x > 0 && $x < 100000)) && strtotime((string)($r['tmp']['until'] ?? '')) ? ['tmp' => ['pv' => $tp, 'until' => gmdate('Y-m-d\TH:i:s\Z', strtotime((string)$r['tmp']['until']))]] : []);   /* tmp : jusqu'à « until » (UTC), seuls les véhicules de tmp.pv sont proposés ; ensuite on revient à « pv » */
    }
    /* Supplément « hôtels de luxe » (admin : Transferts > Hôtels de luxe) : un montant ajouté à chaque trajet dont le départ OU l'arrivée est l'un de ces lieux.
       Chaque lieu = un point (lat, lng) et un rayon en mètres ; 'ref' = le même hôtel dans le catalogue du site (ses coordonnées comptent aussi). */
    $lx = is_array($c['lux'] ?? null) ? $c['lux'] : [];
    $lxp = (int)round((float)str_replace(',', '.', (string)($lx['price'] ?? 50)));
    $lux = ['on' => !in_array($lx['on'] ?? true, [false, 0, '0', 'off', 'non'], true), 'price' => $lxp > 0 && $lxp < 100000 ? $lxp : 50, 'list' => []];
    foreach (is_array($lx['list'] ?? null) ? array_slice($lx['list'], 0, 200) : [] as $r) {
        if (!is_array($r)) continue;
        $la = (float)($r['lat'] ?? 0); $ln = (float)($r['lng'] ?? 0); $nm = s_clean($r['n'] ?? '', 80);
        if ($nm === '' || !($la > 20 && $la < 37 && $ln > -18 && $ln < 0)) continue;
        $own = (int)round((float)str_replace(',', '.', (string)($r['price'] ?? 0)));
        $lux['list'][] = ['n' => $nm, 'lat' => round($la, 6), 'lng' => round($ln, 6), 'r' => max(50, min(1000, (int)round((float)($r['r'] ?? 200)) ?: 200)),
                          'price' => $own > 0 && $own < 100000 ? $own : null, 'ref' => preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($r['ref'] ?? ''))),
                          'on' => !in_array($r['on'] ?? true, [false, 0, '0', 'off', 'non'], true)];
    }
    /* coefficient par véhicule appliqué au prix au km (1 = le tarif de base) ; vide = calculé d'après les tranches fixes */
    $mult = [];
    foreach (is_array($c['mult'] ?? null) ? $c['mult'] : [] as $vid => $m) { $m = (float)str_replace(',', '.', (string)$m); if ($m > 0 && $m <= 20) $mult[(string)$vid] = $m; }
    /* tableau des villes : tarif au km et délais de la ville de DÉPART ; vide = valeurs par défaut */
    $cities = [];
    $src = is_array($c['cities'] ?? null) ? $c['cities'] : (is_array($c['rates'] ?? null) ? array_map(fn($r) => ['city' => $r['city'] ?? '', 'rate' => $r['rate'] ?? ''], $c['rates']) : [['city' => 'Marrakech', 'rate' => 7.7, 'lead_out' => 60, 'lead_city' => 30]]);
    $num = fn($v) => ($v === '' || $v === null) ? null : (float)str_replace(',', '.', (string)$v);
    foreach ($src as $r0) {
        $cn = norm_txt((string)($r0['city'] ?? '')); if ($cn === '') continue;
        $sp = $num($r0['short'] ?? null);
        $rv = $num($r0['rate'] ?? null); $lc = $num($r0['lead_city'] ?? null); $lo = $num($r0['lead_out'] ?? null);
        $cities[$cn] = ['short' => $sp !== null && $sp > 0 && $sp < 100000 ? (int)round($sp) : null, 'rate' => $rv !== null && $rv > 0 && $rv < 1000 ? $rv : null,
                        'lead_city' => $lc !== null && $lc >= 0 ? (int)min(10080, round($lc)) : null, 'lead_out' => $lo !== null && $lo >= 0 ? (int)min(10080, round($lo)) : null];
    }
    return ['cities' => $cities, 'lead_air' => $n('lead_air', 30, 0, 10080), 'lead_city' => $n('lead_city', 30, 0, 10080), 'lead_out' => $n('lead_out', 60, 0, 10080), 'out_km' => $n('out_km', 10, 1, 500),
            'rate' => $rate > 0 && $rate < 1000 ? $rate : 7.7, 'curve' => curve_conf($c['curve'] ?? null), 'pairs' => $pairs, 'special' => $special, 'lux' => $lux, 'mult' => $mult,
            /* trajet très court dans une même ville (hors aéroport) : prix fixe unique, tous véhicules */
            'short_on' => !in_array($c['short_on'] ?? true, [false, 0, '0', 'off', 'non'], true), 'short_km' => max(1, min(50, (float)str_replace(',', '.', (string)($c['short_km'] ?? 5)) ?: 5)),
            'short_price' => (int)max(1, min(100000, round((float)str_replace(',', '.', (string)($c['short_price'] ?? 50)) ?: 50)))];
}
/** Ville d'un point, d'après les lieux connus du serveur (pas d'après ce que dit le navigateur) : le lieu le plus proche à moins de 50 km, sinon ''. */
function city_of(float $la, float $ln): string {
    $best = ''; $bd = 1e9;
    foreach (loc_base() as $b) {
        $d = haversine_km([$la, $ln], [$b['lat'], $b['lng']]) / 1.3;
        if ($d < $bd) { $bd = $d; $best = $b['city']; }
    }
    if ($bd > 50) return '';
    /* sites de la région de Marrakech : comptent comme Marrakech (leurs trajets gardent les tranches fixes) */
    return in_array(norm_txt($best), ['agafay', 'ourika', 'imlil', 'oukaimeden', 'lalla takerkoust'], true) ? 'Marrakech' : $best;
}
/** Un aéroport connu à moins de 3 km (par la route estimée) ? Ces trajets ne profitent jamais du prix « court trajet en ville ». */
/** Le point EST un aéroport (à moins de 1 000 m en ligne droite d'un aéroport du catalogue) : seul cas du minimum « 190 MAD ». Un hôtel à 1,4 km du terminal n'en est pas un. */
function at_airport(float $la, float $ln): bool { foreach (loc_base() as $b) if ($b['type'] === 'air' && meters_between($la, $ln, $b['lat'], $b['lng']) <= 1000) return true; return false; }
function near_airport(float $la, float $ln): bool { foreach (loc_base() as $b) if ($b['type'] === 'air' && haversine_km([$la, $ln], [$b['lat'], $b['lng']]) / 1.3 <= 3) return true; return false; }
/** Prix fixe d'un trajet de moins de short_km dans UNE ville (ni aéroport, ni entre villes), ou null. Réglable par ville, sinon valeur globale. */
function short_fare(array $conf, string $c1, bool $inter, float $km, bool $airport): ?int {
    if (!$conf['short_on'] || $inter || $c1 === '' || $airport || $km >= $conf['short_km']) return null;
    return $conf['cities'][$c1]['short'] ?? $conf['short_price'];
}
/** Prix fixe d'un trajet spécial (même prix pour tous les véhicules), ou null. La ville d'un point et les lieux viennent des coordonnées, jamais du texte envoyé par le navigateur. */
/** Un extrémité de trajet (ville entière ou lieu du catalogue) correspond-elle à ce point ? $city = ville du point (city_of). */
function tarif_end_at(array $e, float $la, float $ln, string $city): bool {
    if ($e['t'] === 'city') return $city !== '' && norm_txt($e['v']) === $city && !at_airport($la, $ln);   /* « Agadir » = la ville SANS son aéroport : un départ à l'aéroport ne prend jamais le prix d'une règle de ville (et inversement) */
    if ($e['t'] === 'gid') { $ll = google_place_lookup($e['v']); return is_array($ll) && count($ll) === 2 && meters_between($la, $ln, $ll[0], $ll[1]) <= 400; }   /* coordonnées vérifiées par le serveur (cache puis Google) */
    $b = loc_base()[$e['v']] ?? null;
    return $b && haversine_km([$la, $ln], [$b['lat'], $b['lng']]) / 1.3 <= 3;
}
function special_rule(array $conf, float $la1, float $ln1, float $la2, float $ln2): ?array {
    if (!$conf['special']) return null;
    $c1 = norm_txt(city_of($la1, $ln1)); $c2 = norm_txt(city_of($la2, $ln2));
    /* les règles qui visent un aéroport ou un lieu passent avant celles d'une ville entière (un point à 1-3 km de l'aéroport peut répondre aux deux) */
    $sp = $conf['special']; usort($sp, fn($a, $b) => (int)($a['from']['t'] === 'city' && $a['to']['t'] === 'city') <=> (int)($b['from']['t'] === 'city' && $b['to']['t'] === 'city'));
    foreach ($sp as $r) {
        if (!$r['on']) continue;
        if (tarif_end_at($r['from'], $la1, $ln1, $c1) && tarif_end_at($r['to'], $la2, $ln2, $c2)) return $r;
        if ($r['both'] && tarif_end_at($r['from'], $la2, $ln2, $c2) && tarif_end_at($r['to'], $la1, $ln1, $c1)) return $r;
    }
    return null;
}
function special_fare(array $conf, float $la1, float $ln1, float $la2, float $ln2): ?int { $r = special_rule($conf, $la1, $ln1, $la2, $ln2); return $r ? $r['price'] : null; }
/** Distance à vol d'oiseau, en mètres. */
function meters_between(float $la1, float $ln1, float $la2, float $ln2): float {
    $r = fn($x) => $x * M_PI / 180; $h = sin($r($la2 - $la1) / 2) ** 2 + cos($r($la1)) * cos($r($la2)) * sin($r($ln2 - $ln1) / 2) ** 2;
    return 2 * 6371000 * asin(min(1, sqrt($h)));
}
/** Supplément « hôtel de luxe » d'un trajet : ['c' => dirhams, 'n' => nom de l'hôtel] ou null. Compté UNE fois par trajet, même si les deux bouts sont dans la liste (le plus élevé des deux).
 *  Décidé d'après les coordonnées que le serveur a vérifiées, jamais d'après le nom envoyé par le navigateur. */
function lux_fare(array $conf, float $la1, float $ln1, float $la2, float $ln2): ?array {
    $lx = $conf['lux'] ?? null; if (!$lx || !$lx['on'] || !$lx['list']) return null;
    $best = null; $base = null;
    foreach ($lx['list'] as $h) {
        if (!$h['on']) continue;
        $pts = [[$h['lat'], $h['lng']]];
        if ($h['ref'] !== '') { $base ??= loc_base(); if (isset($base[$h['ref']])) $pts[] = [$base[$h['ref']]['lat'], $base[$h['ref']]['lng']]; }
        $hit = false;
        foreach ($pts as $p) foreach ([[$la1, $ln1], [$la2, $ln2]] as $e) if (meters_between($p[0], $p[1], $e[0], $e[1]) <= $h['r']) { $hit = true; break 2; }
        if (!$hit) continue;
        $c = $h['price'] ?? $lx['price'];
        if ($best === null || $c > $best['c']) $best = ['c' => $c, 'n' => $h['n']];
    }
    return $best;
}
function near_rak_airport(float $la, float $ln): bool { $r = loc_base()['rak'] ?? null; return $r && haversine_km([$la, $ln], [$r['lat'], $r['lng']]) / 1.3 <= 3; }
/** Kilomètres par la route. Ordre : tarif entre deux villes fixé dans l'admin, cache, Google/openrouteservice (clés), OSRM public, estimation sur la carte. Retourne [km, minutes, source]. */
function road_km(float $la1, float $ln1, float $la2, float $ln2): array {
    $c1 = city_of($la1, $ln1); $c2 = city_of($la2, $ln2);
    if ($c1 !== '' && $c2 !== '' && norm_txt($c1) !== norm_txt($c2)) {
        $n1 = norm_txt($c1); $n2 = norm_txt($c2);
        foreach (tarif_conf()['pairs'] as $p) if (($p['a'] === $n1 && $p['b'] === $n2) || ($p['a'] === $n2 && $p['b'] === $n1)) return [$p['km'], (int)round($p['km'] / 0.9), 'pair'];
    }
    $a = [round($la1, 4), round($ln1, 4)]; $b = [round($la2, 4), round($ln2, 4)];
    $key = implode(',', [...$a, ...$b]);
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS dist_cache (k VARCHAR(64) NOT NULL PRIMARY KEY, km INT NOT NULL, mins INT NOT NULL, src VARCHAR(8) NOT NULL, ts VARCHAR(19) NOT NULL)');
        $hit = q('SELECT km, mins, src FROM dist_cache WHERE k=?', [$key])->fetch();
        if ($hit) return [(int)$hit['km'], (int)$hit['mins'], $hit['src']];
        $n = (int)(q('SELECT COUNT(*) c FROM dist_cache WHERE ts LIKE ?', [gmdate('Y-m-d') . '%'])->fetch()['c'] ?? 0);
        $res = $n < (int)(cfg()['distance_daily'] ?? 300) ? road_fetch($a, $b) : null;
        if ($res && $res[0] > 0) { q('REPLACE INTO dist_cache (k, km, mins, src, ts) VALUES (?,?,?,?,?)', [$key, $res[0], $res[1], $res[2], gmdate('Y-m-d H:i:s')]); return $res; }
    } catch (Throwable $e) {}
    $km = haversine_km($a, $b);
    return [$km, (int)round($km < 25 ? $km / 0.42 + 6 : ($km < 80 ? $km / 0.9 + 10 : $km / 1.15 + 10)), 'est'];
}
function road_fetch(array $a, array $b): ?array {
    $c = cfg();
    $http = function (string $url, ?string $body, array $hdr): ?array {
        $ctx = stream_context_create(['http' => ['method' => $body === null ? 'GET' : 'POST', 'header' => implode("\r\n", $hdr), 'content' => $body ?? '', 'timeout' => 6, 'ignore_errors' => true]]);
        $r = @file_get_contents($url, false, $ctx);
        $j = $r ? json_decode($r, true) : null;
        return is_array($j) ? $j : null;
    };
    if (!empty($c['google_key'])) {
        $j = $http('https://routes.googleapis.com/directions/v2:computeRoutes', json_encode([
            'origin' => ['location' => ['latLng' => ['latitude' => $a[0], 'longitude' => $a[1]]]],
            'destination' => ['location' => ['latLng' => ['latitude' => $b[0], 'longitude' => $b[1]]]],
            'travelMode' => 'DRIVE']), ['Content-Type: application/json', 'X-Goog-Api-Key: ' . $c['google_key'], 'X-Goog-FieldMask: routes.distanceMeters,routes.duration']);
        $r0 = $j['routes'][0] ?? null;
        if ($r0 && ($r0['distanceMeters'] ?? 0) > 0) return [(int)round($r0['distanceMeters'] / 1000), (int)round(((int)($r0['duration'] ?? 0)) / 60), 'google'];
    }
    if (!empty($c['ors_key'])) {
        $j = $http('https://api.openrouteservice.org/v2/directions/driving-car?api_key=' . rawurlencode($c['ors_key']) . "&start={$a[1]},{$a[0]}&end={$b[1]},{$b[0]}", null, ['Accept: application/json']);
        $s = $j['features'][0]['properties']['summary'] ?? null;
        if ($s && ($s['distance'] ?? 0) > 0) return [(int)round($s['distance'] / 1000), (int)round(($s['duration'] ?? 0) / 60), 'ors'];
    }
    $j = $http("https://router.project-osrm.org/route/v1/driving/{$a[1]},{$a[0]};{$b[1]},{$b[0]}?overview=false", null, ['Accept: application/json', 'User-Agent: saborvoyage.com']);
    $r0 = $j['routes'][0] ?? null;
    return $r0 && ($r0['distance'] ?? 0) > 0 ? [(int)round($r0['distance'] / 1000), (int)round(($r0['duration'] ?? 0) / 60), 'osrm'] : null;
}
/** Un trajet : kilomètres par la route, minutes, source, hors de Marrakech (oui/non) et délai minimum en minutes. Même calcul pour l'affichage du site et pour la réservation. */
/** Tarif au km selon la ville d'ORIGINE (les prestataires changent d'une ville à l'autre) ; à défaut, le tarif par défaut. */
function rate_for(string $city, array $conf): float { return $conf['cities'][norm_txt($city)]['rate'] ?? $conf['rate']; }
function transfer_info(float $la1, float $ln1, float $la2, float $ln2): array {
    $conf = tarif_conf();
    [$km, $min, $src] = road_km($la1, $ln1, $la2, $ln2);
    $c1 = norm_txt(city_of($la1, $ln1)); $c2 = norm_txt(city_of($la2, $ln2));
    $inter = $c1 === '' || $c2 === '' || $c1 !== $c2;        /* d'une ville X à une ville Y : tarif au km (aéroport↔ville et même ville gardent leurs tranches fixes) */
    /* délai : aéroport de Marrakech ; sinon selon la ville de DÉPART : en ville (même ville, moins de out_km) ou hors de la ville */
    $own = $conf['cities'][$c1] ?? [];
    $lead = near_rak_airport($la1, $ln1) || near_rak_airport($la2, $ln2) ? $conf['lead_air']
          : ($inter || $km >= $conf['out_km'] ? ($own['lead_out'] ?? $conf['lead_out']) : ($own['lead_city'] ?? $conf['lead_city']));
    $spr = special_rule($conf, $la1, $ln1, $la2, $ln2); $sp = $spr ? $spr['price'] : null;
    $lux = lux_fare($conf, $la1, $ln1, $la2, $ln2);
    return ['lux' => $lux ? $lux['c'] : 0, 'lux_n' => $lux ? $lux['n'] : '',   /* supplément hôtel de luxe, par trajet, en plus de n'importe quel tarif */
            'rate' => rate_for(city_of($la1, $ln1), $conf), 'rate_back' => rate_for(city_of($la2, $ln2), $conf), 'km' => $km, 'min' => $min, 'src' => $src, 'out' => $inter, 'lead' => $lead,
            'air' => at_airport($la1, $ln1) || at_airport($la2, $ln2), 'special' => $sp !== null, 'pv' => isset($spr['tmp']) && time() < strtotime($spr['tmp']['until']) ? $spr['tmp']['pv'] : ($spr['pv'] ?? null), 'ov' => isset($spr['tmp']) && time() < strtotime($spr['tmp']['until']),   /* prix propres à chaque véhicule, si la règle en a */   /* trajet à prix spécial : prix fixe, prioritaire sur tout le reste */
            'short' => $sp ?? short_fare($conf, $c1, $inter, $km, near_airport($la1, $ln1) || near_airport($la2, $ln2))];
}
/** Prix d'un trajet, en dirhams entiers. Aéroport↔ville ou même ville : tranches fixes ; d'une ville à une autre (ou au-delà de la dernière tranche) : km × tarif au km entre villes. */
/** Coefficient du véhicule sur le prix au km : réglé dans l'admin, sinon moyenne de (prix du véhicule ÷ prix du premier véhicule) sur toutes les tranches fixes aéroport et ville, arrondie à 0,05. Le premier véhicule de la flotte = 1. */
function vehicle_mult(array $conf, array $fleet, array $tarifs, string $vid): float {
    if (isset($conf['mult'][$vid])) return (float)$conf['mult'][$vid];
    $ref = (string)($fleet[0]['id'] ?? ''); if ($ref === '' || $ref === $vid) return 1.0;
    $sum = 0.0; $n = 0;
    foreach ($tarifs as $bands) foreach ($bands as $b) { $a = (float)($b['p'][$ref] ?? 0); $c = (float)($b['p'][$vid] ?? 0); if ($a > 0 && $c > 0) { $sum += $c / $a; $n++; } }
    return $n ? round($sum / $n * 20) / 20 : 1.0;
}
/** Trajets entre villes : prix au km DÉGRESSIF (7,0 jusqu'à 100 km, 5,5 jusqu'à 200 km, 3,5 au-delà), avec le tarif au km de la ville comme échelle (7,7 = tarif de base). Renvoie des « km équivalents au tarif au km ». */
function km_equiv(float $km): float { $a = min($km, 100); $b = max(0, min($km, 200) - 100); $c = max(0, $km - 200); return ($a * 7.0 + $b * 5.5 + $c * 3.5) / 7.7; }
function transfer_leg_price(array $bands, array $v, int $km, bool $out, float $rate, ?int $short = null, float $mult = 1.0, ?array $cv = null, bool $air = false, float $rate0 = 7.7): int {
    if ($short !== null) return ($cv && $cv['on'] && $short > 0) ? max($short, (int)($air ? $cv['amin'] : $cv['min'])) : $short;   /* court trajet ou trajet spécial : prix fixe, prioritaire sur les tranches ; jamais sous le minimum (0 = véhicule non proposé) */
    if ($cv && $cv['on']) return curve_price($cv, $km, $air, $rate0 > 0 ? $rate / $rate0 : 1.0, (float)($cv['m'][$v['id']] ?? $mult));   /* courbe unique : plus de tranches ni de prix au km */
    usort($bands, fn($a, $b) => $a['km'] <=> $b['km']);
    if (!$out) foreach ($bands as $b0) if ($km <= $b0['km']) return (int)round((float)($b0['p'][$v['id']] ?? 0));
    return (int)round(km_equiv($km) * $rate * $mult);
}
function norm_txt(string $s): string { return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s))); }
function km_between(array $a, array $b): float { return haversine_km([$a['lat'], $a['lng']], [$b['lat'], $b['lng']]) / 1.3; }
function osm_lookup(string $key): ?array {
    // $key = N123 / W45 / R6. Devuelve [lat,lng], [] si OSM no lo conoce, null si no se pudo consultar.
    $hit = q('SELECT lat,lng FROM geo_cache WHERE k=?', [$key])->fetch();
    if ($hit) return [(float)$hit['lat'], (float)$hit['lng']];
    try { $r = http_call('GET', 'https://nominatim.openstreetmap.org/lookup?format=jsonv2&osm_ids=' . rawurlencode($key), null, null); } catch (Throwable $e) { return null; }
    if ($r['code'] !== 200 || !is_array($r['json'])) return null;
    $x = $r['json'][0] ?? null;
    if (!$x || !isset($x['lat'], $x['lon'])) return [];
    q('DELETE FROM geo_cache WHERE k=?', [$key]); q('INSERT INTO geo_cache (k,lat,lng,ts) VALUES (?,?,?,?)', [$key, (float)$x['lat'], (float)$x['lon'], now_utc()]);
    return [(float)$x['lat'], (float)$x['lon']];
}
/** Dossiers où peut se trouver « sabor-private » (même logique que places.php, plus le dossier de l'admin). */
function private_dirs(): array {
    $c = [];
    foreach ([(string)($_SERVER['DOCUMENT_ROOT'] ?? ''), root_dir()] as $root) {
        $root = rtrim($root, '/'); if ($root === '') continue;
        for ($i = 1; $i <= 3; $i++) $c[] = dirname($root, $i) . '/sabor-private';
    }
    $home = getenv('HOME'); if ($home) $c[] = rtrim($home, '/') . '/sabor-private';
    return array_values(array_unique($c));
}
/** Coordonnées d'un lieu Google : base (geo_cache), cache de places.php, sinon Google Place Details avec la clé du serveur. [lat,lng] | [] inconnu | null impossible à vérifier. */
function google_place_lookup(string $pid): ?array {
    $k = 'g:' . $pid;
    try { $hit = q('SELECT lat,lng FROM geo_cache WHERE k=?', [$k])->fetch(); } catch (Throwable $e) { $hit = null; }
    if ($hit) return [(float)$hit['lat'], (float)$hit['lng']];
    $ll = null; $key = trim((string)(cfg()['google_key'] ?? ''), " \t\n\r'\"");
    foreach (private_dirs() as $d) {
        $f = $d . '/cache/' . sha1('d|' . $pid) . '.json';
        if (is_file($f) && ($j = json_decode((string)@file_get_contents($f), true)) && isset($j['lat'], $j['lng'])) { $ll = [(float)$j['lat'], (float)$j['lng']]; break; }
        if ($key === '' && is_file($d . '/config.php')) { $pc = @include $d . '/config.php'; if (is_array($pc)) $key = trim((string)($pc['google_key'] ?? ''), " \t\n\r'\""); }
    }
    if ($ll === null && $key !== '') {
        try { $r = http_call('GET', 'https://places.googleapis.com/v1/places/' . rawurlencode($pid) . '?languageCode=fr', null, null, ['X-Goog-Api-Key: ' . $key, 'X-Goog-FieldMask: location']); } catch (Throwable $e) { return null; }
        if ($r['code'] === 404) return [];
        $loc = is_array($r['json']) ? ($r['json']['location'] ?? null) : null;
        if ($r['code'] !== 200 || !is_array($loc) || !isset($loc['latitude'], $loc['longitude'])) return null;
        $ll = [(float)$loc['latitude'], (float)$loc['longitude']];
    }
    if ($ll === null) return null;
    if (!($ll[0] > 20 && $ll[0] < 37 && $ll[1] > -18 && $ll[1] < 0)) return [];
    try { q('DELETE FROM geo_cache WHERE k=?', [$k]); q('INSERT INTO geo_cache (k,lat,lng,ts) VALUES (?,?,?,?)', [$k, $ll[0], $ll[1], now_utc()]); } catch (Throwable $e) {}
    return $ll;
}
/** Devuelve ['name','city','type','lat','lng','src','alert'=>[...],'note'=>[...]]. Lanza BookingError si el lugar no es creible. */
function resolve_place($p, string $which): array {
    if (!is_array($p)) throw new BookingError('Lieu invalide.');
    $id = s_clean($p['id'] ?? '', 80); $name = s_clean($p['name'] ?? '', 80);
    if ($name === '') throw new BookingError('Lieu invalide.');
    $o = ['id' => $id, 'name' => $name, 'city' => s_clean($p['city'] ?? '', 60), 'type' => s_clean($p['type'] ?? '', 12), 'src' => 'client', 'alert' => [], 'note' => []];
    $cl = [round((float)($p['lat'] ?? 0), 5), round((float)($p['lng'] ?? 0), 5)];
    $base = loc_base();
    $set = function (float $la, float $ln, string $src) use (&$o, $cl) {
        $o['lat'] = $la; $o['lng'] = $ln; $o['src'] = $src;
        if (haversine_km($cl, [$la, $ln]) > 3) $o['note'][] = 'Coordonnées du navigateur ignorées (écart avec la base du serveur)';
    };
    if (isset($base[$id])) { $set($base[$id]['lat'], $base[$id]['lng'], 'base'); $o['city'] = $base[$id]['city']; return $o; }
    if (str_starts_with($id, 'x-')) {
        $d = doc_get('loc', substr($id, 2));
        if ($d && isset($base[$d['ref'] ?? ''])) { $z = $base[$d['ref']]; $set($z['lat'], $z['lng'], 'admin'); $o['city'] = $z['city']; return $o; }
        throw new BookingError('Lieu inconnu : rechargez la page.');
    }
    if (str_starts_with($id, 'g:')) {
        $pid = substr($id, 2);
        if (!preg_match('/^[A-Za-z0-9_-]{8,200}$/', $pid)) throw new BookingError('Adresse non reconnue : sélectionnez-la de nouveau dans la liste.');
        $ll = google_place_lookup($pid);
        if ($ll === []) throw new BookingError('Adresse non reconnue : sélectionnez-la de nouveau dans la liste.');
        if ($ll === null) { // ni le cache de places.php ni Google ne répondent : on accepte le point du navigateur s'il est au Maroc, et l'équipe est prévenue
            $la = $cl[0]; $ln = $cl[1];
            if (!($la > 20 && $la < 37 && $ln > -18 && $ln < 0)) throw new BookingError('Lieu hors du Maroc.');
            $o['lat'] = $la; $o['lng'] = $ln; $o['alert'][] = 'Adresse Google non vérifiée côté serveur : contrôler le lieu sur la carte.'; return $o;
        }
        $set($ll[0], $ll[1], 'google'); return $o;
    }
    if (preg_match('/^o:([NWR])(\d+)$/', $id, $m)) {
        $ll = osm_lookup($m[1] . $m[2]);
        if ($ll === []) throw new BookingError('Adresse non reconnue : sélectionnez-la de nouveau dans la liste.');
        if ($ll === null) { // OSM no responde: se acepta lo del navegador, marcado
            $la = $cl[0]; $ln = $cl[1];
            if (!($la > 20 && $la < 37 && $ln > -18 && $ln < 0)) throw new BookingError('Lieu hors du Maroc.');
            $o['lat'] = $la; $o['lng'] = $ln; $o['alert'][] = 'Adresse OpenStreetMap non vérifiée côté serveur : contrôler le lieu sur la carte.'; return $o;
        }
        $set($ll[0], $ll[1], 'osm'); return $o;
    }
    /* plus d'adresse libre : tout lieu vient du catalogue (coordonnées du serveur), de Google (g:) ou d'OpenStreetMap (o:), vérifiés ci-dessus */
    throw new BookingError('Lieu inconnu : rechargez la page.');
}
function map_link(array $a, array $b): string { return 'https://www.google.com/maps/dir/?api=1&origin=' . $a['lat'] . ',' . $a['lng'] . '&destination=' . $b['lat'] . ',' . $b['lng']; }

/* ---------- Precio y validacion (todo se recalcula aqui; lo del navegador solo se compara) ---------- */
/* ---------- Prix des nuits (doc 'px' de chaque appartement) : jour > saison > prix de base ---------- */
function px_on(array $s, string $d): bool {
    $a = (string)($s['a'] ?? ''); $b = (string)($s['b'] ?? '');
    if ($a === '' || $b === '') return false;
    if (!empty($s['yr'])) { $m = substr($d, 5); $am = substr($a, 5); $bm = substr($b, 5); return $am <= $bm ? ($m >= $am && $m <= $bm) : ($m >= $am || $m <= $bm); }
    return $d >= $a && $d <= $b;
}
/** Hausse qui s'applique à la nuit d (le plus fort pourcentage, sans cumul) : ['pct' => 70, 'n' => 'Été'] ou null. */
function px_surge(array $rules, string $d): ?array {
    $best = 0; $names = [];
    foreach ($rules as $r) {
        if (!is_array($r) || (int)($r['pct'] ?? 0) <= 0 || ($f = (string)($r['from'] ?? '')) !== '' && $d < $f || !px_on($r, $d)) continue;
        $p = (int)$r['pct'];
        if ($p > $best) { $best = $p; $names = []; }
        if ($p === $best) $names[(string)($r['n'] ?? '')] = 1;
    }
    return $best > 0 ? ['pct' => $best, 'n' => implode(' · ', array_keys($names))] : null;
}
/** Prix d'une nuit et sa nature : ['p' => 918.0, 'k' => 'day'|'season'|'surge'|'base', 'pct' => 70, 'n' => motif]. $sg = règles de hausse (logements seulement). */
function px_night_info(?array $doc, float $base, string $d, ?array $sg = null): array {
    $o = (float)($doc['days'][$d] ?? 0);
    if ($o > 0) return ['p' => $o, 'k' => 'day'];
    $ss = $doc['seasons'] ?? [];
    for ($i = count($ss) - 1; $i >= 0; $i--) if (is_array($ss[$i]) && px_on($ss[$i], $d) && (float)($ss[$i]['p'] ?? 0) > 0) return ['p' => (float)$ss[$i]['p'], 'k' => 'season'];
    if ($sg && $base > 0 && ($s = px_surge($sg, $d))) return ['p' => (float)round($base * (100 + $s['pct']) / 100), 'k' => 'surge', 'pct' => $s['pct'], 'n' => $s['n']];
    return ['p' => $base, 'k' => 'base'];
}
function px_night(?array $doc, float $base, string $d, ?array $sg = null): float { return px_night_info($doc, $base, $d, $sg)['p']; }
/** Total en centimes d'un séjour (arrivée incluse, départ exclu) et prix de chaque nuit ; 'why' = motifs des nuits majorées (admin seulement). */
function px_stay(?array $doc, float $base, string $a, string $b, ?array $sg = null): array {
    $c = 0; $L = []; $why = [];
    for ($d = $a, $i = 0; $d < $b && $i < 400; $d = ics_add_days($d, 1), $i++) {
        $x = px_night_info($doc, $base, $d, $sg); $p = (int)round($x['p'] * 100); $c += $p; $L[] = $p;
        if ($x['k'] === 'surge') { $key = $x['pct'] . '|' . $x['n']; $why[$key] = ['pct' => $x['pct'], 'n' => $x['n'], 'nights' => ($why[$key]['nights'] ?? 0) + 1]; }
    }
    return ['total_c' => $c, 'nights_c' => $L, 'why' => array_values($why)];
}

/** Garde-fous sur un trajet : distance et prix doivent être compatibles avec la ligne droite entre les deux points.
 *  reject = on ne crée PAS la réservation (point mal résolu, prix trop bas) ; alerts = réservation créée mais signalée en rouge dans l'admin (« À vérifier », Accueil, Activité). */
function transfer_sanity(array $from, array $to, int $km, int $price, float $rate, float $mult, string $src = ''): array {
    $raw = haversine_km([$from['lat'], $from['lng']], [$to['lat'], $to['lng']]) / 1.3;   /* ligne droite en km */
    $res = ['reject' => null, 'alerts' => []];
    $mal = 'Ce trajet ne peut pas être calculé de façon fiable (' . $from['name'] . ' → ' . $to['name'] . '). Choisissez de nouveau les lieux dans la liste, ou contactez-nous.';
    if ($raw >= 20 && $src !== 'pair' && $km < $raw * 0.85) return ['reject' => $mal, 'alerts' => []];                    /* la route ne peut pas être plus courte que la ligne droite */
    if ($raw >= 20 && $km > $raw * 2.6) $res['alerts'][] = 'Distance par la route (' . $km . ' km) très supérieure à la ligne droite (' . round($raw) . ' km) : vérifier l\'itinéraire.';
    if ($km >= 40) {                                                                                      /* prix plancher : au moins la moitié du tarif au km */
        $floor = km_equiv($km) * $rate * $mult * 0.5;
        if ($price < $floor) return ['reject' => $mal, 'alerts' => []];
        if ($price < km_equiv($km) * $rate * $mult * 0.8) $res['alerts'][] = 'Prix (' . $price . ' MAD) bas pour ' . $km . ' km : vérifier le trajet.';
    }
    return $res;
}
/* horaire d'une excursion dans la langue du client (les deux horaires de la montgolfière sont connus ; sinon le libellé de la fiche) */
function slot_text(array $d, string $l): string {
    $m = ['h1' => ['fr' => 'Au lever du soleil', 'en' => 'At sunrise', 'es' => 'Al amanecer', 'ar' => 'عند شروق الشمس'],
          'h2' => ['fr' => 'Deux heures après le lever du soleil', 'en' => 'Two hours after sunrise', 'es' => 'Dos horas después del amanecer', 'ar' => 'بعد شروق الشمس بساعتين']];
    return $m[$d['slot'] ?? ''][$l] ?? langx('slot')[$d['slot'] ?? ''][$l] ?? (string)($d['slot_label'] ?? '');
}
/* Règle de réservation d'un appartement (champs de l'unité, réglés dans l'admin) :
   lead = jours d'avance minimum (0 = le jour même), cut = heure limite du jour même (1 à 24, 24 = sans limite, heure du Maroc),
   from = premier jour d'arrivée possible, ahead = mois d'avance maximum (0 = sans limite). Sans règle : comme avant, dès aujourd'hui. */
function acc_rule_clean(array $un): array {
    $lead = max(0, min(30, (int)($un['lead'] ?? 0))); $cut = (int)($un['cut'] ?? 24); if ($cut < 1 || $cut > 24) $cut = 24;
    $ahead = max(0, min(24, (int)($un['ahead'] ?? 0))); $from = (string)($un['from'] ?? '');
    if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $from, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) $from = '';
    unset($un['lead'], $un['cut'], $un['from'], $un['ahead']);
    if ($lead) $un['lead'] = $lead; elseif ($cut < 24) $un['cut'] = $cut;
    if ($from !== '') $un['from'] = $from;
    if ($ahead) $un['ahead'] = $ahead;
    return $un;
}
/** Première et dernière date d'arrivée que la règle accepte : ['first' => Y-m-d, 'last' => Y-m-d ou null]. */
function acc_window(array $u, ?DateTimeImmutable $now = null): array {
    $now ??= new DateTimeImmutable('now', new DateTimeZone('Africa/Casablanca'));
    $r = acc_rule_clean($u); $lead = (int)($r['lead'] ?? 0);
    if (!$lead && isset($r['cut']) && (int)$now->format('G') >= $r['cut']) $lead = 1;
    $first = $now->modify("+$lead days")->format('Y-m-d');
    if (isset($r['from']) && $r['from'] > $first) $first = $r['from'];
    return ['first' => $first, 'last' => isset($r['ahead']) ? $now->modify('+' . $r['ahead'] . ' months')->format('Y-m-d') : null];
}
function price_booking(array $in): array {
    $kind = (string)($in['kind'] ?? '');
    $today = today_ma();
    if ($kind === 'acc') {
        $r = null; foreach (doc_all()['acc'] as $x) if ($x['id'] === ($in['item'] ?? '')) $r = $x;
        if (!$r) throw new BookingError('Logement introuvable.', 404);
        $u = null; foreach ($r['units'] ?? [] as $x) if (($x['id'] ?? '') === ($in['unit'] ?? '')) $u = $x;
        if (!$u || (float)($u['p'] ?? 0) <= 0) throw new BookingError('Appartement introuvable.', 404);
        if (svc_paused('ps:acc:' . $r['id'] . ':' . $u['id'])) throw new BookingError('Cet appartement est temporairement indisponible. Écrivez-nous sur WhatsApp.', 409, ['code' => 'off']);
        $a = ok_date($in['a'] ?? ''); $b = ok_date($in['b'] ?? '');
        $n = nights_between($a, $b);
        if ($a < (essai_bypass() ? gmdate('Y-m-d', strtotime($today . ' -3 days')) : $today)) throw new BookingError('La date d\'arrivée est passée.');   // en pruebas se admite una llegada reciente para ensayar el check-out de hoy
        if ($n < 1 || $n > 60) throw new BookingError('Durée de séjour invalide (1 à 60 nuits).');
        $w = acc_window($u);   // règle de l'appartement : avance minimum, date d'ouverture, mois d'avance
        if (!essai_bypass() && ($a < $w['first'] || ($w['last'] !== null && $a > $w['last']))) throw new BookingError('Cette date d\'arrivée n\'est pas ouverte à la réservation en ligne. Écrivez-nous sur WhatsApp.', 400, ['code' => 'lead', 'first' => $w['first'], 'last' => $w['last']]);
        if ($c = acc_clash($r['id'], $u['id'], $a, $b, '', client_ip())) throw new BookingError('Ce logement est déjà réservé du ' . $c['a'] . ' au ' . $c['b'] . '.', 409, ['code' => 'dates']);
        $arr = (string)($in['arr'] ?? '15:00'); if (!preg_match('/^(1[5-9]|2[0-3]):[0-5]\d$|^00:00$/', $arr)) $arr = '15:00';
        $stay = px_stay(doc_get('px', $r['id'] . '--' . $u['id']), (float)$u['p'], $a, $b, sg_rules());
        $stay = flash_stay($stay, (string)$r['id'], (string)$u['id'], $a, null, max(1, min(20, (int)($in['n'] ?? 2))));   // offres flash : nuit par nuit, la meilleure remise
        return ['kind' => 'acc', 'item_id' => $r['id'], 'unit_id' => $u['id'], 'label' => $r['name'] . ' · ' . $u['n'], 'starts' => $a, 'ends' => $b,
                'total_c' => $stay['total_c'], 'details' => ['arr' => $arr, 'checkin' => '15:00', 'checkout' => '11:00', 'nights' => $n, 'unit_price' => round($stay['total_c'] / 100 / $n, 2), 'nightly' => array_map(fn($c) => $c / 100, $stay['nights_c']), 'surge' => $stay['why'], 'flash' => $stay['flash'] ?? [], 'flash_nopromo' => !empty($stay['flash_np']), 'flash_fam' => !empty($stay['flash_fam']), 'flash_perk' => trim((!empty($stay['flash_tr']) ? 'Transfert inclus : aéroport ou gare vers le logement, et retour à l\'aéroport. ' : '') . (!empty($stay['flash_fam']) ? 'Offre réservée aux familles et aux couples mariés.' : '')), 'guests' => max(1, min(20, (int)($in['n'] ?? 2)))]];
    }
    if ($kind === 'exc') {
        $x = null; foreach (doc_all()['exc'] as $e) if ($e['id'] === ($in['item'] ?? '')) $x = $e;
        if (!$x || (float)($x['p'] ?? 0) <= 0) throw new BookingError('Excursion introuvable.', 404);
        if (!empty($x['soldout'])) throw new BookingError('Cette excursion est temporairement complète. De nouvelles places arrivent bientôt.', 409, ['code' => 'soldout']);
        $d = ok_date($in['d'] ?? ''); $n = (int)($in['n'] ?? 0);
        if ($d < $today) throw new BookingError('La date est passée.');
        if (exc_closed($x, $d)) throw new BookingError('Cette sortie n\'est pas proposée ce jour-là. Choisissez une autre date.', 409, ['code' => 'closed']);
        $place = exc_place($x, $d);
        if ($place && $place['k'] === 'none') throw new BookingError('Cette activité n\'est pas proposée ce jour-là. Choisissez une autre date.', 409, ['code' => 'closed']);
        $two = (float)($x['g'] ?? 0) > 0; // deux formules : en groupe (g) ou privée (p, 4 personnes au maximum)
        $mode = $two ? (($in['mode'] ?? '') === 'priv' ? 'priv' : 'grp') : '';
        $max = max(1, min(20, (int)($x['max'] ?? 20)));
        /* privée : 4 personnes au maximum, sauf si la fiche donne son propre maximum (`pmax`) et son propre minimum (`pmin`) */
        if ($mode === 'priv') $max = (int)($x['pmax'] ?? 0) >= 1 ? max(1, min(30, (int)$x['pmax'])) : min($max, 4);
        $min = max(1, min($max, ($mode === 'priv' && (int)($x['pmin'] ?? 0) >= 1) ? (int)$x['pmin'] : (int)($x['min'] ?? 1)));
        if ($n < $min) throw new BookingError('Cette sortie se réserve à partir de ' . $min . ' personnes.', 400, ['code' => 'min']);
        if ($n < 1 || $n > $max) throw new BookingError($max < 20 ? 'Cette activité accepte ' . $max . ' personnes au maximum.' : 'Nombre de personnes invalide.');
        exc_seat_check(exc_left($x, $d, '', (string)(is_array($in['customer'] ?? null) && is_string($in['customer']['email'] ?? null) ? trim($in['customer']['email']) : '')), $n, $min);
        $e = exc_total($x, $today, $mode, $d, $n);
        $det = ['people' => $n, 'mode' => $mode, 'unit_price' => $e['price_c'] / 100, 'list_price' => $e['base_c'] / 100, 'promo_pct' => $e['pct'], 'flash' => $e['flash'] ?? '', 'hotel' => s_clean($in['hotel'] ?? '', 160)];
        if ($place) $det['place'] = ['name' => $place['name'], 'meet' => $place['meet'], 'map' => $place['map'], 'alt' => $place['k'] === 'alt'];
        /* prix fixe : `unit_price` est le prix pour les personnes incluses ; les voyageurs supplémentaires sont comptés à part */
        if ($e['fix']) $det += ['fixed' => true, 'incl' => $e['fix']['incl'], 'extra_n' => $e['fix']['extra_n'], 'extra_price' => $e['fix']['extra_c'] / 100];
        /* horaires proposés par la fiche (ex. montgolfière : lever du soleil / deux heures après) */
        if (!empty($x['slots']) && is_array($x['slots'])) {
            $sl = null; foreach ($x['slots'] as $s) if (($s[0] ?? '') === (string)($in['slot'] ?? '')) $sl = $s;
            if (!$sl) throw new BookingError('Choisissez un horaire.', 400, ['code' => 'slot']);
            $det['slot'] = (string)$sl[0]; $det['slot_label'] = (string)($sl[1] ?? '');
        }
        /* prise en charge = lieu Google ou du catalogue, vérifié par le serveur (jamais d'adresse libre), dans la zone de Marrakech */
        if (($x['pick'] ?? '') === 'geo') {
            $pl = resolve_place($in['pickup'] ?? null, 'from');
            if (haversine_km([31.6295, -7.9811], [$pl['lat'], $pl['lng']]) > 60) throw new BookingError('La prise en charge se fait à Marrakech ou dans ses environs : choisissez l\'adresse de votre hébergement dans la liste.', 400, ['code' => 'place']);
            $det['hotel'] = $pl['name'] . ($pl['city'] !== '' && stripos($pl['name'], $pl['city']) === false ? ', ' . $pl['city'] : '');
            $det['pickup'] = ['id' => $pl['id'], 'name' => $pl['name'], 'city' => $pl['city'], 'lat' => $pl['lat'], 'lng' => $pl['lng'], 'src' => $pl['src'], 'alert' => $pl['alert'], 'map' => 'https://www.google.com/maps/search/?api=1&query=' . $pl['lat'] . ',' . $pl['lng']];
        }
        return ['kind' => 'exc', 'item_id' => $x['id'], 'unit_id' => '', 'label' => $x['n'] . ($mode === 'priv' ? ' · Privée' : ($mode === 'grp' ? ' · En groupe' : '')), 'starts' => $d, 'ends' => $d,
                'total_c' => $e['total_c'], 'details' => $det];
    }
    if ($kind === 'quote') return quo_price_booking($in);   // trajet sur mesure : trajet et prix fixés par l'équipe
    if ($kind === 'chauf') return chauf_price_booking($in);
    if ($kind === 'rent') return rent_price_booking($in);
    if ($kind === 'transfer') {
        $tk = ($in['tkind'] ?? '') === 'city' ? 'city' : 'air';
        if (svc_paused('ps:tf:' . $tk)) throw new BookingError('Ce service est temporairement indisponible. Écrivez-nous sur WhatsApp.', 409, ['code' => 'off']);
        $from = resolve_place($in['from'] ?? null, 'from'); $to = resolve_place($in['to'] ?? null, 'to');
        $d = ok_date($in['d'] ?? ''); $t = ok_time($in['t'] ?? '');
        $ret = ($in['trip'] ?? '') === 'ret';
        $rd = $ret ? ok_date($in['rd'] ?? '') : ''; $rt = $ret ? ok_time($in['rt'] ?? '') : '';
        if ($ret && $rd . $rt <= $d . $t) throw new BookingError('Le retour doit être après l\'aller.');
        $n = (int)($in['n'] ?? 0);
        if ($n < 1 || $n > 8) throw new BookingError('Pour plus de 8 personnes, contactez-nous.', 400, ['code' => 'group']);
        $v = null; foreach (doc_all()['fleet'] as $f) if ($f['id'] === ($in['vehicle'] ?? '')) $v = $f;
        if (!$v || (int)($v['seats'] ?? 0) < $n || (int)($v['min'] ?? 1) > $n) throw new BookingError('Véhicule indisponible pour ce nombre de passagers.');
        $conf = tarif_conf();
        $ti = transfer_info($from['lat'], $from['lng'], $to['lat'], $to['lng']);
        $km = $ti['km']; $dsrc = $ti['src']; $out = $ti['out'];
        /* garde-fou : deux villes différentes de la base ne peuvent pas être à moins de 8 km l'une de l'autre (point mal résolu → prix faux) */
        $known = array_map(fn($b) => norm_txt($b['city']), array_values(loc_base())); $cf = norm_txt($from['city']); $ct = norm_txt($to['city']);
        if ($cf !== $ct && in_array($cf, $known, true) && in_array($ct, $known, true) && $km < 8)
            throw new BookingError('Le lieu de départ et celui d\'arrivée semblent mal placés (' . $from['city'] . ' → ' . $to['city'] . ', ' . $km . ' km). Choisissez-les de nouveau dans la liste.', 400, ['code' => 'place']);
        if ($km > 1500) throw new BookingError('Trajet trop long : contactez-nous.', 400, ['code' => 'far']);
        $lead = $ti['lead'];
        $limit = (new DateTime('now', new DateTimeZone('Africa/Casablanca')))->modify("+$lead minutes")->format('Y-m-d H:i');
        if (!essai_bypass() && $d . ' ' . $t < $limit) throw new BookingError('Réservation en ligne possible au moins ' . lead_label($lead) . ' avant la prise en charge. Pour un départ plus proche, écrivez-nous sur WhatsApp.', 400, ['code' => 'lead', 'lead' => $lead]);
        $bands = doc_get('tarif', $tk)['bands'] ?? [];
        if (!$out && !$bands) $out = true;
        $vm = vehicle_mult($conf, doc_all()['fleet'], [doc_get('tarif', 'air')['bands'] ?? [], doc_get('tarif', 'city')['bands'] ?? []], $v['id']);
        $sh = $ti['short']; if ($ti['special'] && !empty($ti['pv'])) $sh = $ti['pv'][$v['id']] ?? ($ti['ov'] ? 0 : $sh);   /* ov : véhicule non proposé sur ce trajet */   /* trajet spécial avec un prix par véhicule */
        $p = transfer_leg_price($bands, $v, $km, $out, $ti['rate'], $sh, $vm, $conf['curve'], $ti['air'], $conf['rate']);
        $pb = transfer_leg_price($bands, $v, $km, $out, $ti['rate_back'], $sh, $vm, $conf['curve'], $ti['air'], $conf['rate']); /* retour : l'origine est l'autre ville */
        if ($p <= 0) throw new BookingError('Ce véhicule n\'est pas proposé sur ce trajet.');
        $san = $ti['special'] ? ['reject' => null, 'alerts' => []] : transfer_sanity($from, $to, $km, $p, $ti['rate'], $vm, (string)$ti['src']);   /* prix fixé à la main dans l'admin : pas de contrôle au km */
        if ($san['reject']) throw new BookingError($san['reject'], 400, ['code' => 'place']);
        $from['alert'] = array_merge($from['alert'], $san['alerts']);
        $lux = (int)$ti['lux'];   /* supplément hôtel de luxe : ajouté après les contrôles de prix, une fois par trajet (donc deux fois pour un aller-retour) */
        $one = (int)round(($p + $lux) * 100); $back = (int)round(($pb + $lux) * 100); $fo2 = null;
        [$one, $fo1] = flash_total('trf', (string)$v['id'], $d, $one);                   // offre flash : chaque trajet à sa date
        if ($ret) [$back, $fo2] = flash_total('trf', (string)$v['id'], $rd, $back);
        return ['kind' => 'transfer', 'item_id' => $v['id'], 'unit_id' => '', 'label' => $from['name'] . ' → ' . $to['name'] . ($ret ? ' (aller-retour)' : ''), 'starts' => $d, 'ends' => $ret ? $rd : $d,
                'total_c' => $one + ($ret ? $back : 0),
                'details' => ['tkind' => $tk, 'from' => ['name' => $from['name'], 'city' => $from['city'], 'lat' => $from['lat'], 'lng' => $from['lng'], 'src' => $from['src']], 'to' => ['name' => $to['name'], 'city' => $to['city'], 'lat' => $to['lat'], 'lng' => $to['lng'], 'src' => $to['src']], 'date' => $d, 'time' => $t, 'trip' => $ret ? 'ret' : 'one', 'rdate' => $rd, 'rtime' => $rt, 'passengers' => $n,
                              'alerts' => array_merge($from['alert'], $to['alert']), 'notes' => array_merge($from['note'], $to['note']), 'map' => map_link($from, $to),
                              'vehicle' => $v['id'], 'vehicle_label' => $v['n'], 'flight' => s_clean($in['flight'] ?? '', 20), 'child_seats' => max(0, min(4, (int)($in['seat'] ?? 0))), 'flash' => array_values(array_filter([$fo1['id'] ?? '', $fo2['id'] ?? ''])), 'km' => $km, 'km_src' => $dsrc, 'one_way_c' => $one, 'back_c' => $back] + ($lux > 0 ? ['lux_c' => $lux * 100, 'lux_n' => (string)$ti['lux_n']] : [])];
    }
    throw new BookingError('Type de réservation inconnu.');
}

/** Fechas ocupadas: calendario (Airbnb, Booking, manual, web) + reservas web pagadas o en curso de pago. */
function acc_clash(string $acc, string $unit, string $a, string $b, string $exceptRef, string $ignoreIp = ''): ?array {
    try { ical_sync_unit($acc . '--' . $unit, 180); } catch (Throwable $e) {} // fechas de Airbnb/Booking al dia (max. 3 min) antes de aceptar la reserva
    $cal = doc_get('cal', $acc . '--' . $unit)['blocks'] ?? [];
    foreach ($cal as $k) if (($k['t'] ?? '') !== $exceptRef && $k['a'] < $b && $a < $k['b']) return $k;
    $hold = gmdate('Y-m-d H:i:s', time() - 60 * (int)pay_cfg()['hold_minutes']);
    $r = q("SELECT ref, starts_on a, ends_on b FROM bookings WHERE kind='acc' AND item_id=? AND unit_id=? AND ref<>? AND is_test=0 AND starts_on<? AND ?<ends_on AND (status='paid' OR (status='pending' AND created_at>? AND ip<>?)) LIMIT 1",
           [$acc, $unit, $exceptRef, $b, $a, $hold, $ignoreIp])->fetch();
    return $r ?: null;
}

/** ¿Otra reserva más antigua (id menor), pagada o con pago en curso, ocupa ya esas fechas? Se llama justo después de insertar la propia: de dos clientes simultáneos solo uno puede ganar. */
function acc_race_lost(array $b): bool {
    $hold = gmdate('Y-m-d H:i:s', time() - 60 * (int)pay_cfg()['hold_minutes']);
    return (bool)q("SELECT 1 FROM bookings WHERE kind='acc' AND item_id=? AND unit_id=? AND id<? AND is_test=0 AND starts_on<? AND ?<ends_on AND (status='paid' OR (status='pending' AND created_at>?)) LIMIT 1",
        [$b['item_id'], $b['unit_id'], $b['id'], $b['ends_on'], $b['starts_on'], $hold])->fetch();
}

/* ---------- Creacion ---------- */
function booking_create(array $in, ?array $essaiBy = null): array {   // $essaiBy: propietario que crea un ENSAYO desde /essais (sin anti-bots ni plazos; nunca desde la web pública)
    ensure_booking_schema();
    if ($essaiBy === null && essai_env() && !essai_key_ok((string)($in['essai_key'] ?? ''))) throw new BookingError('Site de test : code d\'accès requis.', 403, ['code' => 'essai_key']);   // la web de pruebas solo reserva con el PIN del equipo
    $pc = pay_cfg(); if ($essaiBy !== null || essai_env()) essai_bypass(true);   // entorno de pruebas: sin plazos mínimos, para ensayar el mismo día
    if ($pc['gateway'] === 'none' && $essaiBy === null) throw new BookingError('Le paiement en ligne n\'est pas encore ouvert.', 503, ['code' => 'closed']);
    $ip = client_ip();
    // anti-bots ligero: campo trampa que una persona no ve y tiempo minimo entre abrir el formulario y enviarlo
    if ($essaiBy === null && !essai_env() && (!empty($in['website']) || !isset($in['el']) || (int)$in['el'] < (int)$pc['min_form_ms'])) throw new BookingError('Réessayez dans un instant.', 429);
    if ($essaiBy === null && !essai_env() && (int)q('SELECT COUNT(*) c FROM bookings WHERE ip=? AND created_at>?', [$ip, gmdate('Y-m-d H:i:s', time() - 3600)])->fetch()['c'] >= (int)$pc['ip_hourly'])
        throw new BookingError('Trop de demandes, réessayez plus tard.', 429);
    $c = is_array($in['customer'] ?? null) ? $in['customer'] : [];
    $name = s_clean($c['name'] ?? '', 120); $mail = s_clean($c['email'] ?? '', 160); $tel = s_clean($c['phone'] ?? '', 40);
    if (mb_strlen($name) < 2) throw new BookingError('Indiquez votre nom.');
    if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) throw new BookingError('Vérifiez l\'adresse e-mail.');
    if (strlen(preg_replace('/\D/', '', $tel)) < 6) throw new BookingError('Indiquez un numéro de téléphone.');
    if (empty($in['accepted'])) throw new BookingError('Il faut accepter les conditions générales de vente.');
    /* metodo elegido: validado aqui; un metodo apagado o sin proveedor se rechaza (nunca cae en silencio a otro) */
    $meth = (string)($in['method'] ?? 'card'); if ($meth === '') $meth = 'card';
    if ($essaiBy !== null) $meth = 'card';
    if ($essaiBy === null && !in_array($meth, pay_methods_available(), true)) throw new BookingError('Ce moyen de paiement n\'est pas disponible. Choisissez la carte bancaire.', 422, ['code' => 'method']);
    $mode = ($in['pay'] ?? '') === 'dep' ? 'dep' : 'full';
    try { $p = price_booking($in); } finally { essai_bypass(false); }
    $p['details']['pay_method'] = $meth;
    if (!empty($p['details']['quote'])) { $mode = 'full'; $in['promo'] = ''; }   // lien sur mesure : tout se règle en ligne, sans code promo
    /* offre flash non cumulable : aucun code promo, partenaire compris ; offre réservée aux familles : la case doit avoir été cochée */
    if ($essaiBy === null && !empty($p['details']['flash_nopromo']) && ($pc0 = promo_norm($in['promo'] ?? '')) !== '' && !essai_is_code($pc0))
        throw new BookingError('Cette offre n\'est pas cumulable avec les codes promo.', 422, ['code' => 'promo_flash']);
    if (!empty($p['details']['flash_fam'])) {
        if ($essaiBy === null && empty($in['fam_ok'])) throw new BookingError('Cochez la mention réservée aux familles et aux couples mariés pour continuer.', 422, ['code' => 'fam']);
        $p['details']['fam_ok'] = $essaiBy === null ? 1 : 0;
    }
    /* location de voitures : conditions propres, acceptées à part ; la réservation garde la version, la langue et l'heure (l'IP est déjà sur la réservation) */
    if ($p['kind'] === 'rent' && $essaiBy === null) $p['details'] += rent_terms_accept($in, site_lang(is_string($in['lang'] ?? null) ? $in['lang'] : ''));
    /* Codigo promocional: se valida y se calcula en el servidor; el precio que se cobra ya lleva la rebaja */
    $promo = null; $disc = 0; $pcode = promo_norm($in['promo'] ?? ''); $essai = false;
    if ($essaiBy !== null) { $essai = true; $pcode = ''; $p['details'] += ['test_demo' => 1, 'app_demo' => 1, 'test_by' => (string)($essaiBy['username'] ?? '')]; if (!str_starts_with($name, 'TEST')) $name = 'TEST · ' . $name; }
    /* entorno de pruebas: TODA reserva de la web es un ensayo, con o sin código */
    elseif (essai_env() || ($pcode !== '' && essai_is_code($pcode))) { essai_gate(); $essai = true; $p['details'] += ['test_demo' => 1, 'app_demo' => 1, 'test_web' => 1]; if (!str_starts_with($name, 'TEST')) $name = 'TEST · ' . $name; }   // código de ensayo: solo con el modo ensayo abierto por un propietario
    elseif ($pcode !== '') {
        // la même personne qui réessaie après un paiement abandonné ou refusé retrouve son code : on libère la retenue de ses essais encore en attente
        try { promo_ensure(); foreach (q("SELECT ref FROM bookings WHERE status='pending' AND promo_code=? AND LOWER(email)=?", [$pcode, mb_strtolower($mail)])->fetchAll() as $old) promo_release($old['ref']); } catch (Throwable $e) {}
        [$promo, $disc] = promo_validate($pcode, $p['kind'], $mail, $p['total_c'], '', $mode, (string)$p['item_id']);
        $p['details']['promo'] = ['code' => $pcode, 'before_c' => $p['total_c'], 'disc_c' => $disc];
        $p['total_c'] -= $disc;
    }
    if (isset($in['expect']) && (int)round((float)$in['expect'] * 100) !== $p['total_c'])
        throw new BookingError('Le prix a changé.', 409, ['code' => 'price', 'total' => $p['total_c'] / 100]);
    if ($p['kind'] === 'acc' && !$essai) {
        $hold = gmdate('Y-m-d H:i:s', time() - 60 * (int)$pc['hold_minutes']);
        // un nuevo intento de la misma persona sobre el mismo apartamento sustituye al anterior sin pagar
        q("UPDATE bookings SET status='expired', note='Remplacée par un nouvel essai', updated_at=? WHERE kind='acc' AND status='pending' AND ip=? AND item_id=? AND unit_id=? AND created_at>?", [now_utc(), $ip, $p['item_id'], $p['unit_id'], $hold]);
        if ((int)q("SELECT COUNT(*) c FROM bookings WHERE kind='acc' AND status='pending' AND ip=? AND created_at>?", [$ip, $hold])->fetch()['c'] >= (int)$pc['ip_pending_acc'])
            throw new BookingError('Vous avez déjà des réservations en attente de paiement. Terminez-les ou patientez quelques minutes.', 429);
    }
    if ($p['kind'] === 'exc' && !$essai && exc_cap((array)doc_get('exc', (string)$p['item_id']))) q("UPDATE bookings SET status='expired', note='Remplacée par un nouvel essai', updated_at=? WHERE kind='exc' AND status='pending' AND LOWER(email)=? AND item_id=? AND starts_on=?", [now_utc(), mb_strtolower($mail), $p['item_id'], $p['starts']]);   // le même client qui recommence ne retient pas deux fois ses places
    if (!empty($p['details']['quote']) && !$essai) q("UPDATE bookings SET status='expired', note='Remplacée par un nouvel essai', updated_at=? WHERE item_id=? AND status='pending'", [now_utc(), $p['item_id']]);   // un lien sur mesure n'a qu'un paiement ouvert à la fois
    if ($p['kind'] === 'rent' && !$essai) q("UPDATE bookings SET status='expired', note='Remplacée par un nouvel essai', updated_at=? WHERE kind='rent' AND status='pending' AND LOWER(email)=? AND item_id=?", [now_utc(), mb_strtolower($mail), $p['item_id']]);   // un client qui recommence ne retient pas deux voitures
    $due = $mode === 'dep' ? (int)round($p['total_c'] * (int)$pc['deposit_pct'] / 100) : $p['total_c'];
    if (isset($in['expect_due']) && (int)round((float)$in['expect_due'] * 100) !== $due)
        throw new BookingError('Le montant à payer a changé.', 409, ['code' => 'price', 'total' => $p['total_c'] / 100]);
    $cur = 'MAD'; $charge = $due; // tout est déjà en dirhams : on débite exactement le prix affiché
    $lang = booking_lang($in);
    $ref = new_ref($p['kind']);
    if ($essai) return essai_web_finish($p, $mode, $due, $name, $mail, $tel, $lang, $ref, $ip);
    if ($promo) promo_reserve($promo, $ref);   // atomico: si otra reserva lo retuvo antes, falla aqui, antes de crear nada
    try {
    q('INSERT INTO bookings (ref,kind,status,pay_mode,currency,total_c,due_c,charge_currency,charge_c,customer_name,email,phone,lang,item_id,unit_id,item_label,starts_on,ends_on,details,gateway,note,ip,created_at,updated_at)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, $p['kind'], 'pending', $mode, 'MAD', $p['total_c'], $due, $cur, $charge, $name, $mail, $tel, $lang, $p['item_id'], $p['unit_id'], mb_substr($p['label'], 0, 200), $p['starts'], $p['ends'],
       json_encode($p['details'], JSON_UNESCAPED_UNICODE), $pc['gateway'], '', $ip, now_utc(), now_utc()]);
    if ($promo) q('UPDATE bookings SET promo_code=?, promo_c=? WHERE ref=?', [$pcode, $disc, $ref]);
    if (gw_is_test()) q('UPDATE bookings SET is_test=1 WHERE ref=?', [$ref]);   // claves de TEST de Payzone: nace marcada como prueba
    } catch (Throwable $e) { if ($promo) promo_release($ref); throw $e; }
    /* deux clients au même instant sur le même logement : la réservation la plus récente (id plus grand) laisse les dates, avant tout paiement */
    if ($p['kind'] === 'acc') {
        $me = booking_get($ref);
        if ($me && acc_race_lost($me)) {
            q("UPDATE bookings SET status='expired', note='Dates prises au même moment', updated_at=? WHERE ref=?", [now_utc(), $ref]); if ($promo) promo_release($ref);
            throw new BookingError('Ce logement vient d\'être réservé par quelqu\'un d\'autre sur ces dates.', 409, ['code' => 'dates']);
        }
    }
    /* deux clients au même instant : celui dont la réservation est la plus récente laisse la place */
    if ($p['kind'] === 'exc') {
        $xs = doc_get('exc', (string)$p['item_id']); $me = booking_get($ref);
        try { if ($xs && $me) exc_seat_check(exc_left(['id' => $p['item_id']] + $xs, $p['starts'], $ref, '', (int)$me['id']), (int)$p['details']['people']); }
        catch (BookingError $e) { q("UPDATE bookings SET status='expired', note='Places prises au même moment', updated_at=? WHERE ref=?", [now_utc(), $ref]); if ($promo) promo_release($ref); throw $e; }
    }
    if ($p['kind'] === 'rent' && ($me = booking_get($ref)) && !rent_free((string)$p['item_id'], $p['details']['date'] . ' ' . $p['details']['time'], $p['details']['rdate'] . ' ' . $p['details']['rtime'], $ref, (int)$me['id'])) {
        q("UPDATE bookings SET status='expired', note='Dernière voiture prise au même moment', updated_at=? WHERE ref=?", [now_utc(), $ref]); if ($promo) promo_release($ref); throw rent_full_error();
    }
    stats_link_booking($ref, $in);
    if (function_exists('ads_tag_booking')) ads_tag_booking($ref, $in);   // campagne publicitaire d'où vient la visite (code connu uniquement)
    $b = booking_get($ref);
    try { ensure_bureau_schema(); booking_code_assign($b); } catch (Throwable $e) {}
    audit('reservation_creee', null, 'booking', $ref, B_KIND[$p['kind']] . ' · ' . money($p['total_c']) . ' · à payer en ligne ' . money($due) . ($mode === 'dep' ? ' (acompte)' : '') . ' · ' . $name . ($promo ? ' · code ' . promo_show($pcode) . ' −' . money($disc) : ''));
    try {
        $g = gw_create($b);
    } catch (Throwable $e) {
        $why = get_class($e) . ' : ' . $e->getMessage() . ' [' . basename($e->getFile()) . ':' . $e->getLine() . ']' . gw_diag();   // motif exact, sans aucune clé
        error_log('[saborvoyage] passerelle : ' . $why);
        q("UPDATE bookings SET status='failed', note=?, updated_at=? WHERE id=?", ['Erreur passerelle : ' . mb_substr($why, 0, 300), now_utc(), $b['id']]);
        audit('passerelle_erreur', null, 'booking', $ref, mb_substr($why, 0, 500));
        promo_release($ref);
        throw new BookingError('Le service de paiement ne répond pas. Réessayez dans un instant.', 502, ['code' => 'gateway']);
    }
    book_add_token($b, $g);
    return ['ref' => $ref, 'k' => book_k($ref), 'pay_url' => $g['url'], 'test' => $pc['gateway'] === 'sandbox'];
}

function book_add_token(array $b, array $g): void {
    q('INSERT INTO pay_tokens (booking_id,gateway,token,ctoken,created_at) VALUES (?,?,?,?,?)', [$b['id'], pay_cfg()['gateway'], (string)($g['token'] ?? ''), (string)($g['ctoken'] ?? ''), now_utc()]);
    q('UPDATE bookings SET gw_token=?, gw_ctoken=?, updated_at=? WHERE id=?', [(string)($g['token'] ?? ''), (string)($g['ctoken'] ?? ''), now_utc(), $b['id']]);
}
function booking_by_token(string $tok): ?array {
    if ($tok === '') return null;
    $r = q('SELECT b.* FROM bookings b JOIN pay_tokens t ON t.booking_id=b.id WHERE t.token=? LIMIT 1', [$tok])->fetch() ?: q('SELECT * FROM bookings WHERE gw_token=?', [$tok])->fetch();
    if (!$r) return null;
    $r['d'] = json_decode((string)$r['details'], true) ?: [];
    return $r;
}
function booking_get(string $ref): ?array {
    $b = q('SELECT * FROM bookings WHERE ref=?', [$ref])->fetch();
    if (!$b) return null;
    $b['d'] = json_decode((string)$b['details'], true) ?: [];
    return $b;
}
/* ---------- Solde encaissé sur place (espèces, TPE, virement) ----------
   Une seule porte pour l'administration, l'application et la validation d'un service : la règle est ici, sur le serveur. */
require_once __DIR__ . '/third.php';
const B_COLLECT = ['cash' => 'Espèces', 'card' => 'Carte (TPE)', 'transfer' => 'Virement'];
function ensure_collect_columns(): void {
    static $ok = false; if ($ok) return; $ok = true;
    try { db()->query('SELECT balance_how FROM bookings LIMIT 1'); } catch (Throwable $e) {
        foreach (['balance_how VARCHAR(10) NULL', 'balance_by VARCHAR(80) NULL'] as $c) { try { db()->exec('ALTER TABLE bookings ADD COLUMN ' . $c); } catch (Throwable $e2) {} }
    }
}
/** Marque le reste d'une réservation comme encaissé sur place. $by : ['id','username','name'] de la personne de la direction. $note : précision pour l'historique.
    Retourne ['ok' => message] ou ['err' => message]. N'encaisse jamais deux fois (UPDATE conditionnel). */
function booking_collect(array $b, string $how, array $by, string $note = '', bool $bill = true): array {
    if (!isset(B_COLLECT[$how])) return ['err' => 'Choisissez le mode d\'encaissement.'];
    ensure_collect_columns(); $now = now_utc(); $rest = max(0, (int)$b['total_c'] - (int)$b['paid_c']);
    $who = mb_substr((string)(($by['name'] ?? '') ?: ($by['username'] ?? '')), 0, 80);
    $n = q("UPDATE bookings SET balance_paid_at=?, balance_how=?, balance_by=?, updated_at=? WHERE id=? AND status='paid' AND balance_paid_at IS NULL AND paid_c<total_c", [$now, $how, $who, $now, $b['id']])->rowCount();
    if (!$n) return ['err' => 'Rien à encaisser : le solde est déjà marqué comme encaissé.'];
    audit('solde_encaisse', ['id' => $by['id'] ?? null, 'username' => (string)($by['username'] ?? '')], 'booking', (string)$b['ref'], money($rest, (string)($b['currency'] ?: 'MAD')) . ' encaissés sur place · ' . B_COLLECT[$how] . ($note !== '' ? ' · ' . $note : ''));
    $ok = 'Solde marqué comme encaissé.';
    if ($bill) try { ensure_bureau_schema(); invoice_after_payment(booking_get((string)$b['ref']), 'balance'); $ok .= ' La facture de solde est émise et envoyée au client.'; } catch (Throwable $e) { $ok .= ' La facture de solde n\'a pas pu être émise : voir Bureaucratie.'; }
    if (function_exists('app_rev_bump')) app_rev_bump();
    return ['ok' => $ok];
}
/** Les DEUX comptes de l'argent, toujours séparés (30-dic, demande de Mohamed) :
    - Payzone : ce qui est passé par la passerelle (gateway = payzone), net des remboursements, daté par paid_at. C'est ce qui doit coller avec le relevé Payzone.
    - Hors Payzone : tout le reste, c'est-à-dire les soldes encaissés sur place (espèces, TPE, virement), datés par balance_paid_at, plus tout paiement en ligne d'une autre passerelle.
    Un solde gardé par un tiers (balance_how = third) n'est jamais entré chez nous : dans aucun des deux comptes.
    Les réservations externes (Airbnb, Booking, iCal) ne portent aucun montant ici : elles ne comptent dans aucun des deux comptes.
    $kind : '' ou acc|exc|transfer. $test : true compte aussi les réservations TEST. Montants en centimes. */
function money_split(string $from, string $to, string $kind = '', bool $test = false): array {
    ensure_collect_columns();
    $sb = $test ? '' : ' AND ' . SV_SQL_REAL; $kw = $kind !== '' ? ' AND kind=?' : ''; $kp = $kind !== '' ? [$kind] : [];
    $pzc = essai_env() ? "gateway IN ('payzone','sandbox')" : "gateway='payzone'";   // en essai, la passerelle simulée joue le rôle de Payzone
    $d = fn(string $col) => "SUBSTR($col,1,10) BETWEEN ? AND ?";
    $pz = (int)q("SELECT COALESCE(SUM(paid_c-refunded_c),0) FROM bookings WHERE paid_c>0 AND $pzc AND " . $d('paid_at') . "$sb$kw", [$from, $to, ...$kp])->fetch(PDO::FETCH_NUM)[0];
    $oth = (int)q("SELECT COALESCE(SUM(paid_c-refunded_c),0) FROM bookings WHERE paid_c>0 AND NOT ($pzc) AND gateway<>'manual' AND " . $d('paid_at') . "$sb$kw", [$from, $to, ...$kp])->fetch(PDO::FETCH_NUM)[0];
    $hand = array_fill_keys(array_keys(B_COLLECT), 0); $handN = 0;
    foreach (q("SELECT balance_how h, COUNT(*) n, COALESCE(SUM(total_c-paid_c),0) s FROM bookings WHERE status='paid' AND balance_paid_at IS NOT NULL AND COALESCE(balance_how,'')<>'third' AND gateway<>'manual' AND total_c>paid_c AND " . $d('balance_paid_at') . "$sb$kw GROUP BY balance_how", [$from, $to, ...$kp])->fetchAll() as $r) {
        $h = isset(B_COLLECT[$r['h']]) ? $r['h'] : 'cash'; $hand[$h] += (int)$r['s']; $handN += (int)$r['n'];
    }
    // TROISIÈME compte, à part (31-déc, demande de Mohamed) : les réservations externes (gateway « manual », saisies par l'équipe) ne passent jamais par Payzone.
    // Elles ne se mélangent ni à Payzone ni à « hors Payzone » ; elles restent toutes dans les registres, les exports et les factures.
    $xs = q("SELECT COUNT(*) n, COALESCE(SUM(total_c),0) s FROM bookings WHERE gateway='manual' AND status='paid' AND " . $d('created_at') . "$sb$kw", [$from, $to, ...$kp])->fetch();
    $xc = q("SELECT COUNT(*) n, COALESCE(SUM(total_c-paid_c),0) s FROM bookings WHERE gateway='manual' AND status='paid' AND balance_paid_at IS NOT NULL AND COALESCE(balance_how,'')<>'third' AND total_c>paid_c AND " . $d('balance_paid_at') . "$sb$kw", [$from, $to, ...$kp])->fetch();
    $xp = q("SELECT COUNT(*) n, COALESCE(SUM(total_c-paid_c),0) s FROM bookings WHERE gateway='manual' AND status='paid' AND balance_paid_at IS NULL AND total_c>paid_c$sb$kw", $kp)->fetch();
    $ext = ['sold_n' => (int)$xs['n'], 'sold' => (int)$xs['s'], 'collected_n' => (int)$xc['n'], 'collected' => (int)$xc['s'], 'pending_n' => (int)$xp['n'], 'pending' => (int)$xp['s']];
    return ['payzone' => $pz, 'other_online' => $oth, 'hand' => $hand, 'hand_total' => array_sum($hand), 'hand_n' => $handN, 'outside' => $oth + array_sum($hand), 'ext' => $ext];
}
/** Ce que les chauffeurs ont déclaré à la dernière étape de leur service (espèces, TPE, ou « le client n'a pas payé »), par réservation :
    [ref => [[who, cat, amount, cur, at, status (run|sent|back|ok), body, ev], …]]. Lu tel quel dans le dossier du service : rien n'est recopié ailleurs. */
function booking_declared(array $refs): array {
    $refs = array_values(array_unique(array_filter($refs, fn($r) => is_string($r) && preg_match('/^SV-[A-Z0-9]{7}$/', $r)))); $o = [];
    if (!$refs || !function_exists('ensure_task_schema')) return $o;
    ensure_task_schema();
    foreach (array_chunk($refs, 300) as $ch) foreach (q("SELECT r.ev, r.by_name, r.cat, r.amount, r.cur, r.body, r.created_at, t.status FROM app_rec r JOIN app_task t ON t.ev=r.ev WHERE r.kind='pay' AND r.cat IN ('cash','card','unpaid') AND SUBSTR(r.ev,1,10) IN (" . implode(',', array_fill(0, count($ch), '?')) . ') ORDER BY r.id', $ch)->fetchAll() as $r)
        $o[substr((string)$r['ev'], 0, 10)][] = ['who' => (string)$r['by_name'], 'cat' => (string)$r['cat'], 'amount' => $r['amount'] === null ? null : (int)$r['amount'], 'cur' => (string)($r['cur'] ?: 'MAD'), 'at' => (string)$r['created_at'], 'status' => (string)$r['status'], 'body' => (string)$r['body'], 'ev' => (string)$r['ev']];
    return $o;
}
/** À la validation d'un service par la direction : si le chauffeur a déclaré avoir encaissé tout le reste (espèces ou TPE), la réservation passe « solde encaissé » sans second geste. */
function booking_collect_from_task(string $ref, array $by): void {
    if (!preg_match('/^SV-[A-Z0-9]{7}$/', $ref)) return;
    $b = booking_get($ref); if (!$b || $b['status'] !== 'paid' || !empty($b['balance_paid_at'])) return;
    $rest = (int)$b['total_c'] - (int)$b['paid_c']; if ($rest <= 0) return;
    $rows = q("SELECT r.cat, r.amount, r.by_name FROM app_rec r JOIN app_task t ON t.ev=r.ev WHERE r.kind='pay' AND r.cat IN ('cash','card') AND t.status='ok' AND (r.ev=? OR r.ev LIKE ?) ORDER BY r.id", [$ref, $ref . '-%'])->fetchAll();
    $got = 0; $how = ''; $drv = '';
    foreach ($rows as $r) { $got += (int)$r['amount']; $how = (string)$r['cat']; $drv = (string)$r['by_name']; }
    if ($got < $rest) return;   // encaissement partiel ou « n'a pas payé » : la direction tranche à la main
    booking_collect($b, $how, $by, 'déclaré par ' . ($drv !== '' ? $drv : 'le chauffeur') . ', validé au suivi');
}

function booking_view_status(array $b): string {
    if ($b['status'] === 'pending' && strtotime($b['created_at'] . ' UTC') < time() - 60 * (int)pay_cfg()['expire_minutes']) return 'expired';
    return $b['status'];
}

/** Nuevo intento de pago. Antes de abrir otro se comprueba si el anterior se cobro; los intentos anteriores siguen vigilados. */
function booking_retry(array $b): array {
    $st = booking_reconcile($b);
    $b = booking_get($b['ref']);
    if ($st === 'paid') throw new BookingError('Cette réservation est déjà payée.', 409, ['code' => 'paid']);
    if (!in_array(booking_view_status($b), ['pending', 'failed', 'expired'], true)) throw new BookingError('Cette réservation n\'attend plus de paiement.', 409);
    $wait = (int)pay_cfg()['retry_wait_minutes'];
    $last = q('SELECT token, created_at FROM pay_tokens WHERE booking_id=? ORDER BY id DESC LIMIT 1', [$b['id']])->fetch();
    if ($last && strtotime($last['created_at'] . ' UTC') > time() - 60 * $wait) {
        $bb = $b; $bb['gw_token'] = $last['token']; $r = gw_status($bb);
        if ($r === null || empty($r['final'])) throw new BookingError("Un paiement est peut-être en cours. Patientez $wait minutes avant de réessayer, ou écrivez-nous : nous vérifions pour vous.", 409, ['code' => 'wait']);
    }
    if ($b['kind'] === 'acc' && acc_clash($b['item_id'], $b['unit_id'], $b['starts_on'], $b['ends_on'], $b['ref'])) throw new BookingError('Ces dates ne sont plus disponibles.', 409, ['code' => 'dates']);
    if ($b['kind'] === 'exc' && ($xs = doc_get('exc', (string)$b['item_id']))) exc_seat_check(exc_left(['id' => $b['item_id']] + $xs, (string)$b['starts_on'], (string)$b['ref']), (int)($b['d']['people'] ?? 1));
    if (!empty($b['promo_code']) && promo_is_att($b['kind'], (string)$b['item_id'])) throw new BookingError('Les codes promo ne s\'appliquent pas à cette fiche. Faites une nouvelle réservation.', 409, ['code' => 'promo_att']);
    if (!empty($b['promo_code'])) { // la remise reste liee a cette reserva : on retient de nouveau le code, ou on refuse si quelqu'un d'autre l'a pris entre-temps
        $pr = promo_find($b['promo_code'], $b['ref']);
        if (!$pr) throw new BookingError('Le code promotionnel de cette réservation n\'est plus disponible. Faites une nouvelle réservation.', 409, ['code' => 'promo']);
        if ((int)$pr['full_only'] && $b['pay_mode'] === 'dep') throw new BookingError('Ce code n\'est valable que si vous payez la totalité maintenant. Faites une nouvelle réservation.', 409, ['code' => 'promo_full']);
        promo_reserve($pr, $b['ref']);
    }
    $g = gw_create($b);
    q("UPDATE bookings SET status='pending', updated_at=? WHERE id=? AND status<>'paid'", [now_utc(), $b['id']]);
    book_add_token($b, $g);
    audit('paiement_nouvel_essai', null, 'booking', $b['ref'], 'Nouvel essai ouvert ; les essais précédents restent surveillés');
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
        if ($n) { audit('paiement_refuse', null, 'booking', $ref, 'Code ' . ($r['code'] ?? '?')); stats_server_event($b, 'pf'); }
        return 'failed';
    }
    // importe y moneda tienen que coincidir exactamente con lo que se pidio
    if ((int)$r['amount_c'] !== (int)$b['charge_c'] || strtoupper((string)$r['currency']) !== strtoupper($b['charge_currency'])) {
        q('UPDATE bookings SET note=?, updated_at=? WHERE id=?', ['ANOMALIE : montant reçu ' . number_format((int)($r['amount_c'] ?? 0) / 100, 2, ',', ' ') . ' ' . ($r['currency'] ?? '') . ' au lieu de ' . number_format((int)$b['charge_c'] / 100, 2, ',', ' ') . ' ' . $b['charge_currency'] . '. Vérifier dans Payzone.', now_utc(), $b['id']]);
        audit('paiement_anomalie', null, 'booking', $ref, 'Montant ou devise différents de ceux demandés. Réservation NON confirmée.');
        notify_manager($b, 'ANOMALIE de paiement', 'Un paiement a été signalé pour ' . $ref . ' mais le montant ne correspond pas. Réservation non confirmée : vérifiez dans l\'espace Payzone.');
        return $b['status'];
    }
    $n = q("UPDATE bookings SET status='paid', paid_c=due_c, paid_at=?, gw_tx=?, updated_at=? WHERE id=? AND status IN ('pending','failed','expired')", [now_utc(), mb_substr((string)($r['tx'] ?? ''), 0, 80), now_utc(), $b['id']])->rowCount();
    if (!$n) {
        $now = q('SELECT status, note, gw_tx FROM bookings WHERE id=?', [$b['id']])->fetch();   // estado ACTUAL: otra peticion simultanea pudo pagarla justo antes
        $cur = $now['status']; $fresh = (string)$now['note'];
        $tx = (string)($r['tx'] ?? '');
        if ($cur === 'paid' && $tx !== '' && $tx !== (string)$now['gw_tx'] && !str_contains($fresh, $tx)) {
            q('UPDATE bookings SET note=?, updated_at=? WHERE id=?', [trim($fresh . "\nPAIEMENT EN DOUBLE : second débit (transaction $tx). Rembourser dans Payzone."), now_utc(), $b['id']]);
            audit('paiement_double', null, 'booking', $ref, "Second paiement reçu (transaction $tx). À rembourser.");
            notify_manager($b, 'PAIEMENT EN DOUBLE', "Le client a payé deux fois la réservation $ref (transaction $tx). Remboursez la seconde dans Payzone.");
        }
        if ($cur === 'cancelled' || $cur === 'refunded') audit('paiement_sur_annulee', null, 'booking', $ref, 'Paiement reçu sur une réservation ' . $cur . '. À rembourser.');
        return $cur; // ya pagada: notificacion duplicada, no se repite nada
    }
    $b = booking_get($ref);
    /* el aviso trae el nombre de la cuenta comercial: si es de pruebas, la reserva se marca TEST ANTES de emitir factura (serie TEST, fuera de la contabilidad) */
    $ma = is_array($r['raw'] ?? null) ? (string)($r['raw']['merchantAccount'] ?? '') : '';
    $why = !b_test($b) ? gw_notice_test_reason(is_array($r['raw'] ?? null) ? $r['raw'] : []) : '';
    if ($why !== '') {
        q('UPDATE bookings SET is_test=1, updated_at=? WHERE id=?', [now_utc(), $b['id']]); audit('reservation_test_auto', null, 'booking', $ref, 'Paiement de test détecté (' . $why . ') : réservation marquée TEST.'); $b = booking_get($ref);
    }
    try { promo_redeem($b); } catch (Throwable $e) { audit('promo_erreur', null, 'booking', $ref, mb_substr($e->getMessage(), 0, 300)); }
    stats_server_event($b, 'pd');
    audit('paiement_ok', null, 'booking', $ref, money((int)$b['paid_c']) . ' encaissés (' . $b['gateway'] . ', transaction ' . ($b['gw_tx'] ?: '—') . ')');
    $conflict = false;
    if ($b['kind'] === 'acc' && !b_test($b)) $conflict = block_calendar($b);   // una reserva de prueba no bloquea fechas reales (ni iCal público)
    if ($conflict) {
        q('UPDATE bookings SET note=?, updated_at=? WHERE id=?', ['CONFLIT DE DATES : ces dates sont aussi bloquées par une autre réservation. Contacter le client (relogement ou remboursement).', now_utc(), $b['id']]);
        audit('conflit_dates', null, 'booking', $ref, 'Paiement reçu mais dates déjà occupées.');
    }
    /* paiement terminé après le délai de retenue alors que le jour s'est rempli : l'argent est là, on prévient l'équipe */
    $over = false;
    if ($b['kind'] === 'exc' && (!b_test($b) || essai_env()) && ($xs = doc_get('exc', (string)$b['item_id'])) && ($lf = exc_left(['id' => $b['item_id']] + $xs, (string)$b['starts_on'], $ref)) !== null && $lf < (int)($b['d']['people'] ?? 1)) {
        $over = true;
        q('UPDATE bookings SET note=?, updated_at=? WHERE id=?', ['PLACES DÉPASSÉES : ce jour était déjà complet. Ajouter des places ou contacter le client.', now_utc(), $b['id']]);
        audit('places_depassees', null, 'booking', $ref, 'Paiement reçu mais jour déjà complet.');
    }
    try { ensure_bureau_schema(); $b = booking_get($ref); invoice_after_payment($b, 'pay'); } catch (Throwable $e) { audit('email_erreur', null, 'booking', $ref, mb_substr($e->getMessage(), 0, 300)); }
    try { notify_manager(booking_get($ref), $conflict ? 'Réservation payée (CONFLIT DE DATES)' : ($over ? 'Réservation payée (PLACES DÉPASSÉES)' : 'Nouvelle réservation payée'), ($conflict ? "ATTENTION : dates déjà occupées, contactez le client.\n" : ($over ? "ATTENTION : ce jour était déjà complet.\n" : '')) . 'Détails dans l\'administration.', $conflict || $over ? 'alert' : 'booking'); } catch (Throwable $e) {}
    try { tg_notify_booking('pay', booking_get($ref)); } catch (Throwable $e) {}   // aviso Telegram: nunca afecta al pago
    try { amb_notify(booking_get($ref), 'pay'); } catch (Throwable $e) {}   // aviso al embajador: nunca afecta al pago
    return 'paid';
}

/** Anade las fechas al calendario del apartamento (iCal exportado a Airbnb/Booking). Devuelve true si habia conflicto. */
function block_calendar(array $b): bool {
    $key = $b['item_id'] . '--' . $b['unit_id'];
    $conflict = false;
    $doc = cal_update($key, function (array $d) use ($b, &$conflict) {
        foreach ($d['blocks'] as $k) if (($k['t'] ?? '') === $b['ref'] && ($k['src'] ?? '') === 'site') return $d; // ya anotada
        foreach ($d['blocks'] as $k) if ($k['a'] < $b['ends_on'] && $b['starts_on'] < $k['b']) $conflict = true;
        $d['blocks'][] = ['a' => $b['starts_on'], 'b' => $b['ends_on'], 'src' => 'site', 't' => $b['ref']] + cal_ext_mark($b);
        return $d;
    }, 'reservation');
    if ($conflict) ical_alerts($key, $doc);
    return $conflict;
}
/** Marque « x » d'une date fermée par une réservation prise hors du site (origine : Airbnb, Téléphone…) : l'administration l'affiche comme « Réservation externe ».
    Elle ne sort jamais vers le site public ni vers l'iCal (ils ne reçoivent que les dates). */
function cal_ext_mark(array $b): array {
    $d = json_decode((string)($b['details'] ?? ''), true) ?: [];
    return empty($d['ext']) ? [] : ['x' => (string)($d['ext_src'] ?? '') !== '' ? mb_substr((string)$d['ext_src'], 0, 40) : 'Externe'];
}
/** Une seule fois (marqueur « cal_xtag ») : les réservations externes déjà saisies reçoivent la même marque. */
function cal_ext_tag_once(): void {
    try {
        if (function_exists('nt_meta_table')) nt_meta_table();
        if (q('SELECT 1 FROM meta WHERE k=?', ['cal_xtag'])->fetch()) return;
        $n = 0;
        foreach (q("SELECT * FROM bookings WHERE kind='acc' AND gateway='manual' AND status='paid'")->fetchAll() as $b) {
            $m = cal_ext_mark($b); $key = $b['item_id'] . '--' . $b['unit_id'];
            if (!$m || !doc_get('cal', $key)) continue;
            cal_update($key, function (array $d) use ($b, $m, &$n) {
                foreach ($d['blocks'] as &$k) if (($k['t'] ?? '') === $b['ref'] && ($k['src'] ?? '') === 'site' && empty($k['x'])) { $k += $m; $n++; }
                unset($k); return $d;
            }, 'reservation');
        }
        q('INSERT INTO meta (k,v) VALUES (?,?)', ['cal_xtag', gmdate('Y-m-d H:i:s') . ' · ' . $n]);
    } catch (Throwable $e) { error_log('cal_ext_tag_once: ' . $e->getMessage()); }
}
function unblock_calendar(array $b): void {
    if ($b['kind'] !== 'acc') return;
    $key = $b['item_id'] . '--' . $b['unit_id'];
    if (!doc_get('cal', $key)) return;
    cal_update($key, function (array $d) use ($b) {
        $d['blocks'] = array_values(array_filter($d['blocks'], fn($k) => ($k['t'] ?? '') !== $b['ref'] || ($k['src'] ?? '') !== 'site'));
        return $d;
    }, 'reservation');
}

/** Llamado por la notificacion del servidor o por la vuelta del navegador: SIEMPRE pregunta a la pasarela, por TODOS los intentos de pago. */
function booking_reconcile(array $b): string {
    if ($b['status'] === 'paid') { // ya pagada: solo se busca un SEGUNDO cobro (otro intento de pago abierto antes)
        foreach (q('SELECT token FROM pay_tokens WHERE booking_id=? ORDER BY id', [$b['id']])->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $bb = $b; $bb['gw_token'] = (string)$t; $r = gw_status($bb);
            if ($r && !empty($r['final']) && !empty($r['ok']) && (string)($r['tx'] ?? '') !== $b['gw_tx']) booking_apply_result($b, $r);
        }
        return 'paid';
    }
    if (!in_array($b['status'], ['pending', 'failed', 'expired'], true)) return $b['status'];
    $toks = q('SELECT token FROM pay_tokens WHERE booking_id=? ORDER BY id', [$b['id']])->fetchAll(PDO::FETCH_COLUMN);
    if (!$toks && $b['gw_token'] !== '') $toks = [$b['gw_token']];
    $res = []; $unknown = false;
    foreach ($toks as $t) {
        $bb = $b; $bb['gw_token'] = (string)$t;
        $r = gw_status($bb);
        if ($r === null) { $unknown = true; continue; }
        $res[] = $r;
        if (!empty($r['final']) && !empty($r['ok'])) return booking_apply_result($b, $r);
    }
    // sin cobro: solo es «rechazado» si TODOS los intentos terminaron mal (uno abierto puede cobrarse aun)
    if ($res && !$unknown && count($res) === count($toks) && !array_filter($res, fn($r) => empty($r['final']))) return booking_apply_result($b, end($res));
    return $b['status'];
}

/* ---------- Reservas de PRUEBA ---------- */
/** Marca / desmarca una reserva como TEST (accion del admin, con registro en Activité). Devuelve ['ok'=>msg] o ['err'=>msg]. */
function booking_set_test(array $b, ?array $u, bool $on): array {
    ensure_test_column(); $ref = $b['ref']; $now = now_utc();
    if ($on) {
        $n = q("UPDATE bookings SET is_test=1, updated_at=? WHERE id=? AND is_test=0 AND gateway<>'sandbox'", [$now, $b['id']])->rowCount();
        if (!$n) return ['err' => 'Déjà marquée comme test.'];
        try { q('UPDATE st_ev SET x=? WHERE x=?', [$ref . '|test', $ref]); } catch (Throwable $e) {}
        try { unblock_calendar($b); } catch (Throwable $e) {}   // libera las fechas del calendario/iCal
        audit('reservation_marquee_test', $u, 'booking', $ref, 'Marquée comme TEST (paiement avec les identifiants de test) : exclue de la comptabilité et des statistiques réelles');
        $ok = 'Réservation marquée comme TEST : elle n\'apparaît plus dans les totaux, les statistiques réelles ni les exports (sauf « Afficher les tests »).';
        try { $rc = booking_test_credit(booking_get($ref), $u); if (isset($rc['ok'])) $ok .= ' ' . $rc['ok']; } catch (Throwable $e) {}   // factura real -> avoir automatico (FA + AV = 0)
        return ['ok' => $ok];
    }
    $has = false; try { ensure_bureau_schema(); $has = (bool)invoices_of($b); } catch (Throwable $e) {}
    if ($b['gateway'] === 'sandbox') return ['err' => 'Réservation de la passerelle simulée : elle reste TEST.'];
    if ($has) return ['err' => 'Cette réservation a déjà des documents comptables (série TEST ou avoirs) : la marque test ne peut plus être retirée.'];
    $n = q('UPDATE bookings SET is_test=0, updated_at=? WHERE id=? AND is_test=1', [$now, $b['id']])->rowCount();
    if (!$n) return ['err' => 'Cette réservation n\'est pas marquée test.'];
    try { q('UPDATE st_ev SET x=? WHERE x=?', [$ref, $ref . '|test']); } catch (Throwable $e) {}
    audit('reservation_test_retire', $u, 'booking', $ref, 'Marque TEST retirée : réservation de nouveau réelle');
    return ['ok' => 'Marque TEST retirée : la réservation compte de nouveau dans la comptabilité.'];
}
/** Reserva de test con facturas de la serie REAL: avoir por el total (la numeracion no se toca: FA + AV, sin huecos). */
function booking_test_credit(array $b, ?array $u): array {
    if (!b_test($b)) return ['err' => 'Cette réservation n\'est pas marquée test.'];
    ensure_bureau_schema(); $nn = 0;
    foreach (invoices_of($b) as $inv) {
        if ($inv['type'] !== 'FA' || $inv['test'] || (int)$inv['ttc_c'] - invoice_credited($inv['number']) <= 0) continue;
        try { $av = invoice_credit($inv, 0, 'Réservation de test (identifiants Payzone TEST) : facture annulée'); $nn++; audit('avoir_emis', $u, 'booking', $b['ref'], $av['number'] . ' sur ' . $inv['number'] . ' (réservation de test)'); }
        catch (Throwable $e) { audit('facture_erreur', $u, 'booking', $b['ref'], 'Avoir test : ' . mb_substr($e->getMessage(), 0, 300)); }
    }
    return $nn ? ['ok' => $nn . ' avoir(s) émis : la facture et son avoir s\'annulent, la numérotation reste sans trou.'] : ['err' => 'Aucune facture de la série réelle à annuler.'];
}

/* ---------- Correos ---------- */
function mail_send(string $to, string $subject, string $text, string $html, string $replyTo = ''): bool {
    return mailer_send($to, $subject, $text, $html, ['replyTo' => $replyTo]);
}
function manager_mail(): string { return (string)(cfg()['notify_email'] ?? (doc_get('site', 'main')['mail'] ?? '')); }
function notify_manager(array $b, string $title, string $msg, string $event = 'alert'): void {
    $to = recipients_for($b, $event); if (!$to) return;
    $t = (b_test($b) ? '[TEST] ' : '') . $title . ' · ' . $b['ref'];
    $rows = [['Référence', $b['ref'] . (!empty($b['code']) ? ' · ' . $b['code'] : '')], [B_KIND[$b['kind']], $b['item_label']], ['Client', $b['customer_name'] . ' · ' . $b['phone'] . ' · ' . $b['email']],
             ['Total', money((int)$b['total_c']) . ' · payé en ligne ' . money((int)$b['paid_c'])]];
    if (($b['kind'] ?? '') === 'acc') { $rows[] = ['Séjour', $b['starts_on'] . ' → ' . $b['ends_on']]; $rows[] = ['Arrivée', str_replace(':', 'h', (string)($b['d']['arr'] ?? '15:00')) . ' (départ avant 11h)']; } else $rows[] = ['Date', $b['starts_on']];
    $url = admin_base() . '/reservations/' . $b['ref'];
    $text = "$msg\n\n"; foreach ($rows as $r) $text .= $r[0] . ' : ' . $r[1] . "\n"; $text .= trip_info($b) . "\n" . $url;
    $inner = '<p style="margin:0">' . nl2br(h($msg)) . '</p>' . mail_table($rows) . (trip_info($b) !== '' ? '<pre style="font:13px/1.5 Arial,sans-serif;white-space:pre-wrap;margin:0 0 10px">' . h(trip_info($b)) . '</pre>' : '')
           . '<p><a href="' . h($url) . '" style="color:#1F6B4F">Ouvrir la réservation dans l\'administration</a></p>';
    mailer_send($to, $t, $text, mail_layout($title, $inner));
}
function trip_info(array $b): string {
    $d = $b['d'];
    if ($b['kind'] === 'rent' && !empty($d['pick'])) return rent_team_text($d);
    if ($b['kind'] === 'chauf' && !empty($d['pick'])) {
        $o = 'Chauffeur privé : ' . $d['city'] . ' · ' . chauf_dur_label((string)$d['dur']) . ' · ' . $d['km_incl'] . " km inclus\nPrise en charge : " . $d['pick']['name'] . ' · ' . $d['date'] . ' ' . $d['time'] . "\nCarte : " . ($d['map'] ?? '') . "\n";
        if (!empty($d['sign'])) $o .= 'Pancarte : ' . $d['sign'] . "\n";
        if (!empty($d['notes'])) $o .= 'Notes : ' . $d['notes'] . "\n";
        foreach ($d['alerts'] ?? [] as $a) $o .= 'À VÉRIFIER : ' . $a . "\n";
        return $o;
    }
    if ($b['kind'] === 'exc' && !empty($d['place'])) {
        $o = 'Lieu : ' . str_replace("\n", ', ', (string)$d['place']['meet']) . (!empty($d['place']['alt']) ? ' (LIEU DE REMPLACEMENT : la villa est occupée ce jour-là)' : '') . "\n" . (!empty($d['place']['map']) ? 'Carte : ' . $d['place']['map'] . "\n" : '');
        return $o;
    }
    if ($b['kind'] === 'exc' && !empty($d['pickup'])) {
        $o = 'Prise en charge : ' . $d['hotel'] . "\n" . (!empty($d['pickup']['map']) ? 'Carte : ' . $d['pickup']['map'] . "\n" : '');
        foreach ($d['pickup']['alert'] ?? [] as $a) $o .= 'À VÉRIFIER : ' . $a . "\n";
        return $o;
    }
    if ($b['kind'] !== 'transfer' || empty($d['from'])) return '';
    $pl = fn(array $x) => (string)($x['name'] ?? '') . (!empty($x['city']) ? ' (' . $x['city'] . ')' : '');
    $o = 'Trajet : ' . $pl($d['from']) . ' → ' . $pl($d['to']) . ' · ' . ($d['km'] ?? '?') . " km retenus\n" . (!empty($d['map']) ? 'Carte : ' . $d['map'] . "\n" : '');
    foreach ($d['alerts'] ?? [] as $a) $o .= 'À VÉRIFIER : ' . $a . "\n";
    foreach ($d['notes'] ?? [] as $a) $o .= 'Note : ' . $a . "\n";
    return $o;
}
function voucher_lines(array $b, string $lang = 'fr', bool $money = true): array {
    static $W = [
        'fr' => ['slot' => 'Horaire', 'pax_l' => 'Personnes', 'ref' => 'Référence', 'service' => 'Service', 'pickup' => 'Prise en charge', 'place' => 'Lieu', 'dest' => 'Destination', 'ret' => 'Retour', 'veh' => 'Véhicule', 'pax' => 'passager(s)', 'seat' => 'siège(s) enfant', 'flight' => 'Vol', 'stay' => 'Séjour', 'nights' => 'nuit(s)', 'arr' => 'Heure d\'arrivée', 'ci' => 'Arrivée à partir de 15 h 00, départ avant 11 h 00',
                 'date' => 'Date', 'ppl' => 'personne(s)', 'promo' => 'Code promo', 'total' => 'Total', 'paid' => 'Payé en ligne', 'rest' => 'Reste à régler sur place', 'kind' => ['transfer' => 'Transfert', 'acc' => 'Logement', 'exc' => 'Excursion', 'chauf' => 'Chauffeur privé', 'rent' => 'Location de voiture'], 'dur' => 'Durée', 'km' => 'km inclus', 'sign' => 'Pancarte d\'accueil', 'notes' => 'Notes pour le chauffeur'],
        'en' => ['slot' => 'Time', 'pax_l' => 'People', 'ref' => 'Reference', 'service' => 'Service', 'pickup' => 'Pick-up', 'place' => 'Venue', 'dest' => 'Destination', 'ret' => 'Return', 'veh' => 'Vehicle', 'pax' => 'passenger(s)', 'seat' => 'child seat(s)', 'flight' => 'Flight', 'stay' => 'Stay', 'nights' => 'night(s)', 'arr' => 'Arrival time', 'ci' => 'Check-in from 3:00 pm, check-out by 11:00 am',
                 'date' => 'Date', 'ppl' => 'guest(s)', 'promo' => 'Promo code', 'total' => 'Total', 'paid' => 'Paid online', 'rest' => 'Balance to pay on site', 'kind' => ['transfer' => 'Transfer', 'acc' => 'Accommodation', 'exc' => 'Excursion', 'chauf' => 'Private driver', 'rent' => 'Car rental'], 'dur' => 'Duration', 'km' => 'km included', 'sign' => 'Welcome sign', 'notes' => 'Notes for the driver'],
        'es' => ['slot' => 'Horario', 'pax_l' => 'Personas', 'ref' => 'Referencia', 'service' => 'Servicio', 'pickup' => 'Recogida', 'place' => 'Lugar', 'dest' => 'Destino', 'ret' => 'Regreso', 'veh' => 'Vehículo', 'pax' => 'pasajero(s)', 'seat' => 'silla(s) infantil(es)', 'flight' => 'Vuelo', 'stay' => 'Estancia', 'nights' => 'noche(s)', 'arr' => 'Hora de llegada', 'ci' => 'Llegada a partir de las 15:00, salida antes de las 11:00',
                 'date' => 'Fecha', 'ppl' => 'persona(s)', 'promo' => 'Código promocional', 'total' => 'Total', 'paid' => 'Pagado en línea', 'rest' => 'Pendiente de pago en destino', 'kind' => ['transfer' => 'Traslado', 'acc' => 'Alojamiento', 'exc' => 'Excursión', 'chauf' => 'Conductor privado', 'rent' => 'Alquiler de coche'], 'dur' => 'Duración', 'km' => 'km incluidos', 'sign' => 'Cartel de bienvenida', 'notes' => 'Notas para el conductor'],
        'ar' => ['slot' => 'الموعد', 'pax_l' => 'الأشخاص', 'ref' => 'المرجع', 'service' => 'الخدمة', 'pickup' => 'نقطة الانطلاق', 'place' => 'المكان', 'dest' => 'الوجهة', 'ret' => 'العودة', 'veh' => 'السيارة', 'pax' => 'راكب', 'seat' => 'مقعد أطفال', 'flight' => 'الرحلة الجوية', 'stay' => 'الإقامة', 'nights' => 'ليلة', 'arr' => 'ساعة الوصول', 'ci' => 'الوصول ابتداءً من 15:00 والمغادرة قبل 11:00',
                 'date' => 'التاريخ', 'ppl' => 'شخص', 'promo' => 'رمز الخصم', 'total' => 'المجموع', 'paid' => 'المبلغ المدفوع عبر الإنترنت', 'rest' => 'المتبقي للدفع في عين المكان', 'kind' => ['transfer' => 'نقل', 'acc' => 'إقامة', 'exc' => 'رحلة', 'chauf' => 'سائق خاص', 'rent' => 'كراء سيارة'], 'dur' => 'المدة', 'km' => 'كم مشمولة', 'sign' => 'لافتة الاستقبال', 'notes' => 'ملاحظات للسائق'],
    ];
    $W += langx('voucher');
    $l = isset($W[$lang]) ? $lang : 'fr'; $w = $W[$l]; $d = $b['d'];
    $L = [[$w['ref'], $b['ref']], [$w['service'], $b['kind'] === 'rent' ? $w['kind']['rent'] . ' · ' . rent_label((string)$d['cat'], (string)$d['gear'], $l) : (mb_stripos($b['item_label'], $w['kind'][$b['kind']]) === 0 ? $b['item_label'] : $w['kind'][$b['kind']] . ' · ' . $b['item_label'])]];
    if ($b['kind'] === 'transfer') {
        $L[] = [$w['pickup'], $d['from']['name'] . ' · ' . ldatetime((string)$d['date'], (string)$d['time'], $l)];
        $L[] = [$w['dest'], $d['to']['name']];
        if ($d['trip'] === 'ret') $L[] = [$w['ret'], ldatetime((string)$d['rdate'], (string)$d['rtime'], $l)];
        $L[] = [$w['veh'], $d['vehicle_label'] . ' · ' . $d['passengers'] . ' ' . $w['pax'] . ($d['child_seats'] ? ' · ' . $d['child_seats'] . ' ' . $w['seat'] : '')];
        if ($d['flight']) $L[] = [$w['flight'], $d['flight']];
    } elseif ($b['kind'] === 'rent') {
        array_push($L, ...rent_voucher_rows($d, $w, $l));
    } elseif ($b['kind'] === 'chauf') {
        $L[] = [$w['pickup'], $d['pick']['name'] . ' · ' . ldatetime((string)$d['date'], (string)$d['time'], $l)];
        if (!empty($d['pax'])) $L[] = [$w['pax_l'], (int)$d['pax'] . ' ' . $w['pax']];
        $L[] = [$w['dur'], chauf_dur_label((string)$d['dur'], $l) . ' · ' . $d['km_incl'] . ' ' . $w['km']];
        if (!empty($d['sign'])) $L[] = [$w['sign'], $d['sign']];
        if (!empty($d['notes'])) $L[] = [$w['notes'], $d['notes']];
    } elseif ($b['kind'] === 'acc') {
        $L[] = [$w['stay'], ldate($b['starts_on'], $l) . ' → ' . ldate($b['ends_on'], $l) . ' (' . $d['nights'] . ' ' . $w['nights'] . ')'];
        if (!empty($d['guests'])) $L[] = [$w['pax_l'], (int)$d['guests'] . ' ' . $w['ppl']];
        $L[] = [$w['arr'], str_replace(':', 'h', (string)($d['arr'] ?? '15:00')) . ' · ' . $w['ci']];
        if ($mr = acc_map_row($b, $l)) $L[] = $mr;   // [etiqueta, texto, URL] : enlace a Google Maps del alojamiento
    } else {
        $L[] = [$w['date'], ldate($b['starts_on'], $l) . ' · ' . $d['people'] . ' ' . $w['ppl']];
        if (!empty($d['slot_label'])) $L[] = [$w['slot'] ?? 'Horaire', slot_text($d, $l)];
        if (!empty($d['place'])) $L[] = [$w['place'] ?? 'Lieu', str_replace("\n", ', ', (string)$d['place']['meet'])];
        if (!empty($d['hotel'])) $L[] = [$w['pickup'], $d['hotel']];
    }
    $bal = (int)$b['total_c'] - (int)$b['paid_c'];
    if (!$money) { if ($bal > 0) $L[] = [$w['rest'], money($bal)]; return $L; }   // recordatorio: solo lo que queda por pagar
    if (!empty($b['promo_code']) && (int)$b['promo_c'] > 0) $L[] = [$w['promo'], promo_show($b['promo_code']) . ' · −' . money((int)$b['promo_c'])];
    $L[] = [$w['total'], money((int)$b['total_c'])];
    $L[] = [$w['paid'], money((int)$b['paid_c'])];
    if ($bal > 0) $L[] = [$w['rest'], money($bal)];
    return $L;
}
/** Bono de reserva por correo (siempre se envia; con PDF adjunto si hay factura). */
function send_voucher(array $b, ?array $row = null): bool {
    try { return invoice_mail_customer($b, $row, true); } catch (Throwable $e) { audit('email_erreur', null, 'booking', $b['ref'], 'Bon : ' . mb_substr($e->getMessage(), 0, 300)); return false; }
}
function voucher_text(array $b): string {
    $t = "Sabor Voyage · réservation confirmée\n";
    foreach (voucher_lines($b) as $l) $t .= $l[0] . ' : ' . $l[1] . (isset($l[2]) ? ' ' . $l[2] : '') . "\n";
    return $t;
}
