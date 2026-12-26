<?php
declare(strict_types=1);
/* Gains des chauffeurs (la « banque » de l'application).
   Règle d'or : RIEN n'apparaît chez le chauffeur tant que la direction n'a pas validé. Une ligne du registre (bank_lines) n'existe que validée ;
   ce qui attend (service terminé, commission déclarée, commission ambassadeur) vit ailleurs et n'est visible que de la direction.
   Rien ne se supprime : une erreur se corrige par une ligne d'annulation. Toute somme est en centimes de MAD.
   Paiement chaque lundi : ce qui est validé du lundi au dimanche est versé le lundi suivant (bank_pay_on). */

const BANK_KINDS = ['task' => 'Service', 'ci' => 'Check-in', 'co' => 'Check-out', 'collab' => 'Commission collaboration', 'amb' => 'Commission code promo', 'adj' => 'Ajustement', 'rev' => 'Annulation'];
const BANK_DEFAULTS = ['ci_c' => 5000, 'co_c' => 5000, 'collab_pct' => 50, 'amb_bp' => 1000, 'amb_off' => 20, 'def' => ['depart' => 5000, 'arrive' => 5000]];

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
function bank_conf(): array {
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
    $p = $info['pts'] ?? null; if (!$p || !$conf['routes']) return null;
    $c1 = norm_txt(city_of($p[0], $p[1])); $c2 = norm_txt(city_of($p[2], $p[3]));
    foreach ($conf['routes'] as $r) {
        if (tarif_end_at($r['from'], $p[0], $p[1], $c1) && tarif_end_at($r['to'], $p[2], $p[3], $c2)) return $r['amount_c'];
        if ($r['both'] && tarif_end_at($r['from'], $p[2], $p[3], $c2) && tarif_end_at($r['to'], $p[0], $p[1], $c1)) return $r['amount_c'];
    }
    return null;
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
    return ['item' => (string)$b['item_id'], 'pts' => $pts, 'ev' => $ev, 'ref' => (string)$b['ref'], 'kc' => $kc, 'label' => $label, 'day' => $day, 'client' => (string)$b['customer_name'], 'test' => b_test($b)];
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
    $t = ['' => 'À valider', 'semaine' => 'Paiements du lundi', 'tarifs' => 'Tarifs'];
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
        nt_meta_set('bank_conf', json_encode(['ci_c' => $ci, 'co_c' => $co, 'collab_pct' => $pct, 'amb_bp' => $bp, 'amb_off' => max(1, min(100, $off)), 'def' => $def, 'routes' => $routes, 'exc' => $excs]));
        audit('gains_tarifs', $u, 'chauffeur', '', 'Tarifs des gains chauffeurs modifiés');
        pr_redirect($path, 'Tarifs enregistrés. Ils valent pour les prochaines validations.');
    }
    if ($path === '/gains/tarifs' && $do === 'code') {
        $drv = bank_driver_by_id((int)($_POST['driver'] ?? 0)); if (!$drv) pr_redirect($path, null, 'Chauffeur introuvable.');
        if (bank_amb_live($drv)) pr_redirect($path, null, 'Ce chauffeur a déjà un code.');
        $code = promo_norm($_POST['code'] ?? ''); if (($e = promo_custom_error($code)) !== '') pr_redirect($path, null, $e);
        $c = bank_conf();
        q('INSERT INTO promo_campaigns (name,list_id,type,value,scope,expires_on,active,bind,unlimited,full_only,partner,partner_email,comm_bp,created_at,created_by) VALUES (?,?,?,?,?,?,1,0,1,0,?,?,?,?,?)',
          ['Chauffeur · ' . tc_label($drv), 0, 'pct', $c['amb_off'], 'transfer,acc,exc,chauf', '', tc_label($drv), '', $c['amb_bp'], now_utc(), $u['username']]);
        $id = (int)db()->lastInsertId();
        try { promo_issue($id, '', '', 'fr', $code); } catch (Throwable $e) { q('DELETE FROM promo_campaigns WHERE id=?', [$id]); pr_redirect($path, null, 'Ce code existe déjà. Choisissez-en un autre.'); }
        audit('gains_code', $u, 'chauffeur', (string)$drv['id'], 'Code promo ' . $code . ' créé pour ' . tc_label($drv));
        pr_redirect($path, 'Code ' . $code . ' créé pour ' . tc_label($drv) . '.');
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

function bank_todo_page(array $u): never {
    $t = ''; $n = 0;
    foreach (bank_pending_tasks() as $p) {
        $n++; $dv = $p['def'];
        $t .= '<li class="amb-p"><div><b>' . h(tc_label($p['driver'])) . '</b><small>' . h(ldate($p['day'], 'fr')) . ' · ' . h(TC_KINDS[$p['kc']][0] ?? '') . ' · ' . h($p['label']) . ' · ' . h($p['client']) . '</small></div>'
          . pr_form('/gains', '<input type="hidden" name="do" value="task"><input type="hidden" name="ev" value="' . h($p['ev']) . '"><label>Gain du chauffeur (MAD)<input name="amount" inputmode="decimal" value="' . ($dv !== null ? h(rtrim(rtrim(number_format($dv / 100, 2, '.', ''), '0'), '.')) : '') . '" placeholder="' . ($dv === null ? 'à fixer' : '') . '"' . ($dv === null ? ' required' : '') . '></label><button class="sv-btn">Valider</button>', '') . '</li>';
    }
    $c = ''; foreach (q("SELECT * FROM bank_collab WHERE status='pending' ORDER BY id")->fetchAll() as $r) {
        $n++; $drv = q('SELECT * FROM cal_users WHERE id=?', [$r['driver_id']])->fetch() ?: ['name' => '?', 'username' => '?'];
        $c .= '<li class="amb-p"><div><b>' . h(tc_label($drv)) . '</b><small>' . h($r['concept']) . ' · reçu du commerçant ' . h(money((int)$r['received_c'])) . ($r['ev'] !== '' ? ' · ' . h(($ti = bank_task_info((string)$r['ev'])) ? ($ti['label'] . ' (' . $ti['ref'] . ')') : $r['ev']) : '') . ' · part du chauffeur ' . (int)$r['pct'] . ' %</small></div>'
          . pr_form('/gains', '<input type="hidden" name="do" value="collab"><input type="hidden" name="id" value="' . (int)$r['id'] . '"><label>Montant reçu (MAD)<input name="amount" inputmode="decimal" value="' . h(rtrim(rtrim(number_format($r['received_c'] / 100, 2, '.', ''), '0'), '.')) . '"></label><button class="sv-btn" name="ok" value="1">Valider</button> <button class="sv-btn ghost danger-o" name="ok" value="0">Refuser</button>', '') . '</li>';
    }
    $a = ''; foreach (bank_pending_amb() as $p) {
        $n++;
        $a .= '<li class="amb-p"><div><b>' . h(tc_label($p['driver'])) . '</b><small>' . h(ldate($p['day'], 'fr')) . ' · ' . h($p['client']) . ' · ' . h($p['label']) . ' · payé ' . h(money($p['got_c'])) . ' × ' . h(promo_comm_text($p['bp'])) . '</small></div><div class="amb-amt">' . h(money($p['comm_c'])) . '</div>'
          . pr_form('/gains', '<input type="hidden" name="do" value="amb"><input type="hidden" name="ref" value="' . h($p['ref']) . '"><input type="hidden" name="driver" value="' . (int)$p['driver']['id'] . '"><button class="sv-btn">Valider</button>', '') . '</li>';
    }
    $opts = ''; foreach (bank_drivers() as $d) if ((int)$d['active']) $opts .= '<option value="' . (int)$d['id'] . '">' . h(tc_label($d)) . '</option>';
    $sec = fn($title, $body, $empty) => '<h2 class="pr-h">' . $title . '</h2>' . ($body !== '' ? '<ul class="amb-pl">' . $body . '</ul>' : '<div class="rs-empty"><span>' . $empty . '</span></div>');
    shell($u, 'gains', 'Gains des chauffeurs', '<div class="rs"><header class="rs-h"><h1>Gains des chauffeurs</h1><p>Rien n\'apparaît dans l\'application d\'un chauffeur tant que vous n\'avez pas validé. ' . ($n ? $n . ' élément(s) attendent.' : 'Tout est à jour.') . '</p></header>'
      . bank_tabs('') . pr_flash_html()
      . $sec('Services terminés', $t, 'Aucun service terminé en attente.') . $sec('Commissions déclarées (collaboration)', $c, 'Aucune déclaration en attente.') . $sec('Commissions des codes promo', $a, 'Aucune commission de code promo en attente.')
      . '<h2 class="pr-h">Ajouter une ligne</h2><p class="hint">Pour un check-in ou un check-out confirmé, un bonus ou une correction (montant négatif possible).</p>'
      . pr_form('/gains', '<input type="hidden" name="do" value="adj"><label>Chauffeur<select name="driver">' . $opts . '</select></label><label>Type<select name="kind"><option value="ci">Check-in</option><option value="co">Check-out</option><option value="adj">Ajustement</option></select></label>'
        . '<label>Montant (MAD)<input name="amount" inputmode="decimal" required></label><label>Date<input type="date" name="day" value="' . h(today_ma()) . '"></label><label>Note<input name="label" maxlength="120"></label><button class="sv-btn">Ajouter</button>', 'Ajouter cette ligne ?')
      . '</div>' . rs_js());
}

function bank_week_page(array $u): never {
    $today = today_ma(); $next = bank_pay_on($today); $h = '';
    foreach (bank_drivers() as $d) {
        $due = bank_due((int)$d['id'], $next); $sum = array_sum(array_map(fn($l) => (int)$l['amount_c'], $due));
        $all = q('SELECT * FROM bank_lines WHERE driver_id=? ORDER BY pay_on DESC, service_day DESC, id DESC LIMIT 120', [$d['id']])->fetchAll();
        if (!$all) continue;
        $rows = '';
        foreach ($all as $l) $rows .= '<tr><td>' . h(ldate($l['service_day'], 'fr')) . '<small>pour le lundi ' . h(ldate($l['pay_on'], 'fr')) . '</small></td><td>' . h(BANK_KINDS[$l['kind']] ?? '') . '</td><td>' . h($l['label']) . '</td><td class="n"><b>' . h(money((int)$l['amount_c'])) . '</b><small>' . ($l['payout_id'] ? 'versé' : 'à verser') . '</small></td>'
          . '<td>' . (!$l['payout_id'] && $l['kind'] !== 'rev' && !q('SELECT 1 FROM bank_lines WHERE ukey=?', ['rev:' . $l['id']])->fetch() ? pr_form('/gains/semaine', '<input type="hidden" name="do" value="rev"><input type="hidden" name="line" value="' . (int)$l['id'] . '"><input name="why" maxlength="80" placeholder="Motif"><button class="sv-btn ghost danger-o">Annuler</button>', 'Annuler cette ligne ? Une ligne de correction sera ajoutée.') : '') . '</td></tr>';
        $h .= '<section class="amb-wrap"><h3 class="pr-h">' . h(tc_label($d)) . '</h3><p><b>' . h(money($sum)) . '</b> à verser le lundi ' . h(ldate($next, 'fr')) . ' (du ' . h(ldate(ics_add_days($next, -7), 'fr')) . ' au ' . h(ldate(ics_add_days($next, -1), 'fr')) . ')</p>'
          . ($sum > 0 ? pr_form('/gains/semaine', '<input type="hidden" name="do" value="pay"><input type="hidden" name="driver" value="' . (int)$d['id'] . '"><input type="hidden" name="upto" value="' . h($next) . '"><label>Note<input name="note" maxlength="160" placeholder="Espèces, virement…"></label><button class="sv-btn">Marquer comme versé</button>', 'Enregistrer ce versement de ' . rs_mad($sum) . ' ?') : '')
          . '<details><summary>Détail des lignes</summary><table class="amb"><thead><tr><th>Date</th><th>Origine</th><th>Détail</th><th class="n">Montant</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></details></section>';
    }
    $hist = ''; foreach (q('SELECT p.*, u.name, u.username FROM bank_payouts p LEFT JOIN cal_users u ON u.id=p.driver_id ORDER BY p.id DESC LIMIT 60')->fetchAll() as $p)
        $hist .= '<tr><td>' . h($p['paid_on']) . '</td><th scope="row">' . h(trim((string)$p['name']) !== '' ? $p['name'] : $p['username']) . '</th><td class="n"><b>' . h(money((int)$p['amount_c'])) . '</b></td><td>' . h($p['note']) . '</td></tr>';
    shell($u, 'gains', 'Paiements du lundi', '<div class="rs"><header class="rs-h"><h1>Paiements du lundi</h1><p>Ce qui est validé du lundi au dimanche se verse le lundi suivant. Ce que vous validez en retard passe à la semaine d\'après.</p></header>'
      . bank_tabs('semaine') . pr_flash_html() . ($h !== '' ? $h : '<div class="rs-empty"><b>Rien à verser</b><span>Aucune ligne validée pour le moment.</span></div>')
      . '<h2 class="pr-h">Déjà versé</h2>' . ($hist !== '' ? '<div class="amb-wrap"><table class="amb"><thead><tr><th>Date</th><th>Chauffeur</th><th class="n">Montant</th><th>Note</th></tr></thead><tbody>' . $hist . '</tbody></table></div>' : '<p class="hint">Aucun versement.</p>') . '</div>' . rs_js());
}

function bank_rates_page(array $u): never {
    $c = bank_conf(); $mad = fn($v) => $v === null ? '' : h(rtrim(rtrim(number_format($v / 100, 2, '.', ''), '0'), '.'));
    $rows = ''; foreach (TC_KINDS as $k => [$lab]) { if (in_array($k, ['ci', 'co'], true)) continue; $rows .= '<label>' . h($lab) . ' (MAD, vide = variable)<input name="def_' . $k . '" inputmode="decimal" value="' . $mad($c['def'][$k] ?? null) . '"></label>'; }
    $opt = function (string $sel) { $o = '<option value="">—</option>'; $cs = [];
        foreach (loc_base() as $b) if ($b['city'] !== '') $cs[$b['city']] = 1;
        foreach (array_keys($cs) as $c) $o .= '<option value="city:' . h($c) . '"' . ($sel === 'city:' . $c ? ' selected' : '') . '>Ville · ' . h($c) . '</option>';
        foreach (loc_base() as $b) $o .= '<option value="place:' . h($b['id']) . '"' . ($sel === 'place:' . $b['id'] ? ' selected' : '') . '>' . h($b['name']) . '</option>';
        return $o; };
    $rr = $c['routes']; for ($i = 0; $i < 2; $i++) $rr[] = ['from' => ['t' => '', 'v' => ''], 'to' => ['t' => '', 'v' => ''], 'amount_c' => null, 'both' => true];
    $rt = ''; foreach ($rr as $i => $r) $rt .= '<div class="bk-rt"><label>De<select name="rt_from[' . $i . ']">' . $opt($r['from']['t'] . ':' . $r['from']['v']) . '</select></label><label>À<select name="rt_to[' . $i . ']">' . $opt($r['to']['t'] . ':' . $r['to']['v']) . '</select></label>'
        . '<label>Gain (MAD)<input name="rt_amt[' . $i . ']" inputmode="decimal" value="' . $mad($r['amount_c']) . '"></label><label class="chk"><input type="checkbox" name="rt_both[' . $i . ']" value="1"' . ($r['both'] ? ' checked' : '') . '> Dans les deux sens</label></div>';
    $ex = ''; foreach (doc_all()['exc'] ?? [] as $x) $ex .= '<label>' . h((string)($x['n'] ?? $x['id'])) . ' (MAD, vide = variable)<input name="exc_amt[' . h($x['id']) . ']" inputmode="decimal" value="' . $mad($c['exc'][$x['id']] ?? null) . '"></label>';
    $codes = ''; foreach (bank_drivers() as $d) {
        if (!(int)$d['active']) continue; $cp = bank_amb_live($d);
        $codes .= '<li class="amb-p"><div><b>' . h(tc_label($d)) . '</b><small>' . ($cp ? 'Code actif · commission ' . h(promo_comm_text((int)$cp[0]['comm_bp'])) : 'Pas de code promo') . '</small></div>'
          . ($cp ? '' : pr_form('/gains/tarifs', '<input type="hidden" name="do" value="code"><input type="hidden" name="driver" value="' . (int)$d['id'] . '"><label>Code (4 à 16 lettres ou chiffres)<input name="code" maxlength="16" required></label><button class="sv-btn">Créer le code</button>', 'Créer ce code promo ?')) . '</li>';
    }
    shell($u, 'gains', 'Tarifs des gains', '<div class="rs"><header class="rs-h"><h1>Tarifs des gains</h1><p>Valeurs proposées à la validation. Vous pouvez toujours les changer service par service.</p></header>' . bank_tabs('tarifs') . pr_flash_html()
      . pr_form('/gains/tarifs', '<input type="hidden" name="do" value="conf">' . $rows
        . '<label>Check-in (MAD)<input name="ci" inputmode="decimal" value="' . $mad($c['ci_c']) . '"></label><label>Check-out (MAD)<input name="co" inputmode="decimal" value="' . $mad($c['co_c']) . '"></label>'
        . '<label>Part du chauffeur sur une commission collaboration (%)<input name="collab_pct" inputmode="numeric" value="' . (int)$c['collab_pct'] . '"></label>'
        . '<label>Commission sur ce que paie un client avec son code (%)<input name="amb_pct" inputmode="decimal" value="' . h(rtrim(rtrim(number_format($c['amb_bp'] / 100, 2, '.', ''), '0'), '.')) . '"></label>'
        . '<label>Remise du client avec le code d\'un chauffeur (%)<input name="amb_off" inputmode="numeric" value="' . (int)$c['amb_off'] . '"></label>'
        . '<h2 class="pr-h">Trajets à gain fixe</h2><p class="hint">Un trajet précis rapporte toujours le même montant, quel que soit le chauffeur. Pour les autres, vous le fixez à la validation. Vide = pas de gain fixe.</p>' . $rt
        . ($ex !== '' ? '<h2 class="pr-h">Gain par excursion</h2>' . $ex : '') . '<button class="sv-btn">Enregistrer</button>')
      . '<h2 class="pr-h">Codes promo des chauffeurs</h2><ul class="amb-pl">' . $codes . '</ul></div>' . rs_js());
}

/** Nom attendu par task.php : crée les tables avant d'ouvrir sa transaction (MariaDB fermerait la transaction sur un CREATE TABLE). */
function ensure_bank_schema(): void { bank_ensure(); }
