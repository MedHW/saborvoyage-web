<?php
declare(strict_types=1);
/* Paginas del admin: lista de reservas y pagos, detalle, acciones, exportacion CSV, pagina de pago de pruebas. */

function resa_filters(): array {
    $f = ['q' => trim((string)($_GET['q'] ?? '')), 's' => (string)($_GET['s'] ?? ''), 'k' => (string)($_GET['k'] ?? ''), 'from' => (string)($_GET['from'] ?? ''), 'to' => (string)($_GET['to'] ?? ''), 'test' => !empty($_GET['test'])];
    $w = []; $p = [];
    if ($f['q'] !== '') { $w[] = '(ref LIKE ? OR code LIKE ? OR customer_name LIKE ? OR email LIKE ? OR phone LIKE ? OR item_label LIKE ?)'; $l = '%' . str_replace(['%', '_'], ['\%', '\_'], $f['q']) . '%'; array_push($p, $l, $l, $l, $l, $l, $l); }
    if (isset(B_KIND[$f['k']])) { $w[] = 'kind=?'; $p[] = $f['k']; }
    $exp = gmdate('Y-m-d H:i:s', time() - 60 * (int)pay_cfg()['expire_minutes']);
    if ($f['s'] === 'expired') { $w[] = "status='pending' AND created_at<?"; $p[] = $exp; }
    elseif ($f['s'] === 'pending') { $w[] = "status='pending' AND created_at>=?"; $p[] = $exp; }
    elseif ($f['s'] === 'balance') { $w[] = "status='paid' AND paid_c<total_c AND balance_paid_at IS NULL"; }
    elseif (isset(B_STATUS[$f['s']])) { $w[] = 'status=?'; $p[] = $f['s']; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['from'])) { $w[] = 'created_at>=?'; $p[] = $f['from'] . ' 00:00:00'; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['to'])) { $w[] = 'created_at<=?'; $p[] = $f['to'] . ' 23:59:59'; }
    if (!$f['test']) $w[] = "gateway<>'sandbox'";
    return [$f, $w ? ' WHERE ' . implode(' AND ', $w) : '', $p];
}
function badge(array $b): string {
    $st = booking_view_status($b);
    $lbl = B_STATUS[$st] ?? $st;
    if ($st === 'paid' && (int)$b['paid_c'] < (int)$b['total_c']) $lbl = $b['balance_paid_at'] ? 'Payée (solde encaissé)' : 'Acompte payé';
    elseif ($st === 'paid' && $b['balance_paid_at']) $lbl = 'Payée';
    $chk = !empty($b['d']['alerts']) || stripos((string)$b['note'], 'DOUBLE') !== false || stripos((string)$b['note'], 'ANOMALIE') !== false || stripos((string)$b['note'], 'CONFLIT') !== false;
    return '<span class="bd bd-' . h($st) . '">' . h($lbl) . '</span>' . ($chk ? ' <span class="bd bd-failed">À VÉRIFIER</span>' : '') . ($b['gateway'] === 'sandbox' ? ' <span class="bd bd-test">TEST</span>' : '');
}
function balance_c(array $b): int { return $b['status'] === 'paid' && !$b['balance_paid_at'] ? max(0, (int)$b['total_c'] - (int)$b['paid_c']) : 0; }

function fr_day(string $d, bool $year = true): string {
    static $M = ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $d, $m)) return $d;
    return (int)$m[3] . ' ' . $M[(int)$m[2]] . ($year ? ' ' . $m[1] : '');
}
function resa_list(array $u): never {
    [$f, $W, $P] = resa_filters();
    $per = 50; $pg = max(1, (int)($_GET['p'] ?? 1));
    $tot = (int)q("SELECT COUNT(*) c FROM bookings$W", $P)->fetch()['c'];
    $rs = db()->prepare("SELECT * FROM bookings$W ORDER BY id DESC LIMIT $per OFFSET " . ($pg - 1) * $per); $rs->execute($P);
    $rows = '';
    foreach ($rs->fetchAll() as $b) {
        $b['d'] = json_decode((string)$b['details'], true) ?: [];
        $when = $b['starts_on'] !== '' ? fr_day($b['starts_on'], $b['ends_on'] === $b['starts_on']) . ($b['ends_on'] !== $b['starts_on'] ? ' → ' . fr_day($b['ends_on']) : '') : '—';
        $paid = (int)$b['paid_c']; $bal = balance_c($b);
        $money = '<b>' . h(money((int)$b['total_c'])) . '</b>'
          . ($paid > 0 && $paid < (int)$b['total_c'] ? '<small>payé ' . h(money($paid)) . '</small>' : '')
          . ($bal ? '<small class="due">solde à encaisser ' . h(money($bal)) . '</small>' : '');
        $rows .= '<tr><td data-l="Réservation"><a class="rf" href="/reservations/' . h($b['ref']) . '">' . h($b['ref']) . '</a><small>' . h(fr_day($b['created_at'])) . (!empty($b['code']) ? ' · ' . h($b['code']) : '') . '</small></td>'
          . '<td data-l="Client"><b>' . h($b['customer_name']) . '</b><small>' . h($b['phone']) . '</small></td>'
          . '<td data-l="Service">' . h(B_KIND[$b['kind']] ?? $b['kind']) . '<small>' . h($b['item_label']) . '</small></td>'
          . '<td data-l="Date">' . h($when) . '</td>'
          . '<td class="num" data-l="Montant">' . $money . '</td>'
          . '<td data-l="État">' . badge($b) . '</td></tr>';
    }
    $T = q("SELECT COALESCE(SUM(paid_c),0) paid, COALESCE(SUM(refunded_c),0) refd, COALESCE(SUM(CASE WHEN status='paid' AND balance_paid_at IS NULL THEN total_c-paid_c ELSE 0 END),0) bal, COALESCE(SUM(CASE WHEN status='paid' THEN 1 ELSE 0 END),0) np FROM bookings$W", $P)->fetch();
    $qs = http_build_query(array_filter(['q' => $f['q'], 's' => $f['s'], 'k' => $f['k'], 'from' => $f['from'], 'to' => $f['to'], 'test' => $f['test'] ? 1 : '']));
    $opt = fn(array $o, string $cur, string $all) => '<option value="">' . $all . '</option>' . implode('', array_map(fn($k, $v) => '<option value="' . h((string)$k) . '"' . ($cur === (string)$k ? ' selected' : '') . '>' . h($v) . '</option>', array_keys($o), $o));
    $gw = pay_cfg()['gateway'];
    $banner = $gw === 'none' ? '<p class="sv-err">Le paiement en ligne est <b>fermé</b> : le site n\'accepte aucune réservation payante. Voir LISEZMOI.md pour l\'ouvrir.</p>'
      : ($gw === 'sandbox' ? '<p class="sv-warn"><b>Mode TEST</b> : paiement simulé, aucun argent réel. Les réservations de test sont masquées, sauf si vous ouvrez « Plus de filtres » et cochez « Afficher les tests ».</p>' : '');
    $more = $f['from'] !== '' || $f['to'] !== '' || $f['test'];
    $filtered = $qs !== '';
    shell($u, 'resa', 'Réservations', '<h1>Réservations</h1>' . $banner
      . '<div class="kp"><div><small>Encaissé en ligne</small><b>' . h(money((int)$T['paid'])) . '</b></div><div><small>À encaisser sur place</small><b>' . h(money((int)$T['bal'])) . '</b></div><div><small>Remboursé</small><b>' . h(money((int)$T['refd'])) . '</b></div><div><small>Réservations payées</small><b>' . (int)$T['np'] . '</b></div></div>'
      . '<form class="flt rsf" method="get"><input type="search" name="q" placeholder="Rechercher : nom, référence, e-mail, téléphone" value="' . h($f['q']) . '" aria-label="Rechercher">'
      . '<select name="s" aria-label="État">' . $opt(B_STATUS + ['balance' => 'Solde à encaisser'], $f['s'], 'Tous les états') . '</select><select name="k" aria-label="Type">' . $opt(B_KIND, $f['k'], 'Tous les types') . '</select>'
      . '<button class="sv-btn">Filtrer</button>' . ($filtered ? '<a class="rs-clear" href="/reservations">Effacer</a>' : '')
      . (can_edit($u) ? '<a class="sv-btn ghost rs-csv" href="/reservations.csv' . ($qs ? '?' . $qs : '') . '">Exporter en CSV</a>' : '')
      . '<details class="rs-more"' . ($more ? ' open' : '') . '><summary>Plus de filtres</summary><div class="rs-dates"><label>Créée du <input type="date" name="from" value="' . h($f['from']) . '"></label><label>au <input type="date" name="to" value="' . h($f['to']) . '"></label><label class="chk"><input type="checkbox" name="test" value="1"' . ($f['test'] ? ' checked' : '') . '> Afficher les tests</label></div></details></form>'
      . '<p class="hint">' . $tot . ' réservation' . ($tot > 1 ? 's' : '') . ($filtered ? ' avec ce filtre' : '') . '. Montants en dirhams (MAD).</p>'
      . '<div class="tw"><table class="lg rs"><thead><tr><th>Réservation</th><th>Client</th><th>Service</th><th>Date</th><th class="num">Montant</th><th>État</th></tr></thead><tbody>' . ($rows ?: '<tr><td colspan="6" class="rs-none">Aucune réservation' . ($filtered ? ' ne correspond à ce filtre.' : ' pour le moment.') . '</td></tr>') . '</tbody></table></div>'
      . '<p class="pg">' . ($pg > 1 ? '<a href="?p=' . ($pg - 1) . '&' . h($qs) . '">← Plus récent</a> ' : '') . ($pg * $per < $tot ? '<a href="?p=' . ($pg + 1) . '&' . h($qs) . '">Plus ancien →</a>' : '') . '</p>');
}

function resa_csv(array $u): never {
    if (!can_edit($u)) { http_response_code(403); shell($u, 'resa', 'Accès refusé', '<h1>Accès refusé</h1><p>L\'export contient les coordonnées de tous les clients : réservé au propriétaire et aux gestionnaires.</p>'); }
    [$f, $W, $P] = resa_filters();
    audit('export_csv', $u, 'booking', '', 'Export des réservations');
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="reservations-' . gmdate('Ymd') . '.csv"'); header('Cache-Control: no-store');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    $safe = fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") ? "'" . $v : $v;
    $put = fn(array $r) => fputcsv($o, array_map($safe, $r), ';');
    $put(['Référence', 'Créée (UTC)', 'Type', 'Service', 'Début', 'Fin', 'Client', 'E-mail', 'Téléphone', 'État', 'Mode', 'Total (devise de la réservation)', 'Payé', 'Solde', 'Remboursé', 'Montant débité', 'Devise débitée', 'Passerelle', 'Transaction', 'Payée le (UTC)', 'Solde encaissé le', 'Note']);
    $rs = db()->prepare("SELECT * FROM bookings$W ORDER BY id DESC"); $rs->execute($P);
    $n = fn(int $c) => number_format($c / 100, 2, ',', '');
    foreach ($rs as $b) $put([$b['ref'], $b['created_at'], B_KIND[$b['kind']] ?? $b['kind'], $b['item_label'], $b['starts_on'], $b['ends_on'], $b['customer_name'], $b['email'], $b['phone'], B_STATUS[booking_view_status($b)] ?? $b['status'], $b['pay_mode'] === 'dep' ? 'Acompte' : 'Total',
        $n((int)$b['total_c']), $n((int)$b['paid_c']), $n(balance_c($b)), $n((int)$b['refunded_c']), $n((int)$b['charge_c']), $b['charge_currency'], $b['gateway'], $b['gw_tx'], (string)$b['paid_at'], (string)$b['balance_paid_at'], (string)$b['note']]);
    exit;
}

function resa_detail(array $u, string $ref): never {
    $b = booking_get($ref);
    if (!$b) { http_response_code(404); shell($u, 'resa', 'Introuvable', '<h1>Réservation introuvable</h1><p><a href="/reservations">← Retour</a></p>'); }
    $msg = ''; $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée.';
        elseif (!can_edit($u)) $err = 'Votre rôle est en lecture seule.';
        else {
            $a = $_POST['do'] ?? '';
            if ($a === 'balance' && $b['status'] === 'paid' && !$b['balance_paid_at'] && (int)$b['paid_c'] < (int)$b['total_c']) {
                q('UPDATE bookings SET balance_paid_at=?, updated_at=? WHERE id=?', [now_utc(), now_utc(), $b['id']]);
                audit('solde_encaisse', $u, 'booking', $ref, money((int)$b['total_c'] - (int)$b['paid_c']) . ' encaissés sur place'); $msg = 'Solde marqué comme encaissé.';
                try { ensure_bureau_schema(); invoice_after_payment(booking_get($ref), 'balance'); $msg .= ' La facture de solde est émise et envoyée au client.'; } catch (Throwable $e) { $msg .= ' (La facture de solde n\'a pas pu être émise : voir Bureaucratie.)'; }
            } elseif ($a === 'cancel' && in_array($b['status'], ['pending', 'failed', 'paid'], true)) {
                q("UPDATE bookings SET status='cancelled', updated_at=? WHERE id=?", [now_utc(), $b['id']]);
                unblock_calendar($b);
                audit('reservation_annulee', $u, 'booking', $ref, $b['status'] === 'paid' ? 'Annulée après paiement : penser au remboursement' : 'Annulée'); $msg = 'Réservation annulée' . ($b['status'] === 'paid' ? ' : pensez à rembourser le client puis à le marquer ici.' : '.') ;
            } elseif ($a === 'refund' && in_array($b['status'], ['paid', 'cancelled'], true) && (int)$b['paid_c'] > 0) {
                q("UPDATE bookings SET status='refunded', refunded_c=paid_c, updated_at=? WHERE id=?", [now_utc(), $b['id']]);
                unblock_calendar($b);
                audit('remboursement_note', $u, 'booking', $ref, money((int)$b['paid_c']) . ' (remboursement effectué dans l\'espace Payzone)'); $msg = 'Remboursement enregistré. Le virement lui-même se fait dans l\'espace Payzone.';
                try { ensure_bureau_schema(); invoice_after_refund(booking_get($ref), $u); $msg .= ' Les avoirs correspondants sont émis.'; } catch (Throwable $e) {}
            } elseif ($a === 'note') {
                q('UPDATE bookings SET note=?, updated_at=? WHERE id=?', [s_clean($_POST['note'] ?? '', 1000), now_utc(), $b['id']]); audit('note', $u, 'booking', $ref, 'Note modifiée'); $msg = 'Note enregistrée.';
            } elseif ($a === 'check' && in_array($b['status'], ['pending', 'failed'], true)) {
                $s0 = $b['status']; try { $s1 = booking_reconcile($b); } catch (Throwable $e) { $s1 = $s0; }
                $msg = $s1 === 'paid' ? 'Payzone confirme le paiement.' : 'Payzone ne confirme pas de paiement pour l\'instant.';
            } else $err = 'Action impossible dans cet état.';
        }
        $b = booking_get($ref);
    }
    $ed = can_edit($u);
    $f = fn(string $do, string $label, string $cls = 'sv-btn ghost', string $conf = '') => '<form method="post" class="inl"' . ($conf ? ' onsubmit="return confirm(\'' . h($conf) . '\')"' : '') . '><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="' . $do . '"><button class="' . $cls . '">' . $label . '</button></form>';
    $acts = '';
    if ($ed) {
        if ($b['status'] === 'paid' && !$b['balance_paid_at'] && (int)$b['paid_c'] < (int)$b['total_c']) $acts .= $f('balance', 'Solde encaissé sur place', 'sv-btn');
        if (in_array($b['status'], ['pending', 'failed'], true)) $acts .= $f('check', 'Vérifier auprès de Payzone');
        if (in_array($b['status'], ['pending', 'failed', 'paid'], true)) $acts .= $f('cancel', 'Annuler la réservation', 'sv-btn danger', 'Annuler cette réservation et libérer les dates ?');
        if (in_array($b['status'], ['paid', 'cancelled'], true) && (int)$b['paid_c'] > 0) $acts .= $f('refund', 'Marquer comme remboursée', 'sv-btn ghost', 'Confirmer que le remboursement a bien été fait dans Payzone ?');
    }
    $rows = ''; foreach (voucher_lines($b) as $l) $rows .= '<tr><th>' . h($l[0]) . '</th><td>' . h($l[1]) . '</td></tr>';
    if (!empty($b['code'])) $rows = '<tr><th>Code</th><td><b>' . h($b['code']) . '</b></td></tr>' . $rows;
    try { ensure_bureau_schema(); $iv = ''; foreach (invoices_of($b) as $i0) $iv .= '<a href="/bureaucratie/facture/' . h($i0['number']) . '">' . h($i0['number']) . '</a> (' . h(fmoney((int)$i0['ttc_c'], $i0['currency'])) . ') '; if ($iv) $rows .= '<tr><th>Factures</th><td>' . $iv . '</td></tr>'; } catch (Throwable $e) {}
    $d = $b['d'];
    if ($b['kind'] === 'transfer') {
        $rows .= '<tr><th>Distance retenue</th><td>' . (int)($d['km'] ?? 0) . ' km (' . ($d['tkind'] === 'city' ? 'tarif ville' : 'tarif aéroport') . ') · <a href="' . h($d['map'] ?? '#') . '" target="_blank" rel="noopener">voir le trajet sur la carte</a><br><small>Départ : ' . h($d['from']['name'] . ' (' . $d['from']['city'] . ', ' . $d['from']['src'] . ')') . ' · Arrivée : ' . h($d['to']['name'] . ' (' . $d['to']['city'] . ', ' . $d['to']['src'] . ')') . '</small></td></tr>';
        foreach ($d['alerts'] ?? [] as $al) $rows .= '<tr><th>À vérifier</th><td class="warnc">' . h($al) . '</td></tr>';
        foreach ($d['notes'] ?? [] as $al) $rows .= '<tr><th>Note</th><td>' . h($al) . '</td></tr>';
    }
    $rows .= '<tr><th>Client</th><td>' . h($b['customer_name']) . '<br><a href="mailto:' . h($b['email']) . '">' . h($b['email']) . '</a> · <a href="tel:' . h(preg_replace('/[^+\d]/', '', $b['phone'])) . '">' . h($b['phone']) . '</a></td></tr>';
    $rows .= '<tr><th>Paiement demandé</th><td>' . ($b['pay_mode'] === 'dep' ? 'Acompte' : 'Totalité') . ' : ' . h(money((int)$b['due_c'])) . ($b['charge_currency'] !== $b['currency'] ? ' (débité ' . h(money((int)$b['charge_c'], $b['charge_currency'])) . ')' : '') . '</td></tr>';
    $rows .= '<tr><th>Passerelle</th><td>' . h($b['gateway']) . ($b['gw_tx'] ? ' · transaction ' . h($b['gw_tx']) : '') . '</td></tr>';
    if ($b['note']) $rows .= '<tr><th>Note</th><td class="warnc">' . nl2br(h($b['note'])) . '</td></tr>';
    $wa = 'https://wa.me/' . preg_replace('/\D/', '', $b['phone']) . '?text=' . rawurlencode(voucher_text($b));
    $ev = '';
    foreach (q("SELECT * FROM audit WHERE kind='booking' AND ref=? ORDER BY id", [$ref])->fetchAll() as $e)
        $ev .= '<li><small>' . h($e['ts']) . ' UTC' . ($e['username'] ? ' · ' . h($e['username']) : ' · automatique') . '</small><b>' . h($e['action']) . '</b>' . ($e['detail'] ? '<span>' . h($e['detail']) . '</span>' : '') . '</li>';
    $pm = '';
    foreach (q('SELECT * FROM payments WHERE booking_id=? ORDER BY id', [$b['id']])->fetchAll() as $p)
        $pm .= '<tr><td>' . h($p['created_at']) . '</td><td>' . h($p['gateway']) . '</td><td>' . h($p['status']) . '</td><td class="num">' . h(money((int)$p['amount_c'], $p['currency'] ?: 'MAD')) . '</td><td>' . h($p['tx']) . '</td></tr>';
    shell($u, 'resa', $ref, '<p><a href="/reservations">← Toutes les réservations</a></p><h1>' . h($ref) . ' ' . badge($b) . '</h1>'
      . ($err ? '<p class="sv-err">' . h($err) . '</p>' : '') . ($msg ? '<p class="sv-ok">' . h($msg) . '</p>' : '')
      . '<div class="sv-card flat"><table class="dt2">' . $rows . '</table></div>'
      . '<div class="acts2">' . $acts . ($b['status'] === 'paid' ? '<a class="sv-btn ghost" href="' . h($wa) . '" target="_blank" rel="noopener">Envoyer le bon par WhatsApp</a>' : '') . '</div>'
      . (!$ed ? '<p class="hint">Rôle lecture seule : vous pouvez consulter mais pas modifier.</p>' : '')
      . ($ed ? '<form method="post" class="sv-card flat"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="note"><label class="sv-f"><span>Note interne</span><textarea name="note" rows="3" maxlength="1000">' . h($b['note']) . '</textarea></label><button class="sv-btn ghost">Enregistrer la note</button></form>' : '')
      . '<h2>Paiements reçus de la passerelle</h2><div class="tw"><table class="lg"><thead><tr><th>Date (UTC)</th><th>Passerelle</th><th>État</th><th>Montant</th><th>Transaction</th></tr></thead><tbody>' . ($pm ?: '<tr><td colspan="5">Aucun retour de la passerelle.</td></tr>') . '</tbody></table></div>'
      . '<h2>Historique</h2><ul class="tl2">' . ($ev ?: '<li>Aucun événement.</li>') . '</ul>');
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
