<?php
declare(strict_types=1);
/* Calendrier de l'administration : TOUTES les réservations payées (trajets, chauffeur privé, check-in, check-out, excursions, externes)
   en jour / semaine / mois, avec la même fiche que l'application (assets/svcal.js). Filtres par service, chauffeur et gestionnaire dans assets/admcal.js.
   Droits décidés ICI, côté serveur : les montants ne sortent que pour la direction (propriétaire, gestionnaire), l'e-mail du client que pour le propriétaire.
   Les liens iCal et la synchronisation ont déménagé dans /synchronisation (notify.php : calendars_page). */

function admcal_money(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager'], true); }
/** Attribuer un chauffeur (ou, pour un check-in / check-out, un gestionnaire de logements) : direction seulement, même logique et mêmes avis que dans l'application. */
function admcal_can_assign(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager'], true); }
function admcal_assign_api(array $u): never {
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in) || !csrf_ok((string)($in['csrf'] ?? ''))) json_out(['error' => 'csrf'], 403);
    if (!admcal_can_assign($u)) json_out(['error' => 'Votre rôle ne permet pas d\'attribuer.'], 403);
    $ev = (string)($in['ev'] ?? ''); $who = (string)($in['who'] ?? '');
    if (!preg_match('/^(SV-[A-Z0-9]{7})(-out|-back|-co)?$/', $ev, $m)) json_out(['error' => 'Événement inconnu.'], 400);
    $b = booking_get($m[1]); if (!$b) json_out(['error' => 'Réservation introuvable.'], 404);
    $d = json_decode((string)$b['details'], true) ?: [];
    $day = str_ends_with($ev, '-back') ? (string)($d['rdate'] ?? $b['starts_on']) : (str_ends_with($ev, '-co') ? (string)$b['ends_on'] : (string)$b['starts_on']);
    $old = (string)(q('SELECT who FROM cal_assign WHERE ev=?', [$ev])->fetch()['who'] ?? '');
    $as = ['username' => (string)$u['username'], 'name' => (string)($u['name'] ?? ''), 'role' => 'boss', 'level' => 'edit', 'cals' => 'tr,ex,ac'];
    if (array_key_exists('gain', $in) && function_exists('bank_plan_set') && function_exists('bank_allowed') && bank_allowed($u) && $who !== '' && ($ge = bank_plan_set($ev, (string)$in['gain'], (string)$u['username']))) json_out(['error' => $ge], 400);   // el importe lo fija solo quien ve los gains (owner)
    [$ok, $r] = tc_assign($as, $ev, $who);
    if (!$ok) json_out(['error' => $r], 400);
    if ($r !== $old) {   // avis au nouveau chauffeur, et à l'ancien s'il est retiré (comme dans l'application)
        $sv = array_values(array_filter(app_services($day), fn($x) => $x['id'] === $ev)); $x = $sv[0] ?? null;
        if ($x) {
            if ($r !== '' && ($dr = app_driver_user($r))) app_notify((int)$dr['id'], 'assign', app_t('assign', app_lang_of($dr), ($x['time'] !== '' ? $x['time'] . ' ' : '') . ($x['from'] ?? $x['label'] ?? '')), app_summary($x), $ev, 'asg:' . $ev . ':' . $dr['id'] . ':' . time(), tc_label($as));
            if ($old !== '' && ($dr = app_driver_user($old))) app_notify((int)$dr['id'], 'unassign', app_t('unassign', app_lang_of($dr), app_summary($x)), '', $ev, 'uas:' . $ev . ':' . $dr['id'] . ':' . time(), tc_label($as));
        }
        if (function_exists('app_rev_bump')) app_rev_bump();
    }
    $col = $r !== '' ? (tc_colors([$r])[$r] ?? '') : '';
    json_out(['ok' => true, 'who' => $r, 'whoc' => $col]);
}
/** D'où vient un séjour saisi depuis le calendrier (liste fermée, jamais de texte libre). */
const ADMCAL_ORIGINS = ['airbnb' => 'Airbnb', 'booking' => 'Booking.com', 'tel' => 'Téléphone', 'wa' => 'WhatsApp', 'direct' => 'Sur place', 'autre' => 'Autre'];
/** Tâche en plus (trajet ou excursion / attraction) saisie depuis le calendrier : réservation externe (DCR) + chauffeur attribué et prévenu + gain prévu au registre.
    Direction seulement (propriétaire, gestionnaire) ; le gain, comme partout, ne se fixe que par le propriétaire. Les lieux viennent toujours du catalogue ou de Google. */
function admcal_add_api(array $u): never {
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in) || !csrf_ok((string)($in['csrf'] ?? ''))) json_out(['error' => 'csrf'], 403);
    if (!admcal_can_assign($u)) json_out(['error' => 'Votre rôle ne permet pas d\'ajouter une tâche.'], 403);
    $k = (string)($in['kind'] ?? ''); if (!in_array($k, ['transfer', 'exc', 'acc'], true)) json_out(['error' => 'Choisissez un trajet, une excursion ou un logement.'], 400);
    if ($k === 'acc') {   // séjour réservé ailleurs (Airbnb, Booking, téléphone…) : ni chauffeur ni gain ; les nuits se ferment sur le site et dans l'iCal exporté
        $pair = explode('|', is_string($in['acc'] ?? null) ? $in['acc'] : '', 2);
        $o = is_string($in['origin'] ?? null) ? $in['origin'] : ''; if (!isset(ADMCAL_ORIGINS[$o])) json_out(['error' => 'Indiquez par où la réservation est arrivée.'], 400);
        $row = ['kind' => 'acc', 'item' => $pair[0], 'unit' => $pair[1] ?? '', 'name' => $in['name'] ?? '', 'date' => $in['date'] ?? '', 'end' => $in['end'] ?? '', 'time' => $in['time'] ?? '', 'pax' => $in['pax'] ?? 2, 'note' => $in['note'] ?? '', 'src' => ADMCAL_ORIGINS[$o]];
        foreach (['name', 'date', 'end', 'time', 'note'] as $f) if (!is_string($row[$f])) $row[$f] = '';
        try { $ref = dcr_create($row, $u); } catch (BookingError $e) { json_out(['error' => $e->getMessage()], 400); }
        $b = booking_get($ref);
        audit('tache_extra', $u, 'booking', $ref, 'Séjour ajouté depuis le calendrier (' . $row['src'] . '), dates fermées.');
        json_out(['ok' => true, 'ref' => $ref, 'date' => (string)$b['starts_on'], 'warn' => '']);
    }
    $who = dcr_clean((string)($in['who'] ?? ''), 80);
    if ($who === '' || !in_array($who, array_column(tc_drivers(), 'name'), true)) json_out(['error' => 'Choisissez le chauffeur.'], 400);
    $gainRaw = trim((string)($in['gain'] ?? '')); $gain = null; $canGain = function_exists('bank_allowed') && bank_allowed($u) && function_exists('bank_plan_set');
    if ($gainRaw !== '' && !$canGain) json_out(['error' => 'Seul le propriétaire fixe le gain du chauffeur.'], 403);
    if ($canGain) {
        if ($gainRaw === '') json_out(['error' => 'Indiquez le gain du chauffeur pour cette tâche.'], 400);
        $gain = bank_amount_in($gainRaw); if ($gain === null || $gain < 0) json_out(['error' => 'Gain invalide.'], 400);
    }
    $in['kind'] = $k; $in['src'] = 'Calendrier';
    try { $ref = dcr_create($in, $u); } catch (BookingError $e) { json_out(['error' => $e->getMessage()], 400); }
    $b = booking_get($ref); $d = json_decode((string)($b['details'] ?? ''), true) ?: [];
    $evs = dcr_events($ref, $k, ($d['trip'] ?? '') === 'ret'); $warn = '';
    if (!dcr_assign($ref, $who, $u)) $warn = 'Le chauffeur n\'a pas pu être attribué : faites-le depuis la fiche.';
    elseif ($canGain) foreach ($evs as $ev) if ($ge = bank_plan_set($ev, (string)($gain / 100), (string)$u['username'])) $warn = $ge;
    audit('tache_extra', $u, 'booking', $ref, 'Tâche ajoutée depuis le calendrier, chauffeur ' . $who . ($canGain ? ', gain ' . money((int)$gain, 'MAD') . ' par trajet' : '') . '.');
    json_out(['ok' => true, 'ref' => $ref, 'date' => (string)$b['starts_on'], 'warn' => $warn]);
}
/** Appartements proposés dans « Ajouter une tâche › Logement ». */
function admcal_units(): array {
    $o = [];
    foreach (doc_all()['acc'] as $r) foreach ($r['units'] ?? [] as $x) if (($x['id'] ?? '') !== '') $o[] = ['v' => $r['id'] . '|' . $x['id'], 'n' => trim((string)($r['name'] ?? $r['id']) . ' · ' . (string)($x['n'] ?? ''), ' ·')];
    return $o;
}
/** Occupation des logements entre deux dates : TOUTES les nuits fermées de chaque appartement, quelle que soit l'origine
    (réservation du site, réservation externe, blocage à la main, Airbnb, Booking, autre plateforme). C'est le même calendrier `cal`
    que lisent le site public, l'iCal exporté, « Prix & saisons » et « Contenu › Calendriers » : une seule source, affichée partout.
    Ni nom de client ni montant ; la note d'un blocage ne sort que pour qui voit déjà les notes des réservations. */
function admcal_occ(array $u, string $from, string $to): array {
    $ok = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1;
    if (!$ok($from)) $from = today_ma();
    if (!$ok($to) || $to < $from || $to > ics_add_days($from, 62)) $to = ics_add_days($from, 62);
    $end = ics_add_days($to, 1); $notes = sup_allows($u, 'resa'); $all = doc_all(); $units = []; $blocks = [];
    foreach ($all['acc'] as $r) foreach ($r['units'] ?? [] as $i => $x) {
        $k = $r['id'] . '--' . ($x['id'] ?? ('u' . ($i + 1)));
        $units[] = ['k' => $k, 'n' => trim((string)($r['name'] ?? $r['id']) . ' · ' . (string)($x['n'] ?? ''), ' ·')];
        foreach (((array)$all['cal'])[$k]['blocks'] ?? [] as $b) {
            if (empty($b['a']) || empty($b['b']) || $b['a'] >= $end || $b['b'] <= $from) continue;
            $src = (string)($b['src'] ?? ''); $o = ['k' => $k, 'a' => (string)$b['a'], 'b' => (string)$b['b'], 's' => $src === 'site' ? (empty($b['x']) ? 'site' : 'ext') : (in_array($src, ['airbnb', 'booking', 'autre', 'manuel'], true) ? $src : 'autre')];
            if ($src === 'site') { $o['ref'] = (string)($b['t'] ?? ''); if (!empty($b['x'])) $o['o'] = (string)$b['x']; }
            elseif ($src === 'manuel' && $notes && ($b['t'] ?? '') !== '') $o['t'] = (string)$b['t'];
            $blocks[] = $o;
        }
    }
    return ['from' => $from, 'to' => $to, 'units' => $units, 'blocks' => $blocks];
}
function admcal_route(array $u, string $path): never {
    ensure_booking_schema(); ensure_tc_schema(); dgm_schema();
    cal_ext_tag_once();
    if ($path === '/calendriers/occ.json') {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') json_out(['error' => 'méthode'], 405);
        header('Cache-Control: no-store');
        json_out(admcal_occ($u, is_string($_GET['from'] ?? null) ? $_GET['from'] : '', is_string($_GET['to'] ?? null) ? $_GET['to'] : ''));
    }
    if ($path === '/calendriers/cal.json') {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') json_out(['error' => 'méthode'], 405);
        header('Cache-Control: no-store');
        $ev = dgm_cal_events(is_string($_GET['from'] ?? null) ? $_GET['from'] : '', is_string($_GET['to'] ?? null) ? $_GET['to'] : '', admcal_money($u));
        if (($u['role'] ?? '') !== 'owner') foreach ($ev as &$e) unset($e['email']);
        unset($e);
        /* compte de soutien limité à cette section, sans « Réservations et clients » : le planning, mais ni téléphone ni note interne */
        if (!sup_allows($u, 'resa')) foreach ($ev as &$e) unset($e['phone'], $e['note']);
        unset($e);
        if (function_exists('bank_allowed') && bank_allowed($u)) { foreach ($ev as &$e) if (!in_array($e['kc'] ?? '', ['ci', 'co'], true) && !empty($e['id'])) $e['gain'] = bank_plan_c((string)$e['id']); unset($e); }   // solo el propietario ve los importes
        json_out(['ev' => $ev]);
    }
    if ($path === '/calendriers/ver.json') {   // empreinte de l'état (aucune donnée) : la page se recharge seule dès qu'une réservation, une attribution ou une modification change
        header('Cache-Control: no-store');
        $r = q("SELECT (SELECT COUNT(*) FROM bookings) b1, (SELECT COUNT(*) FROM bookings WHERE status='paid') b3, (SELECT COALESCE(MAX(updated_at),'') FROM bookings) b2, (SELECT COUNT(*) FROM cal_assign) a1, (SELECT COALESCE(MAX(updated_at),'') FROM cal_assign) a2, (SELECT COALESCE(MAX(id),0) FROM mods) m1, (SELECT COUNT(*) FROM mods WHERE status='pending') m2, (SELECT COALESCE(MAX(id),0) FROM bk_log) l1")->fetch();
        json_out(['v' => substr(md5(json_encode(array_values($r ?: [])) . '|' . (string)nt_meta_get('app_rev')), 0, 12)]);   // app_rev : attributions, services, arrivées confirmées, noms et couleurs
    }
    if ($path === '/calendriers/add') { if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_out(['error' => 'méthode'], 405); admcal_add_api($u); }
    if ($path === '/calendriers/assign') { if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_out(['error' => 'méthode'], 405); admcal_assign_api($u); }
    if ($path === '/calendriers/next.json') {   // jour de la réservation payée la plus proche d'une date : un jour vide ne doit pas ressembler à une panne
        header('Cache-Control: no-store'); $a = is_string($_GET['after'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['after']) ? $_GET['after'] : today_ma();
        $w = "status='paid' AND (" . SV_SQL_REAL . " OR (is_test=1 AND details LIKE '%\"app_demo\":1%'))";
        $nx = q("SELECT MIN(d) m FROM (SELECT starts_on d FROM bookings WHERE $w AND starts_on>=? UNION ALL SELECT ends_on d FROM bookings WHERE kind='acc' AND $w AND ends_on>=?) t", [$a, $a])->fetch()['m'] ?? null;
        $pv = q("SELECT MAX(d) m FROM (SELECT starts_on d FROM bookings WHERE $w AND starts_on<? UNION ALL SELECT ends_on d FROM bookings WHERE kind='acc' AND $w AND ends_on<?) t", [$a, $a])->fetch()['m'] ?? null;
        json_out(['next' => $nx ?: null, 'prev' => $pv ?: null]);
    }
    if ($path !== '/calendriers') { http_response_code(404); shell($u, 'cal', 'Introuvable', '<h1>Introuvable</h1>'); }
    $drivers = array_map(fn($d) => ['name' => $d['name'], 'color' => $d['color']], tc_drivers());
    $mgr = [];
    foreach (q("SELECT * FROM cal_users WHERE active=1 AND role IN ('stays','tours') ORDER BY name, username")->fetchAll() as $c)
        $mgr[] = ['name' => tc_label($c), 'role' => $c['role'], 'scope' => tc_scope($c)];
    $stays = array_map(fn($r) => trim((string)$r['name']) !== '' ? trim((string)$r['name']) : (string)$r['username'], q("SELECT name,username FROM cal_users WHERE active=1 AND role='stays' ORDER BY name, username")->fetchAll());
    $boot = ['today' => today_ma(), 'lang' => 'fr', 'assign' => admcal_can_assign($u), 'gain' => function_exists('bank_allowed') && bank_allowed($u), 'csrf' => csrf(), 'stays' => $stays, 'drivers' => $drivers, 'mgr' => $mgr, 'essai' => essai_env(),
        'resa' => sup_allows($u, 'resa') && rcp_page($u, '/reservations'), 'add' => admcal_can_assign($u), 'exc' => array_values(array_map(fn($e) => ['id' => (string)$e['id'], 'n' => (string)($e['n'] ?? $e['id'])], doc_all()['exc'])), 'accs' => admcal_can_assign($u) ? admcal_units() : [], 'block' => can_edit($u), 'origins' => ADMCAL_ORIGINS, 'mods' => function_exists('dgm_role_view') && dgm_role_view($u), 'sync' => sup_allows($u, 'calendriers')];
    $v = fn(string $f) => av($f);
    shell($u, 'cal', 'Calendrier',
        '<link rel="stylesheet" href="/assets/svcal.css?v=' . $v('svcal.css') . '"><link rel="stylesheet" href="/assets/admcal.css?v=' . $v('admcal.css') . '"><link rel="stylesheet" href="/assets/dcr.css?v=' . $v('dcr.css') . '"><link rel="stylesheet" href="/assets/admplan.css?v=' . $v('admplan.css') . '">'
        . '<div class="cdr"><header class="cdr-top"><h1>Calendrier</h1><div class="cdr-mode" id="cdr-mode" role="tablist"><button type="button" role="tab" data-mode="plan" aria-selected="true">Planning</button><button type="button" role="tab" data-mode="agenda" aria-selected="false">Agenda</button></div>' . (admcal_can_assign($u) ? '<button type="button" class="cdr-add" id="cdr-add">+ Ajouter une tâche</button>' : '') . '<a class="cdr-sync" href="/synchronisation">Synchronisation <span aria-hidden="true">→</span></a></header>'
        . '<div class="cdr-tools" id="cdr-tools"></div><div class="apl" id="cdr-plan"></div><div id="cdr-cal" data-today="' . h(today_ma()) . '"></div></div>'
        . '<script id="cdrd" type="application/json">' . json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>'
        . '<script defer src="/assets/svcal.js?v=' . $v('svcal.js') . '"></script><script src="/assets/loc.js?v=' . $v('loc.js') . '"></script><script defer src="/assets/dcr.js?v=' . $v('dcr.js') . '"></script><script defer src="/assets/admplan.js?v=' . $v('admplan.js') . '"></script><script defer src="/assets/admcal.js?v=' . $v('admcal.js') . '"></script>');
}
