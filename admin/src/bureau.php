<?php
declare(strict_types=1);
/* Bureaucratie : datos fiscales, codigos de reserva tipo matricula, destinatarios de correos,
   envio de correos (mail() o SMTP) y plantilla. La emision de facturas esta en invoice.php. */

const BUREAU_EVENTS = ['booking' => 'Nouvelle réservation payée', 'invoice' => 'Copie des factures et avoirs', 'alert' => 'Alertes (paiement double, anomalie, conflit de dates)'];

/* ---------- Esquema ---------- */
function create_bureau_schema(): void {
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $txt = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $p = db();
    $p->exec("CREATE TABLE IF NOT EXISTS bureau_cfg (k VARCHAR(32) NOT NULL PRIMARY KEY, data $txt NOT NULL, updated_at VARCHAR(19) NOT NULL, updated_by VARCHAR(40) NOT NULL DEFAULT '')$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS invoices (id $ai, number VARCHAR(30) NOT NULL UNIQUE, type VARCHAR(2) NOT NULL, test TINYINT NOT NULL DEFAULT 0, series_year INT NOT NULL, seq INT NOT NULL,
      booking_id INT NOT NULL, booking_ref VARCHAR(20) NOT NULL, code VARCHAR(40) NOT NULL DEFAULT '', stage VARCHAR(8) NOT NULL DEFAULT '', uniq VARCHAR(40) NULL UNIQUE, credit_of VARCHAR(30) NULL,
      issued_at VARCHAR(19) NOT NULL, issued_date VARCHAR(10) NOT NULL, currency VARCHAR(3) NOT NULL, ht_c INT NOT NULL, vat_c INT NOT NULL, tourist_c INT NOT NULL DEFAULT 0, ttc_c INT NOT NULL,
      client_name VARCHAR(120) NOT NULL, client_email VARCHAR(160) NOT NULL, city VARCHAR(60) NOT NULL DEFAULT '', item_key VARCHAR(100) NOT NULL DEFAULT '', item_label VARCHAR(200) NOT NULL DEFAULT '',
      kind VARCHAR(12) NOT NULL DEFAULT '', lang VARCHAR(2) NOT NULL DEFAULT 'fr', data $txt NOT NULL, sha VARCHAR(64) NOT NULL, mailed_at VARCHAR(19) NULL)$eng");
    foreach (['CREATE INDEX idx_inv_date ON invoices (issued_date)', 'CREATE INDEX idx_inv_booking ON invoices (booking_id)', 'CREATE INDEX idx_inv_code ON invoices (code)'] as $ix) { try { $p->exec($ix); } catch (Throwable $e) {} }
    $p->exec("CREATE TABLE IF NOT EXISTS inv_seq (k VARCHAR(40) NOT NULL PRIMARY KEY, n INT NOT NULL)$eng");
    bureau_columns();
}
function bureau_columns(): void {
    $p = db();
    try { $p->query('SELECT code FROM bookings LIMIT 1'); } catch (Throwable $e) {
        try { $p->exec('ALTER TABLE bookings ADD COLUMN code VARCHAR(40) NULL'); } catch (Throwable $e2) {}
        try { $p->exec('CREATE UNIQUE INDEX uq_bookings_code ON bookings (code)'); } catch (Throwable $e2) {}
    }
    try { $p->query('SELECT email FROM users LIMIT 1'); } catch (Throwable $e) { try { $p->exec("ALTER TABLE users ADD COLUMN email VARCHAR(160) NOT NULL DEFAULT ''"); } catch (Throwable $e2) {} }
}
function ensure_bureau_schema(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    ensure_booking_schema();
    $p = db();
    try { $p->query('SELECT 1 FROM bureau_cfg LIMIT 1'); $p->query('SELECT 1 FROM invoices LIMIT 1'); $p->query('SELECT 1 FROM inv_seq LIMIT 1'); } catch (Throwable $e) { try { create_bureau_schema(); } catch (Throwable $e2) {} }
    bureau_columns();
    try { code_backfill(); } catch (Throwable $e) {}
}

/* ---------- Configuracion (tabla clave/valor, fuera del catalogo publico) ---------- */
function bureau_defaults(): array {
    $site = []; try { $site = doc_get('site', 'main') ?? []; } catch (Throwable $e) {}
    $cut = fn($s) => trim((string)$s);
    return [
        'fiscal' => [
            'raison' => $cut($site['raison'] ?? 'Sabor Voyages'), 'forme' => '', 'capital' => '', 'adresse' => $cut($site['addr'] ?? ''), 'ville' => 'Marrakech', 'pays' => 'Maroc',
            'tel' => $cut($site['tel1'] ?? ''), 'email' => 'saborvoyage@gmail.com', 'site' => 'saborvoyage.com',
            'ice' => $cut($site['ice'] ?? ''), 'if' => '', 'rc' => $cut($site['rc'] ?? ''), 'rc_ville' => 'Marrakech', 'patente' => '', 'cnss' => '', 'licence' => $cut($site['licence'] ?? ''),
            'vat_acc' => 0.0, 'vat_exc' => 0.0, 'vat_transfer' => 0.0, 'vat_note' => '', 'vat_ok' => false, 'tourist_tax' => 0.0,
            'payment_note' => '', 'footer_extra' => '',
        ],
        'numbering' => ['prefix_fa' => 'FA', 'prefix_av' => 'AV', 'digits' => 6],
        'codes' => ['prefix' => 'SV', 'basis' => 'service', 'types' => ['acc' => 'L', 'exc' => 'E', 'transfer' => 'T'], 'cities' => [], 'items' => [], 'years' => [], 'months' => []],
        'mail' => [],
        'recipients' => ['scopes' => []],
    ];
}
function bureau_get(string $k): array {
    if (isset($GLOBALS['__bc'][$k])) return $GLOBALS['__bc'][$k];
    $def = bureau_defaults()[$k] ?? [];
    $r = q('SELECT data FROM bureau_cfg WHERE k=?', [$k])->fetch();
    $v = $r ? (json_decode((string)$r['data'], true) ?: []) : [];
    return $GLOBALS['__bc'][$k] = array_replace_recursive($def, $v) + $def;
}
function bureau_put(string $k, array $v, string $by): void {
    unset($GLOBALS['__bc'][$k]);
    $j = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (q('SELECT 1 FROM bureau_cfg WHERE k=?', [$k])->fetch()) q('UPDATE bureau_cfg SET data=?, updated_at=?, updated_by=? WHERE k=?', [$j, now_utc(), $by, $k]);
    else q('INSERT INTO bureau_cfg (k,data,updated_at,updated_by) VALUES (?,?,?,?)', [$k, $j, now_utc(), $by]);
}

/** Lista de campos que faltan para que una factura sea valida en Marruecos. */
function fiscal_missing(): array {
    $f = bureau_get('fiscal'); $m = [];
    foreach (['raison' => 'Raison sociale', 'adresse' => 'Adresse', 'ice' => 'ICE', 'if' => 'Identifiant fiscal (IF)', 'rc' => 'Registre du commerce (RC)', 'patente' => 'Taxe professionnelle (patente)'] as $k => $l) if (trim((string)$f[$k]) === '') $m[] = $l;
    if (empty($f['vat_ok'])) $m[] = 'Taux de TVA (à valider avec votre comptable)';
    return $m;
}

/* ---------- Codigos de reserva tipo matricula ---------- */
function ascii_up(string $s): string { $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s); return strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $t === false ? $s : $t)); }
const CITY_DEFAULTS = ['MARRAKECH' => 'MR', 'TANGER' => 'TN', 'CASABLANCA' => 'CS', 'AGADIR' => 'AG', 'FES' => 'FS', 'RABAT' => 'RB', 'ESSAOUIRA' => 'ES', 'OUARZAZATE' => 'OZ', 'CHEFCHAOUEN' => 'CH', 'MERZOUGA' => 'MZ', 'MEKNES' => 'MK', 'TETOUAN' => 'TT', 'OUKAIMEDEN' => 'OK'];

/** Datos de servicio de una reserva: clave estable, ciudad y nombre, usados para el codigo y para filtrar. */
function booking_item_meta(array $b): array {
    $d = $b['d'] ?? (json_decode((string)($b['details'] ?? ''), true) ?: []);
    $agency = (string)(bureau_get('fiscal')['ville'] ?? 'Marrakech');
    if ($b['kind'] === 'acc') {
        $city = $agency; $name = $b['item_label'];
        foreach (doc_all()['acc'] as $r) if ($r['id'] === $b['item_id']) { $city = trim(explode(',', (string)($r['loc'] ?? ''))[0]) ?: $agency; $name = $r['name']; }
        return ['key' => 'acc:' . $b['item_id'] . '--' . $b['unit_id'], 'city' => $city, 'name' => $name];
    }
    if ($b['kind'] === 'exc') {
        $city = $agency; foreach (doc_all()['exc'] as $r) if ($r['id'] === $b['item_id']) $city = trim((string)($r['city'] ?? '')) ?: $agency;
        return ['key' => 'exc:' . $b['item_id'], 'city' => $city, 'name' => $b['item_label']];
    }
    $tk = ($d['tkind'] ?? 'air') === 'city' ? 'city' : 'air';
    return ['key' => 'transfer:' . $tk, 'city' => trim((string)($d['from']['city'] ?? '')) ?: $agency, 'name' => $tk === 'city' ? 'Transfert ville' : 'Transfert aéroport'];
}
/** Devuelve [tipo, ciudad, item] y guarda en la tabla los codigos nuevos para que no cambien nunca. */
function code_tables_for(array $b): array {
    $cfg = bureau_get('codes'); $m = booking_item_meta($b); $dirty = false;
    $type = $cfg['types'][$b['kind']] ?? strtoupper(substr($b['kind'], 0, 1));
    $cn = ascii_up($m['city']); $city = $cfg['cities'][$m['city']] ?? null;
    if (!$city) {
        $city = CITY_DEFAULTS[$cn] ?? substr($cn . 'XX', 0, 2);
        $used = array_values($cfg['cities']); $base = $city; $i = 1;
        while (in_array($city, $used, true)) $city = substr($base, 0, 1) . chr(64 + (++$i));
        $cfg['cities'][$m['city']] = $city; $dirty = true;
    }
    $item = $cfg['items'][$m['key']]['code'] ?? null;
    if (!$item) {
        if ($b['kind'] === 'transfer') $item = $m['key'] === 'transfer:city' ? 'VIL' : 'AER';
        elseif ($b['kind'] === 'acc') {
            $w = preg_split('/\s+/', trim($m['name'])); $base = substr(ascii_up(end($w) ?: $m['name']) . 'XXX', 0, 3);
            $n = 0; foreach (doc_all()['acc'] as $r) if ($r['id'] === $b['item_id']) foreach ($r['units'] ?? [] as $i => $u) if (($u['id'] ?? '') === $b['unit_id']) $n = $i + 1;
            $item = $base . ($n ?: 1);
        } else $item = substr(ascii_up($m['name']) . 'XXX', 0, 3);
        $used = array_column($cfg['items'], 'code'); $base = $item; $i = 1;
        while (in_array($item, $used, true)) $item = $base . (++$i);
        $cfg['items'][$m['key']] = ['code' => $item, 'name' => $m['name'], 'city' => $m['city']]; $dirty = true;
    } elseif (empty($cfg['items'][$m['key']]['name'])) { $cfg['items'][$m['key']]['name'] = $m['name']; $dirty = true; }
    if ($dirty) { bureau_put('codes', $cfg, 'auto'); }
    return [$type, $city, $item, $cfg];
}
function code_date_part(string $ymd, array $cfg): string {
    [$y, $m, $d] = explode('-', $ymd);
    return ($cfg['years'][$y] ?? substr($y, 2)) . ($cfg['months'][ltrim($m, '0')] ?? $m) . $d;
}
function booking_code_build(array $b): string {
    [$type, $city, $item, $cfg] = code_tables_for($b);
    $day = $cfg['basis'] === 'booking' ? substr((new DateTime($b['created_at'] . ' UTC'))->setTimezone(new DateTimeZone('Africa/Casablanca'))->format('Y-m-d'), 0, 10) : ($b['starts_on'] ?: today_ma());
    $pre = $cfg['prefix'] . '-' . $type . $city . '-' . $item . '-' . code_date_part($day, $cfg) . '-';
    $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $pre) . '%';
    $n = (int)q("SELECT COUNT(*) c FROM bookings WHERE code LIKE ? ESCAPE '\\'", [$like])->fetch()['c'];
    for ($t = 0; $t < 30; $t++) {
        $c = $pre . str_pad((string)($n + 1 + $t), 3, '0', STR_PAD_LEFT);
        if (!q('SELECT 1 FROM bookings WHERE code=?', [$c])->fetch()) return $c;
    }
    return $pre . strtoupper(bin2hex(random_bytes(2)));
}
function booking_code_assign(array $b): string {
    if (!empty($b['code'])) return $b['code'];
    for ($t = 0; $t < 5; $t++) {
        $c = booking_code_build($b);
        try { q('UPDATE bookings SET code=? WHERE id=? AND (code IS NULL OR code=?)', [$c, $b['id'], '']); return $c; } catch (Throwable $e) { /* carrera en el unico: otro numero */ }
    }
    return '';
}
function code_backfill(): void {
    static $ran = false; if ($ran) return; $ran = true;
    foreach (q("SELECT * FROM bookings WHERE code IS NULL OR code='' ORDER BY id LIMIT 200")->fetchAll() as $b) { $b['d'] = json_decode((string)$b['details'], true) ?: []; booking_code_assign($b); }
}
/** Interpreta un codigo: util para la tabla de ayuda y la busqueda. */
function code_explain(string $code): array {
    $cfg = bureau_get('codes'); $o = [];
    if (!preg_match('/^' . preg_quote($cfg['prefix'], '/') . '-([A-Z0-9])([A-Z0-9]{2})-([A-Z0-9]+)-([A-Z0-9]+)-(\d{3,})$/', $code, $m)) return [];
    $o['Type'] = array_search($m[1], $cfg['types'], true) ?: $m[1];
    $o['Ville'] = array_search($m[2], $cfg['cities'], true) ?: $m[2];
    foreach ($cfg['items'] as $k => $it) if ($it['code'] === $m[3]) $o['Service'] = $it['name'] ?? $k;
    return $o;
}

/* ---------- Destinatarios ---------- */
function team_users(): array { return q("SELECT id,username,name,role,email FROM users WHERE active=1 ORDER BY id")->fetchAll(); }
function scope_keys(array $b): array {
    $m = booking_item_meta($b);
    return [$m['key'], 'k:' . $b['kind'], '*'];
}
function recipients_for(array $b, string $event): array {
    $cfg = bureau_get('recipients')['scopes'] ?? [];
    $ids = null;
    foreach (scope_keys($b) as $k) if (isset($cfg[$k][$event]) && is_array($cfg[$k][$event])) { $ids = $cfg[$k][$event]; break; }
    $mails = [];
    if ($ids !== null) foreach (team_users() as $u) if (in_array((int)$u['id'], array_map('intval', $ids), true) && filter_var($u['email'], FILTER_VALIDATE_EMAIL)) $mails[] = $u['email'];
    if (!$mails && $ids === null) { $m = manager_mail(); if ($m) $mails[] = $m; }
    return array_values(array_unique($mails));
}

/* ---------- Correo: mail() o SMTP ---------- */
function mail_error(?string $set = null): string { static $e = ''; if ($set !== null) $e = $set; return $e; }
function mail_from_addr(): string { return (string)(cfg()['mail_from'] ?? 'noreply@saborvoyage.com'); }
function mime_build(string $from, string $text, string $html, array $attach): array {
    $bd = 'sv' . bin2hex(random_bytes(8)); $bd2 = 'sa' . bin2hex(random_bytes(8));
    $alt = "--$bd2\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
         . "--$bd2\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$bd2--\r\n";
    $hdr = ['From: =?UTF-8?B?' . base64_encode('Sabor Voyages') . "?= <$from>", 'MIME-Version: 1.0'];
    if (!$attach) { $hdr[] = "Content-Type: multipart/alternative; boundary=\"$bd2\""; return [$hdr, $alt]; }
    $hdr[] = "Content-Type: multipart/mixed; boundary=\"$bd\"";
    $body = "--$bd\r\nContent-Type: multipart/alternative; boundary=\"$bd2\"\r\n\r\n$alt";
    foreach ($attach as $a) {
        $nm = preg_replace('/[^A-Za-z0-9._-]/', '_', $a[0]);
        $body .= "--$bd\r\nContent-Type: {$a[1]}; name=\"$nm\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$nm\"\r\n\r\n" . chunk_split(base64_encode($a[2]));
    }
    return [$hdr, $body . "--$bd--\r\n"];
}
function smtp_read($fp): array {
    $all = ''; $code = 0;
    while (($l = fgets($fp, 1024)) !== false) { $all .= $l; $code = (int)substr($l, 0, 3); if (strlen($l) < 4 || $l[3] !== '-') break; }
    return [$code, $all];
}
function smtp_cmd($fp, string $c, array $ok): string {
    if ($c !== '') fwrite($fp, $c . "\r\n");
    [$code, $all] = smtp_read($fp);
    if (!in_array($code, $ok, true)) throw new RuntimeException('SMTP ' . $code . ' ' . trim(substr($all, 0, 160)));
    return $all;
}
function smtp_send(array $s, string $from, array $to, string $raw): void {
    $sec = strtolower((string)($s['secure'] ?? 'ssl')); $port = (int)($s['port'] ?? ($sec === 'ssl' ? 465 : 587));
    $fp = @stream_socket_client(($sec === 'ssl' ? 'ssl://' : 'tcp://') . $s['host'] . ':' . $port, $en, $es, 15);
    if (!$fp) throw new RuntimeException("SMTP connexion impossible ($es)");
    stream_set_timeout($fp, 20);
    try {
        smtp_cmd($fp, '', [220]);
        $host = parse_url(public_base(), PHP_URL_HOST) ?: 'saborvoyage.com';
        smtp_cmd($fp, "EHLO $host", [250]);
        if ($sec === 'tls') {
            smtp_cmd($fp, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('SMTP STARTTLS refusé');
            smtp_cmd($fp, "EHLO $host", [250]);
        }
        if (!empty($s['user'])) {
            smtp_cmd($fp, 'AUTH LOGIN', [334]);
            smtp_cmd($fp, base64_encode((string)$s['user']), [334]);
            smtp_cmd($fp, base64_encode((string)($s['pass'] ?? '')), [235]);
        }
        smtp_cmd($fp, "MAIL FROM:<$from>", [250]);
        foreach ($to as $t) smtp_cmd($fp, "RCPT TO:<$t>", [250, 251]);
        smtp_cmd($fp, 'DATA', [354]);
        $raw = preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $raw));
        fwrite($fp, $raw . "\r\n.\r\n");
        smtp_cmd($fp, '', [250]);
        @smtp_cmd($fp, 'QUIT', [221]);
    } finally { fclose($fp); }
}
/** Envia un correo (HTML + texto, adjuntos opcionales). Devuelve false y deja el motivo en mail_error(). */
function mailer_send($to, string $subject, string $text, string $html, array $opt = []): bool {
    $to = array_values(array_filter(array_map('trim', (array)$to), fn($t) => filter_var($t, FILTER_VALIDATE_EMAIL)));
    if (!$to) { mail_error('sans destinataire'); return false; }
    $from = mail_from_addr();
    [$hdr, $body] = mime_build($from, $text, $html, $opt['attach'] ?? []);
    if (!empty($opt['replyTo']) && filter_var($opt['replyTo'], FILTER_VALIDATE_EMAIL)) $hdr[] = 'Reply-To: ' . $opt['replyTo'];
    $subj = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $smtp = cfg()['smtp'] ?? null;
    try {
        if (is_array($smtp) && !empty($smtp['host'])) {
            $raw = 'Date: ' . date('r') . "\r\nMessage-ID: <" . bin2hex(random_bytes(10)) . '@' . (parse_url(public_base(), PHP_URL_HOST) ?: 'saborvoyage.com') . ">\r\nTo: " . implode(', ', $to) . "\r\nSubject: $subj\r\n" . implode("\r\n", $hdr) . "\r\n\r\n" . $body;
            smtp_send($smtp, $from, $to, $raw);
            mail_error(''); return true;
        }
        $ok = @mail(implode(', ', $to), $subj, $body, implode("\r\n", $hdr));
        mail_error($ok ? '' : 'mail() a refusé le message'); return $ok;
    } catch (Throwable $e) { mail_error($e->getMessage()); return false; }
}

/* ---------- Plantilla de correo ---------- */
function mail_texts(string $lang, bool $defaults = false): array {
    static $D = [
        'fr' => ['voucher_title' => 'Réservation confirmée', 'voucher_intro' => 'Merci pour votre confiance. Votre paiement est bien reçu : voici votre bon de réservation. Votre facture est jointe à ce message en PDF.',
                 'invoice_title' => 'Votre facture', 'invoice_intro' => 'Veuillez trouver ci-joint votre document en PDF. Il reste aussi disponible depuis la page de votre réservation.',
                 'closing' => 'Une question ? Répondez simplement à ce message ou écrivez-nous sur WhatsApp. Nous sommes là avant, pendant et après votre voyage.', 'footer_note' => 'Sabor Voyages · Keep travel simple',
                 'btn_policy' => 'Annulation et remboursement', 'ref' => 'Référence', 'hello' => 'Bonjour', 'balance' => 'Reste à régler sur place', 'credit_title' => 'Votre avoir', 'credit_intro' => 'Votre remboursement a été enregistré. Vous trouverez l\'avoir correspondant en pièce jointe.'],
        'en' => ['voucher_title' => 'Booking confirmed', 'voucher_intro' => 'Thank you for trusting us. Your payment has been received: here is your booking voucher. Your invoice is attached to this message as a PDF.',
                 'invoice_title' => 'Your invoice', 'invoice_intro' => 'Please find your document attached as a PDF. It also stays available from your booking page.',
                 'closing' => 'A question? Just reply to this message or write to us on WhatsApp. We are here before, during and after your trip.', 'footer_note' => 'Sabor Voyages · Keep travel simple',
                 'btn_policy' => 'Cancellation and refunds', 'ref' => 'Reference', 'hello' => 'Hello', 'balance' => 'Balance to pay on site', 'credit_title' => 'Your credit note', 'credit_intro' => 'Your refund has been recorded. The matching credit note is attached.'],
        'es' => ['voucher_title' => 'Reserva confirmada', 'voucher_intro' => 'Gracias por su confianza. Hemos recibido su pago: aquí tiene su bono de reserva. Su factura va adjunta a este mensaje en PDF.',
                 'invoice_title' => 'Su factura', 'invoice_intro' => 'Adjuntamos su documento en PDF. También sigue disponible desde la página de su reserva.',
                 'closing' => '¿Alguna duda? Responda a este mensaje o escríbanos por WhatsApp. Estamos con usted antes, durante y después del viaje.', 'footer_note' => 'Sabor Voyages · Keep travel simple',
                 'btn_policy' => 'Cancelación y reembolso', 'ref' => 'Referencia', 'hello' => 'Hola', 'balance' => 'Pendiente de pago en destino', 'credit_title' => 'Su abono', 'credit_intro' => 'Hemos registrado su reembolso. Adjuntamos el abono correspondiente.'],
    ];
    $lang = isset($D[$lang]) ? $lang : 'fr';
    $edit = $defaults ? [] : (bureau_get('mail')[$lang] ?? []);
    $o = $D[$lang];
    foreach ($o as $k => $v) if (isset($edit[$k]) && trim((string)$edit[$k]) !== '') $o[$k] = trim((string)$edit[$k]);
    return $o;
}
/* ---------- Variables de los textos de correo ----------
   Un texto editable puede contener {variables} de esta lista (y nada más: sin código, sin PHP, sin plantillas).
   Se sustituyen por texto plano ya escapado; una variable desconocida se muestra tal cual en el editor y se deja vacía al enviar. */
const MAIL_VARS = [
    'client' => ['fr' => 'Nom complet du client', 'ex' => 'Camille Exemple'], 'prenom' => ['fr' => 'Prénom du client', 'ex' => 'Camille'],
    'reference' => ['fr' => 'Référence de la réservation', 'ex' => 'SV-LEXEMPLE'], 'code' => ['fr' => 'Code de réservation', 'ex' => 'SV-LMR-MAJ1-261223-001'],
    'service' => ['fr' => 'Logement, excursion ou transfert', 'ex' => 'Anas Majorelle · Appartement 1 Chambre'], 'dates' => ['fr' => 'Date(s) du séjour ou du service', 'ex' => '23/12/2026 - 26/12/2026'],
    'facture' => ['fr' => 'Numéro de la facture ou de l\'avoir', 'ex' => 'FA-2026-000123'], 'montant' => ['fr' => 'Montant du document', 'ex' => '1 500,00 MAD'],
];
function mail_vars_real(array $b, ?array $row): array {
    $name = trim((string)($b['customer_name'] ?? ''));
    $d = !empty($b['starts_on']) ? fdate((string)$b['starts_on']) . (!empty($b['ends_on']) && $b['ends_on'] !== $b['starts_on'] ? ' - ' . fdate((string)$b['ends_on']) : '') : '';
    return ['client' => $name, 'prenom' => (string)(preg_split('/\s+/u', $name)[0] ?? ''), 'reference' => (string)($b['ref'] ?? ''), 'code' => (string)($b['code'] ?? ''), 'service' => (string)($b['item_label'] ?? ''),
            'dates' => $d, 'facture' => (string)($row['number'] ?? ''), 'montant' => $row ? fmoney(abs((int)$row['ttc_c']), (string)$row['currency']) : ''];
}
function mail_vars_sample(): array { return array_map(fn($v) => $v['ex'], MAIL_VARS); }
/** Texte editable -> HTML escapado con las variables sustituidas. En vista previa ($hl) las variables salen en azul. */
function mail_fill(string $s, array $vars, bool $hl = false): string {
    $o = ''; $pos = 0;
    if (preg_match_all('/\{([a-z_]{1,20})\}/', $s, $mm, PREG_OFFSET_CAPTURE)) foreach ($mm[0] as $i => [$tok, $off]) {
        $k = $mm[1][$i][0]; $o .= h(substr($s, $pos, $off - $pos)); $pos = $off + strlen($tok);
        $val = isset(MAIL_VARS[$k]) ? h((string)($vars[$k] ?? '')) : '';
        $o .= $hl ? '<span style="background:#dbe8ff;color:#0b3f9a;border-radius:3px;padding:0 2px">' . ($val !== '' ? $val : h($tok)) . '</span>' : $val;
    }
    return $o . h(substr($s, $pos));
}
function mail_fill_text(string $s, array $vars): string {
    return trim((string)preg_replace_callback('/\{([a-z_]{1,20})\}/', fn($m) => isset(MAIL_VARS[$m[1]]) ? (string)($vars[$m[1]] ?? '') : '', $s));
}
/** Marca un bloque de texto de la empresa (editable) en la vista previa. */
function mail_ed(string $html, bool $hl): string { return $hl ? '<span style="background:#ffe9d2;border-radius:3px;box-shadow:0 0 0 2px #ffe9d2">' . $html . '</span>' : $html; }
/** Variables desconocidas en un texto (para avisar al guardar). */
function mail_unknown_vars(string $s): array { preg_match_all('/\{([a-z_]{1,20})\}/', $s, $m); return array_values(array_unique(array_filter($m[1], fn($k) => !isset(MAIL_VARS[$k])))); }

/** Envoltorio comun de todos los correos: cabecera con logo, contenido, pie con datos de contacto. */
function mail_layout(string $title, string $inner, string $lang = 'fr', array $vars = [], bool $hl = false, ?string $titleHtml = null): string {
    $f = bureau_get('fiscal'); $T = mail_texts($lang);
    $logo = public_base() . '/img/logo.png';
    $ed = fn(string $x) => mail_ed($x, $hl);
    $foot = $ed(h(trim($f['raison'] . ' · ' . $f['adresse'], ' ·')));
    $ids = []; foreach (['ice' => 'ICE', 'rc' => 'RC', 'if' => 'IF'] as $k => $l) if ($f[$k] !== '') $ids[] = $l . ' ' . $ed(h($f[$k]));
    return '<!doctype html><html><body style="margin:0;background:#F4EFE6;font:15px/1.55 Arial,Helvetica,sans-serif;color:#1d2420">'
      . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4EFE6"><tr><td align="center" style="padding:20px 10px">'
      . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:14px;overflow:hidden">'
      . '<tr><td style="background:#10201A;padding:18px 24px"><img src="' . h($logo) . '" alt="Sabor Voyages" width="120" style="display:block;border:0;height:auto"></td></tr>'
      . '<tr><td style="padding:26px 24px 8px"><h1 style="margin:0 0 10px;font-size:22px;color:#10201A">' . ($titleHtml !== null ? $titleHtml : h($title)) . '</h1>' . $inner . '</td></tr>'
      . '<tr><td style="padding:8px 24px 24px"><p style="margin:14px 0 0;color:#56625C;font-size:14px">' . $ed(mail_fill($T['closing'], $vars, $hl)) . '</p></td></tr>'
      . '<tr><td style="background:#10201A;color:#d8d4c6;padding:16px 24px;font-size:12.5px;line-height:1.6">'
      . '<b style="color:#F4B52E">' . $ed(mail_fill($T['footer_note'], $vars, $hl)) . '</b><br>' . $foot
      . ($f['tel'] ? '<br>' . $ed(h($f['tel'])) : '') . ($f['email'] ? ' · <a href="mailto:' . h($f['email']) . '" style="color:#F4B52E;text-decoration:none">' . $ed(h($f['email'])) . '</a>' : '')
      . ($ids ? '<br>' . implode(' · ', $ids) : '') . '</td></tr></table></td></tr></table></body></html>';
}
function mail_table(array $rows, bool $hl = false): string {
    $o = '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;margin:12px 0;border-collapse:collapse">';
    foreach ($rows as $r) $o .= '<tr><td style="padding:7px 12px 7px 0;color:#6b756f;vertical-align:top;border-bottom:1px solid #eee">' . h($r[0]) . '</td><td style="padding:7px 0;border-bottom:1px solid #eee"><b>' . ($hl ? '<span style="background:#dbe8ff;color:#0b3f9a;border-radius:3px;padding:0 2px">' . h($r[1]) . '</span>' : h($r[1])) . '</b></td></tr>';
    return $o . '</table>';
}
