<?php
declare(strict_types=1);
require_once __DIR__ . '/langx.php';
require_once __DIR__ . '/rent_terms.php';
/* Location de voitures (type de réservation « rent », référence SV-V…). Livraison et retour dans un aéroport.
   Le client choisit une CATÉGORIE (« ou similaire »), jamais un modèle précis. Prix par tranche de 24 heures entamée.
   Une seule règle entre les deux boîtes : la manuelle vaut l'automatique moins 20 % ; quand seule la manuelle a un prix (Compacte), l'automatique vaut la manuelle plus 20 %.
   Réglages dans l'admin (/location, doc « rent/conf »). Ce doc ne sort jamais tel quel : le site ne reçoit que rent_public().
   Le serveur recalcule tout à la réservation, le navigateur n'envoie jamais un prix. */

/** Catégories : photos et modèles fixes, le reste se règle dans l'admin. auto / man : MAD par 24 h ('' = calculé à partir de l'autre). */
const RENT_CATS = [
    'eco' => ['n' => 'Économique', 'models' => ['Dacia Sandero', 'Dacia Logan', 'Kia Picanto'], 'seats' => 5, 'auto' => 350, 'man' => '', 'fr' => 500],
    'com' => ['n' => 'Compacte',   'models' => ['Renault Clio'], 'seats' => 5, 'auto' => '', 'man' => 300, 'fr' => 500],
    'suv' => ['n' => 'SUV',        'models' => ['Dacia Duster'], 'seats' => 5, 'auto' => 400, 'man' => '', 'fr' => 1000],
    'fam' => ['n' => 'Familiale',  'models' => ['Dacia Jogger', 'Fiat Doblò'], 'seats' => 7, 'auto' => 600, 'man' => '', 'fr' => 1000],
    'van' => ['n' => 'Minibus',    'models' => ['Hyundai Staria', 'Fiat Scudo'], 'seats' => 8, 'auto' => 1200, 'man' => '', 'fr' => 1000],
];
const RENT_AIR = ['rak', 'cmn', 'aga', 'esu', 'fez', 'rba', 'tng', 'oz'];
const RENT_DEF = ['off_pct' => 20, 'grace_min' => 60, 'min_days' => 1, 'max_days' => 60, 'lead_h' => 24, 'max_seats' => 2, 'min_age' => 23, 'lic_years' => 2, 'wait_min' => 60, 'report_h' => 24, 'guar' => 0, 'fine_fee' => 0];
const RENT_CANCEL_DAYS = 5;     // annulation : remboursement intégral au-delà, rien en deçà (comme le chauffeur privé)

function rent_num($v): ?float {
    if ($v === '' || $v === null || !is_scalar($v)) return null;
    $x = (float)str_replace([' ', "\u{202f}", "\u{a0}", ','], ['', '', '', '.'], (string)$v);
    return $x > 0 && $x < 1000000 ? $x : null;
}
function rent_airports(): array { return array_filter(loc_base(), fn($l) => $l['type'] === 'air'); }
/** Réglages nettoyés, avec les valeurs de départ pour tout ce qui n'a jamais été enregistré. */
function rent_conf(): array {
    $c = doc_get('rent', 'conf') ?? [];
    $i = fn(string $k, int $lo, int $hi) => max($lo, min($hi, (int)round((float)str_replace(',', '.', (string)($c[$k] ?? RENT_DEF[$k])))));
    $o = ['on' => !in_array($c['on'] ?? true, [false, 0, '0', ''], true), 'off_pct' => $i('off_pct', 0, 80), 'grace_min' => $i('grace_min', 0, 720), 'min_days' => $i('min_days', 1, 30), 'max_days' => $i('max_days', 1, 365),
          'lead_h' => $i('lead_h', 0, 336), 'max_seats' => $i('max_seats', 0, 4), 'min_age' => $i('min_age', 18, 80), 'lic_years' => $i('lic_years', 0, 20),
          'wait_min' => $i('wait_min', 0, 720), 'report_h' => $i('report_h', 1, 168), 'guar' => $i('guar', 0, 20000), 'fine_fee' => $i('fine_fee', 0, 5000), 'lessor' => s_clean($c['lessor'] ?? '', 160)];
    $o['max_days'] = max($o['min_days'], $o['max_days']);
    $all = rent_airports(); $o['air'] = array_values(array_filter(is_array($c['air'] ?? null) ? $c['air'] : RENT_AIR, fn($a) => is_string($a) && isset($all[$a])));
    foreach (RENT_CATS as $id => $def) {
        $r = is_array($c['cats'][$id] ?? null) ? $c['cats'][$id] : [];
        $o['cats'][$id] = ['id' => $id, 'n' => $def['n'], 'models' => $def['models'], 'on' => !in_array($r['on'] ?? true, [false, 0, '0', ''], true),
            'auto' => rent_num(array_key_exists('auto', $r) ? $r['auto'] : $def['auto']), 'man' => rent_num(array_key_exists('man', $r) ? $r['man'] : $def['man']),
            'ga' => !in_array($r['ga'] ?? true, [false, 0, '0', ''], true), 'gm' => !in_array($r['gm'] ?? true, [false, 0, '0', ''], true),
            'seats' => max(2, min(9, (int)($r['seats'] ?? $def['seats']))), 'fr' => max(0, min(20000, (int)($r['fr'] ?? $def['fr']))), 'cars' => max(0, min(500, (int)($r['cars'] ?? 0)))];
    }
    return $o;
}
/** Prix (MAD) de 24 h, boîte 'a' ou 'm' ; null = non proposé. */
function rent_rate(array $conf, string $cat, string $gear): ?int {
    $c = $conf['cats'][$cat] ?? null; if (!$c || !$c['on'] || !in_array($gear, ['a', 'm'], true) || !$c['g' . $gear]) return null;
    $k = $conf['off_pct'] / 100;
    $p = $gear === 'a' ? ($c['auto'] ?? ($c['man'] !== null ? $c['man'] * (1 + $k) : null)) : ($c['man'] ?? ($c['auto'] !== null ? $c['auto'] * (1 - $k) : null));
    return $p !== null && round($p) > 0 ? (int)round($p) : null;
}
/** Tranches de 24 h : toute tranche entamée est due, sauf le retard de courtoisie. Heures locales du Maroc. */
function rent_days(array $conf, string $d1, string $t1, string $d2, string $t2): int {
    $m = (int)round((strtotime("$d2 $t2 UTC") - strtotime("$d1 $t1 UTC")) / 60);
    return $m <= 0 ? 0 : max(1, (int)ceil(($m - $conf['grace_min']) / 1440));
}
/** Ce que le site public reçoit : prix déjà calculés, sans le nombre de voitures. */
function rent_public(): array {
    $c = rent_conf(); $cats = [];
    foreach ($c['cats'] as $id => $x) { if (!$x['on']) continue; $cats[] = ['id' => $id, 'a' => rent_rate($c, $id, 'a'), 'm' => rent_rate($c, $id, 'm'), 'ga' => $x['ga'], 'gm' => $x['gm'], 'seats' => $x['seats'], 'fr' => $x['fr']]; }
    return array_intersect_key($c, array_flip(['on', 'grace_min', 'min_days', 'max_days', 'lead_h', 'max_seats', 'min_age', 'lic_years', 'air'])) + ['cats' => $cats, 'terms_v' => rent_terms_v($c)];
}
/** Voitures déjà prises dans la catégorie sur la période (payées, ou en cours de paiement). $before : seulement les réservations plus anciennes que cet id. */
function rent_taken(string $cat, string $from, string $to, string $exceptRef = '', int $before = 0): int {
    $hold = gmdate('Y-m-d H:i:s', time() - 60 * (int)pay_cfg()['hold_minutes']); $n = 0;
    $rs = q("SELECT id, details FROM bookings WHERE kind='rent' AND item_id=? AND ref<>? AND is_test=0 AND starts_on<=? AND ends_on>=? AND (status='paid' OR (status='pending' AND created_at>?))", [$cat, $exceptRef, substr($to, 0, 10), substr($from, 0, 10), $hold])->fetchAll();
    foreach ($rs as $r) {
        if ($before && (int)$r['id'] >= $before) continue;
        $d = json_decode((string)$r['details'], true) ?: [];
        if (($d['date'] ?? '') . ' ' . ($d['time'] ?? '') < $to && ($d['rdate'] ?? '') . ' ' . ($d['rtime'] ?? '') > $from) $n++;
    }
    return $n;
}
function rent_free(string $cat, string $from, string $to, string $exceptRef = '', int $before = 0): bool {
    $cars = rent_conf()['cats'][$cat]['cars'] ?? 0;
    return $cars === 0 || rent_taken($cat, $from, $to, $exceptRef, $before) < $cars;
}
function rent_full_error(): BookingError { return new BookingError('Cette catégorie est complète à ces dates. Choisissez-en une autre, ou écrivez-nous sur WhatsApp.', 409, ['code' => 'full']); }

/** Réservation : catégorie + boîte + aéroport + départ et retour + sièges bébé. */
function rent_price_booking(array $in): array {
    $conf = rent_conf();
    if (!$conf['on']) throw new BookingError('Ce service n\'est pas ouvert à la réservation en ligne.', 400, ['code' => 'closed']);
    $cat = (string)($in['cat'] ?? ''); $gear = (string)($in['gear'] ?? '');
    $rate = rent_rate($conf, $cat, $gear);
    if ($rate === null) throw new BookingError('Cette voiture n\'est pas proposée en ligne. Écrivez-nous sur WhatsApp.', 400, ['code' => 'rent']);
    $air = (string)($in['air'] ?? ''); $a = in_array($air, $conf['air'], true) ? (rent_airports()[$air] ?? null) : null;
    if (!$a) throw new BookingError('Choisissez l\'aéroport de prise en charge.', 400, ['code' => 'place']);
    $d = ok_date($in['d'] ?? ''); $t = ok_time($in['t'] ?? ''); $rd = ok_date($in['rd'] ?? ''); $rt = ok_time($in['rt'] ?? '');
    if ("$rd $rt" <= "$d $t") throw new BookingError('Le retour doit être après le départ.', 400, ['code' => 'dates']);
    $limit = (new DateTime('now', new DateTimeZone('Africa/Casablanca')))->modify('+' . $conf['lead_h'] . ' hours')->format('Y-m-d H:i');
    if (!essai_bypass() && "$d $t" < $limit) throw new BookingError('La voiture se réserve au moins ' . $conf['lead_h'] . ' h à l\'avance. Pour un départ plus proche, écrivez-nous sur WhatsApp.', 400, ['code' => 'lead', 'lead' => $conf['lead_h'] * 60, 'earliest' => $limit]);
    $n = rent_days($conf, $d, $t, $rd, $rt);
    if ($n < $conf['min_days']) throw new BookingError('Location de ' . $conf['min_days'] . ' jours minimum.', 400, ['code' => 'dates']);
    if ($n > $conf['max_days']) throw new BookingError('Location de ' . $conf['max_days'] . ' jours maximum en ligne. Écrivez-nous sur WhatsApp.', 400, ['code' => 'dates']);
    $seats = (int)($in['seat'] ?? 0);
    if ($seats < 0 || $seats > $conf['max_seats']) throw new BookingError($conf['max_seats'] . ' sièges bébé au maximum.', 400, ['code' => 'seats']);
    if (empty($in['driver'])) throw new BookingError('Confirmez l\'âge et le permis du conducteur.', 400, ['code' => 'driver']);
    if (!rent_free($cat, "$d $t", "$rd $rt")) throw rent_full_error();
    $c = $conf['cats'][$cat];
    return ['kind' => 'rent', 'item_id' => $cat, 'unit_id' => $gear, 'label' => rent_label($cat, $gear), 'starts' => $d, 'ends' => $rd, 'total_c' => $n * $rate * 100,
        'details' => ['cat' => $cat, 'gear' => $gear, 'models' => implode(', ', $c['models']), 'air' => $air, 'city' => $a['city'], 'pick' => ['name' => $a['name'], 'city' => $a['city'], 'lat' => $a['lat'], 'lng' => $a['lng'], 'src' => 'base'],
            'date' => $d, 'time' => $t, 'rdate' => $rd, 'rtime' => $rt, 'trip' => 'ret', 'days' => $n, 'rate_c' => $rate * 100, 'grace_min' => $conf['grace_min'], 'child_seats' => $seats, 'franchise_eur' => $c['fr'], 'places' => $c['seats'],
            'min_age' => $conf['min_age'], 'lic_years' => $conf['lic_years'], 'cancel_days' => RENT_CANCEL_DAYS, 'sim' => 1, 'flight' => s_clean($in['flight'] ?? '', 20), 'map' => 'https://www.google.com/maps/search/?api=1&query=' . $a['lat'] . ',' . $a['lng']]];
}

/* ---------- Textes des courriers, factures et bons ---------- */
function rent_w(string $lang, string $k): string {
    static $W = [
        'fr' => ['eco' => 'Économique', 'com' => 'Compacte', 'suv' => 'SUV', 'fam' => 'Familiale', 'van' => 'Minibus', 'a' => 'automatique', 'm' => 'manuelle', 'similar' => 'ou similaire, selon disponibilité', 'days' => 'jour(s)', 'back' => 'Retour', 'seat' => 'Sièges bébé', 'ins' => 'Assurance', 'insv' => 'Tous risques, franchise de %s €', 'km' => 'Kilométrage', 'kmv' => 'Illimité', 'drv' => 'Conducteur', 'drvv' => '%1$s ans minimum, permis de plus de %2$s ans', 'docl' => 'Pièces à présenter', 'docs' => 'Permis et pièce d\'identité'],
        'en' => ['eco' => 'Economy', 'com' => 'Compact', 'suv' => 'SUV', 'fam' => 'Family', 'van' => 'Minibus', 'a' => 'automatic', 'm' => 'manual', 'similar' => 'or similar, subject to availability', 'days' => 'day(s)', 'back' => 'Return', 'seat' => 'Baby seats', 'ins' => 'Insurance', 'insv' => 'Comprehensive, €%s excess', 'km' => 'Mileage', 'kmv' => 'Unlimited', 'drv' => 'Driver', 'drvv' => 'Aged %1$s or over, licence held for more than %2$s years', 'docl' => 'Please bring', 'docs' => 'Driving licence and ID'],
        'es' => ['eco' => 'Económico', 'com' => 'Compacto', 'suv' => 'SUV', 'fam' => 'Familiar', 'van' => 'Minibús', 'a' => 'automático', 'm' => 'manual', 'similar' => 'o similar, según disponibilidad', 'days' => 'día(s)', 'back' => 'Devolución', 'seat' => 'Asientos de bebé', 'ins' => 'Seguro', 'insv' => 'A todo riesgo, franquicia de %s €', 'km' => 'Kilometraje', 'kmv' => 'Ilimitado', 'drv' => 'Conductor', 'drvv' => '%1$s años como mínimo, permiso de más de %2$s años', 'docl' => 'Documentos', 'docs' => 'Permiso de conducir y documento de identidad'],
        'ar' => ['eco' => 'اقتصادية', 'com' => 'مدمجة', 'suv' => 'دفع رباعي', 'fam' => 'عائلية', 'van' => 'حافلة صغيرة', 'a' => 'أوتوماتيكية', 'm' => 'يدوية', 'similar' => 'أو ما يماثلها حسب التوفر', 'days' => 'يوم', 'back' => 'الإرجاع', 'seat' => 'مقاعد الأطفال', 'ins' => 'التأمين', 'insv' => 'شامل، مبلغ التحمل %s يورو', 'km' => 'المسافة', 'kmv' => 'غير محدودة', 'drv' => 'السائق', 'drvv' => 'العمر %1$s سنة على الأقل ورخصة منذ أكثر من %2$s سنوات', 'docl' => 'الوثائق المطلوبة', 'docs' => 'رخصة السياقة ووثيقة الهوية'],
    ];
    $l = $W[$lang] ?? langx('rent')[$lang] ?? $W['fr'];
    return (string)($l[$k] ?? $W['fr'][$k] ?? $k);
}
function rent_label(string $cat, string $gear, string $lang = 'fr'): string { return rent_w($lang, $cat) . ' · ' . rent_w($lang, $gear); }
/** Modèles proposés, toujours suivis de « ou similaire, selon disponibilité ». */
function rent_car(array $d, string $lang = 'fr'): string { return trim((string)($d['models'] ?? '')) . ' ' . rent_w($lang, 'similar'); }
/** Nom complet de la voiture réservée, dans la langue du client. */
function rent_service(array $b, string $lang): string {
    $d = $b['d'] ?? json_decode((string)($b['details'] ?? ''), true) ?: [];
    return empty($d['models']) ? (string)$b['item_label'] : rent_label((string)$d['cat'], (string)$d['gear'], $lang) . ' · ' . rent_car($d, $lang);
}
/** Lignes du bon : [libellé, valeur]. $w : mots communs du bon dans la langue. */
function rent_voucher_rows(array $d, array $w, string $l): array {
    $T = fn(string $k) => rent_w($l, $k);
    $o = [[$w['veh'], rent_car($d, $l)],
          [$w['pickup'], $d['pick']['name'] . ' · ' . ldatetime((string)$d['date'], (string)$d['time'], $l)],
          [$T('back'), ldatetime((string)$d['rdate'], (string)$d['rtime'], $l)],
          [$w['dur'], (int)$d['days'] . ' ' . $T('days')]];
    if (!empty($d['child_seats'])) $o[] = [$T('seat'), (string)(int)$d['child_seats']];
    if (!empty($d['flight'])) $o[] = [$w['flight'], $d['flight']];
    $o[] = [$T('ins'), sprintf($T('insv'), (string)(int)$d['franchise_eur'])];
    $o[] = [$T('km'), $T('kmv')];
    $o[] = [$T('drv'), sprintf($T('drvv'), (string)(int)$d['min_age'], (string)(int)$d['lic_years'])];
    $o[] = [$T('docl'), $T('docs')];
    return $o;
}
/** Résumé pour l'équipe (courriels internes). */
function rent_team_text(array $d): string {
    return 'Voiture : ' . rent_label((string)$d['cat'], (string)$d['gear']) . ' · ' . $d['models'] . " ou similaire, selon disponibilité\nLivraison : " . $d['pick']['name'] . ' · ' . $d['date'] . ' ' . $d['time'] . "\nRetour : " . $d['rdate'] . ' ' . $d['rtime'] . ' · ' . (int)$d['days'] . " jour(s)\n"
        . 'Sièges bébé : ' . (int)($d['child_seats'] ?? 0) . (!empty($d['flight']) ? "\nVol : " . $d['flight'] : '') . "\nCarte : " . ($d['map'] ?? '') . "\n";
}
/** Écart de prix (centimes) quand les dates changent : même tarif journalier que le jour de la réservation, remise du code dans la même proportion. Lance BookingError si la période ne va pas. */
function rent_delta(array $b, array $all, string $errDate, string $errBusy): int {
    $d = $b['d'] ?? []; $conf = rent_conf(); $conf['grace_min'] = (int)($d['grace_min'] ?? $conf['grace_min']);
    $n = rent_days($conf, (string)$all['date'], (string)$all['time'], (string)$all['rdate'], (string)$all['rtime']);
    if ($n < 1 || $n > $conf['max_days']) throw new BookingError($errDate);
    if (!rent_free((string)$b['item_id'], $all['date'] . ' ' . $all['time'], $all['rdate'] . ' ' . $all['rtime'], (string)$b['ref'])) throw new BookingError($errBusy, 409, ['code' => 'busy']);
    $full = (int)$b['total_c'] + (int)($b['promo_c'] ?? 0); $k = (int)($b['promo_c'] ?? 0) > 0 && $full > 0 ? (int)$b['total_c'] / $full : 1.0;
    return (int)round(($n - (int)($d['days'] ?? $n)) * (int)($d['rate_c'] ?? 0) * $k);
}

/* ---------- Administration : Location de voitures ---------- */
/** Livraisons et retours à venir. Sans montants. Réservé aux comptes qui voient déjà les réservations. */
function rent_upcoming(int $days = 30): array {
    $a = today_ma(); $z = ics_add_days($a, $days); $o = [];
    foreach (q("SELECT * FROM bookings WHERE kind='rent' AND status='paid' AND " . SV_SQL_REAL . ' AND starts_on<=? AND ends_on>=?', [$z, $a])->fetchAll() as $b) {
        $d = json_decode((string)$b['details'], true) ?: [];
        foreach ([['Livraison', 'date', 'time'], ['Retour', 'rdate', 'rtime']] as [$t, $kd, $kt]) if (($d[$kd] ?? '') >= $a && ($d[$kd] ?? '') <= $z)
            $o[] = ['at' => $d[$kd] . ' ' . ($d[$kt] ?? ''), 'what' => $t, 'ref' => (string)$b['ref'], 'name' => (string)$b['customer_name'], 'phone' => (string)$b['phone'], 'car' => (string)$b['item_label'], 'place' => (string)($d['pick']['name'] ?? ''), 'seats' => (int)($d['child_seats'] ?? 0), 'flight' => $kd === 'date' ? (string)($d['flight'] ?? '') : ''];
    }
    usort($o, fn($x, $y) => strcmp($x['at'], $y['at']));
    return $o;
}
function rent_save(array $p, array $u): string {
    $d = ['on' => !empty($p['on']), 'cats' => [], 'air' => [], 'o' => 98];
    foreach (array_keys(RENT_DEF) as $k) $d[$k] = (int)round((float)str_replace(',', '.', (string)($p[$k] ?? RENT_DEF[$k])));
    $d['lessor'] = s_clean($p['lessor'] ?? '', 160);
    $all = rent_airports(); foreach ((array)($p['air'] ?? []) as $a) if (is_string($a) && isset($all[$a])) $d['air'][] = $a;
    foreach (RENT_CATS as $id => $def) {
        $r = is_array($p['c'][$id] ?? null) ? $p['c'][$id] : [];
        foreach (['auto', 'man'] as $k) if (trim((string)($r[$k] ?? '')) !== '' && rent_num($r[$k]) === null) return 'Prix invalide pour « ' . $def['n'] . ' ».';
        $m = rent_num($r['man'] ?? ''); $a = rent_num($r['auto'] ?? '');
        $d['cats'][$id] = ['on' => !empty($r['on']), 'auto' => $a !== null ? (int)round($a) : '', 'man' => $m !== null ? (int)round($m) : '', 'ga' => !empty($r['ga']), 'gm' => !empty($r['gm']),
            'seats' => (int)($r['seats'] ?? $def['seats']), 'fr' => (int)($r['fr'] ?? $def['fr']), 'cars' => (int)($r['cars'] ?? 0)];
    }
    if (!$d['air']) return 'Gardez au moins un aéroport.';
    doc_put('rent', 'conf', $d, (string)$u['username']);
    audit('location_reglages', $u, 'rent', 'conf', 'Location de voitures : prix et règles mis à jour');
    return '';
}
function rent_admin_page(array $u): never {
    $err = ''; $ok = ''; $edit = can_edit($u);
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée : rechargez la page.';
        elseif (!$edit) $err = 'Votre rôle est en lecture seule.';
        elseif (($err = rent_save($_POST, $u)) === '') $ok = 'Enregistré. Le site utilise ces prix tout de suite.';
    }
    $c = rent_conf(); $ro = $edit ? '' : ' disabled';
    $in = fn(string $n, $v, string $lab, string $ph = '') => '<input name="' . h($n) . '" inputmode="numeric" aria-label="' . h($lab) . '" value="' . h($v === null ? '' : (string)(int)$v) . '" placeholder="' . h($ph) . '"' . $ro . '>';
    $ck = fn(string $n, bool $on, string $lab) => '<label class="chk"><input type="checkbox" name="' . h($n) . '" value="1"' . ($on ? ' checked' : '') . $ro . '> ' . h($lab) . '</label>';
    $rows = '';
    foreach ($c['cats'] as $id => $x) {
        $calc = ['on' => true, 'ga' => true, 'gm' => true] + $x; $cc = $c; $cc['cats'][$id] = $calc;
        $rows .= '<tr><td><b>' . h($x['n']) . '</b><br><small class="notranslate">' . h(implode(', ', $x['models'])) . '</small><br>' . $ck("c[$id][on]", $x['on'], 'En ligne') . '</td>'
            . '<td>' . $in("c[$id][man]", $x['man'], 'Prix en boîte manuelle', (string)rent_rate($cc, $id, 'm')) . $ck("c[$id][gm]", $x['gm'], 'Proposée') . '</td>'
            . '<td>' . $in("c[$id][auto]", $x['auto'], 'Prix en boîte automatique', (string)rent_rate($cc, $id, 'a')) . $ck("c[$id][ga]", $x['ga'], 'Proposée') . '</td>'
            . '<td>' . $in("c[$id][fr]", $x['fr'], 'Franchise') . '</td><td>' . $in("c[$id][seats]", $x['seats'], 'Places') . '</td><td>' . $in("c[$id][cars]", $x['cars'] ?: null, 'Voitures disponibles', '∞') . '</td></tr>';
    }
    $air = ''; foreach (rent_airports() as $id => $l) $air .= '<label class="chk"><input type="checkbox" name="air[]" value="' . h($id) . '"' . (in_array($id, $c['air'], true) ? ' checked' : '') . $ro . '> <span class="notranslate">' . h($l['city']) . '</span></label>';
    $f = fn(string $k, string $lab, string $hint = '') => '<label class="sv-f"><span>' . $lab . '</span><input name="' . $k . '" inputmode="numeric" value="' . (int)$c[$k] . '"' . $ro . '>' . ($hint !== '' ? '<small>' . $hint . '</small>' : '') . '</label>';
    $up = '';
    if (sup_allows($u, 'resa')) {   // noms et téléphones : seulement pour les comptes qui ont accès aux réservations
        foreach (rent_upcoming() as $r) $up .= '<tr><td class="nw"><b>' . h(fdate(substr($r['at'], 0, 10)) . ' ' . substr($r['at'], 11)) . '</b><br>' . h($r['what']) . '</td><td>' . h($r['car']) . ($r['seats'] ? '<br><small>Sièges bébé : ' . $r['seats'] . '</small>' : '') . '</td><td>' . h($r['place']) . ($r['flight'] !== '' ? '<br><small>Vol : ' . h($r['flight']) . '</small>' : '') . '</td><td><a href="/reservations/' . h($r['ref']) . '">' . h($r['name']) . '</a><br><small>' . h($r['phone']) . '</small></td></tr>';
        $up = '<h2>Livraisons et retours</h2>' . ($up !== '' ? '<div class="tw"><table class="mx"><thead><tr><th>Quand</th><th>Voiture</th><th>Lieu</th><th>Client</th></tr></thead><tbody>' . $up . '</tbody></table></div>' : '<p class="pg-s">Rien de prévu dans les 30 prochains jours.</p>');
    }
    $inner = '<h1>Location de voitures</h1>' . nt_flash($err, $ok) . '<p class="pg-s">Le client réserve une catégorie, livrée et rendue à l\'aéroport.</p>' . $up
      . '<form method="post" class="rn"><input type="hidden" name="csrf" value="' . h(csrf()) . '">'
      . '<div class="tr-gc"><label class="ch-sw row"><span><b>Réservation en ligne</b><small>Le service est ouvert aux clients du site</small></span><input type="checkbox" role="switch" name="on" value="1"' . ($c['on'] ? ' checked' : '') . $ro . '></label></div>'
      . '<h2>Prix par 24 heures (MAD)</h2><p><small>Remplissez un seul des deux prix : l\'autre se calcule et s\'affiche en gris.</small></p>'
      . '<div class="tw"><table class="mx"><thead><tr><th>Catégorie</th><th>Manuelle</th><th>Automatique</th><th>Franchise (€)</th><th>Places</th><th>Voitures</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
      . '<p><small>Voitures : nombre disponible en même temps. Vide = sans limite.</small></p>'
      . '<h2>Règles</h2><div class="sv-sec sv-2">' . $f('off_pct', 'Écart entre manuelle et automatique (%)', 'Manuelle = automatique moins cet écart. Si seule la manuelle a un prix, automatique = manuelle plus cet écart.')
      . $f('grace_min', 'Retard de courtoisie au retour (minutes)', 'Au-delà, une journée de plus est comptée.') . $f('min_days', 'Durée minimum (jours)') . $f('max_days', 'Durée maximum en ligne (jours)')
      . $f('lead_h', 'Délai minimum avant la livraison (heures)') . $f('max_seats', 'Sièges bébé, au maximum') . $f('min_age', 'Âge minimum du conducteur') . $f('lic_years', 'Années de permis') . '</div>'
      . '<h2>Conditions et contrat</h2><p><small>Le client accepte ces conditions à la réservation et les reçoit dans son contrat. <a href="' . h(public_base()) . '/conditions/location" target="_blank" rel="noopener">Lire les conditions</a></small></p><div class="sv-sec sv-2">'
      . $f('guar', 'Garantie à la remise des clés (€)', '0 = aucune garantie, et rien n\'en est dit au client.') . $f('fine_fee', 'Frais par amende traitée (MAD)', '0 = aucun frais.')
      . $f('wait_min', 'Attente du client à l\'aéroport (minutes)') . $f('report_h', 'Délai pour déclarer un accident (heures)')
      . '<label class="sv-f"><span>Société qui fournit les voitures</span><input name="lessor" maxlength="160" value="' . h($c['lessor']) . '"' . $ro . '><small>À remplir si les voitures sont à une autre société. Elle figure sur le contrat.</small></label></div>'
      . '<h2>Aéroports</h2><div class="rn-air">' . $air . '</div>'
      . ($edit ? '<div class="sv-save"><button class="sv-btn">Enregistrer</button></div>' : '') . '</form>'
      . '<style>.rn{margin-top:26px}.rn .mx td{vertical-align:top}.rn .mx input[inputmode]{width:92px}.rn .chk{white-space:nowrap;font-size:13px;margin-top:6px;display:inline-flex;gap:6px;align-items:center}.rn-air{display:flex;flex-wrap:wrap;gap:6px 20px}</style>';
    shell($u, 'rent', 'Location de voitures', $inner);
}
