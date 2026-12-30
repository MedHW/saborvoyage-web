<?php
declare(strict_types=1);
/* Trajet sur mesure : l'équipe fixe un trajet et son prix, le client reçoit un lien secret et le règle en ligne.
   - Page d'administration /sur-mesure : départ, arrivée, date, heure, personnes, prix, langue du client.
   - Le lien public saborvoyage.com/t/<22 caractères au hasard> montre le trajet et le prix ; le client saisit ses coordonnées et paie sur la page de Payzone.
   - Le prix vient TOUJOURS de cette table (jamais du navigateur). Un lien ne se paie qu'une fois ; retiré ou date passée : il s'éteint. Rien n'est effacé. */

const QUO_LANGS = ['fr', 'en', 'es', 'ar'];
const QUO_TOKEN_RE = '[A-Za-z0-9_-]{22}';
const QUO_MIN = 50; const QUO_MAX = 100000;

function quo_schema(): void {
    static $ok = false; if ($ok) return; $ok = true;
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT'; $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    db()->exec("CREATE TABLE IF NOT EXISTS trip_quotes (id $ai, token VARCHAR(40) NOT NULL, status VARCHAR(10) NOT NULL, details TEXT NOT NULL, price_c INT NOT NULL, lang VARCHAR(5) NOT NULL DEFAULT 'fr',
      starts VARCHAR(16) NOT NULL, created_by VARCHAR(40) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL, closed_at VARCHAR(19) NULL)$eng");
    try { db()->exec('CREATE UNIQUE INDEX idx_quo_token ON trip_quotes (token)'); } catch (Throwable $e) {}
}
/** Qui peut créer un lien et en voir le prix : propriétaire, gestionnaire et rôle « gestion ». Vérifié à chaque page et à chaque écriture. */
function quo_role(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager', 'gestion'], true); }
function quo_lang($l): string { $l = strtolower(substr(is_string($l) ? $l : '', 0, 2)); return in_array($l, QUO_LANGS, true) ? $l : 'fr'; }
function quo_url(string $token): string { return public_base() . '/t/' . $token; }
function quo_mad(int $c): string { return number_format($c / 100, 0, ',', ' '); }
function quo_now(): string { return (new DateTime('now', new DateTimeZone('Africa/Casablanca')))->format('Y-m-d H:i'); }
function quo_get(string $token): ?array {
    quo_schema(); if (!preg_match('/^' . QUO_TOKEN_RE . '$/', $token)) return null;
    $r = q('SELECT * FROM trip_quotes WHERE token=?', [$token])->fetch(); if (!$r) return null;
    $r['d'] = json_decode((string)$r['details'], true) ?: []; return $r;
}
/** Réservation payée grâce à ce lien. */
function quo_paid(int $id): ?array { return q("SELECT ref,customer_name,status FROM bookings WHERE item_id=? AND status NOT IN ('pending','failed','expired') ORDER BY id DESC LIMIT 1", ['sm-' . $id])->fetch() ?: null; }
/** open · paid · off (retiré) · late (heure passée) */
function quo_status(array $o): string {
    if (quo_paid((int)$o['id'])) return 'paid';
    if ($o['status'] !== 'open') return 'off';
    return (string)$o['starts'] <= quo_now() ? 'late' : 'open';
}

/* ---------- Textes : fr · en · es · ar ---------- */
function quo_t(string $l): array {
    static $T = [
    'fr' => ['kick' => 'Trajet sur mesure', 'from' => 'Prise en charge', 'to' => 'Destination', 'date' => 'Date', 'pax' => 'Voyageurs', 'veh' => 'Véhicule', 'total' => 'Prix total', 'fixed' => 'Prix fixe pour le véhicule, sans supplément.', 'you' => 'Vos coordonnées', 'name' => 'Nom et prénom', 'email' => 'E-mail', 'phone' => 'Téléphone, avec l’indicatif', 'agree' => 'J’accepte les', 'terms' => 'conditions générales de vente', 'pay' => 'Payer', 'safe' => 'Paiement sécurisé par carte, sur la page de Payzone.',
        'help' => 'Une question ? Contactez Sabor Voyage.', 'off_h' => 'Ce lien n’est plus disponible.', 'off_p' => 'Écrivez-nous : nous vous en envoyons un autre.', 'paid_h' => 'Ce trajet est réservé et payé.', 'paid_p' => 'La confirmation a été envoyée par e-mail.', 'st_off' => 'Lien fermé', 'st_paid' => 'Payé',
        'e_name' => 'Indiquez votre nom.', 'e_mail' => 'Indiquez une adresse e-mail valide.', 'e_tel' => 'Indiquez un numéro de téléphone.', 'e_agree' => 'Acceptez les conditions pour continuer.', 'e_net' => 'Le paiement ne répond pas. Rien n’a été débité. Réessayez dans un instant.', 'wa' => 'Bonjour, voici votre trajet avec Sabor Voyage : {trip}, le {date} à {time}, {price} MAD. Détails et paiement : {url}'],
    'en' => ['kick' => 'Tailor-made transfer', 'from' => 'Pick-up', 'to' => 'Destination', 'date' => 'Date', 'pax' => 'Travellers', 'veh' => 'Vehicle', 'total' => 'Total price', 'fixed' => 'Fixed price for the vehicle, no extras.', 'you' => 'Your details', 'name' => 'Full name', 'email' => 'Email', 'phone' => 'Phone, with country code', 'agree' => 'I accept the', 'terms' => 'terms and conditions', 'pay' => 'Pay', 'safe' => 'Secure card payment on Payzone’s page.',
        'help' => 'Any questions? Contact Sabor Voyage.', 'off_h' => 'This link is no longer available.', 'off_p' => 'Write to us and we will send you a new one.', 'paid_h' => 'This transfer is booked and paid.', 'paid_p' => 'The confirmation was sent by email.', 'st_off' => 'Link closed', 'st_paid' => 'Paid',
        'e_name' => 'Enter your name.', 'e_mail' => 'Enter a valid email address.', 'e_tel' => 'Enter a phone number.', 'e_agree' => 'Accept the terms to continue.', 'e_net' => 'Payment is not responding. Nothing was charged. Please try again in a moment.', 'wa' => 'Hello, here is your transfer with Sabor Voyage: {trip}, on {date} at {time}, {price} MAD. Details and payment: {url}'],
    'es' => ['kick' => 'Trayecto a medida', 'from' => 'Recogida', 'to' => 'Destino', 'date' => 'Fecha', 'pax' => 'Viajeros', 'veh' => 'Vehículo', 'total' => 'Precio total', 'fixed' => 'Precio fijo por el vehículo, sin suplementos.', 'you' => 'Sus datos', 'name' => 'Nombre y apellidos', 'email' => 'Correo electrónico', 'phone' => 'Teléfono, con prefijo', 'agree' => 'Acepto las', 'terms' => 'condiciones generales de venta', 'pay' => 'Pagar', 'safe' => 'Pago seguro con tarjeta, en la página de Payzone.',
        'help' => '¿Alguna pregunta? Contacte con Sabor Voyage.', 'off_h' => 'Este enlace ya no está disponible.', 'off_p' => 'Escríbanos y le enviamos otro.', 'paid_h' => 'Este trayecto está reservado y pagado.', 'paid_p' => 'La confirmación se envió por correo.', 'st_off' => 'Enlace cerrado', 'st_paid' => 'Pagado',
        'e_name' => 'Indique su nombre.', 'e_mail' => 'Indique un correo válido.', 'e_tel' => 'Indique un número de teléfono.', 'e_agree' => 'Acepte las condiciones para continuar.', 'e_net' => 'El pago no responde. No se ha cobrado nada. Inténtelo de nuevo en un momento.', 'wa' => 'Hola, este es su trayecto con Sabor Voyage: {trip}, el {date} a las {time}, {price} MAD. Detalles y pago: {url}'],
    'ar' => ['kick' => 'رحلة حسب الطلب', 'from' => 'مكان الانطلاق', 'to' => 'الوجهة', 'date' => 'التاريخ', 'pax' => 'المسافرون', 'veh' => 'السيارة', 'total' => 'السعر الإجمالي', 'fixed' => 'سعر ثابت للسيارة، دون أي زيادة.', 'you' => 'بياناتكم', 'name' => 'الاسم الكامل', 'email' => 'البريد الإلكتروني', 'phone' => 'الهاتف مع رمز البلد', 'agree' => 'أوافق على', 'terms' => 'الشروط العامة للبيع', 'pay' => 'ادفع', 'safe' => 'دفع آمن بالبطاقة عبر صفحة Payzone.',
        'help' => 'لديكم سؤال؟ تواصلوا مع Sabor Voyage.', 'off_h' => 'لم يعد هذا الرابط متاحًا.', 'off_p' => 'راسلونا لنرسل إليكم رابطًا جديدًا.', 'paid_h' => 'هذه الرحلة محجوزة ومدفوعة.', 'paid_p' => 'أُرسل التأكيد عبر البريد الإلكتروني.', 'st_off' => 'الرابط مغلق', 'st_paid' => 'مدفوعة',
        'e_name' => 'اكتبوا اسمكم.', 'e_mail' => 'اكتبوا بريدًا إلكترونيًا صحيحًا.', 'e_tel' => 'اكتبوا رقم الهاتف.', 'e_agree' => 'وافقوا على الشروط للمتابعة.', 'e_net' => 'خدمة الدفع لا تستجيب. لم يُخصم أي مبلغ. حاولوا بعد قليل.', 'wa' => 'مرحبًا، هذه رحلتكم مع Sabor Voyage: {trip}، يوم {date} الساعة {time}، {price} درهم. التفاصيل والدفع: {url}'],
    ];
    return $T[$l] ?? $T['fr'];
}

/* ---------- Création et retrait ---------- */
function quo_create(array $in, array $u): array {
    if (!quo_role($u)) throw new BookingError('Votre rôle ne permet pas de créer ce lien.', 403);
    quo_schema();
    $f = dcr_place($in['from'] ?? '', 'Départ'); $t = dcr_place($in['to'] ?? '', 'Arrivée');
    if ($f['id'] === $t['id']) throw new BookingError('Le départ et l\'arrivée sont identiques.');
    $date = ok_date($in['date'] ?? ''); $time = ok_time($in['time'] ?? '');
    if ($date . ' ' . $time <= quo_now()) throw new BookingError('Cette date est déjà passée.');
    if ($date > gmdate('Y-m-d', time() + 550 * 86400)) throw new BookingError('Cette date est trop lointaine.');
    $pax = (int)($in['pax'] ?? 0); if ($pax < 1 || $pax > 50) throw new BookingError('Indiquez le nombre de personnes (1 à 50).');
    $p = preg_replace('/[\s\x{00A0}\x{202F}]/u', '', is_string($in['price'] ?? null) ? $in['price'] : '');
    if (!preg_match('/^\d{1,6}$/', (string)$p) || (int)$p < QUO_MIN || (int)$p > QUO_MAX) throw new BookingError('Indiquez un prix entre ' . QUO_MIN . ' et ' . number_format(QUO_MAX, 0, ',', ' ') . ' MAD.');
    $d = ['from' => $f, 'to' => $t, 'date' => $date, 'time' => $time, 'passengers' => $pax, 'vehicle_label' => dcr_clean(is_string($in['vehicle'] ?? null) ? $in['vehicle'] : '', 40)];
    $tok = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    q('INSERT INTO trip_quotes (token,status,details,price_c,lang,starts,created_by,created_at) VALUES (?,?,?,?,?,?,?,?)', [$tok, 'open', json_encode($d, JSON_UNESCAPED_UNICODE), (int)$p * 100, quo_lang($in['lang'] ?? 'fr'), $date . ' ' . $time, (string)($u['username'] ?? ''), now_utc()]);
    $o = quo_get($tok);
    audit('sur_mesure_cree', $u, 'quote', (string)$o['id'], $f['name'] . ' → ' . $t['name'] . ' · ' . $date . ' ' . $time . ' · ' . money((int)$p * 100));
    return $o;
}
function quo_close(int $id, array $u): bool {
    if (!quo_role($u) || quo_paid($id)) return false;
    $n = q("UPDATE trip_quotes SET status='off', closed_at=? WHERE id=? AND status='open'", [now_utc(), $id])->rowCount();
    if ($n) audit('sur_mesure_retire', $u, 'quote', (string)$id, 'Lien retiré');
    return $n > 0;
}

/* ---------- Réservation : appelé par price_booking() quand kind = quote ---------- */
function quo_price_booking(array $in): array {
    $o = quo_get(is_string($in['quote'] ?? null) ? $in['quote'] : '');
    if (!$o) throw new BookingError('Ce lien n\'est plus disponible.', 410, ['code' => 'gone']);
    $st = quo_status($o);
    if ($st !== 'open') throw new BookingError($st === 'paid' ? 'Cette réservation est déjà payée.' : 'Ce lien n\'est plus disponible.', 410, ['code' => $st]);
    /* un premier essai de paiement resté ouvert : on demande son état à la passerelle avant d'en ouvrir un autre */
    foreach (q("SELECT ref FROM bookings WHERE item_id=? AND status IN ('pending','expired') ORDER BY id DESC LIMIT 5", ['sm-' . $o['id']])->fetchAll() as $r) {
        $b = booking_get((string)$r['ref']); if (!$b) continue;
        try { booking_reconcile($b); } catch (Throwable $e) {}
        if (quo_paid((int)$o['id'])) throw new BookingError('Cette réservation est déjà payée.', 410, ['code' => 'paid']);
    }
    $d = $o['d']; $f = $d['from']; $t = $d['to']; $c = (int)$o['price_c'];
    return ['kind' => 'transfer', 'item_id' => 'sm-' . $o['id'], 'unit_id' => '', 'label' => $f['name'] . ' → ' . $t['name'], 'starts' => $d['date'], 'ends' => $d['date'], 'total_c' => $c,
        'details' => ['quote' => (int)$o['id'], 'tkind' => ($f['type'] ?? '') === 'air' || ($t['type'] ?? '') === 'air' ? 'air' : 'city', 'from' => $f, 'to' => $t, 'date' => $d['date'], 'time' => $d['time'], 'trip' => 'one', 'rdate' => '', 'rtime' => '',
            'passengers' => (int)$d['passengers'], 'alerts' => array_merge((array)($f['alert'] ?? []), (array)($t['alert'] ?? [])), 'notes' => [], 'map' => map_link($f, $t), 'vehicle' => '', 'vehicle_label' => (string)($d['vehicle_label'] ?? ''), 'flight' => '', 'child_seats' => 0, 'flash' => [],
            'km' => haversine_km([$f['lat'], $f['lng']], [$t['lat'], $t['lng']]), 'km_src' => 'est', 'one_way_c' => $c, 'back_c' => 0]];
}

/* ---------- Page publique ---------- */
function quo_api(string $token): never {
    header('Cache-Control: no-store'); header('X-Robots-Tag: noindex, nofollow');
    $o = quo_get($token); $ask = is_string($_GET['l'] ?? null) ? $_GET['l'] : ''; $l = quo_lang($ask !== '' ? $ask : ($o['lang'] ?? 'fr')); $t = quo_t($l);
    $site = doc_get('site', 'main') ?: [];
    $s = ['status' => $o ? quo_status($o) : 'off', 'lang' => $l, 'dir' => $l === 'ar' ? 'rtl' : 'ltr', 't' => array_diff_key($t, ['wa' => 1]), 'contact' => ['mail' => (string)($site['mail'] ?? ''), 'wa' => (string)(($site['wa'] ?? '') ?: ($site['tel1'] ?? ''))]];
    if (!$o) json_out($s, 404);
    if ($s['status'] === 'open') { $d = $o['d']; $pl = fn(array $p) => ['n' => (string)$p['name'], 'c' => stripos((string)$p['name'], (string)$p['city']) === false ? (string)$p['city'] : ''];
        $s += ['from' => $pl($d['from']), 'to' => $pl($d['to']), 'date' => fdate((string)$d['date']), 'time' => (string)$d['time'], 'pax' => (int)$d['passengers'], 'veh' => (string)($d['vehicle_label'] ?? ''), 'price' => quo_mad((int)$o['price_c']), 'expect' => (int)$o['price_c'] / 100]; }
    json_out($s);
}

/* ---------- Administration ---------- */
function quo_msg(array $o): string {
    $d = $o['d']; return strtr(quo_t((string)$o['lang'])['wa'], ['{trip}' => $d['from']['name'] . ' → ' . $d['to']['name'], '{date}' => fdate((string)$d['date']), '{time}' => (string)$d['time'], '{price}' => quo_mad((int)$o['price_c']), '{url}' => quo_url((string)$o['token'])]);
}
function quo_page(array $u, string $method): never {
    if (!quo_role($u)) { http_response_code(403); shell($u, '', 'Accès refusé', '<div class="rs"><h1>Accès refusé</h1><p>Votre rôle ne permet pas d\'ouvrir cette page.</p></div>'); }
    ensure_booking_schema(); quo_schema(); $err = ''; $old = [];
    if ($method === 'POST') {
        $go = function (?string $ok, ?string $er = null, int $id = 0) { rs_flash($ok, $er); if ($id) $_SESSION['quo_new'] = $id; header('Location: /sur-mesure', true, 303); exit; };
        if (!csrf_ok($_POST['csrf'] ?? null)) { $err = 'Session expirée : vérifiez et envoyez de nouveau.'; $old = $_POST; }
        elseif (($_POST['do'] ?? '') === 'close') { quo_close((int)($_POST['id'] ?? 0), $u) ? $go('Lien retiré. Il n\'affiche plus le trajet.') : $go(null, 'Ce lien ne peut plus être retiré.'); }
        else {
            $once = is_string($_POST['once'] ?? null) ? $_POST['once'] : ''; $seen = $_SESSION['quo_once'] ?? [];
            if ($once !== '' && isset($seen[$once])) $go('Lien créé.', null, (int)$seen[$once]);   // double clic
            try { $o = quo_create($_POST, $u); $_SESSION['quo_once'] = array_slice($seen + [$once => (int)$o['id']], -20, null, true); $go('Lien créé.', null, (int)$o['id']); }
            catch (BookingError $e) { $err = $e->getMessage(); $old = $_POST; }
        }
    }
    $fl = rs_flash_take(); $new = (int)($_SESSION['quo_new'] ?? 0); unset($_SESSION['quo_new']);
    $v = fn(string $n, string $def = '') => isset($old[$n]) && is_string($old[$n]) ? $old[$n] : $def;
    $place = function (string $l, string $n) use ($v) { $j = $v($n); $p = json_decode($j, true); $nm = is_array($p) ? (string)($p['name'] ?? '') : ''; if ($nm === '') $j = '';
        return '<div class="sv-f dc-pl full"><label for="dc-' . $n . '"><span>' . $l . '</span></label><input id="dc-' . $n . '" type="text" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="dcl-' . $n . '" autocomplete="off" placeholder="Hôtel, riad, adresse ou aéroport" value="' . h($nm) . '" required><input type="hidden" name="' . $n . '" value="' . h($j) . '"><ul id="dcl-' . $n . '" role="listbox" hidden></ul></div>'; };
    $LG = ['fr' => 'Français', 'en' => 'English', 'es' => 'Español', 'ar' => 'العربية']; $lg = ''; $cur = quo_lang($v('lang', 'fr'));
    foreach ($LG as $k => $n) $lg .= '<label><input type="radio" name="lang" value="' . $k . '"' . ($k === $cur ? ' checked' : '') . '><span>' . $n . '</span></label>';
    $veh = '<option value="">À préciser plus tard</option>'; foreach (doc_all()['fleet'] ?? [] as $x) $veh .= '<option' . ($v('vehicle') === (string)($x['n'] ?? '') ? ' selected' : '') . '>' . h((string)($x['n'] ?? '')) . '</option>';
    $form = '<form method="post" class="sv-card dc-f qu-f"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="once" value="' . bin2hex(random_bytes(8)) . '">'
        . $place('Départ', 'from') . $place('Arrivée', 'to') . '<div class="dc-map" data-map="from,to"></div>'
        . field('Date', 'date', 'date', 'required min="' . today_ma() . '"', $v('date')) . field('Heure', 'time', 'time', 'required', $v('time'))
        . field('Personnes', 'pax', 'number', 'min="1" max="50" required inputmode="numeric"', $v('pax', '2')) . '<label class="sv-f"><span>Véhicule (facultatif)</span><select name="vehicle">' . $veh . '</select></label>'
        . '<div class="full qu-p">' . field('Prix total en MAD', 'price', 'text', 'inputmode="numeric" maxlength="7" required autocomplete="off"', $v('price')) . '</div>'
        . '<fieldset class="full qu-lg"><legend>Langue du client</legend><div>' . $lg . '</div></fieldset><button class="sv-btn">Créer le lien</button></form>';
    $rows = ''; $ST = ['open' => ['En attente', 'warn'], 'paid' => ['Payé', 'ok'], 'off' => ['Retiré', 'mute'], 'late' => ['Date passée', 'mute']];
    foreach (q('SELECT * FROM trip_quotes ORDER BY id DESC LIMIT 60')->fetchAll() as $o) {
        $o['d'] = $d = json_decode((string)$o['details'], true) ?: []; $s = quo_status($o); $pd = $s === 'paid' ? quo_paid((int)$o['id']) : null; $url = quo_url((string)$o['token']);
        $rows .= '<li class="qu-r' . ((int)$o['id'] === $new ? ' new' : '') . ($s === 'off' || $s === 'late' ? ' dim' : '') . '"><div class="qu-t"><b>' . h($d['from']['name'] . ' → ' . $d['to']['name']) . '</b><span>' . h(fdate((string)$d['date']) . ', ' . $d['time'] . ' · ' . $d['passengers'] . ' pers.' . ($pd ? ' · ' . $pd['customer_name'] : '')) . '</span></div>'
            . '<strong>' . h(quo_mad((int)$o['price_c'])) . ' MAD</strong><span class="tg ' . $ST[$s][1] . '">' . $ST[$s][0] . '</span>'
            . ($s === 'open' ? '<div class="qu-a"><code>' . h(preg_replace('#^https?://#', '', $url)) . '</code><button type="button" class="sv-btn" data-copy="' . h($url) . '">Copier le lien</button><a class="sv-btn ghost" target="_blank" rel="noopener" href="https://wa.me/?text=' . rawurlencode(quo_msg($o)) . '">WhatsApp</a>'
                . '<form method="post" data-c="Retirer ce lien ? Le client ne pourra plus payer."><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="close"><input type="hidden" name="id" value="' . (int)$o['id'] . '"><button class="sv-btn ghost">Retirer</button></form></div>'
              : ($pd ? '<div class="qu-a"><a class="sv-btn ghost" href="/reservations/' . h((string)$pd['ref']) . '">Voir la réservation</a></div>' : '')) . '</li>';
    }
    $GLOBALS['sv_csp_map'] = true;
    shell($u, '/sur-mesure', 'Trajet sur mesure', '<link rel="stylesheet" href="/assets/dcr.css?v=' . av('dcr.css') . '"><link rel="stylesheet" href="/assets/route.css?v=' . av('route.css') . '"><link rel="stylesheet" href="/assets/quote.css?v=' . av('quote.css') . '"><div class="dc qu"><h1>Trajet sur mesure</h1><p class="qu-in">Fixez le trajet et son prix. Le client reçoit un lien et paie en ligne.</p>'
        . ($fl['ok'] ? '<p class="rs-note ok" role="status">' . h($fl['ok']) . '</p>' : '') . (($er = $err ?: (string)$fl['err']) ? '<p class="rs-note bad" role="alert">' . h($er) . '</p>' : '')
        . '<div class="qu-g">' . ($new ? '' : $form) . '<section><h2>Liens envoyés</h2>' . ($rows ? '<ul class="qu-l">' . $rows . '</ul>' : '<p class="hint">Aucun pour le moment.</p>') . '</section>' . ($new ? '<p><a class="sv-btn ghost" href="/sur-mesure">Créer un autre lien</a></p>' : '') . '</div></div>'
        . '<script src="/assets/loc.js?v=' . av('loc.js') . '"></script><script>window.SV_MAPLIB="/assets/maplibre/";</script><script src="/assets/route.js?v=' . av('route.js') . '"></script><script defer src="/assets/dcr.js?v=' . av('dcr.js') . '"></script><script defer src="/assets/quote.js?v=' . av('quote.js') . '"></script>');
}
