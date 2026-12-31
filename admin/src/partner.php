<?php
declare(strict_types=1);
/* Sous-traitance : confier une réservation à un partenaire par un lien secret.
   - La direction (propriétaire, gestionnaire) crée une proposition depuis la réservation : montant versé au partenaire, nom, texte court.
   - Le lien public saborvoyage.com/p/<43 caractères au hasard> montre la mission ; le partenaire coche, saisit son e-mail et accepte.
   - À l'accord : preuve conservée (date, heure, e-mail, IP), un e-mail au partenaire et un à l'agence, le lien affiche « Mission confirmée ».
   Jamais montré au partenaire : ce que le client a payé, son e-mail ; son téléphone seulement après l'accord. Tout est décidé ici, sur le serveur. */

const PTN_LANGS = ['fr', 'en', 'es', 'ar'];
const PTN_TOKEN_RE = '[A-Za-z0-9_-]{43}';

function ptn_schema(): void {
    static $ok = false; if ($ok) return; $ok = true;
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    db()->exec("CREATE TABLE IF NOT EXISTS partner_offers (id $ai, token VARCHAR(64) NOT NULL, ref VARCHAR(20) NOT NULL, partner VARCHAR(80) NOT NULL DEFAULT '', price_c INT NOT NULL, descr VARCHAR(400) NOT NULL DEFAULT '',
      status VARCHAR(10) NOT NULL, created_by VARCHAR(40) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL, closed_at VARCHAR(19) NULL,
      acc_at VARCHAR(19) NULL, acc_email VARCHAR(190) NULL, acc_ip VARCHAR(45) NULL, acc_ua VARCHAR(200) NULL, acc_lang VARCHAR(5) NULL)$eng");
    db()->exec("CREATE TABLE IF NOT EXISTS ptn_events (id $ai, ref VARCHAR(20) NOT NULL, kind VARCHAR(4) NOT NULL, partner VARCHAR(80) NOT NULL DEFAULT '', at_ts VARCHAR(19) NOT NULL)$eng");   // réponses des partenaires, pour prévenir en direct les pages ouvertes
    try { db()->exec('CREATE UNIQUE INDEX idx_ptn_token ON partner_offers (token)'); } catch (Throwable $e) {}
    try { db()->exec('CREATE INDEX idx_ptn_ref ON partner_offers (ref, id)'); } catch (Throwable $e) {}
    /* Liste de partenaires : chacun son lien et son tour (grp = la liste, seq = l'ordre, mins = délai pour répondre, 0 = sans délai). */
    $has = []; try { foreach (db()->query(is_mysql() ? 'SHOW COLUMNS FROM partner_offers' : 'PRAGMA table_info(partner_offers)')->fetchAll() as $c) $has[(string)($c['Field'] ?? $c['name'])] = 1; } catch (Throwable $e) { return; }
    foreach (['grp' => "VARCHAR(16) NOT NULL DEFAULT ''", 'seq' => 'INT NOT NULL DEFAULT 1', 'mins' => 'INT NOT NULL DEFAULT 0', 'contact' => "VARCHAR(190) NOT NULL DEFAULT ''", 'opens_at' => 'VARCHAR(19) NULL', 'expires_at' => 'VARCHAR(19) NULL', 'lang' => "VARCHAR(5) NOT NULL DEFAULT ''"] as $c => $def)
        if (!isset($has[$c])) { try { db()->exec("ALTER TABLE partner_offers ADD COLUMN $c $def"); } catch (Throwable $e) {} }
    try { ptn_migrate_timer(); } catch (Throwable $e) {}
}
/** Une seule fois (29-déc-2026) : les propositions déjà ouvertes sans délai reçoivent 1 h, comptée à partir de cet instant, jamais depuis leur création :
    aucun lien déjà envoyé ne s'éteint d'un coup. Ensuite, « sans délai » reste un choix possible pour un partenaire seul. */
function ptn_migrate_timer(): int {
    if (!function_exists('nt_meta_get') || nt_meta_get('ptn_timer_v1')) return 0;
    nt_meta_set('ptn_timer_v1', gmdate('Y-m-d H:i:s'));
    return q("UPDATE partner_offers SET mins=60, opens_at=?, expires_at=? WHERE status='open' AND mins<1", [gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s', time() + 3600)])->rowCount();
}
const PTN_MINS = [15 => '15 min', 30 => '30 min', 60 => '1 h', 120 => '2 h', 180 => '3 h', 360 => '6 h', 720 => '12 h', 1440 => '24 h'];
const PTN_MAX = 8;

/** Qui peut sous-traiter et voir les montants versés aux partenaires : la direction (propriétaire, gestionnaire). Vérifié à chaque page et à chaque écriture. */
function ptn_role(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager'], true); }

function ptn_lang(?string $l): string { $l = strtolower(substr((string)$l, 0, 2)); return in_array($l, PTN_LANGS, true) ? $l : 'fr'; }
function ptn_url(string $token): string { return public_base() . '/p/' . $token; }
function ptn_code(array $o): string { return 'M-' . str_pad((string)$o['id'], 4, '0', STR_PAD_LEFT); }
function ptn_mad(int $c): string { return number_format($c / 100, 0, ',', ' '); }

/* ---------- Textes : fr · en · es · ar (page du partenaire et ses e-mails) ---------- */
function ptn_t(string $lang): array {
    static $T = [
    'fr' => ['w_msg' => 'Sabor Voyage vous propose une mission : {title}, {date}. Détails et accord : {url}', 'w_until' => ' Réponse avant le {at}.', 'w_queue' => ' Elle s’ouvrira pour vous si elle reste libre.', 'scan' => 'Scannez pour voir et accepter', 'for' => 'Pour {name}', 'i_until' => 'À accepter avant {at}', 'i_soon' => 'Réponse sous {t} dès votre tour', 'i_amt' => 'Montant versé',
        'st_queue' => 'Pas encore votre tour', 'q_p' => 'Cette mission est proposée à un autre partenaire en ce moment. Si elle reste libre, elle sera à vous au plus tard le {at}.', 'left' => 'Temps restant', 'until' => 'À accepter avant le {at}.',
        'st_late' => 'Délai dépassé', 'late_h' => 'Le délai pour accepter est dépassé.', 'late_p' => 'La mission a été proposée à un autre partenaire. Merci de ne pas en tenir compte.',
        't_subj' => 'Mission proposée · {title} · {date}', 't_h' => 'Une mission vous est proposée.', 't_p' => 'Vous avez jusqu’au {at} pour l’accepter.', 't_p0' => 'Consultez-la et donnez votre accord en ligne.', 't_btn' => 'Voir et accepter',
        'kick' => 'Proposition de mission', 'st_wait' => 'En attente de votre accord', 'st_ok' => 'Mission confirmée', 'st_off' => 'Proposition retirée',
        'amount' => 'Montant versé au partenaire', 'cond_h' => 'Conditions de la mission', 'agree' => 'J’accepte cette mission et ses conditions.', 'email' => 'Votre e-mail', 'accept' => 'Accepter la mission',
        'decline' => 'Je ne peux pas assurer ce service', 'decline_ok' => 'Confirmer : je ne peux pas l’assurer', 'err_agree' => 'Cochez la case pour accepter la mission.', 'err_email' => 'Indiquez une adresse e-mail valide.',
        'err_net' => 'Connexion impossible. Réessayez dans un instant.', 'err_gone' => 'Cette proposition n’est plus disponible.', 'done_p' => 'Acceptée le {at} par {email}.',
        'done_m' => 'Un e-mail de confirmation vous a été envoyé, ainsi qu’à Sabor Voyage.', 'help' => 'Une question ? Contactez Sabor Voyage.',
        'off_h' => 'Cette proposition n’est plus disponible.', 'off_p' => 'Elle a été retirée ou confiée à un autre partenaire. Merci de ne pas en tenir compte.',
        'pickup' => 'Prise en charge', 'dest' => 'Destination', 'ret' => 'Retour', 'pax' => 'Voyageurs', 'client' => 'Client', 'tel' => 'Téléphone du client', 'tel_after' => 'Communiqué après votre accord',
        'flight' => 'Vol', 'seats' => 'siège(s) enfant', 'stay' => 'Séjour', 'out' => 'Départ', 'dur' => 'Durée', 'km' => 'km inclus', 'sign' => 'Pancarte', 'at' => 'à', 'date' => 'Date', 'mission' => 'Mission',
        'kind' => ['transfer' => 'Transfert', 'exc' => 'Excursion', 'chauf' => 'Chauffeur privé', 'acc' => 'Logement'], 'speaks' => ['fr' => 'Parle français', 'en' => 'Parle anglais', 'es' => 'Parle espagnol', 'ar' => 'Parle arabe'],
        'desc' => ['transfer' => 'Transfert privé, du lieu de prise en charge à la destination indiquée.', 'exc' => 'Excursion pour le compte de Sabor Voyage. Prise en charge et retour à l’hébergement des clients.',
                   'chauf' => 'Voiture avec chauffeur à la disposition des clients, pour la durée indiquée.', 'acc' => 'Accueil des clients pour le séjour indiqué.'],
        'cond' => ['Le partenaire assure le service décrit, à la date et à l’heure indiquées, avec un véhicule et un personnel en règle.', 'Le montant indiqué est ferme et tout compris. Il est réglé par Sabor Voyage après le service.',
                   'Les voyageurs restent clients de Sabor Voyage. Aucun supplément ni autre service ne leur est proposé ou facturé.', 'Tout retard ou empêchement est signalé sans délai à Sabor Voyage, seul interlocuteur du partenaire.',
                   'Sabor Voyage peut modifier ou annuler la mission si le client modifie ou annule sa réservation.', 'Les informations des clients servent uniquement à cette mission.'],
        'm_subj' => 'Mission confirmée · {title} · {date}', 'm_h' => 'Votre mission est confirmée.', 'm_p' => 'Merci. Vous avez accepté cette mission le {at}.', 'm_btn' => 'Voir la mission',
        'x_subj' => 'Mission annulée · {title} · {date}', 'x_h' => 'Cette mission est annulée.', 'x_p' => 'Sabor Voyage a retiré cette mission. Merci de ne plus en tenir compte.'],
    'en' => ['w_msg' => 'Sabor Voyage offers you an assignment: {title}, {date}. Details and agreement: {url}', 'w_until' => ' Reply before {at}.', 'w_queue' => ' It will open for you if it is still available.', 'scan' => 'Scan to view and accept', 'for' => 'For {name}', 'i_until' => 'To be accepted before {at}', 'i_soon' => 'Reply within {t} once it is your turn', 'i_amt' => 'Amount paid',
        'st_queue' => 'Not your turn yet', 'q_p' => 'This assignment is currently offered to another partner. If it remains open, it will be yours by {at} at the latest.', 'left' => 'Time left', 'until' => 'To be accepted before {at}.',
        'st_late' => 'Time expired', 'late_h' => 'The time to accept has expired.', 'late_p' => 'The assignment has been offered to another partner. Please disregard it.',
        't_subj' => 'Assignment offered · {title} · {date}', 't_h' => 'An assignment is offered to you.', 't_p' => 'You have until {at} to accept it.', 't_p0' => 'View it and give your agreement online.', 't_btn' => 'View and accept',
        'kick' => 'Assignment proposal', 'st_wait' => 'Awaiting your agreement', 'st_ok' => 'Assignment confirmed', 'st_off' => 'Proposal withdrawn',
        'amount' => 'Amount paid to the partner', 'cond_h' => 'Terms of the assignment', 'agree' => 'I accept this assignment and its terms.', 'email' => 'Your email', 'accept' => 'Accept the assignment',
        'decline' => 'I cannot provide this service', 'decline_ok' => 'Confirm: I cannot provide it', 'err_agree' => 'Tick the box to accept the assignment.', 'err_email' => 'Enter a valid email address.',
        'err_net' => 'Connection failed. Please try again in a moment.', 'err_gone' => 'This proposal is no longer available.', 'done_p' => 'Accepted on {at} by {email}.',
        'done_m' => 'A confirmation email has been sent to you and to Sabor Voyage.', 'help' => 'Any question? Contact Sabor Voyage.',
        'off_h' => 'This proposal is no longer available.', 'off_p' => 'It has been withdrawn or given to another partner. Please disregard it.',
        'pickup' => 'Pick-up', 'dest' => 'Destination', 'ret' => 'Return', 'pax' => 'Travellers', 'client' => 'Client', 'tel' => 'Client’s phone', 'tel_after' => 'Shared once you have agreed',
        'flight' => 'Flight', 'seats' => 'child seat(s)', 'stay' => 'Stay', 'out' => 'Check-out', 'dur' => 'Duration', 'km' => 'km included', 'sign' => 'Name board', 'at' => 'at', 'date' => 'Date', 'mission' => 'Assignment',
        'kind' => ['transfer' => 'Transfer', 'exc' => 'Excursion', 'chauf' => 'Private driver', 'acc' => 'Accommodation'], 'speaks' => ['fr' => 'Speaks French', 'en' => 'Speaks English', 'es' => 'Speaks Spanish', 'ar' => 'Speaks Arabic'],
        'desc' => ['transfer' => 'Private transfer from the pick-up point to the destination shown.', 'exc' => 'Excursion on behalf of Sabor Voyage. Pick-up and return at the clients’ accommodation.',
                   'chauf' => 'Car with driver at the clients’ disposal for the duration shown.', 'acc' => 'Welcoming the clients for the stay shown.'],
        'cond' => ['The partner provides the service described, on the date and at the time shown, with a compliant vehicle and staff.', 'The amount shown is firm and all-inclusive. Sabor Voyage pays it after the service.',
                   'The travellers remain clients of Sabor Voyage. No extra charge or other service is offered or billed to them.', 'Any delay or impediment is reported to Sabor Voyage without delay, the partner’s only contact.',
                   'Sabor Voyage may change or cancel the assignment if the client changes or cancels the booking.', 'Client information is used for this assignment only.'],
        'm_subj' => 'Assignment confirmed · {title} · {date}', 'm_h' => 'Your assignment is confirmed.', 'm_p' => 'Thank you. You accepted this assignment on {at}.', 'm_btn' => 'View the assignment',
        'x_subj' => 'Assignment cancelled · {title} · {date}', 'x_h' => 'This assignment is cancelled.', 'x_p' => 'Sabor Voyage has withdrawn this assignment. Please disregard it.'],
    'es' => ['w_msg' => 'Sabor Voyage le propone un servicio: {title}, {date}. Detalles y conformidad: {url}', 'w_until' => ' Respuesta antes del {at}.', 'w_queue' => ' Se abrirá para usted si sigue libre.', 'scan' => 'Escanee para ver y aceptar', 'for' => 'Para {name}', 'i_until' => 'Aceptar antes de {at}', 'i_soon' => 'Respuesta en {t} desde su turno', 'i_amt' => 'Importe abonado',
        'st_queue' => 'Aún no es su turno', 'q_p' => 'Este servicio se ha propuesto ahora a otro colaborador. Si sigue libre, será suyo como muy tarde el {at}.', 'left' => 'Tiempo restante', 'until' => 'Aceptar antes del {at}.',
        'st_late' => 'Plazo vencido', 'late_h' => 'El plazo para aceptar ha vencido.', 'late_p' => 'El servicio se ha propuesto a otro colaborador. Le rogamos que no lo tenga en cuenta.',
        't_subj' => 'Servicio propuesto · {title} · {date}', 't_h' => 'Se le propone un servicio.', 't_p' => 'Tiene hasta el {at} para aceptarlo.', 't_p0' => 'Consúltelo y dé su conformidad en línea.', 't_btn' => 'Ver y aceptar',
        'kick' => 'Propuesta de servicio', 'st_wait' => 'A la espera de su conformidad', 'st_ok' => 'Servicio confirmado', 'st_off' => 'Propuesta retirada',
        'amount' => 'Importe abonado al colaborador', 'cond_h' => 'Condiciones del servicio', 'agree' => 'Acepto este servicio y sus condiciones.', 'email' => 'Su correo electrónico', 'accept' => 'Aceptar el servicio',
        'decline' => 'No puedo realizar este servicio', 'decline_ok' => 'Confirmar: no puedo realizarlo', 'err_agree' => 'Marque la casilla para aceptar el servicio.', 'err_email' => 'Indique un correo electrónico válido.',
        'err_net' => 'No hay conexión. Inténtelo de nuevo en un momento.', 'err_gone' => 'Esta propuesta ya no está disponible.', 'done_p' => 'Aceptado el {at} por {email}.',
        'done_m' => 'Se le ha enviado un correo de confirmación, y otro a Sabor Voyage.', 'help' => '¿Alguna duda? Contacte con Sabor Voyage.',
        'off_h' => 'Esta propuesta ya no está disponible.', 'off_p' => 'Se ha retirado o se ha confiado a otro colaborador. Le rogamos que no la tenga en cuenta.',
        'pickup' => 'Recogida', 'dest' => 'Destino', 'ret' => 'Regreso', 'pax' => 'Viajeros', 'client' => 'Cliente', 'tel' => 'Teléfono del cliente', 'tel_after' => 'Se comunica tras su conformidad',
        'flight' => 'Vuelo', 'seats' => 'silla(s) infantil(es)', 'stay' => 'Estancia', 'out' => 'Salida', 'dur' => 'Duración', 'km' => 'km incluidos', 'sign' => 'Cartel', 'at' => 'a las', 'date' => 'Fecha', 'mission' => 'Servicio',
        'kind' => ['transfer' => 'Traslado', 'exc' => 'Excursión', 'chauf' => 'Conductor privado', 'acc' => 'Alojamiento'], 'speaks' => ['fr' => 'Habla francés', 'en' => 'Habla inglés', 'es' => 'Habla español', 'ar' => 'Habla árabe'],
        'desc' => ['transfer' => 'Traslado privado, del punto de recogida al destino indicado.', 'exc' => 'Excursión por cuenta de Sabor Voyage. Recogida y regreso en el alojamiento de los clientes.',
                   'chauf' => 'Coche con conductor a disposición de los clientes durante el tiempo indicado.', 'acc' => 'Recepción de los clientes para la estancia indicada.'],
        'cond' => ['El colaborador realiza el servicio descrito, en la fecha y a la hora indicadas, con vehículo y personal en regla.', 'El importe indicado es firme y con todo incluido. Sabor Voyage lo abona después del servicio.',
                   'Los viajeros siguen siendo clientes de Sabor Voyage. No se les ofrece ni se les cobra ningún suplemento ni otro servicio.', 'Cualquier retraso o impedimento se comunica de inmediato a Sabor Voyage, único interlocutor del colaborador.',
                   'Sabor Voyage puede modificar o anular el servicio si el cliente modifica o anula su reserva.', 'Los datos de los clientes se usan únicamente para este servicio.'],
        'm_subj' => 'Servicio confirmado · {title} · {date}', 'm_h' => 'Su servicio está confirmado.', 'm_p' => 'Gracias. Aceptó este servicio el {at}.', 'm_btn' => 'Ver el servicio',
        'x_subj' => 'Servicio anulado · {title} · {date}', 'x_h' => 'Este servicio queda anulado.', 'x_p' => 'Sabor Voyage ha retirado este servicio. Le rogamos que no lo tenga en cuenta.'],
    'ar' => ['w_msg' => 'تعرض عليكم Sabor Voyage مهمة: {title}، {date}. التفاصيل والموافقة: {url}', 'w_until' => ' الرد قبل {at}.', 'w_queue' => ' ستُفتح لكم إذا بقيت متاحة.', 'scan' => 'امسحوا الرمز للاطلاع والقبول', 'for' => 'إلى {name}', 'i_until' => 'للقبول قبل {at}', 'i_soon' => 'الرد خلال {t} عند حلول دوركم', 'i_amt' => 'المبلغ المدفوع',
        'st_queue' => 'لم يحن دوركم بعد', 'q_p' => 'هذه المهمة معروضة الآن على شريك آخر. إذا بقيت متاحة فستكون لكم في أجل أقصاه {at}.', 'left' => 'الوقت المتبقي', 'until' => 'للقبول قبل {at}.',
        'st_late' => 'انتهت المهلة', 'late_h' => 'انتهت مهلة القبول.', 'late_p' => 'عُرضت المهمة على شريك آخر. المرجو عدم أخذها بعين الاعتبار.',
        't_subj' => 'مهمة معروضة · {title} · {date}', 't_h' => 'مهمة معروضة عليكم.', 't_p' => 'لديكم مهلة إلى غاية {at} لقبولها.', 't_p0' => 'اطلعوا عليها وأعطوا موافقتكم عبر الإنترنت.', 't_btn' => 'عرض وقبول',
        'kick' => 'عرض مهمة', 'st_wait' => 'في انتظار موافقتكم', 'st_ok' => 'المهمة مؤكدة', 'st_off' => 'تم سحب العرض',
        'amount' => 'المبلغ المدفوع للشريك', 'cond_h' => 'شروط المهمة', 'agree' => 'أوافق على هذه المهمة وشروطها.', 'email' => 'بريدكم الإلكتروني', 'accept' => 'قبول المهمة',
        'decline' => 'لا أستطيع تأمين هذه الخدمة', 'decline_ok' => 'تأكيد: لا أستطيع تأمينها', 'err_agree' => 'ضعوا علامة في الخانة لقبول المهمة.', 'err_email' => 'أدخلوا بريدا إلكترونيا صحيحا.',
        'err_net' => 'تعذر الاتصال. حاولوا مرة أخرى بعد لحظات.', 'err_gone' => 'هذا العرض لم يعد متاحا.', 'done_p' => 'تم القبول يوم {at} من طرف {email}.',
        'done_m' => 'أُرسلت رسالة تأكيد إليكم وإلى Sabor Voyage.', 'help' => 'هل لديكم سؤال؟ تواصلوا مع Sabor Voyage.',
        'off_h' => 'هذا العرض لم يعد متاحا.', 'off_p' => 'تم سحبه أو إسناده إلى شريك آخر. المرجو عدم أخذه بعين الاعتبار.',
        'pickup' => 'نقطة الانطلاق', 'dest' => 'الوجهة', 'ret' => 'العودة', 'pax' => 'المسافرون', 'client' => 'الزبون', 'tel' => 'هاتف الزبون', 'tel_after' => 'يُرسل بعد موافقتكم',
        'flight' => 'الرحلة الجوية', 'seats' => 'مقعد أطفال', 'stay' => 'الإقامة', 'out' => 'المغادرة', 'dur' => 'المدة', 'km' => 'كلم مشمولة', 'sign' => 'اللافتة', 'at' => 'الساعة', 'date' => 'التاريخ', 'mission' => 'المهمة',
        'kind' => ['transfer' => 'نقل', 'exc' => 'رحلة', 'chauf' => 'سائق خاص', 'acc' => 'إقامة'], 'speaks' => ['fr' => 'يتحدث الفرنسية', 'en' => 'يتحدث الإنجليزية', 'es' => 'يتحدث الإسبانية', 'ar' => 'يتحدث العربية'],
        'desc' => ['transfer' => 'نقل خاص من نقطة الانطلاق إلى الوجهة المحددة.', 'exc' => 'رحلة لحساب Sabor Voyage. الانطلاق والعودة من مكان إقامة الزبناء.',
                   'chauf' => 'سيارة مع سائق رهن إشارة الزبناء طيلة المدة المحددة.', 'acc' => 'استقبال الزبناء خلال الإقامة المحددة.'],
        'cond' => ['يؤمّن الشريك الخدمة الموصوفة في التاريخ والساعة المحددين، بسيارة وطاقم في وضعية قانونية.', 'المبلغ المحدد نهائي وشامل. تؤديه Sabor Voyage بعد الخدمة.',
                   'يبقى المسافرون زبناء Sabor Voyage. لا تُقترح عليهم ولا تُحتسب لهم أي إضافة أو خدمة أخرى.', 'يُبلَّغ أي تأخير أو مانع فورا إلى Sabor Voyage، المخاطَب الوحيد للشريك.',
                   'يمكن لـ Sabor Voyage تعديل المهمة أو إلغاؤها إذا عدّل الزبون حجزه أو ألغاه.', 'تُستعمل معلومات الزبناء لهذه المهمة فقط.'],
        'm_subj' => 'المهمة مؤكدة · {title} · {date}', 'm_h' => 'تم تأكيد مهمتكم.', 'm_p' => 'شكرا. لقد قبلتم هذه المهمة يوم {at}.', 'm_btn' => 'عرض المهمة',
        'x_subj' => 'المهمة ملغاة · {title} · {date}', 'x_h' => 'هذه المهمة ملغاة.', 'x_p' => 'سحبت Sabor Voyage هذه المهمة. المرجو عدم أخذها بعين الاعتبار.'],
    ];
    return $T[$lang] ?? $T['fr'];
}
function ptn_fill(string $s, array $v): string { foreach ($v as $k => $x) $s = str_replace('{' . $k . '}', (string)$x, $s); return $s; }

/* ---------- Lecture ---------- */
function ptn_by_token(string $token): ?array {
    if (!preg_match('/^' . PTN_TOKEN_RE . '$/', $token)) return null;
    ptn_schema();
    $o = q('SELECT * FROM partner_offers WHERE token=?', [$token])->fetch();
    return $o && hash_equals((string)$o['token'], $token) ? $o : null;
}
/** Proposition en cours d'une réservation (ouverte ou acceptée), sinon null. */
function ptn_active(string $ref): ?array {
    ptn_tick($ref);
    return q("SELECT * FROM partner_offers WHERE ref=? AND status='accepted' ORDER BY id DESC LIMIT 1", [$ref])->fetch()
        ?: (q("SELECT * FROM partner_offers WHERE ref=? AND status='open' ORDER BY seq, id LIMIT 1", [$ref])->fetch() ?: null);
}
/** Chaque changement d'une proposition fait relire l'application (liste et fiches), comme une attribution de chauffeur. */
function ptn_bump(): void { try { if (function_exists('app_rev_bump')) app_rev_bump(); } catch (Throwable $e) {} }
/** Marque « sous-traitée » de plusieurs réservations, pour la liste, le calendrier et l'application :
    [ref => ['st' => ok (un partenaire a accepté) | wait (lien ouvert, on attend) | no (personne n'a répondu), 'who' => nom]].
    Contient le nom du partenaire : à ne donner qu'à la direction (l'appelant vérifie le rôle). */
function ptn_marks(array $refs): array {
    $refs = array_values(array_unique(array_filter(array_map('strval', $refs)))); if (!$refs) return [];
    ptn_schema(); $o = []; $now = now_utc();
    foreach (array_chunk($refs, 400) as $c) foreach (q('SELECT ref,status,partner,expires_at FROM partner_offers WHERE ref IN (' . implode(',', array_fill(0, count($c), '?')) . ') ORDER BY id', $c)->fetchAll() as $r) {
        $ref = (string)$r['ref']; $st = (string)$r['status']; $nm = (string)$r['partner']; $cur = $o[$ref]['st'] ?? '';
        if ($st === 'open' && $r['expires_at'] !== null && (string)$r['expires_at'] <= $now) $st = 'expired';   // délai passé, pas encore constaté par ptn_tick
        if ($st === 'accepted') $o[$ref] = ['st' => 'ok', 'who' => $nm];
        elseif ($cur === 'ok') continue;
        elseif ($st === 'open') $o[$ref] = ['st' => 'wait', 'who' => $cur === 'wait' && $o[$ref]['who'] !== '' && $nm !== '' ? $o[$ref]['who'] . ', ' . $nm : ($cur === 'wait' && $nm === '' ? $o[$ref]['who'] : $nm)];
        elseif ($st === 'queued') { if ($cur !== 'wait') $o[$ref] = ['st' => 'wait', 'who' => $nm]; }
        elseif ($st === 'withdrawn') { if ($cur === 'no') unset($o[$ref]); }
        elseif ($cur !== 'wait') $o[$ref] = ['st' => 'no', 'who' => $nm];
    }
    /* « Gérée par un tiers » (third.php) et sous-traitance ne font qu'un : sans partenaire connu, la marque dit seulement qu'un tiers l'assure */
    if (function_exists('third_schema')) { third_schema(); foreach (array_chunk($refs, 400) as $c) foreach (q('SELECT DISTINCT ref FROM svc_third WHERE ref IN (' . implode(',', array_fill(0, count($c), '?')) . ')', $c)->fetchAll() as $r) {
        $ref = (string)$r['ref']; if (in_array($o[$ref]['st'] ?? '', ['ok', 'wait'], true)) $o[$ref]['th'] = true; else $o[$ref] = ['st' => 'th', 'who' => '', 'th' => true];
    } }
    return $o;
}
/** Tous les liens ouverts en ce moment pour une réservation (plusieurs partenaires peuvent l'avoir en même temps : le premier qui accepte l'emporte). */
/** La marque telle qu'on la lit dans une liste : [classe, « Déléguée · Nom · en attente »]. Le nom est échappé ici. */
function ptn_label(array $m): array {
    $st = (string)($m['st'] ?? ''); $who = (string)($m['who'] ?? ''); $n = $who !== '' ? ' · <span class="notranslate">' . h($who) . '</span>' : '';
    if ($st === 'no') return ['no', 'Partenaire sans réponse' . $n];
    return [$st === 'wait' ? 'wait' : 'ok', '<span>Déléguée</span>' . $n . ' · <span>' . ($st === 'ok' ? 'acceptée' : ($st === 'wait' ? 'en attente' : 'à un tiers')) . '</span>'];
}
function ptn_open(string $ref): array { return q("SELECT * FROM partner_offers WHERE ref=? AND status='open' ORDER BY seq, id", [$ref])->fetchAll(); }
function ptn_last(string $ref): ?array { ptn_schema(); return q('SELECT * FROM partner_offers WHERE ref=? ORDER BY id DESC LIMIT 1', [$ref])->fetch() ?: null; }
/** Jour du service (AAAA-MM-JJ) ; une proposition non acceptée s'éteint toute seule le lendemain. */
function ptn_day(array $b): string { return (string)(($b['d']['date'] ?? '') ?: $b['starts_on']); }
/** État vu par le partenaire : wait · ok · off. « off » ne montre plus aucune donnée. */
function ptn_public_status(array $o, ?array $b): string {
    if (!$b || !in_array($b['status'], ['paid'], true)) return 'off';
    if ($o['status'] === 'accepted') return 'ok';
    if ($o['status'] === 'expired') return 'late';
    $past = ptn_day($b) < today_ma();
    if ($o['status'] === 'queued') return $past ? 'off' : 'queue';
    if ($o['status'] !== 'open') return 'off';
    if ((int)($o['mins'] ?? 0) > 0 && (string)$o['expires_at'] <= now_utc()) return 'late';
    return $past ? 'off' : 'wait';
}
/** Tous les partenaires de la même liste, dans l'ordre. */
function ptn_chain(array $o): array {
    if ((string)($o['grp'] ?? '') === '') return [$o];
    return q('SELECT * FROM partner_offers WHERE grp=? ORDER BY seq, id', [$o['grp']])->fetchAll();
}
/** Heure courte, à Casablanca : « 17:47 », ou « le 30/12 à 09:10 » si ce n'est pas aujourd'hui. */
function ptn_short(string $utc, string $lang = 'fr'): string {
    try { $dt = (new DateTime($utc . ' UTC'))->setTimezone(new DateTimeZone('Africa/Casablanca')); return $dt->format('Y-m-d') === today_ma() ? $dt->format('H:i') : ($lang === 'fr' ? 'le ' . $dt->format('d/m') . ' à ' . $dt->format('H:i') : $dt->format('d/m H:i')); } catch (Throwable $e) { return $utc; }
}
function ptn_secs(?string $utc): int { return $utc ? max(0, (int)strtotime($utc . ' UTC') - time()) : 0; }
/** Heure au plus tard où le tour d'un partenaire en file commencera (si personne n'accepte avant). */
function ptn_turn_at(array $o): string {
    $t = time(); $ch = ptn_chain($o);
    foreach ($ch as $x) if ($x['status'] === 'open' && (int)$x['mins'] > 0) $t = max($t, (int)strtotime($x['expires_at'] . ' UTC'));
    foreach ($ch as $x) { if ((int)$x['id'] === (int)$o['id']) break; if ($x['status'] === 'queued') $t += (int)$x['mins'] * 60; }
    return gmdate('Y-m-d H:i:s', $t);
}
/** Ouvre le tour du partenaire suivant de la liste. Retourne sa ligne, ou null s'il n'y en a plus. */
function ptn_open_next(string $ref, array $b): ?array {
    $n = q("SELECT * FROM partner_offers WHERE ref=? AND status='queued' ORDER BY seq, id LIMIT 1", [$ref])->fetch();
    if (!$n) return null;
    $now = now_utc(); $exp = (int)$n['mins'] > 0 ? gmdate('Y-m-d H:i:s', time() + (int)$n['mins'] * 60) : null;
    if (!q("UPDATE partner_offers SET status='open', opens_at=?, expires_at=? WHERE id=? AND status='queued'", [$now, $exp, $n['id']])->rowCount()) return null;
    $n = q('SELECT * FROM partner_offers WHERE id=?', [$n['id']])->fetch();
    try { ptn_mail_turn($n, $b); } catch (Throwable $e) {}
    return $n;
}
/** Fait avancer la liste : un délai dépassé ferme le lien et ouvre le tour du suivant. Appelé à chaque lecture et par les tâches planifiées. */
function ptn_tick(string $ref): void {
    static $busy = []; if (isset($busy[$ref])) return; $busy[$ref] = 1;
    try {
        ptn_schema(); $b = null; $now = now_utc();
        if (q("SELECT id FROM partner_offers WHERE ref=? AND status='accepted' LIMIT 1", [$ref])->fetch()) return;
        $open = ptn_open($ref); $late = array_filter($open, fn($x) => (int)$x['mins'] > 0 && (string)$x['expires_at'] <= $now);
        if (!$late && ($open || !q("SELECT id FROM partner_offers WHERE ref=? AND status='queued' LIMIT 1", [$ref])->fetch())) return;
        $b = booking_get($ref);
        if (!$b || $b['status'] !== 'paid' || ptn_day($b) < today_ma()) return;   // réservation annulée ou passée : la liste reste figée, les liens sont éteints
        $left = count($open);
        foreach ($late as $cur) {
            if (!q("UPDATE partner_offers SET status='expired', closed_at=? WHERE id=? AND status='open'", [$cur['expires_at'], $cur['id']])->rowCount()) continue;
            $left--;
            ptn_bump(); audit('soustraitance_expiree', null, 'booking', $ref, ($cur['partner'] !== '' ? $cur['partner'] : 'Le partenaire') . ' n\'a pas répondu dans le délai');
            ptn_event($cur, $b, 'exp');
            $next = $left < 1 ? ptn_open_next($ref, $b) : null; if ($next) $left++;   // le suivant ne prend son tour que si plus personne n'a le lien ouvert
            try { ptn_mail_pass($cur, $b, 'expired', $next, $left); } catch (Throwable $e) {}
        }
        if ($left < 1) ptn_open_next($ref, $b);
        if ($late && function_exists('app_rev_bump')) { try { app_rev_bump(); } catch (Throwable $e) {} }
    } finally { unset($busy[$ref]); }
}
/** Tâche planifiée : fait avancer toutes les listes dont un délai vient de passer. */
function ptn_tick_all(): int {
    ptn_schema(); $n = 0;
    foreach (q("SELECT DISTINCT ref FROM partner_offers WHERE (status='open' AND mins>0 AND expires_at<=?) OR status='queued'", [now_utc()])->fetchAll() as $r) { ptn_tick((string)$r['ref']); $n++; }
    return $n;
}
/** WhatsApp (+chiffres) ou e-mail du partenaire. '' si vide, null si illisible. */
function ptn_contact_clean(string $c): ?string {
    $c = trim($c); if ($c === '') return '';
    if (str_contains($c, '@')) { $c = strtolower($c); return strlen($c) <= 190 && filter_var($c, FILTER_VALIDATE_EMAIL) ? $c : null; }
    $d = (string)preg_replace('/\D/', '', $c);
    if (str_starts_with($d, '00')) $d = substr($d, 2); elseif (str_starts_with($d, '0')) $d = '212' . substr($d, 1);
    return strlen($d) >= 8 && strlen($d) <= 15 ? '+' . $d : null;
}
function ptn_local(string $utc, string $lang): string {
    try { $dt = (new DateTime($utc . ' UTC'))->setTimezone(new DateTimeZone('Africa/Casablanca')); return ldatetime($dt->format('Y-m-d'), $dt->format('H:i'), $lang); } catch (Throwable $e) { return $utc; }
}

/** La mission telle que le partenaire la voit : étapes du parcours et informations utiles. Aucun montant du client, aucun e-mail. */
function ptn_mission(array $b, string $lang): array {
    $t = ptn_t($lang); $d = $b['d'] ?? []; $k = (string)$b['kind']; $steps = []; $meta = [];
    $day = fn(string $ymd) => $ymd !== '' ? ldate($ymd, $lang) : '';
    $date = ptn_day($b); $time = '';
    if ($k === 'transfer') {
        $time = (string)($d['time'] ?? '');
        $steps[] = ['t' => $time, 'k' => $day($date), 'v' => (string)($d['from']['name'] ?? ''), 's' => trim((string)($d['from']['city'] ?? '') . (!empty($d['flight']) ? ' · ' . $t['flight'] . ' ' . $d['flight'] : ''), ' ·')];
        $steps[] = ['t' => '', 'k' => $t['dest'], 'v' => (string)($d['to']['name'] ?? ''), 's' => (string)($d['to']['city'] ?? '')];
        if (($d['trip'] ?? '') === 'ret' && !empty($d['rdate'])) $steps[] = ['t' => (string)($d['rtime'] ?? ''), 'k' => $t['ret'] . ' · ' . $day((string)$d['rdate']), 'v' => (string)($d['to']['name'] ?? ''), 's' => '→ ' . (string)($d['from']['name'] ?? '')];
        $pax = (int)($d['passengers'] ?? 0);
        $meta[] = ['k' => $t['pax'], 'v' => $pax ? (string)$pax : '—', 's' => trim((string)($d['vehicle_label'] ?? '') . (!empty($d['child_seats']) ? ' · ' . (int)$d['child_seats'] . ' ' . $t['seats'] : ''), ' ·')];
    } elseif ($k === 'chauf') {
        $time = (string)($d['time'] ?? '');
        $steps[] = ['t' => $time, 'k' => $day($date), 'v' => (string)($d['pick']['name'] ?? ''), 's' => (string)($d['city'] ?? '')];
        $steps[] = ['t' => '', 'k' => $t['dur'], 'v' => (function_exists('chauf_dur_label') ? chauf_dur_label((string)($d['dur'] ?? ''), $lang) : (string)($d['dur'] ?? '')), 's' => !empty($d['km_incl']) ? $d['km_incl'] . ' ' . $t['km'] : ''];
        $meta[] = ['k' => $t['pax'], 'v' => !empty($d['pax']) ? (string)(int)$d['pax'] : '—', 's' => !empty($d['sign']) ? $t['sign'] . ' : ' . $d['sign'] : ''];
    } elseif ($k === 'acc') {
        $time = (string)($d['arr'] ?? '15:00');
        $steps[] = ['t' => $time, 'k' => $day((string)$b['starts_on']), 'v' => (string)$b['item_label'], 's' => ''];
        $steps[] = ['t' => '11:00', 'k' => $t['out'], 'v' => $day((string)$b['ends_on']), 's' => ''];
        $meta[] = ['k' => $t['pax'], 'v' => !empty($d['guests']) ? (string)(int)$d['guests'] : '—', 's' => ''];
    } else {
        $time = (string)($d['time'] ?? '');
        $slot = ''; try { if (!empty($d['slot_label']) && function_exists('slot_text')) $slot = slot_text($d, $lang); } catch (Throwable $e) {}
        $steps[] = ['t' => $time, 'k' => $day($date), 'v' => (string)(($d['hotel'] ?? '') ?: $b['item_label']), 's' => $slot !== '' ? $slot : (!empty($d['hotel']) ? $t['pickup'] : '')];
        if (!empty($d['hotel'])) $steps[] = ['t' => '', 'k' => $t['dest'], 'v' => (string)$b['item_label'], 's' => ''];
        $meta[] = ['k' => $t['pax'], 'v' => !empty($d['people']) ? (string)(int)$d['people'] : '—', 's' => ''];
    }
    $cl = ptn_lang((string)($b['lang'] ?? 'fr'));
    $meta[] = ['k' => $t['client'], 'v' => (string)$b['customer_name'], 's' => in_array($b['lang'] ?? '', PTN_LANGS, true) ? $t['speaks'][$cl] : ''];
    return ['kind' => $t['kind'][$k] ?? '', 'title' => (string)$b['item_label'], 'date' => $day($date), 'time' => $time, 'steps' => $steps, 'meta' => $meta];
}
function ptn_contact(): array {
    $site = []; try { $site = doc_get('site', 'main') ?? []; } catch (Throwable $e) {}
    return ['mail' => company_mail(), 'wa' => trim((string)($site['wa'] ?? ''))];
}
/** Réponse de l'API publique. Sans jeton valable, ou proposition éteinte : uniquement le message « plus disponible » et le contact. */
function ptn_state(?array $o, string $lang): array {
    $t = ptn_t($lang); $ui = array_diff_key($t, array_flip(['kind', 'speaks', 'desc', 'cond', 'm_subj', 'm_h', 'm_p', 'm_btn', 'x_subj', 'x_h', 'x_p', 't_subj', 't_h', 't_p', 't_p0', 't_btn', 'q_p', 'until', 'w_msg', 'w_until', 'w_queue', 'scan', 'for', 'i_until', 'i_soon', 'i_amt']));
    $base = ['lang' => $lang, 'dir' => $lang === 'ar' ? 'rtl' : 'ltr', 't' => $ui, 'contact' => ptn_contact()];
    $b = $o ? booking_get((string)$o['ref']) : null; $st = $o ? ptn_public_status($o, $b) : 'off';
    if ($st === 'off' || $st === 'late') return $base + ['status' => $st];
    $m = ptn_mission($b, $lang);
    $desc = trim((string)$o['descr']) !== '' ? (string)$o['descr'] : ($t['desc'][$b['kind']] ?? '');
    if ($st === 'queue') {   // pas encore son tour : la mission sans le nom du client, et l'heure au plus tard
        array_pop($m['meta']); $at = ptn_turn_at($o);
        return $base + ['status' => 'queue', 'code' => ptn_code($o), 'desc' => $desc, 'price' => ptn_mad((int)$o['price_c']), 'cur' => 'MAD', 'left' => ptn_secs($at), 'note' => ptn_fill($t['q_p'], ['at' => ptn_local($at, $lang)])] + $m;
    }
    $m['meta'][] = ['k' => $t['tel'], 'v' => $st === 'ok' ? (string)$b['phone'] : '', 's' => $st === 'ok' ? '' : $t['tel_after'], 'tel' => $st === 'ok'];
    $out = $base + ['status' => $st, 'code' => ptn_code($o), 'desc' => trim((string)$o['descr']) !== '' ? (string)$o['descr'] : ($t['desc'][$b['kind']] ?? ''), 'price' => ptn_mad((int)$o['price_c']), 'cur' => 'MAD', 'cond' => $t['cond']] + $m;
    if ($st === 'ok') $out['accepted'] = ptn_fill($t['done_p'], ['at' => ptn_local((string)$o['acc_at'], $lang), 'email' => (string)$o['acc_email']]);
    if ($st === 'wait' && (int)($o['mins'] ?? 0) > 0) { $out['left'] = ptn_secs((string)$o['expires_at']); $out['until'] = ptn_fill($t['until'], ['at' => ptn_local((string)$o['expires_at'], $lang)]); }
    return $out;
}

/* ---------- Écritures de la direction ---------- */
/** Crée la proposition d'une réservation payée, pour un partenaire ou pour une liste ordonnée (chacun son lien, son tour et son délai).
    $partners : [[nom, WhatsApp ou e-mail], …]. Retire la liste précédente encore ouverte ; refuse s'il y a un accord (il faut d'abord le retirer). */
function ptn_create(array $b, array $u, $price, array $partners, string $descr, int $mins = 60): array {
    if (!ptn_role($u)) return ['err' => 'Seule la direction peut sous-traiter un service.'];
    if ($b['status'] !== 'paid') return ['err' => 'Seule une réservation payée peut être sous-traitée.'];
    $p = (int)preg_replace('/\D/', '', (string)$price);
    if ($p < 1 || $p > 1000000) return ['err' => 'Indiquez le montant versé au partenaire, en dirhams.'];
    $list = [];
    foreach ($partners as $r) {
        $nm = s_clean((string)($r[0] ?? ''), 80); $ct = ptn_contact_clean(s_clean((string)($r[1] ?? ''), 190)); $lg = ptn_lang((string)($r[2] ?? 'fr'));
        if ($ct === null) return ['err' => 'Contact illisible' . ($nm !== '' ? ' pour ' . $nm : '') . ' : un numéro WhatsApp ou un e-mail.'];
        if ($nm === '' && $ct === '') continue;
        $list[] = [$nm, $ct, $lg];
    }
    if (count($list) > PTN_MAX) return ['err' => 'Pas plus de ' . PTN_MAX . ' partenaires par service.'];
    if (count($list) > 1) foreach ($list as $r) if ($r[0] === '') return ['err' => 'Donnez un nom à chaque partenaire de la liste.'];
    if (!$list) $list = [['', '', ptn_lang((string)($partners[0][2] ?? 'fr'))]];
    $mins = isset(PTN_MINS[$mins]) ? $mins : ($mins === 0 && count($list) === 1 ? 0 : 60);   // 1 h par défaut ; « sans délai » seulement pour un partenaire seul
    ptn_schema(); $cur = ptn_active((string)$b['ref']);
    if ($cur && $cur['status'] === 'accepted') return ['err' => 'Un partenaire a déjà accepté ce service. Retirez d\'abord sa mission.'];
    $now = now_utc();
    q("UPDATE partner_offers SET status='withdrawn', closed_at=? WHERE ref=? AND status IN ('open','queued')", [$now, $b['ref']]);
    $descr = s_clean($descr, 400);
    if ($descr === ptn_t('fr')['desc'][$b['kind']]) $descr = '';   // texte par défaut : il suivra la langue du partenaire
    $grp = bin2hex(random_bytes(6)); $first = null;
    foreach ($list as $i => [$nm, $ct, $lg]) {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');   // un lien secret différent pour chacun
        $exp = $i === 0 && $mins > 0 ? gmdate('Y-m-d H:i:s', time() + $mins * 60) : null;
        q('INSERT INTO partner_offers (token,ref,partner,price_c,descr,status,created_by,created_at,grp,seq,mins,contact,opens_at,expires_at,lang) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
          [$token, $b['ref'], $nm, $p * 100, $descr, $i === 0 ? 'open' : 'queued', (string)($u['username'] ?? ''), $now, $grp, $i + 1, $mins, $ct, $i === 0 ? $now : null, $exp, $lg]);
        $first ??= $token;
    }
    ptn_bump(); audit('soustraitance_proposee', $u, 'booking', (string)$b['ref'], trim(implode(', ', array_filter(array_column($list, 0))) . ' · ' . ptn_mad($p * 100) . ' MAD' . ($mins ? ' · ' . PTN_MINS[$mins] . ' chacun' : ''), ' ·'));
    $o = ptn_by_token($first); if ($o) { try { ptn_mail_turn($o, $b); } catch (Throwable $e) {} }
    return ['ok' => count($list) > 1 ? count($list) . ' liens créés, un par partenaire. Le premier a ' . PTN_MINS[$mins] . ' pour répondre.' : 'Lien créé. ' . ($mins ? 'Le partenaire a ' . PTN_MINS[$mins] . ' pour répondre.' : 'Envoyez-le au partenaire.'), 'token' => $first];
}
/** Retire la proposition en cours. Si le partenaire avait accepté, il reçoit un e-mail d'annulation. */
function ptn_withdraw(array $b, array $u): array {
    if (!ptn_role($u)) return ['err' => 'Seule la direction peut retirer une proposition.'];
    $o = ptn_active((string)$b['ref']); if (!$o) return ['err' => 'Aucune proposition en cours.'];
    $n = q("UPDATE partner_offers SET status='withdrawn', closed_at=? WHERE ref=? AND status IN ('open','accepted','queued')", [now_utc(), $b['ref']])->rowCount();   // tous les liens s'éteignent
    if (!$n) return ['err' => 'Aucune proposition en cours.'];
    ptn_bump(); audit('soustraitance_retiree', $u, 'booking', (string)$b['ref'], ($o['partner'] !== '' ? $o['partner'] . ' · ' : '') . ($o['status'] === 'accepted' ? 'mission acceptée annulée' : 'proposition retirée'));
    if ($o['status'] === 'accepted' && function_exists('third_of')) {   // marquée « tiers » par son accord, sans encaissement : le service revient à l'équipe, avec son chauffeur
        $t0 = third_of((string)$b['ref'])[0] ?? null;
        if ($t0 && !(int)$t0['took'] && str_starts_with((string)$t0['by_name'], PTN_THIRD_BY)) { try { third_undo($u, $b); } catch (Throwable $e) {} }
    }
    if ($o['status'] === 'accepted') { try { ptn_mail_partner($o, $b, 'x'); } catch (Throwable $e) {} return ['ok' => 'Mission retirée. Le partenaire est prévenu par e-mail.']; }
    return ['ok' => 'Proposition retirée : le lien n\'affiche plus aucune donnée.'];
}
/* ---------- En direct : un partenaire répond, tout le monde le sait tout de suite ---------- */
const PTN_EV = ['acc' => ['Délégation acceptée', 'a accepté la délégation'], 'dec' => ['Délégation refusée', 'ne peut pas assurer le service'], 'exp' => ['Délégation sans réponse', 'n\'a pas répondu à temps']];
/** Trace la réponse (pour les pages d'administration ouvertes) et dépose un avis dans l'application de la direction, après la réponse HTTP : le partenaire n'attend pas. */
function ptn_event(array $o, ?array $b, string $kind): void {
    if (!isset(PTN_EV[$kind])) return;
    try { ptn_schema(); q('INSERT INTO ptn_events (ref,kind,partner,at_ts) VALUES (?,?,?,?)', [(string)$o['ref'], $kind, mb_substr((string)$o['partner'], 0, 80), now_utc()]); } catch (Throwable $e) {}
    $fn = function () use ($o, $b, $kind) {
        if (!$b || !function_exists('app_notify') || !function_exists('app_bosses')) return;
        ensure_tc_schema(); ensure_app_schema(); $m = ptn_mission($b, 'fr');
        $ev = function_exists('third_legs') ? (string)(third_legs($b)[0] ?? '') : '';
        $body = ($o['partner'] !== '' ? (string)$o['partner'] : 'Le partenaire') . ' ' . PTN_EV[$kind][1] . ' · ' . $m['title'] . ' · ' . $m['date'] . ($m['time'] !== '' ? ', ' . $m['time'] : '') . ' · ' . (string)$b['customer_name'];
        foreach (app_bosses() as $c) if (tc_sees_money($c)) app_notify((int)$c['id'], 'ptn', PTN_EV[$kind][0], $body, $ev, 'ptn:' . $o['id'] . ':' . $kind . ':' . (int)$c['id']);   // nom du partenaire : direction qui voit les montants, personne d'autre
    };
    if (function_exists('after_reply')) after_reply($fn); else { try { $fn(); } catch (Throwable $e) {} }
}
/** Empreinte opaque de l'état de délégation d'une réservation, posée dans sa fiche : la page se relit seule quand elle change. Aucune donnée. */
function ptn_live_tag(array $u, string $ref): string {
    if (!function_exists('day_role') || !day_role($u)) return '';
    ptn_schema(); $x = q('SELECT id,status FROM partner_offers WHERE ref=? ORDER BY id', [$ref])->fetchAll();
    $t = function_exists('third_of') ? count(third_of($ref)) : 0; $w = '';
    try { ensure_tc_schema(); $w = json_encode(q('SELECT ev,who FROM cal_assign WHERE ev LIKE ? ORDER BY ev', [$ref . '%'])->fetchAll()); } catch (Throwable $e) {}
    return '<i hidden id="ptn-v" data-v="' . substr(md5(json_encode($x) . '|' . $t . '|' . $w), 0, 12) . '"></i>';
}
/** Le petit script des avis en direct, sur toutes les pages de la direction et de la gestion. */
function ptn_live_js(array $u): string { return function_exists('day_role') && day_role($u) ? '<script src="/assets/ptn-live.js?v=' . av('ptn-live.js') . '" defer></script>' : ''; }
/** GET /reservations/delegations.json?since=N : les réponses arrivées depuis N. Direction : avec le nom du partenaire. Gestion : sans nom, sans montant, sans lien. Les autres : refusé. */
function ptn_live_api(array $u): never {
    if (!function_exists('day_role') || !day_role($u)) json_out(['error' => 'forbidden'], 403);
    header('Cache-Control: no-store'); ptn_schema(); ensure_booking_schema();
    try { ptn_tick_all(); } catch (Throwable $e) {}   // un délai dépassé se voit aussi vite qu'un accord
    $max = (int)(q('SELECT COALESCE(MAX(id),0) m FROM ptn_events')->fetch()['m'] ?? 0); $since = (int)($_GET['since'] ?? -1); $out = [];
    if ($since >= 0 && $since < $max) {
        $full = ptn_role($u);
        foreach (q('SELECT e.id,e.ref,e.kind,e.partner,b.customer_name FROM ptn_events e LEFT JOIN bookings b ON b.ref=e.ref WHERE e.id>? AND e.at_ts>=? ORDER BY e.id DESC LIMIT 5', [$since, gmdate('Y-m-d H:i:s', time() - 900)])->fetchAll() as $r)
            $out[] = ['id' => (int)$r['id'], 'ref' => (string)$r['ref'], 'k' => (string)$r['kind'], 'who' => $full ? (string)$r['partner'] : '', 'client' => (string)($r['customer_name'] ?? '')];
    }
    json_out(['v' => $max, 'rev' => substr(md5((string)nt_meta_get('app_rev')), 0, 10), 'ev' => array_reverse($out)]);
}
/** « Retirer la délégation » : tous les liens s'éteignent, la marque « tiers » tombe, le service revient à l'équipe. Direction uniquement. */
function ptn_release(array $b, array $u): array {
    if (!ptn_role($u)) return ['err' => 'Seule la direction peut retirer une délégation.'];
    $ref = (string)$b['ref']; $did = false; $acc = false;
    if ($o = ptn_active($ref)) { $acc = $o['status'] === 'accepted'; $r = ptn_withdraw($b, $u); if (isset($r['err'])) return $r; $did = true; }
    if (function_exists('third_of') && third_of($ref)) { $r = third_undo($u, $b); if (isset($r['err'])) return $r; $did = true; }
    if (!$did) return ['err' => 'Cette réservation n\'est pas déléguée.'];
    return ['ok' => 'Délégation retirée : le service revient à votre équipe.' . ($acc ? ' Le partenaire est prévenu par e-mail.' : '')];
}
/** Ajoute du temps au compte à rebours d'un lien ouvert. */
function ptn_extend(array $b, array $u, int $id, int $add): array {
    if (!ptn_role($u)) return ['err' => 'Seule la direction peut prolonger un délai.'];
    if (!in_array($add, [15, 30, 60, 120], true)) return ['err' => 'Durée inconnue.'];
    ptn_tick((string)$b['ref']);
    $o = q("SELECT * FROM partner_offers WHERE id=? AND ref=? AND status='open' AND mins>0", [$id, $b['ref']])->fetch();
    if (!$o) return ['err' => 'Ce lien n\'est plus ouvert : son délai est passé ou il a été retiré. Ajoutez de nouveau ce partenaire.'];
    $exp = gmdate('Y-m-d H:i:s', max(time(), (int)strtotime($o['expires_at'] . ' UTC')) + $add * 60);
    if (!q("UPDATE partner_offers SET expires_at=? WHERE id=? AND status='open'", [$exp, $o['id']])->rowCount()) return ['err' => 'Ce lien n\'est plus ouvert.'];
    ptn_bump(); audit('soustraitance_prolongee', $u, 'booking', (string)$b['ref'], ($o['partner'] !== '' ? $o['partner'] . ' · ' : '') . '+' . PTN_MINS[$add] . ', jusqu\'au ' . ptn_local($exp, 'fr'));
    return ['ok' => ($o['partner'] !== '' ? $o['partner'] : 'Le partenaire') . ' a maintenant jusqu\'au ' . ptn_local($exp, 'fr') . '.'];
}
/** Rouvre le lien d'un partenaire qui n'a pas répondu à temps : même lien, même image, un nouveau délai. */
function ptn_reopen(array $b, array $u, int $id): array {
    if (!ptn_role($u)) return ['err' => 'Seule la direction peut sous-traiter un service.'];
    if ($b['status'] !== 'paid') return ['err' => 'Seule une réservation payée peut être sous-traitée.'];
    if (ptn_day($b) < today_ma()) return ['err' => 'La date du service est passée.'];
    $cur = ptn_active((string)$b['ref']);
    if ($cur && $cur['status'] === 'accepted') return ['err' => 'Un partenaire a déjà accepté ce service.'];
    $o = q("SELECT * FROM partner_offers WHERE id=? AND ref=? AND status='expired'", [$id, $b['ref']])->fetch();
    if (!$o) return ['err' => 'Ce lien ne peut pas être rouvert. Créez-en un nouveau.'];
    $mins = isset(PTN_MINS[(int)$o['mins']]) ? (int)$o['mins'] : 60; $now = now_utc(); $exp = gmdate('Y-m-d H:i:s', time() + $mins * 60);
    if (!q("UPDATE partner_offers SET status='open', closed_at=NULL, opens_at=?, expires_at=?, mins=? WHERE id=? AND status='expired'", [$now, $exp, $mins, $o['id']])->rowCount()) return ['err' => 'Ce lien ne peut pas être rouvert.'];
    ptn_bump(); audit('soustraitance_rouverte', $u, 'booking', (string)$b['ref'], ($o['partner'] !== '' ? $o['partner'] . ' · ' : '') . 'jusqu\'au ' . ptn_local($exp, 'fr'));
    return ['ok' => 'Lien rouvert. ' . ($o['partner'] !== '' ? $o['partner'] : 'Le partenaire') . ' a ' . PTN_MINS[$mins] . ' pour répondre.'];
}
/** Ajoute un partenaire à une proposition en cours, sans la retirer. $now = vrai : son lien s'ouvre tout de suite, en même temps que les autres
    (le premier qui accepte l'emporte, tous les autres liens s'éteignent) ; faux : il attend son tour à la fin de la liste. */
function ptn_add(array $b, array $u, string $name, string $contact, string $lang, bool $now): array {
    if (!ptn_role($u)) return ['err' => 'Seule la direction peut sous-traiter un service.'];
    if ($b['status'] !== 'paid') return ['err' => 'Seule une réservation payée peut être sous-traitée.'];
    $cur = ptn_active((string)$b['ref']);
    if (!$cur) return ['err' => 'Aucune proposition en cours.'];
    if ($cur['status'] === 'accepted') return ['err' => 'Un partenaire a déjà accepté ce service.'];
    $nm = s_clean($name, 80); $ct = ptn_contact_clean(s_clean($contact, 190));
    if ($nm === '') return ['err' => 'Donnez un nom au partenaire.'];
    if ($ct === null) return ['err' => 'Contact illisible pour ' . $nm . ' : un numéro WhatsApp ou un e-mail.'];
    $grp = (string)$cur['grp'];
    if ($grp === '') { $grp = bin2hex(random_bytes(6)); q('UPDATE partner_offers SET grp=? WHERE id=?', [$grp, $cur['id']]); }   // ancienne proposition isolée : elle devient une liste
    $live = q("SELECT COUNT(*) c, MAX(seq) m FROM partner_offers WHERE ref=? AND grp=?", [$b['ref'], $grp])->fetch();
    if ((int)q("SELECT COUNT(*) c FROM partner_offers WHERE ref=? AND status IN ('open','queued')", [$b['ref']])->fetch()['c'] >= PTN_MAX) return ['err' => 'Pas plus de ' . PTN_MAX . ' partenaires à la fois.'];
    $mins = (int)$cur['mins']; if (!$now && $mins < 1) $mins = 60;
    $t = now_utc(); $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    q('INSERT INTO partner_offers (token,ref,partner,price_c,descr,status,created_by,created_at,grp,seq,mins,contact,opens_at,expires_at,lang) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$token, $b['ref'], $nm, (int)$cur['price_c'], (string)$cur['descr'], $now ? 'open' : 'queued', (string)($u['username'] ?? ''), $t, $grp, (int)$live['m'] + 1, $mins, $ct, $now ? $t : null, $now && $mins > 0 ? gmdate('Y-m-d H:i:s', time() + $mins * 60) : null, ptn_lang($lang)]);
    ptn_bump(); audit('soustraitance_proposee', $u, 'booking', (string)$b['ref'], $nm . ' ajouté · ' . ptn_mad((int)$cur['price_c']) . ' MAD · ' . ($now ? 'en même temps' : 'à la suite'));
    if ($now) { $o = ptn_by_token($token); if ($o) { try { ptn_mail_turn($o, $b); } catch (Throwable $e) {} } }
    return ['ok' => $nm . ' ajouté. ' . ($now ? 'Son lien est ouvert : le premier qui accepte garde le service.' : 'Son lien s\'ouvrira à son tour.')];
}

/* ---------- Gestes du partenaire (public) ---------- */
const PTN_THIRD_BY = 'Partenaire · ';
/** Un partenaire vient d'accepter : la réservation passe « gérée par un tiers » (third.php), sans noter aucun encaissement.
    Les services déjà commencés ou terminés ne bougent pas ; le chauffeur maison éventuel est libéré et prévenu, et retenu pour un retour en arrière. */
function ptn_third_auto(array $b, array $o): void {
    if (!function_exists('third_legs') || $b['status'] !== 'paid') return;
    $ref = (string)$b['ref']; third_schema(); if (third_of($ref)) return;
    $legs = third_legs($b); if (!$legs) return;
    ensure_tc_schema(); ensure_app_schema(); $in = implode(',', array_fill(0, count($legs), '?')); $st = [];
    foreach (q("SELECT ev,state FROM app_svc WHERE ev IN ($in)", $legs)->fetchAll() as $r) $st[$r['ev']] = $r['state'];
    $legs = array_values(array_filter($legs, fn($e) => !in_array($st[$e] ?? '', ['doing', 'done'], true))); if (!$legs) return;
    $old = []; foreach (q('SELECT ev,who FROM cal_assign WHERE ev IN (' . implode(',', array_fill(0, count($legs), '?')) . ')', $legs)->fetchAll() as $r) $old[$r['ev']] = (string)$r['who'];
    $by = mb_substr(PTN_THIRD_BY . ($o['partner'] !== '' ? (string)$o['partner'] : 'lien accepté'), 0, 80); $now = now_utc(); $how = balance_c($b) > 0 ? 'none' : '';
    foreach ($legs as $e) q('INSERT INTO svc_third (ev,ref,how,took,drv,by_name,at_ts) VALUES (?,?,?,?,?,?,?)', [$e, $ref, $how, 0, $old[$e] ?? '', $by, $now]);
    audit('tiers', null, 'booking', $ref, 'Un partenaire a accepté · aucun encaissement noté');   // sans son nom : cette ligne de l'historique est lue par tous les rôles
    $sys = third_as(['username' => 'partenaire', 'name' => 'Partenaire']);
    foreach ($old as $e => $w) if ($w !== '') { try { svc_assign($sys, (string)$e, ''); } catch (Throwable $x) {} }
    if (function_exists('app_rev_bump')) app_rev_bump();
}
function ptn_accept(array $o, string $email, bool $agree, string $lang): array {
    $t = ptn_t($lang); $b = booking_get((string)$o['ref']);
    ptn_tick((string)$o['ref']); $o = q('SELECT * FROM partner_offers WHERE id=?', [$o['id']])->fetch();
    if (ptn_public_status($o, $b) === 'ok') return ['ok' => true];   // déjà acceptée : la page l'affiche
    if (ptn_public_status($o, $b) !== 'wait') return ['error' => $t['err_gone'], 'http' => 410];
    if (!$agree) return ['error' => $t['err_agree'], 'http' => 422];
    $email = strtolower(trim($email));
    if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['error' => $t['err_email'], 'http' => 422];
    /* Un seul gagnant, même si deux partenaires valident au même instant : verrou par réservation, puis contrôle qu'aucun accord n'existe déjà. */
    $lock = 'ptn:' . $o['ref']; $locked = false;
    if (is_mysql()) { try { $locked = (int)q('SELECT GET_LOCK(?, 8) l', [$lock])->fetch()['l'] === 1; } catch (Throwable $e) {} if (!$locked) return ['error' => $t['err_net'], 'http' => 503]; }
    try {
        $n = 0;
        if (!q("SELECT id FROM partner_offers WHERE ref=? AND status='accepted' LIMIT 1", [$o['ref']])->fetch())
            $n = q("UPDATE partner_offers SET status='accepted', acc_at=?, acc_email=?, acc_ip=?, acc_ua=?, acc_lang=? WHERE id=? AND status='open' AND (mins<1 OR expires_at>?)",
                [now_utc(), $email, client_ip(), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200), $lang, $o['id'], now_utc()])->rowCount();
        if ($n) q("UPDATE partner_offers SET status='withdrawn', closed_at=? WHERE ref=? AND status IN ('open','queued') AND id<>?", [now_utc(), $o['ref'], $o['id']]);   // tous les autres liens s'éteignent, ouverts ou en file
    } finally { if ($locked) { try { q('SELECT RELEASE_LOCK(?)', [$lock]); } catch (Throwable $e) {} } }
    if (!$n) return ['error' => $t['err_gone'], 'http' => 410];
    $o = q('SELECT * FROM partner_offers WHERE id=?', [$o['id']])->fetch();
    ptn_bump(); audit('soustraitance_acceptee', null, 'booking', (string)$o['ref'], ($o['partner'] !== '' ? $o['partner'] . ' · ' : '') . $email . ' · ' . ptn_mad((int)$o['price_c']) . ' MAD · IP ' . $o['acc_ip']);
    try { ptn_third_auto($b, $o); } catch (Throwable $e) {}
    ptn_event($o, $b, 'acc');   // le service quitte « à faire » : il est chez le partenaire
    try { ptn_mail_partner($o, $b, 'm'); } catch (Throwable $e) { audit('email_erreur', null, 'booking', (string)$o['ref'], 'Sous-traitance (partenaire) : ' . mb_substr($e->getMessage(), 0, 200)); }
    try { ptn_mail_company($o, $b, true); } catch (Throwable $e) { audit('email_erreur', null, 'booking', (string)$o['ref'], 'Sous-traitance (agence) : ' . mb_substr($e->getMessage(), 0, 200)); }
    if (function_exists('app_rev_bump')) { try { app_rev_bump(); } catch (Throwable $e) {} }
    return ['ok' => true];
}
function ptn_decline(array $o): array {
    $b = booking_get((string)$o['ref']);
    ptn_tick((string)$o['ref']); $o = q('SELECT * FROM partner_offers WHERE id=?', [$o['id']])->fetch();
    if (ptn_public_status($o, $b) !== 'wait') return ['ok' => true];
    $n = q("UPDATE partner_offers SET status='declined', closed_at=? WHERE id=? AND status='open'", [now_utc(), $o['id']])->rowCount();
    if ($n) {
        ptn_bump(); audit('soustraitance_refusee', null, 'booking', (string)$o['ref'], ($o['partner'] !== '' ? $o['partner'] : 'Le partenaire') . ' ne peut pas assurer le service');
        ptn_event($o, $b, 'dec');
        $left = count(ptn_open((string)$o['ref']));
        $next = $left < 1 ? ptn_open_next((string)$o['ref'], $b) : null;   // le suivant de la liste prend son tour tout de suite, si plus personne n'a le lien ouvert
        try { ptn_mail_pass($o, $b, 'declined', $next, $left + ($next ? 1 : 0)); } catch (Throwable $e) {}
    }
    return ['ok' => true];
}

/* ---------- E-mails ---------- */
function ptn_rows(array $o, array $b, string $lang): array {
    $t = ptn_t($lang); $m = ptn_mission($b, $lang); $s0 = $m['steps'][0] ?? ['v' => '', 's' => ''];
    return [[$t['mission'], $m['title']], [$t['date'], $m['date'] . ($m['time'] !== '' ? ' ' . $t['at'] . ' ' . $m['time'] : '')], [$t['pickup'], trim($s0['v'] . ($s0['s'] !== '' && $b['kind'] === 'transfer' ? ', ' . $s0['s'] : ''))],
            [$t['pax'], $m['meta'][0]['v']], [$t['amount'], ptn_mad((int)$o['price_c']) . ' MAD']];
}
/** $what : 'm' mission confirmée · 'x' mission annulée. Dans la langue où le partenaire a accepté. */
function ptn_mail_partner(array $o, array $b, string $what): bool {
    $lang = ptn_lang((string)($o['acc_lang'] ?? 'fr')); $t = ptn_t($lang); $m = ptn_mission($b, $lang); $c = ptn_contact();
    $v = ['title' => $m['title'], 'date' => $m['date'], 'at' => ptn_local((string)$o['acc_at'], $lang)];
    $subj = ptn_fill($t[$what . '_subj'], $v); $rows = ptn_rows($o, $b, $lang);
    $p = ptn_fill($t[$what . '_p'], $v); $url = ptn_url((string)$o['token']);
    $inner = '<p style="margin:0 0 6px">' . h($p) . '</p>' . mail_table($rows) . ($what === 'm' ? mail_button($url, $t['m_btn']) : '');
    $closing = $t['help'] . ' ' . $c['mail'] . ($c['wa'] !== '' ? ' · WhatsApp ' . $c['wa'] : '');
    $text = $p . "\n\n"; foreach ($rows as $r) $text .= $r[0] . ' : ' . $r[1] . "\n"; $text .= ($what === 'm' ? "\n" . $url . "\n" : '') . "\n" . $closing;
    return mailer_send((string)$o['acc_email'], $subj, $text, mail_layout($t[$what . '_h'], $inner, $lang, [], false, null, $closing), ['replyTo' => $c['mail']]);
}
/** Message prêt à envoyer à un partenaire (WhatsApp, e-mail), avec son lien à lui. */
function ptn_msg(array $o, array $b): string {
    $l = ptn_olang($o); $t = ptn_t($l); $m = ptn_mission($b, $l);
    return ptn_fill($t['w_msg'], ['title' => $m['title'], 'date' => $m['date'], 'url' => ptn_url((string)$o['token'])])
        . ($o['status'] === 'open' && (int)$o['mins'] > 0 ? ptn_fill($t['w_until'], ['at' => ptn_local((string)$o['expires_at'], $l)]) : ($o['status'] === 'queued' ? $t['w_queue'] : ''));
}
/** Langue choisie par la direction pour ce partenaire : son lien, son image, son message et son e-mail s'ouvrent dans cette langue. */
function ptn_olang(array $o): string { return ptn_lang((string)($o['lang'] ?? '') ?: 'fr'); }
function ptn_wa(array $o): string { return str_starts_with((string)($o['contact'] ?? ''), '+') ? substr((string)$o['contact'], 1) : ''; }
function ptn_email(array $o): string { return str_contains((string)($o['contact'] ?? ''), '@') ? (string)$o['contact'] : ''; }
/** Au partenaire dont le tour commence, si son e-mail est connu : la mission (sans le nom du client), son lien et son délai. */
function ptn_mail_turn(array $o, array $b): bool {
    $to = ptn_email($o); if ($to === '') return false;
    $l = ptn_olang($o); $t = ptn_t($l); $m = ptn_mission($b, $l); $c = ptn_contact(); $url = ptn_url((string)$o['token']); $rows = ptn_rows($o, $b, $l);
    $p = (int)$o['mins'] > 0 ? ptn_fill($t['t_p'], ['at' => ptn_local((string)$o['expires_at'], $l)]) : $t['t_p0'];
    $closing = $t['help'] . ' ' . $c['mail'] . ($c['wa'] !== '' ? ' · WhatsApp ' . $c['wa'] : '');
    $text = $p . "\n\n"; foreach ($rows as $r) $text .= $r[0] . ' : ' . $r[1] . "\n"; $text .= "\n" . $url . "\n\n" . $closing;
    return mailer_send($to, ptn_fill($t['t_subj'], ['title' => $m['title'], 'date' => $m['date']]), $text, mail_layout($t['t_h'], '<p style="margin:0 0 6px">' . h($p) . '</p>' . mail_table($rows) . mail_button($url, $t['t_btn']), $l, [], false, null, $closing), ['replyTo' => $c['mail']]);
}
/** À l'agence : un partenaire n'a pas répondu à temps ($why = expired) ou décline (declined) ; à qui le service passe, ou plus personne. */
function ptn_mail_pass(array $o, array $b, string $why, ?array $next, int $left = 0): bool {
    $who = $o['partner'] !== '' ? (string)$o['partner'] : 'Le partenaire'; $ref = (string)$b['ref'];
    $title = $why === 'expired' ? $who . ' n\'a pas répondu à temps.' : $who . ' ne peut pas assurer le service.';
    $rows = ptn_rows($o, $b, 'fr'); array_unshift($rows, ['Réservation', $ref]);
    if ($next) {
        $nw = $next['partner'] !== '' ? (string)$next['partner'] : 'le partenaire suivant';
        $p = 'Le service est maintenant proposé à ' . $nw . ((int)$next['mins'] > 0 ? ', jusqu\'au ' . ptn_local((string)$next['expires_at'], 'fr') : '') . '. '
           . (ptn_email($next) !== '' ? 'Son lien lui a été envoyé par e-mail.' : 'Envoyez-lui son lien.');
        $btn = mail_button(admin_base() . '/reservations/' . $ref . '/sous-traiter', 'Ouvrir les liens') . (ptn_wa($next) !== '' ? mail_button('https://wa.me/' . ptn_wa($next) . '?text=' . rawurlencode(ptn_msg($next, $b)), 'Écrire à ' . $nw . ' sur WhatsApp', false) : '');
    } elseif ($left > 0) {
        $p = 'D\'autres partenaires ont encore leur lien ouvert.';
        $btn = mail_button(admin_base() . '/reservations/' . $ref . '/sous-traiter', 'Ouvrir les liens');
    } else {
        $p = 'Il n\'y a plus de partenaire sur la liste. Vous pouvez confier le service à d\'autres depuis la réservation.';
        $btn = mail_button(admin_base() . '/reservations/' . $ref, 'Ouvrir la réservation');
    }
    $text = $title . "\n" . $p . "\n\n"; foreach ($rows as $r) $text .= $r[0] . ' : ' . $r[1] . "\n"; $text .= "\n" . admin_base() . '/reservations/' . $ref . ($next ? '/sous-traiter' : '');
    return mailer_send(company_mail(), (b_test($b) ? '[TEST] ' : '') . $who . ($why === 'expired' ? ' sans réponse ' : ' décline ') . $ref . ($next ? ' · au suivant' : ''), $text, mail_layout($title, '<p style="margin:0 0 6px">' . h($p) . '</p>' . mail_table($rows) . $btn, 'fr', [], false, null, 'Message automatique de l\'administration.'));
}
/** À l'agence (toujours en français) : le partenaire a accepté, ou ne peut pas assurer le service. */
function ptn_mail_company(array $o, array $b, bool $accepted): bool {
    $who = $o['partner'] !== '' ? (string)$o['partner'] : 'Le partenaire'; $url = admin_base() . '/reservations/' . $b['ref'];
    $title = $accepted ? $who . ' a accepté la mission.' : $who . ' ne peut pas assurer le service.';
    $rows = ptn_rows($o, $b, 'fr'); array_unshift($rows, ['Réservation', (string)$b['ref']]);
    if ($accepted) { $rows[] = ['Accord', ptn_local((string)$o['acc_at'], 'fr') . ' · ' . $o['acc_email']]; $rows[] = ['Preuve', 'IP ' . $o['acc_ip']]; }
    $p = $accepted ? 'L\'accord est enregistré dans la réservation, avec la date, l\'heure, l\'e-mail et l\'adresse IP.' : 'La proposition est fermée. Vous pouvez confier le service à un autre partenaire depuis la réservation.';
    $inner = '<p style="margin:0 0 6px">' . h($p) . '</p>' . mail_table($rows) . mail_button($url, 'Ouvrir la réservation');
    $text = $title . "\n" . $p . "\n\n"; foreach ($rows as $r) $text .= $r[0] . ' : ' . $r[1] . "\n"; $text .= "\n" . $url;
    return mailer_send(company_mail(), (b_test($b) ? '[TEST] ' : '') . ($accepted ? $who . ' a accepté ' : $who . ' décline ') . $b['ref'], $text, mail_layout($title, $inner, 'fr', [], false, null, 'Message automatique de l\'administration.'));
}

/* ---------- API publique : /api/p/<jeton> ---------- */
function ptn_api(string $token, string $method, array $in): never {
    header('Cache-Control: no-store'); header('X-Robots-Tag: noindex, nofollow');
    $o = ptn_by_token($token);
    /* Langue : celle que le partenaire choisit sur la page, sinon celle fixée par la direction pour ce lien, sinon celle de son navigateur. */
    $ask = (string)($in['l'] ?? ($_GET['l'] ?? '')); $own = $o ? (string)($o['lang'] ?? '') : ''; $nav = strtolower(substr((string)($_GET['n'] ?? ''), 0, 2));
    $lang = ptn_lang($ask !== '' ? $ask : ($own !== '' ? $own : $nav));
    if (!$o) json_out(ptn_state(null, $lang), 404);
    ptn_tick((string)$o['ref']); $o = ptn_by_token($token);
    if ($method === 'POST') {
        $do = (string)($in['do'] ?? '');
        $r = $do === 'accept' ? ptn_accept($o, (string)($in['email'] ?? ''), !empty($in['agree']), $lang) : ($do === 'decline' ? ptn_decline($o) : ['error' => 'action', 'http' => 400]);
        if (isset($r['error'])) json_out(['error' => $r['error']], (int)($r['http'] ?? 400));
        $o = ptn_by_token($token);
    }
    json_out(ptn_state($o, $lang));
}

/* ---------- Administration ---------- */
const PTN_ICON = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6 1 0 2 .3 2.8.7"/><path d="M14 17h7"/><path d="M18 14l3 3-3 3"/></svg>';

/** Bloc d'état dans la fiche de la réservation et bouton « Sous-traiter ». Rien pour qui n'est pas de la direction. */
function ptn_resa_block(array $u, array $b): array {
    if (!ptn_role($u)) return ['', ''];
    $ref = (string)$b['ref']; $o = ptn_active($ref); $blk = ''; $btn = '';
    $csrf = '<input type="hidden" name="csrf" value="' . h(csrf()) . '">';
    $th = function_exists('third_of') ? (third_of($ref)[0] ?? null) : null;
    if ($th || $o) {   // déléguée, dès la création du lien : un seul cadre dit à qui, où en est son lien, et rend le service à l'équipe d'un geste
        $ok = $o && $o['status'] === 'accepted'; $ops = $o && !$ok ? ptn_open($ref) : []; $both = count($ops) > 1;
        $who = $o ? ($o['partner'] !== '' ? (string)$o['partner'] : 'un partenaire') : 'un tiers';
        if ($both) $who = implode(', ', array_map(fn($x) => $x['partner'] !== '' ? (string)$x['partner'] : 'un partenaire', $ops));
        $late = $o && !$ok && ptn_day($b) < today_ma(); $n = $o ? count(ptn_chain($o)) : 0; $timed = $o && !$ok && !$late && (int)$o['mins'] > 0;
        $pos = $both ? ' · le premier qui accepte' : ($n > 1 && !$ok ? ' · ' . (int)$o['seq'] . ' sur ' . $n : '');
        $l2 = [];
        if ($o) $l2[] = ptn_mad((int)$o['price_c']) . ' MAD pour lui';
        if ($ok) $l2[] = 'accepté le ' . ptn_local((string)$o['acc_at'], 'fr') . ' · ' . (string)$o['acc_email'];
        elseif ($o) $l2[] = $timed ? 'réponse avant le ' . ptn_local((string)$o['expires_at'], 'fr') . ($n > (int)$o['seq'] ? ', puis au suivant' : '') : 'lien envoyé le ' . ptn_local((string)$o['created_at'], 'fr') . ($late ? ' · la date du service est passée' : '');
        if ($th) $l2[] = 'Encaissement : ' . ($th['how'] !== '' ? (THIRD_HOW[$th['how']] ?? '') : 'déjà payée');
        $ask = $ok ? 'Retirer la délégation ? Le partenaire sera prévenu par e-mail et le service revient à votre équipe.' : ($o ? 'Retirer la délégation ? Le lien n\'affichera plus rien et le service revient à votre équipe.' : 'Retirer la délégation ? Le service revient à votre équipe.');
        $blk = '<section class="ptn-st fr ' . ($ok || !$o ? 'g' : 'w') . '"><p class="ptn-rib">' . PTN_ICON . '<span>Réservation déléguée</span></p>'
          . '<span class="tg ' . ($ok ? 'ok' : ($o ? 'warn' : 'mute')) . '">' . ($ok ? 'Acceptée' : ($o ? ($late ? 'Sans réponse' : 'En attente de réponse') : 'Sans lien')) . '</span>'
          . '<b>Déléguée à <span class="notranslate">' . h($who) . '</span>' . h($pos) . '</b>'
          . '<p>' . h(implode(' · ', $l2)) . '</p>'
          . '<div><a class="sv-btn ' . ($o ? 'ghost' : 'ptn-go') . '" href="/reservations/' . h($ref) . '/sous-traiter">' . ($o ? ($n > 1 && !$ok ? 'Voir les liens' : 'Voir le lien') : 'Indiquer le tiers et son lien') . '</a>'
          . '<form method="post" action="/reservations/' . h($ref) . '/sous-traiter" data-c="' . h($ask) . '">' . $csrf . '<input type="hidden" name="do" value="release"><button class="sv-btn ptn-out">Retirer la délégation</button></form></div></section>';
    } elseif ($b['status'] === 'paid') {
        $l = ptn_last($ref);
        if ($l && in_array($l['status'], ['declined', 'expired'], true)) {
            $many = count(ptn_chain($l)) > 1; $nm = h($l['partner'] !== '' ? ucfirst((string)$l['partner']) : 'Le partenaire');
            $blk = '<section class="ptn-st n"><span class="tg mute">' . ($many ? 'Sans accord' : ($l['status'] === 'declined' ? 'Déclinée' : 'Sans réponse')) . '</span><b>'
              . ($many ? 'Aucun partenaire de la liste n\'a accepté' : ($l['status'] === 'declined' ? $nm . ' ne peut pas assurer le service' : $nm . ' n\'a pas répondu à temps')) . '</b><p>Vous pouvez le proposer à ' . ($many ? 'd\'autres partenaires' : 'un autre partenaire') . '.</p><div><a class="sv-btn ghost" href="/reservations/' . h($ref) . '/sous-traiter">' . ($l['status'] === 'expired' || $many ? 'Rouvrir ou changer de partenaire' : 'Choisir un autre partenaire') . '</a></div></section>';
        }
        $btn = '<a class="sv-btn ptn-go" href="/reservations/' . h($ref) . '/sous-traiter">' . PTN_ICON . 'Sous-traiter à un partenaire</a>';
        /* Pas encore de partenaire : la porte d'entrée est en haut de la fiche, avant la liste des chauffeurs (sinon elle passe sous l'écran sur un téléphone). */
        if ($blk === '' && $b['kind'] !== 'acc' && empty($b['done_at']) && ptn_day($b) >= today_ma())
            $blk = '<a class="ptn-pick" href="/reservations/' . h($ref) . '/sous-traiter">' . PTN_ICON . '<span><small>Partenaire</small><b>Assigner un partenaire</b></span><i aria-hidden="true">+</i></a>';
    }
    return [$blk, $btn];
}
/** Partenaires déjà sollicités (nom et contact), pour les proposer pendant la saisie. Direction uniquement. */
function ptn_known(): array {
    $out = [];
    foreach (q("SELECT partner, contact, lang FROM partner_offers WHERE partner<>'' ORDER BY id DESC LIMIT 300")->fetchAll() as $r) {
        $k = mb_strtolower((string)$r['partner']);
        if (!isset($out[$k]) || ($out[$k]['c'] === '' && $r['contact'] !== '')) $out[$k] = ['n' => (string)$r['partner'], 'c' => (string)$r['contact'], 'l' => ptn_lang((string)($r['lang'] ?? '') ?: 'fr')];
        if (count($out) >= 40) break;
    }
    return array_values($out);
}

/** /reservations/<ref>/sous-traiter : le montant et les partenaires, puis pour chacun son lien, son image avec QR et ses boutons d'envoi. */
function ptn_page(array $u, string $ref, string $method): never {
    if (!ptn_role($u)) { http_response_code(403); shell($u, 'resa', 'Accès refusé', '<div class="rs"><h1>Accès refusé</h1><p>Seule la direction peut sous-traiter un service.</p><p><a href="/reservations/' . h($ref) . '">← Retour à la réservation</a></p></div>'); }
    ensure_booking_schema(); ptn_schema();
    $b = booking_get($ref);
    if (!$b) { http_response_code(404); shell($u, 'resa', 'Introuvable', '<div class="rs"><h1>Réservation introuvable</h1><p><a href="/reservations">← Retour aux réservations</a></p></div>'); }
    $back = '/reservations/' . $ref; $self = $back . '/sous-traiter';
    if ($method === 'POST') {
        $do = (string)($_POST['do'] ?? '');
        if (!csrf_ok($_POST['csrf'] ?? null)) { rs_flash(null, 'Session expirée : rechargez la page et recommencez.'); header('Location: ' . $self, true, 303); exit; }
        if ($do === 'create') {
            $nm = (array)($_POST['partner'] ?? []); $ct = array_values((array)($_POST['contact'] ?? [])); $lg = array_values((array)($_POST['lang'] ?? [])); $list = [];
            foreach (array_slice(array_values($nm), 0, PTN_MAX + 1) as $i => $x) $list[] = [is_string($x) ? $x : '', is_string($ct[$i] ?? null) ? $ct[$i] : '', is_string($lg[$i] ?? null) ? $lg[$i] : 'fr'];
            $r = ptn_create($b, $u, $_POST['price'] ?? '', $list, is_string($_POST['descr'] ?? null) ? $_POST['descr'] : '', (int)($_POST['mins'] ?? 60));
            rs_flash($r['ok'] ?? null, $r['err'] ?? null); header('Location: ' . $self, true, 303); exit;
        }
        if ($do === 'extend') { $r = ptn_extend($b, $u, (int)($_POST['id'] ?? 0), (int)($_POST['add'] ?? 0)); rs_flash($r['ok'] ?? null, $r['err'] ?? null); header('Location: ' . $self, true, 303); exit; }
        if ($do === 'add') {
            $r = ptn_add($b, $u, is_string($_POST['partner'] ?? null) ? $_POST['partner'] : '', is_string($_POST['contact'] ?? null) ? $_POST['contact'] : '', is_string($_POST['lang'] ?? null) ? $_POST['lang'] : 'fr', ($_POST['mode'] ?? 'now') !== 'queue');
            rs_flash($r['ok'] ?? null, $r['err'] ?? null); header('Location: ' . $self, true, 303); exit;
        }
        if ($do === 'reopen') { $r = ptn_reopen($b, $u, (int)($_POST['id'] ?? 0)); rs_flash($r['ok'] ?? null, $r['err'] ?? null); header('Location: ' . $self, true, 303); exit; }
        if ($do === 'release') { $r = ptn_release($b, $u); rs_flash($r['ok'] ?? null, $r['err'] ?? null); header('Location: ' . $back, true, 303); exit; }
        if ($do === 'withdraw') { $r = ptn_withdraw($b, $u); rs_flash($r['ok'] ?? null, $r['err'] ?? null); header('Location: ' . $back, true, 303); exit; }
        http_response_code(400); exit('Action inconnue');
    }
    $fl = rs_flash_take(); $o = ptn_active($ref); $m = ptn_mission($b, 'fr');
    $note = ($fl['err'] ? '<p class="rs-note bad">' . h($fl['err']) . '</p>' : '') . ($fl['ok'] ? '<p class="rs-note ok">' . h($fl['ok']) . '</p>' : '');
    $th = function_exists('third_of') ? (third_of($ref)[0] ?? null) : null;
    $sum = '<div class="ptn-sum"><b>' . h($m['title']) . '</b><span>' . h($m['date'] . ($m['time'] !== '' ? ', ' . $m['time'] : '')) . ' · ' . h($m['meta'][0]['v']) . ' ' . h(mb_strtolower($m['meta'][0]['k'])) . '</span>'
      . ($th ? '<span>Gérée par un tiers · ' . h($th['how'] !== '' ? (THIRD_HOW[$th['how']] ?? '') : 'déjà payée') . '</span>' : '') . '</div>';
    $head = fn(string $t) => '<div class="rs ptn"><p class="rs-back"><a href="' . h($back) . '">← ' . h($ref) . '</a></p><h1>' . $t . '</h1>' . $note . rs_js();
    $js = fn(array $d) => '<script>window.PTN=' . json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script><script src="/assets/ptn.js?v=' . av('ptn.js') . '"></script></div>';
    if (!$o) {
        if ($b['status'] !== 'paid') shell($u, 'resa', 'Sous-traiter', $head('Sous-traiter à un partenaire') . '<p class="rs-note warn">Seule une réservation payée peut être sous-traitée.</p></div>');
        $paid = (int)round((int)$b['total_c'] / 100);
        $row = '<div class="ptn-row"><i></i><input name="partner[]" maxlength="80" autocomplete="off" placeholder="Nom du partenaire" list="ptn-known" aria-label="Nom du partenaire"><input name="contact[]" maxlength="190" autocomplete="off" inputmode="email" placeholder="WhatsApp ou e-mail (facultatif)" aria-label="WhatsApp ou e-mail"><label class="ptn-lg"><span>Langue de son lien</span><select name="lang[]"><option value="fr">Français</option><option value="ar">العربية</option><option value="en">English</option><option value="es">Español</option></select></label><button type="button" class="ptn-x" aria-label="Enlever ce partenaire" hidden>×</button></div>';
        $opts = ''; foreach (PTN_MINS as $k => $l) $opts .= '<option value="' . $k . '"' . ($k === 60 ? ' selected' : '') . '>' . $l . '</option>';
        $dl = ''; $known = ptn_known(); foreach ($known as $k) $dl .= '<option value="' . h($k['n']) . '">';
        $prev = ''; $l = ptn_last($ref);
        if ($l && in_array($l['status'], ['expired', 'declined'], true) && ptn_day($b) >= today_ma()) {   // personne n'a répondu : la tentative reste visible, et un lien éteint se rouvre d'un geste
            foreach (ptn_chain($l) as $x) {
                if (!in_array($x['status'], ['expired', 'declined'], true)) continue;
                $prev .= '<div class="ptn-card ptn-old"><div class="ptn-top"><span class="ptn-n"></span><b>' . h($x['partner'] !== '' ? (string)$x['partner'] : 'Le partenaire') . '</b><span class="tg mute">' . ($x['status'] === 'expired' ? 'Sans réponse' : 'A décliné') . '</span>'
                  . '<small>' . h(ptn_mad((int)$x['price_c'])) . ' MAD' . ($x['closed_at'] ? ' · ' . h(ptn_local((string)$x['closed_at'], 'fr')) : '') . '</small></div>'
                  . ($x['status'] === 'expired' ? '<form method="post" class="ptn-body"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="reopen"><input type="hidden" name="id" value="' . (int)$x['id'] . '"><button class="sv-btn ptn-big">Rouvrir son lien</button></form>' : '') . '</div>';
            }
            if ($prev !== '') $prev = '<div class="ptn-list">' . $prev . '</div><h2 class="ptn-h2">Ou le proposer à un autre partenaire</h2>';
        }
        shell($u, 'resa', 'Sous-traiter', $head($th ? 'Qui est le tiers ?' : 'Sous-traiter à un partenaire') . $sum . $prev
          . '<form method="post" class="ptn-f"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="create">'
          . '<label class="ptn-l"><span>Montant pour le partenaire</span><div class="ptn-amt"><input name="price" id="ptn-price" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" required autocomplete="off" data-total="' . $paid . '"><b>MAD</b></div></label>'
          . '<p class="ptn-rest" id="ptn-rest">Total de la réservation : ' . h(number_format($paid, 0, ',', ' ')) . ' MAD.</p>'
          . '<div class="ptn-l"><span>Partenaire</span><div id="ptn-rows" data-max="' . PTN_MAX . '">' . $row . '</div><datalist id="ptn-known">' . $dl . '</datalist>'
          . '<button type="button" class="ptn-add" id="ptn-add">+ Ajouter un partenaire à la suite</button></div>'
          . '<button class="sv-btn ptn-go ptn-big" id="ptn-sub">Créer le lien</button>'
          . '<details class="ptn-d"><summary>Délai de réponse (1 h) et texte montré</summary>'
          . '<label class="ptn-l ptn-mins" id="ptn-mins"><span>Temps pour répondre</span><select name="mins">' . $opts . '<option value="0" id="ptn-nolim">Sans délai</option></select><small id="ptn-mins-h">Sans réponse dans ce délai, son lien s\'éteint.</small></label><textarea name="descr" rows="3" maxlength="400">' . h(ptn_t('fr')['desc'][$b['kind']]) . '</textarea><small>Court et factuel. Le partenaire ne voit jamais le prix payé par le client ni son e-mail ; son téléphone seulement après son accord.</small></details></form>' . $js(['known' => $known]));
    }
    $s0 = $m['steps'][0] ?? ['v' => '', 's' => '']; $ok = $o['status'] === 'accepted'; $chain = ptn_chain($o); $many = count($chain) > 1;
    $cards = []; $html = '';
    $ST = ['open' => ['En cours', 'warn'], 'queued' => ['Attend son tour', 'mute'], 'accepted' => ['A accepté', 'ok'], 'expired' => ['Sans réponse', 'mute'], 'declined' => ['A décliné', 'mute'], 'withdrawn' => ['Non sollicité', 'mute']];
    foreach ($chain as $x) {
        $live = in_array($x['status'], ['open', 'queued', 'accepted'], true); $url = ptn_url((string)$x['token']); $msg = ptn_msg($x, $b);
        $xl = ptn_olang($x); $xt = ptn_t($xl); $xm = $xl === 'fr' ? $m : ptn_mission($b, $xl); $x0 = $xm['steps'][0] ?? ['v' => '', 's' => ''];
        $nm = $x['partner'] !== '' ? (string)$x['partner'] : 'Le partenaire'; [$lbl, $cls] = $ST[$x['status']] ?? ['', 'mute'];
        $timed = $x['status'] === 'open' && (int)$x['mins'] > 0;
        $sub = $x['status'] === 'accepted' ? 'le ' . ptn_local((string)$x['acc_at'], 'fr') . ' · ' . $x['acc_email']
             : ($timed ? 'répond avant le ' . ptn_local((string)$x['expires_at'], 'fr') : ($x['status'] === 'queued' ? 'au plus tard le ' . ptn_local(ptn_turn_at($x), 'fr') : ($x['status'] === 'expired' ? 'délai dépassé le ' . ptn_local((string)$x['closed_at'], 'fr') : '')));
        $top = '<span class="ptn-n">' . ($many ? (int)$x['seq'] : '') . '</span><b>' . h($nm) . ($x['partner'] !== '' || $many ? ' <em>' . strtoupper(ptn_olang($x)) . '</em>' : '') . '</b><span class="tg ' . $cls . '"' . ($timed ? ' data-left="' . ptn_secs((string)$x['expires_at']) . '"' : '') . '>' . h($lbl) . '</span>' . ($sub !== '' ? '<small>' . h($sub) . '</small>' : '');
        if (!$live) { $html .= '<div class="ptn-card off"><div class="ptn-top">' . $top . '</div></div>'; continue; }
        $i = count($cards);
        $cards[] = ['title' => $xm['title'], 'when' => $xm['date'] . ($xm['time'] !== '' ? ', ' . $xm['time'] : ''), 'where' => trim($x0['v'] . ($x0['s'] !== '' && $b['kind'] === 'transfer' ? ', ' . $x0['s'] : '')),
            'pax' => $xm['meta'][0]['v'] . ' ' . mb_strtolower($xm['meta'][0]['k']), 'kind' => $xm['kind'] . ' · ' . ptn_code($x), 'price' => ptn_mad((int)$x['price_c']), 'qr' => qr_matrix($url), 'url' => $url, 'msg' => $msg, 'wa' => ptn_wa($x),
            'rtl' => $xl === 'ar', 'lab' => mb_strtoupper($xt['kick']), 'amt' => mb_strtoupper($xt['i_amt']),
            'who' => $x['partner'] !== '' ? ptn_fill($xt['for'], ['name' => $x['partner']]) : '',
            'note' => $timed ? ptn_fill($xt['i_until'], ['at' => ptn_short((string)$x['expires_at'], $xl)]) : ((int)$x['mins'] > 0 && $x['status'] === 'queued' ? ptn_fill($xt['i_soon'], ['t' => PTN_MINS[(int)$x['mins']]]) : $xt['scan']),
            'file' => 'mission-' . strtolower(ptn_code($x)) . '.png'];
        $mail = 'mailto:' . rawurlencode(ptn_email($x)) . '?subject=' . rawurlencode($xt['kick'] . ' · ' . $xm['title']) . '&body=' . rawurlencode($msg);
        $body = '<canvas class="ptn-cv" width="1080" height="1350" aria-label="Image de la proposition avec code QR pour ' . h($nm) . '"></canvas>'
          . '<div class="ptn-url"><span class="notranslate">' . h(preg_replace('#^https?://#', '', $url)) . '</span><button type="button" data-a="cp">Copier</button></div>'
          . '<button type="button" class="sv-btn ptn-wa ptn-big" data-a="wa">Envoyer par WhatsApp</button>'
          . '<details class="ptn-opt"><summary>Autres options</summary><div>'
          . '<a class="sv-btn ghost" href="' . h($mail) . '">Envoyer par e-mail</a><a class="sv-btn ghost" href="#" data-a="dl">Télécharger l\'image</a><a class="sv-btn ghost" href="' . h($url) . '" target="_blank" rel="noopener">Voir sa page</a></div>'
          . ($timed ? '<form method="post" class="ptn-ext"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="extend"><input type="hidden" name="id" value="' . (int)$x['id'] . '"><span>Ajouter du temps</span>'
              . '<button class="sv-btn ghost" name="add" value="15">+15 min</button><button class="sv-btn ghost" name="add" value="30">+30 min</button><button class="sv-btn ghost" name="add" value="60">+1 h</button></form>' : '') . '</details>';
        $html .= $many ? '<details class="ptn-card" data-i="' . $i . '"' . ($x['status'] !== 'queued' ? ' open' : '') . '><summary class="ptn-top">' . $top . '</summary><div class="ptn-body">' . $body . '</div></details>'
                       : '<div class="ptn-card one" data-i="' . $i . '">' . ($timed || $x['partner'] !== '' ? '<div class="ptn-top">' . $top . '</div>' : '') . '<div class="ptn-body">' . $body . '</div></div>';
    }
    $acc = $ok ? '<p class="rs-note ok">' . h(($o['partner'] !== '' ? ucfirst((string)$o['partner']) : 'Le partenaire') . ' a accepté le ' . ptn_local((string)$o['acc_at'], 'fr') . ' (' . $o['acc_email'] . ').') . '</p>' : '';
    $tip = $many && !$ok ? '<p class="ptn-tip">Chaque partenaire a son lien et son image. Le premier qui accepte garde le service ; les autres liens s\'éteignent.</p>' : '';
    $addf = $ok ? '' : '<details class="ptn-card ptn-addp"><summary class="ptn-top"><span class="ptn-n">+</span><b>Ajouter un autre partenaire</b></summary><form method="post" class="ptn-body"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="add">'
      . '<div class="ptn-row"><input name="partner" maxlength="80" autocomplete="off" required placeholder="Nom du partenaire" list="ptn-known" aria-label="Nom du partenaire"><input name="contact" maxlength="190" autocomplete="off" inputmode="email" placeholder="WhatsApp ou e-mail (facultatif)" aria-label="WhatsApp ou e-mail">'
      . '<label class="ptn-lg"><span>Langue de son lien</span><select name="lang"><option value="fr">Français</option><option value="ar">العربية</option><option value="en">English</option><option value="es">Español</option></select></label>'
      . '<label class="ptn-lg"><span>Son lien s\'ouvre</span><select name="mode"><option value="now">Tout de suite, en même temps</option><option value="queue">À son tour, après les autres</option></select></label></div>'
      . '<datalist id="ptn-known">' . implode('', array_map(fn($k) => '<option value="' . h($k['n']) . '">', ptn_known())) . '</datalist>'
      . '<button class="sv-btn ptn-go ptn-big">Ajouter et créer son lien</button></form></details>';
    shell($u, 'resa', 'Sous-traiter', $head($ok ? 'Mission acceptée' : ($many ? 'Liens prêts à envoyer' : 'Lien prêt à envoyer')) . $acc . $tip . '<div class="ptn-list">' . $html . $addf . '</div>'
      . '<form method="post" class="ptn-wd" data-c="' . h($ok ? 'Retirer cette mission ? Le partenaire sera prévenu par e-mail.' : 'Retirer la proposition ? ' . ($many ? 'Les liens n\'afficheront plus rien.' : 'Le lien n\'affichera plus rien.')) . '"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="withdraw"><button class="sv-btn ghost">Retirer la proposition</button></form>'
      . $js(['cards' => $cards, 'known' => $ok ? [] : ptn_known()]));
}
