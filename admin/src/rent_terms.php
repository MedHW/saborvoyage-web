<?php
declare(strict_types=1);
/* Conditions de location de voitures et contrat du client.
   Une seule source : ce fichier. Le site les lit par /api/rent/terms, le contrat PDF les imprime, et la réservation garde la version EXACTE
   que le client a acceptée (doc « rent/t-<version>-<langue> »), avec la date et l'adresse IP : changer un texte ou un réglage ne change jamais un contrat déjà signé.
   Français, anglais, espagnol et arabe ; les autres langues lisent l'anglais, comme les conditions générales. Le français fait foi. */

function rent_terms_lang(string $l): string { return in_array($l, ['fr', 'en', 'es', 'ar'], true) ? $l : 'en'; }
/** Valeurs insérées dans le texte : elles viennent des réglages de l'admin (/location). */
function rent_terms_vars(array $c): array {
    return ['{age}' => (string)$c['min_age'], '{lic}' => (string)$c['lic_years'], '{grace}' => (string)$c['grace_min'], '{wait}' => (string)$c['wait_min'], '{rep}' => (string)$c['report_h'],
        '{guar}' => (string)$c['guar'], '{fee}' => (string)$c['fine_fee'], '{cancel}' => (string)RENT_CANCEL_DAYS, '{seats}' => (string)$c['max_seats']];
}
/** Articles : [titre, [paragraphes]]. */
function rent_terms(string $lang, ?array $conf = null): array {
    $c = $conf ?? rent_conf(); $l = rent_terms_lang($lang); $T = RENT_TERMS[$l]; $v = rent_terms_vars($c); $o = [];
    foreach ($T as $a) { $ps = [];
        foreach ($a[1] as $p) {
            if (is_array($p)) { [$k, $p] = $p; if (empty($c[$k])) continue; }   // paragraphe présent seulement si le réglage est actif
            $ps[] = strtr($p, $v);
        }
        if ($ps) $o[] = [$a[0], $ps];
    }
    return $o;
}
/** Version : empreinte du texte français avec ses valeurs. */
function rent_terms_v(?array $conf = null): string { return substr(hash('sha256', json_encode(rent_terms('fr', $conf), JSON_UNESCAPED_UNICODE)), 0, 16); }
function rent_terms_public(string $lang): array {
    $l = rent_terms_lang($lang);
    return ['lang' => $l, 'v' => rent_terms_v(), 'note' => RENT_TERMS_NOTE[$l], 'a' => rent_terms($l)];
}
/** Le client accepte : la version affichée doit être celle en vigueur. Renvoie ce que la réservation conserve. */
function rent_terms_accept(array $in, string $lang): array {
    if (empty($in['rent_ok'])) throw new BookingError('Cochez la case des conditions de location pour continuer.', 422, ['code' => 'terms']);
    $v = rent_terms_v(); if (!hash_equals($v, (string)($in['terms'] ?? ''))) throw new BookingError('Les conditions de location viennent de changer. Rechargez la page pour les relire.', 409, ['code' => 'terms']);
    $l = rent_terms_lang($lang);
    foreach (array_unique([$l, 'fr', rent_contract_lang($lang)]) as $x) if (!doc_get('rent', "t-$v-$x")) doc_put('rent', "t-$v-$x", ['a' => rent_terms($x), 'at' => now_utc()], 'site');
    return ['terms_v' => $v, 'terms_lang' => $l, 'terms_at' => now_utc()];
}

/* ---------- Contrat PDF ---------- */
/** Les lettres du PDF couvrent le français, l'anglais et l'espagnol. L'arabe reçoit la version française, qui fait foi ; les autres langues, l'anglaise. */
function rent_contract_lang(string $l): string { return ['fr' => 'fr', 'es' => 'es', 'ar' => 'fr'][$l] ?? 'en'; }
function rent_contract_url(array $b): string { return admin_base() . '/api/booking/' . $b['ref'] . '/contrat.pdf?k=' . book_k((string)$b['ref']); }
function rent_contract_label(string $l): string {
    return ['fr' => 'Mon contrat de location', 'en' => 'My rental contract', 'es' => 'Mi contrato de alquiler', 'ar' => 'عقد التأجير', 'de' => 'Mein Mietvertrag', 'ru' => 'Мой договор аренды', 'zh' => '我的租车合同', 'ja' => 'レンタル契約書', 'ko' => '렌트 계약서'][$l] ?? 'My rental contract';
}
function rent_contract_name(array $b): string { return 'SaborVoyage-' . $b['ref'] . '.pdf'; }
function rent_contract_attach(array $b): array {
    if (($b['kind'] ?? '') !== 'rent' || empty($b['d']['pick'])) return [];
    try { return [[rent_contract_name($b), 'application/pdf', rent_contract_pdf($b)]]; } catch (Throwable $e) { audit('contrat_erreur', null, 'booking', (string)$b['ref'], mb_substr($e->getMessage(), 0, 300)); return []; }
}
function rent_contract_pdf(array $b): string {
    $d = $b['d']; $l = rent_contract_lang(site_lang((string)$b['lang'])); $W = RENT_CONTRACT_W[$l]; $f = bureau_get('fiscal'); if (trim((string)$f['raison']) === '') $f['raison'] = 'Sabor Voyage';   // un contrat nomme toujours le loueur, même si la société n'est pas encore remplie dans l'admin
    $acc = !empty($d['terms_v']) ? doc_get('rent', 't-' . $d['terms_v'] . '-' . $l) : null; $terms = $acc['a'] ?? rent_terms($l);
    $ink = [30, 26, 22]; $soft = [111, 101, 92]; $line = [226, 217, 204]; $clay = [143, 59, 31]; $X = SvPdf::W; $M = 40;
    $p = new SvPdf(); $p->addPage();
    $p->rect(0, 0, $X, 84, [26, 21, 18], null);
    if ($lg = pdf_logo_jpeg([26, 21, 18])) $p->image($lg['d'], $lg['w'], $lg['h'], $M, 42 - 42 * $lg['h'] / $lg['w'], 84, 84 * $lg['h'] / $lg['w']);
    $p->text($X - $M, 42, $W['title'], 18, true, [255, 255, 255], 'r'); $p->text($X - $M, 60, $b['ref'] . (!empty($b['code']) ? ' · ' . $b['code'] : ''), 10, false, [220, 210, 198], 'r');
    if (b_test($b)) $p->text($X / 2, 520, 'TEST', 60, true, [244, 232, 226], 'c');
    $head = function (float $y, string $t) use ($p, $M, $X, $clay, $line): float { $p->text($M, $y, mb_strtoupper($t), 8.5, true, $clay); $p->line($M, $y + 6, $X - $M, $y + 6, $line); return $y + 21; };
    $half = ($X - 2 * $M - 24) / 2; $x2 = $M + $half + 24;
    /* parties */
    $y = $head(108, $W['parties']); $a = $c = $y;
    $own = trim((string)rent_conf()['lessor']);
    foreach (array_filter([$W['lessor'] . ' : ' . trim($f['raison'] . ' ' . $f['forme']), trim($f['adresse'] . ', ' . $f['ville'] . ' ' . $f['pays'], ', '), $f['rc'] ? 'RC ' . $f['rc'] : '', $f['ice'] ? 'ICE ' . $f['ice'] : '', $f['tel'], $own !== '' ? $W['owner'] . ' : ' . $own : '']) as $i => $t) foreach ($p->wrap((string)$t, $half, 9.5, $i === 0) as $w) { $p->text($M, $a, $w, 9.5, $i === 0, $ink); $a += 12.5; }
    foreach (array_filter([$W['client'] . ' : ' . $b['customer_name'], $b['phone'], $b['email']]) as $i => $t) foreach ($p->wrap((string)$t, $half, 9.5, $i === 0) as $w) { $p->text($x2, $c, $w, 9.5, $i === 0, $ink); $c += 12.5; }
    /* la réservation : les mêmes lignes que le bon */
    $y = $head(max($a, $c) + 14, $W['rental']);
    foreach (voucher_lines($b, $l) as $r) { if ($r[1] === $b['ref']) continue;
        if (empty($d['sim'])) $r[1] = str_replace(rent_w($l, 'similar'), $W['sim0'], (string)$r[1]);   // contrat conclu avant « selon disponibilité » : sa formule d'origine ne change pas
        $p->text($M, $y, (string)$r[0], 9.5, false, $soft); foreach ($p->wrap((string)$r[1], $X - 2 * $M - 150, 9.5, true) as $w) { $p->text($M + 150, $y, $w, 9.5, true, $ink); $y += 14.5; } }
    /* à compléter avec la voiture */
    $y = $head($y + 12, $W['hand']);
    $fs = $W['fields']; if (count($terms) < count(RENT_TERMS[$l])) array_pop($fs);   // garantie : seulement si le contrat en prévoit une
    foreach (array_chunk($fs, 2) as $r) { foreach ($r as $i => $t) { $x = $i ? $x2 : $M; $p->text($x, $y, $t, 9, false, $soft); $lx = $x + $p->width(SvPdf::enc($t), 9) + 6; $p->line($lx, $y + 2, $x + $half, $y + 2, [180, 168, 154]); } $y += 21; }
    $p->rect($M, $y, $X - 2 * $M, 62, null, $line); $p->text($M + 8, $y + 14, $W['state'], 8.5, false, $soft); $y += 78;
    foreach ([$W['s_out'], $W['s_in']] as $i => $t) { $x = $i ? $x2 : $M; $p->text($x, $y, $t, 9, true, $ink); $p->rect($x, $y + 7, $half, 58, null, $line); $p->text($x + 8, $y + 20, $W['s_c'], 8, false, $soft); $p->text($x + $half / 2 + 8, $y + 20, $W['s_a'], 8, false, $soft); $p->line($x + $half / 2, $y + 7, $x + $half / 2, $y + 65, $line); }
    /* conditions, sur deux colonnes */
    $foot = 800; $col = 0; $top = 0.0;
    $page = function () use ($p, $W, $M, $clay, $line, $X, $b, $soft, &$top, &$col) { $p->addPage(); $p->text($M, 46, $W['terms'], 14, true, $clay); $p->text($X - $M, 46, (string)$b['ref'], 9, false, $soft, 'r'); $p->line($M, 56, $X - $M, 56, $line); $top = 76; $col = 0; };
    $page(); $y = $top;
    $need = function (float $h) use (&$y, &$col, &$top, $foot, $page) { if ($y + $h <= $foot) return; if ($col === 0) { $col = 1; $y = $top; } else { $page(); $y = $top; } };
    foreach ($terms as $i => [$t, $ps]) {
        $need(40); foreach ($p->wrap(($i + 1) . '. ' . $t, $half, 9.5, true) as $w) { $p->text($col ? $x2 : $M, $y, $w, 9.5, true, $ink); $y += 12.5; }
        foreach ($ps as $q) { foreach ($p->wrap($q, $half, 8.6) as $w) { $need(11); $p->text($col ? $x2 : $M, $y, $w, 8.6, false, [59, 51, 45]); $y += 10.8; } $y += 3; }
        $y += 7;
    }
    $txt = $acc ? strtr($W['ok'], ['{at}' => ldatetime(substr((string)$d['terms_at'], 0, 10), substr((string)$d['terms_at'], 11, 5), $l) . ' UTC', '{ip}' => (string)$b['ip'], '{v}' => (string)$d['terms_v']]) : $W['no'];
    $ls = $p->wrap($txt, $half - 20, 8.6, true); $need(count($ls) * 11 + 26);
    $x = $col ? $x2 : $M; $p->rect($x, $y, $half, count($ls) * 11 + 16, [245, 241, 234], null); $y += 15; foreach ($ls as $w) { $p->text($x + 10, $y, $w, 8.6, true, $ink); $y += 11; }
    $p->title = $W['title'] . ' ' . $b['ref'];
    return $p->output($p->title);
}
const RENT_CONTRACT_W = [
 'fr' => ['sim0' => 'ou similaire', 'title' => 'Contrat de location de voiture', 'parties' => 'Les parties', 'lessor' => 'Loueur', 'owner' => 'Véhicule fourni par', 'client' => 'Client', 'rental' => 'La location', 'hand' => 'À compléter à la remise des clés',
  'fields' => ['Modèle', 'Immatriculation', 'Kilométrage au départ', 'Kilométrage au retour', 'Carburant au départ', 'Carburant au retour', 'Passeport ou carte n°', 'Permis n°', 'Adresse', 'Date du retour', 'Second conducteur', 'Permis n°', 'Garantie'],
  'state' => 'État du véhicule : rayures, chocs, équipements', 's_out' => 'Départ', 's_in' => 'Retour', 's_c' => 'Client', 's_a' => 'Agence', 'terms' => 'Conditions de location',
  'ok' => 'Conditions lues et acceptées en ligne par le client le {at}, depuis l\'adresse IP {ip}. Version {v}.', 'no' => 'Conditions à lire et à accepter à la remise des clés.'],
 'en' => ['sim0' => 'or similar', 'title' => 'Car rental contract', 'parties' => 'The parties', 'lessor' => 'Rental company', 'owner' => 'Vehicle supplied by', 'client' => 'Client', 'rental' => 'The rental', 'hand' => 'To be completed at key handover',
  'fields' => ['Model', 'Registration', 'Mileage out', 'Mileage in', 'Fuel out', 'Fuel in', 'Passport or ID no.', 'Licence no.', 'Address', 'Return date', 'Second driver', 'Licence no.', 'Security deposit'],
  'state' => 'Vehicle condition: scratches, dents, equipment', 's_out' => 'Pick-up', 's_in' => 'Return', 's_c' => 'Client', 's_a' => 'Agency', 'terms' => 'Rental terms',
  'ok' => 'Terms read and accepted online by the client on {at}, from IP address {ip}. Version {v}.', 'no' => 'Terms to be read and accepted at key handover.'],
 'es' => ['sim0' => 'o similar', 'title' => 'Contrato de alquiler de coche', 'parties' => 'Las partes', 'lessor' => 'Arrendador', 'owner' => 'Vehículo facilitado por', 'client' => 'Cliente', 'rental' => 'El alquiler', 'hand' => 'A completar en la entrega de llaves',
  'fields' => ['Modelo', 'Matrícula', 'Kilómetros a la salida', 'Kilómetros a la vuelta', 'Combustible a la salida', 'Combustible a la vuelta', 'Pasaporte o DNI n.º', 'Permiso n.º', 'Dirección', 'Fecha de devolución', 'Segundo conductor', 'Permiso n.º', 'Garantía'],
  'state' => 'Estado del vehículo: arañazos, golpes, equipamiento', 's_out' => 'Entrega', 's_in' => 'Devolución', 's_c' => 'Cliente', 's_a' => 'Agencia', 'terms' => 'Condiciones de alquiler',
  'ok' => 'Condiciones leídas y aceptadas en línea por el cliente el {at}, desde la dirección IP {ip}. Versión {v}.', 'no' => 'Condiciones por leer y aceptar en la entrega de llaves.'],
];
const RENT_TERMS_NOTE = ['fr' => '', 'en' => 'This translation is provided for information. In case of difference, the French version prevails.', 'es' => 'Traducción facilitada a título informativo. En caso de diferencia, prevalece la versión francesa.', 'ar' => 'هذه الترجمة للعلم فقط. عند الاختلاف، تُعتمد النسخة الفرنسية.'];
const RENT_TERMS = [
'fr' => [
 ['Le contrat', ['Ces conditions s\'appliquent à la location de voitures sans chauffeur. Elles complètent les conditions générales de vente et l\'emportent sur elles en cas de différence.', 'Le contrat réunit la réservation, ces conditions et l\'état du véhicule signé à la remise des clés.']],
 ['Conducteur et documents', ['Le conducteur a au moins {age} ans et un permis de plus de {lic} ans.', 'Il présente les originaux de son permis et de son passeport ou de sa carte d\'identité. Un permis qui n\'est pas écrit en caractères latins est accompagné d\'un permis international.', 'Seules les personnes inscrites au contrat conduisent. Un second conducteur se déclare à la remise et remplit les mêmes conditions.', 'Sans ces documents, la voiture n\'est pas remise et le montant payé reste acquis à l\'agence.']],
 ['Véhicule', ['La réservation porte sur une catégorie, pas sur un modèle précis. Si le modèle présenté n\'est pas disponible, un véhicule équivalent ou supérieur est remis, sans supplément.']],
 ['Prix et durée', ['Le prix vaut par tranche de 24 heures, à partir de l\'heure de départ. Le kilométrage est illimité.', 'Au retour, {grace} minutes de courtoisie sont offertes. Au-delà, une tranche de 24 heures est due. Un retour anticipé ne donne pas lieu à remboursement.']],
 ['Remise et retour', ['La voiture est remise et rendue à l\'aéroport choisi, sans frais. L\'agence attend le client {wait} minutes après l\'heure prévue, ou après l\'atterrissage du vol indiqué. Ensuite, la réservation est considérée comme non honorée et le montant payé reste acquis.', 'L\'état du véhicule est constaté au départ et au retour, avec photos, et signé par les deux parties.', 'Une prolongation se demande avant l\'heure de retour et suppose l\'accord écrit de l\'agence. À défaut, chaque tranche entamée est facturée au tarif du contrat et l\'agence peut signaler le véhicule aux autorités.']],
 ['Carburant et propreté', ['La voiture est rendue avec le même niveau de carburant qu\'au départ. Le manque est facturé au prix de la pompe.', 'Elle est non-fumeur. Un nettoyage exceptionnel est facturé à son coût réel.']],
 ['Garantie', [['guar', 'Une garantie de {guar} € est demandée à la remise des clés. Elle est rendue après le retour, si le véhicule est conforme.']]],
 ['Assurance et franchise', ['L\'assurance tous risques est comprise. En cas de dommage ou de vol, la part du client se limite à la franchise indiquée au contrat, pour chaque sinistre.', 'Toute somme demandée est justifiée par un devis ou une facture et ne dépasse pas le coût réel.']],
 ['Ce que l\'assurance ne couvre pas', ['Sauf accident couvert, restent à la charge du client les dommages aux pneus, aux jantes, aux vitres, aux rétroviseurs, au dessous de caisse et à l\'habitacle, ainsi que la perte des clés ou des papiers.', 'La franchise ne limite plus la part du client en cas de conduite sous alcool ou stupéfiants, de conducteur non inscrit, d\'infraction grave au Code de la route, d\'erreur de carburant, d\'usage interdit, ou sans constat ni plainte.']],
 ['Usages interdits', ['Il est interdit de quitter le territoire marocain, de rouler hors des routes carrossables, de sous-louer ou de prêter la voiture, de transporter des passagers contre paiement, de participer à une course, de remorquer et de dépasser le nombre de places.']],
 ['Accident, panne et vol', ['Le client prévient l\'agence tout de suite, et au plus tard dans les {rep} heures. Il fait établir un constat amiable ou un procès-verbal de police.', 'En cas de vol, il porte plainte immédiatement et remet la copie de la plainte, les clés et les papiers.', 'Aucune réparation n\'est engagée sans l\'accord de l\'agence.']],
 ['Amendes et péages', ['Les amendes, péages et frais de stationnement de la période de location sont à la charge du client, même s\'ils arrivent après le retour. L\'agence communique l\'identité du conducteur aux autorités qui la demandent.', ['fine_fee', 'Le traitement de chaque amende est facturé {fee} MAD.']]],
 ['Modification et annulation', ['Le remboursement est intégral si la demande arrive plus de {cancel} jours avant le départ. Ensuite, ou en cas d\'absence, le montant payé reste acquis à l\'agence.', 'Si l\'agence ne peut pas fournir de voiture, le client choisit entre une solution équivalente et le remboursement intégral.']],
 ['Sièges bébé et effets personnels', [['max_seats', 'Les sièges bébé sont gratuits, {seats} au maximum, sur demande à la réservation. Le client vérifie leur fixation avant de partir.'], 'L\'agence ne répond pas des objets laissés dans la voiture. Ceux qu\'elle retrouve sont tenus à la disposition du client.']],
 ['Données personnelles', ['Les copies du permis et de la pièce d\'identité servent uniquement au contrat, à l\'assurance et aux demandes des autorités. Conformément à la loi n° 09-08, le client peut les consulter, les corriger ou en demander la suppression.']],
 ['Réclamations et droit applicable', ['Le contrat est soumis au droit marocain. À défaut d\'accord amiable, les tribunaux de Marrakech sont compétents. La version française fait foi.']],
],
'en' => [
 ['The contract', ['These terms apply to self-drive car rental. They supplement the general terms of sale and take precedence over them in case of difference.', 'The contract consists of the booking, these terms and the vehicle condition report signed at key handover.']],
 ['Driver and documents', ['The driver is at least {age} years old and has held a licence for more than {lic} years.', 'The driver presents the original licence and passport or identity card. A licence not written in Latin characters must come with an international driving permit.', 'Only the people named in the contract may drive. A second driver is declared at handover and meets the same conditions.', 'Without these documents the car is not handed over and the amount paid is kept by the agency.']],
 ['Vehicle', ['The booking is for a category, not a specific model. If the model shown is unavailable, an equivalent or higher vehicle is supplied at no extra cost.']],
 ['Price and duration', ['The price is per 24-hour period, counted from the pick-up time. Mileage is unlimited.', 'On return, {grace} minutes of grace are allowed. Beyond that, a further 24-hour period is due. Early return gives no refund.']],
 ['Handover and return', ['The car is delivered and returned at the chosen airport, free of charge. The agency waits {wait} minutes after the agreed time, or after the landing of the flight given. After that, the booking counts as a no-show and the amount paid is kept.', 'The condition of the vehicle is recorded at pick-up and on return, with photos, and signed by both parties.', 'An extension must be requested before the return time and needs the agency\'s written agreement. Otherwise each period started is charged at the contract rate and the agency may report the vehicle to the authorities.']],
 ['Fuel and cleanliness', ['The car is returned with the same fuel level as at pick-up. Missing fuel is charged at pump price.', 'Smoking is not allowed. Exceptional cleaning is charged at its actual cost.']],
 ['Security deposit', [['guar', 'A security deposit of €{guar} is requested at key handover. It is given back after the return if the vehicle is in order.']]],
 ['Insurance and excess', ['Comprehensive insurance is included. In case of damage or theft, the client\'s share is limited to the excess stated in the contract, for each incident.', 'Any amount claimed is supported by a quote or an invoice and does not exceed the actual cost.']],
 ['What the insurance does not cover', ['Except in a covered accident, the client pays for damage to tyres, rims, glass, mirrors, underbody and interior, and for lost keys or papers.', 'The excess no longer limits the client\'s share in case of driving under the influence of alcohol or drugs, an unnamed driver, a serious traffic offence, the wrong fuel, a prohibited use, or without an accident or police report.']],
 ['Prohibited uses', ['It is forbidden to leave Morocco, drive off surfaced roads, sublet or lend the car, carry passengers for payment, take part in races, tow, or exceed the number of seats.']],
 ['Accident, breakdown and theft', ['The client informs the agency at once, and within {rep} hours at the latest, and obtains an accident statement or a police report.', 'In case of theft, the client files a police complaint immediately and hands over a copy, the keys and the papers.', 'No repair is undertaken without the agency\'s agreement.']],
 ['Fines and tolls', ['Fines, tolls and parking charges for the rental period are payable by the client, even if they arrive after the return. The agency gives the driver\'s identity to the authorities that request it.', ['fine_fee', 'Handling each fine is charged {fee} MAD.']]],
 ['Changes and cancellation', ['The refund is full if the request arrives more than {cancel} days before pick-up. After that, or in case of no-show, the amount paid is kept by the agency.', 'If the agency cannot supply a car, the client chooses between an equivalent solution and a full refund.']],
 ['Baby seats and belongings', [['max_seats', 'Baby seats are free, {seats} at most, on request when booking. The client checks they are secured before leaving.'], 'The agency is not liable for items left in the car. Those it finds are kept available for the client.']],
 ['Personal data', ['Copies of the licence and identity document are used only for the contract, the insurance and requests from the authorities. Under law no. 09-08, the client may consult them, correct them or ask for their deletion.']],
 ['Claims and governing law', ['The contract is governed by Moroccan law. Failing an amicable settlement, the courts of Marrakech have jurisdiction. The French version prevails.']],
],
'es' => [
 ['El contrato', ['Estas condiciones se aplican al alquiler de coches sin conductor. Completan las condiciones generales de venta y prevalecen sobre ellas en caso de diferencia.', 'El contrato lo forman la reserva, estas condiciones y el estado del vehículo firmado en la entrega de llaves.']],
 ['Conductor y documentos', ['El conductor tiene al menos {age} años y un permiso con más de {lic} años de antigüedad.', 'Presenta los originales de su permiso y de su pasaporte o documento de identidad. Un permiso que no esté escrito en caracteres latinos debe acompañarse de un permiso internacional.', 'Solo conducen las personas inscritas en el contrato. Un segundo conductor se declara en la entrega y cumple las mismas condiciones.', 'Sin estos documentos, el coche no se entrega y el importe pagado queda en poder de la agencia.']],
 ['Vehículo', ['La reserva es de una categoría, no de un modelo concreto. Si el modelo mostrado no está disponible, se entrega un vehículo equivalente o superior, sin suplemento.']],
 ['Precio y duración', ['El precio es por tramo de 24 horas, desde la hora de recogida. Los kilómetros son ilimitados.', 'En la devolución hay {grace} minutos de cortesía. Pasado ese margen, se debe otro tramo de 24 horas. Una devolución anticipada no da derecho a reembolso.']],
 ['Entrega y devolución', ['El coche se entrega y se devuelve en el aeropuerto elegido, sin coste. La agencia espera al cliente {wait} minutos después de la hora prevista, o del aterrizaje del vuelo indicado. Después, la reserva se considera no presentada y el importe pagado no se devuelve.', 'El estado del vehículo se comprueba en la entrega y en la devolución, con fotos, y lo firman ambas partes.', 'Una prórroga se pide antes de la hora de devolución y requiere el acuerdo escrito de la agencia. Sin él, cada tramo empezado se cobra a la tarifa del contrato y la agencia puede dar aviso del vehículo a las autoridades.']],
 ['Combustible y limpieza', ['El coche se devuelve con el mismo nivel de combustible que en la entrega. Lo que falte se cobra a precio de surtidor.', 'No se fuma en el coche. Una limpieza excepcional se cobra a su coste real.']],
 ['Garantía', [['guar', 'En la entrega de llaves se pide una garantía de {guar} €. Se reembolsa tras la devolución, si el vehículo está conforme.']]],
 ['Seguro y franquicia', ['El seguro a todo riesgo está incluido. En caso de daños o robo, la parte del cliente se limita a la franquicia indicada en el contrato, por cada siniestro.', 'Todo importe reclamado se justifica con un presupuesto o una factura y no supera el coste real.']],
 ['Lo que el seguro no cubre', ['Salvo accidente cubierto, corren a cargo del cliente los daños en neumáticos, llantas, lunas, retrovisores, bajos e interior, y la pérdida de las llaves o de los papeles.', 'La franquicia deja de limitar la parte del cliente en caso de conducir bajo los efectos del alcohol o de drogas, conductor no inscrito, infracción grave del código de circulación, error de combustible, uso prohibido, o si falta el parte o la denuncia.']],
 ['Usos prohibidos', ['Está prohibido salir de Marruecos, circular fuera de carreteras transitables, subarrendar o prestar el coche, llevar pasajeros a cambio de dinero, participar en carreras, remolcar y superar el número de plazas.']],
 ['Accidente, avería y robo', ['El cliente avisa a la agencia de inmediato y, como máximo, en {rep} horas. Obtiene un parte amistoso o un atestado policial.', 'En caso de robo, denuncia de inmediato y entrega la copia de la denuncia, las llaves y los papeles.', 'No se hace ninguna reparación sin el acuerdo de la agencia.']],
 ['Multas y peajes', ['Las multas, los peajes y el aparcamiento del periodo de alquiler corren a cargo del cliente, aunque lleguen después de la devolución. La agencia comunica la identidad del conductor a las autoridades que la pidan.', ['fine_fee', 'La gestión de cada multa se cobra a {fee} MAD.']]],
 ['Cambios y cancelación', ['El reembolso es íntegro si la solicitud llega más de {cancel} días antes de la recogida. Después, o si el cliente no se presenta, el importe pagado queda en poder de la agencia.', 'Si la agencia no puede facilitar un coche, el cliente elige entre una solución equivalente y el reembolso íntegro.']],
 ['Asientos de bebé y objetos personales', [['max_seats', 'Los asientos de bebé son gratuitos, {seats} como máximo, y se piden al reservar. El cliente comprueba su sujeción antes de salir.'], 'La agencia no responde de los objetos dejados en el coche. Los que encuentre quedan a disposición del cliente.']],
 ['Datos personales', ['Las copias del permiso y del documento de identidad se usan solo para el contrato, el seguro y las peticiones de las autoridades. Conforme a la ley n.º 09-08, el cliente puede consultarlas, corregirlas o pedir su supresión.']],
 ['Reclamaciones y ley aplicable', ['El contrato se rige por el derecho marroquí. A falta de acuerdo amistoso, son competentes los tribunales de Marrakech. Prevalece la versión francesa.']],
],
'ar' => [
 ['العقد', ['تسري هذه الشروط على تأجير السيارات دون سائق. وهي تكمّل الشروط العامة للبيع وتُقدَّم عليها عند الاختلاف.', 'يتكون العقد من الحجز وهذه الشروط وبيان حالة السيارة الموقَّع عند تسليم المفاتيح.']],
 ['السائق والوثائق', ['لا يقل عمر السائق عن {age} سنة وتتجاوز أقدمية رخصته {lic} سنوات.', 'يقدّم السائق أصل رخصته وأصل جواز سفره أو بطاقة هويته. الرخصة غير المكتوبة بحروف لاتينية تُرفق برخصة دولية.', 'لا يقود إلا الأشخاص المسجلون في العقد. يُصرَّح بالسائق الثاني عند التسليم ويستوفي الشروط نفسها.', 'دون هذه الوثائق لا تُسلَّم السيارة ويبقى المبلغ المدفوع لدى الوكالة.']],
 ['السيارة', ['يشمل الحجز فئة وليس طرازاً محدداً. إذا لم يتوفر الطراز المعروض، تُسلَّم سيارة مماثلة أو أعلى دون زيادة.']],
 ['السعر والمدة', ['السعر لكل 24 ساعة ابتداءً من ساعة الاستلام. الكيلومترات غير محدودة.', 'عند الإرجاع تُمنح مهلة {grace} دقيقة. بعدها تُستحق فترة 24 ساعة إضافية. الإرجاع المبكر لا يخوّل أي استرداد.']],
 ['التسليم والإرجاع', ['تُسلَّم السيارة وتُرجَع في المطار المختار مجاناً. تنتظر الوكالة العميل {wait} دقيقة بعد الموعد المتفق عليه أو بعد هبوط الرحلة المذكورة. بعد ذلك يُعدّ العميل غير حاضر ويبقى المبلغ المدفوع لدى الوكالة.', 'تُعاين حالة السيارة عند التسليم والإرجاع مع صور ويوقّعها الطرفان.', 'يُطلب التمديد قبل موعد الإرجاع ويستلزم موافقة كتابية من الوكالة. وإلا تُحتسب كل فترة بدأت بسعر العقد ويمكن للوكالة إبلاغ السلطات.']],
 ['الوقود والنظافة', ['تُرجَع السيارة بمستوى الوقود نفسه عند التسليم. يُحتسب النقص بسعر المحطة.', 'التدخين ممنوع في السيارة. يُحتسب التنظيف الاستثنائي بتكلفته الفعلية.']],
 ['الضمان', [['guar', 'يُطلب ضمان قدره {guar} يورو عند تسليم المفاتيح، ويُعاد بعد الإرجاع إذا كانت السيارة سليمة.']]],
 ['التأمين ومبلغ التحمّل', ['التأمين الشامل مشمول. في حال الضرر أو السرقة تقتصر حصة العميل على مبلغ التحمّل المذكور في العقد عن كل حادث.', 'كل مبلغ مطلوب يُبرَّر بعرض سعر أو فاتورة ولا يتجاوز التكلفة الفعلية.']],
 ['ما لا يغطيه التأمين', ['ما عدا الحوادث المغطاة، يتحمل العميل أضرار الإطارات والعجلات والزجاج والمرايا وأسفل السيارة والمقصورة، وكذلك فقدان المفاتيح أو الوثائق.', 'لا يحدّ مبلغ التحمّل من حصة العميل في حال القيادة تحت تأثير الكحول أو المخدرات، أو سائق غير مسجل، أو مخالفة جسيمة لقانون السير، أو خطأ في الوقود، أو استعمال ممنوع، أو غياب محضر أو شكاية.']],
 ['الاستعمالات الممنوعة', ['يُمنع مغادرة التراب المغربي، والسير خارج الطرق المعبّدة، وتأجير السيارة من الباطن أو إعارتها، ونقل الركاب بمقابل، والمشاركة في السباقات، والقطر، وتجاوز عدد المقاعد.']],
 ['الحادث والعطب والسرقة', ['يُبلغ العميل الوكالة فوراً وفي أجل أقصاه {rep} ساعة، ويحصل على معاينة ودية أو محضر شرطة.', 'في حال السرقة يقدّم شكاية فوراً ويسلّم نسخة منها والمفاتيح والوثائق.', 'لا يُجرى أي إصلاح دون موافقة الوكالة.']],
 ['المخالفات ورسوم الطريق', ['يتحمل العميل المخالفات ورسوم الطريق ومواقف السيارات عن مدة التأجير، حتى لو وصلت بعد الإرجاع. تبلّغ الوكالة هوية السائق للسلطات التي تطلبها.', ['fine_fee', 'تُحتسب معالجة كل مخالفة بمبلغ {fee} درهم.']]],
 ['التعديل والإلغاء', ['يكون الاسترداد كاملاً إذا وصل الطلب قبل أكثر من {cancel} أيام من الاستلام. بعد ذلك، أو عند عدم الحضور، يبقى المبلغ المدفوع لدى الوكالة.', 'إذا تعذّر على الوكالة توفير سيارة، يختار العميل بين حل مماثل واسترداد كامل.']],
 ['مقاعد الأطفال والأغراض الشخصية', [['max_seats', 'مقاعد الأطفال مجانية، {seats} كحد أقصى، وتُطلب عند الحجز. يتحقق العميل من تثبيتها قبل الانطلاق.'], 'لا تتحمل الوكالة مسؤولية الأغراض المتروكة في السيارة. وما تعثر عليه يبقى رهن إشارة العميل.']],
 ['البيانات الشخصية', ['تُستعمل نسخ الرخصة ووثيقة الهوية فقط للعقد والتأمين وطلبات السلطات. وفقاً للقانون رقم 09-08 يمكن للعميل الاطلاع عليها أو تصحيحها أو طلب حذفها.']],
 ['الشكايات والقانون المطبق', ['يخضع العقد للقانون المغربي. وإذا تعذّر الحل الودي تختص محاكم مراكش. وتُعتمد النسخة الفرنسية.']],
],
];
