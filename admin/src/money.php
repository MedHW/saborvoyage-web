<?php
declare(strict_types=1);
/* Argent reçu : « Encaissements » (direction) et « Notifications » de paiement (propriétaire).
   Les deux comptes ne se mélangent jamais : Payzone d'un côté, tout le reste de l'autre, avec les règles de money_split (booking.php). Lecture seule. */

/** Paiements reçus, du plus récent au plus ancien : [id, ref, at (UTC), c (centimes, net), acc (pz|hand), how, who, what, kind]. $acc : '' = les deux comptes. $from / $to : jours inclus, comme money_split. */
function pay_rows(string $acc = '', ?string $from = null, ?string $to = null, int $max = 500): array {
    ensure_collect_columns();
    $pzc = essai_env() ? "gateway IN ('payzone','sandbox')" : "gateway='payzone'"; $real = SV_SQL_REAL; $o = [];
    $w = fn(string $col) => $from !== null ? " AND SUBSTR($col,1,10) BETWEEN ? AND ?" : ''; $p = $from !== null ? [$from, (string)$to] : [];
    $base = fn(array $b) => ['ref' => (string)$b['ref'], 'who' => (string)$b['customer_name'], 'what' => (string)$b['item_label'], 'kind' => (string)$b['kind'], 'ph' => bk_photo($b)];
    if ($acc === '' || $acc === 'pz') foreach (q("SELECT * FROM bookings WHERE paid_c>0 AND $pzc AND paid_at IS NOT NULL AND $real" . $w('paid_at') . " ORDER BY paid_at DESC LIMIT $max", $p)->fetchAll() as $b)
        $o[] = $base($b) + ['id' => $b['ref'] . '|1', 'at' => (string)$b['paid_at'], 'c' => (int)$b['paid_c'] - (int)$b['refunded_c'], 'acc' => 'pz', 'how' => 'Payzone'];
    if ($acc === '' || $acc === 'hand') {
        foreach (q("SELECT * FROM bookings WHERE paid_c>0 AND NOT ($pzc) AND gateway<>'manual' AND paid_at IS NOT NULL AND $real" . $w('paid_at') . " ORDER BY paid_at DESC LIMIT $max", $p)->fetchAll() as $b)
            $o[] = $base($b) + ['id' => $b['ref'] . '|1', 'at' => (string)$b['paid_at'], 'c' => (int)$b['paid_c'] - (int)$b['refunded_c'], 'acc' => 'hand', 'how' => 'Autre paiement'];
        foreach (q("SELECT * FROM bookings WHERE status='paid' AND balance_paid_at IS NOT NULL AND COALESCE(balance_how,'')<>'third' AND gateway<>'manual' AND total_c>paid_c AND $real" . $w('balance_paid_at') . " ORDER BY balance_paid_at DESC LIMIT $max", $p)->fetchAll() as $b)
            $o[] = $base($b) + ['id' => $b['ref'] . '|2', 'at' => (string)$b['balance_paid_at'], 'c' => (int)$b['total_c'] - (int)$b['paid_c'], 'acc' => 'hand', 'how' => B_COLLECT[$b['balance_how'] ?? ''] ?? B_COLLECT['cash']];
    }
    if ($acc === 'ext') foreach (q("SELECT * FROM bookings WHERE gateway='manual' AND status='paid' AND total_c>0 AND $real" . $w('created_at') . " ORDER BY created_at DESC LIMIT $max", $p)->fetchAll() as $b) {
        $got = !empty($b['balance_paid_at']) && ($b['balance_how'] ?? '') !== 'third';
        $o[] = $base($b) + ['id' => $b['ref'] . '|x', 'at' => (string)$b['created_at'], 'c' => (int)$b['total_c'] - (int)$b['paid_c'], 'acc' => 'ext', 'how' => $got ? 'Externe · encaissée' : 'Externe · à encaisser'];
    }
    usort($o, fn($a, $b) => strcmp($b['at'], $a['at']));
    return array_slice($o, 0, $max);
}
/** Heure du Maroc d'une date UTC : [jour AAAA-MM-JJ, HH:MM]. */
function pay_when(string $utc): array {
    try { $d = (new DateTime($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Africa/Casablanca')); return [$d->format('Y-m-d'), $d->format('H:i')]; } catch (Throwable $e) { return [substr($utc, 0, 10), '']; }
}
function pay_day(string $d): string { $t = today_ma(); return $d === $t ? 'Aujourd\'hui' : ($d === gmdate('Y-m-d', strtotime($t . ' UTC') - 86400) ? 'Hier' : fr_day($d)); }
/** Liste de paiements groupée par jour. $seen : au-delà de cette date UTC, la ligne est marquée comme nouvelle. */
function pay_list(array $rows, string $empty, ?string $seen = null): string {
    if (!$rows) return '<section class="v3-sh"><p class="v3-no"><b>' . $empty . '</b></p></section>';
    $days = []; foreach ($rows as $r) $days[pay_when($r['at'])[0]][] = $r;
    $o = '';
    foreach ($days as $d => $l) {
        $o .= '<section class="v3-sh"><header><h2>' . h(pay_day($d)) . '</h2><b>' . h(rs_mad(array_sum(array_column($l, 'c')))) . '</b></header><div class="v3-pay">';
        foreach ($l as $r) $o .= '<a href="/reservations/' . h($r['ref']) . '" class="k-' . h($r['kind']) . ' wph' . ($seen !== null && $r['at'] > $seen ? ' new' : '') . '">' . ph_i($r['ph']) . '<time>' . h(pay_when($r['at'])[1]) . '</time><span><b class="notranslate">' . h($r['who']) . '</b><small>' . h($r['what']) . '</small></span><em class="' . $r['acc'] . '">' . h($r['how']) . '</em><b>' . h(rs_mad($r['c'])) . '</b></a>';
        $o .= '</div></section>';
    }
    return $o;
}
function money_page(array $u, string $path): never {
    if (!sup_allows($u, '#dir')) { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Cette page est réservée à la direction.</p>'); }
    $sub = trim(substr($path, strlen('/encaissements')), '/');
    if ($sub === '') {
        $rows = q('SELECT * FROM bookings WHERE ' . SV_SQL_REAL . " AND gateway<>'manual' AND " . RS_BAL_SQL . ' ORDER BY starts_on, id')->fetchAll(); $t = today_ma();
        $past = array_filter($rows, fn($b) => $b['starts_on'] < $t); $sum = fn(array $l) => rs_mad(array_sum(array_map('balance_c', $l))); $o = '';
        foreach ([['En retard', $past], ['À venir', array_filter($rows, fn($b) => $b['starts_on'] >= $t)]] as [$name, $l]) {
            if (!$l) continue;
            $o .= '<section class="v3-sh"><header><h2>' . $name . '</h2><b>' . h($sum($l)) . '</b></header><div class="v3-pay">';
            foreach ($l as $b) $o .= '<a href="/reservations/' . h($b['ref']) . '" class="wph k-' . h($b['kind']) . '">' . ph_i(bk_photo($b)) . '<time>' . h(fr_day((string)$b['starts_on'], false)) . '</time><span><b class="notranslate">' . h($b['customer_name']) . '</b><small>' . h($b['item_label']) . '</small></span><em>' . ((int)$b['paid_c'] ? 'Acompte reçu' : 'Rien reçu') . '</em><b>' . h(rs_mad(balance_c($b))) . '</b></a>';
            $o .= '</div></section>';
        }
        shell($u, 'enc', 'À encaisser', '<header class="v3-h"><h1>À encaisser</h1></header><div class="kpi">'
          . '<div><small>Reste à encaisser</small><b>' . h($sum($rows)) . '</b><span>' . count($rows) . ' réservation' . (count($rows) > 1 ? 's' : '') . '</span></div><div><small>En retard</small><b>' . h($sum($past)) . '</b><span>service déjà passé</span></div></div>'
          . ($o ?: '<section class="v3-sh"><p class="v3-no"><b>Rien à encaisser</b>Tout est payé.</p></section>'));
    }
    $acc = ['payzone' => 'pz', 'hors-payzone' => 'hand', 'externes' => 'ext'][$sub] ?? null;
    if ($acc === null) { http_response_code(404); shell($u, '', 'Introuvable', '<h1>Page introuvable</h1>'); }
    $per = in_array($_GET['p'] ?? '', ['7', '90'], true) ? (int)$_GET['p'] : 30; $to = gmdate('Y-m-d'); $from = gmdate('Y-m-d', time() - ($per - 1) * 86400);
    $m = money_split($from, $to); $rows = pay_rows($acc, $from, $to, 2000); $n = count($rows);
    $seg = ''; foreach ([7, 30, 90] as $d) $seg .= '<a href="/encaissements/' . $sub . '?p=' . $d . '"' . ($d === $per ? ' class="on" aria-current="true"' : '') . '>' . $d . ' jours</a>';
    $pay = fn($n) => $n . ' paiement' . ($n > 1 ? 's' : '');
    $x = $m['ext'];
    if ($acc === 'ext') $k = '<div><small>Vendues sur la période</small><b>' . h(rs_mad($x['sold'])) . '</b><span>' . $x['sold_n'] . ' réservation' . ($x['sold_n'] > 1 ? 's' : '') . '</span></div><div><small>Encaissé sur la période</small><b>' . h(rs_mad($x['collected'])) . '</b><span>' . $x['collected_n'] . ' réservation' . ($x['collected_n'] > 1 ? 's' : '') . '</span></div><div><small>Reste à encaisser</small><b>' . h(rs_mad($x['pending'])) . '</b><span>' . $x['pending_n'] . ' en cours</span></div>';
    else $k = $acc === 'pz' ? '<div><small>Reçu par Payzone, net</small><b>' . h(rs_mad($m['payzone'])) . '</b><span>' . $pay($n) . '</span></div><div><small>Hors Payzone, même période</small><b>' . h(rs_mad($m['outside'])) . '</b><span>compté à part</span></div>'
      : '<div><small>Reçu hors Payzone</small><b>' . h(rs_mad($m['outside'])) . '</b><span>' . $pay($n) . '</span></div>' . implode('', array_map(fn($h, $l) => '<div><small>' . $l . '</small><b>' . h(rs_mad($m['hand'][$h])) . '</b></div>', array_keys(B_COLLECT), B_COLLECT)) . ($m['other_online'] ? '<div><small>Autre paiement</small><b>' . h(rs_mad($m['other_online'])) . '</b></div>' : '');
    shell($u, 'enc', $acc === 'pz' ? 'Payzone' : ($acc === 'ext' ? 'Externes' : 'Hors Payzone'), '<header class="v3-h"><h1>' . ($acc === 'pz' ? 'Payzone' : ($acc === 'ext' ? 'Réservations externes' : 'Hors Payzone')) . '</h1><nav class="v3-seg" aria-label="Période">' . $seg . '</nav></header><div class="kpi">' . $k . '</div>' . pay_list($rows, 'Aucun paiement sur cette période'));
}

/* ---------- Notifications de paiement (propriétaire seulement) ---------- */
function paynote_seen(array $u): string { return nt_meta_get('pn_seen:' . (int)$u['id']) ?? gmdate('Y-m-d H:i:s', time() - 86400); }
function paynote_unseen(array $u): int {
    if (($u['role'] ?? '') !== 'owner') return 0;
    try { $s = paynote_seen($u); return count(array_filter(pay_rows('', null, null, 100), fn($r) => $r['at'] > $s)); } catch (Throwable $e) { return 0; }
}
function paynote_page(array $u): never {
    if (($u['role'] ?? '') !== 'owner') { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Cette page est réservée au propriétaire.</p>'); }
    $seen = paynote_seen($u); $rows = pay_rows('', null, null, 200); nt_meta_set('pn_seen:' . (int)$u['id'], gmdate('Y-m-d H:i:s'));
    shell($u, 'notif', 'Notifications', '<header class="v3-h"><h1>Notifications</h1><button type="button" class="v3-bt" id="pn-t">Écouter le son</button></header>' . pay_list($rows, 'Aucun paiement reçu pour l\'instant', $seen)
      . '<script>document.getElementById("pn-t").onclick=function(){new Audio("/assets/paiement.mp3").play()}</script>');
}
/** Dernier paiement et nombre de non-lus : interrogé par nav.js pour sonner quand un paiement arrive. */
function paynote_json(array $u): never {
    if (($u['role'] ?? '') !== 'owner') json_out(['error' => 'forbidden'], 403);
    header('Cache-Control: no-store'); $s = paynote_seen($u); $rows = pay_rows('', null, null, 100); $l = $rows[0] ?? null;
    json_out(['unseen' => count(array_filter($rows, fn($r) => $r['at'] > $s)), 'last' => $l ? ['id' => $l['id'], 'ref' => $l['ref'], 'amount' => rs_mad($l['c']), 'who' => $l['who'], 'what' => $l['what'], 'acc' => $l['acc']] : null]);
}
