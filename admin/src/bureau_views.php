<?php
declare(strict_types=1);
/* Paginas del apartado «Bureaucratie» del admin: Factures, Données fiscales, Codes, E-mails, Destinataires. */

function bu_tabs(string $cur): string {
    $t = ['factures' => 'Factures', 'fiscal' => 'Données fiscales', 'codes' => 'Codes de réservation', 'emails' => 'Modèles d\'e-mail', 'destinataires' => 'Destinataires'];
    $o = '<nav class="sub" aria-label="Bureaucratie">';
    foreach ($t as $k => $l) $o .= '<a href="/bureaucratie/' . ($k === 'factures' ? '' : $k) . '"' . ($cur === $k ? ' class="on"' : '') . '>' . h($l) . '</a>';
    return $o . '</nav>';
}
function bu_shell(array $u, string $cur, string $title, string $inner): never { shell($u, 'bureau', $title . ' · Bureaucratie', '<h1>Bureaucratie</h1>' . bu_tabs($cur) . $inner); }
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
    $rows = '';
    foreach ($rs->fetchAll() as $r) {
        $rows .= '<tr><td><a href="/bureaucratie/facture/' . h($r['number']) . '"><b>' . h($r['number']) . '</b></a>' . ($r['type'] === 'AV' ? ' <span class="bd bd-cancelled">Avoir</span>' : '') . ($r['test'] ? ' <span class="bd bd-test">TEST</span>' : '') . '<br><small>' . h(fdate($r['issued_date'])) . '</small></td>'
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
    $warn = ($miss ? '<p class="sv-warn"><b>Données fiscales incomplètes</b> : ' . h(implode(', ', $miss)) . '. Les factures s\'émettent quand même, mais ces mentions seront absentes. <a href="/bureaucratie/fiscal">Compléter</a></p>' : '')
          . ($gaps ? '<p class="sv-err">Trou dans la numérotation : ' . h(implode(', ', $gaps)) . '. Contactez le support technique.</p>' : '');
    bu_shell($u, 'factures', 'Factures', $warn . '<div class="kp">' . ($sum ?: '<div><small>Aucun document</small><b>—</b></div>') . '</div>'
      . '<form class="flt" method="get"><input name="q" placeholder="N° de facture, code, référence" value="' . h($f['q']) . '"><input name="client" placeholder="Client (nom ou e-mail)" value="' . h($f['client']) . '">'
      . '<input type="date" name="from" value="' . h($f['from']) . '" aria-label="Du"><input type="date" name="to" value="' . h($f['to']) . '" aria-label="Au">'
      . $sel('city', array_combine($cities, $cities) ?: [], $f['city'], 'Toutes les villes') . $sel('item', array_column($items, 'item_label', 'item_key'), $f['item'], 'Tous les logements / services')
      . $sel('kind', B_KIND, $f['kind'], 'Tous les types') . $sel('type', ['FA' => 'Factures', 'AV' => 'Avoirs'], $f['type'], 'Factures et avoirs')
      . '<label class="chk"><input type="checkbox" name="test" value="1"' . ($f['test'] ? ' checked' : '') . '> Afficher les tests</label><button class="sv-btn ghost">Filtrer</button> '
      . (can_edit($u) ? '<a class="sv-btn ghost" href="/bureaucratie/factures.csv' . ($qs ? '?' . $qs : '') . '">Exporter CSV</a>' : '') . '</form>'
      . '<p class="hint">' . $tot . ' document(s). Les totaux portent sur le filtre en cours. Une facture émise ne se modifie jamais : on la corrige par un avoir.</p>'
      . '<div class="tw"><table class="lg"><thead><tr><th>Document</th><th>Réservation</th><th>Client</th><th>Service</th><th class="num">HT</th><th class="num">TVA</th><th class="num">TTC</th><th></th></tr></thead><tbody>' . ($rows ?: '<tr><td colspan="8">Aucune facture.</td></tr>') . '</tbody></table></div>'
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
    $f = can_edit($u) ? '<form method="post" class="inl"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="resend"><button class="sv-btn ghost">Renvoyer au client</button></form>' : '';
    $cf = ($r['type'] === 'FA' && $left > 0 && can_edit($u)) ? '<form method="post" class="sv-card flat" onsubmit="return confirm(\'Émettre cet avoir ? Il est définitif et ne pourra pas être modifié.\')"><h2>Émettre un avoir</h2><p class="hint">Reste à créditer : ' . h(fmoney($left, $cur)) . '. Un avoir annule tout ou partie de la facture ; il est numéroté et définitif.</p><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="credit">'
        . bu_in('Montant TTC à créditer (vide = tout)', 'amount', '', 'inputmode="decimal" placeholder="' . h(number_format($left / 100, 2, ',', '')) . '"') . bu_in('Motif', 'reason', '', 'required maxlength="300"')
        . '<label class="chk"><input type="checkbox" name="mail" value="1" checked> Envoyer l\'avoir au client</label><button class="sv-btn danger">Émettre l\'avoir</button></form>' : '';
    bu_shell($u, 'factures', $num, '<p><a href="/bureaucratie">← Toutes les factures</a></p><h2>' . h($r['number']) . ($r['test'] ? ' <span class="bd bd-test">TEST</span>' : '') . '</h2>' . bu_msgs($err, $msg)
      . '<div class="sv-card flat"><table class="dt2">' . $tb . '</table></div><div class="acts2"><a class="sv-btn" href="/bureaucratie/facture/' . h($num) . '.pdf" target="_blank" rel="noopener">Télécharger le PDF</a>' . $f . '</div>'
      . ($cr ? '<h2>Avoirs liés</h2><ul>' . $cr . '</ul>' : '') . $cf);
}

/* ---------- Datos fiscales ---------- */
function bu_fiscal(array $u): never {
    $err = ''; $msg = ''; $F = bureau_get('fiscal'); $N = bureau_get('numbering');
    if (($g = bu_post($u, true)) !== null) {
        if ($g !== '') $err = $g;
        else {
            $in = fn($k, $n = 160) => mb_substr(trim(preg_replace('/[\x00-\x08\x0B-\x1F]+/u', ' ', (string)($_POST[$k] ?? ''))), 0, $n);
            $new = $F;
            foreach (['raison', 'forme', 'capital', 'adresse', 'ville', 'pays', 'tel', 'email', 'site', 'ice', 'if', 'rc', 'rc_ville', 'patente', 'cnss', 'licence'] as $k) $new[$k] = $in($k);
            foreach (['vat_note', 'payment_note', 'footer_extra'] as $k) $new[$k] = $in($k, 400);
            foreach (['vat_acc', 'vat_exc', 'vat_transfer', 'tourist_tax'] as $k) $new[$k] = max(0.0, min(100.0, (float)str_replace(',', '.', (string)($_POST[$k] ?? '0'))));
            $new['vat_ok'] = !empty($_POST['vat_ok']);
            $nb = ['prefix_fa' => strtoupper($in('prefix_fa', 5)), 'prefix_av' => strtoupper($in('prefix_av', 5)), 'digits' => max(3, min(9, (int)($_POST['digits'] ?? 6)))];
            if ($new['ice'] !== '' && !preg_match('/^\d{15}$/', $new['ice'])) $err = 'L\'ICE comporte 15 chiffres.';
            elseif ($new['email'] !== '' && !filter_var($new['email'], FILTER_VALIDATE_EMAIL)) $err = 'Adresse e-mail invalide.';
            elseif (!preg_match('/^[A-Z]{1,5}$/', $nb['prefix_fa']) || !preg_match('/^[A-Z]{1,5}$/', $nb['prefix_av']) || $nb['prefix_fa'] === $nb['prefix_av']) $err = 'Préfixes : 1 à 5 lettres, différents pour les factures et les avoirs.';
            elseif ((int)q('SELECT COUNT(*) c FROM invoices WHERE test=0')->fetch()['c'] > 0 && ($nb['prefix_fa'] !== $N['prefix_fa'] || $nb['prefix_av'] !== $N['prefix_av'] || $nb['digits'] !== (int)$N['digits'])) $err = 'La numérotation ne peut plus changer : des factures ont déjà été émises.';
            else {
                $before = $F; bureau_put('fiscal', $new, $u['username']); bureau_put('numbering', $nb, $u['username']);
                audit('bureau_fiscal', $u, 'bureau', 'fiscal', diff_summary($before, $new)); $msg = 'Enregistré. Les prochaines factures utiliseront ces données ; celles déjà émises ne changent pas.'; $F = bureau_get('fiscal'); $N = bureau_get('numbering');
            }
            if ($err) { $F = $new; }
        }
    }
    $ro = $u['role'] !== 'owner' ? ' disabled' : '';
    $tx = fn($l, $k, $hint = '', $extra = '') => bu_in($l, $k, (string)$F[$k], $extra . $ro, 'text', $hint);
    $inner = bu_msgs($err, $msg) . ($u['role'] !== 'owner' ? '<p class="hint">Lecture seule : seul le propriétaire modifie cette section.</p>' : '')
      . '<form method="post" class="sv-card flat wide"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><h2>Identité de l\'entreprise</h2><p class="hint">Ces informations s\'impriment sur toutes les factures et dans le pied des e-mails.</p>'
      . $tx('Raison sociale', 'raison') . $tx('Forme juridique', 'forme', 'Ex. SARL, SARL AU, personne physique') . $tx('Capital', 'capital', 'Ex. 100 000 MAD') . $tx('Adresse', 'adresse') . $tx('Ville', 'ville') . $tx('Pays', 'pays')
      . $tx('Téléphone', 'tel') . $tx('E-mail de contact', 'email') . $tx('Site', 'site')
      . '<h2>Identifiants légaux</h2><p class="hint">Mentions obligatoires sur une facture au Maroc.</p>'
      . $tx('ICE (15 chiffres)', 'ice', '', 'inputmode="numeric" maxlength="15"') . $tx('Identifiant fiscal (IF)', 'if') . $tx('Registre du commerce (RC)', 'rc') . $tx('Tribunal / ville du RC', 'rc_ville')
      . $tx('Taxe professionnelle (patente)', 'patente') . $tx('CNSS', 'cnss') . $tx('Licence d\'agence de tourisme et de transport', 'licence')
      . '<h2>TVA et taxe de séjour</h2><p class="hint">Les prix du site sont des prix <b>toutes taxes comprises</b> : la facture en déduit le hors taxe. Demandez à votre comptable le bon taux pour chaque activité (les agences de tourisme et de transport ont souvent un régime particulier). Tant que la case de validation n\'est pas cochée, l\'administration vous le rappelle.</p>'
      . bu_in('TVA hébergement (%)', 'vat_acc', rtrim(rtrim(number_format((float)$F['vat_acc'], 2, '.', ''), '0'), '.'), 'inputmode="decimal"' . $ro) . bu_in('TVA excursions (%)', 'vat_exc', rtrim(rtrim(number_format((float)$F['vat_exc'], 2, '.', ''), '0'), '.'), 'inputmode="decimal"' . $ro)
      . bu_in('TVA transferts (%)', 'vat_transfer', rtrim(rtrim(number_format((float)$F['vat_transfer'], 2, '.', ''), '0'), '.'), 'inputmode="decimal"' . $ro)
      . bu_in('Taxe de séjour (MAD par personne et par nuit, 0 = aucune)', 'tourist_tax', rtrim(rtrim(number_format((float)$F['tourist_tax'], 2, '.', ''), '0'), '.'), 'inputmode="decimal"' . $ro, 'text', 'Incluse dans le prix payé : la facture la montre à part et ne la soumet pas à la TVA.')
      . $tx('Mention de TVA (facultatif)', 'vat_note', 'Ex. « Régime de la marge bénéficiaire, TVA non récupérable ». Affichée sous le total.')
      . '<label class="chk"><input type="checkbox" name="vat_ok" value="1"' . (!empty($F['vat_ok']) ? ' checked' : '') . $ro . '> Ces taux ont été validés par mon comptable</label>'
      . '<h2>Textes de la facture</h2>' . $tx('Conditions de paiement (facultatif)', 'payment_note', 'Ex. « Payable à réception. »') . $tx('Ligne supplémentaire en pied de page', 'footer_extra', 'Ex. coordonnées bancaires ou mention de pénalités.')
      . '<h2>Numérotation</h2><p class="hint">Séquentielle et sans trou, par année : ' . h($N['prefix_fa']) . '-' . (new DateTime('now', new DateTimeZone('Africa/Casablanca')))->format('Y') . '-' . str_pad('1', (int)$N['digits'], '0', STR_PAD_LEFT) . '. Verrouillée dès la première facture réelle.</p>'
      . bu_in('Préfixe des factures', 'prefix_fa', (string)$N['prefix_fa'], 'maxlength="5"' . $ro) . bu_in('Préfixe des avoirs', 'prefix_av', (string)$N['prefix_av'], 'maxlength="5"' . $ro) . bu_in('Nombre de chiffres', 'digits', (string)$N['digits'], 'type="number" min="3" max="9"' . $ro)
      . ($u['role'] === 'owner' ? '<button class="sv-btn">Enregistrer</button>' : '') . '</form>'
      . '<p class="acts2"><a class="sv-btn ghost" href="/bureaucratie/apercu-facture.pdf" target="_blank" rel="noopener">Voir un exemple de facture (FR)</a><a class="sv-btn ghost" href="/bureaucratie/apercu-facture.pdf?lang=en" target="_blank" rel="noopener">EN</a><a class="sv-btn ghost" href="/bureaucratie/apercu-facture.pdf?lang=es" target="_blank" rel="noopener">ES</a></p>';
    bu_shell($u, 'fiscal', 'Données fiscales', $inner);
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
            $types = []; foreach (['acc', 'exc', 'transfer'] as $k) $types[$k] = $cl($_POST['type'][$k] ?? '', 1);
            if (in_array('', $types, true) || count(array_unique($types)) < 3) $bad = 'Les trois types (logement, excursion, transfert) doivent avoir une lettre différente.';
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
    $ty = ''; foreach (['acc' => 'Logement', 'exc' => 'Excursion', 'transfer' => 'Transfert'] as $k => $l) $ty .= '<label class="sv-f"><span>' . $l . '</span><input name="type[' . $k . ']" value="' . h($C['types'][$k]) . '" maxlength="1" size="2"' . $ro . '></label>';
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

/* ---------- Plantillas de correo ---------- */
function bu_sample(string $lang): array {
    $f = bureau_get('fiscal');
    return ['v' => 1, 'type' => 'FA', 'stage' => 'pay', 'lang' => $lang, 'currency' => 'MAD', 'number' => 'FA-' . date('Y') . '-000000', 'issued_date' => today_ma(), 'issued_at' => now_utc(), 'test' => true,
        'seller' => ['raison' => $f['raison'], 'forme' => $f['forme'], 'capital' => $f['capital'], 'adresse' => $f['adresse'], 'ville' => $f['ville'], 'pays' => $f['pays'], 'tel' => $f['tel'], 'email' => $f['email'], 'site' => $f['site'], 'ice' => $f['ice'], 'if' => $f['if'], 'rc' => $f['rc'], 'rc_ville' => $f['rc_ville'], 'patente' => $f['patente'], 'cnss' => $f['cnss'], 'licence' => $f['licence'], 'footer_extra' => $f['footer_extra']],
        'client' => ['name' => 'Camille Exemple', 'email' => 'client@example.com', 'phone' => '+33 6 12 34 56 78'],
        'booking' => ['ref' => 'SV-LEXEMPLE', 'code' => 'SV-LMR-MAJ1-' . code_date_part(today_ma(), bureau_get('codes')) . '-001', 'kind' => 'acc', 'label' => 'Anas Majorelle · Appartement 1 Chambre', 'starts' => today_ma(), 'ends' => date('Y-m-d', strtotime(today_ma() . ' +3 days')), 'city' => 'Marrakech', 'item' => 'acc:majorelle--u1', 'total_c' => 15000, 'paid_before_c' => 0],
        'lines' => [['desc' => il($lang, 'acc') . ' : Anas Majorelle · Appartement 1 Chambre (3 ' . il($lang, 'nights') . ')', 'qty' => 3, 'ht_c' => 13636, 'rate' => 10.0]],
        'totals' => ['ht_c' => 13636, 'vat_c' => 1364, 'tourist_c' => 0, 'ttc_c' => 15000], 'vat_note' => (string)$f['vat_note'], 'payment' => ['method' => 'card', 'tx' => 'EXEMPLE', 'paid_at' => now_utc(), 'note' => (string)$f['payment_note']], 'incomplete' => []];
}
function bu_sample_mail(string $lang, string $t): array {
    $T = mail_texts($lang); $title = $t === 'credit' ? $T['credit_title'] : ($t === 'invoice' ? $T['invoice_title'] : $T['voucher_title']);
    $intro = $t === 'credit' ? $T['credit_intro'] : ($t === 'invoice' ? $T['invoice_intro'] : $T['voucher_intro']);
    $rows = [[$T['ref'], 'SV-LEXEMPLE'], [il($lang, 'code'), 'SV-LMR-MAJ1-' . code_date_part(today_ma(), bureau_get('codes')) . '-001'], [il($lang, 'service'), 'Anas Majorelle · Appartement 1 Chambre'], [il($lang, 'FA'), 'FA-' . date('Y') . '-000000']];
    $inner = '<p style="margin:0 0 8px">' . h($T['hello']) . ' Camille,</p><p style="margin:0">' . h($intro) . '</p>' . mail_table($rows) . '<p style="margin:14px 0 0"><a href="#" style="color:#1F6B4F">' . h($T['btn_policy']) . '</a></p>';
    return [$title, mail_layout($title, $inner, $lang), $T['hello'] . " Camille,\n\n" . $intro . "\n"];
}
function bu_mail_preview(): never {
    $lang = in_array($_GET['lang'] ?? '', ['fr', 'en', 'es'], true) ? $_GET['lang'] : 'fr'; $t = in_array($_GET['t'] ?? '', ['voucher', 'invoice', 'credit'], true) ? $_GET['t'] : 'voucher';
    header('Content-Type: text/html; charset=utf-8'); header("Content-Security-Policy: default-src 'none'; img-src https: data:; style-src 'unsafe-inline'"); header('Cache-Control: no-store');
    echo bu_sample_mail($lang, $t)[1]; exit;
}
function bu_emails(array $u): never {
    $err = ''; $msg = ''; $M = bureau_get('mail'); $keys = ['voucher_title' => 'Titre : réservation confirmée', 'voucher_intro' => 'Texte d\'introduction (confirmation)', 'invoice_title' => 'Titre : facture', 'invoice_intro' => 'Texte d\'introduction (facture)', 'credit_title' => 'Titre : avoir', 'credit_intro' => 'Texte d\'introduction (avoir)', 'closing' => 'Phrase de fin', 'footer_note' => 'Signature du pied'];
    if (($g = bu_post($u, false)) !== null) {
        if ($g !== '') $err = $g;
        elseif (($_POST['do'] ?? '') === 'test') {
            $to = trim((string)($_POST['to'] ?? '')); $lang = in_array($_POST['lang'] ?? '', ['fr', 'en', 'es'], true) ? $_POST['lang'] : 'fr';
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) $err = 'Adresse de test invalide.';
            else { [$title, $html, $text] = bu_sample_mail($lang, 'voucher');
                $ok = mailer_send($to, '[TEST] ' . $title, $text, $html, ['attach' => [['facture-exemple.pdf', 'application/pdf', invoice_pdf(bu_sample($lang))]]]);
                $ok ? $msg = 'E-mail de test envoyé à ' . $to . ' (avec une facture d\'exemple). Regardez aussi les courriers indésirables.' : $err = 'Envoi impossible : ' . mail_error() . (isset(cfg()['smtp']) ? '' : ' (le serveur utilise mail(); pour plus de fiabilité, ajoutez la section smtp dans config.local.php : voir LISEZMOI.md)');
                audit('email_test', $u, 'bureau', 'emails', $to . ($ok ? '' : ' : ' . mail_error())); }
        } else {
            $new = [];
            foreach (['fr', 'en', 'es'] as $l) foreach ($keys as $k => $_) { $v = mb_substr(trim((string)($_POST['m'][$l][$k] ?? '')), 0, 600); if ($v !== '') $new[$l][$k] = $v; }
            bureau_put('mail', $new, $u['username']); audit('bureau_emails', $u, 'bureau', 'emails', 'Modèles d\'e-mail modifiés'); $msg = 'Enregistré. Un champ vide reprend le texte par défaut.'; $M = bureau_get('mail');
        }
    }
    $ro = can_edit($u) ? '' : ' disabled'; $cards = '';
    foreach (['fr' => 'Français', 'en' => 'English', 'es' => 'Español'] as $l => $ln) {
        $D = mail_texts($l); $x = '';
        foreach ($keys as $k => $lab) $x .= '<label class="sv-f"><span>' . h($lab) . '</span><textarea name="m[' . $l . '][' . $k . ']" rows="2" placeholder="' . h(bu_default_text($l, $k)) . '"' . $ro . '>' . h((string)($M[$l][$k] ?? '')) . '</textarea></label>';
        $cards .= '<details class="sv-card flat wide"' . ($l === 'fr' ? ' open' : '') . '><summary><b>' . $ln . '</b> · <a href="/bureaucratie/apercu-email?lang=' . $l . '&t=voucher" target="_blank" rel="noopener">aperçu e-mail</a> · <a href="/bureaucratie/apercu-email?lang=' . $l . '&t=invoice" target="_blank" rel="noopener">facture</a> · <a href="/bureaucratie/apercu-facture.pdf?lang=' . $l . '" target="_blank" rel="noopener">PDF</a></summary>' . $x . '</details>';
    }
    $smtp = !empty(cfg()['smtp']['host']) ? '<span class="bd bd-paid">SMTP actif (' . h(cfg()['smtp']['host']) . ')</span>' : '<span class="bd bd-pending">envoi par mail() du serveur</span>';
    bu_shell($u, 'emails', 'Modèles d\'e-mail', bu_msgs($err, $msg) . '<p class="hint">Tous les e-mails ont le même cadre : logo, texte, coordonnées et identifiants légaux de la société (voir Données fiscales). Le client reçoit le message dans la langue de sa réservation. Envoi : ' . $smtp . ' · expéditeur ' . h(mail_from_addr()) . '.</p>'
      . '<form method="post"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="save">' . $cards . (can_edit($u) ? '<button class="sv-btn">Enregistrer les textes</button>' : '') . '</form>'
      . (can_edit($u) ? '<form method="post" class="sv-card flat"><h2>Envoyer un e-mail de test</h2><p class="hint">Reçu comme un vrai client, avec une facture d\'exemple en pièce jointe.</p><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="test">'
        . bu_in('Votre adresse e-mail', 'to', '', 'type="email" required', 'email') . '<label class="sv-f"><span>Langue</span><select name="lang"><option value="fr">Français</option><option value="en">English</option><option value="es">Español</option></select></label><button class="sv-btn ghost">Envoyer le test</button></form>' : ''));
}
function bu_default_text(string $lang, string $k): string { return mail_texts($lang, true)[$k] ?? ''; }

/* ---------- Destinatarios ---------- */
function bu_recipients(array $u): never {
    $err = ''; $msg = ''; $users = team_users(); $R = bureau_get('recipients');
    if (($g = bu_post($u, false)) !== null) {
        if ($g !== '') $err = $g;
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
            $R['scopes'] = $sc; bureau_put('recipients', ['scopes' => $sc], $u['username']); audit('bureau_destinataires', $u, 'bureau', 'destinataires', 'Destinataires modifiés'); $msg = 'Destinataires enregistrés.'; $R = bureau_get('recipients');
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
      . '<p class="hint">Choisissez qui, dans l\'équipe, reçoit quoi, pour chaque logement, excursion ou type de transfert. Si rien n\'est configuré, tout part vers l\'adresse de notification du serveur (' . h(manager_mail() ?: 'aucune') . '). Un service sans réglage propre reprend d\'abord son type (tous les logements…), puis « par défaut ».</p>'
      . '<form method="post" class="sv-card flat wide"><h2>Adresses e-mail de l\'équipe</h2><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="emails">' . $ue . ($u['role'] === 'owner' ? '<button class="sv-btn ghost">Enregistrer les adresses</button>' : '') . '</form>'
      . '<form method="post"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="scopes">' . $blocks . (can_edit($u) ? '<button class="sv-btn">Enregistrer les destinataires</button>' : '') . '</form>');
}
