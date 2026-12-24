<?php
declare(strict_types=1);
/* DGM · Département de Gestion des Modifications.
   Une « modification » = un ITEM rattaché à une réservation : CODE-M1, CODE-M2… (changement de date, coordonnées, annulation).
   Le client la demande depuis « Gérer ma réservation » (lien du courriel de confirmation) ; le serveur applique TOUJOURS les règles de délai :
   le navigateur n'a aucun pouvoir (il n'envoie que les nouvelles valeurs). Rien n'est jamais supprimé : chaque item garde l'avant/après.
   Délais (conditions générales) :
     transferts    : ≥ 48 h avant → changement automatique (le gestionnaire est prévenu) · de 48 h à 12 h → demande « sans garantie » que le gestionnaire confirme ou refuse · < 12 h → pas depuis le site
     excursions    : changement ou annulation jusqu'à 72 h avant
     logements     : annulation intégrale jusqu'à 14 jours avant ; ensuite l'agence garde le payé
     chauffeur privé : 5 jours (règle inchangée)
   Annulation : dans le délai → remboursement intégral sous 14 jours (à faire à la main dans Payzone, puis « J'ai remboursé le client ») ; hors délai → le payé reste acquis. */

const DGM_KIND = ['date' => 'Changement de date', 'contact' => 'Coordonnées', 'cancel' => 'Annulation', 'manual' => 'Modification manuelle'];
const DGM_TIER = ['auto' => 'Automatique', 'request' => 'Demande à confirmer', 'cancel_full' => 'Annulation · remboursement', 'cancel_kept' => 'Annulation · montant conservé', 'manual' => 'Manuelle (propriétaire)'];
const DGM_STATUS = ['pending' => 'À traiter', 'applied' => 'Appliquée', 'rejected' => 'Refusée'];
/** Heures (ou jours pour les logements) avant le service. */
const DGM_H = ['transfer' => ['auto' => 48, 'req' => 12, 'cancel' => 48], 'exc' => ['change' => 72, 'cancel' => 72], 'chauf' => ['change' => 120, 'cancel' => 120]];
const DGM_ACC_DAYS = 14;

function dgm_schema(): void {
    static $ok = false; if ($ok) return; $ok = true;
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $txt = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    db()->exec("CREATE TABLE IF NOT EXISTS mods (id $ai, ref VARCHAR(20) NOT NULL, n INT NOT NULL, kind VARCHAR(8) NOT NULL, tier VARCHAR(12) NOT NULL, status VARCHAR(10) NOT NULL,
      changes $txt, reason VARCHAR(500) NOT NULL DEFAULT '', admin_note VARCHAR(500) NOT NULL DEFAULT '', by_who VARCHAR(40) NOT NULL DEFAULT 'client', decided_by VARCHAR(40) NOT NULL DEFAULT '',
      refund_c INT NOT NULL DEFAULT 0, kept_c INT NOT NULL DEFAULT 0, delta_c INT NOT NULL DEFAULT 0, created_at VARCHAR(19) NOT NULL, decided_at VARCHAR(19) NULL)$eng");
    try { db()->exec('CREATE UNIQUE INDEX idx_mods_rn ON mods (ref, n)'); } catch (Throwable $e) {}
    try { db()->exec('CREATE INDEX idx_mods_st ON mods (status, created_at)'); } catch (Throwable $e) {}
}

/* ---------- Textes (client) : fr · en · es (l'arabe reprend l'anglais) ---------- */
function dgm_t(string $lang, string $k, array $v = []): string {
    static $T = null;
    $T ??= [
     'fr' => ['manage' => 'Gérer ma réservation', 'hello' => 'Bonjour', 'ref' => 'Référence', 'service' => 'Service', 'before' => 'Avant', 'after' => 'Après', 'refund' => 'Remboursement', 'kept' => 'Montant conservé',
       'req_title' => 'Demande reçue', 'req_intro' => 'Nous avons bien reçu votre demande de modification. Votre réservation reste valable telle quelle jusqu\'à notre réponse. Nous ferons le maximum pour l\'accepter, sans pouvoir le garantir.',
       'ok_title' => 'Modification confirmée', 'ok_intro' => 'Votre réservation est à jour. Voici ce qui a changé.',
       'rej_title' => 'Modification impossible', 'rej_intro' => 'Nous n\'avons malheureusement pas pu accepter cette modification. Votre réservation reste valable telle qu\'elle était. Si vous annulez, les conditions générales s\'appliquent.',
       'cx_full_title' => 'Annulation confirmée', 'cx_full_intro' => 'Votre annulation est effective. Le remboursement de {amount} arrivera sur votre carte sous 14 jours. Merci pour votre confiance : nous restons à votre disposition quand vous en aurez besoin.',
       'cx_kept_title' => 'Annulation confirmée', 'cx_kept_intro' => 'Votre annulation est effective. Elle intervient après le délai prévu : conformément aux conditions, le montant payé reste acquis à l\'agence. Merci pour votre confiance, nous restons à votre disposition.',
       'policy' => 'Annulation et remboursement', 'note' => 'Note', 'closing' => 'Une question ? Répondez à ce message ou écrivez-nous sur WhatsApp.',
       'e_closed' => 'Ce changement n\'est plus possible depuis le site. Écrivez-nous sur WhatsApp : nous essaierons de vous aider.', 'e_none' => 'Aucun changement à enregistrer.', 'e_pending' => 'Une demande est déjà en cours de traitement pour cette réservation.',
       'e_state' => 'Cette réservation ne peut plus être modifiée.', 'e_busy' => 'Ces dates ne sont pas disponibles.', 'e_date' => 'Date ou heure invalide.', 'e_mail' => 'Vérifiez l\'adresse e-mail.', 'e_tel' => 'Indiquez un numéro de téléphone valide.',
       'e_rate' => 'Trop de demandes, réessayez plus tard.', 'find_ok' => 'Si ces informations correspondent à une réservation, nous envoyons le lien à l\'adresse e-mail de la réservation.',
       'f_date' => 'Date', 'f_time' => 'Heure', 'f_rdate' => 'Date du retour', 'f_rtime' => 'Heure du retour', 'f_flight' => 'Vol', 'f_phone' => 'Téléphone', 'f_email' => 'E-mail', 'f_sign' => 'Pancarte', 'f_a' => 'Arrivée', 'f_b' => 'Départ', 'f_arr' => 'Heure d\'arrivée',
       'st_cancel_full' => 'Annulée · remboursement sous 14 jours', 'st_cancel_kept' => 'Annulée · montant conservé', 'st_applied' => 'Appliquée', 'st_pending' => 'En attente de confirmation', 'st_rejected' => 'Refusée'],
     'en' => ['manage' => 'Manage my booking', 'hello' => 'Hello', 'ref' => 'Reference', 'service' => 'Service', 'before' => 'Before', 'after' => 'After', 'refund' => 'Refund', 'kept' => 'Amount kept',
       'req_title' => 'Request received', 'req_intro' => 'We have received your change request. Your booking stays valid as it is until we reply. We will do our best to accept it, but cannot guarantee it.',
       'ok_title' => 'Change confirmed', 'ok_intro' => 'Your booking is up to date. Here is what changed.',
       'rej_title' => 'Change not possible', 'rej_intro' => 'Unfortunately we could not accept this change. Your booking remains valid as it was. If you cancel, the general conditions apply.',
       'cx_full_title' => 'Cancellation confirmed', 'cx_full_intro' => 'Your cancellation is effective. The refund of {amount} will reach your card within 14 days. Thank you for your trust: we remain at your disposal whenever you need us.',
       'cx_kept_title' => 'Cancellation confirmed', 'cx_kept_intro' => 'Your cancellation is effective. It falls after the deadline: as stated in the conditions, the amount paid is kept by the agency. Thank you for your trust, we remain at your disposal.',
       'policy' => 'Cancellation and refunds', 'note' => 'Note', 'closing' => 'A question? Reply to this message or write to us on WhatsApp.',
       'e_closed' => 'This change can no longer be made from the site. Write to us on WhatsApp: we will try to help.', 'e_none' => 'No change to save.', 'e_pending' => 'A request is already being processed for this booking.',
       'e_state' => 'This booking can no longer be changed.', 'e_busy' => 'These dates are not available.', 'e_date' => 'Invalid date or time.', 'e_mail' => 'Check the email address.', 'e_tel' => 'Enter a valid phone number.',
       'e_rate' => 'Too many requests, try again later.', 'find_ok' => 'If these details match a booking, we send the link to the booking\'s email address.',
       'f_date' => 'Date', 'f_time' => 'Time', 'f_rdate' => 'Return date', 'f_rtime' => 'Return time', 'f_flight' => 'Flight', 'f_phone' => 'Phone', 'f_email' => 'Email', 'f_sign' => 'Name sign', 'f_a' => 'Check-in', 'f_b' => 'Check-out', 'f_arr' => 'Arrival time',
       'st_cancel_full' => 'Cancelled · refund within 14 days', 'st_cancel_kept' => 'Cancelled · amount kept', 'st_applied' => 'Applied', 'st_pending' => 'Awaiting confirmation', 'st_rejected' => 'Declined'],
     'es' => ['manage' => 'Gestionar mi reserva', 'hello' => 'Hola', 'ref' => 'Referencia', 'service' => 'Servicio', 'before' => 'Antes', 'after' => 'Después', 'refund' => 'Reembolso', 'kept' => 'Importe retenido',
       'req_title' => 'Solicitud recibida', 'req_intro' => 'Hemos recibido su solicitud de cambio. Su reserva sigue vigente tal cual hasta nuestra respuesta. Haremos lo posible por aceptarla, sin poder garantizarlo.',
       'ok_title' => 'Cambio confirmado', 'ok_intro' => 'Su reserva está al día. Esto es lo que ha cambiado.',
       'rej_title' => 'Cambio no posible', 'rej_intro' => 'Lamentablemente no hemos podido aceptar este cambio. Su reserva sigue vigente como estaba. Si cancela, se aplican las condiciones generales.',
       'cx_full_title' => 'Cancelación confirmada', 'cx_full_intro' => 'Su cancelación es efectiva. El reembolso de {amount} llegará a su tarjeta en un plazo de 14 días. Gracias por su confianza: seguimos a su disposición cuando nos necesite.',
       'cx_kept_title' => 'Cancelación confirmada', 'cx_kept_intro' => 'Su cancelación es efectiva. Se produce fuera del plazo previsto: según las condiciones, el importe pagado queda en poder de la agencia. Gracias por su confianza, seguimos a su disposición.',
       'policy' => 'Cancelación y reembolso', 'note' => 'Nota', 'closing' => '¿Alguna duda? Responda a este mensaje o escríbanos por WhatsApp.',
       'e_closed' => 'Este cambio ya no es posible desde la web. Escríbanos por WhatsApp: intentaremos ayudarle.', 'e_none' => 'No hay cambios que guardar.', 'e_pending' => 'Ya hay una solicitud en curso para esta reserva.',
       'e_state' => 'Esta reserva ya no se puede modificar.', 'e_busy' => 'Estas fechas no están disponibles.', 'e_date' => 'Fecha u hora no válida.', 'e_mail' => 'Compruebe el correo electrónico.', 'e_tel' => 'Indique un teléfono válido.',
       'e_rate' => 'Demasiadas solicitudes, inténtelo más tarde.', 'find_ok' => 'Si los datos coinciden con una reserva, enviamos el enlace al correo de la reserva.',
       'f_date' => 'Fecha', 'f_time' => 'Hora', 'f_rdate' => 'Fecha de regreso', 'f_rtime' => 'Hora de regreso', 'f_flight' => 'Vuelo', 'f_phone' => 'Teléfono', 'f_email' => 'Correo', 'f_sign' => 'Cartel', 'f_a' => 'Llegada', 'f_b' => 'Salida', 'f_arr' => 'Hora de llegada',
       'st_cancel_full' => 'Cancelada · reembolso en 14 días', 'st_cancel_kept' => 'Cancelada · importe retenido', 'st_applied' => 'Aplicada', 'st_pending' => 'Pendiente de confirmación', 'st_rejected' => 'Rechazada'],
    ];
    $l = isset($T[$lang]) ? $lang : ($lang === 'ar' ? 'en' : 'fr');
    $s = $T[$l][$k] ?? $T['fr'][$k] ?? $k;
    foreach ($v as $a => $b) $s = str_replace('{' . $a . '}', (string)$b, $s);
    return $s;
}
function dgm_lang(array $b): string { return in_array($b['lang'] ?? 'fr', ['fr', 'en', 'es', 'ar'], true) ? (string)$b['lang'] : 'fr'; }

/* ---------- Champs modifiables et valeurs actuelles ---------- */
/** Champs que le client peut changer. 'sch' = horaire (soumis aux délais) ; sinon coordonnées/opérationnel (toujours possibles). */
function dgm_fields(array $b): array {
    $d = $b['d'] ?? [];
    $o = [];
    if ($b['kind'] === 'transfer') { $o['date'] = 'sch'; $o['time'] = 'sch'; if (($d['trip'] ?? '') === 'ret') { $o['rdate'] = 'sch'; $o['rtime'] = 'sch'; } $o['flight'] = 'ops'; }
    elseif ($b['kind'] === 'chauf') { $o['date'] = 'sch'; $o['time'] = 'sch'; $o['sign'] = 'ops'; }
    elseif ($b['kind'] === 'exc') { $o['date'] = 'sch'; }
    elseif ($b['kind'] === 'acc') { $o['a'] = 'sch'; $o['b'] = 'sch'; $o['arr'] = 'ops'; }
    $o['phone'] = 'ops'; $o['email'] = 'ops';
    return $o;
}
function dgm_values(array $b): array {
    $d = $b['d'] ?? []; $v = ['phone' => (string)$b['phone'], 'email' => (string)$b['email']];
    foreach (dgm_fields($b) as $f => $t) {
        if ($f === 'phone' || $f === 'email') continue;
        $v[$f] = match ($f) { 'a' => (string)$b['starts_on'], 'b' => (string)$b['ends_on'], 'date' => (string)($b['kind'] === 'exc' ? $b['starts_on'] : ($d['date'] ?? $b['starts_on'])),
                              'arr' => (string)($d['arr'] ?? '15:00'), default => (string)($d[$f] ?? '') };
    }
    return $v;
}
function dgm_label(string $f, string $lang = 'fr'): string { return dgm_t($lang, 'f_' . $f); }
function dgm_show(string $f, string $val, string $lang = 'fr'): string {
    if ($val === '') return '—';
    return in_array($f, ['date', 'rdate', 'a', 'b'], true) ? ldate($val, $lang) : $val;
}

/* ---------- Délais ---------- */
function dgm_hours_to(string $ymd, string $hm): float {
    $tz = new DateTimeZone('Africa/Casablanca');
    $t = DateTime::createFromFormat('Y-m-d H:i', $ymd . ' ' . ($hm !== '' ? $hm : '08:00'), $tz);
    return $t ? ($t->getTimestamp() - time()) / 3600 : -1.0;
}
function dgm_days_to(string $ymd): int { return (int)round((strtotime($ymd . ' 12:00 UTC') - strtotime(today_ma() . ' 12:00 UTC')) / 86400); }
/** Début du service avec, éventuellement, de nouvelles valeurs : heures restantes (logements : jours × 24, sans tenir compte de l'heure). */
function dgm_left(array $b, array $v = []): float {
    $cur = $v + dgm_values($b);
    return match ($b['kind']) {
        'transfer', 'chauf' => dgm_hours_to((string)$cur['date'], (string)($cur['time'] ?? '08:00')),
        'exc' => dgm_hours_to((string)$cur['date'], '08:00'),
        default => dgm_days_to((string)$cur['a']) * 24.0,
    };
}
/** Annulation : remboursement intégral dans le délai ? */
function dgm_cancel_full(array $b): bool {
    $h = dgm_left($b);
    return match ($b['kind']) {
        'transfer' => $h >= DGM_H['transfer']['cancel'], 'exc' => $h >= DGM_H['exc']['cancel'], 'chauf' => $h > DGM_H['chauf']['cancel'],
        default => $h >= DGM_ACC_DAYS * 24,
    };
}
/** Niveau d'un changement d'horaire : 'auto' | 'request' | 'closed' (déjà vérifié : l'horaire d'origine ET le nouveau). */
function dgm_sched_tier(array $b, array $new): string {
    $old = dgm_left($b); $nw = dgm_left($b, $new);
    if ($nw <= 0 || $old <= 0) return 'closed';
    switch ($b['kind']) {
        case 'transfer':
            if ($old >= DGM_H['transfer']['auto'] && $nw >= DGM_H['transfer']['auto']) return 'auto';
            return $old >= DGM_H['transfer']['req'] && $nw >= DGM_H['transfer']['req'] ? 'request' : 'closed';
        case 'exc': return $old >= DGM_H['exc']['change'] ? 'request' : 'closed';
        case 'chauf': return $old > DGM_H['chauf']['change'] ? 'request' : 'closed';
        default: return $old >= DGM_ACC_DAYS * 24 ? 'request' : 'closed';
    }
}
/** Résumé des possibilités pour la page client. */
function dgm_policy(array $b): array {
    $o = ['change' => 'closed', 'cancel' => dgm_cancel_full($b) ? 'full' : 'kept'];
    $h = dgm_left($b);
    $o['change'] = match ($b['kind']) {
        'transfer' => $h >= 48 ? 'auto' : ($h >= 12 ? 'request' : 'closed'),
        'exc' => $h >= 72 ? 'request' : 'closed',
        'chauf' => $h > 120 ? 'request' : 'closed',
        default => $h >= DGM_ACC_DAYS * 24 ? 'request' : 'closed',
    };
    return $o;
}
/** Réservation annulée hors délai : le payé reste acquis, il n'y a rien à rembourser (sauf si le propriétaire le décide : « J'ai remboursé » reste possible dans Payzone, mais n'est plus proposé). */
function dgm_kept(array $b): bool { try { dgm_schema(); $m = q("SELECT tier FROM mods WHERE ref=? AND kind='cancel' ORDER BY n DESC LIMIT 1", [$b['ref']])->fetch(); return $m && $m['tier'] === 'cancel_kept'; } catch (Throwable $e) { return false; } }
function dgm_open(array $b): bool { return $b['status'] === 'paid' && dgm_left($b) > 0; }

/* ---------- Historique ---------- */
function dgm_list(string $ref): array {
    dgm_schema();
    $o = q('SELECT * FROM mods WHERE ref=? ORDER BY n', [$ref])->fetchAll();
    foreach ($o as &$m) $m['ch'] = json_decode((string)$m['changes'], true) ?: [];
    return $o;
}
function dgm_pending(string $ref): ?array { foreach (dgm_list($ref) as $m) if ($m['status'] === 'pending') return $m; return null; }
function dgm_pending_count(): int { try { dgm_schema(); return (int)q("SELECT COUNT(*) c FROM mods WHERE status='pending'")->fetch()['c']; } catch (Throwable $e) { return 0; } }
function dgm_code(array $b, int $n): string { return ((string)($b['code'] ?? '') !== '' ? $b['code'] : $b['ref']) . '-M' . $n; }
function dgm_insert(string $ref, string $kind, string $tier, string $status, array $changes, string $reason, string $by, array $x = []): array {
    dgm_schema();
    for ($try = 0; $try < 4; $try++) {
        $n = (int)(q('SELECT COALESCE(MAX(n),0)+1 n FROM mods WHERE ref=?', [$ref])->fetch()['n']);
        try {
            q('INSERT INTO mods (ref,n,kind,tier,status,changes,reason,by_who,decided_by,refund_c,kept_c,delta_c,created_at,decided_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
              [$ref, $n, $kind, $tier, $status, json_encode($changes, JSON_UNESCAPED_UNICODE), s_clean($reason, 500), $by, $status === 'applied' ? $by : '', (int)($x['refund_c'] ?? 0), (int)($x['kept_c'] ?? 0), (int)($x['delta_c'] ?? 0), now_utc(), $status === 'applied' ? now_utc() : null]);
            return q('SELECT * FROM mods WHERE ref=? AND n=?', [$ref, $n])->fetch();
        } catch (Throwable $e) { if ($try === 3) throw $e; }
    }
    throw new RuntimeException('mods');
}

/* ---------- Validation des nouvelles valeurs ---------- */
/** Nettoie les valeurs reçues ; ne garde que celles qui changent. Lance BookingError (message dans la langue du client). */
function dgm_clean(array $b, array $in, string $lang): array {
    $cur = dgm_values($b); $fields = dgm_fields($b); $new = [];
    foreach ($fields as $f => $t) {
        if (!array_key_exists($f, $in)) continue;
        $v = s_clean($in[$f], 120);
        try {
            if (in_array($f, ['date', 'rdate', 'a', 'b'], true)) $v = ok_date($v);
            elseif (in_array($f, ['time', 'rtime'], true)) $v = ok_time($v);
            elseif ($f === 'arr') { if (!preg_match('/^(1[5-9]|2[0-3]):[0-5]\d$|^00:00$/', $v)) $v = (string)$cur['arr']; }
            elseif ($f === 'flight') $v = mb_substr($v, 0, 20);
            elseif ($f === 'sign') $v = mb_substr($v, 0, 60);
            elseif ($f === 'email') { if (!filter_var($v, FILTER_VALIDATE_EMAIL)) throw new BookingError(dgm_t($lang, 'e_mail')); }
            elseif ($f === 'phone') { if (strlen(preg_replace('/\D/', '', $v)) < 6) throw new BookingError(dgm_t($lang, 'e_tel')); }
        } catch (BookingError $e) { if (in_array($f, ['email', 'phone'], true)) throw $e; throw new BookingError(dgm_t($lang, 'e_date')); }
        if ($v !== (string)($cur[$f] ?? '')) $new[$f] = $v;
    }
    return $new;
}
/** Nouvelles valeurs cohérentes entre elles ; pour un logement, disponibilité et prix. Renvoie [changes, delta_c]. */
function dgm_check(array $b, array $new, string $lang): array {
    $cur = dgm_values($b); $all = $new + $cur; $delta = 0; $today = today_ma();
    if ($b['kind'] === 'transfer' && !empty($all['rdate']) && ($all['rdate'] . ' ' . ($all['rtime'] ?? '')) <= ($all['date'] . ' ' . $all['time'])) throw new BookingError(dgm_t($lang, 'e_date'));
    if (isset($new['date']) && $new['date'] < $today) throw new BookingError(dgm_t($lang, 'e_date'));
    if ($b['kind'] === 'acc' && (isset($new['a']) || isset($new['b']))) {
        $n = nights_between($all['a'], $all['b']);
        if ($n < 1 || $n > 60 || $all['a'] < $today) throw new BookingError(dgm_t($lang, 'e_date'));
        if (acc_clash((string)$b['item_id'], (string)$b['unit_id'], $all['a'], $all['b'], (string)$b['ref'])) throw new BookingError(dgm_t($lang, 'e_busy'), 409, ['code' => 'busy']);
        $delta = dgm_acc_delta($b, $all['a'], $all['b']);
    }
    $ch = [];
    foreach ($new as $f => $v) $ch[] = ['f' => $f, 'old' => (string)($cur[$f] ?? ''), 'new' => $v];
    return [$ch, $delta];
}
function dgm_acc_total(array $b, string $a, string $z): int {
    foreach (doc_all()['acc'] as $r) if ($r['id'] === $b['item_id']) foreach ($r['units'] ?? [] as $u) if (($u['id'] ?? '') === $b['unit_id'])
        return (int)px_stay(doc_get('px', $r['id'] . '--' . $u['id']), (float)($u['p'] ?? 0), $a, $z)['total_c'];
    return 0;
}
function dgm_acc_delta(array $b, string $a, string $z): int {
    $o = dgm_acc_total($b, (string)$b['starts_on'], (string)$b['ends_on']); $n = dgm_acc_total($b, $a, $z);
    return $o > 0 && $n > 0 ? $n - $o : 0;
}

/* ---------- Appliquer ---------- */
/** Écrit les changements dans la réservation (et les calendriers). Tout le reste du système (app, calendrier d'équipe, iCal) lit ces colonnes. */
function dgm_apply_changes(array $b, array $changes, int $delta = 0): void {
    $d = $b['d'] ?? []; $start = (string)$b['starts_on']; $end = (string)$b['ends_on']; $mail = (string)$b['email']; $tel = (string)$b['phone']; $total = (int)$b['total_c'];
    $dateChanged = false;
    foreach ($changes as $c) {
        $f = $c['f']; $v = $c['new'];
        switch ($f) {
            case 'phone': $tel = $v; break;
            case 'email': $mail = $v; break;
            case 'date': $d['date'] = $v; $start = $v; if ($b['kind'] === 'exc') $end = $v; elseif (($d['trip'] ?? '') !== 'ret') $end = $v; $dateChanged = true; break;
            case 'time': $d['time'] = $v; break;
            case 'rdate': $d['rdate'] = $v; $end = $v; break;
            case 'rtime': $d['rtime'] = $v; break;
            case 'a': $start = $v; $dateChanged = true; break;
            case 'b': $end = $v; $dateChanged = true; break;
            default: $d[$f] = $v;
        }
    }
    if ($b['kind'] === 'acc' && $dateChanged) {
        $d['nights'] = nights_between($start, $end);
        $s = null; foreach (doc_all()['acc'] as $r) if ($r['id'] === $b['item_id']) foreach ($r['units'] ?? [] as $u) if (($u['id'] ?? '') === $b['unit_id']) $s = px_stay(doc_get('px', $r['id'] . '--' . $u['id']), (float)($u['p'] ?? 0), $start, $end);
        if ($s) { $d['nightly'] = array_map(fn($c) => $c / 100, $s['nights_c']); $d['unit_price'] = round($s['total_c'] / 100 / max(1, $d['nights']), 2); }
        $total += $delta;
        unblock_calendar($b);
    }
    q('UPDATE bookings SET starts_on=?, ends_on=?, details=?, email=?, phone=?, total_c=?, updated_at=? WHERE id=?',
      [$start, $end, json_encode($d, JSON_UNESCAPED_UNICODE), $mail, $tel, $total, now_utc(), $b['id']]);
    if ($b['kind'] === 'acc' && $dateChanged) { $nb = booking_get((string)$b['ref']); if ($nb) block_calendar($nb); }
    /* Notes de changement (2G) : visibles sur la carte de réservation, dans l'app et les calendriers (si bk_log_add existe). */
    if (function_exists('bk_log_add')) {
        $kinds = ['date' => 'day', 'rdate' => 'day', 'a' => 'day', 'b' => 'day', 'time' => 'time', 'rtime' => 'time'];
        foreach ($changes as $c) {
            try { bk_log_add((string)$b['ref'], 'Modification', $kinds[$c['f']] ?? 'note', (string)($c['old'] ?? ''), (string)($c['new'] ?? ''), 'DGM'); }
            catch (Throwable $e) { error_log('dgm bk_log_add: ' . $e->getMessage()); }
        }
    }
}

/* ---------- Courriels ---------- */
/** Nombre de personnes de la réservation (2I) : logement guests, transfert passengers, excursion people. */
function dgm_pax(array $b): int { $d = $b['d'] ?? []; return (int)($d['guests'] ?? $d['passengers'] ?? $d['people'] ?? $d['pax'] ?? 0); }
function dgm_pax_label(string $lang): string { return ['en' => 'Guests', 'es' => 'Personas', 'ar' => 'الأشخاص'][$lang] ?? 'Personnes'; }
function dgm_mail_client(array $b, array $m, string $kind): void {
    try {
        $lang = dgm_lang($b); $t = fn(string $k, array $v = []) => dgm_t($lang, $k, $v);
        $title = $t($kind . '_title'); $intro = $t($kind . '_intro', ['amount' => money((int)$m['refund_c'])]);
        $rows = [[$t('ref'), (string)(($b['code'] ?? '') !== '' ? $b['code'] : $b['ref']) . ' · ' . dgm_code($b, (int)$m['n'])], [$t('service'), (string)$b['item_label']]];
        if (dgm_pax($b) > 0) $rows[] = [dgm_pax_label($lang), (string)dgm_pax($b)];
        foreach ($m['ch'] ?? [] as $c) $rows[] = [dgm_label($c['f'], $lang), dgm_show($c['f'], (string)$c['old'], $lang) . ' → ' . dgm_show($c['f'], (string)$c['new'], $lang)];
        if ($m['kind'] === 'cancel') $rows[] = [$m['refund_c'] > 0 ? $t('refund') : $t('kept'), money((int)($m['refund_c'] > 0 ? $m['refund_c'] : $m['kept_c']))];
        if (!empty($m['admin_note']) && $kind === 'rej') $rows[] = [$t('note'), (string)$m['admin_note']];
        $inner = '<p style="margin:0 0 10px">' . h($t('hello')) . ' ' . h((string)$b['customer_name']) . ',</p><p style="margin:0">' . h($intro) . '</p>' . mail_table($rows)
          . '<p style="margin:14px 0 0;font-size:14px"><a href="' . h(public_base() . lang_prefix($lang) . '/annulation') . '" style="color:#8F3B1F">' . h($t('policy')) . '</a></p><p style="margin:14px 0 0;font-size:14px">' . h($t('closing')) . '</p>';
        $text = $t('hello') . ' ' . $b['customer_name'] . ",\n\n" . $intro . "\n\n"; foreach ($rows as $r) $text .= $r[0] . ' : ' . $r[1] . "\n";
        $reply = bureau_get('fiscal')['email'] ?: manager_mail();
        $ok = mailer_send((string)$b['email'], (b_test($b) ? '[TEST] ' : '') . $b['ref'] . ' · ' . $title, $text, mail_layout($title, $inner, $lang), ['replyTo' => $reply]);
        if (!$ok) audit('email_erreur', null, 'booking', (string)$b['ref'], 'Modification ' . dgm_code($b, (int)$m['n']) . ' : ' . mail_error());
    } catch (Throwable $e) { error_log('dgm_mail_client: ' . $e->getMessage()); }
}
/** Lien « Gérer ma réservation » (courriel de confirmation). */
function dgm_manage_url(array $b): string { return public_base() . lang_prefix(dgm_lang($b)) . '/gerer/' . $b['ref'] . '/' . book_k((string)$b['ref']); }
function dgm_changes_fr(array $ch): array { $o = []; foreach ($ch as $c) $o[] = [dgm_label($c['f'], 'fr'), dgm_show($c['f'], (string)$c['old']), dgm_show($c['f'], (string)$c['new'])]; return $o; }
/** Avis internes : courriel de l'équipe, Telegram, et embajador (PR 6A). Jamais bloquant. */
function dgm_notify_team(array $b, array $m, string $what): void {
    try {
        $code = dgm_code($b, (int)$m['n']);
        $msg = $what . ' · ' . $code;
        $lines = []; if (dgm_pax($b) > 0) $lines[] = 'Personnes : ' . dgm_pax($b); foreach (dgm_changes_fr($m['ch'] ?? []) as $c) $lines[] = $c[0] . ' : ' . $c[1] . ' → ' . $c[2];
        if ($m['kind'] === 'cancel') $lines[] = $m['refund_c'] > 0 ? 'Remboursement à faire : ' . money((int)$m['refund_c']) : 'Montant conservé : ' . money((int)$m['kept_c']);
        $body = $msg . ($lines ? "\n" . implode("\n", $lines) : '') . ($m['status'] === 'pending' ? "\nÀ confirmer ou refuser dans Modifications." : '');
        notify_manager($b, $what, $body, 'alert');
        if (tg_ready() && !b_test($b)) {
            $o = '🔁 <b>' . tg_h($what) . '</b> · ' . tg_h($code) . "\n👤 " . tg_h((string)$b['customer_name']) . "\n" . tg_h((string)$b['item_label']);
            foreach ($lines as $l) $o .= "\n" . tg_h($l);
            foreach (array_unique(['tot', tg_kind_dest((string)$b['kind'])]) as $dest) { try { if (tg_target($dest)) tg_send($o, $dest); } catch (Throwable $e) {} }
        }
    } catch (Throwable $e) { error_log('dgm_notify_team: ' . $e->getMessage()); }
}
function dgm_notify_amb(array $bBefore, array $m): void {
    try {
        if (!function_exists('amb_notify') || $m['status'] !== 'applied') return;
        $ch = dgm_changes_fr($m['ch'] ?? []);
        if ($m['kind'] === 'cancel') $ch = [['Statut', 'Confirmée', 'Annulée']];
        if ($ch) amb_notify($bBefore, 'mod', $ch, 'M' . $m['n']);
    } catch (Throwable $e) { error_log('dgm_notify_amb: ' . $e->getMessage()); }
}

/* ---------- Demande du client / saisie manuelle ---------- */
/** Changement (client, ou propriétaire en mode manuel). $by = 'client' ou identifiant ; $manual = sans délais. Renvoie ['mod' => ligne, 'tier' => …]. */
function dgm_change(array $b, array $in, string $by = 'client', bool $manual = false, string $reason = '', bool $notify = true): array {
    dgm_schema(); $lang = dgm_lang($b);
    if ($b['status'] !== 'paid') throw new BookingError(dgm_t($lang, 'e_state'), 409);
    if (!$manual && dgm_left($b) <= 0) throw new BookingError(dgm_t($lang, 'e_state'), 409);
    if (dgm_pending((string)$b['ref'])) throw new BookingError(dgm_t($lang, 'e_pending'), 409);
    $new = dgm_clean($b, $in, $lang);
    if (!$new) throw new BookingError(dgm_t($lang, 'e_none'));
    $fields = dgm_fields($b); $sch = array_filter(array_keys($new), fn($f) => $fields[$f] === 'sch');
    [$ch, $delta] = dgm_check($b, $new, $lang);
    $tier = 'auto'; $kind = $sch ? 'date' : 'contact';
    if ($manual) { $tier = 'manual'; $kind = 'manual'; }
    elseif ($sch) { $tier = dgm_sched_tier($b, $new); if ($tier === 'closed') throw new BookingError(dgm_t($lang, 'e_closed'), 403, ['code' => 'closed']); }
    if ($tier === 'request') {
        $m = dgm_insert((string)$b['ref'], $kind, 'request', 'pending', $ch, $reason, $by, ['delta_c' => $delta]); $m['ch'] = $ch;
        audit('modification_demandee', null, 'booking', (string)$b['ref'], dgm_code($b, (int)$m['n']) . ' · à confirmer');
        if ($notify) { dgm_mail_client($b, $m, 'req'); dgm_notify_team($b, $m, 'Demande de modification à traiter'); }
        return ['mod' => $m, 'tier' => 'request'];
    }
    dgm_apply_changes($b, $ch, $delta);
    $m = dgm_insert((string)$b['ref'], $kind, $tier, 'applied', $ch, $reason, $by, ['delta_c' => $delta]); $m['ch'] = $ch;
    audit('modification_appliquee', null, 'booking', (string)$b['ref'], dgm_code($b, (int)$m['n']) . ' · ' . $tier);
    if ($notify) { dgm_mail_client(booking_get((string)$b['ref']) ?? $b, $m, 'ok'); dgm_notify_team($b, $m, $tier === 'auto' ? 'Modification appliquée automatiquement' : 'Modification manuelle'); }
    dgm_notify_amb(booking_get((string)$b['ref']) ?? $b, $m);
    return ['mod' => $m, 'tier' => $tier];
}
/** Annulation. $force = null (selon les conditions) | 'full' | 'kept' (propriétaire seulement). */
function dgm_cancel(array $b, string $by = 'client', ?string $force = null, string $reason = '', bool $notify = true): array {
    dgm_schema(); $lang = dgm_lang($b);
    if ($b['status'] !== 'paid') throw new BookingError(dgm_t($lang, 'e_state'), 409);
    if ($force === null && dgm_left($b) <= 0) throw new BookingError(dgm_t($lang, 'e_state'), 409);
    $full = $force === null ? dgm_cancel_full($b) : $force === 'full';
    $paid = (int)$b['paid_c'];
    $x = $full ? ['refund_c' => $paid] : ['kept_c' => $paid];
    $n = q("UPDATE bookings SET status='cancelled', updated_at=? WHERE id=? AND status='paid'", [now_utc(), $b['id']])->rowCount();
    if (!$n) throw new BookingError(dgm_t($lang, 'e_state'), 409);
    // une demande en attente devient sans objet
    q("UPDATE mods SET status='rejected', admin_note='Réservation annulée', decided_at=?, decided_by=? WHERE ref=? AND status='pending'", [now_utc(), $by, $b['ref']]);
    unblock_calendar($b); app_booking_closed($b);
    $m = dgm_insert((string)$b['ref'], 'cancel', $full ? 'cancel_full' : 'cancel_kept', 'applied', [['f' => 'status', 'old' => 'paid', 'new' => 'cancelled']], $reason, $by, $x); $m['ch'] = [];
    audit('reservation_annulee', null, 'booking', (string)$b['ref'], dgm_code($b, (int)$m['n']) . ($full ? ' · remboursement intégral à faire : ' . money($paid) : ' · montant conservé : ' . money($paid)));
    if ($notify) { dgm_mail_client($b, $m, $full ? 'cx_full' : 'cx_kept'); dgm_notify_team($b, $m, 'Annulation'); }
    dgm_notify_amb($b, $m);
    return ['mod' => $m, 'tier' => $full ? 'cancel_full' : 'cancel_kept'];
}
/** Décision du gestionnaire sur une demande en attente. */
function dgm_decide(array $m, bool $approve, array $u, string $note = ''): string {
    dgm_schema();
    $b = booking_get((string)$m['ref']); if (!$b) return 'Réservation introuvable.';
    if ($m['status'] !== 'pending') return 'Cette demande est déjà traitée.';
    $lang = dgm_lang($b); $m['ch'] = json_decode((string)$m['changes'], true) ?: [];
    if ($approve) {
        if ($b['status'] !== 'paid') return 'La réservation n\'est plus active.';
        // les valeurs d'origine doivent être celles du moment de la demande, et les dates toujours libres
        $cur = dgm_values($b); foreach ($m['ch'] as $c) if ((string)($cur[$c['f']] ?? '') !== (string)$c['old']) return 'La réservation a changé depuis la demande : refusez-la ou refaites une modification manuelle.';
        try { $new = []; foreach ($m['ch'] as $c) $new[$c['f']] = $c['new']; dgm_check($b, $new, 'fr'); } catch (BookingError $e) { return $e->getMessage(); }
        dgm_apply_changes($b, $m['ch'], (int)$m['delta_c']);
    }
    $n = q("UPDATE mods SET status=?, admin_note=?, decided_by=?, decided_at=? WHERE id=? AND status='pending'", [$approve ? 'applied' : 'rejected', s_clean($note, 500), (string)$u['username'], now_utc(), $m['id']])->rowCount();
    if (!$n) return 'Cette demande est déjà traitée.';
    $m['status'] = $approve ? 'applied' : 'rejected'; $m['admin_note'] = s_clean($note, 500);
    audit($approve ? 'modification_confirmee' : 'modification_refusee', $u, 'booking', (string)$b['ref'], dgm_code($b, (int)$m['n']));
    $nb = booking_get((string)$b['ref']) ?? $b;
    dgm_mail_client($nb, $m, $approve ? 'ok' : 'rej');
    if ($approve) dgm_notify_amb($nb, $m);
    return '';
}

/* ---------- État pour la page client ---------- */
function dgm_client_state(array $b, string $lang): array {
    dgm_schema();
    $pol = dgm_open($b) ? dgm_policy($b) : ['change' => 'closed', 'cancel' => 'none'];
    $f = []; $cur = dgm_values($b);
    foreach (dgm_fields($b) as $k => $t) $f[] = ['f' => $k, 'type' => $t, 'label' => dgm_label($k, $lang), 'value' => (string)$cur[$k]];
    $blocked = [];
    if ($b['kind'] === 'acc') {
        $doc = doc_get('cal', $b['item_id'] . '--' . $b['unit_id']) ?? [];
        foreach ($doc['blocks'] ?? [] as $k) if (!empty($k['a']) && !empty($k['b']) && $k['b'] > today_ma() && ($k['t'] ?? '') !== $b['ref']) $blocked[] = ['a' => $k['a'], 'b' => $k['b']];
        foreach (q("SELECT starts_on a, ends_on b FROM bookings WHERE kind='acc' AND item_id=? AND unit_id=? AND ref<>? AND ends_on>? AND status='paid'", [$b['item_id'], $b['unit_id'], $b['ref'], today_ma()])->fetchAll() as $r) $blocked[] = $r;
    }
    $hist = [];
    foreach (dgm_list((string)$b['ref']) as $m) {
        $st = $m['kind'] === 'cancel' ? 'st_' . $m['tier'] : 'st_' . $m['status'];
        $hist[] = ['code' => dgm_code($b, (int)$m['n']), 'status' => dgm_t($lang, $st), 'at' => substr((string)$m['created_at'], 0, 10),
                   'changes' => array_map(fn($c) => ['label' => dgm_label($c['f'], $lang), 'old' => dgm_show($c['f'], (string)$c['old'], $lang), 'new' => dgm_show($c['f'], (string)$c['new'], $lang)], array_filter($m['ch'], fn($c) => $c['f'] !== 'status'))];
    }
    return ['ref' => $b['ref'], 'code' => (string)($b['code'] ?? ''), 'status' => $b['status'], 'kind' => $b['kind'], 'label' => $b['item_label'], 'name' => $b['customer_name'],
            'item' => $b['item_id'], 'unit' => $b['unit_id'], 'fields' => $f, 'change' => $pol['change'], 'cancel' => $pol['cancel'], 'paid' => $b['paid_c'] / 100, 'blocked' => $blocked,
            'pending' => dgm_pending((string)$b['ref']) !== null, 'history' => $hist, 'today' => today_ma(),
            'refund' => $pol['cancel'] === 'full' ? $b['paid_c'] / 100 : 0];
}
/** Point d'entrée POST public. $in = JSON ; action = change | cancel. Renvoie le tableau JSON. */
function dgm_public_post(array $b, array $in): array {
    $lang = in_array($in['l'] ?? '', ['fr', 'en', 'es', 'ar'], true) ? (string)$in['l'] : dgm_lang($b);
    // les courriels de réponse partent dans la langue de la réservation, mais les messages d'erreur dans celle de la page
    try {
        ensure_bureau_schema();
        if (($in['action'] ?? '') === 'cancel') {
            if (empty($in['confirm'])) { $p = dgm_open($b) ? dgm_policy($b) : ['cancel' => 'none']; return ['preview' => true, 'cancel' => $p['cancel'], 'amount' => $b['paid_c'] / 100]; }
            $r = dgm_cancel($b, 'client', null, (string)($in['reason'] ?? ''));
            return ['ok' => true, 'tier' => $r['tier'], 'code' => dgm_code($b, (int)$r['mod']['n']), 'refund' => $r['mod']['refund_c'] / 100, 'kept' => $r['mod']['kept_c'] / 100];
        }
        $r = dgm_change($b, is_array($in['f'] ?? null) ? $in['f'] : [], 'client', false, (string)($in['reason'] ?? ''));
        return ['ok' => true, 'tier' => $r['tier'], 'code' => dgm_code($b, (int)$r['mod']['n'])];
    } catch (BookingError $e) { return ['error' => $e->getMessage()] + $e->extra + ['http' => $e->http]; }
}
/** « Où est mon lien ? » : n'envoie rien dans la réponse ; le lien part à l'adresse de la réservation si les données correspondent. */
function dgm_find(string $ref, string $name, string $email, string $lang): array {
    $lang = in_array($lang, ['fr', 'en', 'es', 'ar'], true) ? $lang : 'fr';
    $ip = client_ip();
    if (!nt_claim('dgf' . substr(sha1($ip), 0, 14) . gmdate('YmdHi')) || !nt_claim('dgr' . substr(sha1($ref), 0, 14) . gmdate('YmdH'))) return ['error' => dgm_t($lang, 'e_rate'), 'http' => 429];
    $b = preg_match('/^SV-[A-Z0-9]{7}$/', $ref) ? booking_get($ref) : null;
    $norm = fn(string $s) => preg_replace('/[^a-z0-9]/', '', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s));
    if ($b && $b['status'] === 'paid' && strtolower(trim($email)) === strtolower((string)$b['email']) && $norm($name) !== '' && $norm($name) === $norm((string)$b['customer_name'])) {
        $bl = dgm_lang($b); $t = fn($k) => dgm_t($bl, $k);
        $inner = '<p style="margin:0 0 10px">' . h($t('hello')) . ' ' . h((string)$b['customer_name']) . ',</p><p style="margin:0 0 14px">' . h($b['ref'] . ' · ' . $b['item_label']) . '</p>' . mail_button(dgm_manage_url($b), $t('manage'));
        mailer_send((string)$b['email'], $b['ref'] . ' · ' . $t('manage'), $t('manage') . ' : ' . dgm_manage_url($b), mail_layout($t('manage'), $inner, $bl), ['replyTo' => manager_mail()]);
    }
    return ['ok' => true, 'msg' => dgm_t($lang, 'find_ok')];
}
