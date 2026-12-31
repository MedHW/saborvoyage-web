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
    $mT = money_split($today, $today);
    $paidToday = $mT['payzone'];
    $newToday = $c("SELECT COUNT(*) FROM bookings WHERE $real AND created_at>=?", [$utc($d0)]);
    $m7 = money_split((clone $d0)->modify('-6 days')->format('Y-m-d'), $today);
    $bal = $c("SELECT COALESCE(SUM(total_c-paid_c),0) FROM bookings WHERE $real AND gateway<>'manual' AND " . RS_BAL_SQL);
    $nBal = $c("SELECT COUNT(*) FROM bookings WHERE $real AND gateway<>'manual' AND " . RS_BAL_SQL);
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

    /* La semaine : tous les services, comme dans le calendrier (sans montant). */
    $week = array_fill_keys(array_map(fn($i) => (clone $d0)->modify("+$i days")->format('Y-m-d'), range(0, 6)), []);
    try { ensure_tc_schema(); dgm_schema(); foreach (dgm_cal_events($today, (string)array_key_last($week)) as $e) if (isset($week[$e['date'] ?? ''])) $week[$e['date']][] = $e; } catch (Throwable $e) {}
    static $JC = ['Dim.', 'Lun.', 'Mar.', 'Mer.', 'Jeu.', 'Ven.', 'Sam.'];
    $kc = fn(array $e) => 'k-' . preg_replace('/[^a-z]/', '', (string)($e['kc'] ?? ''));
    $what = fn(array $e) => match ($e['kc'] ?? '') { 'ci' => 'Arrivée', 'co' => 'Départ', default => (string)(($e['label'] ?? '') !== '' ? $e['label'] : trim(($e['from'] ?? '') . ' → ' . ($e['to'] ?? ''), ' →')) };
    $strip = ''; $tom = $fil = '';
    $cal = sup_allows($u, 'calendriers');   // le lien n'apparaît que si la page s'ouvre
    $pmk = []; if (function_exists('ptn_marks') && ptn_role($u)) { try { foreach (ptn_marks(array_column(array_merge(...array_values($week)) ?: [], 'ref')) as $k0 => $m0) if ($m0['st'] !== 'no') $pmk[$k0] = ptn_label($m0); } catch (Throwable $e) {} }   // déléguée à un partenaire : direction uniquement
    $slip = fn(array $e) => '<a href="/reservations/' . h((string)$e['ref']) . '" class="' . $kc($e) . (isset($pmk[$e['ref'] ?? '']) ? ' ptn' : '') . '"><time>' . h((string)($e['time'] ?? '') ?: '—') . '</time><span><b class="notranslate">' . h((string)($e['client'] ?? '')) . '</b><small>' . h($what($e)) . '</small>' . (isset($pmk[$e['ref'] ?? '']) ? '<small class="ptn-chip ' . $pmk[$e['ref']][0] . '">' . $pmk[$e['ref']][1] . '</small>' : '') . '</span></a>';
    foreach (array_keys($week) as $i => $d) {
        $l = $week[$d]; usort($l, fn($x, $y) => strcmp((string)($x['time'] ?? ''), (string)($y['time'] ?? ''))); $n = count($l);
        $strip .= '<div><header><b>' . ($i ? $JC[(int)date('w', strtotime($d))] . ' ' . (int)substr($d, 8) : 'Aujourd\'hui') . '</b><span>' . ($n ?: '') . '</span></header>';
        foreach (array_slice($l, 0, 5) as $e) $strip .= '<a href="/reservations/' . h((string)$e['ref']) . '" class="' . $kc($e) . (isset($pmk[$e['ref'] ?? '']) ? ' ptn' : '') . '" title="' . h($what($e) . (isset($pmk[$e['ref'] ?? '']) ? ' · Déléguée' : '')) . '"><span>' . h((string)($e['time'] ?? '')) . '</span><b class="notranslate">' . h((string)($e['client'] ?? '')) . '</b></a>';
        $strip .= $n > 5 ? ($cal ? '<a class="more" href="/calendriers">+ ' . ($n - 5) . '</a></div>' : '<small>+ ' . ($n - 5) . '</small></div>') : ($n ? '</div>' : '<small>Rien de prévu</small></div>');
        if ($i === 0) $fil = implode('', array_map($slip, $l)); if ($i === 1) $tom = implode('', array_map($slip, $l));
    }
    $sheet = fn(string $t, string $in, string $more = '', string $cls = '') => '<section class="v3-sh ' . $cls . '"><header><h2>' . $t . '</h2>' . $more . '</header>' . $in . '</section>';
    $none = fn(string $t) => '<p class="v3-no">' . $t . '</p>'; $last = '';
    foreach (pay_rows('', null, null, 5) as $r) $last .= '<a href="/reservations/' . h($r['ref']) . '" class="k-' . h($r['kind']) . '"><span><b class="notranslate">' . h($r['who']) . '</b><small>' . h($r['what']) . '</small></span><em class="' . $r['acc'] . '">' . h($r['how']) . '</em><b>' . h(rs_mad($r['c'])) . '</b></a>';
    $all = ($u['role'] ?? '') === 'owner' ? '/notifications' : '/reservations?s=paid';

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
    shell($u, 'home', 'Accueil', '<div class="hp"><header class="v3-h"><h1>' . h(ucfirst($date)) . '</h1></header>'
      . '<div class="v3-wk">' . $strip . '</div>'
      . '<div class="v3-fil">' . $sheet('Le fil du jour', $fil !== '' ? '<div class="v3-slip">' . $fil . '</div>' : $none('Aucun service aujourd\'hui.'), $cal ? '<a href="/calendriers">Calendrier</a>' : '') . '</div>'
      . '<div class="kpi">' . $kp('Payzone · aujourd\'hui', h(rs_mad($paidToday)), $newToday . ' nouvelle' . ($newToday > 1 ? 's' : '') . ' réservation' . ($newToday > 1 ? 's' : ''))
      . $kp('Payzone · 7 jours', h(rs_mad($m7['payzone'])))
      . $kp('Hors Payzone · 7 jours', h(rs_mad($m7['outside'])), 'Espèces, TPE, virement')
      . $kp('Externes · 7 jours', h(rs_mad($m7['ext']['sold'])), $m7['ext']['sold_n'] . ' vendue' . ($m7['ext']['sold_n'] > 1 ? 's' : '') . ' · compte à part')
      . $kp('Soldes à encaisser', h(rs_mad($bal)), $nBal . ' réservation' . ($nBal > 1 ? 's' : ''))
      . $kp('Visiteurs · 7 jours', number_format($vis, 0, ',', "\u{202F}"), $go . ' ont commencé à réserver') . '</div>'
      . '<div class="v3-g2">' . $sheet('À traiter', '<ul class="todo">' . $todoH . '</ul>') . $sheet('Derniers paiements', $last !== '' ? '<div class="v3-pay nt">' . $last . '</div>' : $none('Aucun paiement reçu pour l\'instant.'), '<a href="' . $all . '">Tout voir</a>') . '</div>'
      . '<div class="v3-fil">' . $sheet('Demain', $tom !== '' ? '<div class="v3-slip">' . $tom . '</div>' : $none('Aucun service demain.')) . '</div></div>');
}
