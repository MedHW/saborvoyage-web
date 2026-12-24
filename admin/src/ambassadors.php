<?php
declare(strict_types=1);
/* Ambassadeurs : les collaborateurs qui ont un code illimite (campagne promo avec collaborateur et/ou commission).
   Une ligne par ambassadeur (par nom ; si plusieurs campagnes portent le meme nom, elles sont regroupees).
   Tout vient des reservations REELLES et PAYEES liees au code (bookings.promo_code), jamais des tests.
   Commission = taux de la campagne x ce que le client a reellement paye (acompte compris, rembourse deduit). */

const AMB_KINDS = ['transfer' => 'Transferts', 'acc' => 'Logements', 'exc' => 'Excursions', 'att' => 'Attractions', 'chauf' => 'Chauffeur privé'];

function amb_ensure(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    promo_ensure();
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    try { db()->exec("CREATE TABLE IF NOT EXISTS amb_payouts (id $ai, partner VARCHAR(80) NOT NULL, amount_c INT NOT NULL, paid_on VARCHAR(10) NOT NULL, note VARCHAR(160) NOT NULL DEFAULT '', created_by VARCHAR(40) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL)$eng"); } catch (Throwable $e) {}
}


/** E-mail du collaborateur : '' si vide, null si invalide. */
function amb_clean_email($v): ?string {
    $v = trim((string)$v); if ($v === '') return '';
    return filter_var($v, FILTER_VALIDATE_EMAIL) && mb_strlen($v) <= 160 ? mb_strtolower($v) : null;
}

/** Campagne (avec collaborateur et e-mail) liee a la reservation par son code promo, ou null. */
function amb_campaign_of(array $b): ?array {
    $code = (string)($b['promo_code'] ?? ''); if ($code === '') return null;
    promo_ensure();
    $c = q('SELECT k.id, k.name, k.partner, k.partner_email, k.comm_bp FROM promo_codes c JOIN promo_campaigns k ON k.id=c.campaign_id WHERE c.code=?', [$code])->fetch();
    return ($c && (string)$c['partner_email'] !== '') ? $c : null;
}

/** Avis au collaborateur (en francais) : 'pay' = reservation payee ; 'mod' = modification ($changes = [[libelle, avant, apres], ...], $key = identifiant unique, p. ex. 'SV-XXXX-M1').
    Contient seulement : client (nom), reference, date, service et prix reellement paye. Jamais telephone ni e-mail du client. Un seul envoi par evenement. */
function amb_notify(array $b, string $event = 'pay', array $changes = [], string $key = ''): bool {
    if (b_test($b) || ($b['status'] ?? '') !== 'paid') return false;
    $c = amb_campaign_of($b); if (!$c) return false;
    $once = 'amb:' . $b['ref'] . ':' . ($event === 'mod' ? 'mod:' . ($key !== '' ? $key : md5(json_encode($changes))) : 'pay');
    if (!nt_claim($once)) return false;
    $got = (int)$b['paid_c'] - (int)($b['refunded_c'] ?? 0); $rest = max(0, (int)$b['total_c'] - (int)($b['refunded_c'] ?? 0) - $got);
    $date = ($b['kind'] ?? '') === 'acc' ? $b['starts_on'] . ' → ' . $b['ends_on'] : (string)$b['starts_on'];
    $rows = [['Client', (string)$b['customer_name']], ['Référence', (string)$b['ref']], [B_KIND[$b['kind']] ?? 'Service', (string)$b['item_label']], ['Date', $date], ['Montant payé par le client', money($got)]];
    if ($rest > 0) $rows[] = ['Reste à régler sur place', money($rest)];
    $text = '';
    if ($event === 'mod') {
        $title = 'Réservation modifiée';
        $intro = 'La réservation de ' . $b['customer_name'] . ' apportée par votre code vient d\'être modifiée.';
        foreach ($changes as $ch) $text .= $ch[0] . ' : ' . $ch[1] . ' → ' . $ch[2] . "\n";
        $chr = []; foreach ($changes as $ch) $chr[] = [(string)$ch[0], (string)$ch[1] . ' → ' . (string)$ch[2]];
        $inner = '<p style="margin:0">' . h($intro) . '</p>' . ($chr ? mail_table($chr) : '') . '<p style="margin:14px 0 0">Situation actuelle :</p>' . mail_table($rows);
    } else {
        $title = 'Nouvelle réservation avec votre code';
        $intro = 'Un client vient de réserver et de payer avec votre code.';
        $inner = '<p style="margin:0">' . h($intro) . '</p>' . mail_table($rows);
    }
    $plain = $intro . "\n\n" . ($text !== '' ? $text . "\n" : '');
    foreach ($rows as $r) $plain .= $r[0] . ' : ' . $r[1] . "\n";
    $inner .= '<p style="margin:14px 0 0;color:#6F655C;font-size:14px">Bonjour ' . h((string)$c['partner'] ?: 'et merci') . ', merci de faire connaître Sabor Voyage.</p>';
    $ok = mailer_send($c['partner_email'], ($event === 'mod' ? 'Réservation modifiée' : 'Nouvelle réservation') . ' · ' . $b['ref'], $plain, mail_layout($title, $inner), ['replyTo' => manager_mail()]);
    audit($ok ? 'ambassadeur_avise' : 'ambassadeur_avis_erreur', null, 'booking', (string)$b['ref'], ($event === 'mod' ? 'modification' : 'réservation') . ' · ' . $c['partner']);
    if (!$ok) nt_release($once);
    return $ok;
}

/** Cle d'un ambassadeur : le nom du collaborateur, sinon celui de la campagne. */
function amb_key(array $camp): string { return $camp['partner'] !== '' ? (string)$camp['partner'] : (string)$camp['name']; }

/** Tableau des ambassadeurs : [lignes, totaux]. Chaque ligne : montants en centimes. */
function amb_report(): array {
    amb_ensure();
    $camps = q('SELECT id, name, partner, comm_bp FROM promo_campaigns WHERE unlimited=1 OR partner<>\'\' OR comm_bp>0 ORDER BY id')->fetchAll();
    $exc = []; foreach (doc_all()['exc'] ?? [] as $x) $exc[$x['id']] = ($x['t'] ?? 'exc') === 'att' ? 'att' : 'exc';
    $rows = [];
    foreach ($camps as $c) {
        $k = amb_key($c);
        $r = &$rows[$k];
        $r ??= ['name' => $k, 'codes' => [], 'bps' => [], 'clients' => [], 'n' => 0, 'by' => array_fill_keys(array_keys(AMB_KINDS), 0), 'paid_c' => 0, 'rest_c' => 0, 'saved_c' => 0, 'comm_c' => 0, 'last' => ''];
        $r['bps'][(int)$c['comm_bp']] = 1;
        foreach (q('SELECT code FROM promo_codes WHERE campaign_id=? ORDER BY id', [$c['id']])->fetchAll() as $cd) $r['codes'][] = promo_show((string)$cd['code']);
        foreach (q("SELECT b.kind, b.item_id, b.email, b.total_c, b.paid_c, b.refunded_c, b.promo_c, b.balance_paid_at, b.paid_at FROM bookings b
                    WHERE b.status='paid' AND " . sql_real('b') . " AND b.promo_code IN (SELECT code FROM promo_codes WHERE campaign_id=?)", [$c['id']])->fetchAll() as $b) {
            $base = max(0, (int)$b['total_c'] - (int)$b['refunded_c']);
            $got = !empty($b['balance_paid_at']) ? $base : max(0, (int)$b['paid_c'] - (int)$b['refunded_c']);
            $got = min($got, $base);
            $kind = $b['kind'] === 'exc' ? ($exc[$b['item_id']] ?? 'exc') : (string)$b['kind'];
            if (!isset($r['by'][$kind])) $kind = 'exc';
            $r['n']++; $r['by'][$kind]++; $r['clients'][mb_strtolower((string)$b['email'])] = 1;
            $r['paid_c'] += $got; $r['rest_c'] += $base - $got; $r['saved_c'] += (int)$b['promo_c'];
            $r['comm_c'] += intdiv($got * (int)$c['comm_bp'] + 5000, 10000);
            if ((string)$b['paid_at'] > $r['last']) $r['last'] = (string)$b['paid_at'];
        }
        unset($r);
    }
    $pay = []; foreach (q('SELECT partner, SUM(amount_c) s FROM amb_payouts GROUP BY partner')->fetchAll() as $p) $pay[$p['partner']] = (int)$p['s'];
    $tot = ['n' => 0, 'paid_c' => 0, 'rest_c' => 0, 'saved_c' => 0, 'comm_c' => 0, 'given_c' => 0, 'owed_c' => 0, 'keep_c' => 0];
    foreach ($rows as $k => &$r) {
        $r['n_clients'] = count($r['clients']); $r['given_c'] = $pay[$k] ?? 0; $r['owed_c'] = max(0, $r['comm_c'] - $r['given_c']);
        $r['keep_c'] = $r['paid_c'] - $r['comm_c']; $r['codes'] = array_values(array_unique($r['codes'])); ksort($r['bps']);
        foreach (['n', 'paid_c', 'rest_c', 'saved_c', 'comm_c', 'given_c', 'owed_c', 'keep_c'] as $f) $tot[$f] += $r[$f];
    } unset($r);
    uasort($rows, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    return [array_values($rows), $tot];
}

function amb_pct(array $r): string {
    $bps = array_keys($r['bps']);
    if (count($bps) === 1) return promo_comm_text((int)$bps[0]);
    return promo_comm_text((int)min($bps)) . ' – ' . promo_comm_text((int)max($bps));
}

function amb_tabs(string $cur): string {
    $t = ['' => 'Tableau', 'paiements' => 'Paiements hebdomadaires'];
    $o = ''; foreach ($t as $k => $l) $o .= '<a class="rs-tab' . ($cur === $k ? ' on' : '') . '" href="/ambassadeurs' . ($k !== '' ? '/' . $k : '') . '">' . h($l) . '</a>';
    return '<nav class="rs-tabs">' . $o . '</nav>';
}

function amb_route(array $u, string $path, string $method): never {
    amb_ensure();
    $edit = can_edit($u);
    if ($method === 'POST' && (!$edit || !pr_csrf_ok())) pr_redirect($path, null, $edit ? 'Session expirée : rechargez la page et recommencez.' : 'Votre rôle ne permet pas de modifier.');
    if ($path === '/ambassadeurs/paiements') { if ($method === 'POST') amb_pay_post($u); amb_pay_page($u, $edit); }
    if ($path !== '/ambassadeurs') { http_response_code(404); shell($u, 'amb', 'Introuvable', '<h1>Page introuvable</h1>'); }
    amb_table($u);
}

function amb_table(array $u): never {
    [$rows, $T] = amb_report();
    $th = function (string $k, string $label, bool $num = true) { return '<th' . ($num ? ' class="n"' : '') . '><button type="button" class="amb-s" data-k="' . $k . '">' . h($label) . '</button></th>'; };
    $body = '';
    foreach ($rows as $r) {
        $sub = ''; foreach (AMB_KINDS as $k => $l) if ($r['by'][$k] > 0) $sub .= '<span title="' . h($l) . '">' . h($l) . ' <b>' . $r['by'][$k] . '</b></span>';
        $body .= '<tr data-name="' . h(mb_strtolower($r['name'])) . '" data-n="' . $r['n'] . '" data-paid="' . $r['paid_c'] . '" data-rest="' . $r['rest_c'] . '" data-saved="' . $r['saved_c'] . '" data-pct="' . max(array_keys($r['bps'])) . '" data-owed="' . $r['owed_c'] . '" data-given="' . $r['given_c'] . '" data-keep="' . $r['keep_c'] . '">'
          . '<th scope="row"><b>' . h($r['name']) . '</b></th>'
          . '<td>' . ($r['codes'] ? '<code>' . h(implode(' · ', $r['codes'])) . '</code>' : '<small>—</small>') . '</td>'
          . '<td class="n"><b>' . $r['n_clients'] . '</b><small>' . ($r['n'] > 0 ? $sub : '') . '</small></td>'
          . '<td class="n">' . h(rs_mad($r['paid_c'])) . '</td>'
          . '<td class="n">' . ($r['rest_c'] > 0 ? '<span class="amb-w">' . h(rs_mad($r['rest_c'])) . '</span>' : '<small>—</small>') . '</td>'
          . '<td class="n">' . h(rs_mad($r['saved_c'])) . '</td>'
          . '<td class="n">' . h(amb_pct($r)) . '</td>'
          . '<td class="n"><b>' . h(rs_mad($r['comm_c'])) . '</b><small>Versé ' . h(rs_mad($r['given_c'])) . '</small></td>'
          . '<td class="n">' . ($r['owed_c'] > 0 ? '<a class="amb-w" href="/ambassadeurs/paiements">' . h(rs_mad($r['owed_c'])) . '</a>' : '<small>0</small>') . '</td>'
          . '<td class="n">' . h(rs_mad($r['keep_c'])) . '</td></tr>';
    }
    $head = '<tr>' . $th('name', 'Ambassadeur', false) . '<th>Code</th>' . $th('n', 'Clients') . $th('paid', 'Payé par les clients') . $th('rest', 'Reste à payer (client)') . $th('saved', 'Économie client') . $th('pct', 'Commission')
          . '<th class="n">Commission gagnée</th>' . $th('owed', 'À verser') . $th('keep', 'Reste pour Sabor Voyage') . '</tr>';
    $foot = $rows ? '<tfoot><tr><th scope="row">Total</th><td></td><td class="n"><b>' . $T['n'] . '</b><small>réservations</small></td><td class="n">' . h(rs_mad($T['paid_c'])) . '</td><td class="n">' . h(rs_mad($T['rest_c'])) . '</td><td class="n">' . h(rs_mad($T['saved_c'])) . '</td><td></td><td class="n">' . h(rs_mad($T['comm_c'])) . '</td><td class="n">' . h(rs_mad($T['owed_c'])) . '</td><td class="n">' . h(rs_mad($T['keep_c'])) . '</td></tr></tfoot>' : '';
    $empty = '<div class="rs-empty"><b>Aucun ambassadeur</b><span>Créez une campagne de codes promo illimitée avec un collaborateur : il apparaîtra ici.</span></div>';
    shell($u, 'amb', 'Ambassadeurs', '<div class="rs"><header class="rs-h"><h1>Ambassadeurs</h1><p>Les collaborateurs qui ont un code promo illimité : clients apportés, argent encaissé et commissions.</p></header>'
      . amb_tabs('') . pr_flash_html()
      . ($rows ? '<div class="amb-wrap"><table class="amb" id="amb"><thead>' . $head . '</thead><tbody>' . $body . '</tbody>' . $foot . '</table></div>
<p class="hint">Seules les réservations payées et réelles comptent (pas les tests, les annulées ni les remboursées). La commission se calcule sur ce que le client a réellement payé, acompte compris. « Reste pour Sabor Voyage » = payé par les clients moins la commission gagnée. Cliquez sur un titre pour trier ; l\'ordre par défaut est alphabétique.</p>' . amb_js() : $empty) . '</div>');
}

function amb_js(): string {
    return '<script>(function(){var t=document.getElementById("amb");if(!t)return;var b=t.tBodies[0],dir={},cur="";
t.querySelectorAll(".amb-s").forEach(function(x){x.addEventListener("click",function(){var k=x.dataset.k;dir[k]=cur===k?-dir[k]:(k==="name"?1:-1);cur=k;
Array.prototype.slice.call(b.rows).sort(function(p,q){var a=p.dataset[k],c=q.dataset[k];var r=k==="name"?a.localeCompare(c):(+a)-(+c);return r*dir[k]||p.dataset.name.localeCompare(q.dataset.name)}).forEach(function(r){b.appendChild(r)});
t.querySelectorAll("th").forEach(function(h){h.removeAttribute("aria-sort")});x.parentNode.setAttribute("aria-sort",dir[k]>0?"ascending":"descending")})})})();</script>';
}

/* ---------- Paiements hebdomadaires ---------- */
function amb_week(string $date): string { $d = new DateTime($date); return $d->format('o') . '-S' . $d->format('W'); }

function amb_pay_post(array $u): never {
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'pay') {
        $name = s_clean($_POST['partner'] ?? '', 80); $amt = (int)round((float)str_replace(',', '.', (string)($_POST['amount'] ?? '0')) * 100);
        $note = s_clean($_POST['note'] ?? '', 160); $day = (string)($_POST['day'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) $day = today_ma();
        [$rows] = amb_report(); $row = null; foreach ($rows as $r) if ($r['name'] === $name) $row = $r;
        if (!$row) pr_redirect('/ambassadeurs/paiements', null, 'Ambassadeur introuvable.');
        if ($amt <= 0) pr_redirect('/ambassadeurs/paiements', null, 'Indiquez un montant.');
        if ($amt > $row['owed_c']) pr_redirect('/ambassadeurs/paiements', null, 'Le montant dépasse ce qui reste à verser (' . rs_mad($row['owed_c']) . ').');
        q('INSERT INTO amb_payouts (partner, amount_c, paid_on, note, created_by, created_at) VALUES (?,?,?,?,?,?)', [$name, $amt, $day, $note, $u['username'], now_utc()]);
        audit('ambassadeur_verse', $u, 'promo', $name, rs_mad($amt) . ' versés à ' . $name . ' (' . $day . ')');
        pr_redirect('/ambassadeurs/paiements', 'Versement enregistré : ' . rs_mad($amt) . ' pour ' . $name . '.');
    }
    if ($do === 'undo') {
        $id = (int)($_POST['id'] ?? 0); $p = q('SELECT * FROM amb_payouts WHERE id=?', [$id])->fetch();
        if ($p) { q('DELETE FROM amb_payouts WHERE id=?', [$id]); audit('ambassadeur_verse_annule', $u, 'promo', (string)$p['partner'], 'Versement annulé : ' . rs_mad((int)$p['amount_c']) . ' (' . $p['paid_on'] . ')'); }
        pr_redirect('/ambassadeurs/paiements', 'Versement annulé.');
    }
    pr_redirect('/ambassadeurs/paiements');
}

function amb_pay_page(array $u, bool $edit): never {
    [$rows] = amb_report(); $due = ''; $n = 0;
    foreach ($rows as $r) {
        if ($r['owed_c'] <= 0) continue; $n++;
        $due .= '<li class="amb-p"><div><b>' . h($r['name']) . '</b><small>Commission gagnée ' . h(rs_mad($r['comm_c'])) . ' · déjà versé ' . h(rs_mad($r['given_c'])) . '</small></div><div class="amb-amt">' . h(rs_mad($r['owed_c'])) . '</div>'
          . ($edit ? pr_form('/ambassadeurs/paiements', '<input type="hidden" name="do" value="pay"><input type="hidden" name="partner" value="' . h($r['name']) . '">'
              . '<label>Montant (MAD)<input name="amount" inputmode="decimal" value="' . h(rtrim(rtrim(number_format($r['owed_c'] / 100, 2, '.', ''), '0'), '.')) . '"></label>'
              . '<label>Date<input type="date" name="day" value="' . h(today_ma()) . '"></label>'
              . '<label>Note<input name="note" maxlength="160" placeholder="Virement, espèces…"></label><button class="sv-btn">Marquer comme versé</button>', 'Enregistrer ce versement ?') : '') . '</li>';
    }
    $hist = '';
    foreach (q('SELECT * FROM amb_payouts ORDER BY paid_on DESC, id DESC LIMIT 100')->fetchAll() as $p) {
        $hist .= '<tr><td>' . h($p['paid_on']) . '<small>' . h(amb_week($p['paid_on'])) . '</small></td><th scope="row">' . h($p['partner']) . '</th><td class="n"><b>' . h(rs_mad((int)$p['amount_c'])) . '</b></td><td>' . h($p['note']) . '</td>'
          . '<td>' . ($edit ? pr_form('/ambassadeurs/paiements', '<input type="hidden" name="do" value="undo"><input type="hidden" name="id" value="' . (int)$p['id'] . '"><button class="sv-btn ghost danger-o">Annuler</button>', 'Annuler ce versement ?') : '') . '</td></tr>';
    }
    shell($u, 'amb', 'Paiements hebdomadaires', '<div class="rs"><p class="pr-back"><a href="/ambassadeurs">← Ambassadeurs</a></p><header class="rs-h"><h1>Paiements hebdomadaires</h1><p>Ce qu\'il reste à verser à chaque ambassadeur. Une fois le virement fait, marquez-le comme versé : le tableau se met à jour.</p></header>'
      . amb_tabs('paiements') . pr_flash_html()
      . '<h2 class="pr-h">À verser</h2>' . ($due ? '<ul class="amb-pl">' . $due . '</ul>' : '<div class="rs-empty"><b>Rien à verser</b><span>Tous les ambassadeurs sont à jour.</span></div>')
      . '<h2 class="pr-h">Déjà versé</h2>' . ($hist ? '<div class="amb-wrap"><table class="amb"><thead><tr><th>Date</th><th>Ambassadeur</th><th class="n">Montant</th><th>Note</th><th></th></tr></thead><tbody>' . $hist . '</tbody></table></div>' : '<p class="hint">Aucun versement pour le moment.</p>')
      . '</div>' . rs_js());
}
