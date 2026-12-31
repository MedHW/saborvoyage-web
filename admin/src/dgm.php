<?php
declare(strict_types=1);
require_once __DIR__ . '/langx.php';
/* DGM · Département de Gestion des Modifications.
   Une « modification » = un ITEM rattaché à une réservation : CODE-M1, CODE-M2… (changement de date, coordonnées, annulation).
   Le client la demande depuis « Gérer ma réservation » (lien du courriel de confirmation) ; le serveur applique TOUJOURS les règles de délai :
   le navigateur n'a aucun pouvoir (il n'envoie que les nouvelles valeurs). Rien n'est jamais supprimé : chaque item garde l'avant/après.
   Délais (conditions générales) :
     transferts    : ≥ 48 h avant → changement automatique (le gestionnaire est prévenu) · de 48 h à 12 h → demande « sans garantie » que le gestionnaire confirme ou refuse · < 12 h → pas depuis le site
     excursions    : changement ou annulation jusqu'à 72 h avant
     logements     : annulation intégrale jusqu'à 14 jours avant ; ensuite l'agence garde le payé
     chauffeur privé et location de voiture : 5 jours
   Annulation : dans le délai → remboursement intégral sous 14 jours (à faire à la main dans Payzone, puis « J'ai remboursé le client ») ; hors délai → le payé reste acquis. */

const DGM_KIND = ['date' => 'Changement de date', 'contact' => 'Coordonnées', 'cancel' => 'Annulation', 'manual' => 'Modification manuelle'];
const DGM_TIER = ['auto' => 'Automatique', 'request' => 'Demande à confirmer', 'cancel_full' => 'Annulation · remboursement', 'cancel_kept' => 'Annulation · montant conservé', 'manual' => 'Manuelle (propriétaire)'];
const DGM_STATUS = ['pending' => 'À traiter', 'applied' => 'Appliquée', 'rejected' => 'Refusée'];
/** Heures (ou jours pour les logements) avant le service. */
const DGM_H = ['transfer' => ['auto' => 48, 'req' => 12, 'cancel' => 48], 'exc' => ['change' => 72, 'cancel' => 72], 'chauf' => ['change' => 120, 'cancel' => 120], 'rent' => ['change' => 120, 'cancel' => 120]];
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

/* ---------- Textes (client) : fr · en · es · ar ---------- */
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
       'f_date' => 'Date', 'f_time' => 'Heure', 'f_rdate' => 'Date du retour', 'f_rtime' => 'Heure du retour', 'f_flight' => 'Vol', 'f_phone' => 'Téléphone', 'f_email' => 'E-mail', 'f_sign' => 'Pancarte', 'f_a' => 'Arrivée', 'f_b' => 'Départ', 'f_arr' => 'Heure d\'arrivée', 'f_from' => 'Prise en charge', 'f_to' => 'Destination', 'f_pick' => 'Prise en charge', 'f_hotel' => 'Prise en charge', 'f_pax' => 'Personnes', 'f_total' => 'Total', 'delta' => 'Écart de prix', 'newtotal' => 'Nouveau total', 'moved' => 'L\'adresse e-mail de cette réservation a été remplacée. Si vous n\'êtes pas à l\'origine de ce changement, répondez à ce message.',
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
       'f_date' => 'Date', 'f_time' => 'Time', 'f_rdate' => 'Return date', 'f_rtime' => 'Return time', 'f_flight' => 'Flight', 'f_phone' => 'Phone', 'f_email' => 'Email', 'f_sign' => 'Name sign', 'f_a' => 'Check-in', 'f_b' => 'Check-out', 'f_arr' => 'Arrival time', 'f_from' => 'Pick-up', 'f_to' => 'Destination', 'f_pick' => 'Pick-up', 'f_hotel' => 'Pick-up', 'f_pax' => 'Guests', 'f_total' => 'Total', 'delta' => 'Price difference', 'newtotal' => 'New total', 'moved' => 'The email address of this booking has been replaced. If you did not make this change, reply to this message.',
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
       'f_date' => 'Fecha', 'f_time' => 'Hora', 'f_rdate' => 'Fecha de regreso', 'f_rtime' => 'Hora de regreso', 'f_flight' => 'Vuelo', 'f_phone' => 'Teléfono', 'f_email' => 'Correo', 'f_sign' => 'Cartel', 'f_a' => 'Llegada', 'f_b' => 'Salida', 'f_arr' => 'Hora de llegada', 'f_from' => 'Recogida', 'f_to' => 'Destino', 'f_pick' => 'Recogida', 'f_hotel' => 'Recogida', 'f_pax' => 'Personas', 'f_total' => 'Total', 'delta' => 'Diferencia de precio', 'newtotal' => 'Nuevo total', 'moved' => 'El correo de esta reserva se ha sustituido. Si usted no ha hecho este cambio, responda a este mensaje.',
       'st_cancel_full' => 'Cancelada · reembolso en 14 días', 'st_cancel_kept' => 'Cancelada · importe retenido', 'st_applied' => 'Aplicada', 'st_pending' => 'Pendiente de confirmación', 'st_rejected' => 'Rechazada'],
     'ar' => ['manage' => 'إدارة حجزي', 'hello' => 'مرحباً', 'ref' => 'المرجع', 'service' => 'الخدمة', 'before' => 'قبل', 'after' => 'بعد', 'refund' => 'المبلغ المسترد', 'kept' => 'المبلغ المحتفظ به',
       'req_title' => 'تم استلام الطلب', 'req_intro' => 'توصلنا بطلب التعديل. يبقى حجزكم سارياً كما هو إلى حين ردنا. سنبذل ما في وسعنا لقبوله دون ضمان.',
       'ok_title' => 'تم تأكيد التعديل', 'ok_intro' => 'تم تحديث حجزكم. إليكم ما تغير.',
       'rej_title' => 'تعذر التعديل', 'rej_intro' => 'نأسف لعدم تمكننا من قبول هذا التعديل. يبقى حجزكم سارياً كما كان. في حال الإلغاء تُطبق الشروط العامة.',
       'cx_full_title' => 'تم تأكيد الإلغاء', 'cx_full_intro' => 'تم إلغاء حجزكم. سيصل مبلغ {amount} إلى بطاقتكم خلال 14 يوماً. شكراً على ثقتكم، ونبقى رهن إشارتكم متى احتجتم إلينا.',
       'cx_kept_title' => 'تم تأكيد الإلغاء', 'cx_kept_intro' => 'تم إلغاء حجزكم بعد انقضاء الأجل المحدد: وفق الشروط، يبقى المبلغ المدفوع لدى الوكالة. شكراً على ثقتكم، ونبقى رهن إشارتكم.',
       'policy' => 'الإلغاء والاسترداد', 'note' => 'ملاحظة', 'closing' => 'لديكم سؤال؟ أجيبوا على هذه الرسالة أو راسلونا عبر واتساب.',
       'e_closed' => 'لم يعد هذا التغيير ممكناً من الموقع. راسلونا عبر واتساب وسنحاول مساعدتكم.', 'e_none' => 'لا توجد تغييرات لحفظها.', 'e_pending' => 'هناك طلب قيد المعالجة لهذا الحجز.',
       'e_state' => 'لم يعد من الممكن تعديل هذا الحجز.', 'e_busy' => 'هذه التواريخ غير متاحة.', 'e_date' => 'تاريخ أو وقت غير صالح.', 'e_mail' => 'تحققوا من البريد الإلكتروني.', 'e_tel' => 'أدخلوا رقم هاتف صالحاً.',
       'e_rate' => 'طلبات كثيرة، حاولوا لاحقاً.', 'find_ok' => 'إذا طابقت هذه المعلومات حجزاً، نرسل الرابط إلى البريد الإلكتروني الخاص بالحجز.',
       'f_date' => 'التاريخ', 'f_time' => 'الوقت', 'f_rdate' => 'تاريخ العودة', 'f_rtime' => 'وقت العودة', 'f_flight' => 'الرحلة الجوية', 'f_phone' => 'الهاتف', 'f_email' => 'البريد الإلكتروني', 'f_sign' => 'اللافتة', 'f_a' => 'الوصول', 'f_b' => 'المغادرة', 'f_arr' => 'ساعة الوصول',
       'f_from' => 'نقطة الانطلاق', 'f_to' => 'الوجهة', 'f_pick' => 'نقطة الانطلاق', 'f_hotel' => 'نقطة الانطلاق', 'f_pax' => 'الأشخاص', 'f_total' => 'المجموع', 'delta' => 'فرق السعر', 'newtotal' => 'المجموع الجديد', 'moved' => 'تم تغيير البريد الإلكتروني لهذا الحجز. إذا لم تقوموا بهذا التغيير، أجيبوا على هذه الرسالة.',
       'st_cancel_full' => 'ملغى · استرداد خلال 14 يوماً', 'st_cancel_kept' => 'ملغى · المبلغ محتفظ به', 'st_applied' => 'مُطبَّق', 'st_pending' => 'في انتظار التأكيد', 'st_rejected' => 'مرفوض'],
    ];
    $T += langx('dgm');
    $l = isset($T[$lang]) ? $lang : 'fr';
    $s = $T[$l][$k] ?? $T['fr'][$k] ?? $k;
    foreach ($v as $a => $b) $s = str_replace('{' . $a . '}', (string)$b, $s);
    return $s;
}
function dgm_lang(array $b): string { return site_lang($b['lang'] ?? 'fr'); }

/* ---------- Champs modifiables et valeurs actuelles ---------- */
/** Champs modifiables. 'sch' = horaire (soumis aux délais) ; 'ops' = coordonnées et détails (toujours possibles) ; 'own' = lieu et personnes, seulement en saisie manuelle du propriétaire. */
function dgm_fields(array $b, bool $owner = false): array {
    $d = $b['d'] ?? []; $o = []; $k = (string)$b['kind'];
    if ($owner && $k === 'transfer') { $o['from'] = 'own'; $o['to'] = 'own'; }
    if ($owner && $k === 'chauf') $o['pick'] = 'own';
    if ($owner && $k === 'exc') $o['hotel'] = 'own';
    if ($k === 'transfer') { $o['date'] = 'sch'; $o['time'] = 'sch'; if (($d['trip'] ?? '') === 'ret') { $o['rdate'] = 'sch'; $o['rtime'] = 'sch'; } $o['flight'] = 'ops'; }
    elseif ($k === 'chauf') { $o['date'] = 'sch'; $o['time'] = 'sch'; $o['sign'] = 'ops'; }
    elseif ($k === 'rent') { $o['date'] = 'sch'; $o['time'] = 'sch'; $o['rdate'] = 'sch'; $o['rtime'] = 'sch'; $o['flight'] = 'ops'; }
    elseif ($k === 'exc') { $o['date'] = 'sch'; }
    elseif ($k === 'acc') { $o['a'] = 'sch'; $o['b'] = 'sch'; $o['arr'] = 'ops'; }
    if ($owner && $k !== 'rent') $o['pax'] = 'own';
    $o['phone'] = 'ops'; $o['email'] = 'ops';
    return $o;
}
function dgm_values(array $b): array {
    $d = $b['d'] ?? []; $v = [];
    foreach (dgm_fields($b, true) as $f => $t) {
        $v[$f] = match ($f) { 'phone' => (string)$b['phone'], 'email' => (string)$b['email'], 'a' => (string)$b['starts_on'], 'b' => (string)$b['ends_on'],
                              'date' => (string)($b['kind'] === 'exc' ? $b['starts_on'] : ($d['date'] ?? $b['starts_on'])), 'arr' => (string)($d['arr'] ?? '15:00'),
                              'from' => (string)($d['from']['name'] ?? ''), 'to' => (string)($d['to']['name'] ?? ''), 'pick' => (string)($d['pick']['name'] ?? ''),
                              'pax' => dgm_pax($b) > 0 ? (string)dgm_pax($b) : '', default => (string)($d[$f] ?? '') };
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
/** Heures avant le service, avec éventuellement de nouvelles valeurs ($leg = 'r' : le retour d'un aller-retour). Logements : jours × 24, sans tenir compte de l'heure. */
function dgm_left(array $b, array $v = [], string $leg = ''): float {
    $cur = $v + dgm_values($b);
    if ($leg === 'r') return isset($cur['rdate']) ? dgm_hours_to((string)$cur['rdate'], (string)$cur['rtime']) : -1.0;
    return match ($b['kind']) {
        'transfer', 'chauf', 'rent' => dgm_hours_to((string)$cur['date'], (string)($cur['time'] ?? '08:00')),
        'exc' => dgm_hours_to((string)$cur['date'], '08:00'),
        default => dgm_days_to((string)$cur['a']) * 24.0,
    };
}
/** Annulation : remboursement intégral dans le délai ? */
function dgm_cancel_full(array $b): bool {
    $h = dgm_left($b);
    return match ($b['kind']) {
        'transfer' => $h >= DGM_H['transfer']['cancel'], 'exc' => $h >= DGM_H['exc']['cancel'], 'chauf', 'rent' => $h > DGM_H[$b['kind']]['cancel'],
        default => $h >= DGM_ACC_DAYS * 24,
    };
}
/** Niveau d'un horaire selon les heures restantes : 'auto' | 'request' | 'closed'. */
function dgm_tier_of(string $kind, float $h): string {
    if ($h <= 0) return 'closed';
    return match ($kind) {
        'transfer' => $h >= DGM_H['transfer']['auto'] ? 'auto' : ($h >= DGM_H['transfer']['req'] ? 'request' : 'closed'),
        'exc' => $h >= DGM_H['exc']['change'] ? 'request' : 'closed',
        'chauf', 'rent' => $h > DGM_H[$kind]['change'] ? 'request' : 'closed',
        default => $h >= DGM_ACC_DAYS * 24 ? 'request' : 'closed',
    };
}
/** Niveau d'un changement d'horaire. Chaque trajet d'un aller-retour a son propre délai ; l'horaire d'origine ET le nouveau doivent le respecter. */
function dgm_sched_tier(array $b, array $new): string {
    $legs = [];
    if (array_intersect(array_keys($new), ['date', 'time', 'a', 'b'])) $legs[] = '';
    if (array_intersect(array_keys($new), ['rdate', 'rtime'])) $legs[] = 'r';
    $rank = ['auto' => 0, 'request' => 1, 'closed' => 2]; $t = 'auto';
    foreach ($legs as $leg) {
        $o = dgm_tier_of((string)$b['kind'], dgm_left($b, [], $leg)); $nw = dgm_left($b, $new, $leg);
        // transferts : le nouvel horaire suit les mêmes délais ; ailleurs l'équipe confirme toujours, il suffit qu'il soit à venir
        $n = $b['kind'] === 'transfer' ? dgm_tier_of('transfer', $nw) : ($nw > 0 ? 'request' : 'closed');
        foreach ([$o, $n] as $x) if ($rank[$x] > $rank[$t]) $t = $x;
    }
    return $t;
}
/** Ce que le client peut faire maintenant : change (aller ou service), back (retour), cancel. */
function dgm_policy(array $b): array {
    $o = ['change' => dgm_tier_of((string)$b['kind'], dgm_left($b)), 'back' => 'closed', 'cancel' => dgm_left($b) <= 0 ? 'none' : (dgm_cancel_full($b) ? 'full' : 'kept')];
    if ($b['kind'] === 'transfer' && ($b['d']['trip'] ?? '') === 'ret') $o['back'] = dgm_tier_of('transfer', dgm_left($b, [], 'r'));
    if ($b['kind'] === 'rent') $o['back'] = dgm_tier_of('rent', dgm_left($b, [], 'r'));
    return $o;
}
/** Réservation annulée hors délai : le payé reste acquis, il n'y a rien à rembourser (sauf si le propriétaire le décide : « J'ai remboursé » reste possible dans Payzone, mais n'est plus proposé). */
function dgm_kept(array $b): bool { try { dgm_schema(); $m = q("SELECT tier FROM mods WHERE ref=? AND kind='cancel' ORDER BY n DESC LIMIT 1", [$b['ref']])->fetch(); return $m && $m['tier'] === 'cancel_kept'; } catch (Throwable $e) { return false; } }
function dgm_open(array $b): bool { return $b['status'] === 'paid' && max(dgm_left($b), dgm_left($b, [], 'r')) > 0; }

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
function dgm_clean(array $b, array $in, string $lang, bool $owner = false): array {
    $cur = dgm_values($b); $fields = dgm_fields($b, $owner); $new = [];
    foreach ($fields as $f => $t) {
        if (!array_key_exists($f, $in) || !is_scalar($in[$f])) continue;
        $v = s_clean($in[$f], 160);
        if ($v === (string)($cur[$f] ?? '')) continue;   // inchangé : rien à valider (une réservation externe peut ne pas avoir d'e-mail)
        try {
            if (in_array($f, ['date', 'rdate', 'a', 'b'], true)) $v = ok_date($v);
            elseif (in_array($f, ['time', 'rtime'], true)) $v = ok_time($v);
            elseif ($f === 'arr') { if (!preg_match('/^(1[5-9]|2[0-3]):[0-5]\d$|^00:00$/', $v)) throw new BookingError(''); }
            elseif ($f === 'flight') $v = mb_substr($v, 0, 20);
            elseif ($f === 'sign') $v = mb_substr($v, 0, 60);
            elseif ($f === 'pax') { if (!ctype_digit($v) || (int)$v < 1 || (int)$v > 40) throw new BookingError(''); $v = (string)(int)$v; }
            elseif (in_array($f, ['from', 'to', 'pick', 'hotel'], true)) { $v = mb_substr($v, 0, 120); if ($v === '') continue; }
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
    if (in_array($b['kind'], ['transfer', 'rent'], true) && !empty($all['rdate']) && ($all['rdate'] . ' ' . ($all['rtime'] ?? '')) <= ($all['date'] . ' ' . $all['time'])) throw new BookingError(dgm_t($lang, 'e_date'));
    if (isset($new['date']) && $new['date'] < $today) throw new BookingError(dgm_t($lang, 'e_date'));
    if ($b['kind'] === 'acc' && (isset($new['a']) || isset($new['b']))) {
        $n = nights_between($all['a'], $all['b']);
        if ($n < 1 || $n > 60 || $all['a'] < $today) throw new BookingError(dgm_t($lang, 'e_date'));
        if (acc_clash((string)$b['item_id'], (string)$b['unit_id'], $all['a'], $all['b'], (string)$b['ref'])) throw new BookingError(dgm_t($lang, 'e_busy'), 409, ['code' => 'busy']);
        $delta = dgm_acc_delta($b, $all['a'], $all['b']);
    }
    if ($b['kind'] === 'rent' && array_intersect(array_keys($new), ['date', 'time', 'rdate', 'rtime'])) $delta = rent_delta($b, $all, dgm_t($lang, 'e_date'), dgm_t($lang, 'e_busy'));
    $ch = [];
    foreach ($new as $f => $v) $ch[] = ['f' => $f, 'old' => (string)($cur[$f] ?? ''), 'new' => $v];
    return [$ch, $delta];
}
function dgm_acc_total(array $b, string $a, string $z): int {
    foreach (doc_all()['acc'] as $r) if ($r['id'] === $b['item_id']) foreach ($r['units'] ?? [] as $u) if (($u['id'] ?? '') === $b['unit_id'])
        return (int)px_stay(doc_get('px', $r['id'] . '--' . $u['id']), (float)($u['p'] ?? 0), $a, $z, sg_rules())['total_c'];
    return 0;
}
function dgm_acc_delta(array $b, string $a, string $z): int {
    $o = dgm_acc_total($b, (string)$b['starts_on'], (string)$b['ends_on']); $n = dgm_acc_total($b, $a, $z);
    if ($o <= 0 || $n <= 0) return 0;
    // une remise obtenue avec un code s'applique dans la même proportion aux nouvelles dates
    $full = (int)$b['total_c'] + (int)($b['promo_c'] ?? 0); $k = (int)($b['promo_c'] ?? 0) > 0 && $full > 0 ? (int)$b['total_c'] / $full : 1.0;
    return (int)round(($n - $o) * $k);
}

/* ---------- Appliquer ---------- */
/** Écrit les changements dans la réservation (et les calendriers). Tout le reste du système (app, calendrier d'équipe, iCal) lit ces colonnes. */
function dgm_apply_changes(array $b, array $changes, int $delta = 0, string $by = 'client'): void {
    $d = $b['d'] ?? []; $label = (string)$b['item_label']; $start = (string)$b['starts_on']; $end = (string)$b['ends_on']; $mail = (string)$b['email']; $tel = (string)$b['phone']; $total = (int)$b['total_c'];
    $dateChanged = false; $moved = false;
    foreach ($changes as $c) {
        $f = $c['f']; $v = $c['new'];
        switch ($f) {
            case 'phone': $tel = $v; break;
            case 'email': $mail = $v; break;
            case 'date': $d['date'] = $v; $start = $v; if ($b['kind'] === 'exc') $end = $v; elseif (($d['trip'] ?? '') !== 'ret') $end = $v; $dateChanged = true; break;
            case 'time': $d['time'] = $v; break;
            case 'rdate': $d['rdate'] = $v; $end = $v; break;
            case 'rtime': $d['rtime'] = $v; break;
            case 'pax': $d[['transfer' => 'passengers', 'exc' => 'people', 'acc' => 'guests'][$b['kind']] ?? 'pax'] = (int)$v; break;
            /* nouvelle adresse : les coordonnées de l'ancienne ne valent plus rien, la carte se rouvre avec le nom du lieu */
            case 'from': case 'to': case 'pick':
                if ($c['old'] !== '') $label = str_replace((string)$c['old'], $v, $label);
                $d[$f] = array_intersect_key((array)($d[$f] ?? []), ['type' => 1]) + ['name' => $v, 'city' => '']; $moved = true; break;
            case 'hotel': $d['hotel'] = $v; if (!empty($d['pickup'])) $d['pickup'] = ['name' => $v, 'map' => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($v)]; break;
            case 'a': $start = $v; $dateChanged = true; break;
            case 'b': $end = $v; $dateChanged = true; break;
            default: $d[$f] = $v;
        }
    }
    if ($moved && $b['kind'] === 'transfer') { $d['map'] = 'https://www.google.com/maps/dir/?api=1&origin=' . rawurlencode((string)($d['from']['name'] ?? '')) . '&destination=' . rawurlencode((string)($d['to']['name'] ?? '')); }
    if ($moved && $b['kind'] === 'chauf') $d['map'] = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode((string)$d['pick']['name']);
    if ($b['kind'] === 'rent') $d['days'] = rent_days(['grace_min' => (int)($d['grace_min'] ?? 60)], (string)$d['date'], (string)$d['time'], (string)$d['rdate'], (string)$d['rtime']);
    if ($b['kind'] === 'exc' && $dateChanged && !empty($d['place'])) {   // le lieu suit la nouvelle date (le client l'a vu avant de la demander)
        $xe = null; foreach (doc_all()['exc'] as $e) if ($e['id'] === (string)$b['item_id']) $xe = $e;
        if ($xe && ($pl = exc_place($xe, $start)) && $pl['k'] !== 'none') $d['place'] = ['name' => $pl['name'], 'meet' => $pl['meet'], 'map' => $pl['map'], 'alt' => $pl['k'] === 'alt'];
    }
    if ($b['kind'] === 'acc' && $dateChanged) {
        $d['nights'] = nights_between($start, $end);
        $s = null; foreach (doc_all()['acc'] as $r) if ($r['id'] === $b['item_id']) foreach ($r['units'] ?? [] as $u) if (($u['id'] ?? '') === $b['unit_id']) $s = px_stay(doc_get('px', $r['id'] . '--' . $u['id']), (float)($u['p'] ?? 0), $start, $end, sg_rules());
        if ($s) { $d['nightly'] = array_map(fn($c) => $c / 100, $s['nights_c']); $d['surge'] = $s['why']; $d['unit_price'] = round($s['total_c'] / 100 / max(1, $d['nights']), 2); }
        unblock_calendar($b);
    }
    $total = max(0, $total + $delta);
    q('UPDATE bookings SET starts_on=?, ends_on=?, item_label=?, details=?, email=?, phone=?, total_c=?, updated_at=? WHERE id=?',
      [$start, $end, mb_substr($label, 0, 250), json_encode($d, JSON_UNESCAPED_UNICODE), $mail, $tel, $total, now_utc(), $b['id']]);
    if ($b['kind'] === 'acc' && $dateChanged) { $nb = booking_get((string)$b['ref']); if ($nb) block_calendar($nb); }
    /* Notes de changement (2G) : visibles sur la carte de réservation, dans l'app et les calendriers (si bk_log_add existe). */
    if (function_exists('bk_log_add')) {
        $kinds = ['date' => 'day', 'rdate' => 'day', 'a' => 'day', 'b' => 'day', 'time' => 'time', 'rtime' => 'time', 'arr' => 'time', 'from' => 'addr', 'to' => 'addr', 'pick' => 'addr', 'hotel' => 'addr', 'pax' => 'pax'];
        foreach ($changes as $c) {
            if (in_array($c['f'], ['phone', 'email'], true)) continue;   // coordonnées : pas dans une note que lit toute l'équipe
            $note = !isset($kinds[$c['f']]) ? dgm_label($c['f'], 'fr') . ' : ' : '';
            try { bk_log_add((string)$b['ref'], $b['ref'] . (in_array($c['f'], ['rdate', 'rtime'], true) ? '-back' : ''), $kinds[$c['f']] ?? 'note', $note . dgm_show($c['f'], (string)$c['old']), $note . dgm_show($c['f'], (string)$c['new']), $by === 'client' ? 'Client' : $by); }
            catch (Throwable $e) { error_log('dgm bk_log_add: ' . $e->getMessage()); }
        }
    }
    dgm_tell_driver($b, $changes);
}

/** Le chauffeur attribué est prévenu (application + Telegram) et les alertes déjà parties pour l'ancien horaire sont réarmées. Jamais bloquant. */
function dgm_tell_driver(array $b, array $changes): void {
    try {
        if (!function_exists('app_notify') || !function_exists('app_driver_user')) return;
        ensure_app_schema(); $nb = booking_get((string)$b['ref']) ?? $b; $d = $nb['d'] ?? [];
        $by = []; foreach ($changes as $c) $by[in_array($c['f'], ['rdate', 'rtime'], true) ? '-back' : (in_array($c['f'], ['phone', 'email'], true) ? 'x' : '-out')][] = $c;
        unset($by['x']);
        if ($b['kind'] === 'transfer' && !empty($by['-out']) && array_intersect(array_column($by['-out'], 'f'), ['from', 'to', 'pax'])) $by['-back'] = array_merge($by['-back'] ?? [], array_filter($by['-out'], fn($c) => in_array($c['f'], ['from', 'to', 'pax'], true)));
        foreach ($by as $sfx => $ch) {
            $ev = $b['ref'] . (in_array($b['kind'], ['transfer', 'chauf'], true) ? $sfx : '');
            if (array_intersect(array_column($ch, 'f'), ['date', 'time', 'rdate', 'rtime']))
                foreach (['pre', 'late', 'late2', 'nodrv'] as $k) foreach (q('SELECT id,dkey FROM app_msg WHERE dkey LIKE ?', [$k . ':' . $ev . ':%'])->fetchAll() as $r) q('UPDATE app_msg SET dkey=? WHERE id=?', [mb_substr('old' . $r['id'] . ':' . $r['dkey'], 0, 100), $r['id']]);
            $a = q('SELECT who FROM cal_assign WHERE ev=?', [$ev])->fetch(); if (!$a || !($dv = app_driver_user((string)$a['who']))) continue;
            $l = app_lang_of($dv); $T = ['fr' => 'Service modifié', 'en' => 'Job changed', 'es' => 'Servicio modificado', 'ar' => 'تم تعديل الخدمة'][$l] ?? 'Service modifié';
            $when = $sfx === '-back' ? dgm_show('rdate', (string)($d['rdate'] ?? ''), $l) . ' ' . ($d['rtime'] ?? '') : dgm_show('date', (string)($d['date'] ?? $nb['starts_on']), $l) . ' ' . ($d['time'] ?? '');
            app_notify((int)$dv['id'], 'assign', $T . ' · ' . trim($when), implode(' · ', array_map(fn($c) => dgm_label($c['f'], $l) . ' : ' . dgm_show($c['f'], (string)$c['old'], $l) . ' → ' . dgm_show($c['f'], (string)$c['new'], $l), $ch)), $ev, 'mod:' . $ev . ':' . $dv['id'] . ':' . bin2hex(random_bytes(3)));
        }
        if (function_exists('app_rev_bump')) app_rev_bump();
    } catch (Throwable $e) { error_log('dgm_tell_driver: ' . $e->getMessage()); }
}

/* ---------- Courriels ---------- */
/** Nombre de personnes de la réservation (2I) : logement guests, transfert passengers, excursion people. */
function dgm_pax(array $b): int { $d = $b['d'] ?? []; return (int)($d['guests'] ?? $d['passengers'] ?? $d['people'] ?? $d['pax'] ?? 0); }
function dgm_signed(int $c): string { return ($c > 0 ? '+' : '−') . money(abs($c)); }
/** Date et heure du Maroc d'un instant enregistré en UTC. */
function dgm_at(string $utc): string { try { return (new DateTime($utc . ' UTC'))->setTimezone(new DateTimeZone('Africa/Casablanca'))->format(strlen($utc) > 10 ? 'd/m/Y · H:i' : 'd/m/Y'); } catch (Throwable $e) { return $utc; } }
function dgm_pax_label(string $lang): string { return ['en' => 'Guests', 'es' => 'Personas', 'ar' => 'الأشخاص'][$lang] ?? langx('pax')[$lang] ?? 'Personnes'; }
function dgm_mail_client(array $b, array $m, string $kind): void {
    if (trim((string)$b['email']) === '') return;   // réservation externe sans e-mail
    try {
        $lang = dgm_lang($b); $t = fn(string $k, array $v = []) => dgm_t($lang, $k, $v);
        $title = $t($kind . '_title'); $intro = $t($kind . '_intro', ['amount' => money((int)$m['refund_c'])]);
        $rows = [[$t('ref'), (string)(($b['code'] ?? '') !== '' ? $b['code'] : $b['ref']) . ' · ' . dgm_code($b, (int)$m['n'])], [$t('service'), $b['kind'] === 'rent' ? rent_service($b, $lang) : (string)$b['item_label']]];
        if (dgm_pax($b) > 0) $rows[] = [dgm_pax_label($lang), (string)dgm_pax($b)];
        foreach ($m['ch'] ?? [] as $c) $rows[] = [dgm_label($c['f'], $lang), dgm_show($c['f'], (string)$c['old'], $lang) . ' → ' . dgm_show($c['f'], (string)$c['new'], $lang)];
        if ((int)($m['delta_c'] ?? 0) !== 0 && $kind !== 'rej') { $rows[] = [$t('delta'), dgm_signed((int)$m['delta_c'])]; $rows[] = [$t('newtotal'), money((int)$b['total_c'] + ($kind === 'req' ? (int)$m['delta_c'] : 0))]; }
        if ($m['kind'] === 'cancel') $rows[] = [$m['refund_c'] > 0 ? $t('refund') : $t('kept'), money((int)($m['refund_c'] > 0 ? $m['refund_c'] : $m['kept_c']))];
        if (!empty($m['admin_note']) && $kind === 'rej') $rows[] = [$t('note'), (string)$m['admin_note']];
        $inner = '<p style="margin:0 0 10px">' . h($t('hello')) . ' ' . h((string)$b['customer_name']) . ',</p><p style="margin:0">' . h($intro) . '</p>' . mail_table($rows)
          . '<p style="margin:14px 0 0;font-size:14px"><a href="' . h(public_base() . lang_prefix($lang) . '/annulation') . '" style="color:#8F3B1F">' . h($t('policy')) . '</a></p><p style="margin:14px 0 0;font-size:14px">' . h($t('closing')) . '</p>';
        $text = $t('hello') . ' ' . $b['customer_name'] . ",\n\n" . $intro . "\n\n"; foreach ($rows as $r) $text .= $r[0] . ' : ' . $r[1] . "\n";
        $reply = bureau_get('fiscal')['email'] ?: manager_mail();
        $ok = mailer_send((string)$b['email'], (b_test($b) ? '[TEST] ' : '') . $b['ref'] . ' · ' . $title, $text, mail_layout($title, $inner, $lang), ['replyTo' => $reply]);
        // e-mail remplacé : l'ancienne adresse reçoit un court avis (protection si le lien est tombé dans d'autres mains)
        if ($kind === 'ok') foreach ($m['ch'] ?? [] as $c) if ($c['f'] === 'email' && $c['old'] !== '') mailer_send((string)$c['old'], (b_test($b) ? '[TEST] ' : '') . $b['ref'] . ' · ' . $title, $t('moved'), mail_layout($title, '<p style="margin:0">' . h($t('moved')) . '</p>', $lang), ['replyTo' => $reply]);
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
        if ((int)($m['delta_c'] ?? 0) !== 0) $lines[] = 'Écart de prix : ' . dgm_signed((int)$m['delta_c']);
        if ($m['kind'] === 'cancel') $lines[] = $m['refund_c'] > 0 ? 'Remboursement à faire : ' . money((int)$m['refund_c']) : 'Montant conservé : ' . money((int)$m['kept_c']);
        $body = $msg . ($lines ? "\n" . implode("\n", $lines) : '') . ($m['status'] === 'pending' ? "\nÀ confirmer ou refuser : " . admin_base() . '/modifications/' . $b['ref'] : '');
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
/** Excursion : assez de places à la nouvelle date ? L'équipe, en saisie manuelle, garde la main. */
function dgm_seats(array $b, array $new, string $lang): void {
    $x = doc_get('exc', (string)$b['item_id']); if (!$x) return;
    $l = exc_left(['id' => (string)$b['item_id']] + $x, (string)($new['date'] ?? $b['starts_on']), (string)$b['ref']);
    if ($l !== null && $l < (int)($new['pax'] ?? $b['d']['people'] ?? 1)) throw new BookingError(dgm_t($lang, 'e_busy'), 409, ['code' => 'busy']);
}
/** Étudie un changement sans rien écrire : valeurs, écart de prix et niveau. Lance BookingError si ce n'est pas possible. */
function dgm_plan(array $b, array $in, bool $manual = false, string $lang = ''): array {
    dgm_schema(); $lang = $lang !== '' ? $lang : dgm_lang($b);
    if ($b['status'] !== 'paid') throw new BookingError(dgm_t($lang, 'e_state'), 409);
    if (!$manual && !dgm_open($b)) throw new BookingError(dgm_t($lang, 'e_state'), 409);
    $new = dgm_clean($b, $in, $lang, $manual);
    // jour fermé : le client ne peut pas le demander ; l'équipe garde la main
    if (!$manual && $b['kind'] === 'exc' && isset($new['date']) && exc_closed(['id' => (string)$b['item_id']], (string)$new['date'])) throw new BookingError(dgm_t($lang, 'e_busy'), 409);
    if (!$manual && $b['kind'] === 'exc' && isset($new['date']) && ($xe = array_values(array_filter(doc_all()['exc'], fn($e) => $e['id'] === (string)$b['item_id']))[0] ?? null) && ($pl = exc_place($xe, (string)$new['date'])) && $pl['k'] === 'none') throw new BookingError(dgm_t($lang, 'e_busy'), 409);
    if (!$manual && $b['kind'] === 'exc' && isset($new['date'])) dgm_seats($b, $new, $lang);
    $fields = dgm_fields($b, $manual); $sch = array_values(array_filter(array_keys($new), fn($f) => $fields[$f] === 'sch'));
    $tot = null;   // nouveau total saisi par le propriétaire (facultatif)
    if ($manual && isset($in['total']) && is_scalar($in['total']) && trim((string)$in['total']) !== '') {
        $x = str_replace([' ', ','], ['', '.'], (string)$in['total']);
        if (!is_numeric($x) || (float)$x < 0 || (float)$x > 1000000) throw new BookingError('Total invalide.');
        if ((int)round((float)$x * 100) !== (int)$b['total_c']) $tot = (int)round((float)$x * 100);
    }
    if (!$new && $tot === null) throw new BookingError(dgm_t($lang, 'e_none'));
    if ($p = dgm_pending((string)$b['ref'])) {   // une demande attend : seules les coordonnées qu'elle ne touche pas restent libres
        if ($sch || $manual || array_intersect(array_keys($new), array_column($p['ch'], 'f'))) throw new BookingError(dgm_t($lang, 'e_pending'), 409);
    }
    $tier = 'auto'; $kind = $sch ? 'date' : 'contact';
    if ($manual) { $tier = 'manual'; $kind = 'manual'; }
    elseif ($sch && ($tier = dgm_sched_tier($b, $new)) === 'closed') throw new BookingError(dgm_t($lang, 'e_closed'), 403, ['code' => 'closed']);
    [$ch, $delta] = dgm_check($b, $new, $lang);
    if ($tot !== null) $delta = $tot - (int)$b['total_c'];
    return ['ch' => $ch, 'delta' => $delta, 'tier' => $tier, 'kind' => $kind];
}
/** Changement (client, ou propriétaire en mode manuel). $by = 'client' ou identifiant ; $manual = sans délais. Renvoie ['mod' => ligne, 'tier' => …]. */
function dgm_change(array $b, array $in, string $by = 'client', bool $manual = false, string $reason = '', bool $notify = true, string $lang = ''): array {
    ['ch' => $ch, 'delta' => $delta, 'tier' => $tier, 'kind' => $kind] = dgm_plan($b, $in, $manual, $lang);
    if ($tier === 'request') {
        $m = dgm_insert((string)$b['ref'], $kind, 'request', 'pending', $ch, $reason, $by, ['delta_c' => $delta]); $m['ch'] = $ch;
        audit('modification_demandee', null, 'booking', (string)$b['ref'], dgm_code($b, (int)$m['n']) . ' · à confirmer');
        if ($notify) { dgm_mail_client($b, $m, 'req'); dgm_notify_team($b, $m, 'Demande de modification à traiter'); }
        return ['mod' => $m, 'tier' => 'request'];
    }
    // l'item d'abord, puis la réservation : un changement appliqué laisse toujours sa trace
    $m = dgm_insert((string)$b['ref'], $kind, $tier, 'applied', $ch, $reason, $by, ['delta_c' => $delta]); $m['ch'] = $ch;
    try { dgm_apply_changes($b, $ch, $delta, $by); } catch (Throwable $e) { q('DELETE FROM mods WHERE id=?', [$m['id']]); throw $e; }
    $nb = booking_get((string)$b['ref']) ?? $b;
    audit('modification_appliquee', null, 'booking', (string)$b['ref'], dgm_code($b, (int)$m['n']) . ' · ' . $tier);
    if ($notify) dgm_mail_client($nb, $m, 'ok');
    dgm_notify_team($nb, $m, $tier === 'auto' ? 'Modification appliquée automatiquement' : 'Modification manuelle');
    dgm_notify_amb($nb, $m);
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
    if ($notify) dgm_mail_client($b, $m, $full ? 'cx_full' : 'cx_kept');
    dgm_notify_team($b, $m, 'Annulation');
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
        try { $new = []; foreach ($m['ch'] as $c) $new[$c['f']] = $c['new']; dgm_check($b, $new, 'fr'); if ($b['kind'] === 'exc') dgm_seats($b, $new, 'fr'); } catch (BookingError $e) { return $e->getMessage(); }
    }
    $n = q("UPDATE mods SET status=?, admin_note=?, decided_by=?, decided_at=? WHERE id=? AND status='pending'", [$approve ? 'applied' : 'rejected', s_clean($note, 500), (string)$u['username'], now_utc(), $m['id']])->rowCount();
    if (!$n) return 'Cette demande est déjà traitée.';
    // décision réservée (deux personnes ne peuvent pas décider en même temps) ; si l'écriture échoue, la demande revient « à traiter »
    if ($approve) try { dgm_apply_changes($b, $m['ch'], (int)$m['delta_c'], $m['by_who']); }
        catch (Throwable $e) { q("UPDATE mods SET status='pending', admin_note='', decided_by='', decided_at=NULL WHERE id=?", [$m['id']]); error_log('dgm_decide: ' . $e->getMessage()); return 'Le changement n\'a pas pu être appliqué. Rien n\'a été modifié : réessayez.'; }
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
    $open = dgm_open($b); $pol = $open ? dgm_policy($b) : ['change' => 'closed', 'back' => 'closed', 'cancel' => 'none']; $pend = dgm_pending((string)$b['ref']); $pf = $pend ? array_column($pend['ch'], 'f') : [];
    $f = []; $cur = dgm_values($b);
    foreach (dgm_fields($b) as $k => $t) $f[] = ['f' => $k, 'type' => $t, 'label' => dgm_label($k, $lang), 'value' => (string)$cur[$k],
        'tier' => !$open || in_array($k, $pf, true) ? 'closed' : ($t !== 'sch' ? 'auto' : ($pend ? 'closed' : $pol[in_array($k, ['rdate', 'rtime'], true) ? 'back' : 'change']))];
    $best = array_column(array_filter($f, fn($x) => $x['type'] === 'sch'), 'tier'); $chg = in_array('auto', $best, true) ? 'auto' : (in_array('request', $best, true) ? 'request' : 'closed');
    $info = []; foreach (voucher_lines($b, $lang) as $l) $info[] = $l;
    $blocked = [];
    if ($b['kind'] === 'acc') {
        $doc = doc_get('cal', $b['item_id'] . '--' . $b['unit_id']) ?? [];
        foreach ($doc['blocks'] ?? [] as $k) if (!empty($k['a']) && !empty($k['b']) && $k['b'] > today_ma() && ($k['t'] ?? '') !== $b['ref']) $blocked[] = ['a' => $k['a'], 'b' => $k['b']];
        foreach (q("SELECT starts_on a, ends_on b FROM bookings WHERE kind='acc' AND item_id=? AND unit_id=? AND is_test=0 AND ref<>? AND ends_on>? AND status='paid'", [$b['item_id'], $b['unit_id'], $b['ref'], today_ma()])->fetchAll() as $r) $blocked[] = $r;
    }
    $hist = [];
    foreach (dgm_list((string)$b['ref']) as $m) {
        $st = $m['kind'] === 'cancel' ? 'st_' . $m['tier'] : 'st_' . $m['status'];
        $hist[] = ['code' => dgm_code($b, (int)$m['n']), 'status' => dgm_t($lang, $st), 'state' => $m['kind'] === 'cancel' ? 'cancel' : $m['status'], 'at' => ldate(substr((string)$m['created_at'], 0, 10), $lang), 'delta' => (int)$m['delta_c'] / 100,
                   'changes' => array_map(fn($c) => ['label' => dgm_label($c['f'], $lang), 'old' => dgm_show($c['f'], (string)$c['old'], $lang), 'new' => dgm_show($c['f'], (string)$c['new'], $lang)], array_filter($m['ch'], fn($c) => $c['f'] !== 'status'))];
    }
    return ['ref' => $b['ref'], 'code' => (string)($b['code'] ?? ''), 'status' => $b['status'], 'kind' => $b['kind'], 'label' => $b['item_label'], 'name' => $b['customer_name'],
            'item' => $b['item_id'], 'unit' => $b['unit_id'], 'fields' => $f, 'info' => $info, 'open' => $open, 'change' => $chg, 'cancel' => $pol['cancel'], 'paid' => $b['paid_c'] / 100, 'blocked' => $blocked,
            'pending' => $pend !== null, 'history' => $hist, 'today' => today_ma(),
            'refund' => $pol['cancel'] === 'full' ? $b['paid_c'] / 100 : 0];
}
/** Point d'entrée POST public. $in = JSON ; action = change | cancel. Renvoie le tableau JSON. */
function dgm_public_post(array $b, array $in): array {
    $lang = in_array($in['l'] ?? '', SITE_LANGS, true) ? (string)$in['l'] : dgm_lang($b);
    // les courriels de réponse partent dans la langue de la réservation, mais les messages d'erreur dans celle de la page
    try {
        ensure_bureau_schema();
        if (($in['action'] ?? '') === 'cancel') {
            if (empty($in['confirm'])) { $p = dgm_open($b) ? dgm_policy($b) : ['cancel' => 'none']; return ['preview' => true, 'cancel' => $p['cancel'], 'amount' => $b['paid_c'] / 100]; }
            $r = dgm_cancel($b, 'client', null, is_scalar($in['reason'] ?? '') ? (string)($in['reason'] ?? '') : '');
            return ['ok' => true, 'tier' => $r['tier'], 'code' => dgm_code($b, (int)$r['mod']['n']), 'refund' => $r['mod']['refund_c'] / 100, 'kept' => $r['mod']['kept_c'] / 100];
        }
        $f = is_array($in['f'] ?? null) ? $in['f'] : [];
        if (empty($in['confirm'])) {   // toujours un récapitulatif avant d'enregistrer
            $p = dgm_plan($b, $f, false, $lang);
            return ['preview' => true, 'tier' => $p['tier'], 'delta' => $p['delta'] / 100, 'total' => ((int)$b['total_c'] + $p['delta']) / 100,
                    'changes' => array_map(fn($c) => ['label' => dgm_label($c['f'], $lang), 'old' => dgm_show($c['f'], $c['old'], $lang), 'new' => dgm_show($c['f'], $c['new'], $lang)], $p['ch'])];
        }
        $r = dgm_change($b, $f, 'client', false, is_scalar($in['reason'] ?? '') ? (string)($in['reason'] ?? '') : '', true, $lang);
        return ['ok' => true, 'tier' => $r['tier'], 'code' => dgm_code($b, (int)$r['mod']['n'])];
    } catch (BookingError $e) { return ['error' => $e->getMessage()] + $e->extra + ['http' => $e->http]; }
}
/** « Où est mon lien ? » : n'envoie rien dans la réponse ; le lien part à l'adresse de la réservation si les données correspondent. */
function dgm_find(string $ref, string $name, string $email, string $lang): array {
    $lang = site_lang($lang);
    $ip = client_ip();
    $slot = function (string $k, int $max): bool { for ($i = 0; $i < $max; $i++) if (nt_claim($k . $i)) return true; return false; };
    if (!$slot('dgf' . substr(sha1($ip), 0, 14) . gmdate('YmdH'), 8)) return ['error' => dgm_t($lang, 'e_rate'), 'http' => 429];   // 8 essais par heure et par connexion
    $b = preg_match('/^SV-[A-Z0-9]{7}$/', $ref) ? booking_get($ref) : null;
    $norm = fn(string $s) => preg_replace('/[^a-z0-9]/', '', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s));
    if ($b && $b['status'] === 'paid' && strtolower(trim($email)) === strtolower((string)$b['email']) && $norm($name) !== '' && $norm($name) === $norm((string)$b['customer_name']) && $slot('dgr' . substr(sha1($ref), 0, 14) . gmdate('YmdH'), 2)) {
        $bl = dgm_lang($b); $t = fn($k) => dgm_t($bl, $k);
        $inner = '<p style="margin:0 0 10px">' . h($t('hello')) . ' ' . h((string)$b['customer_name']) . ',</p><p style="margin:0 0 14px">' . h($b['ref'] . ' · ' . ($b['kind'] === 'rent' ? rent_service($b, $bl) : $b['item_label'])) . '</p>' . mail_button(dgm_manage_url($b), $t('manage'));
        mailer_send((string)$b['email'], $b['ref'] . ' · ' . $t('manage'), $t('manage') . ' : ' . dgm_manage_url($b), mail_layout($t('manage'), $inner, $bl), ['replyTo' => manager_mail()]);
    }
    return ['ok' => true, 'msg' => dgm_t($lang, 'find_ok')];
}
