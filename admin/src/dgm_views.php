<?php
declare(strict_types=1);
/* DGM · pages d'administration : /modifications (boîte de réception) et /modifications/<réf> (fil d'historique de la réservation).
   Accès (vérifié ici, côté serveur) : propriétaire et gestionnaire voient et décident ; « lecture seule » (avec la section Réservations) consulte ;
   la saisie MANUELLE (modifier ou annuler à la place du client) est réservée au propriétaire. La réception et les autres rôles n'ont rien. */

function dgm_role_view(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager', 'viewer'], true) && sup_allows($u, 'resa'); }
function dgm_role_decide(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager'], true); }
function dgm_role_manual(array $u): bool { return ($u['role'] ?? '') === 'owner'; }

/** Valeurs d'une réservation avant la première modification appliquée (on défait les changements appliqués, du plus récent au plus ancien). */
function dgm_original(array $b, array $mods): array {
    $v = dgm_values($b);
    foreach (array_reverse($mods) as $m) if ($m['status'] === 'applied') foreach ($m['ch'] as $c) if (array_key_exists($c['f'], $v)) $v[$c['f']] = (string)$c['old'];
    return $v;
}
function dgm_card_rows(array $b, array $vals, array $changed, array $olds = []): string {
    $o = '<dl class="dg-dl"><div><dt>Nom</dt><dd>' . h((string)$b['customer_name']) . '</dd></div><div><dt>Service</dt><dd>' . h((string)$b['item_label']) . '</dd></div>';
    foreach (dgm_fields($b) as $f => $t) {
        $v = (string)($vals[$f] ?? ''); $c = isset($changed[$f]);
        $o .= '<div><dt>' . h(dgm_label($f, 'fr')) . '</dt><dd class="' . ($c ? 'chg' : '') . '">' . h(dgm_show($f, $v)) . ($c ? ' <small>(avant : ' . h(dgm_show($f, (string)($olds[$f] ?? ''))) . ')</small>' : '') . '</dd></div>';
    }
    return $o . '</dl>';
}
function dgm_css(): string {
    return '<style>.dg h1{margin:0 0 4px}.dg .dg-sub{color:var(--mute);margin:0 0 16px}.dg-tabs{display:flex;gap:0;border-bottom:1px solid var(--line);margin:0 0 14px}.dg-tabs a{padding:10px 16px;color:var(--mute);text-decoration:none;border-bottom:2px solid transparent}.dg-tabs a.on{color:var(--ink);border-bottom-color:var(--ink)}'
     . '.dg-tabs b{color:var(--clay)}.dg-find{display:flex;gap:8px;margin:0 0 16px;flex-wrap:wrap}.dg-find input{min-height:42px;padding:0 12px;border:1px solid var(--line);background:var(--surface)}'
     . '.dg-list{width:100%;border-collapse:collapse;background:var(--surface);border:1px solid var(--line)}.dg-list th{font-size:12px;color:var(--mute);text-align:left;padding:10px 12px;background:var(--line2)}.dg-list td{padding:11px 12px;border-top:1px solid var(--line2);vertical-align:top}'
     . '.dg-chip{display:inline-block;padding:2px 9px;border:1px solid var(--line);font-size:12.5px}.dg-chip.p{background:var(--warn-bg);border-color:#E3D3A2;color:#5E4308}.dg-chip.a{background:var(--ok-bg);border-color:#BCD1C1;color:#2C4C38}.dg-chip.r{background:var(--bad-bg);border-color:#E3BDB5;color:#6C241A}'
     . '.dg-thread{display:flex;flex-direction:column;gap:14px;margin:16px 0}.dg-card{background:var(--surface);border:1px solid var(--line);padding:16px 18px;max-width:760px}.dg-card.m{margin-left:28px;border-left:3px solid var(--clay)}.dg-card.x{border-left:3px solid var(--bad)}'
     . '.dg-hd{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;margin:0 0 10px}.dg-hd b{font-size:16px}.dg-hd small{color:var(--mute)}'
     . '.dg-dl{margin:0;display:grid;gap:0}.dg-dl>div{display:grid;grid-template-columns:160px 1fr;gap:10px;padding:6px 0;border-top:1px solid var(--line2)}.dg-dl dt{margin:0;color:#1F4FB4;font-weight:600}.dg-dl dd{margin:0;color:#111}.dg-dl dd.chg{color:#C2271B;font-weight:700}.dg-dl dd small{color:#111;font-weight:400}'
     . '.dg-leg{font-size:13px;color:var(--mute)}.dg-leg i{font-style:normal;font-weight:700}.dg-act{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;align-items:flex-end}.dg-act textarea,.dg-card textarea{width:100%;min-height:60px;padding:8px;border:1px solid var(--line)}'
     . '.dg-man{max-width:760px;margin-top:22px}.dg-man .g{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin:10px 0}@media(max-width:620px){.dg-dl>div{grid-template-columns:1fr;gap:0}.dg-card.m{margin-left:10px}}</style>';
}
function dgm_chip(array $m): string {
    if ($m['kind'] === 'cancel') return '<span class="dg-chip a">' . h(DGM_TIER[$m['tier']] ?? $m['tier']) . '</span>';
    return '<span class="dg-chip ' . ['pending' => 'p', 'applied' => 'a', 'rejected' => 'r'][$m['status']] . '">' . h(DGM_STATUS[$m['status']] ?? $m['status']) . '</span>';
}

function dgm_page(array $u, string $path = '/modifications', string $method = 'GET'): never {
    if (!dgm_role_view($u)) { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Votre compte n\'a pas accès à cette section.</p>'); }
    ensure_booking_schema(); dgm_schema();
    if (preg_match('#^/modifications/(SV-[A-Z0-9]{7})$#', $path, $m)) dgm_detail($u, $m[1], $method);
    if ($path !== '/modifications') { http_response_code(404); shell($u, 'dgm', 'Introuvable', '<h1>Introuvable</h1>'); }
    $f = $_GET['f'] ?? 'todo';
    if (isset($_GET['ref'])) { $r = strtoupper(trim((string)$_GET['ref'])); if (preg_match('/^SV-[A-Z0-9]{7}$/', $r)) { header('Location: /modifications/' . $r); exit; } }
    $rows = q('SELECT * FROM mods ' . ($f === 'all' ? '' : "WHERE status='pending' ") . 'ORDER BY id DESC LIMIT 300')->fetchAll();
    $nTodo = dgm_pending_count();
    $tr = '';
    foreach ($rows as $r) {
        $b = booking_get((string)$r['ref']); if (!$b) continue;
        $ch = json_decode((string)$r['changes'], true) ?: [];
        $sum = $r['kind'] === 'cancel' ? ($r['refund_c'] > 0 ? 'Rembourser ' . money((int)$r['refund_c']) : 'Conservé ' . money((int)$r['kept_c'])) : implode(' · ', array_map(fn($c) => dgm_label($c['f'], 'fr') . ' : ' . dgm_show($c['f'], (string)$c['old']) . ' → ' . dgm_show($c['f'], (string)$c['new']), $ch));
        $tr .= '<tr><td><a href="/modifications/' . h((string)$r['ref']) . '"><b>' . h(dgm_code($b, (int)$r['n'])) . '</b></a><br><small>' . h(substr((string)$r['created_at'], 0, 16)) . ' UTC</small></td><td>' . h((string)$b['customer_name']) . '<br><small>' . h(B_KIND[$b['kind']] ?? '') . ' · ' . h((string)$b['item_label']) . '</small></td>'
            . '<td>' . h(DGM_KIND[$r['kind']] ?? $r['kind']) . '<br><small>' . h(DGM_TIER[$r['tier']] ?? '') . ($r['by_who'] !== 'client' ? ' · ' . h((string)$r['by_who']) : '') . '</small></td><td>' . h($sum) . '</td><td>' . dgm_chip($r) . '</td></tr>';
    }
    shell($u, 'dgm', 'Modifications', dgm_css() . '<div class="dg"><h1>Modifications</h1><p class="dg-sub">Changements de date, coordonnées et annulations demandés par les clients (lien « Gérer ma réservation » du courriel), et saisies manuelles.</p>'
      . '<nav class="dg-tabs"><a href="/modifications"' . ($f !== 'all' ? ' class="on"' : '') . '>À traiter' . ($nTodo ? ' <b>' . $nTodo . '</b>' : '') . '</a><a href="/modifications?f=all"' . ($f === 'all' ? ' class="on"' : '') . '>Toutes</a></nav>'
      . '<form class="dg-find" method="get" action="/modifications"><input name="ref" placeholder="Ouvrir une réservation : SV-XXXXXXX" aria-label="Référence" maxlength="11"><button class="sv-btn ghost">Ouvrir</button></form>'
      . ($tr ? '<div class="tw"><table class="dg-list"><thead><tr><th>Item</th><th>Client</th><th>Type</th><th>Détail</th><th>État</th></tr></thead><tbody>' . $tr . '</tbody></table></div>' : '<p class="rs-note">' . ($f === 'all' ? 'Aucune modification pour l\'instant.' : 'Rien à traiter.') . '</p>') . '</div>');
}

function dgm_detail(array $u, string $ref, string $method): never {
    $b = booking_get($ref);
    if (!$b) { http_response_code(404); shell($u, 'dgm', 'Introuvable', '<h1>Réservation introuvable</h1><p><a href="/modifications">← Modifications</a></p>'); }
    $flash = ['ok' => (string)($_SESSION['dgm_ok'] ?? ''), 'err' => '']; unset($_SESSION['dgm_ok']);   // aviso guardado en la sesión (no en la URL)
    if ($method === 'POST') {
        $do = (string)($_POST['do'] ?? ''); $err = ''; $ok = '';
        // le rôle se vérifie AVANT tout (un compte sans droit reçoit 403, même avec un jeton valide)
        if (in_array($do, ['approve', 'reject'], true) && !dgm_role_decide($u)) { http_response_code(403); shell($u, 'dgm', 'Accès refusé', '<h1>Accès refusé</h1><p>Votre rôle ne permet pas de décider.</p>'); }
        if (in_array($do, ['manual', 'mcancel'], true) && !dgm_role_manual($u)) { http_response_code(403); shell($u, 'dgm', 'Accès refusé', '<h1>Accès refusé</h1><p>Seul le propriétaire peut modifier ou annuler à la place du client.</p>'); }
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée : rechargez la page et recommencez.';
        elseif (in_array($do, ['approve', 'reject'], true)) {
            $mod = q('SELECT * FROM mods WHERE id=? AND ref=?', [(int)($_POST['id'] ?? 0), $ref])->fetch();
            $err = $mod ? dgm_decide($mod, $do === 'approve', $u, (string)($_POST['note'] ?? '')) : 'Demande introuvable.';
            if (!$err) $ok = $do === 'approve' ? 'Modification confirmée. Le client est prévenu et les calendriers sont à jour.' : 'Modification refusée. Le client est prévenu.';
        } elseif (in_array($do, ['manual', 'mcancel'], true)) {
            try {
                $notify = !empty($_POST['notify']);
                if ($do === 'manual') { $r = dgm_change($b, (array)($_POST['f'] ?? []), (string)$u['username'], true, (string)($_POST['reason'] ?? ''), $notify); $ok = 'Modification ' . dgm_code($b, (int)$r['mod']['n']) . ' appliquée' . ($notify ? ' et client prévenu.' : '.'); }
                else { $r = dgm_cancel($b, (string)$u['username'], ($_POST['rf'] ?? '') === 'full' ? 'full' : 'kept', (string)($_POST['reason'] ?? ''), $notify); $ok = 'Annulation enregistrée (' . dgm_code($b, (int)$r['mod']['n']) . ').' . ($r['tier'] === 'cancel_full' ? ' Remboursement à faire dans l\'espace Payzone, puis « J\'ai remboursé le client » dans la réservation.' : ' Montant conservé.'); }
            } catch (BookingError $e) { $err = $e->getMessage(); }
        }
        if ($err === '' && $ok !== '') { $_SESSION['dgm_ok'] = $ok; header('Location: /modifications/' . $ref); exit; }
        $flash['err'] = $err;
        $b = booking_get($ref);
    }
    $mods = dgm_list($ref); $canD = dgm_role_decide($u); $canM = dgm_role_manual($u);
    $orig = dgm_original($b, $mods);
    $code = (string)(($b['code'] ?? '') !== '' ? $b['code'] : $ref);
    $th = '<article class="dg-card"><div class="dg-hd"><b>' . h($code) . ' · Réservation d\'origine</b><small>' . h(substr((string)$b['created_at'], 0, 16)) . ' UTC</small></div>' . dgm_card_rows($b, $orig, []) . '</article>';
    $state = $orig;
    foreach ($mods as $m) {
        $changed = []; $olds = [];
        foreach ($m['ch'] as $c) { if ($c['f'] === 'status') continue; $changed[$c['f']] = 1; $olds[$c['f']] = $c['old']; }
        $vals = $state; foreach ($m['ch'] as $c) if ($c['f'] !== 'status') $vals[$c['f']] = (string)$c['new'];
        if ($m['status'] === 'applied') $state = $vals;
        $x = $m['kind'] === 'cancel';
        $th .= '<article class="dg-card m' . ($x ? ' x' : '') . '"><div class="dg-hd"><b>' . h(dgm_code($b, (int)$m['n'])) . ' · ' . h(DGM_KIND[$m['kind']] ?? $m['kind']) . '</b><span>' . dgm_chip($m) . '</span></div>'
          . '<p class="dg-leg">' . h(DGM_TIER[$m['tier']] ?? '') . ' · ' . ($m['by_who'] === 'client' ? 'demandé par le client' : 'saisi par ' . h((string)$m['by_who'])) . ' · ' . h(substr((string)$m['created_at'], 0, 16)) . ' UTC'
          . ($m['decided_by'] !== '' && $m['by_who'] !== $m['decided_by'] ? ' · décidé par ' . h((string)$m['decided_by']) : '') . '</p>';
        if ($x) $th .= '<p>' . ($m['refund_c'] > 0 ? '<b>Remboursement intégral : ' . h(money((int)$m['refund_c'])) . '</b> (sous 14 jours, à faire dans l\'espace Payzone).' : '<b>Montant conservé par l\'agence : ' . h(money((int)$m['kept_c'])) . '</b> (hors délai).') . '</p>';
        else {
            $th .= dgm_card_rows($b, $vals, $changed, $olds);
            if ((int)$m['delta_c'] !== 0) $th .= '<p class="dg-leg">Écart de prix des nouvelles dates : <b>' . ($m['delta_c'] > 0 ? '+' : '−') . h(money(abs((int)$m['delta_c']))) . '</b>' . ($m['status'] === 'pending' ? ' (appliqué au total si vous confirmez ; à régler avec le client).' : '.') . '</p>';
        }
        if ($m['reason'] !== '') $th .= '<p class="dg-leg">Motif : ' . h((string)$m['reason']) . '</p>';
        if ($m['admin_note'] !== '') $th .= '<p class="dg-leg">Note : ' . h((string)$m['admin_note']) . '</p>';
        if ($m['status'] === 'pending' && $canD) $th .= '<form method="post" class="dg-act"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="id" value="' . (int)$m['id'] . '"><div style="flex:1;min-width:220px"><textarea name="note" maxlength="500" placeholder="Note pour le client (facultatif, envoyée en cas de refus)"></textarea></div>'
            . '<button class="sv-btn" name="do" value="approve" onclick="return confirm(\'Confirmer ce changement ? La réservation et les calendriers seront mis à jour et le client prévenu.\')">Confirmer le changement</button>'
            . '<button class="sv-btn ghost" name="do" value="reject" onclick="return confirm(\'Refuser ce changement ? Le client est prévenu : sa réservation reste telle quelle.\')">Refuser le changement</button></form>';
        $th .= '</article>';
    }
    $man = '';
    if ($canM && $b['status'] === 'paid') {
        $inp = '';
        foreach (dgm_fields($b) as $f => $t) {
            $ty = in_array($f, ['date', 'rdate', 'a', 'b'], true) ? 'date' : (in_array($f, ['time', 'rtime', 'arr'], true) ? 'time' : ($f === 'email' ? 'email' : 'text'));
            $inp .= '<label class="sv-f"><span>' . h(dgm_label($f, 'fr')) . '</span><input type="' . $ty . '" name="f[' . $f . ']" value="' . h((string)dgm_values($b)[$f]) . '"></label>';
        }
        $man = '<section class="dg-card dg-man"><h2>Modification manuelle</h2><p class="dg-leg">Sans les délais des conditions : réservé au propriétaire. Les dates d\'un logement sont vérifiées dans les calendriers.</p>'
          . '<form method="post"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="manual"><div class="g">' . $inp . '</div>'
          . '<label class="sv-f"><span>Motif (interne)</span><input name="reason" maxlength="300"></label><label class="dg-leg"><input type="checkbox" name="notify" value="1" checked> Prévenir le client par e-mail</label><p><button class="sv-btn">Appliquer la modification</button></p></form>'
          . '<hr><form method="post" onsubmit="return confirm(\'Annuler cette réservation ? Les dates sont libérées des calendriers.\')"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="mcancel"><h3>Annuler la réservation</h3>'
          . '<div class="g"><label class="sv-f"><span>Argent</span><select name="rf"><option value="full"' . (dgm_cancel_full($b) ? ' selected' : '') . '>Rembourser tout (' . h(money((int)$b['paid_c'])) . ')</option><option value="kept"' . (dgm_cancel_full($b) ? '' : ' selected') . '>L\'agence garde le payé</option></select></label>'
          . '<label class="sv-f"><span>Motif (interne)</span><input name="reason" maxlength="300"></label></div><label class="dg-leg"><input type="checkbox" name="notify" value="1" checked> Prévenir le client par e-mail</label><p><button class="sv-btn danger">Annuler la réservation</button></p></form></section>';
    } elseif ($b['status'] === 'paid' && !$canM) $man = '<p class="dg-leg">Seul le propriétaire peut saisir une modification manuelle.</p>';
    shell($u, 'dgm', 'Modifications · ' . $ref, dgm_css() . '<div class="dg"><p class="rs-back"><a href="/modifications">← Modifications</a> · <a href="/reservations/' . h($ref) . '">Fiche de la réservation</a></p><h1>' . h($code) . '</h1>'
      . '<p class="dg-sub">' . h((string)$b['customer_name']) . ' · ' . h(B_KIND[$b['kind']] ?? '') . ' · ' . h((string)$b['item_label']) . ' · ' . h(B_STATUS[$b['status']] ?? $b['status']) . '</p>'
      . '<p class="dg-leg">Lecture : <span style="color:#1F4FB4;font-weight:700">bleu</span> = propriété · <span style="color:#111">noir</span> = valeur d\'origine · <b style="color:#C2271B">rouge</b> = valeur modifiée.</p>'
      . ($flash['ok'] ? '<p class="rs-note ok">' . h($flash['ok']) . '</p>' : '') . ($flash['err'] ? '<p class="rs-note bad">' . h($flash['err']) . '</p>' : '')
      . '<div class="dg-thread">' . $th . '</div>' . $man . '</div>');
}
