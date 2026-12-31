<?php
declare(strict_types=1);
/* Gains des chauffeurs (la « banque » de l'application).
   Règle d'or : RIEN n'apparaît chez le chauffeur tant que la direction n'a pas validé. Une ligne du registre (bank_lines) n'existe que validée ;
   ce qui attend (service terminé, commission déclarée, commission ambassadeur) vit ailleurs et n'est visible que de la direction.
   Rien ne se supprime : une erreur se corrige par une ligne d'annulation. Toute somme est en centimes de MAD.
   Paiement chaque lundi : ce qui est validé du lundi au dimanche est versé le lundi suivant (bank_pay_on). */

const BANK_KINDS = ['task' => 'Service', 'ci' => 'Check-in', 'co' => 'Check-out', 'collab' => 'Commission collaboration', 'amb' => 'Commission code promo', 'adj' => 'Ajustement', 'rev' => 'Annulation'];
const BANK_AIR_C = 4000;          /* aéroport, dans la même ville : 40 MAD */
const BANK_CITY_C = 2500;         /* trajet en ville : 25 MAD */
const BANK_TRIPS = ['depart' => BANK_AIR_C, 'arrive' => BANK_AIR_C, 'ville' => BANK_CITY_C];
const BANK_DEFAULTS = ['ci_c' => 5000, 'co_c' => 5000, 'collab_pct' => 50, 'amb_bp' => 1000, 'amb_off' => 20, 'def' => BANK_TRIPS];
/* Bonus des transferts entre villes : tant par tranche de 50 km (aller simple), arrondi à la dizaine de MAD inférieure, avec un minimum.
   Une destination de la liste peut porter un montant fixé à la main ; sans montant, la formule s'applique. km = route réelle depuis Marrakech. */
const BANK_KM_RATE_C = 3500;
const BANK_KM_MIN_C = 10000;
const BANK_DESTS = [
    ['n' => 'Chez Ali', 'lat' => 31.7068, 'lng' => -8.0563, 'km' => 15, 'amount_c' => null],
    ['n' => 'Agafay', 'lat' => 31.4446, 'lng' => -8.2433, 'km' => 37, 'amount_c' => null],
    ['n' => 'Ourika', 'lat' => 31.2256, 'lng' => -7.6756, 'km' => 63, 'amount_c' => null],
    ['n' => 'Ouzoud', 'lat' => 32.0150, 'lng' => -6.7190, 'km' => 160, 'amount_c' => 15000],
    ['n' => 'Essaouira', 'lat' => 31.5085, 'lng' => -9.7595, 'km' => 183, 'amount_c' => 15000],
    ['n' => 'Ouarzazate', 'lat' => 30.9189, 'lng' => -6.8934, 'km' => 196, 'amount_c' => null],
    ['n' => 'Casablanca aéroport', 'lat' => 33.3675, 'lng' => -7.5898, 'km' => 226, 'amount_c' => null],
    ['n' => 'Casablanca centre', 'lat' => 33.5950, 'lng' => -7.6187, 'km' => 242, 'amount_c' => null],
    ['n' => 'Agadir', 'lat' => 30.4278, 'lng' => -9.5981, 'km' => 250, 'amount_c' => null],
    ['n' => 'Rabat', 'lat' => 34.0209, 'lng' => -6.8416, 'km' => 320, 'amount_c' => 20000],
    ['n' => 'Merzouga', 'lat' => 31.0994, 'lng' => -4.0127, 'km' => 553, 'amount_c' => 30000],
    ['n' => 'Chefchaouen', 'lat' => 35.1688, 'lng' => -5.2636, 'km' => 569, 'amount_c' => 45000],
    ['n' => 'Tanger', 'lat' => 35.7673, 'lng' => -5.7998, 'km' => 579, 'amount_c' => null],
];

function bank_ensure(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $p = db();
    try {
        $p->exec("CREATE TABLE IF NOT EXISTS bank_lines (id $ai, ukey VARCHAR(100) NOT NULL UNIQUE, driver_id INT NOT NULL, kind VARCHAR(8) NOT NULL, ev VARCHAR(64) NOT NULL DEFAULT '', ref VARCHAR(16) NOT NULL DEFAULT '', label VARCHAR(200) NOT NULL DEFAULT '', service_day VARCHAR(10) NOT NULL DEFAULT '', amount_c INT NOT NULL, pay_on VARCHAR(10) NOT NULL, payout_id INT NULL, approved_by VARCHAR(40) NOT NULL DEFAULT '', approved_at VARCHAR(19) NOT NULL)$eng");
        $p->exec("CREATE TABLE IF NOT EXISTS bank_collab (id $ai, driver_id INT NOT NULL, ev VARCHAR(64) NOT NULL DEFAULT '', concept VARCHAR(80) NOT NULL, received_c INT NOT NULL, status VARCHAR(8) NOT NULL DEFAULT 'pending', pct INT NOT NULL DEFAULT 50, created_at VARCHAR(19) NOT NULL, decided_by VARCHAR(40) NOT NULL DEFAULT '', decided_at VARCHAR(19) NULL)$eng");
        $p->exec("CREATE TABLE IF NOT EXISTS bank_vals (ev VARCHAR(64) NOT NULL PRIMARY KEY, amount_c INT NOT NULL, by_user VARCHAR(40) NOT NULL DEFAULT '', at_ts VARCHAR(19) NOT NULL)$eng");
        $p->exec("CREATE TABLE IF NOT EXISTS bank_payouts (id $ai, driver_id INT NOT NULL, pay_on VARCHAR(10) NOT NULL, amount_c INT NOT NULL, paid_on VARCHAR(10) NOT NULL, note VARCHAR(160) NOT NULL DEFAULT '', created_by VARCHAR(40) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL)$eng");
    } catch (Throwable $e) {}
    foreach (['CREATE INDEX idx_bank_lines_d ON bank_lines (driver_id, pay_on)'] as $ix) { try { $p->exec($ix); } catch (Throwable $e) {} }
}

/* ---------- Réglages : tarifs fixes, parts, valeur par défaut d'un type de service ---------- */
/* Une seule fois (31-dic) : 40 MAD aéroport et 25 MAD en ville remplacent les montants enregistrés avant. Les gains déjà validés ne bougent pas ;
   les montants « prévus » recopiés d'office à l'attribution (ancien tarif) sont oubliés pour que le nouveau s'applique. */
function bank_trip_migrate(bool $again = false): void {
    static $done = false; if ($done && !$again) return; $done = true;
    $c = json_decode((string)nt_meta_get('bank_conf'), true); $c = is_array($c) ? $c : [];
    if (!empty($c['trip_v'])) return;
    bank_ensure(); $old = is_array($c['def'] ?? null) ? $c['def'] : [];
    foreach (q('SELECT ev, amount_c FROM bank_vals')->fetchAll() as $r) {
        if (q('SELECT 1 FROM bank_lines WHERE ukey=?', ['task:' . $r['ev']])->fetch()) continue;
        $info = bank_task_info((string)$r['ev']); if (!$info || !isset(BANK_TRIPS[$info['kc']])) continue;
        $auto = [$old[$info['kc']] ?? null]; if ($info['kc'] !== 'ville') $auto[] = 5000;
        foreach ($auto as $v) if ($v !== null && (int)$v === (int)$r['amount_c']) { q('DELETE FROM bank_vals WHERE ev=?', [$r['ev']]); break; }
    }
    $c['def'] = array_replace($old, BANK_TRIPS); $c['trip_v'] = 1;
    nt_meta_set('bank_conf', json_encode($c));
}
function bank_conf(): array {
    bank_trip_migrate();
    $c = json_decode((string)nt_meta_get('bank_conf'), true);
    $c = is_array($c) ? $c : [];
    $o = array_replace(BANK_DEFAULTS, array_intersect_key($c, BANK_DEFAULTS));
    $o['def'] = is_array($c['def'] ?? null) ? $c['def'] : BANK_DEFAULTS['def'];
    foreach ($o['def'] as $k => $v) if (!isset(TC_KINDS[$k]) || $v === null || $v === '') unset($o['def'][$k]); else $o['def'][$k] = max(0, (int)$v);
    foreach (['ci_c', 'co_c'] as $k) $o[$k] = max(0, (int)$o[$k]);
    $o['routes'] = []; $o['exc'] = [];
    $end = function ($e) { $t = ($e['t'] ?? '') === 'place' ? 'place' : 'city'; $v = $t === 'place' ? preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($e['v'] ?? ''))) : trim((string)($e['v'] ?? '')); return $v === '' ? null : ['t' => $t, 'v' => mb_substr($v, 0, 60)]; };
    foreach (is_array($c['routes'] ?? null) ? $c['routes'] : [] as $r) {
        $f = $end($r['from'] ?? []); $t = $end($r['to'] ?? []); $a = (int)($r['amount_c'] ?? -1);
        if ($f && $t && $a >= 0 && $a <= 10000000) $o['routes'][] = ['from' => $f, 'to' => $t, 'amount_c' => $a, 'both' => !in_array($r['both'] ?? true, [false, 0, '0'], true)];
    }
    foreach (is_array($c['exc'] ?? null) ? $c['exc'] : [] as $id => $a) if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', (string)$id) && is_numeric($a) && (int)$a >= 0 && (int)$a <= 10000000) $o['exc'][(string)$id] = (int)$a;
    $o['collab_pct'] = max(0, min(100, (int)$o['collab_pct'])); $o['amb_bp'] = max(0, min(5000, (int)$o['amb_bp'])); $o['amb_off'] = max(1, min(100, (int)$o['amb_off']));
    $new = isset($c['km_rate_c']);   /* réglages jamais enregistrés au nouveau format : l'aéroport laissé à l'ancienne valeur d'origine (50) passe à 40 */
    if (!$new) foreach (['depart', 'arrive'] as $k) if (($o['def'][$k] ?? null) === 5000) $o['def'][$k] = BANK_AIR_C;
    $o['km_rate_c'] = $new ? max(0, min(1000000, (int)$c['km_rate_c'])) : BANK_KM_RATE_C;
    $o['km_min_c'] = isset($c['km_min_c']) ? max(0, min(1000000, (int)$c['km_min_c'])) : BANK_KM_MIN_C;
    $o['dests'] = [];
    foreach (is_array($c['dests'] ?? null) ? $c['dests'] : BANK_DESTS as $d) {
        $n = s_clean((string)($d['n'] ?? ''), 60); $la = (float)($d['lat'] ?? 0); $ln = (float)($d['lng'] ?? 0); $km = (int)round((float)($d['km'] ?? 0)); $a = $d['amount_c'] ?? null;
        if ($n === '' || abs($la) > 90 || abs($ln) > 180 || ($la == 0.0 && $ln == 0.0) || $km < 1 || $km > 5000 || count($o['dests']) >= 80) continue;
        $o['dests'][] = ['n' => $n, 'lat' => $la, 'lng' => $ln, 'km' => $km, 'amount_c' => ($a === null || $a === '' || !is_numeric($a) || (int)$a < 0 || (int)$a > 10000000) ? null : (int)$a];
    }
    return $o;
}
/** Valeur prévue pour un type de service (code TC_KINDS) : null = variable, la direction la fixe à la validation. */
function bank_default_c(string $kc, ?array $conf = null, ?array $info = null): ?int {
    $conf ??= bank_conf();
    if ($info && ($v = bank_fixed_c($info, $conf)) !== null) return $v;
    if ($kc === 'ci') return $conf['ci_c'];
    if ($kc === 'co') return $conf['co_c'];
    return $conf['def'][$kc] ?? null;
}

/** Importe fijado para ESE trayecto (Marrakech ↔ aeropuerto…) o para ESA excursión en Tarifs ; null = nada fijado, vale el del tipo de servicio. */
function bank_fixed_c(array $info, array $conf): ?int {
    if ($info['kc'] === 'exc' && isset($conf['exc'][$info['item']])) return $conf['exc'][$info['item']];
    $p = $info['pts'] ?? null; if (!$p) return null;
    $c1 = norm_txt(city_of($p[0], $p[1])); $c2 = norm_txt(city_of($p[2], $p[3]));
    foreach ($conf['routes'] as $r) {
        if (tarif_end_at($r['from'], $p[0], $p[1], $c1) && tarif_end_at($r['to'], $p[2], $p[3], $c2)) return $r['amount_c'];
        if ($r['both'] && tarif_end_at($r['from'], $p[2], $p[3], $c2) && tarif_end_at($r['to'], $p[0], $p[1], $c1)) return $r['amount_c'];
    }
    $km = (float)($info['km'] ?? 0); if ($km <= 0) $km = (float)haversine_km([$p[0], $p[1]], [$p[2], $p[3]]);
    if ($m = bank_dest_match($p, $conf)) {
        [$d, $other] = $m;
        if ($d['amount_c'] !== null) return $d['amount_c'];
        return bank_km_bonus_c($other === 'marrakech' ? (float)$d['km'] : $km, $conf);   /* depuis Marrakech : le même chiffre que dans la liste */
    }
    if (in_array($info['kc'], ['depart', 'arrive'], true) && $c1 !== '' && $c1 === $c2) return null;   /* aéroport de la ville : le montant fixe du type de service */
    if ($c1 !== $c2 || $km >= 25) return bank_km_bonus_c($km, $conf);
    return null;
}
/** Bonus d'un trajet de $km kilomètres (aller simple) : tant par 50 km, arrondi à la dizaine de MAD inférieure, jamais sous le minimum. */
function bank_km_bonus_c(float $km, array $conf): int {
    $v = intdiv((int)floor(max(0.0, $km) * $conf['km_rate_c'] / 50 + 0.0001), 1000) * 1000;
    return max($v, (int)$conf['km_min_c']);
}
function bank_gc_km(float $la1, float $ln1, float $la2, float $ln2): float {
    $r = fn($x) => $x * M_PI / 180; $h = sin($r($la2 - $la1) / 2) ** 2 + cos($r($la1)) * cos($r($la2)) * sin($r($ln2 - $ln1) / 2) ** 2;
    return 2 * 6371 * asin(min(1.0, sqrt($h)));
}
/** La destination de la liste que touche ce trajet par UN de ses deux bouts, ou null. Renvoie [destination, ville normalisée de l'autre bout].
    Le rayon se resserre quand l'autre bout est proche (un hôtel voisin d'une destination ne la « touche » pas pour un simple trajet en ville). */
function bank_dest_match(array $p, array $conf): ?array {
    $best = null; $bd = 1e9;
    foreach ([[0, 1, 2, 3], [2, 3, 0, 1]] as [$a, $b, $c, $e]) foreach ($conf['dests'] as $d) {
        $dd = bank_gc_km($p[$a], $p[$b], $d['lat'], $d['lng']); $od = bank_gc_km($p[$c], $p[$e], $d['lat'], $d['lng']);
        if ($dd <= min(8.0, $od * 0.25) && $dd < $bd) { $bd = $dd; $best = [$d, norm_txt(city_of($p[$c], $p[$e]))]; }
    }
    return $best;
}

/* ---------- Semaines : on valide du lundi au dimanche, on paie le lundi suivant ---------- */
function bank_monday(string $day): string { $d = new DateTime($day); $d->modify('-' . ((int)$d->format('N') - 1) . ' days'); return $d->format('Y-m-d'); }
function bank_pay_on(string $day): string { return ics_add_days(bank_monday($day), 7); }
function bank_amount_in($v): ?int {
    $s = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim((string)$v));
    if ($s === '' || !is_numeric($s)) return null;
    $f = (float)$s; if (abs($f) > 100000) return null;
    return (int)round($f * 100);
}

/* ---------- Un service, retrouvé par son identifiant ---------- */
function bank_task_info(string $ev): ?array {
    if (!preg_match('/^(SV-[A-Z0-9]{7})(-out|-back|-co)?$/', $ev, $m)) return null;
    $b = booking_get($m[1]); if (!$b) return null;
    $d = json_decode((string)$b['details'], true) ?: []; $suf = $m[2] ?? '';
    $kc = tc_kind_code((string)$b['kind'], $d, $suf === '-back' ? 'back' : 'out', $suf === '-co');
    $day = (string)$b['starts_on'];
    if ($b['kind'] === 'acc' && $suf === '-co') $day = (string)$b['ends_on'];
    if ($b['kind'] === 'transfer' && $suf === '-back' && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($d['rdate'] ?? ''))) $day = (string)$d['rdate'];
    $label = (string)$b['item_label'];
    if ($b['kind'] === 'transfer') { [$f, $t] = [(string)($d['from']['name'] ?? '?'), (string)($d['to']['name'] ?? '?')]; if ($suf === '-back') [$f, $t] = [$t, $f]; $label = $f . ' → ' . $t; }
    $pts = null;
    if ($b['kind'] === 'transfer' && isset($d['from']['lat'], $d['from']['lng'], $d['to']['lat'], $d['to']['lng'])) $pts = [(float)$d['from']['lat'], (float)$d['from']['lng'], (float)$d['to']['lat'], (float)$d['to']['lng']];
    return ['item' => (string)$b['item_id'], 'pts' => $pts, 'km' => $b['kind'] === 'transfer' && is_numeric($d['km'] ?? null) ? (float)$d['km'] : 0.0, 'ev' => $ev, 'ref' => (string)$b['ref'], 'kc' => $kc, 'label' => $label, 'day' => $day, 'client' => (string)$b['customer_name'], 'test' => b_test($b)];
}
function bank_driver_by_id(int $id): ?array { $u = q("SELECT * FROM cal_users WHERE id=? AND role='driver'", [$id])->fetch(); return $u ?: null; }
function bank_drivers(): array { return q("SELECT * FROM cal_users WHERE role='driver' ORDER BY active DESC, name, username")->fetchAll(); }

/* ---------- Gain prévu dès l'attribution du chauffeur (le même champ servira à la validation) ---------- */
/** Gain prévu d'un service : celui fixé à l'attribution, sinon le gain fixe du trajet/de l'excursion, sinon la valeur du type de service ; null = à fixer à la validation. */
function bank_plan_c(string $ev): ?int {
    bank_ensure(); $info = bank_task_info($ev); if (!$info) return null;
    $cur = q('SELECT amount_c FROM bank_vals WHERE ev=?', [$ev])->fetch();
    return $cur ? (int)$cur['amount_c'] : bank_default_c($info['kc'], null, $info);
}
/** Fixe (ou efface, avec '') le gain prévu à l'attribution. Seulement avant validation : un service déjà au registre ne bouge plus. Retourne un message d'erreur ou null. */
function bank_plan_set(string $ev, string $raw, string $by): ?string {
    bank_ensure(); if (!bank_task_info($ev)) return 'Service introuvable.';
    $raw = trim($raw);
    if (q('SELECT 1 FROM bank_lines WHERE ukey=?', ['task:' . $ev])->fetch()) return 'Ce service est déjà validé.';
    if ($raw === '') { q('DELETE FROM bank_vals WHERE ev=?', [$ev]); app_rev_bump(); return null; }
    $a = bank_amount_in($raw); if ($a === null || $a < 0) return 'Montant invalide.';
    q('DELETE FROM bank_vals WHERE ev=?', [$ev]);
    q('INSERT INTO bank_vals (ev,amount_c,by_user,at_ts) VALUES (?,?,?,?)', [$ev, $a, mb_substr($by, 0, 40), now_utc()]);
    app_rev_bump();
    return null;
}

/* ---------- Écriture au registre (unique par clé : jamais deux fois la même chose) ---------- */
function bank_post(int $driver, string $kind, string $ukey, string $ev, string $ref, string $label, string $day, int $amount, string $by): ?int {
    bank_ensure();
    if (!isset(BANK_KINDS[$kind])) return null;
    $rf = $ref !== '' ? $ref : (preg_match('/^(SV-[A-Z0-9]{7})/', $ev, $mm) ? $mm[1] : '');
    if ($rf !== '' && ($tb = booking_get($rf)) && b_test($tb) && !essai_env()) return null;   // un servicio de ENSAYO nunca genera ganancias reales
    $now = now_utc(); $pay = bank_pay_on(today_ma());
    try {
        q('INSERT INTO bank_lines (ukey,driver_id,kind,ev,ref,label,service_day,amount_c,pay_on,approved_by,approved_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
          [substr($ukey, 0, 100), $driver, $kind, $ev, $ref, mb_substr($label, 0, 200), $day, $amount, $pay, mb_substr($by, 0, 40), $now]);
    } catch (Throwable $e) { return null; }
    $id = (int)db()->lastInsertId();
    app_rev_bump();
    return $id;
}

/* ---------- Services terminés qui attendent la validation de la direction ---------- */
/** À appeler par l'application quand une tâche est confirmée par l'administration, ou depuis la page « À valider ». $amountC null = valeur prévue. Renvoie un message d'erreur ou null. */
function bank_confirm_task(string $ev, string $by, ?int $amountC = null, ?array $driver = null): ?string {
    bank_ensure();
    $info = bank_task_info($ev); if (!$info) return 'Service introuvable.';
    if ($info['test'] && !essai_env()) return null;   // ensayo: se valida el servicio, pero no hay ganancia que anotar
    if (!$driver) $driver = bank_ev_driver($ev);
    if (!$driver) return 'Aucun chauffeur sur ce service.';
    $amountC ??= bank_default_c($info['kc'], null, $info);
    if ($amountC === null) return 'Indiquez ce que ce service rapporte au chauffeur.';
    $kind = in_array($info['kc'], ['ci', 'co'], true) ? $info['kc'] : 'task';
    $id = bank_post((int)$driver['id'], $kind, 'task:' . $ev, $ev, $info['ref'], ($kind === 'task' ? (TC_KINDS[$info['kc']][0] ?? 'Service') . ' · ' : (BANK_KINDS[$kind] . ' · ')) . $info['label'], $info['day'], $amountC, $by);
    return $id ? null : 'Déjà validé.';
}
function bank_ev_driver(string $ev): ?array {
    try { $t = q('SELECT uid FROM app_task WHERE ev=?', [$ev])->fetch(); if ($t && (int)$t['uid']) { $u = bank_driver_by_id((int)$t['uid']); if ($u) return $u; } } catch (Throwable $e) {}
    $r = q('SELECT by_user FROM app_svc WHERE ev=?', [$ev])->fetch();
    if ($r && (string)$r['by_user'] !== '') { $u = q("SELECT * FROM cal_users WHERE username=? AND role='driver'", [$r['by_user']])->fetch(); if ($u) return $u; }
    $w = q('SELECT who FROM cal_assign WHERE ev=?', [$ev])->fetch();
    return $w ? app_driver_user((string)$w['who']) : null;
}
function bank_pending_tasks(): array {
    bank_ensure(); ensure_app_schema();
    $out = []; $conf = bank_conf(); $seen = [];
    $evs = [];
    try { foreach (q("SELECT ev FROM app_task WHERE status='ok' ORDER BY ok_at DESC LIMIT 200")->fetchAll() as $r) $evs[] = (string)$r['ev']; } catch (Throwable $e) {}
    foreach ($evs as $ev) if (!q('SELECT 1 FROM bank_lines WHERE ukey=?', ['task:' . $ev])->fetch()) $seen[$ev] = 1;
    foreach (q("SELECT s.ev FROM app_svc s WHERE s.state='done' AND NOT EXISTS (SELECT 1 FROM bank_lines l WHERE l.ukey=" . (is_mysql() ? "CONCAT('task:', s.ev)" : "('task:' || s.ev)") . ') ORDER BY s.ended_at DESC LIMIT 200')->fetchAll() as $r) {
        try { $tk = q('SELECT status FROM app_task WHERE ev=?', [$r['ev']])->fetch(); if ($tk && $tk['status'] !== 'ok') continue; } catch (Throwable $e) {}   // dossier par étapes en cours de contrôle : il se valide là-bas, pas ici
        $seen[(string)$r['ev']] = 1;
    }
    foreach (array_keys($seen) as $ev) {
        $info = bank_task_info($ev); if (!$info || ($info['test'] && !essai_env())) continue;
        $drv = bank_ev_driver($info['ev']); if (!$drv) continue;
        $out[] = $info + ['driver' => $drv, 'def' => bank_default_c($info['kc'], $conf, $info)];
    }
    return $out;
}

/** Trajets déjà validés dont le montant n'est pas celui du tarif (aéroport / ville). Rien ne change sans un clic de la direction. */
function bank_off_tasks(): array {
    bank_ensure(); $out = []; $conf = bank_conf();
    foreach (q("SELECT * FROM bank_lines l WHERE kind='task' ORDER BY service_day DESC, id DESC LIMIT 600")->fetchAll() as $l) {
        $info = bank_task_info((string)$l['ev']); if (!$info || !isset(BANK_TRIPS[$info['kc']]) || bank_fixed_c($info, $conf) !== null) continue;
        $want = $conf['def'][$info['kc']] ?? null; if ($want === null || $want === (int)$l['amount_c']) continue;
        if (q('SELECT 1 FROM bank_lines WHERE ukey=? OR ukey=?', ['rev:' . $l['id'], 'fix:' . $l['ev']])->fetch()) continue;
        $out[] = ['line' => $l, 'info' => $info, 'want' => $want];
    }
    return $out;
}
/** La correction est une ligne de plus (la différence) : l'apport d'origine reste au registre. */
function bank_fix(string $ev, string $by): ?string {
    foreach (bank_off_tasks() as $o) if ((string)$o['line']['ev'] === $ev) {
        $l = $o['line'];
        $id = bank_post((int)$l['driver_id'], 'adj', 'fix:' . $ev, $ev, (string)$l['ref'], 'Correction · ' . $o['info']['label'], (string)$l['service_day'], $o['want'] - (int)$l['amount_c'], $by);
        return $id ? null : 'Déjà corrigé.';
    }
    return 'Rien à corriger.';
}

/* ---------- Enganche con la confirmación de tareas (hilo del viaje por etapas: app_task, admin/src/task.php) ---------- */
/** Campo que la pantalla de confirmación pinta: lo que rapporta la tarea al chófer. */
function bank_task_field(array $task): string {
    bank_ensure();
    $ev = (string)($task['ev'] ?? ''); $info = bank_task_info($ev); if (!$info) return '';
    $cur = q('SELECT amount_c FROM bank_vals WHERE ev=?', [$ev])->fetch(); $v = $cur ? (int)$cur['amount_c'] : bank_default_c($info['kc'], null, $info);
    return '<label class="bank-f">Gain du chauffeur (MAD)<input name="bank_amount" inputmode="decimal" value="' . ($v !== null ? h(rtrim(rtrim(number_format($v / 100, 2, '.', ''), '0'), '.')) : '') . '"' . ($v === null ? ' required placeholder="à fixer"' : '') . '>' . ($v === null ? '<small>Montant variable : fixez-le pour ce service.</small>' : '') . '</label>';
}
/** Se llama antes de confirmar: devuelve un error o null. Guarda el importe fijado por el administrador. */
function bank_task_value(string $ev, array $in, array $by): ?string {
    bank_ensure(); $info = bank_task_info($ev); if (!$info) return 'Service introuvable.';
    $raw = trim((string)($in['bank_amount'] ?? ''));
    $a = $raw === '' ? bank_default_c($info['kc'], null, $info) : bank_amount_in($raw);
    if ($a === null) return $raw === '' ? 'bank_need' : 'bank_bad';
    q('DELETE FROM bank_vals WHERE ev=?', [$ev]);
    q('INSERT INTO bank_vals (ev,amount_c,by_user,at_ts) VALUES (?,?,?,?)', [$ev, $a, (string)($by['username'] ?? ''), now_utc()]);
    return null;
}
/** Tarea confirmada por la administración (definitiva): entra en el banco. Idempotente por ev. */
function bank_task_approved(array $task, array $by): void {
    bank_ensure(); $ev = (string)($task['ev'] ?? ''); if ($ev === '') return;
    $drv = (int)($task['uid'] ?? 0) ? bank_driver_by_id((int)$task['uid']) : null;
    $v = q('SELECT amount_c FROM bank_vals WHERE ev=?', [$ev])->fetch();
    bank_confirm_task($ev, (string)($by['username'] ?? 'admin'), $v ? (int)$v['amount_c'] : null, $drv);   // sin importe fijado ni valor por defecto, queda en «À valider»
}

/* ---------- Commission du code promo du chauffeur (ambassadeur) ---------- */
function bank_amb_campaigns(array $drv): array {
    promo_ensure();
    return array_values(array_filter(promo_comm_camps('unlimited=1 AND comm_bp>0'), fn($c) => $c['partner'] === tc_label($drv)));
}
/** Son code utilisable aujourd'hui : ni à la corbeille ni supprimé (ceux-là ne comptent que pour les commissions déjà gagnées). */
function bank_amb_live(array $drv): array {
    promo_ensure();
    return q("SELECT id, name, partner, partner_email, comm_bp, unlimited FROM promo_campaigns WHERE partner=? AND unlimited=1 AND comm_bp>0 AND trashed_at IS NULL ORDER BY id", [tc_label($drv)])->fetchAll();
}
/** Réservations réelles, payées, déjà passées, portant son code, qui n'ont pas encore été validées. */
function bank_pending_amb(): array {
    bank_ensure(); promo_ensure(); $out = [];
    foreach (bank_drivers() as $drv) {
        foreach (bank_amb_campaigns($drv) as $c) {
            foreach (q("SELECT b.* FROM bookings b WHERE b.status='paid' AND " . sql_real('b') . " AND b.starts_on<=? AND b.promo_code IN (" . PROMO_CODES_OF_SQL . ") ORDER BY b.starts_on", [today_ma(), $c['id'], $c['id']])->fetchAll() as $b) {
                if (q('SELECT 1 FROM bank_lines WHERE ukey=?', ['amb:' . $b['ref'] . ':' . $drv['id']])->fetch()) continue;
                $got = amb_got($b); $comm = intdiv($got * (int)$c['comm_bp'] + 5000, 10000);
                $out[] = ['driver' => $drv, 'ref' => (string)$b['ref'], 'client' => (string)$b['customer_name'], 'label' => (string)$b['item_label'], 'day' => (string)$b['starts_on'], 'got_c' => $got, 'bp' => (int)$c['comm_bp'], 'comm_c' => $comm];
            }
        }
    }
    return $out;
}
function bank_confirm_amb(string $ref, int $driverId, string $by): ?string {
    $drv = bank_driver_by_id($driverId); if (!$drv) return 'Chauffeur introuvable.';
    foreach (bank_pending_amb() as $p) if ($p['ref'] === $ref && (int)$p['driver']['id'] === $driverId) {
        $id = bank_post($driverId, 'amb', 'amb:' . $ref . ':' . $driverId, '', $ref, 'Code promo · ' . $p['client'] . ' (' . promo_comm_text($p['bp']) . ' de ' . money($p['got_c']) . ')', $p['day'], $p['comm_c'], $by);
        return $id ? null : 'Déjà validé.';
    }
    return 'Rien à valider pour cette réservation.';
}

/* ---------- Commission collaboration (bazar) : le chauffeur déclare, la direction valide, partage 50/50 ---------- */
function bank_collab_declare(array $drv, string $ev, string $concept, int $receivedC): array {
    bank_ensure();
    if (tc_role($drv) !== 'driver') return [false, 'forbidden'];
    $concept = s_clean($concept, 80);
    if (mb_strlen($concept) < 2) return [false, 'Décrivez en quelques mots ce qui a été vendu.'];
    if ($receivedC < 100 || $receivedC > 100000 * 100) return [false, 'Indiquez le montant reçu du commerçant.'];
    if ($ev !== '') {
        if (!preg_match('/^SV-[A-Z0-9]{7}(-out|-back|-co)?$/', $ev)) return [false, 'Service inconnu.'];
        $w = (string)(q('SELECT who FROM cal_assign WHERE ev=?', [$ev])->fetch()['who'] ?? '');
        if ($w === '' || $w !== tc_label($drv)) return [false, 'Ce service n\'est pas attribué à votre compte.'];
    }
    $recent = (int)q('SELECT COUNT(*) c FROM bank_collab WHERE driver_id=? AND created_at>?', [$drv['id'], gmdate('Y-m-d H:i:s', time() - 3600)])->fetch()['c'];
    if ($recent >= 20) return [false, 'Trop de déclarations en peu de temps.'];
    q('INSERT INTO bank_collab (driver_id,ev,concept,received_c,status,pct,created_at) VALUES (?,?,?,?,?,?,?)', [$drv['id'], $ev, $concept, $receivedC, 'pending', bank_conf()['collab_pct'], now_utc()]);
    app_rev_bump();
    try { app_tg('🧾 <b>Commission déclarée</b> · ' . tg_h(tc_label($drv)) . "\n" . tg_h($concept) . ' · ' . tg_h(money($receivedC))); } catch (Throwable $e) {}
    return [true, ''];
}
function bank_collab_decide(int $id, bool $approve, string $by, ?int $receivedC = null): ?string {
    bank_ensure();
    $c = q('SELECT * FROM bank_collab WHERE id=?', [$id])->fetch();
    if (!$c || $c['status'] !== 'pending') return 'Déjà traité.';
    $recv = $receivedC ?? (int)$c['received_c'];
    $n = q("UPDATE bank_collab SET status=?, decided_by=?, decided_at=?, received_c=? WHERE id=? AND status='pending'", [$approve ? 'ok' : 'no', $by, now_utc(), $recv, $id])->rowCount();
    if (!$n) return 'Déjà traité.';
    if ($approve) {
        $share = intdiv($recv * (int)$c['pct'], 100);
        $info = $c['ev'] !== '' ? bank_task_info((string)$c['ev']) : null;
        bank_post((int)$c['driver_id'], 'collab', 'collab:' . $id, (string)$c['ev'], (string)($info['ref'] ?? ''), $c['concept'] . ' (' . (int)$c['pct'] . ' % de ' . money($recv) . ')', $info['day'] ?? today_ma(), $share, $by);
    }
    app_rev_bump();
    return null;
}

/* ---------- Corrections : jamais d'effacement ---------- */
function bank_reverse(int $lineId, string $by, string $why): ?string {
    $l = q('SELECT * FROM bank_lines WHERE id=?', [$lineId])->fetch();
    if (!$l || $l['kind'] === 'rev') return 'Ligne introuvable.';
    $id = bank_post((int)$l['driver_id'], 'rev', 'rev:' . $lineId, (string)$l['ev'], (string)$l['ref'], 'Annulation · ' . $l['label'] . ($why !== '' ? ' (' . $why . ')' : ''), (string)$l['service_day'], -(int)$l['amount_c'], $by);
    return $id ? null : 'Déjà annulée.';
}

/* ---------- Paiement du lundi ---------- */
function bank_due(int $driverId, string $upTo): array {
    return q('SELECT * FROM bank_lines WHERE driver_id=? AND payout_id IS NULL AND pay_on<=? ORDER BY service_day, id', [$driverId, $upTo])->fetchAll();
}
function bank_pay(int $driverId, string $upTo, string $by, string $note = ''): ?string {
    bank_ensure(); $drv = bank_driver_by_id($driverId); if (!$drv) return 'Chauffeur introuvable.';
    $p = db();
    try {
        $p->beginTransaction();
        $lines = bank_due($driverId, $upTo); $sum = array_sum(array_map(fn($l) => (int)$l['amount_c'], $lines));
        if ($sum <= 0) { $p->rollBack(); return 'Rien à verser.'; }
        q('INSERT INTO bank_payouts (driver_id,pay_on,amount_c,paid_on,note,created_by,created_at) VALUES (?,?,?,?,?,?,?)', [$driverId, $upTo, $sum, today_ma(), s_clean($note, 160), $by, now_utc()]);
        $pid = (int)$p->lastInsertId();
        $claimed = 0; $amb = 0;
        foreach ($lines as $l) { $claimed += q('UPDATE bank_lines SET payout_id=? WHERE id=? AND payout_id IS NULL', [$pid, $l['id']])->rowCount(); if ($l['kind'] === 'amb' || ($l['kind'] === 'rev' && str_starts_with((string)$l['label'], 'Annulation · Code promo'))) $amb += (int)$l['amount_c']; }
        if ($claimed !== count($lines)) { $p->rollBack(); return 'Déjà versé.'; }
        amb_ensure();
        if ($amb > 0) q('INSERT INTO amb_payouts (partner, amount_c, paid_on, note, created_by, created_at) VALUES (?,?,?,?,?,?)', [tc_label($drv), $amb, today_ma(), 'Versé avec les gains du chauffeur', $by, now_utc()]);
        $p->commit();
    } catch (Throwable $e) { if ($p->inTransaction()) $p->rollBack(); return 'Erreur : versement non enregistré.'; }
    app_rev_bump();
    audit('gains_verse', ['id' => null, 'username' => $by], 'chauffeur', (string)$driverId, money($sum) . ' versés à ' . tc_label($drv));
    return null;
}

/** Ce que le chauffeur a lui-même noté pendant ses services : dépenses et pourboires. Consultation seulement : rien de cela n'entre dans ce qu'il reçoit le lundi.
    Filtré par son identifiant : jamais les notes d'un autre, même sur un service partagé. */
function bank_driver_notes(int $uid, int $days = 120): array {
    $o = ['slips' => [], 'ev' => []]; if (!function_exists('ensure_task_schema')) return $o;
    ensure_task_schema(); $since = gmdate('Y-m-d H:i:s', time() - $days * 86400); $ma = new DateTimeZone('Africa/Casablanca');
    foreach (q('SELECT ev, snap, km_start, km_end FROM app_task WHERE uid=? AND started_at>?', [$uid, $since])->fetchAll() as $t) {
        $s = json_decode((string)$t['snap'], true) ?: []; $kc = isset(TC_KINDS[$s['kc'] ?? '']) ? (string)$s['kc'] : '';
        $o['ev'][(string)$t['ev']] = ['kc' => $kc, 'time' => (string)($s['time'] ?? ''), 'title' => (string)(in_array($kc, ['ville', 'depart', 'arrive'], true) && !empty($s['to']) ? $s['to'] : ($s['label'] ?? '')),
            'km' => $t['km_start'] !== null && $t['km_end'] !== null ? (int)$t['km_end'] - (int)$t['km_start'] : null];
    }
    foreach (q("SELECT id, ev, kind, amount, cur, cat, body, file, done_at, created_at FROM app_rec WHERE uid=? AND kind IN ('exp','tip') AND created_at>? ORDER BY id DESC LIMIT 800", [$uid, $since])->fetchAll() as $x) {
        $d = (new DateTime((string)($x['done_at'] ?: $x['created_at']), new DateTimeZone('UTC')))->setTimezone($ma);
        $e = $o['ev'][(string)$x['ev']] ?? ['kc' => '', 'title' => ''];
        $o['slips'][] = ['id' => (int)$x['id'], 'ev' => (string)$x['ev'], 'kind' => (string)$x['kind'], 'c' => (int)$x['amount'], 'cur' => (string)$x['cur'] ?: 'MAD', 'cat' => (string)$x['cat'], 'note' => (string)$x['body'], 'file' => $x['file'] === null ? null : (int)$x['file'],
            'day' => $d->format('Y-m-d'), 'kc' => $e['kc'], 'title' => $e['title']];
    }
    return $o;
}

/* ---------- Ce que voit le chauffeur : uniquement ses lignes validées ---------- */
function bank_driver_payload(array $drv): array {
    bank_ensure();
    $lines = q('SELECT * FROM bank_lines WHERE driver_id=? ORDER BY pay_on DESC, service_day DESC, id DESC LIMIT 600', [$drv['id']])->fetchAll();
    $next = bank_pay_on(today_ma()); $per = []; $notes = bank_driver_notes((int)$drv['id']);
    $kcOf = function (array $l) use ($notes): string { if (in_array($l['kind'], ['ci', 'co'], true)) return $l['kind']; if ($k = $notes['ev'][$l['ev']]['kc'] ?? '') return $k; foreach (TC_KINDS as $c => $d) if (str_starts_with((string)$l['label'], $d[0] . ' · ')) return $c; return ''; };
    foreach ($lines as $l) {
        $k = $l['pay_on']; $per[$k] ??= ['pay_on' => $k, 'from' => ics_add_days($k, -7), 'to' => ics_add_days($k, -1), 'total_c' => 0, 'paid' => true, 'lines' => []];
        $per[$k]['total_c'] += (int)$l['amount_c']; if ($l['payout_id'] === null) $per[$k]['paid'] = false;
        $per[$k]['lines'][] = ['id' => (int)$l['id'], 'kind' => $l['kind'], 'label' => $l['label'], 'day' => $l['service_day'], 'c' => (int)$l['amount_c'], 'at' => $l['approved_at'], 'ok' => $l['payout_id'] !== null, 'kc' => $kcOf($l), 'x' => $l['kind'] === 'collab' || $l['ev'] === '' ? null : array_intersect_key($notes['ev'][$l['ev']] ?? [], ['time' => 1, 'km' => 1]) + ['ev' => $l['ev']]];
    }
    if (!isset($per[$next])) $per = [$next => ['pay_on' => $next, 'from' => ics_add_days($next, -7), 'to' => ics_add_days($next, -1), 'total_c' => 0, 'paid' => false, 'lines' => []]] + $per;
    krsort($per);
    $due = array_sum(array_map(fn($l) => (int)$l['amount_c'], bank_due((int)$drv['id'], $next)));
    $mine = q('SELECT id, ev, concept, received_c, status, pct, created_at FROM bank_collab WHERE driver_id=? ORDER BY id DESC LIMIT 30', [$drv['id']])->fetchAll();
    $recent = [];
    foreach (app_services_range(ics_add_days(today_ma(), -7), today_ma(), tc_label($drv), $drv) as $s) if ($s['cal'] !== 'ac') $recent[] = ['id' => $s['id'], 'text' => ($s['time'] ?: '') . ' ' . app_summary($s), 'day' => $s['day']];
    return ['next' => $next, 'due_c' => $due, 'periods' => array_values($per), 'collab_pct' => bank_conf()['collab_pct'],
        'collab' => array_map(fn($c) => ['id' => (int)$c['id'], 'concept' => $c['concept'], 'status' => $c['status'], 'share_c' => intdiv((int)$c['received_c'] * (int)$c['pct'], 100), 'at' => $c['created_at']], $mine), 'recent' => $recent, 'week' => [bank_monday(today_ma()), ics_add_days(bank_monday(today_ma()), 6)], 'slips' => $notes['slips']];
}

/* =====================================================================  ADMIN  ===================================================================== */
function bank_tabs(string $cur): string {
    $t = ['' => 'À valider', 'semaine' => 'Paiements du lundi', 'tarifs' => 'Montants'];
    $o = ''; foreach ($t as $k => $l) $o .= '<a class="rs-tab' . ($cur === $k ? ' on' : '') . '" href="/gains' . ($k !== '' ? '/' . $k : '') . '">' . h($l) . '</a>';
    return '<nav class="rs-tabs">' . $o . '</nav>';
}
function bank_allowed(array $u): bool { return ($u['role'] ?? '') === 'owner'; }

function bank_route(array $u, string $path, string $method): never {
    if (!bank_allowed($u)) { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Votre compte n\'a pas accès à cette section.</p>'); }
    bank_ensure(); ensure_app_schema(); promo_ensure(); amb_ensure();
    if ($method === 'POST' && !pr_csrf_ok()) pr_redirect($path, null, 'Session expirée : rechargez la page et recommencez.');
    if ($method === 'POST') bank_post_route($u, $path);
    if ($path === '/gains/semaine') bank_week_page($u);
    if ($path === '/gains/tarifs') bank_rates_page($u);
    if ($path !== '/gains') { http_response_code(404); shell($u, 'gains', 'Introuvable', '<h1>Page introuvable</h1>'); }
    bank_todo_page($u);
}

function bank_post_route(array $u, string $path): never {
    $do = (string)($_POST['do'] ?? ''); $by = (string)$u['username'];
    if ($path === '/gains/tarifs' && $do === 'conf') {
        $c = bank_conf(); $def = [];
        foreach (TC_KINDS as $k => $_) { if (in_array($k, ['ci', 'co'], true)) continue; $v = bank_amount_in($_POST['def_' . $k] ?? ''); if ($v !== null && $v >= 0) $def[$k] = $v; }
        $ci = bank_amount_in($_POST['ci'] ?? ''); $co = bank_amount_in($_POST['co'] ?? ''); $pct = (int)($_POST['collab_pct'] ?? -1); $bp = (int)round(((float)str_replace(',', '.', (string)($_POST['amb_pct'] ?? '-1'))) * 100); $off = (int)($_POST['amb_off'] ?? 0);
        if ($ci === null || $co === null || $ci < 0 || $co < 0) pr_redirect($path, null, 'Indiquez les tarifs de check-in et de check-out.');
        if ($pct < 0 || $pct > 100) pr_redirect($path, null, 'La part du chauffeur est un pourcentage entre 0 et 100.');
        if ($bp < 0 || $bp > 5000) pr_redirect($path, null, 'La commission du code promo est un pourcentage entre 0 et 50.');
        $routes = []; $rf = (array)($_POST['rt_from'] ?? []); $rt = (array)($_POST['rt_to'] ?? []); $ra = (array)($_POST['rt_amt'] ?? []); $rb = (array)($_POST['rt_both'] ?? []);
        $endIn = function ($v) { $v = (string)$v; if (!preg_match('/^(city|place):(.{1,60})$/u', $v, $m)) return null; return ['t' => $m[1], 'v' => $m[2]]; };
        foreach ($rf as $i => $f) {
            $a = trim((string)($ra[$i] ?? '')); if ($a === '') continue;
            $amt = bank_amount_in($a); $F = $endIn($f); $T = $endIn($rt[$i] ?? '');
            if ($amt === null || $amt < 0 || !$F || !$T) pr_redirect($path, null, 'Trajet à gain fixe incomplet : choisissez les deux lieux et un montant.');
            $routes[] = ['from' => $F, 'to' => $T, 'amount_c' => $amt, 'both' => isset($rb[$i])];
        }
        $excs = []; foreach ((array)($_POST['exc_amt'] ?? []) as $id => $a) { if (trim((string)$a) === '') continue; $amt = bank_amount_in($a); if ($amt === null || $amt < 0) pr_redirect($path, null, 'Montant d\'excursion invalide.'); $excs[(string)$id] = $amt; }
        $rate = bank_amount_in($_POST['km_rate'] ?? ''); $min = bank_amount_in($_POST['km_min'] ?? '');
        if ($rate === null || $rate < 0 || $min === null || $min < 0) pr_redirect($path, null, 'Indiquez le bonus par 50 km et le minimum par destination.');
        $dests = []; $dn = (array)($_POST['d_n'] ?? []); $dla = (array)($_POST['d_lat'] ?? []); $dln = (array)($_POST['d_lng'] ?? []); $dkm = (array)($_POST['d_km'] ?? []); $da = (array)($_POST['d_amt'] ?? []); $dx = (array)($_POST['d_del'] ?? []);
        foreach ($dn as $i => $n) {
            if (isset($dx[$i])) continue;
            $n = s_clean((string)$n, 60); $km = (int)round((float)str_replace(',', '.', (string)($dkm[$i] ?? '')));
            $a = trim((string)($da[$i] ?? '')) === '' ? null : bank_amount_in($da[$i]);
            if ($n === '' || $km < 1 || $km > 5000 || (trim((string)($da[$i] ?? '')) !== '' && ($a === null || $a < 0))) pr_redirect($path, null, 'Destination incomplète : vérifiez les kilomètres et le montant.');
            $dests[] = ['n' => $n, 'lat' => (float)($dla[$i] ?? 0), 'lng' => (float)($dln[$i] ?? 0), 'km' => $km, 'amount_c' => $a];
        }
        $np = (string)($_POST['new_place'] ?? '');
        if ($np !== '') {
            $pt = bank_place_point($np); if (!$pt) pr_redirect($path, null, 'Destination introuvable dans la liste des lieux.');
            foreach ($dests as $d) if (bank_gc_km($d['lat'], $d['lng'], $pt['lat'], $pt['lng']) < 2) pr_redirect($path, null, 'Cette destination est déjà dans la liste.');
            $km = (int)round((float)str_replace(',', '.', (string)($_POST['new_km'] ?? '')));
            if ($km < 1 && ($mk = bank_place_point('city:Marrakech'))) {   /* km par la route si le serveur sait les demander, sinon estimation */
                $rf = null; try { $rf = function_exists('road_fetch') ? road_fetch([$mk['lat'], $mk['lng']], [$pt['lat'], $pt['lng']]) : null; } catch (Throwable $e) {}
                $km = $rf ? (int)$rf[0] : haversine_km([$mk['lat'], $mk['lng']], [$pt['lat'], $pt['lng']]);
            }
            $a = trim((string)($_POST['new_amt'] ?? '')) === '' ? null : bank_amount_in($_POST['new_amt']);
            if ($km < 1 || $km > 5000 || (trim((string)($_POST['new_amt'] ?? '')) !== '' && ($a === null || $a < 0))) pr_redirect($path, null, 'Nouvelle destination : vérifiez les kilomètres et le montant.');
            $dests[] = ['n' => $pt['n'], 'lat' => $pt['lat'], 'lng' => $pt['lng'], 'km' => $km, 'amount_c' => $a];
        }
        usort($dests, fn($x, $y) => $x['km'] <=> $y['km']);
        nt_meta_set('bank_conf', json_encode(['ci_c' => $ci, 'co_c' => $co, 'collab_pct' => $pct, 'amb_bp' => $bp, 'amb_off' => max(1, min(100, $off)), 'def' => $def, 'routes' => $routes, 'exc' => $excs, 'km_rate_c' => $rate, 'km_min_c' => $min, 'dests' => $dests, 'trip_v' => 1]));
        audit('gains_tarifs', $u, 'chauffeur', '', 'Tarifs des gains chauffeurs modifiés');
        pr_redirect($path, 'Montants enregistrés. Ils valent pour les prochains services.');
    }
    if ($path === '/gains/tarifs' && $do === 'code') {
        $drv = bank_driver_by_id((int)($_POST['driver'] ?? 0)); if (!$drv) pr_redirect($path, null, 'Chauffeur introuvable.');
        if (bank_amb_live($drv)) pr_redirect($path, null, 'Ce chauffeur a déjà un code.');
        $code = promo_norm($_POST['code'] ?? ''); if (($e = promo_custom_error($code)) !== '') pr_redirect($path, null, $e);
        $c = bank_conf();
        $cb = trim((string)($_POST['pct'] ?? '')) === '' ? (int)$c['amb_bp'] : pr_parse_comm($_POST['pct']);
        if ($cb === null || $cb < 1) pr_redirect($path, null, 'La commission est un pourcentage entre 0,01 et 50.');
        q('INSERT INTO promo_campaigns (name,list_id,type,value,scope,expires_on,active,bind,unlimited,full_only,partner,partner_email,comm_bp,created_at,created_by) VALUES (?,?,?,?,?,?,1,0,1,0,?,?,?,?,?)',
          ['Chauffeur · ' . tc_label($drv), 0, 'pct', $c['amb_off'], 'transfer,acc,exc,chauf', '', tc_label($drv), '', $cb, now_utc(), $u['username']]);
        $id = (int)db()->lastInsertId();
        try { promo_issue($id, '', '', 'fr', $code); } catch (Throwable $e) { q('DELETE FROM promo_campaigns WHERE id=?', [$id]); pr_redirect($path, null, 'Ce code existe déjà. Choisissez-en un autre.'); }
        audit('gains_code', $u, 'chauffeur', (string)$drv['id'], 'Code promo ' . $code . ' créé pour ' . tc_label($drv));
        pr_redirect($path, 'Code ' . $code . ' créé pour ' . tc_label($drv) . '.');
    }
    if ($path === '/gains/tarifs' && $do === 'comm') {
        $drv = bank_driver_by_id((int)($_POST['driver'] ?? 0)); if (!$drv) pr_redirect($path, null, 'Chauffeur introuvable.');
        $live = bank_amb_live($drv); if (!$live) pr_redirect($path, null, 'Ce chauffeur n\'a pas encore de code.');
        $cb = pr_parse_comm($_POST['pct'] ?? ''); if ($cb === null || $cb < 1) pr_redirect($path, null, 'La commission est un pourcentage entre 0,01 et 50.');
        foreach ($live as $cp) q('UPDATE promo_campaigns SET comm_bp=? WHERE id=?', [$cb, (int)$cp['id']]);
        audit('gains_comm', $u, 'chauffeur', (string)$drv['id'], 'Commission de ' . tc_label($drv) . ' : ' . promo_comm_text($cb));
        pr_redirect($path, 'Commission de ' . tc_label($drv) . ' : ' . promo_comm_text($cb) . '. Elle vaut pour les commissions pas encore validées.');
    }
    if ($path === '/gains/semaine' && $do === 'pay') {
        $e = bank_pay((int)($_POST['driver'] ?? 0), (string)($_POST['upto'] ?? ''), $by, (string)($_POST['note'] ?? ''));
        pr_redirect($path, $e ? null : 'Versement enregistré.', $e);
    }
    if ($path === '/gains/semaine' && $do === 'rev') {
        $e = bank_reverse((int)($_POST['line'] ?? 0), $by, s_clean($_POST['why'] ?? '', 80));
        pr_redirect($path, $e ? null : 'Ligne annulée par une ligne de correction.', $e);
    }
    if ($path === '/gains' && $do === 'task') {
        $a = trim((string)($_POST['amount'] ?? '')) === '' ? null : bank_amount_in($_POST['amount']);
        if (trim((string)($_POST['amount'] ?? '')) !== '' && $a === null) pr_redirect($path, null, 'Montant invalide.');
        $e = bank_confirm_task((string)($_POST['ev'] ?? ''), $by, $a);
        pr_redirect($path, $e ? null : 'Service validé.', $e);
    }
    if ($path === '/gains' && $do === 'fix') { $e = bank_fix((string)($_POST['ev'] ?? ''), $by); if (!$e) audit('gains_ligne', $u, 'chauffeur', (string)($_POST['ev'] ?? ''), 'Montant d\'un trajet corrigé au tarif'); pr_redirect($path, $e ? null : 'Montant corrigé.', $e); }
    if ($path === '/gains' && $do === 'amb') { $e = bank_confirm_amb((string)($_POST['ref'] ?? ''), (int)($_POST['driver'] ?? 0), $by); pr_redirect($path, $e ? null : 'Commission validée.', $e); }
    if ($path === '/gains' && $do === 'collab') {
        $ok = ($_POST['ok'] ?? '') === '1'; $a = trim((string)($_POST['amount'] ?? '')) === '' ? null : bank_amount_in($_POST['amount']);
        $e = bank_collab_decide((int)($_POST['id'] ?? 0), $ok, $by, $a);
        pr_redirect($path, $e ? null : ($ok ? 'Commission validée.' : 'Déclaration refusée.'), $e);
    }
    if ($path === '/gains' && $do === 'adj') {
        $drv = bank_driver_by_id((int)($_POST['driver'] ?? 0)); $a = bank_amount_in($_POST['amount'] ?? ''); $kind = (string)($_POST['kind'] ?? 'adj');
        $label = s_clean($_POST['label'] ?? '', 120); $day = (string)($_POST['day'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) $day = today_ma();
        if (!$drv || $a === null || $a === 0 || !in_array($kind, ['ci', 'co', 'adj'], true)) pr_redirect($path, null, 'Choisissez le chauffeur, le type et un montant.');
        if ($kind === 'adj' && $label === '') pr_redirect($path, null, 'Expliquez cet ajustement en quelques mots.');
        $id = bank_post((int)$drv['id'], $kind, 'adj:' . bin2hex(random_bytes(8)), '', '', ($kind === 'adj' ? $label : BANK_KINDS[$kind] . ($label !== '' ? ' · ' . $label : '')), $day, $a, $by);
        audit('gains_ligne', $u, 'chauffeur', (string)$drv['id'], BANK_KINDS[$kind] . ' ' . rs_mad($a) . ' pour ' . tc_label($drv));
        pr_redirect($path, $id ? 'Ligne ajoutée.' : null, $id ? null : 'Impossible d\'ajouter la ligne.');
    }
    pr_redirect($path);
}

/** Nom d'une personne pour l'affichage : chaque mot avec sa majuscule (« hamza el haddad » → « Hamza El Haddad »). Ne change rien en base. */
function bank_name(array $u): string { return mb_convert_case(tc_label($u), MB_CASE_TITLE, 'UTF-8'); }
function bank_date(string $ymd): string { return '<span class="ag-d">' . h(ldate($ymd, 'fr')) . '</span>'; }

function bank_todo_page(array $u): never {
    $n = 0; $num = fn($v) => $v !== null ? bank_num($v) : '';
    $item = fn(string $name, string $sub, string $right) => '<li class="ag-item"><div class="ag-t"><b>' . h($name) . '</b><small>' . $sub . '</small></div>' . $right . '</li>';
    $t = '';
    foreach (bank_pending_tasks() as $p) {
        $n++; $dv = $p['def'];
        $t .= $item(bank_name($p['driver']), bank_date($p['day']) . '<span>' . h(TC_KINDS[$p['kc']][0] ?? '') . '</span><span class="notranslate">' . h($p['label']) . '</span><span class="notranslate">' . h($p['client']) . '</span>',
          pr_form('/gains', '<input type="hidden" name="do" value="task"><input type="hidden" name="ev" value="' . h($p['ev']) . '"><label class="ag-amt"><input name="amount" inputmode="decimal" value="' . $num($dv) . '" placeholder="' . ($dv === null ? 'à fixer' : '') . '"' . ($dv === null ? ' required' : '') . ' aria-label="Gain du chauffeur (MAD)"><span>MAD</span></label><button class="sv-btn">Valider</button>', ''));
    }
    $c = ''; foreach (q("SELECT * FROM bank_collab WHERE status='pending' ORDER BY id")->fetchAll() as $r) {
        $n++; $drv = q('SELECT * FROM cal_users WHERE id=?', [$r['driver_id']])->fetch() ?: ['name' => '?', 'username' => '?'];
        $c .= $item(bank_name($drv), '<span class="notranslate">' . h($r['concept']) . '</span><span>reçu du commerçant ' . h(money((int)$r['received_c'])) . '</span>' . ($r['ev'] !== '' ? '<span class="notranslate">' . h(($ti = bank_task_info((string)$r['ev'])) ? ($ti['label'] . ' (' . $ti['ref'] . ')') : $r['ev']) . '</span>' : '') . '<span>part du chauffeur ' . (int)$r['pct'] . ' %</span>',
          pr_form('/gains', '<input type="hidden" name="do" value="collab"><input type="hidden" name="id" value="' . (int)$r['id'] . '"><label class="ag-amt"><input name="amount" inputmode="decimal" value="' . $num((int)$r['received_c']) . '" aria-label="Montant reçu (MAD)"><span>MAD</span></label><button class="sv-btn" name="ok" value="1">Valider</button><button class="sv-btn ghost danger-o" name="ok" value="0">Refuser</button>', ''));
    }
    $a = ''; foreach (bank_pending_amb() as $p) {
        $n++;
        $a .= $item(bank_name($p['driver']), bank_date($p['day']) . '<span class="notranslate">' . h($p['client']) . '</span><span class="notranslate">' . h($p['label']) . '</span><span>payé ' . h(money($p['got_c'])) . ' × ' . h(promo_comm_text($p['bp'])) . '</span>',
          pr_form('/gains', '<input type="hidden" name="do" value="amb"><input type="hidden" name="ref" value="' . h($p['ref']) . '"><input type="hidden" name="driver" value="' . (int)$p['driver']['id'] . '"><b class="ag-fix">' . h(money($p['comm_c'])) . '</b><button class="sv-btn">Valider</button>', ''));
    }
    $off = ''; foreach (bank_off_tasks() as $o) {
        $l = $o['line']; $drv = q('SELECT * FROM cal_users WHERE id=?', [$l['driver_id']])->fetch() ?: ['name' => '?', 'username' => '?'];
        $off .= $item(bank_name($drv), bank_date((string)$l['service_day']) . '<span class="notranslate">' . h($o['info']['label']) . '</span><span>validé ' . h(money((int)$l['amount_c'])) . '</span>',
          pr_form('/gains', '<input type="hidden" name="do" value="fix"><input type="hidden" name="ev" value="' . h($l['ev']) . '"><b class="ag-fix">' . h(money($o['want'])) . '</b><button class="sv-btn">Corriger</button>', 'Corriger ce montant ?'));
    }
    $opts = ''; foreach (bank_drivers() as $d) if ((int)$d['active']) $opts .= '<option value="' . (int)$d['id'] . '">' . h(bank_name($d)) . '</option>';
    $sec = fn($title, $body, $empty) => '<section class="ag-card"><h2 class="ag-ct">' . $title . '</h2>' . ($body !== '' ? '<ul class="ag-list">' . $body . '</ul>' : '<p class="ag-none">' . $empty . '</p>') . '</section>';
    shell($u, 'gains', 'Argent des chauffeurs', '<div class="rs ag"><header class="rs-h"><h1>Argent des chauffeurs</h1><p>Rien n\'apparaît dans l\'application d\'un chauffeur tant que vous n\'avez pas validé. ' . ($n ? $n . ' élément(s) attendent.' : 'Tout est à jour.') . '</p></header>'
      . bank_tabs('') . pr_flash_html()
      . ($off !== '' ? $sec('Montants à vérifier', $off, '') : '')
      . $sec('Services terminés', $t, 'Aucun service terminé en attente.') . $sec('Commissions déclarées (collaboration)', $c, 'Aucune déclaration en attente.') . $sec('Commissions des codes promo', $a, 'Aucune commission de code promo en attente.')
      . '<section class="ag-card"><h2 class="ag-ct">Ajouter une ligne</h2><p class="ag-none">Pour un check-in ou un check-out confirmé, un bonus ou une correction (montant négatif possible).</p>'
      . '<form method="post" action="/gains" class="ag-add" data-c="Ajouter cette ligne ?"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="adj"><label>Chauffeur<select name="driver">' . $opts . '</select></label><label>Type<select name="kind"><option value="ci">Check-in</option><option value="co">Check-out</option><option value="adj">Ajustement</option></select></label>'
        . '<label>Montant (MAD)<input name="amount" inputmode="decimal" required></label><label>Date<input type="date" name="day" value="' . h(today_ma()) . '"></label><label class="ag-wide">Note<input name="label" maxlength="120"></label><button class="sv-btn">Ajouter</button></form></section>'
      . '</div>' . rs_js());
}

function bank_week_page(array $u): never {
    $today = today_ma(); $next = bank_pay_on($today); $h = '';
    foreach (bank_drivers() as $d) {
        $due = bank_due((int)$d['id'], $next); $sum = array_sum(array_map(fn($l) => (int)$l['amount_c'], $due));
        $all = q('SELECT * FROM bank_lines WHERE driver_id=? ORDER BY pay_on DESC, service_day DESC, id DESC LIMIT 120', [$d['id']])->fetchAll();
        if (!$all) continue;
        $rows = '';
        foreach ($all as $l) $rows .= '<tr><td>' . bank_date((string)$l['service_day']) . '<small><span>pour le</span> ' . bank_date((string)$l['pay_on']) . '</small></td><td>' . h(BANK_KINDS[$l['kind']] ?? '') . '</td><td class="notranslate">' . h($l['label']) . '</td><td class="n"><b>' . h(money((int)$l['amount_c'])) . '</b><small>' . ($l['payout_id'] ? 'versé' : 'à verser') . '</small></td>'
          . '<td class="ag-rev">' . (!$l['payout_id'] && $l['kind'] !== 'rev' && !q('SELECT 1 FROM bank_lines WHERE ukey=?', ['rev:' . $l['id']])->fetch() ? pr_form('/gains/semaine', '<input type="hidden" name="do" value="rev"><input type="hidden" name="line" value="' . (int)$l['id'] . '"><input name="why" maxlength="80" placeholder="Motif" aria-label="Motif"><button class="sv-btn ghost danger-o">Annuler</button>', 'Annuler cette ligne ? Une ligne de correction sera ajoutée.') : '') . '</td></tr>';
        $h .= '<section class="ag-card ag-pay"><div class="ag-pay-h"><div><h2 class="ag-pn">' . h(bank_name($d)) . '</h2><p><span>Semaine du</span> ' . bank_date(ics_add_days($next, -7)) . ' <span>au</span> ' . bank_date(ics_add_days($next, -1)) . '</p></div>'
          . '<div class="ag-sum' . ($sum > 0 ? '' : ' ag-zero') . '"><b>' . h(money($sum)) . '</b><small><span>à verser le</span> ' . bank_date($next) . '</small></div></div>'
          . ($sum > 0 ? pr_form('/gains/semaine', '<input type="hidden" name="do" value="pay"><input type="hidden" name="driver" value="' . (int)$d['id'] . '"><input type="hidden" name="upto" value="' . h($next) . '"><input name="note" maxlength="160" placeholder="Note : espèces, virement…" aria-label="Note"><button class="sv-btn">Marquer comme versé</button>', 'Enregistrer ce versement de ' . rs_mad($sum) . ' ?') : '')
          . '<details class="ag-det"><summary><span>Détail des lignes</span> <small>' . count($all) . '</small></summary><div class="ag-tbw"><table class="ag-tb"><thead><tr><th>Date</th><th>Origine</th><th>Détail</th><th class="n">Montant</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div></details></section>';
    }
    $hist = ''; foreach (q('SELECT p.*, u.name, u.username FROM bank_payouts p LEFT JOIN cal_users u ON u.id=p.driver_id ORDER BY p.id DESC LIMIT 60')->fetchAll() as $p)
        $hist .= '<tr><td>' . (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$p['paid_on']) ? bank_date((string)$p['paid_on']) : h($p['paid_on'])) . '</td><th scope="row">' . h(bank_name(['name' => (string)$p['name'], 'username' => (string)$p['username']])) . '</th><td class="n"><b>' . h(money((int)$p['amount_c'])) . '</b></td><td class="notranslate">' . h($p['note']) . '</td></tr>';
    shell($u, 'gains', 'Paiements du lundi', '<div class="rs ag"><header class="rs-h"><h1>Paiements du lundi</h1><p>Ce qui est validé du lundi au dimanche se verse le lundi suivant. Ce que vous validez en retard passe à la semaine d\'après.</p></header>'
      . bank_tabs('semaine') . pr_flash_html() . ($h !== '' ? $h : '<section class="ag-card"><h2 class="ag-ct">Rien à verser</h2><p class="ag-none">Aucune ligne validée pour le moment.</p></section>')
      . '<section class="ag-card"><h2 class="ag-ct">Déjà versé</h2>' . ($hist !== '' ? '<div class="ag-tbw"><table class="ag-tb"><thead><tr><th>Date</th><th>Chauffeur</th><th class="n">Montant</th><th>Note</th></tr></thead><tbody>' . $hist . '</tbody></table></div>' : '<p class="ag-none">Aucun versement.</p>') . '</section></div>' . rs_js());
}

/** Un lieu de la liste (« city:Nom » ou « place:id ») → nom et coordonnées, ou null. Une ville prend le point de son premier lieu connu. */
function bank_place_point(string $v): ?array {
    if (!preg_match('/^(city|place):(.{1,60})$/u', $v, $m)) return null;
    if ($m[1] === 'place') { $b = loc_base()[$m[2]] ?? null; return $b ? ['n' => mb_substr($b['name'], 0, 60), 'lat' => $b['lat'], 'lng' => $b['lng']] : null; }
    foreach (loc_base() as $b) if (norm_txt($b['city']) === norm_txt($m[2])) return ['n' => $b['city'], 'lat' => $b['lat'], 'lng' => $b['lng']];
    return null;
}
function bank_num($v): string { return $v === null ? '' : h(rtrim(rtrim(number_format($v / 100, 2, '.', ''), '0'), '.')); }

/** « Argent des chauffeurs » : tout ce qui règle ce que touche un chauffeur, sur un seul écran (remise du code, commission, bonus par service). */
function bank_rates_page(array $u): never {
    $c = bank_conf(); $mad = fn($v) => bank_num($v); $F = ' form="ag-f"';
    $row = fn(string $k, string $name, string $sub, string $field) => '<div class="ag-row ag-' . $k . '"><i></i><div class="ag-t"><b>' . $name . '</b>' . ($sub !== '' ? '<small>' . $sub . '</small>' : '') . '</div>' . $field . '</div>';
    $amt = fn(string $name, $v, string $ph = '', string $lab = '') => '<label class="ag-amt"><input' . $F . ' name="' . h($name) . '" inputmode="decimal" value="' . $mad($v) . '"' . ($ph !== '' ? ' placeholder="' . h($ph) . '"' : '') . ' aria-label="' . h($lab !== '' ? $lab : 'Montant (MAD)') . '"><span>MAD</span></label>';
    $opt = function (string $sel) { $o = '<option value="">—</option>'; $cs = [];
        foreach (loc_base() as $b) if ($b['city'] !== '') $cs[$b['city']] = 1;
        foreach (array_keys($cs) as $c) $o .= '<option value="city:' . h($c) . '"' . ($sel === 'city:' . $c ? ' selected' : '') . '>Ville · ' . h($c) . '</option>';
        foreach (loc_base() as $b) $o .= '<option value="place:' . h($b['id']) . '"' . ($sel === 'place:' . $b['id'] ? ' selected' : '') . '>' . h($b['name']) . '</option>';
        return $o; };

    /* Logement */
    $acc = $row('acc', 'Check-in', 'Un seul bonus, quel que soit l\'appartement', $amt('ci', $c['ci_c'])) . $row('acc', 'Check-out', 'Mettez 0 pour ne rien verser', $amt('co', $c['co_c']));

    /* Transferts : types de service, puis destinations */
    $trf = '';
    foreach (['arrive' => 'Dans la même ville', 'depart' => 'Dans la même ville', 'ville' => 'Dans la même ville'] as $k => $sub) $trf .= $row('trf', h(TC_KINDS[$k][0]), $sub, $amt('def_' . $k, $c['def'][$k] ?? null, 'à fixer'));
    foreach ($c['dests'] as $i => $d) {
        $f = bank_km_bonus_c((float)$d['km'], $c);
        $trf .= '<div class="ag-row ag-trf"><i></i><div class="ag-t"><b>' . h($d['n']) . '</b><small><input' . $F . ' class="ag-km" name="d_km[' . $i . ']" inputmode="numeric" value="' . (int)$d['km'] . '" aria-label="Kilomètres"> <span>km, aller simple</span>' . ($d['amount_c'] !== null ? '<span class="ag-f">formule ' . h(bank_num($f)) . '</span>' : '') . '</small>'
          . '<input' . $F . ' type="hidden" name="d_n[' . $i . ']" value="' . h($d['n']) . '"><input' . $F . ' type="hidden" name="d_lat[' . $i . ']" value="' . h((string)$d['lat']) . '"><input' . $F . ' type="hidden" name="d_lng[' . $i . ']" value="' . h((string)$d['lng']) . '">'
          . '<label class="ag-del"><input' . $F . ' type="checkbox" name="d_del[' . $i . ']" value="1"> Retirer</label></div>'
          . $amt('d_amt[' . $i . ']', $d['amount_c'], bank_num($f)) . '</div>';
    }
    $trf .= '<div class="ag-row ag-new"><i></i><div class="ag-t"><b>Ajouter une destination</b><select' . $F . ' name="new_place" aria-label="Nouvelle destination">' . $opt('') . '</select>'
      . '<small><input' . $F . ' class="ag-km" name="new_km" inputmode="numeric" placeholder="auto" aria-label="Kilomètres"> <span>km depuis Marrakech. Sans montant, la formule s\'applique.</span></small></div>' . $amt('new_amt', null, 'formule') . '</div>';
    $rr = $c['routes']; for ($i = 0; $i < 2; $i++) $rr[] = ['from' => ['t' => '', 'v' => ''], 'to' => ['t' => '', 'v' => ''], 'amount_c' => null, 'both' => true];
    $rt = ''; foreach ($rr as $i => $r) $rt .= '<div class="bk-rt"><label>De<select' . $F . ' name="rt_from[' . $i . ']">' . $opt($r['from']['t'] . ':' . $r['from']['v']) . '</select></label><label>À<select' . $F . ' name="rt_to[' . $i . ']">' . $opt($r['to']['t'] . ':' . $r['to']['v']) . '</select></label>'
        . '<label>Gain (MAD)<input' . $F . ' name="rt_amt[' . $i . ']" inputmode="decimal" value="' . $mad($r['amount_c']) . '"></label><label class="chk"><input' . $F . ' type="checkbox" name="rt_both[' . $i . ']" value="1"' . ($r['both'] ? ' checked' : '') . '> Dans les deux sens</label></div>';
    $nr = count($c['routes']);

    /* Activités */
    $ex = '';
    foreach (doc_all()['exc'] ?? [] as $x) $ex .= $row('exc', h((string)($x['n'] ?? $x['id'])), '', $amt('exc_amt[' . $x['id'] . ']', $c['exc'][$x['id']] ?? null, 'à remplir'));
    $ex .= $row('exc', 'Autre excursion', 'Vide : à fixer service par service', $amt('def_exc', $c['def']['exc'] ?? null, 'à fixer')) . $row('exc', h(TC_KINDS['chauf'][0]), 'Vide : à fixer service par service', $amt('def_chauf', $c['def']['chauf'] ?? null, 'à fixer'));

    /* Chauffeurs : code, remise, commission propre */
    $drv = '';
    foreach (bank_drivers() as $d) {
        if (!(int)$d['active']) continue; $cp = bank_amb_live($d);
        if ($cp) {
            $ci = q('SELECT k.value, k.type, (SELECT c.code FROM promo_codes c WHERE c.campaign_id=k.id ORDER BY c.id LIMIT 1) code FROM promo_campaigns k WHERE k.id=?', [(int)$cp[0]['id']])->fetch() ?: [];
            $drv .= '<div class="ag-row ag-drv"><i></i><div class="ag-t"><b>' . h(tc_label($d)) . '</b><small>Code ' . h((string)($ci['code'] ?? '')) . (($ci['type'] ?? '') === 'pct' ? ' · remise ' . (int)$ci['value'] . ' %' : '') . '</small></div>'
              . pr_form('/gains/tarifs', '<input type="hidden" name="do" value="comm"><input type="hidden" name="driver" value="' . (int)$d['id'] . '"><label class="ag-amt"><input name="pct" inputmode="decimal" value="' . h(rtrim(rtrim(number_format((int)$cp[0]['comm_bp'] / 100, 2, '.', ''), '0'), '.')) . '" aria-label="Commission (%)"><span>%</span></label><button class="ag-ok" title="Enregistrer la commission">OK</button>') . '</div>';
        } else {
            $drv .= '<div class="ag-row ag-drv ag-nocode"><i></i><div class="ag-t"><b>' . h(tc_label($d)) . '</b><small>Pas encore de code</small>'
              . pr_form('/gains/tarifs', '<input type="hidden" name="do" value="code"><input type="hidden" name="driver" value="' . (int)$d['id'] . '"><input name="code" maxlength="16" required placeholder="Code" aria-label="Code (4 à 16 lettres ou chiffres)"><label class="ag-amt"><input name="pct" inputmode="decimal" value="' . h(rtrim(rtrim(number_format($c['amb_bp'] / 100, 2, '.', ''), '0'), '.')) . '" aria-label="Commission (%)"><span>%</span></label><button class="ag-ok">Créer</button>', 'Créer ce code promo ?') . '</div></div>';
        }
    }
    if ($drv === '') $drv = '<p class="hint">Aucun chauffeur actif.</p>';

    $pc = fn(string $name, $v, string $lab) => '<label class="ag-fig"><span class="ag-n"><input' . $F . ' name="' . $name . '" inputmode="decimal" value="' . h((string)$v) . '" aria-label="' . h($lab) . '"><em>%</em></span><span>' . h($lab) . '</span></label>';
    $head = fn(string $k, string $t, int $n) => '<h2 class="ag-h ag-' . $k . '"><i></i><span>' . $t . '</span><small>' . $n . ' ' . ($n > 1 ? 'lignes' : 'ligne') . '</small></h2>';
    $body = '<form id="ag-f" method="post" action="/gains/tarifs" class="ag-form"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="conf"></form>'
      . '<div class="ag-bar">' . $pc('amb_off', (int)$c['amb_off'], 'Remise du client avec le code d\'un chauffeur') . $pc('amb_pct', rtrim(rtrim(number_format($c['amb_bp'] / 100, 2, '.', ''), '0'), '.'), 'Commission d\'un nouveau code, sur ce que paie le client') . $pc('collab_pct', (int)$c['collab_pct'], 'Part du chauffeur sur une commission collaboration')
      . '<div class="ag-fig ag-plus"><span class="ag-n">+ bonus</span><span>Par service réalisé, selon les listes ci-dessous</span></div></div>'
      . '<div class="ag-cols">'
      . '<section>' . $head('acc', 'Logement', 2) . '<div class="ag-rows">' . $acc . '</div><h2 class="ag-h ag-drv"><i></i><span>Commission de chaque chauffeur</span></h2><div class="ag-rows">' . $drv . '</div></section>'
      . '<section>' . $head('trf', 'Transferts', 3 + count($c['dests'])) . '<div class="ag-formula"><label><input' . $F . ' name="km_rate" inputmode="decimal" value="' . $mad($c['km_rate_c']) . '" aria-label="Bonus par 50 km (MAD)"> <b>MAD</b> <span>tous les 50 km</span></label><span>arrondi à la dizaine inférieure, aller simple</span><label><input' . $F . ' name="km_min" inputmode="decimal" value="' . $mad($c['km_min_c']) . '" aria-label="Minimum par destination (MAD)"> <b>MAD</b> <span>au minimum</span></label></div>'
        . '<div class="ag-rows">' . $trf . '</div><details class="ag-rt"' . ($nr ? ' open' : '') . '><summary>Trajets précis à gain fixe' . ($nr ? ' (' . $nr . ')' : '') . '</summary><p class="hint">Un trajet précis rapporte toujours le même montant. Il passe avant la liste des destinations.</p>' . $rt . '</details></section>'
      . '<section>' . $head('exc', 'Activités', count(doc_all()['exc'] ?? []) + 2) . '<div class="ag-rows">' . $ex . '</div></section>'
      . '</div><div class="ag-save"><span>Les montants proposés peuvent toujours être changés service par service, avant l\'envoi au chauffeur et à la validation.</span><button class="sv-btn"' . $F . '>Enregistrer</button></div>';
    shell($u, 'gains', 'Argent des chauffeurs', '<div class="rs ag"><header class="rs-h"><h1>Argent des chauffeurs</h1><p>Ce que touche un chauffeur vient de trois choses : la remise de son code, sa commission et le bonus du service.</p></header>' . bank_tabs('tarifs') . pr_flash_html() . $body . '</div>' . rs_js());
}

/** Nom attendu par task.php : crée les tables avant d'ouvrir sa transaction (MariaDB fermerait la transaction sur un CREATE TABLE). */
function ensure_bank_schema(): void { bank_ensure(); }
