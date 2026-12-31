<?php
declare(strict_types=1);
require_once __DIR__ . '/langx.php';
require_once __DIR__ . '/dgm.php';   // « Gérer ma réservation » dans le courriel de confirmation : toujours disponible, quel que soit le point d entrée
/* Facturas y abonos (avoirs). Reglas:
   - numeracion secuencial por serie y año, sin huecos (se toma dentro de la misma transaccion que la insercion);
   - una factura emitida NUNCA se modifica ni se borra: se corrige con un abono (AV) y, si procede, una factura nueva;
   - los datos del vendedor y del cliente se congelan en la factura (snapshot JSON con huella SHA-256);
   - el PDF se genera siempre a partir del snapshot, nunca de los datos actuales. */

const INV_LABELS = [
    'fr' => ['FA' => 'FACTURE', 'AV' => 'AVOIR', 'ACOMPTE' => 'FACTURE D\'ACOMPTE', 'SOLDE' => 'FACTURE DE SOLDE', 'number' => 'N°', 'date' => 'Date', 'issuer' => 'Émetteur', 'client' => 'Client', 'booking' => 'Réservation', 'code' => 'Code', 'service' => 'Service',
             'desc' => 'Désignation', 'qty' => 'Qté', 'unit' => 'P.U. HT', 'vat' => 'TVA', 'amount' => 'Montant HT', 'total_ht' => 'Total HT', 'vat_line' => 'TVA', 'tourist' => 'Taxe de séjour (incluse)', 'total_ttc' => 'Total TTC', 'paid' => 'Réglé', 'rest' => 'Reste à régler',
             'payment' => 'Paiement', 'method' => 'Mode', 'tx' => 'Transaction', 'status_paid' => 'Payée', 'page' => 'Page', 'credit_of' => 'Avoir sur la facture', 'reason' => 'Motif', 'booking_total' => 'Total de la réservation', 'already' => 'Déjà réglé',
             'card' => 'Carte bancaire (Payzone)', 'onsite' => 'Paiement sur place', 'testpay' => 'Paiement de test', 'test' => 'DOCUMENT DE TEST', 'vat_none' => 'TVA : non applicable', 'amounts' => 'Montants en', 'deposit' => 'Acompte', 'balance' => 'Solde',
             'acc' => 'Hébergement', 'exc' => 'Excursion', 'transfer' => 'Transfert privé', 'chauf' => 'Chauffeur privé', 'rent' => 'Location de voiture', 'from' => 'du', 'to' => 'au', 'nights' => 'nuit(s)', 'people' => 'personne(s)', 'pax' => 'passager(s)', 'return' => 'aller-retour', 'phone' => 'Tél.', 'mail' => 'E-mail', 'promo' => 'Remise code'],
    'en' => ['FA' => 'INVOICE', 'AV' => 'CREDIT NOTE', 'ACOMPTE' => 'DEPOSIT INVOICE', 'SOLDE' => 'BALANCE INVOICE', 'number' => 'No.', 'date' => 'Date', 'issuer' => 'Issuer', 'client' => 'Customer', 'booking' => 'Booking', 'code' => 'Code', 'service' => 'Service',
             'desc' => 'Description', 'qty' => 'Qty', 'unit' => 'Unit price excl. VAT', 'vat' => 'VAT', 'amount' => 'Amount excl. VAT', 'total_ht' => 'Total excl. VAT', 'vat_line' => 'VAT', 'tourist' => 'Tourist tax (included)', 'total_ttc' => 'Total incl. tax', 'paid' => 'Paid', 'rest' => 'Balance due',
             'payment' => 'Payment', 'method' => 'Method', 'tx' => 'Transaction', 'status_paid' => 'Paid', 'page' => 'Page', 'credit_of' => 'Credit note for invoice', 'reason' => 'Reason', 'booking_total' => 'Booking total', 'already' => 'Already paid',
             'card' => 'Bank card (Payzone)', 'onsite' => 'Payment on site', 'testpay' => 'Test payment', 'test' => 'TEST DOCUMENT', 'vat_none' => 'VAT: not applicable', 'amounts' => 'Amounts in', 'deposit' => 'Deposit', 'balance' => 'Balance',
             'acc' => 'Accommodation', 'exc' => 'Excursion', 'transfer' => 'Private transfer', 'chauf' => 'Private driver', 'rent' => 'Car rental', 'from' => 'from', 'to' => 'to', 'nights' => 'night(s)', 'people' => 'person(s)', 'pax' => 'passenger(s)', 'return' => 'return trip', 'phone' => 'Tel.', 'mail' => 'Email', 'promo' => 'Discount code'],
    'es' => ['FA' => 'FACTURA', 'AV' => 'ABONO', 'ACOMPTE' => 'FACTURA DE SEÑAL', 'SOLDE' => 'FACTURA DE SALDO', 'number' => 'N.º', 'date' => 'Fecha', 'issuer' => 'Emisor', 'client' => 'Cliente', 'booking' => 'Reserva', 'code' => 'Código', 'service' => 'Servicio',
             'desc' => 'Concepto', 'qty' => 'Cant.', 'unit' => 'P. unit. sin IVA', 'vat' => 'IVA', 'amount' => 'Importe sin IVA', 'total_ht' => 'Total sin IVA', 'vat_line' => 'IVA', 'tourist' => 'Tasa turística (incluida)', 'total_ttc' => 'Total con impuestos', 'paid' => 'Pagado', 'rest' => 'Pendiente',
             'payment' => 'Pago', 'method' => 'Medio', 'tx' => 'Transacción', 'status_paid' => 'Pagada', 'page' => 'Página', 'credit_of' => 'Abono de la factura', 'reason' => 'Motivo', 'booking_total' => 'Total de la reserva', 'already' => 'Ya pagado',
             'card' => 'Tarjeta bancaria (Payzone)', 'onsite' => 'Pago en destino', 'testpay' => 'Pago de prueba', 'test' => 'DOCUMENTO DE PRUEBA', 'vat_none' => 'IVA: no aplicable', 'amounts' => 'Importes en', 'deposit' => 'Señal', 'balance' => 'Saldo',
             'acc' => 'Alojamiento', 'exc' => 'Excursión', 'transfer' => 'Traslado privado', 'chauf' => 'Conductor privado', 'rent' => 'Alquiler de coche', 'from' => 'del', 'to' => 'al', 'nights' => 'noche(s)', 'people' => 'persona(s)', 'pax' => 'pasajero(s)', 'return' => 'ida y vuelta', 'phone' => 'Tel.', 'mail' => 'Correo', 'promo' => 'Descuento código'],
];
function il(string $lang, string $k): string { return INV_LABELS[$lang][$k] ?? INV_LABELS['fr'][$k] ?? $k; }
function fdate(string $ymd): string { return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $ymd, $m) ? "$m[3]/$m[2]/$m[1]" : $ymd; }
function fmoney(int $c, string $cur): string { return number_format($c / 100, 2, ',', ' ') . ' ' . ($cur === 'EUR' ? '€' : ($cur === 'MAD' ? 'MAD' : $cur)); }

/* ---------- Calculo ---------- */
/** importe total (TTC) -> [ht, tva, tasa turistica, ttc]; la tasa turistica sale de la base del IVA */
function inv_split(int $gross, float $rate, int $tourist): array {
    $tourist = max(0, min($tourist, $gross));
    $base = $gross - $tourist;
    $ht = $rate > 0 ? (int)round($base / (1 + $rate / 100)) : $base;
    return ['ht' => $ht, 'vat' => $base - $ht, 'tourist' => $tourist, 'ttc' => $gross];
}
function inv_rate(array $b): float { $f = bureau_get('fiscal'); return max(0.0, min(30.0, (float)($f['vat_' . $b['kind']] ?? 0))); }
/** factor de conversion EUR(centimos) -> moneda cobrada, deducido de la propia reserva */
function inv_factor(array $b): float { return ((int)$b['due_c'] > 0 && (int)$b['charge_c'] > 0) ? (int)$b['charge_c'] / (int)$b['due_c'] : 1.0; }
function inv_tourist_total(array $b, string $cur, float $factor): int {
    if ($b['kind'] !== 'acc') return 0;
    $tt = (float)(bureau_get('fiscal')['tourist_tax'] ?? 0); if ($tt <= 0) return 0;
    $d = $b['d'] ?? []; $mad = $tt * (int)($d['nights'] ?? 0) * (int)($d['guests'] ?? 1) * 100;
    $eurmad = (float)pay_cfg()['eur_mad']; if ($eurmad <= 0) $eurmad = 10.8;
    return (int)round($cur === 'MAD' ? $mad : $mad / $eurmad);
}
function inv_description(array $b, string $lang, string $stage, int $pct): string {
    $d = $b['d'] ?? []; $L = fn($k) => il($lang, $k);
    if ($b['kind'] === 'acc') $s = $L('acc') . ' : ' . $b['item_label'] . ' · ' . $L('from') . ' ' . fdate($b['starts_on']) . ' ' . $L('to') . ' ' . fdate($b['ends_on']) . ' (' . ($d['nights'] ?? '?') . ' ' . $L('nights') . ')';
    elseif ($b['kind'] === 'exc') $s = $L('exc') . ' : ' . $b['item_label'] . ' · ' . fdate($b['starts_on']) . ' · ' . ($d['people'] ?? '?') . ' ' . $L('people');
    elseif ($b['kind'] === 'chauf') $s = $L('chauf') . ' : ' . $b['item_label'] . ' · ' . fdate($d['date'] ?? $b['starts_on']) . ' ' . ($d['time'] ?? '') . ' · ' . ($d['km_incl'] ?? '?') . ' km';
    elseif ($b['kind'] === 'rent') $s = $L('rent') . ' : ' . rent_label((string)$d['cat'], (string)$d['gear'], $lang) . ' · ' . $L('from') . ' ' . fdate((string)$d['date']) . ' ' . $d['time'] . ' ' . $L('to') . ' ' . fdate((string)$d['rdate']) . ' ' . $d['rtime'] . ' (' . (int)$d['days'] . ' ' . rent_w($lang, 'days') . ')';
    else $s = $L('transfer') . ' : ' . $b['item_label'] . ' · ' . fdate($d['date'] ?? $b['starts_on']) . ' ' . ($d['time'] ?? '') . ' · ' . ($d['vehicle_label'] ?? '') . ' · ' . ($d['passengers'] ?? '?') . ' ' . $L('pax');
    if ($stage === 'pay' && $b['pay_mode'] === 'dep') $s = $L('deposit') . ' ' . $pct . ' % : ' . $s;
    if ($stage === 'balance') $s = $L('balance') . ' : ' . $s;
    if (!empty($b['promo_code']) && (int)($b['promo_c'] ?? 0) > 0) $s .= ' · ' . $L('promo') . ' ' . promo_show($b['promo_code']) . ' : -' . fmoney((int)$b['promo_c'], 'MAD');
    return $s;
}
/** Construye el snapshot de una factura de pago ('pay') o de saldo ('balance'). */
function inv_build(array $b, string $stage): array {
    $f = bureau_get('fiscal'); $lang = doc_lang($b['lang']);
    $cur = strtoupper($b['charge_currency'] ?: 'MAD'); $fac = inv_factor($b);
    $totalInv = (int)round((int)$b['total_c'] * $fac);
    if ($stage === 'balance') { $gross = (int)round(((int)$b['total_c'] - (int)$b['paid_c']) * $fac); $method = 'onsite'; }
    else { $gross = (int)$b['charge_c']; $method = b_test($b) ? 'test' : 'card'; }
    $paidBefore = $stage === 'balance' ? (int)$b['charge_c'] : 0;
    $rate = inv_rate($b);
    $tTotal = inv_tourist_total($b, $cur, $fac);
    $tourist = $totalInv > 0 ? (int)round($tTotal * $gross / $totalInv) : 0;
    $x = inv_split($gross, $rate, $tourist);
    $pct = (int)pay_cfg()['deposit_pct'];
    $d = $b['d'] ?? [];
    $qty = ($b['kind'] === 'acc') ? max(1, (int)($d['nights'] ?? 1)) : (($b['kind'] === 'exc') ? max(1, (int)($d['people'] ?? 1)) : 1);
    $full = $stage === 'pay' && $b['pay_mode'] === 'full' && $gross === $totalInv;
    if (!$full || !empty($d['fixed'])) $qty = 1;   // sortie privée à prix fixe : une seule ligne, pas « personnes × prix »
    $meta = booking_item_meta($b);
    return [
        'v' => 1, 'type' => 'FA', 'stage' => $stage, 'lang' => $lang, 'currency' => $cur,
        'seller' => ['raison' => $f['raison'], 'forme' => $f['forme'], 'capital' => $f['capital'], 'adresse' => $f['adresse'], 'ville' => $f['ville'], 'pays' => $f['pays'], 'tel' => $f['tel'], 'email' => $f['email'], 'site' => $f['site'],
                     'ice' => $f['ice'], 'if' => $f['if'], 'rc' => $f['rc'], 'rc_ville' => $f['rc_ville'], 'patente' => $f['patente'], 'cnss' => $f['cnss'], 'licence' => $f['licence'], 'footer_extra' => $f['footer_extra']],
        'client' => ['name' => $b['customer_name'], 'email' => $b['email'], 'phone' => $b['phone']],
        'booking' => ['ref' => $b['ref'], 'code' => (string)($b['code'] ?? ''), 'kind' => $b['kind'], 'label' => $b['item_label'], 'starts' => $b['starts_on'], 'ends' => $b['ends_on'], 'city' => $meta['city'], 'item' => $meta['key'], 'total_c' => $totalInv, 'paid_before_c' => $paidBefore],
        'lines' => [['desc' => inv_description($b, $lang, $stage, $pct), 'qty' => $qty, 'ht_c' => $x['ht'], 'rate' => $rate]],
        'totals' => ['ht_c' => $x['ht'], 'vat_c' => $x['vat'], 'tourist_c' => $x['tourist'], 'ttc_c' => $x['ttc']],
        'vat_note' => (string)$f['vat_note'], 'payment' => ['method' => $method, 'tx' => (string)$b['gw_tx'], 'paid_at' => $stage === 'balance' ? (string)$b['balance_paid_at'] : (string)$b['paid_at'], 'note' => (string)$f['payment_note']],
        'incomplete' => fiscal_missing(),
    ];
}

/* ---------- Emision ---------- */
function inv_next(string $series): int {
    $pdo = db();
    $r = q('SELECT n FROM inv_seq WHERE k=?' . (is_mysql() ? ' FOR UPDATE' : ''), [$series])->fetch();
    if ($r) { q('UPDATE inv_seq SET n=n+1 WHERE k=?', [$series]); return (int)$r['n'] + 1; }
    try { q('INSERT INTO inv_seq (k,n) VALUES (?,1)', [$series]); return 1; }
    catch (Throwable $e) { // deux premières factures de l'année en même temps : l'autre a créé la ligne, on prend la suivante
        $r = q('SELECT n FROM inv_seq WHERE k=?' . (is_mysql() ? ' FOR UPDATE' : ''), [$series])->fetch();
        if (!$r) throw $e;
        q('UPDATE inv_seq SET n=n+1 WHERE k=?', [$series]); return (int)$r['n'] + 1;
    }
}
/** Guarda una factura/abono. $snap ya esta completo salvo el numero. Devuelve la fila. */
function inv_store(array $snap, array $b, ?string $uniq, ?string $creditOf, bool $test): array {
    ensure_bureau_schema();
    $nb = bureau_get('numbering'); $type = $snap['type'];
    $local = new DateTime('now', new DateTimeZone('Africa/Casablanca')); $year = (int)$local->format('Y');
    $pre = ($test ? 'TEST-' : '') . ($type === 'AV' ? $nb['prefix_av'] : $nb['prefix_fa']);
    $series = $pre . '-' . $year;
    try { q('INSERT INTO inv_seq (k,n) VALUES (?,0)', [$series]); } catch (Throwable $e) {}   // la ligne de la série existe avant la transaction : FOR UPDATE verrouille UNE ligne (sur une ligne absente, deux paiements simultanés se bloquent entre eux)
    $pdo = db(); $pdo->beginTransaction();
    try {
        if ($uniq !== null && ($ex = q('SELECT * FROM invoices WHERE uniq=?', [$uniq])->fetch())) { $pdo->rollBack(); return $ex; }
        $seq = inv_next($series);
        $number = $series . '-' . str_pad((string)$seq, max(3, min(9, (int)$nb['digits'])), '0', STR_PAD_LEFT);
        $snap['number'] = $number; $snap['issued_date'] = $local->format('Y-m-d'); $snap['issued_at'] = now_utc(); $snap['test'] = $test; if ($creditOf) $snap['credit_of'] = $creditOf;
        $json = json_encode($snap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $t = $snap['totals'];
        q('INSERT INTO invoices (number,type,test,series_year,seq,booking_id,booking_ref,code,stage,uniq,credit_of,issued_at,issued_date,currency,ht_c,vat_c,tourist_c,ttc_c,client_name,client_email,city,item_key,item_label,kind,lang,data,sha)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
          [$number, $type, $test ? 1 : 0, $year, $seq, $b['id'], $b['ref'], (string)($b['code'] ?? ''), (string)($snap['stage'] ?? ''), $uniq, $creditOf, $snap['issued_at'], $snap['issued_date'], $snap['currency'], $t['ht_c'], $t['vat_c'], $t['tourist_c'], $t['ttc_c'],
           mb_substr($snap['client']['name'], 0, 120), mb_substr($snap['client']['email'], 0, 160), mb_substr($snap['booking']['city'], 0, 60), mb_substr($snap['booking']['item'], 0, 100), mb_substr($snap['booking']['label'], 0, 200), $snap['booking']['kind'], $snap['lang'], $json, hash('sha256', $json)]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    return q('SELECT * FROM invoices WHERE number=?', [$number])->fetch();
}
function invoice_get(string $number): ?array { $r = q('SELECT * FROM invoices WHERE number=?', [$number])->fetch(); return $r ?: null; }
function invoice_snap(array $row): array { return json_decode((string)$row['data'], true) ?: []; }
function invoice_check(array $row): bool { return hash_equals((string)$row['sha'], hash('sha256', (string)$row['data'])); }
function invoices_of(array $b): array { return q('SELECT * FROM invoices WHERE booking_id=? ORDER BY id', [$b['id']])->fetchAll(); }
function invoice_credited(string $number): int { return (int)q('SELECT COALESCE(SUM(-ttc_c),0) s FROM invoices WHERE credit_of=?', [$number])->fetch()['s']; }

/** Factura de un pago ya verificado. Idempotente: una sola por reserva y etapa. */
function invoice_issue(array $b, string $stage = 'pay'): ?array {
    ensure_bureau_schema();
    $b = booking_get($b['ref']); if (!$b) return null;
    if (empty($b['code'])) { $b['code'] = booking_code_assign($b); }
    return inv_store(inv_build($b, $stage), $b, 'FA:' . $b['id'] . ':' . $stage, null, b_test($b));
}
/** Abono sobre una factura: importe en centimos TTC (positivo), 0 = todo lo que queda. */
function invoice_credit(array $inv, int $amount, string $reason): array {
    if ($inv['type'] !== 'FA') throw new BookingError('Seul un document de type facture peut recevoir un avoir.');
    $left = (int)$inv['ttc_c'] - invoice_credited($inv['number']);
    if ($amount <= 0) $amount = $left;
    if ($amount <= 0 || $amount > $left) throw new BookingError('Montant de l\'avoir invalide : il reste ' . fmoney($left, $inv['currency']) . ' à créditer sur ' . $inv['number'] . '.');
    $s = invoice_snap($inv); $ratio = $amount / max(1, (int)$inv['ttc_c']);
    $t = $s['totals']; $neg = fn($v) => -(int)round($v * $ratio);
    $ttc = -$amount; $tourist = $neg($t['tourist_c']); $vat = $neg($t['vat_c']); $ht = $ttc - $tourist - $vat;
    $s['type'] = 'AV'; $s['stage'] = 'credit'; $s['totals'] = ['ht_c' => $ht, 'vat_c' => $vat, 'tourist_c' => $tourist, 'ttc_c' => $ttc];
    $s['lines'] = [['desc' => $s['lines'][0]['desc'], 'qty' => 1, 'ht_c' => $ht, 'rate' => $s['lines'][0]['rate']]];
    $s['reason'] = mb_substr(trim($reason), 0, 300); $s['credit_of'] = $inv['number'];
    $b = booking_get($inv['booking_ref']);
    return inv_store($s, $b, null, $inv['number'], (bool)$inv['test']);
}
/** Control de numeracion: huecos dentro de cada serie (no deberia haber ninguno). */
function inv_gaps(): array {
    $o = [];
    foreach (q('SELECT series_year y, test, type, MIN(seq) a, MAX(seq) z, COUNT(*) c FROM invoices GROUP BY series_year, test, type')->fetchAll() as $r)
        if ((int)$r['c'] !== (int)$r['z'] - (int)$r['a'] + 1 || (int)$r['a'] !== 1) $o[] = ($r['test'] ? 'TEST ' : '') . $r['type'] . ' ' . $r['y'];
    return $o;
}

/* ---------- PDF ---------- */
/** Dibuja la factura. Con $snap['_hl'] (solo vista previa del admin) colorea: azul = dato que cambia en cada factura, naranja = texto de la empresa editable. */
function invoice_draw(array $snap): SvPdf {
    $lang = $snap['lang'] ?? 'fr'; $L = fn($k) => il($lang, $k);
    $cur = $snap['currency']; $m = fn(int $c) => fmoney($c, $cur);
    $isCredit = ($snap['type'] ?? 'FA') === 'AV';
    $title = $isCredit ? $L('AV') : (($snap['stage'] ?? '') === 'balance' ? $L('SOLDE') : (($snap['booking']['paid_before_c'] ?? 0) === 0 && ($snap['booking']['total_c'] ?? 0) > ($snap['totals']['ttc_c'] ?? 0) ? $L('ACOMPTE') : $L('FA')));
    $hl = !empty($snap['_hl']); $G = [86, 98, 92]; $ink = [30, 36, 33]; $var = $hl ? [22, 92, 214] : $ink; $edt = $hl ? [196, 84, 8] : $ink; $gold = [244, 181, 46]; $soft = [96, 108, 101]; $paper = [244, 239, 230];
    $pdf = new SvPdf(); $pdf->addPage();
    $pdf->rect(0, 0, SvPdf::W, 100, [16, 32, 26], null);
    if ($lg = pdf_logo_jpeg()) $pdf->image($lg['d'], $lg['w'], $lg['h'], 40, 50 - 48 * $lg['h'] / $lg['w'], 96, 96 * $lg['h'] / $lg['w']);
    $pdf->text(SvPdf::W - 40, 48, $title, 22, true, $gold, 'r');
    $pdf->text(SvPdf::W - 40, 68, $L('number') . ' ' . ($snap['number'] ?? 'SPECIMEN'), 11, true, $hl ? [150, 196, 255] : [255, 255, 255], 'r');
    $pdf->text(SvPdf::W - 40, 84, $L('date') . ' ' . fdate($snap['issued_date'] ?? gmdate('Y-m-d')), 10, false, $hl ? [150, 196, 255] : [220, 220, 210], 'r');
    $y = 128;
    $s = $snap['seller'];
    $pdf->text(40, $y, mb_strtoupper($L('issuer')), 8, true, $soft);
    $pdf->text(40, $y + 15, trim($s['raison'] . ($s['forme'] && stripos($s['raison'], $s['forme']) === false ? ' (' . $s['forme'] . ')' : '')), 11, true, $edt);
    $yy = $y + 29;
    foreach (array_filter([$s['adresse'], trim($s['ville'] . ' ' . $s['pays']), $s['tel'] ? $L('phone') . ' ' . $s['tel'] : '', $s['email']]) as $ln) foreach ($pdf->wrap($ln, 240, 9.5) as $w) { $pdf->text(40, $yy, $w, 9.5, false, $edt); $yy += 12; }
    $cx = 320; $c = $snap['client'];
    $pdf->text($cx, $y, mb_strtoupper($L('client')), 8, true, $soft);
    $pdf->text($cx, $y + 15, $c['name'], 11, true, $var);
    $cy = $y + 29;
    foreach (array_filter([$c['email'], $c['phone'] ? $L('phone') . ' ' . $c['phone'] : '']) as $ln) { $pdf->text($cx, $cy, $ln, 9.5, false, $var); $cy += 12; }
    $y = max($yy, $cy) + 14;
    // caja de referencia
    $b = $snap['booking'];
    $pdf->rect(40, $y, SvPdf::W - 80, 44, $paper, null);
    $pdf->text(52, $y + 16, $L('booking') . ' ' . $b['ref'], 9.5, true, $var);
    $pdf->text(52, $y + 31, $L('code') . ' ' . ($b['code'] !== '' ? $b['code'] : '-'), 9.5, false, $var);
    $pdf->text(SvPdf::W - 52, $y + 16, $b['label'], 9.5, false, $var, 'r');
    $pdf->text(SvPdf::W - 52, $y + 31, $isCredit ? $L('credit_of') . ' ' . ($snap['credit_of'] ?? '') : fdate($b['starts']) . ($b['ends'] !== $b['starts'] ? ' - ' . fdate($b['ends']) : ''), 9.5, false, $var, 'r');
    $y += 66;
    // tabla
    $x0 = 40; $x1 = SvPdf::W - 40;
    $cols = ['q' => 340, 'u' => 428, 'v' => 474, 'a' => $x1];
    $pdf->rect($x0, $y, $x1 - $x0, 22, [16, 32, 26], null);
    $hy = $y + 15;
    $pdf->text($x0 + 8, $hy, $L('desc'), 9, true, [255, 255, 255]);
    $pdf->text($cols['q'], $hy, $L('qty'), 9, true, [255, 255, 255], 'r');
    $pdf->text($cols['u'], $hy, $L('unit'), 9, true, [255, 255, 255], 'r');
    $pdf->text($cols['v'], $hy, $L('vat'), 9, true, [255, 255, 255], 'r');
    $pdf->text($cols['a'] - 8, $hy, $L('amount'), 9, true, [255, 255, 255], 'r');
    $y += 22;
    foreach ($snap['lines'] as $ln) {
        $wr = $pdf->wrap($ln['desc'], 262, 9.5); $h = max(26, count($wr) * 12 + 14);
        $ty = $y + 17; foreach ($wr as $w) { $pdf->text($x0 + 8, $ty, $w, 9.5, false, $var); $ty += 12; }
        $qty = max(1, (int)$ln['qty']); $unit = (int)round($ln['ht_c'] / $qty);
        $pdf->text($cols['q'], $y + 17, (string)$qty, 9.5, false, $var, 'r');
        $pdf->text($cols['u'], $y + 17, $m($unit), 9.5, false, $var, 'r');
        $pdf->text($cols['v'], $y + 17, rtrim(rtrim(number_format((float)$ln['rate'], 2, ',', ''), '0'), ',') . ' %', 9.5, false, $var, 'r');
        $pdf->text($cols['a'] - 8, $y + 17, $m((int)$ln['ht_c']), 9.5, true, $var, 'r');
        $y += $h; $pdf->line($x0, $y, $x1, $y, [215, 210, 198]);
    }
    $y += 18;
    // totales (derecha)
    $totTop = $y;
    $t = $snap['totals']; $tx = 340; $row = function (string $l, string $v, bool $bold = false, float $size = 10) use (&$y, $pdf, $tx, $x1, $ink, $var) {
        $pdf->text($tx, $y, $l, $size, $bold, $ink); $pdf->text($x1 - 8, $y, $v, $size, $bold, $var, 'r'); $y += $size + 7; };
    $row($L('total_ht'), $m($t['ht_c']));
    $rate = (float)($snap['lines'][0]['rate'] ?? 0);
    $row($L('vat_line') . ' ' . rtrim(rtrim(number_format($rate, 2, ',', ''), '0'), ',') . ' %', $m($t['vat_c']));
    if ($t['tourist_c'] != 0) $row($L('tourist'), $m($t['tourist_c']));
    $pdf->line($tx, $y - 4, $x1, $y - 4, [150, 150, 140]); $y += 6;
    $pdf->rect($tx - 8, $y - 15, $x1 - $tx + 8, 28, $paper, null);
    $pdf->text($tx, $y + 3, $L('total_ttc'), 11, true, $ink); $pdf->text($x1 - 8, $y + 3, $m($t['ttc_c']), 12, true, $var, 'r'); $y += 30;
    if (!$isCredit) {
        $total = (int)$b['total_c']; $paidTot = (int)$b['paid_before_c'] + (int)$t['ttc_c'];
        if ($total > 0 && $total !== (int)$t['ttc_c']) {
            if ((int)$b['paid_before_c'] > 0) $row($L('already'), $m((int)$b['paid_before_c']), false, 9.5);
            $row($L('booking_total'), $m($total), false, 9.5);
            $rest = $total - $paidTot; if ($rest > 0) $row($L('rest'), $m($rest), true, 10);
        }
    }
    // pago (izquierda), a la altura de los totales
    $p = $snap['payment']; $left = [];
    if ($isCredit) $left[] = [$L('reason'), (string)($snap['reason'] ?? '')];
    else {
        $left[] = [$L('method'), $L($p['method'] === 'card' ? 'card' : ($p['method'] === 'onsite' ? 'onsite' : 'testpay'))];
        if ($p['paid_at']) $left[] = [$L('date'), fdate(substr($p['paid_at'], 0, 10))];
        if ($p['tx']) $left[] = [$L('tx'), $p['tx']];
    }
    $startY = $totTop - 4;
    $pdf->text(40, $startY, mb_strtoupper($L('payment')), 8, true, $soft); $startY += 14;
    foreach ($left as $l) foreach ($pdf->wrap($l[0] . ' : ' . $l[1], 270, 9.5) as $w) { $pdf->text(40, $startY, $w, 9.5, false, $var); $startY += 12; }
    $noteY = max($y, $startY) + 8;
    $notes = array_filter([$snap['vat_note'] ?: ($rate <= 0 ? $L('vat_none') : ''), $p['note']]);
    foreach ($notes as $nt) foreach ($pdf->wrap($nt, SvPdf::W - 80, 8.5) as $w) { $pdf->text(40, $noteY, $w, 8.5, false, $hl && $nt !== $L('vat_none') ? $edt : $soft); $noteY += 11; }
    if (!empty($snap['test'])) $pdf->text(SvPdf::W / 2, 640, $L('test'), 30, true, [238, 214, 206], 'c');
    // pie legal
    $ids = [];
    foreach ([['ice', 'ICE'], ['if', 'IF'], ['rc', 'RC'], ['patente', 'Patente'], ['cnss', 'CNSS'], ['licence', 'Licence']] as [$k, $lb]) if (!empty($s[$k])) $ids[] = $lb . ' ' . $s[$k] . ($k === 'rc' && !empty($s['rc_ville']) ? ' ' . $s['rc_ville'] : '');
    $foot = trim($s['raison'] . ($s['forme'] && stripos($s['raison'], $s['forme']) === false ? ' ' . $s['forme'] : '') . ($s['capital'] ? ' au capital de ' . $s['capital'] : '') . ' - ' . $s['adresse'], ' -');
    $fl = array_merge($pdf->wrap($foot, SvPdf::W - 80, 8), $pdf->wrap(implode(' · ', $ids), SvPdf::W - 80, 8), $s['footer_extra'] ? $pdf->wrap($s['footer_extra'], SvPdf::W - 80, 8) : []);
    $fy = 806 - count($fl) * 10;
    $pdf->line(40, $fy - 8, SvPdf::W - 40, $fy - 8, [200, 195, 180]);
    foreach ($fl as $w) { $pdf->text(SvPdf::W / 2, $fy, $w, 8, false, $hl ? $edt : $soft, 'c'); $fy += 10; }
    $pdf->title = $title . ' ' . ($snap['number'] ?? '');
    return $pdf;
}
function invoice_pdf(array $snap): string { unset($snap['_hl']); $d = invoice_draw($snap); return $d->output($d->title); }
function invoice_filename(array $row): string { return $row['number'] . '.pdf'; }
function send_pdf(string $pdf, string $name, bool $inline = false): never {
    header('Content-Type: application/pdf'); header('Content-Length: ' . strlen($pdf)); header('Cache-Control: private, no-store');
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"'); header('X-Content-Type-Options: nosniff');
    echo $pdf; exit;
}

/* ---------- Correos ligados a las facturas ---------- */
function invoice_attach(array $row): array { return [[invoice_filename($row), 'application/pdf', invoice_pdf(invoice_snap($row))]]; }
function invoice_mail_customer(array $b, ?array $row, bool $withVoucher): bool {
    $il = fn(string $l, string $k) => ($l === 'ar' ? ['code' => 'الرمز', 'FA' => 'الفاتورة', 'AV' => 'إشعار الدائن'][$k] ?? null : null) ?? langx('inv')[$l][$k] ?? il($l, $k);
    $lang = site_lang($b['lang']); $T = mail_texts($lang); $test = b_test($b);
    $isCredit = $row && $row['type'] === 'AV';
    $title = $withVoucher ? $T['voucher_title'] : ($isCredit ? $T['credit_title'] : $T['invoice_title']);
    $intro = $withVoucher ? $T['voucher_intro'] : ($isCredit ? $T['credit_intro'] : $T['invoice_intro']);
    // sin factura (error al emitirla) el cliente recibe igualmente el bono, sin la frase que promete un adjunto
    if ($withVoucher && !$row) $intro = preg_replace('/\s*[^.!?。]*(PDF)[^.!?。]*[.!?。]?\s*$/u', '', $intro) ?: $intro;
    $rows = $withVoucher ? voucher_lines($b, $lang) : [[$il($lang, $isCredit ? 'AV' : 'FA'), $row['number']], [$T['ref'], $b['ref']]];
    if ($withVoucher) { if (!empty($b['code'])) $rows[] = [$il($lang, 'code'), (string)$b['code']]; if ($row) $rows[] = [$il($lang, 'FA'), $row['number']]; }
    $V = mail_vars_real($b, $row); $titleH = h(mail_fill_text($title, $V));
    $k = book_k($b['ref']);
    $btns = '';
    if ($row) $btns .= mail_button(admin_base() . '/api/booking/' . $b['ref'] . '/invoice/' . $row['number'] . '.pdf?k=' . $k, $T['btn_invoice'] ?? 'PDF');
    $ctr = $withVoucher && ($b['status'] ?? '') === 'paid' ? rent_contract_attach($b) : [];   // location de voitures : le contrat accompagne le bon
    if ($ctr) $btns .= mail_button(rent_contract_url($b), rent_contract_label($lang), false);
    if ($withVoucher && ($b['status'] ?? '') === 'paid') $btns .= mail_button(dgm_manage_url($b), dgm_t($lang, 'manage'), false);   // DGM : modifier ou annuler depuis le courriel de confirmation
    $inner = '<p style="margin:0 0 10px">' . h($T['hello']) . ' ' . h($b['customer_name']) . ',</p><p style="margin:0">' . mail_fill($intro, $V) . '</p>' . mail_table($rows)
      . ($btns !== '' ? '<p style="margin:20px 0 6px">' . $btns . '</p>' : '')
      . '<p style="margin:14px 0 0;font-size:14px"><a href="' . h(public_base() . lang_prefix($lang) . '/annulation') . '" style="color:#8F3B1F">' . h($T['btn_policy']) . '</a></p>'
      . ($test ? '<p style="background:#fff3cd;color:#5c4a00;padding:10px 14px;border-radius:4px;font-size:13px;margin:16px 0 0">TEST : aucun paiement réel.</p>' : '');
    $text = $T['hello'] . ' ' . $b['customer_name'] . ",\n\n" . mail_fill_text($intro, $V) . "\n\n"; foreach ($rows as $r) $text .= $r[0] . ' : ' . $r[1] . (isset($r[2]) ? ' ' . $r[2] : '') . "\n";
    if ($row) $text .= "\n" . ($T['btn_invoice'] ?? 'PDF') . ' : ' . admin_base() . '/api/booking/' . $b['ref'] . '/invoice/' . $row['number'] . '.pdf?k=' . $k . "\n";
    if ($ctr) $text .= "\n" . rent_contract_label($lang) . ' : ' . rent_contract_url($b) . "\n";
    if ($withVoucher && ($b['status'] ?? '') === 'paid') $text .= "\n" . dgm_t($lang, 'manage') . ' : ' . dgm_manage_url($b) . "\n";
    $text .= "\n" . mail_fill_text($T['closing'], $V) . "\n" . mail_fill_text($T['footer_note'], $V) . "\n"; $title = mail_fill_text($title, $V);
    $subject = ($test ? '[TEST] ' : '') . ($withVoucher ? $b['ref'] . ' · ' . $title : $title . ' ' . $row['number']);
    $html = mail_layout($title, $inner, $lang, $V, false, $titleH);
    $reply = bureau_get('fiscal')['email'] ?: manager_mail();
    $ok = mailer_send($b['email'], $subject, $text, $html, ['attach' => array_merge($row ? invoice_attach($row) : [], $ctr), 'replyTo' => $reply]);
    if (!$ok && ($row || $ctr) && $withVoucher) { // el adjunto puede ser lo que bloquea el envio: se reenvia sin PDF (el boton de descarga sigue en el cuerpo)
        audit('email_erreur', null, 'booking', $b['ref'], 'Envoi avec PDF refusé (' . mail_error() . '), nouvel essai sans pièce jointe.');
        $ok = mailer_send($b['email'], $subject, $text, $html, ['replyTo' => $reply]);
    }
    if ($ok && $row) q('UPDATE invoices SET mailed_at=? WHERE id=?', [now_utc(), $row['id']]);
    elseif (!$ok) audit('email_erreur', null, 'booking', $b['ref'], ($row ? 'Facture ' . $row['number'] : 'Bon') . ' : ' . mail_error());
    return $ok;
}
function invoice_mail_team(array $b, array $row): void {
    $to = recipients_for($b, 'invoice'); if (!$to) return;
    $kind = $row['type'] === 'AV' ? 'Avoir' : 'Facture'; $test = (bool)$row['test'];
    $rows = [[$kind, $row['number']], ['Réservation', $b['ref'] . ' · ' . ($b['code'] ?? '')], ['Client', $b['customer_name'] . ' · ' . $b['email']], ['Service', $row['item_label']], ['Ville', $row['city']], ['Montant TTC', fmoney((int)$row['ttc_c'], $row['currency'])]];
    $inner = '<p style="margin:0">Copie du document envoyé au client (PDF en pièce jointe).</p>' . mail_table($rows) . '<p><a href="' . h(admin_base() . '/bureaucratie/facture/' . $row['number']) . '" style="color:#1F6B4F">Ouvrir dans l\'administration</a></p>';
    $text = "$kind {$row['number']}\n"; foreach ($rows as $r) $text .= $r[0] . ' : ' . $r[1] . "\n"; $text .= admin_base() . '/bureaucratie/facture/' . $row['number'];
    if (!mailer_send($to, ($test ? '[TEST] ' : '') . "$kind {$row['number']} · {$b['customer_name']}", $text, mail_layout($kind . ' ' . $row['number'], $inner), ['attach' => invoice_attach($row)])) audit('email_erreur', null, 'booking', $b['ref'], 'Copie équipe ' . $row['number'] . ' : ' . mail_error());
}

/** Paso comun tras un pago verificado: factura + correo al cliente (bono + PDF) + copia al equipo. */
function invoice_after_payment(array $b, string $stage = 'pay'): void {
    try {
        $row = invoice_issue($b, $stage);
        if (!$row) return;
        $b = booking_get($b['ref']);
        if (!$row['mailed_at']) invoice_mail_customer($b, $row, $stage === 'pay');
        invoice_mail_team($b, $row);
        audit('facture_emise', null, 'booking', $b['ref'], $row['number'] . ' · ' . fmoney((int)$row['ttc_c'], $row['currency']));
    } catch (Throwable $e) {
        audit('facture_erreur', null, 'booking', $b['ref'], inv_err($e));
        if ($stage === 'pay') send_voucher($b); // sin factura el cliente recibe igualmente su bono
    }
}
/** Tras un reembolso: abono por todo lo facturado y no abonado. */
function invoice_after_refund(array $b, ?array $u): void {
    foreach (invoices_of($b) as $inv) {
        if ($inv['type'] !== 'FA') continue;
        if ((int)$inv['ttc_c'] - invoice_credited($inv['number']) <= 0) continue;
        try {
            $av = invoice_credit($inv, 0, 'Remboursement du client');
            audit('avoir_emis', $u, 'booking', $b['ref'], $av['number'] . ' sur ' . $inv['number']);
            $bb = booking_get($b['ref']); invoice_mail_customer($bb, $av, false); invoice_mail_team($bb, $av);
        } catch (Throwable $e) { audit('facture_erreur', $u, 'booking', $b['ref'], 'Avoir : ' . mb_substr($e->getMessage(), 0, 300)); }
    }
}

/* ---------- Filet de securite : un paiement encaisse ne reste jamais sans facture ---------- */
function inv_err(Throwable $e): string { return mb_substr(get_class($e) . ' : ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')', 0, 600); }
/** Reservas con dinero cobrado y sin la factura que les toca (pago, y saldo si ya se cobro). [[booking,stage], ...] */
function invoices_missing(int $limit = 50): array {
    ensure_bureau_schema(); ensure_collect_columns(); third_schema(); $o = [];
    $rows = q("SELECT b.* FROM bookings b WHERE b.status='paid' AND b.paid_c>0 AND NOT EXISTS (SELECT 1 FROM invoices i WHERE i.booking_id=b.id AND i.type='FA' AND i.stage='pay') ORDER BY b.id LIMIT " . (int)$limit)->fetchAll();
    foreach ($rows as $b) $o[] = [booking_get($b['ref']) ?: $b, 'pay'];
    $rows = q("SELECT b.* FROM bookings b WHERE b.status='paid' AND b.balance_paid_at IS NOT NULL AND COALESCE(b.balance_how,'')<>'third' AND NOT EXISTS (SELECT 1 FROM svc_third t WHERE t.ref=b.ref AND t.took=1 AND t.at_ts>?) AND b.paid_c<b.total_c AND NOT EXISTS (SELECT 1 FROM invoices i WHERE i.booking_id=b.id AND i.type='FA' AND i.stage='balance') ORDER BY b.id LIMIT " . (int)$limit, [gmdate('Y-m-d H:i:s', time() - 60 * THIRD_WAIT)])->fetchAll();
    foreach ($rows as $b) $o[] = [booking_get($b['ref']) ?: $b, 'balance'];
    return $o;
}
/** Emite (idempotente) las facturas que faltan y envia el correo si no salio. Devuelve [emitidas, fallos]. */
function invoices_sweep(int $limit = 10, ?array $u = null): array {
    $ok = 0; $ko = 0;
    try { $list = invoices_missing($limit); } catch (Throwable $e) { audit('facture_erreur', $u, '', '', 'Contrôle des factures : ' . inv_err($e)); return [0, 1]; }
    foreach ($list as [$b, $stage]) {
        try {
            $row = invoice_issue($b, $stage); if (!$row) { $ko++; continue; }
            $bb = booking_get($b['ref']);
            if (!$row['mailed_at']) invoice_mail_customer($bb, $row, $stage === 'pay');
            invoice_mail_team($bb, $row);
            audit('facture_emise', $u, 'booking', $b['ref'], $row['number'] . ' (rattrapage automatique)');
            $ok++;
        } catch (Throwable $e) { $ko++; audit('facture_erreur', $u, 'booking', $b['ref'], 'Rattrapage ' . $stage . ' : ' . inv_err($e)); }
    }
    return [$ok, $ko];
}
/** Bouton manuel: emite lo que falte para esta reserva y reenvia el correo si nunca salio. Devuelve un mensaje. */
function invoice_regenerate(array $b, ?array $u): array {
    ensure_bureau_schema(); $b = booking_get($b['ref']); $made = []; $err = '';
    foreach (['pay' => $b['status'] === 'paid' && (int)$b['paid_c'] > 0, 'balance' => $b['status'] === 'paid' && !empty($b['balance_paid_at']) && ($b['balance_how'] ?? '') !== 'third' && (int)$b['paid_c'] < (int)$b['total_c']] as $stage => $due) {
        if (!$due) continue;
        try {
            $had = (bool)q('SELECT 1 FROM invoices WHERE uniq=?', ['FA:' . $b['id'] . ':' . $stage])->fetch();
            $row = invoice_issue($b, $stage);
            if ($row && !$row['mailed_at']) invoice_mail_customer(booking_get($b['ref']), $row, $stage === 'pay');
            if ($row && !$had) { invoice_mail_team(booking_get($b['ref']), $row); audit('facture_emise', $u, 'booking', $b['ref'], $row['number'] . ' (émise à la main)'); $made[] = $row['number']; }
        } catch (Throwable $e) { $err = inv_err($e); audit('facture_erreur', $u, 'booking', $b['ref'], 'Bouton facture ' . $stage . ' : ' . $err); }
    }
    return $err !== '' ? ['err' => 'La facture n\'a pas pu être émise : ' . $err] : ['ok' => $made ? 'Facture émise et envoyée : ' . implode(', ', $made) . '.' : 'Toutes les factures existent déjà (rien à émettre). Le courriel au client a été renvoyé s\'il n\'était pas parti.'];
}
