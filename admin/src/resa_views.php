<?php
declare(strict_types=1);
/* Paginas del admin: reservas y pagos (lista, detalle, acciones, CSV, pagina de pago de pruebas) y registro de actividad. */

/* ---------- Formato legible ---------- */
/** Fecha/hora UTC de la base -> hora de Marruecos, «14/12/2026 18:32» */
function rs_dt(?string $utc, bool $time = true): string {
    if (!$utc) return '—';
    try { $d = new DateTime($utc, new DateTimeZone('UTC')); $d->setTimezone(new DateTimeZone('Africa/Casablanca')); } catch (Throwable $e) { return h($utc); }
    return $d->format($time ? 'd/m/Y H:i' : 'd/m/Y');
}
/** «2027-01-10» -> «10/01/2027» */
function rs_d(?string $ymd): string { return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)$ymd, $m) ? "$m[3]/$m[2]/$m[1]" : (string)$ymd; }
/** Importe en dirhams sin decimales inutiles: «1 200 MAD», «975,50 MAD» */
function rs_mad(int $c, string $cur = 'MAD'): string {
    $s = number_format($c / 100, $c % 100 === 0 ? 0 : 2, ',', "\u{202F}");
    return $s . "\u{00A0}" . ($cur === 'EUR' ? '€' : $cur);
}

/* ---------- Filtros ---------- */
const RS_TABS = ['' => 'Toutes', 'balance' => 'Solde à encaisser', 'check' => 'À vérifier', 'pending' => 'En attente', 'paid' => 'Payées', 'failed' => 'Échecs', 'closed' => 'Annulées'];
const RS_CHECK_SQL = "(note LIKE '%DOUBLE%' OR note LIKE '%ANOMALIE%' OR note LIKE '%CONFLIT%' OR details LIKE '%\"alerts\":[\"%')";
const RS_BAL_SQL = "(status='paid' AND paid_c<total_c AND balance_paid_at IS NULL)";

/** Condicion SQL de una pestana/estado. Los valores salen de listas cerradas; el limite de caducidad es una fecha generada aqui. */
function rs_state_sql(string $s): string {
    $exp = db()->quote(gmdate('Y-m-d H:i:s', time() - 60 * (int)pay_cfg()['expire_minutes']));
    return match ($s) {
        'balance' => RS_BAL_SQL,
        'check' => RS_CHECK_SQL,
        'pending' => "(status='pending' AND created_at>=$exp)",
        'paid' => "status='paid'",
        'failed' => "(status='failed' OR (status='pending' AND created_at<$exp))",
        'expired' => "(status='pending' AND created_at<$exp)",
        'closed' => "status IN ('cancelled','refunded')",
        'cancelled', 'refunded' => "status='$s'",
        default => '',
    };
}
function resa_filters(bool $withState = true): array {
    $f = ['q' => trim((string)($_GET['q'] ?? '')), 's' => (string)($_GET['s'] ?? ''), 'k' => (string)($_GET['k'] ?? ''), 'from' => (string)($_GET['from'] ?? ''), 'to' => (string)($_GET['to'] ?? ''), 'test' => !empty($_GET['test'])];
    $w = []; $p = [];
    if ($f['q'] !== '') { $w[] = '(ref LIKE ? OR code LIKE ? OR customer_name LIKE ? OR email LIKE ? OR phone LIKE ? OR item_label LIKE ?)'; $l = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_substr($f['q'], 0, 80)) . '%'; array_push($p, $l, $l, $l, $l, $l, $l); }
    if (isset(B_KIND[$f['k']])) { $w[] = 'kind=?'; $p[] = $f['k']; } else $f['k'] = '';
    $c = rs_state_sql($f['s']);
    if ($c === '') $f['s'] = ''; elseif ($withState) $w[] = $c;
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['from'])) { $w[] = 'created_at>=?'; $p[] = $f['from'] . ' 00:00:00'; } else $f['from'] = '';
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['to'])) { $w[] = 'created_at<=?'; $p[] = $f['to'] . ' 23:59:59'; } else $f['to'] = '';
    if (!$f['test']) $w[] = SV_SQL_REAL;
    return [$f, $w ? ' WHERE ' . implode(' AND ', $w) : '', $p];
}

/* ---------- Estado visible ---------- */
/** [clave css, etiqueta, nota corta] */
function rs_state(array $b): array {
    $st = booking_view_status($b);
    $part = (int)$b['paid_c'] < (int)$b['total_c'];
    if ($st === 'paid') {
        if (!$part) return ['paid', 'Payée', ''];
        if ($b['balance_paid_at'] && ($b['balance_how'] ?? '') === 'third') return ['paid', 'Payée', 'encaissé par un tiers'];
        if ($b['balance_paid_at']) return ['paid', 'Payée', isset(B_COLLECT[$b['balance_how'] ?? '']) ? 'encaissé sur place · ' . B_COLLECT[$b['balance_how']] : 'solde encaissé sur place'];
        return (int)$b['paid_c'] > 0 ? ['due', 'Acompte payé', 'solde à encaisser'] : ['due', 'À encaisser', 'paiement sur place'];
    }
    return [$st, B_STATUS[$st] ?? $st, ''];
}
function rs_needs_check(array $b): bool {
    $d = $b['d'] ?? (json_decode((string)($b['details'] ?? ''), true) ?: []);
    $n = (string)($b['note'] ?? '');
    return !empty($d['alerts']) || stripos($n, 'DOUBLE') !== false || stripos($n, 'ANOMALIE') !== false || stripos($n, 'CONFLIT') !== false;
}
function badge(array $b): string {
    [$k, $lbl] = rs_state($b);
    return '<span class="bd bd-' . h($k) . '">' . h($lbl) . '</span>' . (rs_needs_check($b) ? ' <span class="bd bd-failed">À vérifier</span>' : '') . (b_test($b) ? ' <span class="bd bd-test">TEST</span>' : '');
}
function balance_c(array $b): int { return $b['status'] === 'paid' && !$b['balance_paid_at'] ? max(0, (int)$b['total_c'] - (int)$b['paid_c']) : 0; }

function fr_day(string $d, bool $year = true): string {
    static $M = ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $d, $m)) return $d;
    return (int)$m[3] . ' ' . $M[(int)$m[2]] . ($year ? ' ' . $m[1] : '');
}
/* ---------- Textos del historial (compartidos con la page Activité) ---------- */
/** accion => [etiqueta, tono: ok|warn|bad|info, categoria] */
const RS_ACT = [
    'reservation_creee' => ['Réservation créée', 'info', 'pay'], 'paiement_ok' => ['Paiement confirmé', 'ok', 'pay'], 'paiement_refuse' => ['Paiement refusé par la banque', 'bad', 'pay'],
    'paiement_nouvel_essai' => ['Nouvel essai de paiement', 'info', 'pay'], 'paiement_double' => ['Paiement reçu en double', 'bad', 'pay'], 'paiement_anomalie' => ['Paiement incohérent (montant ou devise)', 'bad', 'pay'],
    'paiement_sur_annulee' => ['Paiement reçu sur une réservation annulée', 'bad', 'pay'], 'passerelle_erreur' => ['Erreur de la passerelle Payzone', 'bad', 'pay'], 'conflit_dates' => ['Dates déjà occupées', 'bad', 'pay'],
    'solde_encaisse' => ['Solde encaissé sur place', 'ok', 'pay'], 'reservation_annulee' => ['Réservation annulée', 'warn', 'pay'], 'remboursement_note' => ['Remboursement enregistré', 'warn', 'pay'],
    'tiers' => ['Gérée par un tiers', 'info', 'pay'], 'tiers_annule' => ['Tiers annulé', 'warn', 'pay'],
    'soustraitance_rouverte' => ['Lien du partenaire rouvert', 'info', 'pay'], 'soustraitance_proposee' => ['Service proposé à un partenaire', 'info', 'pay'], 'soustraitance_acceptee' => ['Mission acceptée par le partenaire', 'ok', 'pay'], 'soustraitance_refusee' => ['Mission déclinée par le partenaire', 'warn', 'pay'], 'soustraitance_expiree' => ['Partenaire sans réponse dans le délai', 'warn', 'pay'], 'soustraitance_prolongee' => ['Délai du partenaire prolongé', 'info', 'pay'], 'soustraitance_retiree' => ['Proposition au partenaire retirée', 'warn', 'pay'],
    'note' => ['Note interne modifiée', 'info', 'pay'], 'export_csv' => ['Export CSV des réservations', 'info', 'pay'],
    'facture_emise' => ['Facture émise', 'ok', 'bill'], 'facture_renvoyee' => ['Facture renvoyée', 'info', 'bill'], 'avoir_emis' => ['Avoir émis', 'warn', 'bill'], 'facture_erreur' => ['Erreur de facturation', 'bad', 'bill'],
    'email_erreur' => ['E-mail non envoyé', 'bad', 'bill'], 'email_test' => ['E-mail de test', 'info', 'bill'], 'bureau_fiscal' => ['Données fiscales modifiées', 'info', 'bill'], 'bureau_emails' => ['Modèles d\'e-mails modifiés', 'info', 'bill'],
    'bureau_equipe_emails' => ['E-mails de l\'équipe modifiés', 'info', 'bill'], 'bureau_destinataires' => ['Destinataires modifiés', 'info', 'bill'], 'bureau_codes' => ['Codes de réservation modifiés', 'info', 'bill'],
    'promo_campagne' => ['Campagne de codes promo créée', 'info', 'promo'], 'promo_campagne_etat' => ['Campagne de codes promo modifiée', 'warn', 'promo'], 'promo_liste' => ['Liste de destinataires modifiée', 'info', 'promo'],
    'promo_codes_generes' => ['Codes promo générés', 'info', 'promo'], 'promo_envoye' => ['Codes promo envoyés par e-mail', 'info', 'promo'], 'promo_code_annule' => ['Code promo annulé', 'warn', 'promo'], 'promo_code_renomme' => ['Code promo renommé', 'info', 'promo'], 'promo_export' => ['Export CSV des codes promo', 'info', 'promo'],
    'promo_utilise' => ['Code promo utilisé', 'ok', 'promo'], 'promo_anomalie' => ['Code promo déjà utilisé (paiement reçu)', 'bad', 'promo'], 'promo_erreur' => ['Erreur sur un code promo', 'bad', 'promo'], 'promo_bloque' => ['Essais de codes promo bloqués', 'bad', 'promo'],
    'login' => ['Connexion', 'info', 'sec'], 'logout' => ['Déconnexion', 'info', 'sec'], 'login_echec' => ['Connexion échouée', 'bad', 'sec'], 'login_bloque' => ['Connexion bloquée (trop d\'essais)', 'bad', 'sec'],
    '2fa_echec' => ['Code de vérification refusé', 'bad', 'sec'], '2fa_regen' => ['Codes de secours régénérés', 'warn', 'sec'], '2fa_regen_echec' => ['Régénération des codes refusée', 'bad', 'sec'],
    'mdp_change' => ['Mot de passe changé', 'warn', 'sec'], 'mdp_echec' => ['Changement de mot de passe refusé', 'bad', 'sec'], 'cal_user_mdp_demande' => ['Nouveau mot de passe demandé', 'warn', 'sec'], 'user_cree' => ['Utilisateur créé', 'warn', 'sec'], 'user_role' => ['Rôle modifié', 'warn', 'sec'],
    'user_mdp_reset' => ['Mot de passe réinitialisé', 'warn', 'sec'], 'user_2fa_reset' => ['Double authentification réinitialisée', 'warn', 'sec'], 'installation' => ['Installation de l\'administration', 'info', 'sec'],
    'modification' => ['Contenu modifié', 'info', 'content'], 'suppression' => ['Élément mis à la corbeille', 'warn', 'content'], 'suppression_definitive' => ['Suppression définitive', 'warn', 'content'],
    'restauration' => ['Élément restauré', 'info', 'content'], 'restauration_origine' => ['Version d\'origine restaurée', 'info', 'content'], 'photo_ajout' => ['Photo ajoutée', 'info', 'content'], 'photo_suppr' => ['Photo supprimée', 'info', 'content'],
    'import_avis' => ['Avis importés', 'info', 'content'], 'ical_sync' => ['Synchronisation iCal', 'info', 'content'], 'ical_import' => ['Import iCal', 'info', 'content'], 'ical_bloc' => ['Dates bloquées', 'info', 'content'], 'ical_retrait' => ['Dates libérées', 'info', 'content'],
];
const RS_CATS = ['' => 'Tout', 'alert' => 'À surveiller', 'pay' => 'Paiements', 'bill' => 'Factures et e-mails', 'promo' => 'Codes promo', 'sec' => 'Connexions', 'content' => 'Contenu du site'];
function rs_act(string $a): array { return RS_ACT[$a] ?? [$a, 'info', 'content']; }

/* ---------- Mensajes entre peticiones (evita reenviar un formulario al recargar) ---------- */
function rs_flash(?string $ok = null, ?string $err = null): void { start_session(); $_SESSION['rs_flash'] = ['ok' => $ok, 'err' => $err]; }
function rs_flash_take(): array { start_session(); $f = $_SESSION['rs_flash'] ?? ['ok' => null, 'err' => null]; unset($_SESSION['rs_flash']); return $f; }

/* ---------- Lista ---------- */
/** Chauffeur d'une ligne de la liste : bouton jaune s'il manque quelqu'un, son nom sinon. Le bouton mène au choix, dans la fiche ; sans droit d'attribuer, simple texte. */
function resa_who(array $b, array $asg, array $th, bool $can): string {
    if ($b['status'] !== 'paid' || !empty($b['done_at']) || b_test($b)) return '';
    $legs = array_values(array_filter(svc_legs($b), fn($l) => $l[2] >= today_ma())); if (!$legs) return '';
    if (array_filter($legs, fn($l) => isset($th[$l[0]]))) return $can ? '<a class="rs-who" href="/reservations/' . h($b['ref']) . '#chauffeur"><span>Géré par un tiers</span><i aria-hidden="true">···</i></a>' : '<small>Géré par un tiers</small>';
    $names = array_values(array_unique(array_filter(array_map(fn($l) => $asg[$l[0]] ?? '', $legs)))); $miss = count(array_filter($legs, fn($l) => ($asg[$l[0]] ?? '') === '')) > 0;
    $n = $names ? '<span class="notranslate">' . h(implode(', ', $names)) . '</span>' : '';
    if (!$can) return '<small>' . ($n !== '' ? '<span>Chauffeur</span> : ' . $n : 'À attribuer') . '</small>';
    return '<a class="rs-who' . ($miss ? ' need' : '') . '" href="/reservations/' . h($b['ref']) . '#chauffeur">' . ($miss ? '<span>Choisir le chauffeur</span>' : $n) . '<i aria-hidden="true">' . ($miss ? '+' : '···') . '</i></a>';
}
function resa_list(array $u): never {
    [$f, $W, $P] = resa_filters();
    [, $W0, $P0] = resa_filters(false);
    $per = 40; $pg = max(1, (int)($_GET['p'] ?? 1));
    $tot = (int)q("SELECT COUNT(*) c FROM bookings$W", $P)->fetch()['c'];
    $pg = min($pg, max(1, (int)ceil($tot / $per)));
    $rs = db()->prepare("SELECT * FROM bookings$W ORDER BY id DESC LIMIT $per OFFSET " . ($pg - 1) * $per); $rs->execute($P);
    $rows = '';
    $all = $rs->fetchAll(); $decl = booking_declared(array_column(array_filter($all, fn($b) => balance_c($b) > 0), 'ref'));
    $asg = []; $evs = []; foreach ($all as $b0) if ($b0['status'] === 'paid' && in_array($b0['kind'], ['transfer', 'chauf', 'exc'], true)) { array_push($evs, $b0['ref'], ...array_column(svc_legs($b0), 0)); }
    if ($evs) foreach (q('SELECT ev,who FROM cal_assign WHERE ev IN (' . implode(',', array_fill(0, count($evs), '?')) . ')', $evs)->fetchAll() as $r0) if ($r0['who'] !== '') $asg[$r0['ev']] = $r0['who'];
    $can = admcal_can_assign($u); $th = $evs ? third_map($evs) : []; $evs = null;
    $ptn = function_exists('ptn_marks') && ptn_role($u) ? ptn_marks(array_column(array_filter($all, fn($b0) => $b0['status'] === 'paid'), 'ref')) : [];   // sous-traitance : nom du partenaire, direction uniquement
    foreach ($all as $b) {
        $b['d'] = json_decode((string)$b['details'], true) ?: [];
        [$sk, , $sn] = rs_state($b);
        if ($sk === 'due' && ($dx = $decl[$b['ref']] ?? [])) { $lx = end($dx); $sn = $lx['cat'] === 'unpaid' ? 'le chauffeur signale : non payé' : ($lx['status'] === 'ok' ? 'encaissé en partie par le chauffeur' : 'encaissé par le chauffeur, à valider'); }
        $bal = balance_c($b);
        $pct = (int)$b['total_c'] > 0 ? (int)min(100, round(100 * ((int)$b['paid_c'] - (int)$b['refunded_c']) / (int)$b['total_c'])) : 0;
        $when = rs_d($b['starts_on']) . ($b['ends_on'] !== $b['starts_on'] ? ' → ' . rs_d($b['ends_on']) : '');
        $pm = $ptn[$b['ref']] ?? null; if ($pm && $pm['st'] === 'no' && ($b['starts_on'] < today_ma() || !empty($b['done_at']))) $pm = null;
        [$pst, $ptx] = $pm ? ptn_label($pm) : ['', '']; $pchip = $pm ? '<span class="ptn-chip ' . $pst . '">' . $ptx . '</span>' : '';
        $rows .= '<div class="rs-row wph k-' . h($b['kind']) . ' s-' . h($sk) . ($pm ? ' ptn-' . $pst : '') . '"><a class="rs-lk" href="/reservations/' . h($b['ref']) . '" aria-label="' . h($b['ref'] . ' · ' . $b['customer_name']) . '"></a>'
          . '' . ph_i(bk_photo($b)) . '<div class="c-ref"><b>' . h($b['ref']) . '</b><small>' . h(rs_dt($b['created_at'])) . (!empty($b['code']) ? ' · ' . h($b['code']) : '') . '</small></div>'
          . '<div class="c-cli"><b>' . h($b['customer_name']) . '</b><small>' . h($b['phone']) . '</small></div>'
          . '<div class="c-svc"><span class="k">' . h(B_KIND[$b['kind']] ?? $b['kind']) . '</span><b>' . h($b['item_label']) . '</b>' . $pchip . ($pm && $pm['st'] === 'ok' ? '' : resa_who($b, $asg, $th, $can)) . '</div>'
          . '<div class="c-dat"><b>' . h(fr_day($b['starts_on'], $b['ends_on'] === $b['starts_on'])) . '</b>' . ($b['ends_on'] !== $b['starts_on'] ? '<small>→ ' . h(fr_day($b['ends_on'])) . '</small>' : '') . '</div>'
          . '<div class="c-amt"><b>' . h(rs_mad((int)$b['total_c'])) . '</b><i class="rs-bar"><u style="width:' . $pct . '%"></u></i><small>' . ((int)$b['refunded_c'] > 0 ? 'remboursé ' . h(rs_mad((int)$b['refunded_c'])) : ((int)$b['paid_c'] > 0 ? 'payé ' . h(rs_mad((int)$b['paid_c'])) : 'rien payé')) . ($bal ? ' · <em>reste ' . h(rs_mad($bal)) . '</em>' : '') . '</small></div>'
          . '<div class="c-st">' . badge($b) . ($sn ? '<small>' . h($sn) . '</small>' : '') . '</div></div>';
    }
    $T = q("SELECT COALESCE(SUM(paid_c-refunded_c),0) paid, COALESCE(SUM(refunded_c),0) refd, COALESCE(SUM(CASE WHEN " . RS_BAL_SQL . " THEN total_c-paid_c ELSE 0 END),0) bal, COALESCE(SUM(CASE WHEN status='paid' THEN 1 ELSE 0 END),0) np FROM bookings$W", $P)->fetch();
    // compteurs des onglets : memes filtres (recherche, type, dates), sans l'etat
    $sel = []; foreach (array_keys(RS_TABS) as $t) $sel[] = $t === '' ? 'COUNT(*) n_all' : 'COALESCE(SUM(CASE WHEN ' . rs_state_sql($t) . ' THEN 1 ELSE 0 END),0) n_' . $t;
    $N = q('SELECT ' . implode(',', $sel) . " FROM bookings$W0", $P0)->fetch();
    $keep = array_filter(['q' => $f['q'], 'k' => $f['k'], 'from' => $f['from'], 'to' => $f['to'], 'test' => $f['test'] ? 1 : '']);
    $tabs = '';
    foreach (RS_TABS as $t => $lbl) {
        $n = (int)$N['n_' . ($t === '' ? 'all' : $t)];
        $q2 = http_build_query($keep + ($t !== '' ? ['s' => $t] : []));
        $hot = in_array($t, ['balance', 'check'], true) && $n > 0;
        $tabs .= '<a class="rs-tab' . ($f['s'] === $t ? ' on' : '') . ($hot ? ' hot' : '') . '" href="/reservations' . ($q2 ? '?' . h($q2) : '') . '">' . h($lbl) . ' <span>' . $n . '</span></a>';
    }
    $qs = http_build_query($keep + ($f['s'] !== '' ? ['s' => $f['s']] : []));
    $opt = fn(array $o, string $cur, string $all) => '<option value="">' . $all . '</option>' . implode('', array_map(fn($k, $v) => '<option value="' . h((string)$k) . '"' . ($cur === (string)$k ? ' selected' : '') . '>' . h($v) . '</option>', array_keys($o), $o));
    $gw = pay_cfg()['gateway'];
    $banner = $gw === 'none' ? '<p class="rs-note bad"><b>Paiement en ligne fermé.</b> Le site n\'accepte aucune réservation payante pour le moment. Voir LISEZMOI.md pour l\'ouvrir.</p>'
      : ($gw === 'sandbox' ? '<p class="rs-note warn"><b>Mode TEST.</b> La passerelle est simulée : aucun argent réel n\'est débité. Les réservations de test sont masquées sauf si vous cochez « Afficher les tests ».</p>' : '');
    $filtered = $f['q'] !== '' || $f['k'] !== '' || $f['from'] !== '' || $f['to'] !== '' || $f['s'] !== '';
    $empty = '<div class="rs-empty"><b>' . ($filtered ? 'Aucune réservation pour ce filtre' : 'Aucune réservation pour l\'instant') . '</b><span>'
      . ($filtered ? '<a href="/reservations">Effacer les filtres</a>' : 'Dès qu\'un client réserve sur le site, sa réservation apparaît ici, avec son état de paiement.') . '</span></div>';
    $pager = '';
    if ($tot > $per) {
        $pager = '<nav class="rs-pg">' . ($pg > 1 ? '<a href="?' . h($qs . '&p=' . ($pg - 1)) . '">← Plus récentes</a>' : '<span></span>') . '<small>Page ' . $pg . ' sur ' . (int)ceil($tot / $per) . '</small>' . ($pg * $per < $tot ? '<a href="?' . h($qs . '&p=' . ($pg + 1)) . '">Plus anciennes →</a>' : '<span></span>') . '</nav>';
    }
    shell($u, 'resa', 'Réservations', '<div class="rs"><header class="rs-h"><h1>Réservations et paiements</h1><p>Tout ce que vos clients ont réservé et payé sur le site, en dirhams (MAD). Cliquez sur une ligne pour voir le détail.</p></header>' . $banner
      . '<div class="rs-kp"><div><small>Encaissé en ligne (net)</small><b>' . h(rs_mad((int)$T['paid'])) . '</b></div><div class="' . ((int)$T['bal'] > 0 ? 'hot' : '') . '"><small>Soldes à encaisser sur place</small><b>' . h(rs_mad((int)$T['bal'])) . '</b></div><div><small>Remboursé</small><b>' . h(rs_mad((int)$T['refd'])) . '</b></div><div><small>Réservations payées</small><b>' . (int)$T['np'] . '</b></div></div>'
      . '<p class="rs-sub">Ces chiffres suivent les filtres choisis ci-dessous.</p>'
      . '<nav class="rs-tabs" aria-label="État">' . $tabs . '</nav>'
      . '<form class="rs-flt" method="get">' . ($f['s'] !== '' ? '<input type="hidden" name="s" value="' . h($f['s']) . '">' : '')
      . '<input class="q" type="search" name="q" placeholder="Rechercher : nom, référence, téléphone, e-mail…" value="' . h($f['q']) . '"><select name="k" aria-label="Type">' . $opt(B_KIND, $f['k'], 'Tous les services') . '</select>'
      . '<button class="sv-btn">Filtrer</button>'
      . (can_edit($u) && ($u['role'] ?? '') !== 'gestion' ? '<a class="sv-btn ghost" href="/reservations.csv' . ($qs ? '?' . h($qs) : '') . '">Exporter (CSV)</a>' : '')
      . '<details class="rs-more"' . ($f['from'] !== '' || $f['to'] !== '' || $f['test'] ? ' open' : '') . '><summary>Plus de filtres</summary><div class="rs-dates"><label>Créée du <input type="date" name="from" value="' . h($f['from']) . '"></label><label>au <input type="date" name="to" value="' . h($f['to']) . '"></label><label class="chk"><input type="checkbox" name="test" value="1"' . ($f['test'] ? ' checked' : '') . '> Afficher les tests</label></div></details></form>'
      . '<p class="rs-count">' . $tot . ' réservation' . ($tot > 1 ? 's' : '') . '</p>'
      . ($tot ? '<div class="rs-list"><div class="rs-hd"><span>Réservation</span><span>Client</span><span>Service</span><span>Date</span><span>Montant</span><span>État</span></div>' . $rows . '</div>' : $empty) . $pager . '</div>' . rs_js());
}
function rs_ic(string $k): string {
    $p = ['send' => '<path d="M22 2 11 13M22 2l-7 20-4-9-9-4z"/>', 'pay' => '<rect x="3" y="6" width="18" height="14" rx="2.5"/><path d="M3 10h18M16 15h2"/>', 'msg' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L3 21l1.9-5.4A8 8 0 1 1 21 12z"/>', 'more' => '<path d="M5 12h.01M12 12h.01M19 12h.01" stroke-width="3"/>'][$k] ?? '';
    return '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}
function rs_js(): string {
    return '<script>document.addEventListener("submit",function(e){var f=e.target,c=f.getAttribute("data-c");if(c&&!confirm(c)){e.preventDefault();return}var b=f.querySelector("button");if(b&&!e.defaultPrevented)setTimeout(function(){b.disabled=true},0)});</script>';
}

function resa_csv(array $u): never {
    if (!can_edit($u)) { http_response_code(403); shell($u, 'resa', 'Accès refusé', '<h1>Accès refusé</h1><p>L\'export contient les coordonnées de tous les clients : réservé au propriétaire et aux gestionnaires.</p>'); }
    [$f, $W, $P] = resa_filters();
    audit('export_csv', $u, 'booking', '', 'Export des réservations');
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="reservations-' . gmdate('Ymd') . '.csv"'); header('Cache-Control: no-store');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    $safe = fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") ? "'" . $v : $v;
    $put = fn(array $r) => fputcsv($o, array_map($safe, $r), ';');
    $put(['Référence', 'Créée (UTC)', 'Type', 'Service', 'Début', 'Fin', 'Client', 'E-mail', 'Téléphone', 'État', 'Mode', 'Total', 'Payé', 'Solde', 'Remboursé', 'Montant débité', 'Devise débitée', 'Origine', 'Passerelle', 'Transaction', 'Payée le (UTC)', 'Solde encaissé le', 'Test', 'Note']);
    $rs = db()->prepare("SELECT * FROM bookings$W ORDER BY id DESC"); $rs->execute($P);
    $n = fn(int $c) => number_format($c / 100, 2, ',', '');
    foreach ($rs as $b) $put([$b['ref'], $b['created_at'], B_KIND[$b['kind']] ?? $b['kind'], $b['item_label'], $b['starts_on'], $b['ends_on'], $b['customer_name'], $b['email'], $b['phone'], B_STATUS[booking_view_status($b)] ?? $b['status'], $b['pay_mode'] === 'dep' ? 'Acompte' : 'Total',
        $n((int)$b['total_c']), $n((int)$b['paid_c']), $n(balance_c($b)), $n((int)$b['refunded_c']), $n((int)$b['charge_c']), $b['charge_currency'], $b['gateway'] === 'manual' ? 'Externe (hors Payzone)' : ($b['gateway'] === 'payzone' ? 'Payzone' : 'Site'), $b['gateway'], $b['gw_tx'], (string)$b['paid_at'], (string)$b['balance_paid_at'], b_test($b) ? 'TEST' : '', (string)$b['note']]);
    exit;
}


/* ---------- Detalle ---------- */
function resa_detail(array $u, string $ref): never {
    $b = booking_get($ref);
    if (!$b) { http_response_code(404); shell($u, 'resa', 'Introuvable', '<div class="rs"><h1>Réservation introuvable</h1><p><a href="/reservations">← Retour aux réservations</a></p></div>'); }
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $a = (string)($_POST['do'] ?? ''); $ok = null; $now = now_utc();
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée : rechargez la page et recommencez.';
        elseif (!can_edit($u)) $err = 'Votre rôle est en lecture seule.';
        elseif ($a === 'balance') {   // même porte que l'application : booking_collect()
            $res = booking_collect($b, (string)($_POST['how'] ?? ''), ['id' => $u['id'] ?? null, 'username' => (string)$u['username'], 'name' => (string)($u['name'] ?? $u['username'])]);
            $ok = $res['ok'] ?? null; $err = $res['err'] ?? '';
        } elseif ($a === 'cancel' && $b['status'] === 'paid') {   // payée : l'annulation passe par Modifications (item, e-mail, remboursement ou montant conservé)
            $err = 'Une réservation payée s\'annule dans « Modifications ».' . (dgm_role_manual($u) ? '' : ' Seul le propriétaire peut le faire.');
        } elseif ($a === 'cancel') {
            $n = q("UPDATE bookings SET status='cancelled', updated_at=? WHERE id=? AND status IN ('pending','failed')", [$now, $b['id']])->rowCount();
            if ($n) { unblock_calendar($b); if ($b['status'] === 'paid') app_booking_closed($b); if ($b['status'] !== 'paid') promo_release($ref); audit('reservation_annulee', $u, 'booking', $ref, $b['status'] === 'paid' ? 'Annulée après paiement : penser au remboursement' : 'Annulée'); $ok = 'Réservation annulée, les dates sont libérées.' . ($b['status'] === 'paid' ? ' Pensez à rembourser le client dans l\'espace Payzone, puis à le noter ici.' : ''); }
            else $err = 'Cette réservation ne peut plus être annulée.';
        } elseif ($a === 'refund') {
            $n = q("UPDATE bookings SET status='refunded', refunded_c=paid_c, updated_at=? WHERE id=? AND status IN ('paid','cancelled') AND paid_c>0", [$now, $b['id']])->rowCount();
            if ($n) {
                unblock_calendar($b); app_booking_closed($b);
                audit('remboursement_note', $u, 'booking', $ref, rs_mad((int)$b['paid_c']) . ' remboursés (virement fait dans l\'espace Payzone)'); $ok = 'Remboursement enregistré. Le virement lui-même se fait dans l\'espace Payzone.';
                try { ensure_bureau_schema(); invoice_after_refund(booking_get($ref), $u); $ok .= ' L\'avoir correspondant est émis.'; } catch (Throwable $e) {}
                tg_notify_booking('refund', booking_get($ref));
                try { amb_notify(booking_get($ref), 'cancel'); } catch (Throwable $e) {}   // sans effet si l'annulation a déjà été annoncée
            } else $err = 'Aucun remboursement à enregistrer pour cette réservation.';
        } elseif ($a === 'done' || $a === 'undone') {
            ensure_done_column();
            $n = $a === 'done' ? q("UPDATE bookings SET done_at=?, updated_at=? WHERE id=? AND status='paid' AND done_at IS NULL", [$now, $now, $b['id']])->rowCount() : q("UPDATE bookings SET done_at=NULL, updated_at=? WHERE id=? AND done_at IS NOT NULL", [$now, $b['id']])->rowCount();
            if ($n) { audit($a === 'done' ? 'service_realise' : 'service_realise_annule', $u, 'booking', $ref, $a === 'done' ? 'Service marqué comme réalisé' : 'Service remis « à réaliser »'); $ok = $a === 'done' ? 'Service marqué comme réalisé : il compte dans les statistiques « réel ».' : 'Le service est de nouveau « à réaliser ».'; }
            else $err = 'Action impossible dans l\'état actuel.';
        } elseif ($a === 'mark_test' || $a === 'unmark_test' || $a === 'test_credit') {
            $res = $a === 'test_credit' ? booking_test_credit($b, $u) : booking_set_test($b, $u, $a === 'mark_test');
            $ok = $res['ok'] ?? null; $err = $res['err'] ?? '';
        } elseif ($a === 'remind' || $a === 'remind_test') {
            $legs = rem_legs($b); $leg = reset($legs) ?: 'o'; $tm = $a === 'remind_test' ? company_mail() : null;
            if ($b['status'] !== 'paid') $err = 'Seules les réservations payées reçoivent un rappel.';
            elseif (!$tm && !filter_var($b['email'], FILTER_VALIDATE_EMAIL)) $err = 'Adresse e-mail du client invalide.';
            elseif (rem_send($b, $leg, $tm)) { $ok = $tm ? 'Rappel de test envoyé à ' . $tm . '.' : 'Rappel envoyé à ' . $b['email'] . '.'; audit('rappel_envoye', $u, 'booking', $ref, $tm ? 'Test envoyé à ' . $tm : 'Rappel envoyé à ' . $b['email'] . ' depuis l\'administration'); }
            else $err = 'Envoi impossible : ' . mail_error();
        } elseif ($a === 'invoice') {
            $res = invoice_regenerate($b, $u); $ok = $res['ok'] ?? null; $err = $res['err'] ?? '';
        } elseif ($a === 'note') {
            q('UPDATE bookings SET note=?, updated_at=? WHERE id=?', [s_clean($_POST['note'] ?? '', 1000), $now, $b['id']]); audit('note', $u, 'booking', $ref, 'Note modifiée'); $ok = 'Note enregistrée.';
        } elseif ($a === 'check' && in_array($b['status'], ['pending', 'failed'], true)) {
            $s0 = $b['status']; try { $s1 = booking_reconcile($b); } catch (Throwable $e) { $s1 = $s0; }
            $ok = $s1 === 'paid' ? 'Payzone confirme le paiement : la réservation est maintenant payée.' : 'Payzone ne confirme aucun paiement pour l\'instant.';
        } else $err = 'Action impossible dans l\'état actuel.';
        rs_flash($err ? null : $ok, $err ?: null);
        header('Location: /reservations/' . $ref, true, 303); exit;
    }
    $fl = rs_flash_take();
    $gst = ($u['role'] ?? '') === 'gestion'; $ed = can_edit($u) && !$gst; $d = $b['d'];   // Gestion : lit, laisse une note, attribue ; ni encaissement ni annulation ni remboursement
    [$sk, $slbl, $snote] = rs_state($b);
    $bal = balance_c($b);
    $btn = fn(string $do, string $label, string $cls = 'sv-btn ghost', string $conf = '') => '<form method="post"' . ($conf ? ' data-c="' . h($conf) . '"' : '') . '><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="' . $do . '"><button class="' . $cls . '">' . $label . '</button></form>';
    $acts = $ctc = '';
    [$ptnBlk, $ptnBtn] = function_exists('ptn_resa_block') ? ptn_resa_block($u, $b) : ['', ''];   // sous-traitance : direction uniquement (bloc d'état + bouton)
    if ($ed) {
        if ($b['status'] === 'paid') { ensure_done_column(); $dn = q('SELECT done_at FROM bookings WHERE id=?', [$b['id']])->fetch()['done_at'] ?? null; $acts .= $dn === null ? $btn('done', 'Marquer le service comme réalisé', 'sv-btn', 'Confirmer que le service (séjour, excursion ou transfert) a bien été effectué ?') : $btn('undone', 'Service réalisé le ' . h(substr((string)$dn, 0, 10)) . ' · annuler', 'sv-btn ghost', 'Remettre ce service « à réaliser » ?'); }
        if (in_array($b['status'], ['pending', 'failed'], true)) $acts .= $btn('check', 'Vérifier auprès de Payzone');
        if (dgm_role_view($u)) $acts .= '<a class="sv-btn ghost" href="/modifications/' . h($ref) . '">' . (dgm_role_manual($u) && $b['status'] === 'paid' ? 'Modifier ou annuler' : 'Modifications') . (($nm = count(dgm_list($ref))) ? ' (' . $nm . ')' : '') . '</a>';
        if (in_array($b['status'], ['paid', 'cancelled'], true) && (int)$b['paid_c'] > 0 && !dgm_kept($b)) $acts .= $btn('refund', 'J\'ai remboursé le client', 'sv-btn ghost', 'Confirmer que le remboursement a bien été fait dans l\'espace Payzone ? Un avoir sera émis.');
        if (!b_test($b)) $acts .= $btn('mark_test', 'Marquer comme TEST', 'sv-btn ghost', 'Marquer cette réservation comme TEST (paiement fait avec les identifiants de test) ? Elle sortira de la comptabilité, des statistiques réelles et des exports.');
        elseif ($b['gateway'] !== 'sandbox') $acts .= $btn('unmark_test', 'Retirer la marque TEST', 'sv-btn ghost', 'Cette réservation redeviendra réelle et comptera dans la comptabilité. Confirmer ?');
        if (b_test($b)) { try { ensure_bureau_schema(); foreach (invoices_of($b) as $i0) if ($i0['type'] === 'FA' && !$i0['test'] && (int)$i0['ttc_c'] - invoice_credited($i0['number']) > 0) { $acts .= $btn('test_credit', 'Annuler les factures par avoir', 'sv-btn', 'Émettre un avoir pour la facture de la série réelle de cette réservation de test ? La facture et l\'avoir resteront dans la numérotation, sans trou. Action définitive.'); break; } } catch (Throwable $e) {} }
        if ($b['status'] === 'paid') { $nInv = 0; try { ensure_bureau_schema(); $nInv = count(invoices_of($b)); } catch (Throwable $e) {} $acts .= $btn('invoice', $nInv ? 'Renvoyer / vérifier la facture' : 'Émettre la facture', $nInv ? 'sv-btn ghost' : 'sv-btn', $nInv ? '' : 'Émettre maintenant la facture de cette réservation payée et l\'envoyer au client ?'); }
        if ($b['status'] === 'paid') $ctc .= $btn('remind_test', 'Rappel de la veille : m\'envoyer un test', 'sv-btn ghost') . $btn('remind', 'Envoyer le rappel au client maintenant', 'sv-btn ghost', 'Envoyer maintenant le rappel de la veille à ' . $b['email'] . ' ?');
        if (in_array($b['status'], ['pending', 'failed'], true)) $acts .= $btn('cancel', 'Annuler la réservation', 'sv-btn danger-o', 'Annuler cette réservation et libérer les dates ?');
    }
    if ($b['status'] === 'paid') { $wc = wa_link($b, wa_confirm_text($b)); $lg = rem_legs($b); $wr = $lg ? wa_link($b, rem_text_plain(rem_content($b, (string)reset($lg)), $b, true)) : null;
        if ($wc) $ctc .= '<a class="sv-btn ghost" href="' . h($wc) . '" target="_blank" rel="noopener">Confirmation par WhatsApp</a>';
        if ($wr) $ctc .= '<a class="sv-btn ghost" href="' . h($wr) . '" target="_blank" rel="noopener">Rappel par WhatsApp</a>'; }
    // cobro en mano: importe a la vista y un botón por forma de cobro (un solo gesto, con confirmación)
    $collect = '';
    if ($ed && $bal > 0) {
        $collect = '<form method="post" class="rs-col" data-c="' . h('Le client a payé le solde sur place ? Une facture lui sera envoyée.') . '"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="balance">'
          . '<div><small>Reste à encaisser sur place</small><b>' . h(rs_mad($bal)) . '</b></div><p>Le client a payé ? Marquez-le ici.</p><span>';
        foreach (B_COLLECT as $ck => $cl) $collect .= '<button class="sv-btn' . ($ck === 'cash' ? '' : ' ghost') . '" name="how" value="' . $ck . '">Encaissé · ' . h($cl) . '</button>';
        $collect .= '</span></form>';
    }
    // lo que el chófer declaró al cerrar su tarea: se ve aquí en cuanto lo envía, antes incluso de que dirección valide
    $declH = '';
    foreach (booking_declared([$ref])[$ref] ?? [] as $x) {
        $stt = ['ok' => ['validé', 'ok'], 'sent' => ['à valider', 'warn'], 'back' => ['renvoyé au chauffeur', 'warn'], 'run' => ['en cours', 'mute']][$x['status']] ?? [$x['status'], 'mute'];
        $declH .= '<li><b>' . h($x['who']) . '</b><span>' . ($x['cat'] === 'unpaid' ? 'Le client n\'a pas payé' . ($x['body'] !== '' ? ' : ' . h($x['body']) : '') : h(rs_mad((int)$x['amount'], $x['cur'])) . ' · ' . h(B_COLLECT[$x['cat']] ?? $x['cat'])) . '</span><time>' . h(rs_dt($x['at'])) . '</time>'
          . ($x['status'] === 'sent' && function_exists('suivi_ok') && suivi_ok($u) ? '<a class="tg warn" href="/suivi?s=sent">à valider</a>' : '<i class="tg ' . $stt[1] . '">' . h($stt[0]) . '</i>') . '</li>';
    }
    if ($declH !== '') $declH = '<section class="rs-decl"><h2>Déclaré par le chauffeur</h2><ul>' . $declH . '</ul>' . ($bal > 0 ? '<p>La réservation passe « encaissée » toute seule quand le service est validé et que tout le reste a été encaissé.</p>' : '') . '</section>';
    /* Gestes : quatre au plus, le reste rangé dans « Plus ». Chaque panneau n'existe que si la personne y a droit ; le serveur revérifie à l'envoi. */
    $tl = preg_replace('/[^+\d]/', '', (string)$b['phone']);
    $ctc = (strlen((string)$tl) > 6 ? '<a class="sv-btn ghost" href="tel:' . h($tl) . '">Appeler</a><a class="sv-btn ghost" href="' . h((string)strtok((string)wa_link($b, ''), '?')) . '" target="_blank" rel="noopener">WhatsApp</a>' : '') . (filter_var($b['email'], FILTER_VALIDATE_EMAIL) ? '<a class="sv-btn ghost" href="mailto:' . h($b['email']) . '">E-mail</a>' : '') . $ctc;
    $t3 = '';
    if (third_role($u) && $b['status'] === 'paid' && !third_of($ref) && third_legs($b) && !b_test($b) && !third_started($b)) {
        $t3 = '<form method="post" action="/reservations/' . h($ref) . '/tiers" class="rs-t3"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="set">' . ($bal > 0 ? '<p>Déjà gérée par un tiers : comment a-t-elle été encaissée ?</p><span>' : '');
        if ($bal > 0) { foreach (THIRD_HOW as $k3 => $l3) $t3 .= '<button class="sv-btn ghost" name="how" value="' . h($k3) . '">' . h($l3) . '</button>'; $t3 .= '</span></form>'; } else $t3 .= '<button class="sv-btn ghost">Déjà gérée par un tiers</button></form>';
    }
    $tiles = $pans = ''; $tile = function (string $k, string $ic, string $l, string $body) use (&$tiles, &$pans): void { if ($body === '') return; $tiles .= '<button type="button" class="rs-q" data-p="' . $k . '" aria-expanded="false" aria-controls="rs-p-' . $k . '">' . rs_ic($ic) . '<span>' . $l . '</span></button>'; $pans .= '<div class="rs-p" id="rs-p-' . $k . '" hidden>' . $body . '</div>'; };
    if ($ptnBtn !== '') $tiles .= '<a class="rs-q" href="/reservations/' . h($ref) . '/sous-traiter" aria-label="Sous-traiter à un partenaire">' . rs_ic('send') . '<span>Déléguer</span></a>';
    $tile('col', 'pay', 'Encaisser', $collect); $tile('ct', 'msg', 'Contacter', $ctc !== '' ? '<div class="rs-acts">' . $ctc . '</div>' : ''); $tile('more', 'more', 'Plus', $acts . $t3 !== '' ? '<div class="rs-acts">' . $acts . $t3 . '</div>' : '');
    // lo que hay que hacer, dicho en una frase
    $todo = '';
    if ($sk === 'due') $todo = $ed ? '' : ((int)$b['paid_c'] > 0 ? 'Le client a payé l\'acompte en ligne. ' : '') . 'Il reste <b>' . h(rs_mad($bal)) . '</b> à encaisser sur place.';   // avec le droit de modifier, le bloc d'encaissement le dit déjà
    elseif ($sk === 'pending') $todo = 'Le client n\'a pas encore payé. Si le paiement a été fait, utilisez « Vérifier auprès de Payzone ».';
    elseif ($sk === 'expired') $todo = 'Le client n\'a pas payé dans le délai : les dates ne sont plus retenues.';
    elseif ($sk === 'failed') $todo = 'La banque a refusé le paiement. Le client peut réessayer depuis le site.';
    elseif ($b['status'] === 'cancelled' && (int)$b['paid_c'] > 0 && dgm_kept($b)) $todo = 'Annulée hors délai (conditions) : <b>' . h(rs_mad((int)$b['paid_c'])) . '</b> conservés par l\'agence, rien à rembourser.';
    elseif ($b['status'] === 'cancelled' && (int)$b['paid_c'] > 0) $todo = 'Réservation annulée après paiement : <b>' . h(rs_mad((int)$b['paid_c'])) . '</b> à rembourser au client dans l\'espace Payzone.';
    if (b_test($b)) $todo = '<b>RÉSERVATION DE TEST.</b> Payée avec des identifiants de test : aucun argent réel, hors comptabilité et statistiques réelles.' . ($todo !== '' ? '<br>' . $todo : '');
    $alerts = ''; foreach ($d['alerts'] ?? [] as $al) $alerts .= '<li>' . h((string)$al) . '</li>';
    $dl = function(array $L): string { $o = ''; foreach ($L as $l) $o .= '<dt>' . h($l[0]) . '</dt><dd>' . $l[1] . '</dd>'; return '<dl class="rs-dl">' . $o . '</dl>'; };
    $svc = [];
    foreach (voucher_lines($b) as $l) { if (in_array($l[0], ['Référence', 'Service', 'Total', 'Payé en ligne', 'Reste à régler sur place'], true)) continue; $svc[] = [$l[0], isset($l[2]) ? '<a href="' . h($l[2]) . '" target="_blank" rel="noopener">' . h($l[1]) . '</a>' : h($l[1])]; }
    if ($b['kind'] === 'transfer' && !empty($d['from'])) {
        $svc[] = ['Trajet retenu', (int)($d['km'] ?? 0) . ' km · ' . (($d['tkind'] ?? '') === 'city' ? 'tarif ville' : 'tarif aéroport') . (!empty($d['map']) && str_starts_with((string)$d['map'], 'http') ? ' · <a href="' . h($d['map']) . '" target="_blank" rel="noopener">voir la carte</a>' : '')
          . '<small>Départ : ' . h(($d['from']['name'] ?? '') . ' (' . ($d['from']['city'] ?? '') . ', ' . ($d['from']['src'] ?? '') . ')') . '<br>Arrivée : ' . h(($d['to']['name'] ?? '') . ' (' . ($d['to']['city'] ?? '') . ', ' . ($d['to']['src'] ?? '') . ')') . '</small>'];
        if (!empty($d['lux_c'])) $svc[] = ['Supplément hôtel de luxe', h((string)($d['lux_n'] ?? '')) . ' · + ' . (int)round($d['lux_c'] / 100) . ' MAD par trajet (compris dans le total)'];
    }
    if ($b['kind'] === 'acc' && !empty($d['surge'])) { $sg = ''; foreach ($d['surge'] as $w) $sg .= '<small>+' . (int)$w['pct'] . ' % · ' . h((string)$w['n']) . ' · ' . (int)$w['nights'] . ' nuit' . ((int)$w['nights'] > 1 ? 's' : '') . '</small>'; $svc[] = ['Prix majoré', 'Hausse automatique sur une partie du séjour' . $sg]; }   // motif de la hausse : admin seulement, jamais au client
    foreach ($d['notes'] ?? [] as $nt) $svc[] = ['Remarque', h((string)$nt)];
    $cli = [['Nom', h($b['customer_name'])], ['E-mail', '<a href="mailto:' . h($b['email']) . '">' . h($b['email']) . '</a>'], ['Téléphone', '<a href="tel:' . h(preg_replace('/[^+\d]/', '', $b['phone'])) . '">' . h($b['phone']) . '</a>'], ['Langue', h(strtoupper((string)$b['lang']))]];
    $pct = (int)$b['total_c'] > 0 ? (int)max(0, min(100, round(100 * ((int)$b['paid_c'] - (int)$b['refunded_c']) / (int)$b['total_c']))) : 0;
    $pay = [['Formule choisie', $b['pay_mode'] === 'dep' ? 'Acompte en ligne, solde sur place' : 'Totalité en ligne'], ['Demandé en ligne', h(rs_mad((int)$b['due_c']))]];
    if ($b['charge_currency'] !== $b['currency']) $pay[] = ['Débité', h(rs_mad((int)$b['charge_c'], $b['charge_currency']))];
    $pay[] = ['Passerelle', h($b['gateway'] === 'sandbox' ? 'Simulation (TEST)' : ucfirst($b['gateway']) . (b_test($b) ? ' · compte de TEST' : '')) . ($b['gw_tx'] ? '<small>Transaction ' . h($b['gw_tx']) . '</small>' : '')];
    if ($b['paid_at']) $pay[] = ['Payée le', h(rs_dt($b['paid_at']))];
    if ($b['balance_paid_at']) $pay[] = [($b['balance_how'] ?? '') === 'third' ? 'Encaissé par un tiers le' : 'Solde encaissé le', h(rs_dt($b['balance_paid_at'])) . (!empty($b['balance_how']) || !empty($b['balance_by']) ? '<small>' . h(implode(' · ', array_filter([B_COLLECT[$b['balance_how'] ?? ''] ?? '', !empty($b['balance_by']) ? 'par ' . $b['balance_by'] : '']))) . '</small>' : '')];
    $iv = '';
    try { ensure_bureau_schema(); foreach (invoices_of($b) as $i0) $iv .= '<a href="/bureaucratie/facture/' . h($i0['number']) . '">' . h($i0['number']) . '</a> <small>' . h(fmoney((int)$i0['ttc_c'], $i0['currency'])) . '</small><br>'; } catch (Throwable $e) {}
    $pay[] = ['Factures', $iv ?: '<span class="mute">Aucune pour l\'instant</span>'];
    if ($b['kind'] === 'rent') $pay[] = ['Contrat de location', '<a href="/reservations/' . h($b['ref']) . '/contrat.pdf" target="_blank" rel="noopener">Ouvrir le contrat</a><small>' . (!empty($d['terms_at']) ? 'Conditions acceptées le ' . h(rs_dt($d['terms_at'])) . ' · IP ' . h((string)$b['ip']) : 'Conditions à faire signer à la remise des clés') . '</small>'];
    $tx = '';
    $PS = ['success' => ['Accepté', 'ok'], 'failed' => ['Refusé', 'bad'], 'sbx' => ['Simulation', 'mute'], 'pznotif' => ['Avis de Payzone reçu', 'mute'], 'pending' => ['En cours', 'warn']];
    foreach (q('SELECT * FROM payments WHERE booking_id=? ORDER BY id', [$b['id']])->fetchAll() as $p) {
        [$pl, $pt] = $PS[$p['status']] ?? [$p['status'], 'mute'];
        $tx .= '<tr><td>' . h(rs_dt($p['created_at'])) . '</td><td><span class="tg ' . $pt . '">' . h($pl) . '</span></td><td class="num">' . ((int)$p['amount_c'] ? h(rs_mad((int)$p['amount_c'], $p['currency'] ?: 'MAD')) : '—') . '</td><td class="tx">' . h($p['tx']) . '</td></tr>';
    }
    $ev = '';
    foreach (q("SELECT * FROM audit WHERE kind='booking' AND ref=? ORDER BY id", [$ref])->fetchAll() as $e) {
        if (str_starts_with((string)$e['action'], 'soustraitance_') && !(function_exists('ptn_role') && ptn_role($u))) continue;   // partenaire et montant versé : direction uniquement
        [$al, $at] = rs_act($e['action']);
        $ev .= '<li class="t-' . $at . '"><time>' . h(rs_dt($e['ts'])) . '</time><b>' . h($al) . '</b>' . ($e['detail'] && $e['detail'] !== $al ? '<span>' . h($e['detail']) . '</span>' : '') . '<small>' . ($e['username'] ? 'par ' . h($e['username']) : 'automatique') . '</small></li>';
    }
    shell($u, 'resa', $ref, '<div class="rs"><p class="rs-back"><a href="/reservations">← Toutes les réservations</a></p>'
      . '<header class="rs-top wph k-' . h($b['kind']) . '"' . (($ph = bk_photo($b)) !== '' ? ' style="background-image:linear-gradient(#0003,#000b 55%,#000d),url(\'' . h($ph) . '\')"' : '') . '><div><small class="rs-w">' . h(fr_day($b['starts_on'], true) . (($tm0 = (string)($d['time'] ?? '')) !== '' ? ' · ' . $tm0 : '')) . '</small><h1 class="notranslate">' . h($b['customer_name']) . '</h1><p>' . h($b['item_label']) . '<br><small>' . h($ref) . '</small></p></div><div class="rs-stt">' . badge($b) . '</div></header>'
      . ($fl['err'] ? '<p class="rs-note bad">' . h($fl['err']) . '</p>' : '') . ($fl['ok'] ? '<p class="rs-note ok">' . h($fl['ok']) . '</p>' : '') . ($err ? '<p class="rs-note bad">' . h($err) . '</p>' : '')
      . ($alerts ? '<div class="rs-note bad"><b>À vérifier avant d\'accueillir le client</b><ul>' . $alerts . '</ul></div>' : '')
      . ($todo ? '<p class="rs-todo">' . $todo . '</p>' : '')
      . $ptnBlk . (function_exists('ptn_live_tag') ? ptn_live_tag($u, $ref) : '') . third_block($u, $b) . svc_block($u, $b)
      . ($tiles !== '' ? '<nav class="rs-qs" aria-label="Actions">' . $tiles . '</nav>' . $pans : '') . $declH
       . (!$ed && !$gst ? '<p class="rs-sub">Rôle lecture seule : vous pouvez consulter, pas modifier.</p>' : '')
      . '<div class="rs-fold"><details class="rs-card" open><summary>Réservation</summary>' . $dl($svc) . '</details>'
      . '<details class="rs-card"><summary>Paiement</summary>'
      . '<div class="rs-money"><div><small>Total</small><b>' . h(rs_mad((int)$b['total_c'])) . '</b></div><div><small>Payé en ligne</small><b class="g">' . h(rs_mad((int)$b['paid_c'])) . '</b></div><div><small>' . ((int)$b['refunded_c'] > 0 ? 'Remboursé' : 'Reste sur place') . '</small><b class="' . ($bal ? 'c' : '') . '">' . h(rs_mad((int)$b['refunded_c'] > 0 ? (int)$b['refunded_c'] : $bal)) . '</b></div></div>'
      . '<i class="rs-bar big"><u style="width:' . $pct . '%"></u></i>' . $dl($pay) . '</details>'
      . '<details class="rs-card"><summary>Client</summary>' . $dl($cli) . '</details>'
      . ($ed || $gst ? '<details class="rs-card"' . ($b['note'] ? ' open' : '') . '><summary>Note interne</summary><form method="post" class="rs-notef"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="note"><textarea name="note" rows="3" maxlength="1000" placeholder="Visible seulement par l\'équipe">' . h($b['note']) . '</textarea><button class="sv-btn ghost">Enregistrer la note</button></form></details>'
        : ($b['note'] ? '<section class="rs-card"><h2>Note interne</h2><p>' . nl2br(h($b['note'])) . '</p></section>' : ''))
      . '<details class="rs-card"><summary>Ce que la passerelle a renvoyé</summary><div class="tw"><table class="rs-tx"><thead><tr><th>Date</th><th>Résultat</th><th class="num">Montant</th><th>Transaction</th></tr></thead><tbody>' . ($tx ?: '<tr><td colspan="4" class="mute">Aucun retour de la passerelle pour l\'instant.</td></tr>') . '</tbody></table></div></details>'
      . '<details class="rs-card"><summary>Historique</summary><ol class="rs-tl">' . ($ev ?: '<li><span>Aucun événement.</span></li>') . '</ol><p class="rs-sub">Créée le ' . h(rs_dt($b['created_at'])) . (!empty($b['code']) ? ' · code ' . h($b['code']) : '') . '</p></details></div></div>' . rs_js()
      . '<script>document.querySelectorAll(".rs-q[data-p]").forEach(function(q){q.addEventListener("click",function(){var on=q.getAttribute("aria-expanded")!=="true";document.querySelectorAll(".rs-q[data-p]").forEach(function(o){var y=on&&o===q;o.setAttribute("aria-expanded",String(y));document.getElementById("rs-p-"+o.dataset.p).hidden=!y});if(on)document.getElementById("rs-p-"+q.dataset.p).scrollIntoView({block:"nearest"})})});</script>');
}

/** Pagina de pago simulada. Rotulada TEST de forma imposible de confundir con una real. */
function sandbox_page(array $b): never {
    $k = book_k($b['ref']);
    page('Paiement TEST', '<div class="sv-login"><form class="sv-card" method="post" action="/pay/sandbox" style="border:3px solid #d9822b">'
      . '<p style="background:#fff3cd;padding:10px;border-radius:8px;margin:0 0 12px"><b>PAGE DE PAIEMENT DE TEST</b><br>Ce n\'est pas la vraie page Payzone. Aucun argent n\'est débité.</p>'
      . '<h1>' . h(money((int)$b['charge_c'], $b['charge_currency'])) . '</h1><p>Réservation ' . h($b['ref']) . '<br>' . h($b['item_label']) . '</p>'
      . '<input type="hidden" name="ref" value="' . h($b['ref']) . '"><input type="hidden" name="k" value="' . h($k) . '"><input type="hidden" name="t" value="' . h((string)($_GET['t'] ?? '')) . '">'
      . '<button class="sv-btn" name="res" value="success">Simuler un paiement réussi</button> <button class="sv-btn ghost" name="res" value="fail">Simuler un refus de la banque</button> <button class="sv-txt" name="res" value="cancel">Annuler</button></form></div>', '', preg_replace('#^(https?://[^/]+).*#', '$1', public_base()));
}


/* ---------- Resumen del contenido modificado (solo propietario): texto plano para pegar en el chat o en un informe ---------- */
const RS_CONTENT_KINDS = ['acc', 'exc', 'fleet', 'loc', 'tarif', 'site', 'txt', 'px', 'cal', 'rev', 'sg', 'crew', 'media'];
function activity_summary(array $u): never {
    $days = min(90, max(1, (int)($_GET['days'] ?? 14)));
    $uf = trim((string)($_GET['u'] ?? ''));
    $w = ['ts>=?', "kind IN ('" . implode("','", RS_CONTENT_KINDS) . "')", "action IN ('creation','modification','suppression','restauration','restauration_origine','photo_ajout','photo_suppr')"];
    $p = [gmdate('Y-m-d H:i:s', time() - $days * 86400)];
    if ($uf !== '') { $w[] = 'username=?'; $p[] = $uf; }
    $rs = db()->prepare('SELECT ts,username,action,kind,ref,detail FROM audit WHERE ' . implode(' AND ', $w) . ' ORDER BY id DESC LIMIT 300'); $rs->execute($p);
    $out = "Modifications du contenu du site, " . $days . " derniers jours" . ($uf !== '' ? ', par ' . $uf : '') . " (heure du Maroc)\n"
         . "Photos, textes, prix et fiches. Sans adresses IP ni données de clients.\n";
    $n = 0;
    foreach ($rs->fetchAll() as $r) {
        $n++;
        $d = trim((string)$r['detail']); $d = in_array($d, ['Création', 'Suppression'], true) ? '' : mb_substr($d, 0, 600);
        $out .= "\n- " . rs_dt($r['ts']) . " · " . ($r['username'] !== '' ? $r['username'] : 'automatique') . " · " . rs_act($r['action'])[0];
        $out .= " · " . (KIND_LABEL[$r['kind']] ?? $r['kind']) . ' ' . $r['ref'];
        if ($d !== '') $out .= "\n" . preg_replace('/^/m', '    ', $d);
    }
    if ($n === 0) $out .= "\nAucune modification sur cette période.";
    else $out .= "\n\n" . $n . " modification" . ($n > 1 ? 's' : '') . ($n >= 300 ? ' (les 300 plus récentes)' : '') . ". Le détail avant → après est tronqué ; l'historique complet est dans Versions.";
    audit('export_resume', $u, 'log', '', $days . ' j' . ($uf !== '' ? ', ' . $uf : ''));
    header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
    echo $out . "\n"; exit;
}

/* ---------- Registro de actividad (solo propietario) ---------- */
function activity_page(array $u): never {
    $per = 50; $pg = max(1, (int)($_GET['p'] ?? 1));
    $uf = trim((string)($_GET['u'] ?? '')); $cat = (string)($_GET['c'] ?? ''); $qf = trim((string)($_GET['q'] ?? ''));
    if (!isset(RS_CATS[$cat])) $cat = '';
    $w = []; $p = [];
    if ($uf !== '') { $w[] = 'username=?'; $p[] = $uf; }
    if ($qf !== '') { $l = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_substr($qf, 0, 80)) . '%'; $w[] = '(ref LIKE ? OR detail LIKE ? OR action LIKE ?)'; array_push($p, $l, $l, $l); }
    $inList = fn(array $a) => "action IN ('" . implode("','", $a) . "')";
    $bad = array_keys(array_filter(RS_ACT, fn($x) => $x[1] === 'bad'));
    if ($cat === 'alert') $w[] = $inList($bad);
    elseif ($cat !== '') $w[] = $inList(array_keys(array_filter(RS_ACT, fn($x) => $x[2] === $cat)));
    $W = $w ? ' WHERE ' . implode(' AND ', $w) : '';
    $tot = (int)q("SELECT COUNT(*) c FROM audit$W", $p)->fetch()['c'];
    $pg = min($pg, max(1, (int)ceil($tot / $per)));
    $rs = db()->prepare("SELECT * FROM audit$W ORDER BY id DESC LIMIT $per OFFSET " . ($pg - 1) * $per); $rs->execute($p);
    $nb = (int)q("SELECT COUNT(*) c FROM audit WHERE " . $inList($bad) . " AND ts>=?", [gmdate('Y-m-d H:i:s', time() - 7 * 86400)])->fetch()['c'];
    $rows = '';
    foreach ($rs->fetchAll() as $r) {
        [$al, $at] = rs_act($r['action']);
        $on = '';
        if ($r['kind'] === 'booking' && preg_match('/^SV-[A-Z0-9]{7}$/', $r['ref'])) $on = '<a href="/reservations/' . h($r['ref']) . '">' . h($r['ref']) . '</a>';
        elseif ($r['ref'] !== '' || ($r['kind'] !== '' && $r['kind'] !== 'booking')) $on = h(trim($r['kind'] . ' ' . $r['ref']));
        $rows .= '<li class="ac t-' . $at . '"><time>' . h(rs_dt($r['ts'])) . '</time><div><b>' . h($al) . '</b>' . ($on ? ' <span class="on">' . $on . '</span>' : '') . ($r['detail'] && !in_array($r['detail'], [$al, 'Réservation créée', 'Note modifiée', 'Export des réservations', 'Annulée'], true) ? '<p>' . nl2br(h(mb_substr((string)$r['detail'], 0, 600))) . '</p>' : '')
          . '<small>' . ($r['username'] ? h($r['username']) : 'automatique') . ($r['ip'] ? ' · ' . h($r['ip']) : '') . '</small></div></li>';
    }
    $us = ''; foreach (q('SELECT username FROM users ORDER BY username')->fetchAll() as $r) $us .= '<option' . ($uf === $r['username'] ? ' selected' : '') . '>' . h($r['username']) . '</option>';
    $keep = array_filter(['u' => $uf, 'q' => $qf]);
    $tabs = ''; foreach (RS_CATS as $k => $lbl) $tabs .= '<a class="rs-tab' . ($cat === $k ? ' on' : '') . ($k === 'alert' && $nb ? ' hot' : '') . '" href="/log' . ($keep + ($k !== '' ? ['c' => $k] : []) ? '?' . h(http_build_query($keep + ($k !== '' ? ['c' => $k] : []))) : '') . '">' . h($lbl) . ($k === 'alert' && $nb ? ' <span>' . $nb . '</span>' : '') . '</a>';
    $qs = http_build_query($keep + ($cat !== '' ? ['c' => $cat] : []));
    shell($u, 'log', 'Activité', '<div class="rs"><header class="rs-h"><h1>Activité</h1><p>Le registre de tout ce qui se passe : paiements, factures, connexions, modifications du site. Heure du Maroc. Réservé au propriétaire.</p></header>'
      . ($nb ? '<p class="rs-note warn"><b>' . $nb . ' événement' . ($nb > 1 ? 's' : '') . ' à surveiller ces 7 derniers jours</b> (échecs de connexion, paiements incohérents, e-mails non envoyés…). Onglet « À surveiller ».</p>' : '')
      . '<nav class="rs-tabs">' . $tabs . '</nav>'
      . '<form class="rs-flt" method="get">' . ($cat !== '' ? '<input type="hidden" name="c" value="' . h($cat) . '">' : '') . '<input class="q" type="search" name="q" placeholder="Rechercher : référence, détail…" value="' . h($qf) . '"><select name="u" aria-label="Utilisateur"><option value="">Tous les utilisateurs</option>' . $us . '</select><button class="sv-btn">Filtrer</button></form>'
      . '<p class="rs-count">' . $tot . ' événement' . ($tot > 1 ? 's' : '') . ' · <a href="/log/resume' . ($uf !== '' ? '?u=' . urlencode($uf) : '') . '" target="_blank" rel="noopener">Résumé du contenu modifié (texte à copier)</a></p>'
      . ($rows ? '<ol class="rs-log">' . $rows . '</ol>' : '<div class="rs-empty"><b>Aucun événement pour ce filtre</b><span><a href="/log">Effacer les filtres</a></span></div>')
      . ($tot > $per ? '<nav class="rs-pg">' . ($pg > 1 ? '<a href="?' . h($qs . '&p=' . ($pg - 1)) . '">← Plus récents</a>' : '<span></span>') . '<small>Page ' . $pg . ' sur ' . (int)ceil($tot / $per) . '</small>' . ($pg * $per < $tot ? '<a href="?' . h($qs . '&p=' . ($pg + 1)) . '">Plus anciens →</a>' : '<span></span>') . '</nav>' : '') . '</div>');
}
