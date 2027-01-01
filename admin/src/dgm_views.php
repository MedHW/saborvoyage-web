<?php
declare(strict_types=1);
/* DGM · pages d'administration : /modifications (boîte de réception), /modifications/calendrier et /modifications/<réf> (fil de la réservation).
   Accès (vérifié ici, côté serveur) : propriétaire et gestionnaire voient et décident ; « lecture seule » (avec la section Réservations) consulte ;
   la saisie MANUELLE (modifier ou annuler à la place du client) est réservée au propriétaire. La réception et les autres rôles n'ont rien.
   Apparence : assets/dgm.css et assets/dgm.js. Le calendrier et sa carte sont ceux de l'équipe (assets/svcal.js) : un seul pour tout le monde. */

/* Coordination (« gestion », 1-janv., Mohamed) : voit les demandes des clients et les confirme ou les refuse. Modifier ou annuler à la place du client, et tout remboursement, restent au propriétaire. */
function dgm_role_view(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager', 'viewer', 'gestion'], true) && sup_allows($u, 'resa'); }
function dgm_role_decide(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager', 'gestion'], true) && dgm_role_view($u); }
function dgm_role_manual(array $u): bool { return ($u['role'] ?? '') === 'owner'; }

/** Toutes les propriétés d'une réservation (valeurs actuelles), y compris celles qui ne se modifient pas ici. */
function dgm_state(array $b): array { return dgm_values($b) + ['total' => money((int)$b['total_c']), 'status' => 'Confirmée']; }
/** Valeurs d'une réservation avant la première modification appliquée (on défait les changements appliqués, du plus récent au plus ancien). */
function dgm_original(array $b, array $mods): array {
    $v = dgm_state($b); $tot = (int)$b['total_c'];
    foreach (array_reverse($mods) as $m) if ($m['status'] === 'applied') { foreach ($m['ch'] as $c) if ($c['f'] !== 'status' && array_key_exists($c['f'], $v)) $v[$c['f']] = (string)$c['old']; $tot -= (int)$m['delta_c']; }
    $v['total'] = money($tot); $v['_total_c'] = $tot;
    return $v;
}
/** Carte : propriété en bleu, valeur d'origine en noir, valeur modifiée en rouge (l'ancienne reste lisible, barrée). */
function dgm_card_rows(array $b, array $vals, array $changed = [], array $olds = []): string {
    $d = $b['d'] ?? []; $rows = [['', 'Nom', (string)$b['customer_name']], ['', 'Service', in_array($b['kind'], ['transfer', 'chauf'], true) ? (B_KIND[$b['kind']] ?? '') : (B_KIND[$b['kind']] ?? '') . ' · ' . $b['item_label']]];
    if ($b['kind'] === 'rent' && !empty($d['days'])) $rows[] = ['', 'Durée', (int)$d['days'] . ' jour(s) · ' . ($d['pick']['name'] ?? '')];
    if ($b['kind'] === 'chauf' && !empty($d['dur'])) $rows[] = ['', 'Durée', chauf_dur_label((string)$d['dur']) . (!empty($d['km_incl']) ? ' · ' . (int)$d['km_incl'] . ' km inclus' : '')];
    foreach (dgm_fields($b, true) as $f => $t) $rows[] = [$f, dgm_label($f, 'fr'), dgm_show($f, (string)($vals[$f] ?? ''))];
    if (!empty($d['vehicle_label'])) $rows[] = ['', 'Véhicule', (string)$d['vehicle_label']];
    if (!empty($d['slot_label'])) $rows[] = ['', 'Horaire', (string)$d['slot_label']];
    $rows[] = ['total', 'Total', (string)$vals['total']]; $rows[] = ['', 'Payé en ligne', money((int)$b['paid_c'])]; $rows[] = ['status', 'État', (string)$vals['status']];
    $o = '<dl class="dg-dl">';
    foreach ($rows as [$f, $l, $v]) {
        $c = $f !== '' && isset($changed[$f]);
        $free = in_array($l, ['Nom', 'Véhicule'], true) || in_array($f, ['from', 'to', 'phone', 'email', 'flight'], true);   // valeurs saisies : jamais traduites
        $o .= '<div class="' . ($f !== '' ? 'f-' . $f : '') . ($c ? ' chg' : '') . '"><dt>' . h($l) . '</dt><dd>' . ($c && ($olds[$f] ?? '') !== '' ? '<s>' . h(in_array($f, ['total', 'status'], true) ? (string)$olds[$f] : dgm_show($f, (string)$olds[$f])) . '</s> ' : '') . '<span' . ($free ? ' translate="no"' : '') . '>' . h($v) . '</span></dd></div>';
    }
    return $o . '</dl>';
}
function dgm_assets(string $extra = ''): string { return '<link rel="stylesheet" href="/assets/dgm.css?v=' . av('dgm.css') . '">' . $extra . '<script defer src="/assets/dgm.js?v=' . av('dgm.js') . '"></script>'; }
function dgm_ico(string $k): string {
    $p = ['date' => '<rect x="4" y="5" width="16" height="15" rx="1.5"/><path d="M4 10h16M8 3v4M16 3v4"/>', 'contact' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c0-3.900 3.100-6.500 7-6.500s7 2.600 7 6.500"/>', 'cancel' => '<circle cx="12" cy="12" r="8.500"/><path d="M9 9l6 6M15 9l-6 6"/>', 'manual' => '<path d="M4 20l1-4L16 5l3 3L8 19zM14 7l3 3"/>', 'orig' => '<path d="M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6"/>'][$k] ?? '';
    return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}
function dgm_chip(array $m): string {
    if ($m['kind'] === 'cancel') return '<span class="dg-chip ' . ($m['tier'] === 'cancel_full' ? 'p' : 'n') . '">' . ($m['tier'] === 'cancel_full' ? 'Annulée · à rembourser' : 'Annulée · montant conservé') . '</span>';
    return '<span class="dg-chip ' . ['pending' => 'p', 'applied' => 'a', 'rejected' => 'r'][$m['status']] . '">' . h(DGM_STATUS[$m['status']] ?? $m['status']) . '</span>';
}
function dgm_ago(string $utc): string {
    $s = max(0, time() - (int)strtotime($utc . ' UTC'));
    return $s < 90 ? 'à l\'instant' : ($s < 5400 ? 'il y a ' . (int)round($s / 60) . ' min' : ($s < 129600 ? 'il y a ' . (int)round($s / 3600) . ' h' : 'il y a ' . (int)round($s / 86400) . ' jours'));
}
function dgm_tabs(string $on, int $todo): string {
    $t = ['todo' => ['/modifications', 'À traiter' . ($todo ? '</span> <b>' . $todo . '</b><span>' : '')], 'all' => ['/modifications?f=all', 'Historique']];
    if (dgm_cal_ready()) $t['cal'] = ['/modifications/calendrier', 'Calendrier'];
    $o = ''; foreach ($t as $k => [$href, $l]) $o .= '<a href="' . $href . '"' . ($k === $on ? ' class="on" aria-current="page"' : '') . '><span>' . $l . '</span></a>';
    return '<nav class="dg-tabs" aria-label="Modifications">' . $o . '</nav>';
}
function dgm_deny(array $u, string $msg): never { http_response_code(403); shell($u, 'dgm', 'Accès refusé', '<h1>Accès refusé</h1><p>' . h($msg) . '</p>'); }

function dgm_page(array $u, string $path = '/modifications', string $method = 'GET'): never {
    if (!dgm_role_view($u)) { if ($path === '/modifications/cal.json') json_out(['error' => 'accès refusé'], 403); http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Votre compte n\'a pas accès à cette section.</p>'); }
    ensure_booking_schema(); dgm_schema();
    if (preg_match('#^/modifications/(SV-[A-Z0-9]{7})$#', $path, $m)) dgm_detail($u, $m[1], $method);
    if ($path === '/modifications/cal.json') {   // l'e-mail du client ne sort que pour le propriétaire (les montants, jamais)
        $ev = dgm_cal_events(is_string($_GET['from'] ?? null) ? $_GET['from'] : '', is_string($_GET['to'] ?? null) ? $_GET['to'] : '');
        if (!dgm_role_manual($u)) foreach ($ev as &$e) unset($e['email']);
        unset($e); json_out(['ev' => $ev]);
    }
    if ($path === '/modifications/calendrier' && dgm_cal_ready()) dgm_cal_page($u);
    if ($path !== '/modifications') { http_response_code(404); shell($u, 'dgm', 'Introuvable', '<h1>Introuvable</h1>'); }
    $all = ($_GET['f'] ?? '') === 'all'; $qs = is_string($_GET['q'] ?? null) ? trim(mb_substr($_GET['q'], 0, 60)) : '';
    $w = $all || $qs !== '' ? '1=1' : "m.status='pending'"; $a = [];
    if ($qs !== '') { $k = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], preg_replace('/-M\d+$/i', '', $qs)) . '%'; $w .= " AND (b.ref LIKE ? ESCAPE '!' OR b.code LIKE ? ESCAPE '!' OR b.customer_name LIKE ? ESCAPE '!')"; $a = [$k, $k, $k]; }
    $rows = q("SELECT m.* FROM mods m JOIN bookings b ON b.ref=m.ref WHERE $w ORDER BY " . ($all || $qs !== '' ? 'm.id DESC' : 'b.starts_on, m.id') . ' LIMIT 200', $a)->fetchAll();
    $nTodo = dgm_pending_count(); $li = ''; $i = 0;
    foreach ($rows as $r) {
        $b = booking_get((string)$r['ref']); if (!$b) continue;
        $sum = '';
        if ($r['kind'] === 'cancel') $sum = '<span class="dg-c"><i>' . ($r['refund_c'] > 0 ? 'Remboursement' : 'Montant conservé') . '</i><b>' . h(money((int)($r['refund_c'] ?: $r['kept_c']))) . '</b></span>';
        else foreach (json_decode((string)$r['changes'], true) ?: [] as $c) $sum .= '<span class="dg-c"><i>' . h(dgm_label($c['f'], 'fr')) . '</i><s>' . h(dgm_show($c['f'], (string)$c['old'])) . '</s><b>' . h(dgm_show($c['f'], (string)$c['new'])) . '</b></span>';
        $li .= '<li style="--i:' . min($i++, 12) . '"><a class="dg-row st-' . h($r['kind'] === 'cancel' ? 'cancel' : (string)$r['status']) . '" href="/modifications/' . h((string)$r['ref']) . '#m' . (int)$r['n'] . '"><span class="dg-ic">' . dgm_ico((string)$r['kind']) . '</span>'
            . '<span class="dg-m"><b class="dg-n">' . h((string)$b['customer_name']) . '</b><small>' . h(B_KIND[$b['kind']] ?? '') . ' · ' . h((string)$b['item_label']) . '</small><span class="dg-cs">' . $sum . '</span></span>'
            . '<span class="dg-e">' . dgm_chip($r) . '<small title="' . h(dgm_at((string)$r['created_at'])) . '">' . h(dgm_ago((string)$r['created_at'])) . '</small><small class="dg-code" translate="no">' . h(dgm_code($b, (int)$r['n'])) . '</small></span></a></li>';
    }
    $empty = $qs !== '' ? ['Aucun résultat', 'Vérifiez la référence ou le nom.'] : ($all ? ['Aucune modification', 'Les demandes des clients apparaîtront ici.'] : ['Tout est à jour', 'Aucune demande n\'attend de réponse.']);
    shell($u, 'dgm', 'Modifications', dgm_assets() . '<div class="dg"><header class="dg-top"><div><h1>Modifications</h1><p class="dg-sub">Demandes des clients et saisies manuelles.</p></div>'
      . '<form class="dg-find" method="get" action="/modifications" role="search">' . ($all ? '<input type="hidden" name="f" value="all">' : '') . '<input type="search" name="q" value="' . h($qs) . '" placeholder="Référence ou nom du client" aria-label="Rechercher"><button class="sv-btn ghost">Rechercher</button></form></header>'
      . dgm_tabs($qs !== '' ? '' : ($all ? 'all' : 'todo'), $nTodo)
      . ($li ? '<ul class="dg-list">' . $li . '</ul>' : '<div class="dg-empty">' . dgm_ico('orig') . '<b>' . $empty[0] . '</b><p>' . $empty[1] . '</p></div>') . '</div>');
}

function dgm_detail(array $u, string $ref, string $method): never {
    $b = booking_get($ref);
    if (!$b) { http_response_code(404); shell($u, 'dgm', 'Introuvable', '<h1>Réservation introuvable</h1><p><a href="/modifications">← Modifications</a></p>'); }
    $flash = ['ok' => (string)($_SESSION['dgm_ok'] ?? ''), 'err' => '']; unset($_SESSION['dgm_ok']);   // aviso guardado en la sesión (no en la URL)
    $keep = [];
    if ($method === 'POST') {
        $do = is_string($_POST['do'] ?? null) ? $_POST['do'] : ''; $err = ''; $ok = '';
        // le rôle se vérifie AVANT tout (un compte sans droit reçoit 403, même avec un jeton valide)
        if (in_array($do, ['approve', 'reject'], true) && !dgm_role_decide($u)) dgm_deny($u, 'Votre rôle ne permet pas de décider.');
        if (in_array($do, ['manual', 'mcancel'], true) && !dgm_role_manual($u)) dgm_deny($u, 'Seul le propriétaire peut modifier ou annuler à la place du client.');
        $txt = fn(string $k) => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée : rechargez la page et recommencez.';
        elseif (in_array($do, ['approve', 'reject'], true)) {
            $mod = q('SELECT * FROM mods WHERE id=? AND ref=?', [(int)$txt('id'), $ref])->fetch();
            $err = $mod ? dgm_decide($mod, $do === 'approve', $u, $txt('note')) : 'Demande introuvable.';
            if (!$err) $ok = $do === 'approve' ? 'Modification confirmée. Le client est prévenu et les calendriers sont à jour.' : 'Modification refusée. Le client est prévenu.';
        } elseif (in_array($do, ['manual', 'mcancel'], true)) {
            try {
                $notify = !empty($_POST['notify']);
                if ($do === 'manual') { $keep = is_array($_POST['f'] ?? null) ? $_POST['f'] : []; $r = dgm_change($b, $keep, (string)$u['username'], true, $txt('reason'), $notify, 'fr'); $ok = 'Modification appliquée' . ($notify && $b['email'] !== '' ? ' et client prévenu.' : '.'); }
                else { $r = dgm_cancel($b, (string)$u['username'], $txt('rf') === 'full' ? 'full' : 'kept', $txt('reason'), $notify); $ok = $r['tier'] === 'cancel_full' ? 'Réservation annulée. Faites le remboursement dans Payzone, puis « J\'ai remboursé le client » dans la fiche.' : 'Réservation annulée. Montant conservé.'; }
            } catch (BookingError $e) { $err = $e->getMessage(); }
        } else $err = 'Action inconnue.';
        if ($err === '' && $ok !== '') { $_SESSION['dgm_ok'] = $ok; header('Location: /modifications/' . $ref); exit; }
        $flash['err'] = $err;
        $b = booking_get($ref);
    }
    $mods = dgm_list($ref); $canD = dgm_role_decide($u); $canM = dgm_role_manual($u);
    $orig = dgm_original($b, $mods); $tot = (int)$orig['_total_c'];
    $code = (string)(($b['code'] ?? '') !== '' ? $b['code'] : $ref); $csrf = '<input type="hidden" name="csrf" value="' . h(csrf()) . '">';
    $th = '<article class="dg-card" style="--i:0"><span class="dg-ic">' . dgm_ico('orig') . '</span><header><div><h2>Réservation d\'origine</h2><small translate="no">' . h($code) . '</small></div><time>' . h(dgm_at((string)$b['created_at'])) . '</time></header>' . dgm_card_rows($b, $orig) . '</article>';
    $state = $orig; $pend = false; $i = 1;
    foreach ($mods as $m) {
        $x = $m['kind'] === 'cancel'; $changed = []; $olds = []; $vals = $state;
        foreach ($m['ch'] as $c) if ($c['f'] !== 'status') { $changed[$c['f']] = 1; $olds[$c['f']] = $c['old']; $vals[$c['f']] = (string)$c['new']; }
        if ((int)$m['delta_c'] !== 0) { $changed['total'] = 1; $olds['total'] = money($tot); $vals['total'] = money($tot + (int)$m['delta_c']); }
        if ($x) { $changed['status'] = 1; $olds['status'] = 'Confirmée'; $vals['status'] = 'Annulée'; }
        if ($m['status'] === 'applied') { $state = $vals; $tot += (int)$m['delta_c']; }
        $mine = $m['by_who'] !== 'client'; $P = $m['status'] === 'pending'; $pend = $pend || $P;
        $th .= '<article id="m' . (int)$m['n'] . '" class="dg-card m st-' . ($x ? 'cancel' : h((string)$m['status'])) . ($mine ? ' own' : '') . '" style="--i:' . min($i++, 8) . '"><span class="dg-ic">' . dgm_ico((string)$m['kind']) . '</span><header><div><h2>' . h(DGM_KIND[$m['kind']] ?? $m['kind']) . '</h2><small translate="no">' . h(dgm_code($b, (int)$m['n'])) . '</small></div>'
          . '<div class="dg-r">' . dgm_chip($m) . '<time>' . h(dgm_at((string)$m['created_at'])) . '</time></div></header>'
          . '<p class="dg-by">' . ($mine ? 'Saisie par <span translate="no">' . h((string)$m['by_who']) . '</span>' : 'Demande du client') . '</p>';
        $th .= dgm_card_rows($b, $vals, $changed, $olds);
        if ($x) $th .= '<p class="dg-money"><span>' . ($m['refund_c'] > 0 ? 'À rembourser sous 14 jours' : 'Conservé par l\'agence') . '</span><b>' . h(money((int)($m['refund_c'] ?: $m['kept_c']))) . '</b></p>';
        elseif ((int)$m['delta_c'] !== 0) $th .= '<p class="dg-money"><span>Écart de prix</span><b>' . h(dgm_signed((int)$m['delta_c'])) . '</b></p>';
        if ($m['reason'] !== '') $th .= '<p class="dg-q"><i>Motif</i>' . h((string)$m['reason']) . '</p>';
        if ($P && $canD) $th .= '<form method="post" class="dg-act">' . $csrf . '<input type="hidden" name="id" value="' . (int)$m['id'] . '"><label class="sv-f"><span>Mot pour le client en cas de refus (facultatif)</span><textarea name="note" maxlength="500" rows="2"></textarea></label><div class="dg-bt">'
            . '<button class="sv-btn" name="do" value="approve" data-ask="Confirmer ce changement ?" data-say="La réservation et tous les calendriers sont mis à jour. Le client reçoit un e-mail." data-yes="Confirmer">Confirmer le changement</button>'
            . '<button class="sv-btn ghost" name="do" value="reject" data-ask="Refuser ce changement ?" data-say="La réservation reste telle quelle. Le client reçoit un e-mail." data-yes="Refuser">Refuser</button></div></form>';
        elseif ($P) $th .= '<p class="dg-by">En attente d\'une décision de la direction.</p>';
        $th .= '</article>';
        if ($m['decided_by'] !== '' && $m['tier'] === 'request') $th .= '<p class="dg-dec st-' . h((string)$m['status']) . '"><b>' . ($m['status'] === 'applied' ? 'Changement confirmé' : 'Changement refusé') . '</b><span>' . ($m['decided_by'] === 'client' ? 'client' : '<span translate="no">' . h((string)$m['decided_by']) . '</span>') . ' · ' . h(dgm_at((string)$m['decided_at'])) . '</span>' . ($m['admin_note'] !== '' ? '<em>' . h((string)$m['admin_note']) . '</em>' : '') . '</p>';
    }
    $man = '';
    if ($canM && $b['status'] === 'paid' && !$pend) {
        $inp = ''; $cur = dgm_values($b);
        foreach (dgm_fields($b, true) as $f => $t) {
            $ty = in_array($f, ['date', 'rdate', 'a', 'b'], true) ? 'date' : (in_array($f, ['time', 'rtime', 'arr'], true) ? 'time' : ($f === 'email' ? 'email' : ($f === 'pax' ? 'number' : 'text')));
            $inp .= '<label class="sv-f"><span>' . h(dgm_label($f, 'fr')) . '</span><input type="' . $ty . '"' . ($f === 'pax' ? ' min="1" max="40"' : '') . ' name="f[' . $f . ']" value="' . h(is_string($keep[$f] ?? null) ? $keep[$f] : $cur[$f]) . '" maxlength="160"></label>';
        }
        $tv = number_format((int)$b['total_c'] / 100, 2, '.', '');
        $inp .= '<label class="sv-f"><span>Total (MAD)</span><input type="number" min="0" step="0.01" name="f[total]" value="' . h(is_string($keep['total'] ?? null) ? $keep['total'] : $tv) . '"></label>';
        $note = '<label class="sv-f"><span>Motif (interne)</span><input name="reason" maxlength="300"></label>' . ($b['email'] !== '' ? '<label class="dg-ck"><input type="checkbox" name="notify" value="1" checked> <span>Prévenir le client par e-mail</span></label>' : '');
        $full = dgm_cancel_full($b);
        $man = '<section class="dg-side"><h2>Agir à la place du client</h2>'
          . '<details class="dg-d"' . ($keep ? ' open' : '') . '><summary>Modifier la réservation</summary><form method="post">' . $csrf . '<input type="hidden" name="do" value="manual"><p class="dg-by">Sans les délais des conditions. Les dates d\'un logement sont vérifiées dans les calendriers. Une nouvelle adresse ne recalcule pas le prix.</p><div class="g">' . $inp . '</div>' . $note
          . '<button class="sv-btn" data-ask="Appliquer cette modification ?" data-say="Elle prend effet tout de suite dans tous les calendriers." data-yes="Appliquer">Appliquer la modification</button></form></details>'
          . '<details class="dg-d"><summary>Annuler la réservation</summary><form method="post">' . $csrf . '<input type="hidden" name="do" value="mcancel"><fieldset class="dg-opt"><legend>Montant payé : ' . h(money((int)$b['paid_c'])) . '</legend>'
          . '<label><input type="radio" name="rf" value="full"' . ($full ? ' checked' : '') . '><span><b>Rembourser tout</b><small>' . ($full ? 'Prévu par les conditions' : 'Geste commercial, hors délai') . '</small></span></label>'
          . '<label><input type="radio" name="rf" value="kept"' . ($full ? '' : ' checked') . '><span><b>L\'agence conserve le montant</b><small>' . ($full ? 'Le client est pourtant dans son délai' : 'Prévu par les conditions') . '</small></span></label></fieldset>' . $note
          . '<button class="sv-btn danger" data-ask="Annuler cette réservation ?" data-say="Les dates sont libérées et le chauffeur attribué est prévenu. L\'annulation est définitive." data-yes="Annuler la réservation">Annuler la réservation</button></form></details></section>';
    }
    shell($u, 'dgm', 'Modifications · ' . $ref, dgm_assets() . '<div class="dg"><p class="rs-back"><a href="/modifications">← Modifications</a></p><header class="dg-top"><div><h1 translate="no">' . h((string)$b['customer_name']) . '</h1><p class="dg-sub"><span translate="no">' . h($code) . '</span> · ' . h((string)$b['item_label']) . ' · ' . h(B_STATUS[$b['status']] ?? $b['status']) . '</p></div><a class="sv-btn ghost" href="/reservations/' . h($ref) . '">Fiche de la réservation</a></header>'
      . ($flash['ok'] ? '<p class="rs-note ok" role="status">' . h($flash['ok']) . '</p>' : '') . ($flash['err'] ? '<p class="rs-note bad" role="alert">' . h($flash['err']) . '</p>' : '')
      . '<p class="dg-leg"><span class="b">Propriété</span><span class="k">Valeur d\'origine</span><span class="r">Valeur modifiée</span></p>'
      . '<div class="dg-cols' . ($man ? '' : ' one') . '"><div class="dg-thread">' . $th . '</div>' . $man . '</div></div>');
}

/* ---------- Calendrier (composant commun de l'équipe : assets/svcal.js, tc_events, tc_kind_code) ---------- */
function dgm_cal_ready(): bool { return is_file(dirname(__DIR__) . '/assets/svcal.js') && function_exists('tc_events') && function_exists('tc_kind_code'); }
/** Réservations payées entre deux dates, avec l'état de leur dernière modification et, si une demande attend, la date demandée. */
function dgm_cal_events(string $from, string $to, bool $money = false): array {
    $re = '/^\d{4}-\d{2}-\d{2}$/'; if (!preg_match($re, $from) || !preg_match($re, $to) || $from > $to || nights_between($from, $to) > 100) return [];
    if (!function_exists('tc_events')) return [];
    $mods = []; foreach (q("SELECT * FROM mods WHERE status='pending' OR created_at>=? ORDER BY id", [gmdate('Y-m-d H:i:s', time() - 120 * 86400)])->fetchAll() as $m) { $m['ch'] = json_decode((string)$m['changes'], true) ?: []; $mods[$m['ref']] = $m; }
    $raw = []; foreach (['tr', 'ex', 'ac'] as $c) foreach (tc_events($c, $from, $to) as $e) $raw[$c . '|' . $e['id']] = [$c, $e];
    foreach ($mods as $ref => $m) if ($m['status'] === 'pending' && ($b = booking_get((string)$ref))) {   // demandée dans la période, réservée en dehors
        $in = false; foreach ($m['ch'] as $c) if (in_array($c['f'], ['date', 'rdate', 'a', 'b'], true) && $c['new'] >= $from && $c['new'] <= $to) $in = true;
        $cal = ['transfer' => 'tr', 'chauf' => 'tr', 'exc' => 'ex', 'acc' => 'ac'][$b['kind']] ?? '';
        if ($in && $cal !== '') foreach (tc_events($cal, (string)$b['starts_on'], (string)$b['ends_on']) as $e) if ($e['ref'] === $ref) $raw[$cal . '|' . $e['id']] = [$cal, $e];
    }
    $col = tc_colors(array_values(array_unique(array_filter(array_merge(array_map(fn($x) => (string)($x[1]['who'] ?? ''), $raw), array_map(fn($x) => (string)($x[1]['who_co'] ?? ''), $raw)))))); $out = [];
    $ptn = $money && function_exists('ptn_marks') ? ptn_marks(array_map(fn($x) => (string)$x[1]['ref'], $raw)) : [];   // sous-traitance : direction uniquement
    foreach ($raw as [$cal, $e]) {
        $m = $mods[$e['ref']] ?? null; $ch = $m ? array_column($m['ch'], 'new', 'f') : [];
        $v = array_intersect_key($e, array_flip(array_merge(['id', 'ref', 'kc', 'ext', 'date', 'min', 'client', 'phone', 'email', 'pax', 'from', 'to', 'label', 'vehicle', 'flight', 'note', 'who', 'lang', 'hotel', 'nights', 'sign', 'item', 'slot', 'seats'], $money ? ['total', 'paid', 'rest'] : []))) + ['ext' => false, 'time' => (string)($e['time'] ?? ''), 'kc' => 'exc'];
        if (isset($ptn[$e['ref']]) && $cal !== 'ac') $v['ptn'] = $ptn[$e['ref']];
        $v['whoc'] = $col[$e['who'] ?? ''] ?? ''; $v['log'] = array_map(fn($l) => ['f' => $l['f'], 'old' => $l['old'], 'new' => $l['new'], 'by' => $l['by'], 'at' => $l['at']], $e['log'] ?? []);
        $put = function (array $v, string $fd, string $ft) use ($m, $ch, &$out, $col): void {
            $v['whoc'] = $col[$v['who'] ?? ''] ?? '';
            if ($m) {
                $st = ['pending' => 'wait', 'applied' => 'done', 'rejected' => 'no'][$m['status']];
                $v['mod'] = ['st' => $st, 'label' => ['wait' => 'Modification à traiter', 'done' => 'Modifiée', 'no' => 'Modification refusée'][$st]];
                if ($st === 'wait' && (isset($ch[$fd]) || ($ft !== '' && isset($ch[$ft])))) $v['mod']['ask'] = ['date' => (string)($ch[$fd] ?? $v['date']), 'time' => $ft !== '' ? (string)($ch[$ft] ?? $v['time']) : ''];
            }
            $out[] = $v;
        };
        if ($cal === 'ac') {   // un séjour = deux cartes : arrivée et départ
            $put(['kc' => 'ci', 'time' => (string)($e['arr'] ?: '15:00')] + $v, 'a', 'arr');
            $put(['id' => $e['id'] . '-co', 'kc' => 'co', 'date' => (string)$e['end'], 'time' => (string)($e['out'] ?? '11:00'), 'who' => (string)($e['who_co'] ?? $e['who'] ?? '')] + $v, 'b', '');
        } elseif (!empty($e['back'])) $put($v, 'rdate', 'rtime');
        else $put($v, 'date', $cal === 'tr' ? 'time' : '');
    }
    return $out;
}
function dgm_cal_page(array $u): never {
    $css = is_file(dirname(__DIR__) . '/assets/svcal.css') ? '<link rel="stylesheet" href="/assets/svcal.css?v=' . av('svcal.css') . '">' : '';
    shell($u, 'dgm', 'Modifications · Calendrier', dgm_assets($css . '<script defer src="/assets/svcal.js?v=' . av('svcal.js') . '"></script>') . '<div class="dg"><header class="dg-top"><div><h1>Modifications</h1><p class="dg-sub">Demandes des clients et saisies manuelles.</p></div></header>' . dgm_tabs('cal', dgm_pending_count())
      . '<div id="dg-cal" data-today="' . today_ma() . '"></div></div>');
}
