<?php
declare(strict_types=1);
require_once __DIR__ . '/langx.php';
/* Recordatorio al cliente el dia antes + reenvio de la confirmacion por WhatsApp.
   - /cron/rappels?t=<clave> (cron de Hostinger, cada hora): a partir de las 17:00 (hora de Marruecos) envia un correo corto
     a cada cliente cuyo servicio es MANANA. Cada envio queda marcado en la tabla meta (nunca se repite).
   - WhatsApp: enlace wa.me con el mismo contenido que el correo; lo pulsa una persona del equipo (sin cuenta de Meta). */

const REM_FROM_HOUR = 17;

function rem_tomorrow(): string { return (new DateTime('tomorrow', new DateTimeZone('Africa/Casablanca')))->format('Y-m-d'); }
function rem_lang(array $b): string { return site_lang($b['lang'] ?? ''); }
function rem_wa(): string { return trim((string)((doc_get('site', 'main') ?? [])['wa'] ?? '')); }

/** Textos del recordatorio. Cortos a proposito: la gente no lee. */
function rem_texts(string $lang): array {
    static $D = [
        'fr' => ['title' => 'À demain', 'in_acc' => 'Votre séjour commence demain. Arrivée à partir de 15 h 00, départ avant 11 h 00.',
                 'in_transfer' => 'Votre transfert a lieu demain. Soyez prêt quelques minutes avant l\'heure, téléphone à portée de main.',
                 'in_ret' => 'Votre trajet retour a lieu demain. Soyez prêt quelques minutes avant l\'heure, téléphone à portée de main.',
                 'in_chauf' => 'Votre chauffeur privé vous attend demain. Soyez prêt quelques minutes avant l\'heure.',
                 'in_rent' => 'Votre voiture vous attend demain à l\'aéroport. Gardez votre permis et votre pièce d\'identité à portée de main.', 'in_rent_back' => 'Le retour de votre voiture a lieu demain, à l\'aéroport.',
                 'in_exc' => 'Votre excursion a lieu demain. Soyez prêt quelques minutes avant l\'heure de prise en charge.',
                 'late' => 'Un retard ou un imprévu ? Écrivez-nous sur WhatsApp.', 'subject' => 'Demain', 'hello' => 'Bonjour', 'confirm' => 'Réservation confirmée', 'bye' => 'Sabor Voyage · Keep travel simple', 'bill' => 'Votre facture :'],
        'en' => ['title' => 'See you tomorrow', 'in_acc' => 'Your stay starts tomorrow. Check-in from 3:00 pm, check-out by 11:00 am.',
                 'in_transfer' => 'Your transfer is tomorrow. Please be ready a few minutes early, phone at hand.',
                 'in_ret' => 'Your return trip is tomorrow. Please be ready a few minutes early, phone at hand.',
                 'in_chauf' => 'Your private driver is waiting for you tomorrow. Please be ready a few minutes early.',
                 'in_rent' => 'Your car is waiting for you at the airport tomorrow. Keep your driving licence and ID at hand.', 'in_rent_back' => 'Your car is due back tomorrow, at the airport.',
                 'in_exc' => 'Your excursion is tomorrow. Please be ready a few minutes before pick-up.',
                 'late' => 'Running late or something came up? Message us on WhatsApp.', 'subject' => 'Tomorrow', 'hello' => 'Hello', 'confirm' => 'Booking confirmed', 'bye' => 'Sabor Voyage · Keep travel simple', 'bill' => 'Your invoice:'],
        'es' => ['title' => 'Hasta mañana', 'in_acc' => 'Su estancia empieza mañana. Llegada a partir de las 15:00, salida antes de las 11:00.',
                 'in_transfer' => 'Su traslado es mañana. Esté listo unos minutos antes, con el teléfono a mano.',
                 'in_ret' => 'Su trayecto de regreso es mañana. Esté listo unos minutos antes, con el teléfono a mano.',
                 'in_chauf' => 'Su conductor privado le espera mañana. Esté listo unos minutos antes.',
                 'in_rent' => 'Su coche le espera mañana en el aeropuerto. Tenga a mano el permiso de conducir y su documento de identidad.', 'in_rent_back' => 'Mañana devuelve el coche en el aeropuerto.',
                 'in_exc' => 'Su excursión es mañana. Esté listo unos minutos antes de la recogida.',
                 'late' => '¿Un retraso o un imprevisto? Escríbanos por WhatsApp.', 'subject' => 'Mañana', 'hello' => 'Hola', 'confirm' => 'Reserva confirmada', 'bye' => 'Sabor Voyage · Keep travel simple', 'bill' => 'Su factura:'],
        'ar' => ['title' => 'إلى الغد', 'in_acc' => 'تبدأ إقامتكم غداً. الوصول ابتداءً من 15:00 والمغادرة قبل 11:00.',
                 'in_transfer' => 'موعد النقل غداً. المرجو أن تكونوا جاهزين قبل الموعد بدقائق، والهاتف في متناولكم.',
                 'in_ret' => 'رحلة العودة غداً. المرجو أن تكونوا جاهزين قبل الموعد بدقائق، والهاتف في متناولكم.',
                 'in_chauf' => 'سائقكم الخاص في انتظاركم غداً. المرجو أن تكونوا جاهزين قبل الموعد بدقائق.',
                 'in_rent' => 'سيارتكم في انتظاركم غداً بالمطار. المرجو إحضار رخصة السياقة ووثيقة الهوية.', 'in_rent_back' => 'موعد إرجاع سيارتكم غداً بالمطار.',
                 'in_exc' => 'موعد الرحلة غداً. المرجو أن تكونوا جاهزين قبل موعد الانطلاق بدقائق.',
                 'late' => 'تأخر أو أمر طارئ؟ راسلونا عبر واتساب.', 'subject' => 'غداً', 'hello' => 'مرحباً', 'confirm' => 'تم تأكيد الحجز', 'bye' => 'Sabor Voyage · Keep travel simple', 'bill' => 'فاتورتكم:'],
    ];
    $D += langx('rem');
    return $D[isset($D[$lang]) ? $lang : 'fr'];
}

/** Fechas de servicio de una reserva: [ymd => 'o' (ida/unico) | 'r' (regreso)]. */
function rem_legs(array $b): array {
    $d = $b['d'] ?? []; $o = [];
    if (($b['kind'] ?? '') === 'transfer' || in_array($b['kind'] ?? '', ['chauf', 'rent'], true)) { if (!empty($d['date'])) $o[(string)$d['date']] = 'o'; if (($d['trip'] ?? '') === 'ret' && !empty($d['rdate'])) $o[(string)$d['rdate']] = 'r'; }
    elseif (!empty($b['starts_on'])) $o[(string)$b['starts_on']] = 'o';
    return $o;
}

/** Contenido del recordatorio: titulo, introduccion, filas (sin importes salvo el saldo) y texto plano. */
function rem_content(array $b, string $leg = 'o'): array {
    $lang = rem_lang($b); $T = rem_texts($lang); $d = $b['d'] ?? [];
    $intro = $leg === 'r' ? $T[$b['kind'] === 'rent' ? 'in_rent_back' : 'in_ret'] : $T['in_' . ($b['kind'] === 'transfer' ? 'transfer' : (in_array($b['kind'], ['chauf', 'rent'], true) ? $b['kind'] : ($b['kind'] === 'acc' ? 'acc' : 'exc')))];
    $rows = voucher_lines($b, $lang, false);
    if ($leg === 'r' && $b['kind'] === 'transfer' && !empty($d['to'])) {   // regreso: se recoge donde se dejo
        $w = ['fr' => ['Prise en charge', 'Destination'], 'en' => ['Pick-up', 'Destination'], 'es' => ['Recogida', 'Destino'], 'ar' => ['نقطة الانطلاق', 'الوجهة']][$lang] ?? langx('rem_legs')[$lang];
        $bal = (int)$b['total_c'] - (int)$b['paid_c']; $rest = $bal > 0 ? [end($rows)] : [];
        $rows = array_merge([$rows[0], $rows[1], [$w[0], $d['to']['name'] . ' · ' . ldatetime((string)$d['rdate'], (string)$d['rtime'], $lang)], [$w[1], $d['from']['name']]], $rest);
    }
    return ['lang' => $lang, 'T' => $T, 'title' => $T['title'], 'intro' => $intro, 'rows' => $rows];
}

function rem_text_plain(array $c, array $b, bool $wa = false): string {
    $t = ($wa ? '*' . $c['T']['title'] . "*\n" : $c['T']['hello'] . ' ' . $b['customer_name'] . ",\n\n") . $c['intro'] . "\n\n";
    foreach ($c['rows'] as $r) $t .= ($wa ? '▪ ' : '') . $r[0] . ' : ' . $r[1] . (isset($r[2]) ? ' ' . $r[2] : '') . "\n";
    return $t . "\n" . $c['T']['late'] . ($wa ? '' : (rem_wa() !== '' ? ' ' . rem_wa() : '')) . "\n" . $c['T']['bye'] . "\n";
}

/** Envia el recordatorio. $to null = al cliente; si no, a esa direccion (prueba). */
function rem_send(array $b, string $leg = 'o', ?string $to = null): bool {
    $c = rem_content($b, $leg); $T = $c['T']; $lang = $c['lang']; $test = b_test($b) || $to !== null;
    $rows = $c['rows']; $V = mail_vars_real($b, null);
    $inner = '<p style="margin:0 0 10px">' . h($T['hello']) . ' ' . h($b['customer_name']) . ',</p><p style="margin:0">' . h($c['intro']) . '</p>' . mail_table($rows)
        . '<p style="margin:0;font-size:14px;color:#6F655C">' . h($T['late']) . '</p>';
    $subject = ($to !== null ? '[TEST] ' : '') . $T['subject'] . ' · ' . $b['item_label'] . ' · ' . $b['ref'];
    $ok = mailer_send($to ?? $b['email'], $subject, rem_text_plain($c, $b), mail_layout($T['title'], $inner, $lang, $V), ['replyTo' => bureau_get('fiscal')['email'] ?: manager_mail()]);
    if (!$ok) audit('email_erreur', null, 'booking', $b['ref'], 'Rappel : ' . mail_error());
    return $ok;
}

/** Enlace wa.me: telefono internacional sin signos (00… -> sin ceros). */
function wa_link(array $b, string $text): ?string {
    $n = preg_replace('/\D/', '', (string)$b['phone']); if (str_starts_with($n, '00')) $n = substr($n, 2);
    return strlen($n) >= 8 ? 'https://wa.me/' . $n . '?text=' . rawurlencode($text) : null;
}
/** Confirmacion por WhatsApp: mismo contenido que el correo (titulo, frase, lineas del bono, enlace a la factura). */
function wa_confirm_text(array $b): string {
    $lang = rem_lang($b); $M = mail_texts($lang); $T = rem_texts($lang);
    $intro = preg_replace('/\s*[^.!?。]*(PDF)[^.!?。]*[.!?。]?\s*$/u', '', $M['voucher_intro']) ?: $M['voucher_intro'];
    $t = '*' . $M['voucher_title'] . "*\n" . $T['hello'] . ' ' . $b['customer_name'] . ",\n" . $intro . "\n\n";
    foreach (voucher_lines($b, $lang) as $r) $t .= '▪ ' . $r[0] . ' : ' . $r[1] . (isset($r[2]) ? ' ' . $r[2] : '') . "\n";
    if (!empty($b['code'])) $t .= '▪ ' . (['fr' => 'Code', 'en' => 'Code', 'es' => 'Código', 'ar' => 'الرمز'][$lang] ?? langx('code')[$lang]) . ' : ' . $b['code'] . "\n";
    try { ensure_bureau_schema(); foreach (invoices_of($b) as $i) if ($i['type'] === 'FA') { $t .= "\n" . $T['bill'] . ' ' . admin_base() . '/api/booking/' . $b['ref'] . '/invoice/' . $i['number'] . '.pdf?k=' . book_k($b['ref']) . "\n"; break; } } catch (Throwable $e) {}
    return $t . "\n" . $T['late'] . "\n" . $T['bye'];
}

/** Reservas cuyo servicio es mañana y aun sin recordatorio. $now (UTC) solo para pruebas. */
function rem_due(?string $day = null): array {
    $day = $day ?? rem_tomorrow(); $out = [];
    $rs = q("SELECT ref FROM bookings WHERE status='paid' AND is_test=0 AND gateway<>'sandbox' AND (starts_on=? OR details LIKE ?) ORDER BY id", [$day, '%"rdate":"' . $day . '"%'])->fetchAll();
    foreach ($rs as $r) {
        $b = booking_get($r['ref']); if (!$b || !filter_var($b['email'], FILTER_VALIDATE_EMAIL)) continue;
        if ($b['paid_at'] && strtotime($b['paid_at'] . ' UTC') > time() - 3 * 3600) continue;   // acaba de recibir la confirmacion
        foreach (rem_legs($b) as $ymd => $leg) if ($ymd === $day) $out[] = [$b, $leg];
    }
    return $out;
}
/** Envia los recordatorios pendientes. $force ignora la hora; $dry solo cuenta. Devuelve [enviados, fallidos, lista]. */
function rem_run(bool $force = false, bool $dry = false): array {
    nt_meta_table(); $h = (int)(new DateTime('now', new DateTimeZone('Africa/Casablanca')))->format('G'); $sent = 0; $ko = 0; $list = [];
    if (!$force && $h < REM_FROM_HOUR) return [0, 0, [], false];
    $day = rem_tomorrow();
    foreach (rem_due($day) as [$b, $leg]) {
        $key = 'rm:' . $b['ref'] . ':' . $leg . ':' . $day;
        if ($dry) { if (nt_meta_get($key) === null) $list[] = $b['ref'] . ($leg === 'r' ? ' (retour)' : ''); continue; }
        if (!nt_claim($key)) continue;
        if (rem_send($b, $leg)) { $sent++; $list[] = $b['ref']; audit('rappel_envoye', null, 'booking', $b['ref'], 'Rappel de la veille envoyé à ' . $b['email']); }
        else { $ko++; nt_release($key); }
    }
    if (!$dry) nt_meta_set('rem_last', gmdate('Y-m-d H:i:s') . '|' . $sent . '|' . $ko);
    return [$sent, $ko, $list, true];
}
function rem_cron_url(): string { return admin_base() . '/cron/rappels?t=' . ical_token('cron-rem'); }
function rem_status_html(): string {
    $l = nt_meta_get('rem_last'); $p = $l ? explode('|', $l) : [];
    $last = $p ? 'Dernière exécution : ' . h(fdate(substr($p[0], 0, 10)) . ' ' . substr($p[0], 11, 5)) . ' UTC · ' . (int)$p[1] . ' envoyé(s)' . ((int)($p[2] ?? 0) ? ' · ' . (int)$p[2] . ' échec(s)' : '') : 'Pas encore exécuté : la tâche Cron n\'est probablement pas créée.';
    return '<section class="ed-sec"><h2>Rappel de la veille</h2><p class="hint">Chaque soir à partir de 17 h (heure du Maroc), le client dont le service a lieu le lendemain reçoit un court e-mail (heure, lieu, solde à payer). Une seule fois par réservation.</p>'
      . '<p class="hint"><b>Hostinger › Avancé › Tâches Cron</b> : une tâche <b>toutes les heures</b>, commande :</p><label class="sv-f"><span>Commande</span><input readonly onclick="this.select()" value="' . h('wget -q -O /dev/null "' . rem_cron_url() . '"') . '"></label><p class="hint">' . $last . '</p></section>';
}
