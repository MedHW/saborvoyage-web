<?php
declare(strict_types=1);
/* Paginas del apartado «Bureaucratie» del admin: Factures, Données fiscales, Codes, E-mails, Destinataires. */

function bu_tabs(string $cur): string {
    global $__bu_user; $gst = (($__bu_user['role'] ?? '') === 'gestion');
    $t = ['factures' => 'Factures', 'fiscal' => 'Facture et société', 'emails' => 'E-mails', 'codes' => 'Codes de réservation', 'destinataires' => 'Destinataires'];
    $o = '<nav class="sub" aria-label="Bureaucratie">';
    foreach ($t as $k => $l) if (!$gst || $k === 'factures') $o .= '<a href="/bureaucratie/' . ($k === 'factures' ? '' : $k) . '"' . ($cur === $k ? ' class="on"' : '') . '>' . h($l) . '</a>';
    return $o . '</nav>';
}
function bu_shell(array $u, string $cur, string $title, string $inner): never { global $__bu_user; $__bu_user = $u; shell($u, 'bureau', $title . ' · Factures et bureaucratie', '<h1>Factures et bureaucratie</h1>' . bu_tabs($cur) . $inner); }
function bu_post(array $u, bool $ownerOnly): ?string {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return null;
    if (!csrf_ok($_POST['csrf'] ?? null)) return 'Session expirée : rechargez la page.';
    if (!can_edit($u) || ($ownerOnly && $u['role'] !== 'owner')) return $ownerOnly ? 'Seul le propriétaire peut modifier cette section.' : 'Votre rôle est en lecture seule.';
    return '';
}
function bu_msgs(string $err, string $msg): string { return ($err ? '<p class="sv-err">' . h($err) . '</p>' : '') . ($msg ? '<p class="sv-ok">' . h($msg) . '</p>' : ''); }
function bu_in(string $label, string $name, string $val, string $extra = '', string $type = 'text', string $hint = ''): string {
    return '<label class="sv-f"><span>' . h($label) . '</span><input name="' . h($name) . '" type="' . $type . '" value="' . h($val) . '" ' . $extra . '>' . ($hint ? '<small class="hint">' . h($hint) . '</small>' : '') . '</label>';
}

function bureau_route(array $u, string $path, string $method): never {
    $sub = trim(substr($path, strlen('/bureaucratie')), '/');
    if ($sub === '' || $sub === 'factures') bu_invoices($u);
    if ($sub === 'factures.csv') bu_csv($u);
    if (preg_match('#^facture/((?:TEST-)?[A-Z]+-\d{4}-\d{3,9})\.pdf$#', $sub, $m)) { $r = invoice_get($m[1]); if (!$r) { http_response_code(404); exit('Introuvable'); } send_pdf(invoice_pdf(invoice_snap($r)), invoice_filename($r), true); }
    if (preg_match('#^facture/((?:TEST-)?[A-Z]+-\d{4}-\d{3,9})$#', $sub, $m)) bu_invoice($u, $m[1]);
    if ($sub === 'fiscal') bu_fiscal($u);
    if ($sub === 'codes') bu_codes($u);
    if ($sub === 'emails') bu_emails($u);
    if ($sub === 'destinataires') bu_recipients($u);
    if ($sub === 'apercu-live') bu_live($u);
    if ($sub === 'apercu-email') bu_mail_preview();
    if ($sub === 'apercu-facture.pdf') { $lang = in_array($_GET['lang'] ?? '', ['fr', 'en', 'es'], true) ? $_GET['lang'] : 'fr'; send_pdf(invoice_pdf(bu_sample($lang)), 'apercu-facture.pdf', true); }
    http_response_code(404); bu_shell($u, '', 'Introuvable', '<p>Page introuvable.</p>');
}

/* ---------- Factures ---------- */
function bu_inv_filters(): array {
    $f = ['q' => trim((string)($_GET['q'] ?? '')), 'from' => (string)($_GET['from'] ?? ''), 'to' => (string)($_GET['to'] ?? ''), 'city' => (string)($_GET['city'] ?? ''), 'item' => (string)($_GET['item'] ?? ''),
          'client' => trim((string)($_GET['client'] ?? '')), 'type' => (string)($_GET['type'] ?? ''), 'kind' => (string)($_GET['kind'] ?? ''), 'test' => !empty($_GET['test'])];
    $w = []; $p = [];
    if ($f['q'] !== '') { $l = '%' . str_replace(['%', '_'], ['\%', '\_'], $f['q']) . '%'; $w[] = '(number LIKE ? OR code LIKE ? OR booking_ref LIKE ?)'; array_push($p, $l, $l, $l); }
    if ($f['client'] !== '') { $l = '%' . str_replace(['%', '_'], ['\%', '\_'], $f['client']) . '%'; $w[] = '(client_name LIKE ? OR client_email LIKE ?)'; array_push($p, $l, $l); }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['from'])) { $w[] = 'issued_date>=?'; $p[] = $f['from']; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['to'])) { $w[] = 'issued_date<=?'; $p[] = $f['to']; }
    if ($f['city'] !== '') { $w[] = 'city=?'; $p[] = $f['city']; }
    if ($f['item'] !== '') { $w[] = 'item_key=?'; $p[] = $f['item']; }
    if (in_array($f['type'], ['FA', 'AV'], true)) { $w[] = 'type=?'; $p[] = $f['type']; }
    if (isset(B_KIND[$f['kind']])) { $w[] = 'kind=?'; $p[] = $f['kind']; }
    if (!$f['test']) $w[] = 'test=0';
    return [$f, $w ? ' WHERE ' . implode(' AND ', $w) : '', $p];
}
function bu_invoices(array $u): never {
    [$f, $W, $P] = bu_inv_filters();
    $per = 50; $pg = max(1, (int)($_GET['p'] ?? 1));
    $tot = (int)q("SELECT COUNT(*) c FROM invoices$W", $P)->fetch()['c'];
    $rs = db()->prepare("SELECT * FROM invoices$W ORDER BY id DESC LIMIT $per OFFSET " . ($pg - 1) * $per); $rs->execute($P);
    $rows = ''; $all = $rs->fetchAll(); $tb = [];
    if ($all) { try { $in = implode(',', array_fill(0, count($all), '?')); foreach (q("SELECT ref FROM bookings WHERE (NOT (" . SV_SQL_REAL . ")) AND ref IN ($in)", array_map(fn($x) => $x['booking_ref'], $all))->fetchAll() as $x) $tb[$x['ref']] = true; } catch (Throwable $e) {} }
    foreach ($all as $r) {
        $rows .= '<tr><td><a href="/bureaucratie/facture/' . h($r['number']) . '"><b>' . h($r['number']) . '</b></a>' . ($r['type'] === 'AV' ? ' <span class="bd bd-cancelled">Avoir</span>' : '') . ($r['test'] ? ' <span class="bd bd-test">TEST</span>' : (!empty($tb[$r['booking_ref']]) ? ' <span class="bd bd-test" title="Réservation de test : facture de la série réelle, à annuler par avoir">RÉSA TEST</span>' : '')) . '<br><small>' . h(fdate($r['issued_date'])) . '</small></td>'
          . '<td><a href="/reservations/' . h($r['booking_ref']) . '">' . h($r['booking_ref']) . '</a><br><small>' . h($r['code']) . '</small></td>'
          . '<td>' . h($r['client_name']) . '<br><small>' . h($r['client_email']) . '</small></td>'
          . '<td>' . h($r['item_label']) . '<br><small>' . h($r['city']) . '</small></td>'
          . '<td class="num">' . h(fmoney((int)$r['ht_c'], $r['currency'])) . '</td><td class="num">' . h(fmoney((int)$r['vat_c'], $r['currency'])) . '</td><td class="num"><b>' . h(fmoney((int)$r['ttc_c'], $r['currency'])) . '</b></td>'
          . '<td><a class="sv-btn ghost" href="/bureaucratie/facture/' . h($r['number']) . '.pdf" target="_blank" rel="noopener">PDF</a></td></tr>';
    }
    $sum = ''; foreach (q("SELECT currency, COUNT(*) n, SUM(ht_c) ht, SUM(vat_c) vat, SUM(tourist_c) tt, SUM(ttc_c) ttc FROM invoices$W GROUP BY currency", $P)->fetchAll() as $s)
        $sum .= '<div><small>' . h($s['currency']) . ' · ' . (int)$s['n'] . ' document(s)</small><b>' . h(fmoney((int)$s['ttc'], $s['currency'])) . '</b><small>HT ' . h(fmoney((int)$s['ht'], $s['currency'])) . ' · TVA ' . h(fmoney((int)$s['vat'], $s['currency'])) . ($s['tt'] ? ' · séjour ' . h(fmoney((int)$s['tt'], $s['currency'])) : '') . '</small></div>';
    $cities = q("SELECT DISTINCT city FROM invoices WHERE city<>'' ORDER BY city")->fetchAll(PDO::FETCH_COLUMN);
    $items = q("SELECT DISTINCT item_key, item_label FROM invoices WHERE item_key<>'' ORDER BY item_label")->fetchAll();
    $sel = fn(string $name, array $opts, string $cur, string $all) => '<select name="' . $name . '"><option value="">' . h($all) . '</option>' . implode('', array_map(fn($k, $v) => '<option value="' . h((string)$k) . '"' . ($cur === (string)$k ? ' selected' : '') . '>' . h($v) . '</option>', array_keys($opts), $opts)) . '</select>';
    $qs = http_build_query(array_filter(['q' => $f['q'], 'from' => $f['from'], 'to' => $f['to'], 'city' => $f['city'], 'item' => $f['item'], 'client' => $f['client'], 'type' => $f['type'], 'kind' => $f['kind'], 'test' => $f['test'] ? 1 : '']));
    $miss = fiscal_missing(); $gaps = inv_gaps();
    $warn = ($miss && ($u['role'] ?? '') !== 'gestion' ? '<p class="sv-warn"><b>Données fiscales incomplètes</b> : ' . h(implode(', ', $miss)) . '. Les factures s\'émettent quand même, mais ces mentions seront absentes. <a href="/bureaucratie/fiscal">Compléter</a></p>' : '')
          . ($gaps ? '<p class="sv-err">Trou dans la numérotation : ' . h(implode(', ', $gaps)) . '. Contactez le support technique.</p>' : '');
    bu_shell($u, 'factures', 'Factures', $warn . '<div class="kp">' . ($sum ?: '<div><small>Aucun document</small><b>—</b></div>') . '</div>'
      . '<form class="flt" method="get"><input name="q" placeholder="N° de facture, code, référence" value="' . h($f['q']) . '"><input name="client" placeholder="Client (nom ou e-mail)" value="' . h($f['client']) . '">'
      . '<input type="date" name="from" value="' . h($f['from']) . '" aria-label="Du"><input type="date" name="to" value="' . h($f['to']) . '" aria-label="Au">'
      . $sel('city', array_combine($cities, $cities) ?: [], $f['city'], 'Toutes les villes') . $sel('item', array_column($items, 'item_label', 'item_key'), $f['item'], 'Tous les logements / services')
      . $sel('kind', B_KIND, $f['kind'], 'Tous les types') . $sel('type', ['FA' => 'Factures', 'AV' => 'Avoirs'], $f['type'], 'Factures et avoirs')
      . '<label class="chk"><input type="checkbox" name="test" value="1"' . ($f['test'] ? ' checked' : '') . '> Afficher les tests</label><button class="sv-btn ghost">Filtrer</button> '
      . (can_edit($u) && ($u['role'] ?? '') !== 'gestion' ? '<a class="sv-btn ghost" href="/bureaucratie/factures.csv' . ($qs ? '?' . $qs : '') . '">Exporter CSV</a>' : '') . '</form>'
      . '<p class="hint">' . $tot . ' document(s). Les totaux portent sur le filtre en cours. Une facture émise ne se modifie jamais : on la corrige par un avoir.</p>'
      . '<div class="tw"><table class="lg"><thead><tr><th>Document</th><th>Réservation</th><th>Client</th><th>Service</th><th class="num">HT</th><th class="num">TVA</th><th class="num">TTC</th><th></th></tr></thead><tbody>' . ($rows ?: '<tr><td colspan="8" class="mute">Aucune facture.</td></tr>') . '</tbody></table></div>'
      . '<p class="pg">' . ($pg > 1 ? '<a href="?p=' . ($pg - 1) . '&' . h($qs) . '">← Plus récent</a> ' : '') . ($pg * $per < $tot ? '<a href="?p=' . ($pg + 1) . '&' . h($qs) . '">Plus ancien →</a>' : '') . '</p>');
}
function bu_csv(array $u): never {
    if (!can_edit($u)) { http_response_code(403); bu_shell($u, 'factures', 'Accès refusé', '<p>L\'export contient les coordonnées des clients : réservé au propriétaire et aux gestionnaires.</p>'); }
    [$f, $W, $P] = bu_inv_filters();
    audit('export_csv', $u, 'invoice', '', 'Export des factures');
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="factures-' . gmdate('Ymd') . '.csv"'); header('Cache-Control: no-store');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    $safe = fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") ? "'" . $v : $v;
    $put = fn(array $r) => fputcsv($o, array_map($safe, $r), ';');
    $put(['Numéro', 'Type', 'Date', 'Code réservation', 'Référence', 'Client', 'E-mail', 'Ville', 'Service', 'Devise', 'Total HT', 'TVA', 'Taxe de séjour', 'Total TTC', 'Avoir sur', 'Test']);
    $n = fn(int $c) => number_format($c / 100, 2, ',', '');
    $rs = db()->prepare("SELECT * FROM invoices$W ORDER BY issued_date, id"); $rs->execute($P);
    foreach ($rs as $r) $put([$r['number'], $r['type'] === 'AV' ? 'Avoir' : 'Facture', $r['issued_date'], $r['code'], $r['booking_ref'], $r['client_name'], $r['client_email'], $r['city'], $r['item_label'], $r['currency'], $n((int)$r['ht_c']), $n((int)$r['vat_c']), $n((int)$r['tourist_c']), $n((int)$r['ttc_c']), (string)$r['credit_of'], $r['test'] ? 'oui' : '']);
    exit;
}
function bu_invoice(array $u, string $num): never {
    $r = invoice_get($num);
    if (!$r) { http_response_code(404); bu_shell($u, 'factures', 'Introuvable', '<p>Document introuvable. <a href="/bureaucratie">← Retour</a></p>'); }
    $err = ''; $msg = '';
    if (($g = bu_post($u, false)) !== null) {
        if ($g !== '') $err = $g;
        else try {
            $b = booking_get($r['booking_ref']);
            if (($_POST['do'] ?? '') === 'resend' && $b) {
                if (invoice_mail_customer($b, $r, false)) { audit('facture_renvoyee', $u, 'invoice', $num, $r['client_email']); $msg = 'Document renvoyé à ' . $r['client_email'] . '.'; } else $err = 'Envoi impossible : ' . mail_error();
            } elseif (($_POST['do'] ?? '') === 'credit') {
                $amt = (int)round((float)str_replace([' ', ','], ['', '.'], (string)($_POST['amount'] ?? '0')) * 100);
                $reason = trim((string)($_POST['reason'] ?? ''));
                if (mb_strlen($reason) < 3) throw new BookingError('Indiquez le motif de l\'avoir.');
                $av = invoice_credit($r, $amt, $reason);
                audit('avoir_emis', $u, 'invoice', $av['number'], $num . ' · ' . $reason);
                if (!empty($_POST['mail']) && $b) { invoice_mail_customer(booking_get($b['ref']), $av, false); invoice_mail_team($b, $av); }
                header('Location: /bureaucratie/facture/' . $av['number']); exit;
            }
        } catch (BookingError $e) { $err = $e->getMessage(); } catch (Throwable $e) { $err = 'Erreur : ' . $e->getMessage(); }
        $r = invoice_get($num);
    }
    $s = invoice_snap($r); $t = $s['totals']; $cur = $r['currency'];
    $rows = [['Numéro', h($r['number'] . ($r['type'] === 'AV' ? ' (avoir sur ' . ($r['credit_of'] ?? '') . ')' : ''))], ['Date', h(fdate($r['issued_date']))], ['Réservation', '<a href="/reservations/' . h($r['booking_ref']) . '">' . h($r['booking_ref']) . '</a> · ' . h($r['code'])],
             ['Client', h($r['client_name']) . '<br><a href="mailto:' . h($r['client_email']) . '">' . h($r['client_email']) . '</a>'], ['Service', h($r['item_label']) . ' · ' . h($r['city'])],
             ['Total HT', h(fmoney((int)$t['ht_c'], $cur))], ['TVA', h(fmoney((int)$t['vat_c'], $cur))], ['Taxe de séjour', h(fmoney((int)$t['tourist_c'], $cur))], ['Total TTC', '<b>' . h(fmoney((int)$t['ttc_c'], $cur)) . '</b>'],
             ['Envoyée au client', $r['mailed_at'] ? h($r['mailed_at']) . ' UTC' : 'pas encore'], ['Empreinte', invoice_check($r) ? '<span class="bd bd-paid">intacte</span> <small>' . h(substr($r['sha'], 0, 16)) . '…</small>' : '<span class="bd bd-failed">ALTÉRÉE</span>']];
    if (!empty($s['reason'])) $rows[] = ['Motif', h($s['reason'])];
    $tb = ''; foreach ($rows as $x) $tb .= '<tr><th>' . h($x[0]) . '</th><td>' . $x[1] . '</td></tr>';
    $cr = ''; foreach (q('SELECT number, ttc_c, issued_date FROM invoices WHERE credit_of=? ORDER BY id', [$num])->fetchAll() as $c) $cr .= '<li><a href="/bureaucratie/facture/' . h($c['number']) . '">' . h($c['number']) . '</a> · ' . h(fdate($c['issued_date'])) . ' · ' . h(fmoney((int)$c['ttc_c'], $cur)) . '</li>';
    $left = $r['type'] === 'FA' ? (int)$r['ttc_c'] - invoice_credited($r['number']) : 0;
    $f = can_edit_money($u) ? '<form method="post" class="inl"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="resend"><button class="sv-btn ghost">Renvoyer au client</button></form>' : '';
    $cf = ($r['type'] === 'FA' && $left > 0 && can_edit_money($u)) ? '<form method="post" class="sv-card flat" onsubmit="return confirm(\'Émettre cet avoir ? Il est définitif et ne pourra pas être modifié.\')"><h2>Émettre un avoir</h2><p class="hint">Reste à créditer : ' . h(fmoney($left, $cur)) . '. Un avoir annule tout ou partie de la facture ; il est numéroté et définitif.</p><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="credit">'
        . bu_in('Montant TTC à créditer (vide = tout)', 'amount', '', 'inputmode="decimal" placeholder="' . h(number_format($left / 100, 2, ',', '')) . '"') . bu_in('Motif', 'reason', '', 'required maxlength="300"')
        . '<label class="chk"><input type="checkbox" name="mail" value="1" checked> Envoyer l\'avoir au client</label><button class="sv-btn danger">Émettre l\'avoir</button></form>' : '';
    bu_shell($u, 'factures', $num, '<p><a href="/bureaucratie">← Toutes les factures</a></p><h2>' . h($r['number']) . ($r['test'] ? ' <span class="bd bd-test">TEST</span>' : '') . '</h2>' . bu_msgs($err, $msg)
      . '<div class="sv-card flat"><table class="dt2">' . $tb . '</table></div><div class="acts2"><a class="sv-btn" href="/bureaucratie/facture/' . h($num) . '.pdf" target="_blank" rel="noopener">Télécharger le PDF</a>' . $f . '</div>'
      . ($cr ? '<h2>Avoirs liés</h2><ul>' . $cr . '</ul>' : '') . $cf);
}

/* ---------- Codigos ---------- */
function bu_codes(array $u): never {
    $err = ''; $msg = ''; $C = bureau_get('codes');
    if (($g = bu_post($u, true)) !== null) {
        if ($g !== '') $err = $g;
        else {
            $cl = fn($v, $n = 4) => substr(ascii_up((string)$v), 0, $n);
            $new = $C; $bad = '';
            $new['prefix'] = $cl($_POST['prefix'] ?? 'SV', 4) ?: 'SV';
            $new['basis'] = ($_POST['basis'] ?? '') === 'booking' ? 'booking' : 'service';
            $types = []; foreach (['acc', 'exc', 'transfer', 'chauf', 'rent'] as $k) $types[$k] = $cl($_POST['type'][$k] ?? '', 1);
            if (in_array('', $types, true) || count(array_unique($types)) < 4) $bad = 'Les quatre types (logement, excursion, transfert, chauffeur privé) doivent avoir une lettre différente.';
            $new['types'] = $types;
            $cities = []; foreach ((array)($_POST['city_n'] ?? []) as $i => $n) { $n = trim((string)$n); $c = $cl($_POST['city_c'][$i] ?? '', 2); if ($n !== '' && $c !== '') $cities[$n] = $c; }
            if (count(array_unique($cities)) < count($cities)) $bad = 'Deux villes ont le même code.';
            $new['cities'] = $cities;
            $items = []; foreach ((array)($_POST['item_k'] ?? []) as $i => $k) { $c = $cl($_POST['item_c'][$i] ?? '', 4); $k = (string)$k; if ($k === '' || $c === '') continue; $items[$k] = ['code' => $c, 'name' => mb_substr(trim((string)($_POST['item_n'][$i] ?? '')), 0, 120), 'city' => mb_substr(trim((string)($_POST['item_t'][$i] ?? '')), 0, 60)]; }
            if (count(array_unique(array_column($items, 'code'))) < count($items)) $bad = 'Deux services ont le même code.';
            $new['items'] = $items;
            $yrs = []; foreach ((array)($_POST['year_n'] ?? []) as $i => $y) { $y = trim((string)$y); $c = $cl($_POST['year_c'][$i] ?? '', 2); if (preg_match('/^20\d\d$/', $y) && $c !== '') $yrs[$y] = $c; }
            $new['years'] = $yrs;
            $mos = []; foreach ((array)($_POST['month_c'] ?? []) as $m => $c) { $c = $cl($c, 2); if ($c !== '' && (int)$m >= 1 && (int)$m <= 12) $mos[(string)(int)$m] = $c; }
            $new['months'] = $mos;
            if ($bad) $err = $bad;
            else { bureau_put('codes', $new, $u['username']); audit('bureau_codes', $u, 'bureau', 'codes', 'Tables de correspondance modifiées'); $msg = 'Enregistré. Les codes déjà attribués ne changent jamais : seules les nouvelles réservations utilisent ces tables.'; $C = bureau_get('codes'); }
        }
    }
    $ro = $u['role'] !== 'owner' ? ' disabled' : '';
    $cityRows = ''; $i = 0; foreach (array_merge($C['cities'], ['' => '']) as $n => $c) { $cityRows .= '<tr><td><input name="city_n[' . $i . ']" value="' . h((string)$n) . '" placeholder="Nouvelle ville"' . $ro . '></td><td><input name="city_c[' . $i . ']" value="' . h((string)$c) . '" maxlength="2" size="3"' . $ro . '></td></tr>'; $i++; }
    $itemRows = ''; $i = 0; foreach ($C['items'] as $k => $it) { $itemRows .= '<tr><td><input type="hidden" name="item_k[' . $i . ']" value="' . h($k) . '"><small>' . h($k) . '</small></td><td><input name="item_n[' . $i . ']" value="' . h((string)($it['name'] ?? '')) . '"' . $ro . '></td><td><input name="item_t[' . $i . ']" value="' . h((string)($it['city'] ?? '')) . '"' . $ro . '></td><td><input name="item_c[' . $i . ']" value="' . h($it['code']) . '" maxlength="4" size="5"' . $ro . '></td></tr>'; $i++; }
    $yrRows = ''; $i = 0; foreach (array_merge($C['years'], ['' => '']) as $y => $c) { $yrRows .= '<tr><td><input name="year_n[' . $i . ']" value="' . h((string)$y) . '" placeholder="Année, ex. 2027" maxlength="4" size="6"' . $ro . '></td><td><input name="year_c[' . $i . ']" value="' . h((string)$c) . '" maxlength="2" size="3"' . $ro . '></td></tr>'; $i++; }
    $moRows = ''; for ($m = 1; $m <= 12; $m++) $moRows .= '<tr><td>' . sprintf('%02d', $m) . '</td><td><input name="month_c[' . $m . ']" value="' . h((string)($C['months'][(string)$m] ?? '')) . '" maxlength="2" size="3" placeholder="' . sprintf('%02d', $m) . '"' . $ro . '></td></tr>';
    $ty = ''; foreach (['acc' => 'Logement', 'exc' => 'Excursion', 'transfer' => 'Transfert', 'chauf' => 'Chauffeur privé', 'rent' => 'Location de voiture'] as $k => $l) $ty .= '<label class="sv-f"><span>' . $l . '</span><input name="type[' . $k . ']" value="' . h($C['types'][$k] ?? ($k === 'rent' ? 'V' : 'C')) . '" maxlength="1" size="2"' . $ro . '></label>';
    $explain = ''; $look = trim((string)($_GET['code'] ?? ''));
    if ($look !== '') { $bk = q('SELECT ref, customer_name FROM bookings WHERE code=?', [$look])->fetch(); $ex = code_explain($look);
        $explain = '<div class="sv-card flat"><b>' . h($look) . '</b>' . ($bk ? '<br>Réservation <a href="/reservations/' . h($bk['ref']) . '">' . h($bk['ref']) . '</a> · ' . h($bk['customer_name']) : '<br><small>Aucune réservation avec ce code.</small>') . ($ex ? '<ul>' . implode('', array_map(fn($k, $v) => '<li>' . h($k) . ' : ' . h((string)$v) . '</li>', array_keys($ex), $ex)) . '</ul>' : '') . '</div>'; }
    $sample = $C['prefix'] . '-' . $C['types']['acc'] . (array_values($C['cities'])[0] ?? 'MR') . '-' . (array_values($C['items'])[0]['code'] ?? 'MAJ1') . '-' . code_date_part(today_ma(), $C) . '-001';
    bu_shell($u, 'codes', 'Codes de réservation', bu_msgs($err, $msg)
      . '<p class="hint">Chaque réservation reçoit un code comme une plaque d\'immatriculation, par exemple <b>' . h($sample) . '</b> : <b>préfixe - type + ville - service - date - numéro du jour</b>. Il figure sur la facture, les e-mails et l\'administration, et permet de tout retrouver des années plus tard. Le code est <b>figé</b> à la réservation : modifier ces tables ne change jamais les anciens codes.</p>'
      . '<form class="flt" method="get"><input name="code" placeholder="Retrouver : collez un code" value="' . h($look) . '"><button class="sv-btn ghost">Décoder</button></form>' . $explain
      . '<form method="post" class="sv-card flat wide"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><h2>Format</h2>' . bu_in('Préfixe', 'prefix', $C['prefix'], 'maxlength="4"' . $ro)
      . '<label class="sv-f"><span>Date du code</span><select name="basis"' . $ro . '><option value="service"' . ($C['basis'] === 'service' ? ' selected' : '') . '>Date du séjour / du service</option><option value="booking"' . ($C['basis'] === 'booking' ? ' selected' : '') . '>Date de la réservation</option></select></label>'
      . '<h2>Type de service</h2><div class="g3">' . $ty . '</div>'
      . '<h2>Villes</h2><table class="lg"><thead><tr><th>Ville</th><th>Code (2 car.)</th></tr></thead><tbody>' . $cityRows . '</tbody></table>'
      . '<h2>Logements, excursions et transferts</h2><p class="hint">Les nouveaux services apparaissent ici dès leur première réservation, avec un code proposé que vous pouvez changer.</p><div class="tw"><table class="lg"><thead><tr><th>Clé</th><th>Nom</th><th>Ville</th><th>Code</th></tr></thead><tbody>' . ($itemRows ?: '<tr><td colspan="4">Pas encore de réservation.</td></tr>') . '</tbody></table></div>'
      . '<h2>Année</h2><p class="hint">Par défaut, les deux derniers chiffres (2027 → 27). Vous pouvez imposer un autre code.</p><table class="lg"><tbody>' . $yrRows . '</tbody></table>'
      . '<h2>Mois</h2><p class="hint">Par défaut 01 à 12. Vous pouvez remplacer par des lettres (A à L, par exemple).</p><table class="lg"><tbody>' . $moRows . '</tbody></table>'
      . ($u['role'] === 'owner' ? '<button class="sv-btn">Enregistrer</button>' : '<p class="hint">Lecture seule : seul le propriétaire modifie cette section.</p>') . '</form>');
}

/* ---------- Destinatarios ---------- */
function bu_recipients(array $u): never {
    $err = ''; $msg = ''; $users = team_users(); $R = bureau_get('recipients');
    if (($g = bu_post($u, false)) !== null) {
        if ($g !== '') $err = $g;
        elseif (($_POST['do'] ?? '') === 'company') {
            $e = trim((string)($_POST['company_mail'] ?? ''));
            if ($u['role'] !== 'owner') $err = 'Seul le propriétaire modifie l\'e-mail de la société.';
            elseif (!filter_var($e, FILTER_VALIDATE_EMAIL) || strlen($e) > 160) $err = 'Adresse e-mail invalide.';
            else { bureau_put('recipients', ['scopes' => $R['scopes'] ?? [], 'company_mail' => $e], $u['username']); audit('bureau_destinataires', $u, 'bureau', 'destinataires', 'E-mail de la société : ' . $e); $msg = 'E-mail de la société enregistré.'; $R = bureau_get('recipients'); }
        }
        elseif (($_POST['do'] ?? '') === 'emails') {
            if ($u['role'] !== 'owner') $err = 'Seul le propriétaire modifie les adresses de l\'équipe.';
            else { foreach ($users as $x) { $e = trim((string)($_POST['email'][$x['id']] ?? '')); if ($e !== '' && !filter_var($e, FILTER_VALIDATE_EMAIL)) { $err = 'Adresse invalide pour ' . $x['username'] . '.'; break; } }
                if (!$err) { foreach ($users as $x) q('UPDATE users SET email=? WHERE id=?', [mb_substr(trim((string)($_POST['email'][$x['id']] ?? '')), 0, 160), $x['id']]); audit('bureau_equipe_emails', $u, 'bureau', 'destinataires', 'Adresses de l\'équipe modifiées'); $msg = 'Adresses enregistrées.'; $users = team_users(); } }
        } else {
            $valid = array_map('intval', array_column($users, 'id')); $sc = [];
            foreach ((array)($_POST['r'] ?? []) as $r) {
                $k = (string)($r['key'] ?? ''); if ($k === '' || (empty($r['custom']) && $k !== '*')) continue;
                foreach (array_keys(BUREAU_EVENTS) as $ev) $sc[$k][$ev] = array_values(array_intersect(array_map('intval', (array)($r['ev'][$ev] ?? [])), $valid));
            }
            $R['scopes'] = $sc; bureau_put('recipients', ['scopes' => $sc, 'company_mail' => company_mail()], $u['username']); audit('bureau_destinataires', $u, 'bureau', 'destinataires', 'Destinataires modifiés'); $msg = 'Destinataires enregistrés.'; $R = bureau_get('recipients');
        }
    }
    $scopes = ['*' => 'Par défaut (tout ce qui n\'est pas précisé ci-dessous)', 'k:transfer' => 'Tous les transferts', 'transfer:air' => 'Transferts aéroport', 'transfer:city' => 'Transferts ville', 'k:acc' => 'Tous les logements', 'k:exc' => 'Toutes les excursions'];
    $d = doc_all();
    foreach ($d['acc'] as $r) foreach ($r['units'] ?? [] as $un) $scopes['acc:' . $r['id'] . '--' . ($un['id'] ?? '')] = 'Logement : ' . $r['name'] . ' · ' . $un['n'];
    foreach ($d['exc'] as $e) $scopes['exc:' . $e['id']] = 'Excursion : ' . $e['n'];
    $ro = can_edit($u) ? '' : ' disabled'; $i = 0; $blocks = '';
    foreach ($scopes as $key => $label) {
        $cur = $R['scopes'][$key] ?? null; $custom = $cur !== null; $cols = '';
        foreach (BUREAU_EVENTS as $ev => $evl) {
            $cb = ''; foreach ($users as $x) $cb .= '<label class="chk"><input type="checkbox" name="r[' . $i . '][ev][' . $ev . '][]" value="' . $x['id'] . '"' . (in_array((int)$x['id'], array_map('intval', (array)($cur[$ev] ?? [])), true) ? ' checked' : '') . $ro . '> ' . h($x['name'] ?: $x['username']) . ($x['email'] ? '' : ' <small>(pas d\'e-mail)</small>') . '</label>';
            $cols .= '<div><b>' . h($evl) . '</b>' . $cb . '</div>';
        }
        $blocks .= '<div class="sv-card flat wide rc"><input type="hidden" name="r[' . $i . '][key]" value="' . h($key) . '"><b>' . h($label) . '</b>'
          . ($key === '*' ? '' : '<label class="chk"><input type="checkbox" name="r[' . $i . '][custom]" value="1"' . ($custom ? ' checked' : '') . $ro . '> Personnaliser (sinon : comme la ligne du dessus dans la liste, puis « par défaut »)</label>')
          . '<div class="g3">' . $cols . '</div></div>'; $i++;
    }
    $ue = ''; foreach ($users as $x) $ue .= '<label class="sv-f"><span>' . h($x['name'] ?: $x['username']) . ' (' . h(ROLES[$x['role']] ?? $x['role']) . ')</span><input type="email" name="email[' . $x['id'] . ']" value="' . h($x['email']) . '" placeholder="adresse@exemple.com"' . ($u['role'] === 'owner' ? '' : ' disabled') . '></label>';
    bu_shell($u, 'destinataires', 'Destinataires', bu_msgs($err, $msg)
      . '<p class="hint">Choisissez qui, dans l\'équipe, reçoit quoi, pour chaque logement, excursion ou type de transfert. L\'e-mail de la société (ci-dessus) reçoit toujours tous les avis ; les choix ci-dessous ajoutent des personnes. Un service sans réglage propre reprend d\'abord son type (tous les logements…), puis « par défaut ».</p>'
      . '<form method="post" class="sv-card flat wide"><h2>E-mail de la société pour tous les avis</h2><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="company"><label class="sv-f"><span>Nouvelles réservations payées, conflits de dates, copies de factures et d\'avoirs, alertes de paiement, avis iCal</span><input type="email" name="company_mail" value="' . h(company_mail()) . '" required' . ($u['role'] === 'owner' ? '' : ' disabled') . '></label>' . ($u['role'] === 'owner' ? '<button class="sv-btn">Enregistrer</button>' : '') . '</form>'
      . '<form method="post" class="sv-card flat wide"><h2>Adresses e-mail de l\'équipe</h2><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="emails">' . $ue . ($u['role'] === 'owner' ? '<button class="sv-btn ghost">Enregistrer les adresses</button>' : '') . '</form>'
      . '<form method="post"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="scopes">' . $blocks . (can_edit($u) ? '<button class="sv-btn">Enregistrer les destinataires</button>' : '') . '</form>');
}
