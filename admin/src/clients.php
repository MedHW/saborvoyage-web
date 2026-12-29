<?php
declare(strict_types=1);
/* Clients : une ligne par personne (e-mail), calculée à partir des réservations existantes. Aucune table nouvelle.

   Règles de comptage (les mêmes que les listes promo automatiques) :
   - seules comptent les réservations PAYÉES (status='paid') et RÉELLES (ni test ni sandbox) ;
   - annulées, remboursées, refusées, expirées ou en attente : ignorées ;
   - le montant est ce qui a été encaissé, remboursements partiels déduits.

   Briques réutilisables pour les promotions :
   - clients_aggregate()  → tableau de clients avec leurs compteurs (transfers, logements, excursions, total, montant…) ;
   - clients_segment()    → filtre ce tableau avec des seuils (min. de réservations, de montant, par service, par type…).
   Une règle comme « après 5 voyages, le suivant est offert » = clients_segment($all, ['min_n' => 5]) puis une campagne promo
   (admin/src/promo.php) sur la liste obtenue. Les listes automatiques de /promos utilisent déjà les mêmes seuils. */

const CL_COLS = ['name', 'phone', 'email', 'transfer', 'acc', 'exc', 'n', 'mad'];

/** Sépare « Prénom Nom » en deux parties : le premier mot / le reste. Un seul mot = prénom seul. */
function clients_split(string $full): array {
    $full = trim(preg_replace('/\s+/u', ' ', $full));
    if ($full === '') return ['', ''];
    $p = explode(' ', $full, 2);
    return [$p[0], $p[1] ?? ''];
}

/** Tous les clients ayant au moins une réservation payée réelle. Clé de regroupement : e-mail (sinon téléphone). */
function clients_aggregate(): array {
    $out = [];
    $rows = q("SELECT kind, customer_name, email, phone, paid_c, refunded_c, paid_at, created_at FROM bookings WHERE status='paid' AND " . SV_SQL_REAL . " ORDER BY id")->fetchAll();
    foreach ($rows as $b) {
        $em = mb_strtolower(trim((string)$b['email'])); $ph = trim((string)$b['phone']);
        $key = $em !== '' ? $em : 'tel:' . preg_replace('/\D+/', '', $ph);
        if ($key === 'tel:') continue;
        $c = &$out[$key];
        if (!isset($c)) $c = ['email' => $em, 'phone' => '', 'first' => '', 'last' => '', 'transfer' => 0, 'chauf' => 0, 'rent' => 0, 'acc' => 0, 'exc' => 0, 'n' => 0, 'cents' => 0, 'since' => '', 'last_at' => ''];
        if (isset($c[$b['kind']]) && in_array($b['kind'], ['transfer', 'chauf', 'rent', 'acc', 'exc'], true)) $c[$b['kind']]++;
        $c['n']++;
        $c['cents'] += max(0, (int)$b['paid_c'] - (int)$b['refunded_c']);
        [$f, $l] = clients_split((string)$b['customer_name']);
        if ($f !== '') { $c['first'] = $f; $c['last'] = $l; }       // la plus récente gagne
        if ($ph !== '') $c['phone'] = $ph;
        $d = (string)($b['paid_at'] ?: $b['created_at']);
        if ($c['since'] === '' || $d < $c['since']) $c['since'] = $d;
        if ($d > $c['last_at']) $c['last_at'] = $d;
        unset($c);
    }
    return array_values($out);
}

/** Filtre : min_n (réservations), min_mad (dirhams encaissés), kind (transfer|acc|exc : ne compte que ce service), q (texte libre). */
function clients_segment(array $all, array $f): array {
    $kind = isset(B_KIND[$f['kind'] ?? '']) ? $f['kind'] : '';
    $minN = max(0, (int)($f['min_n'] ?? 0)); $minC = max(0, (int)($f['min_mad'] ?? 0)) * 100;
    $needle = mb_strtolower(trim((string)($f['q'] ?? '')));
    return array_values(array_filter($all, function ($c) use ($kind, $minN, $minC, $needle) {
        if (($kind !== '' ? $c[$kind] : $c['n']) < $minN) return false;
        if ($c['cents'] < $minC) return false;
        if ($needle !== '' && !str_contains(mb_strtolower($c['first'] . ' ' . $c['last'] . ' ' . $c['email'] . ' ' . $c['phone']), $needle)) return false;
        return true;
    }));
}

function clients_sort(array $rows, string $col, string $dir): array {
    $val = fn(array $c) => match ($col) {
        'name' => mb_strtolower($c['first'] . ' ' . $c['last']), 'phone' => preg_replace('/\D+/', '', $c['phone']), 'email' => $c['email'],
        'transfer', 'chauf', 'rent', 'acc', 'exc', 'n' => $c[$col], default => $c['cents'],
    };
    $m = $dir === 'asc' ? 1 : -1;
    usort($rows, fn($a, $b) => $m * ($val($a) <=> $val($b)) ?: strcmp($a['email'], $b['email']));
    return $rows;
}

function clients_page(array $u): never {
    ensure_booking_schema();
    $col = in_array($_GET['s'] ?? '', CL_COLS, true) ? $_GET['s'] : 'mad';
    $dir = ($_GET['d'] ?? '') === 'asc' ? 'asc' : (($_GET['d'] ?? '') === 'desc' ? 'desc' : (in_array($col, ['name', 'email', 'phone'], true) ? 'asc' : 'desc'));
    $f = ['q' => s_clean($_GET['q'] ?? '', 80), 'min_n' => (int)($_GET['min_n'] ?? 0), 'min_mad' => (int)($_GET['min_mad'] ?? 0), 'kind' => (string)($_GET['kind'] ?? '')];
    $all = clients_aggregate();
    $rows = clients_sort(clients_segment($all, $f), $col, $dir);
    $total = count($rows); $per = 50; $pages = max(1, (int)ceil($total / $per));
    $pg = min($pages, max(1, (int)($_GET['p'] ?? 1)));
    $keep = fn(array $x) => '/clients?' . http_build_query(array_filter(array_merge(['q' => $f['q'], 'min_n' => $f['min_n'] ?: '', 'min_mad' => $f['min_mad'] ?: '', 'kind' => $f['kind'], 's' => $col, 'd' => $dir], $x), fn($v) => $v !== '' && $v !== null));

    $labels = ['name' => 'Nom', 'phone' => 'Téléphone', 'email' => 'E-mail', 'transfer' => 'Transferts', 'acc' => 'Logements', 'exc' => 'Excursions', 'n' => 'Total', 'mad' => 'Montant payé'];
    $th = '';
    foreach ($labels as $k => $lab) {
        $on = $col === $k; $nd = $on && $dir === 'desc' ? 'asc' : ($on ? 'desc' : (in_array($k, ['name', 'email', 'phone'], true) ? 'asc' : 'desc'));
        $th .= '<a class="cl-h cl-' . $k . ($on ? ' on' : '') . '" href="' . h($keep(['s' => $k, 'd' => $nd, 'p' => ''])) . '"' . ($on ? ' aria-sort="' . ($dir === 'asc' ? 'ascending' : 'descending') . '"' : '') . '>' . h($lab) . ($on ? '<i aria-hidden="true">' . ($dir === 'asc' ? '↑' : '↓') . '</i>' : '') . '</a>';
    }
    $body = '';
    foreach (array_slice($rows, ($pg - 1) * $per, $per) as $c) {
        $nm = '<span class="cl-fn">' . ($c['first'] !== '' ? h($c['first']) : '—') . '</span>' . ($c['last'] !== '' ? '<span class="cl-ln">' . h($c['last']) . '</span>' : '');
        $body .= '<li class="cl-r"><div class="cl-name">' . $nm . '</div>'
          . '<div class="cl-phone" data-l="Téléphone">' . ($c['phone'] !== '' ? '<a href="tel:' . h(preg_replace('/[^\d+]/', '', $c['phone'])) . '">' . h($c['phone']) . '</a>' : '—') . '</div>'
          . '<div class="cl-email" data-l="E-mail">' . ($c['email'] !== '' ? '<a href="mailto:' . h($c['email']) . '">' . h($c['email']) . '</a>' : '—') . '</div>'
          . '<div class="cl-num" data-l="Transferts">' . $c['transfer'] . '</div><div class="cl-num" data-l="Logements">' . $c['acc'] . '</div><div class="cl-num" data-l="Excursions">' . $c['exc'] . '</div>'
          . '<div class="cl-num cl-n" data-l="Total">' . $c['n'] . '</div><div class="cl-num cl-mad" data-l="Montant payé">' . h(rs_mad($c['cents'])) . '</div></li>';
    }
    $kinds = '<option value="">Tous les services</option>'; foreach (B_KIND as $k => $v) $kinds .= '<option value="' . $k . '"' . ($f['kind'] === $k ? ' selected' : '') . '>' . h($v) . '</option>';
    $filter = '<form class="cl-f" method="get" action="/clients"><input type="hidden" name="s" value="' . h($col) . '"><input type="hidden" name="d" value="' . h($dir) . '">'
      . '<label class="sv-f"><span>Rechercher</span><input type="search" name="q" value="' . h($f['q']) . '" placeholder="Nom, e-mail ou téléphone" autocomplete="off"></label>'
      . '<label class="sv-f"><span>Réservations payées, au moins</span><input type="number" name="min_n" min="0" max="999" value="' . ($f['min_n'] ?: '') . '" inputmode="numeric" placeholder="0"></label>'
      . '<label class="sv-f"><span>Montant payé, au moins (MAD)</span><input type="number" name="min_mad" min="0" value="' . ($f['min_mad'] ?: '') . '" inputmode="numeric" placeholder="0"></label>'
      . '<label class="sv-f"><span>Service</span><select name="kind">' . $kinds . '</select></label><button class="sv-btn">Filtrer</button>'
      . ($f['q'] !== '' || $f['min_n'] || $f['min_mad'] || $f['kind'] !== '' ? '<a class="sv-txt" href="/clients">Effacer les filtres</a>' : '') . '</form>';
    // lien avec les promotions : les mêmes seuils deviennent une liste automatique de destinataires (se met à jour toute seule)
    $promo = '';
    if (can_edit($u) && ($f['min_n'] || $f['min_mad'])) {
        $promo = '<form class="cl-pr" method="post" action="/promos"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="new_list"><input type="hidden" name="kind" value="auto">'
          . '<input type="hidden" name="min_n" value="' . max(1, $f['min_n']) . '"><input type="hidden" name="min_mad" value="' . $f['min_mad'] . '"><input type="hidden" name="skind" value="' . h(isset(B_KIND[$f['kind']]) ? $f['kind'] : '') . '">'
          . '<input name="name" required maxlength="80" aria-label="Nom de la liste" value="' . h('Clients ≥ ' . max(1, $f['min_n']) . ' réservation' . (max(1, $f['min_n']) > 1 ? 's' : '') . ($f['min_mad'] ? ' · ' . $f['min_mad'] . ' MAD' : '')) . '">'
          . '<button class="sv-btn ghost">Créer une liste promo avec ces seuils</button></form>';
    }
    $sumC = 0; foreach ($rows as $c) $sumC += $c['cents'];
    $kp = fn(string $l, string $v) => '<div><small>' . $l . '</small><b>' . $v . '</b></div>';
    $rep = count($all) ? count(array_filter($all, fn($c) => $c['n'] >= 2)) : 0;
    $pager = '';
    if ($pages > 1) $pager = '<nav class="cl-pg" aria-label="Pages">' . ($pg > 1 ? '<a href="' . h($keep(['p' => $pg - 1])) . '">← Précédent</a>' : '<span></span>') . '<span>Page ' . $pg . ' / ' . $pages . '</span>' . ($pg < $pages ? '<a href="' . h($keep(['p' => $pg + 1])) . '">Suivant →</a>' : '<span></span>') . '</nav>';
    shell($u, 'clients', 'Clients', '<link rel="stylesheet" href="/assets/clients.css?v=' . av('clients.css') . '"><div class="cl"><header class="pg-h"><h1>Clients</h1><p class="rs-sub">Une ligne par personne, à partir des réservations payées. Les tests, annulations, remboursements et paiements non aboutis ne comptent pas. Servez-vous-en pour repérer vos meilleurs clients et préparer une promotion.</p></header>'
      . '<div class="kpi">' . $kp('Clients', (string)count($all)) . $kp('Reviennent (2 réservations ou plus)', (string)$rep) . $kp($total === count($all) ? 'Montant encaissé' : 'Montant de la sélection', h(rs_mad($sumC))) . '</div>'
      . $filter . $promo
      . ($total ? '<p class="cl-cnt">' . $total . ' client' . ($total > 1 ? 's' : '') . '</p><div class="cl-t" role="table"><div class="cl-hd" role="row">' . $th . '</div><ul class="cl-l">' . $body . '</ul></div>' . $pager
        : '<div class="rs-empty"><b>Aucun client</b><span>' . ($all ? 'Aucun client ne correspond à ces critères.' : 'Les clients apparaissent ici dès le premier paiement réussi.') . '</span></div>')
      . '<p class="cl-note">Données personnelles (nom, téléphone, e-mail) tirées des réservations, réservées à l\'équipe. Ne les copiez pas hors de l\'administration et n\'envoyez des promotions qu\'aux clients concernés. Pour la CNDP, demandez à votre juriste si ce fichier doit être déclaré.</p></div>');
}
