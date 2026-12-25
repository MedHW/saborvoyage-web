<?php
declare(strict_types=1);
/* Accueil de l'administration : ce qui demande une action aujourd'hui, les prochains services, les dernières réservations. Lecture seule. */

function home_page(array $u): never {
    ensure_booking_schema();
    $tz = new DateTimeZone('Africa/Casablanca');
    $now = new DateTime('now', $tz);
    $d0 = (clone $now)->setTime(0, 0);
    $utc = fn(DateTime $d) => (clone $d)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $today = $now->format('Y-m-d'); $in7 = (clone $now)->modify('+7 days')->format('Y-m-d');
    $real = SV_SQL_REAL;   // sin sandbox ni reservas marcadas TEST

    $c = fn(string $sql, array $p = []) => (int)(q($sql, $p)->fetch(PDO::FETCH_NUM)[0] ?? 0);
    $paidToday = $c("SELECT COALESCE(SUM(paid_c),0) FROM bookings WHERE status='paid' AND $real AND paid_at>=?", [$utc($d0)]);
    $newToday = $c("SELECT COUNT(*) FROM bookings WHERE $real AND created_at>=?", [$utc($d0)]);
    $paid7 = $c("SELECT COALESCE(SUM(paid_c-refunded_c),0) FROM bookings WHERE status='paid' AND $real AND paid_at>=?", [$utc((clone $d0)->modify('-6 days'))]);
    $bal = $c("SELECT COALESCE(SUM(total_c-paid_c),0) FROM bookings WHERE $real AND " . RS_BAL_SQL);
    $nBal = $c("SELECT COUNT(*) FROM bookings WHERE $real AND " . RS_BAL_SQL);
    $nChk = $c("SELECT COUNT(*) FROM bookings WHERE $real AND " . RS_CHECK_SQL);
    $nFail = $c("SELECT COUNT(*) FROM bookings WHERE $real AND status='failed' AND created_at>=?", [$utc((clone $d0)->modify('-7 days'))]);
    $nPend = $c("SELECT COUNT(*) FROM bookings WHERE $real AND " . rs_state_sql('pending'));

    $todo = [];
    try { [$fOk, $fKo] = invoices_sweep(5); $miss = count(invoices_missing(50)); } catch (Throwable $e) { $miss = 0; }
    if ($miss) array_unshift($todo, ['bad', $miss . ' paiement' . ($miss > 1 ? 's' : '') . ' sans facture', 'Émission automatique échouée : ouvrez la réservation et cliquez « Émettre la facture » (détail dans Activité).', '/reservations?s=paid']);
    if ($nChk) $todo[] = ['bad', $nChk . ' réservation' . ($nChk > 1 ? 's' : '') . ' à vérifier', 'Paiement double, montant incohérent ou dates déjà prises.', '/reservations?s=check'];
    if ($nBal) $todo[] = ['warn', 'Solde à encaisser sur place : ' . rs_mad($bal), $nBal . ' réservation' . ($nBal > 1 ? 's' : '') . ' avec acompte payé.', '/reservations?s=balance'];
    if ($nPend) $todo[] = ['', $nPend . ' en attente de paiement', 'Le client a commencé à payer : rien à faire, sauf s\'il appelle.', '/reservations?s=pending'];
    if ($nFail) $todo[] = ['', $nFail . ' paiement' . ($nFail > 1 ? 's' : '') . ' refusé' . ($nFail > 1 ? 's' : '') . ' ou expiré' . ($nFail > 1 ? 's' : '') . ' (7 jours)', 'Le client peut réessayer ; un appel peut sauver la vente.', '/reservations?s=failed'];
    $todoH = '';
    foreach ($todo as [$tone, $t, $s, $href]) $todoH .= '<li class="' . $tone . '"><a href="' . $href . '"><b>' . h($t) . '</b><small>' . h($s) . '</small><span aria-hidden="true">→</span></a></li>';
    if (!$todoH) $todoH = '<li class="ok"><b>Rien à traiter.</b><small>Aucun paiement à vérifier ni solde en attente.</small></li>';

    $row = function (array $b) {
        [$sk, $sl] = rs_state($b);
        return '<tr><td><a href="/reservations/' . h($b['ref']) . '"><b>' . h($b['customer_name']) . '</b></a><small>' . h(B_KIND[$b['kind']] ?? $b['kind']) . ' · ' . h($b['item_label']) . '</small></td>'
          . '<td class="nw">' . h(fr_day($b['starts_on'], false)) . '</td><td class="num nw">' . h(rs_mad((int)$b['total_c'])) . '</td><td><span class="stt stt-' . h($sk) . '">' . h($sl) . '</span></td></tr>';
    };
    $up = ''; foreach (q("SELECT * FROM bookings WHERE $real AND status='paid' AND starts_on BETWEEN ? AND ? ORDER BY starts_on, id LIMIT 8", [$today, $in7])->fetchAll() as $b) $up .= $row($b);
    $last = ''; foreach (q("SELECT * FROM bookings WHERE $real ORDER BY id DESC LIMIT 6")->fetchAll() as $b) $last .= $row($b);
    $tbl = fn(string $rows, string $empty) => $rows ? '<table class="hp-t"><tbody>' . $rows . '</tbody></table>' : '<p class="hp-empty">' . $empty . '</p>';

    // visites : 7 derniers jours (mesure anonyme)
    $vis = $go = 0;
    try {
        ensure_stats_schema(); st_team_schema();
        $a = (clone $now)->modify('-6 days')->format('Y-m-d');
        $vis = $c(st_scope("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ?"), [$a, $today]);
        $go = $c(st_scope("SELECT COUNT(DISTINCT sid) FROM st_ev WHERE d BETWEEN ? AND ? AND t='bo'"), [$a, $today]);
    } catch (Throwable $e) {}

    static $J = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $date = $J[(int)$now->format('w')] . ' ' . fr_day($today);
    $kp = fn(string $l, string $v, string $s = '', string $cls = '') => '<div class="' . $cls . '"><small>' . $l . '</small><b>' . $v . '</b>' . ($s ? '<span>' . $s . '</span>' : '') . '</div>';
    shell($u, 'home', 'Accueil', '<div class="hp"><header class="pg-h"><p class="pg-k">' . h(ucfirst($date)) . '</p><h1>Accueil</h1></header>'
      . '<div class="kpi">' . $kp('Encaissé aujourd\'hui', h(rs_mad($paidToday)), $newToday . ' nouvelle' . ($newToday > 1 ? 's' : '') . ' réservation' . ($newToday > 1 ? 's' : ''))
      . $kp('Encaissé · 7 jours', h(rs_mad($paid7)), '<a href="/reservations?s=paid">Voir les paiements</a>')
      . $kp('Soldes à encaisser', h(rs_mad($bal)), $nBal . ' réservation' . ($nBal > 1 ? 's' : ''), $bal ? 'hot' : '')
      . $kp('Visiteurs · 7 jours', number_format($vis, 0, ',', "\u{202F}"), $go . ' ont commencé à réserver · <a href="/stats">Statistiques</a>') . '</div>'
      . '<section class="blk"><h2>À traiter</h2><ul class="todo">' . $todoH . '</ul></section>'
      . '<div class="two"><section class="blk"><h2>Prochains services <small>7 jours</small></h2>' . $tbl($up, 'Aucun service payé dans les 7 prochains jours.') . '</section>'
      . '<section class="blk"><h2>Dernières réservations <a href="/reservations">Tout voir</a></h2>' . $tbl($last, 'Aucune réservation pour l\'instant.') . '</section></div></div>');
}
