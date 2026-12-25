<?php
declare(strict_types=1);
/* Calendrier de l'administration : TOUTES les réservations payées (trajets, chauffeur privé, check-in, check-out, excursions, externes)
   en jour / semaine / mois, avec la même fiche que l'application (assets/svcal.js). Filtres par service, chauffeur et gestionnaire dans assets/admcal.js.
   Droits décidés ICI, côté serveur : les montants ne sortent que pour la direction (propriétaire, gestionnaire), l'e-mail du client que pour le propriétaire.
   Les liens iCal et la synchronisation ont déménagé dans /synchronisation (notify.php : calendars_page). */

function admcal_money(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager'], true); }
function admcal_route(array $u, string $path): never {
    ensure_booking_schema(); ensure_tc_schema(); dgm_schema();
    if ($path === '/calendriers/cal.json') {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') json_out(['error' => 'méthode'], 405);
        header('Cache-Control: no-store');
        $ev = dgm_cal_events(is_string($_GET['from'] ?? null) ? $_GET['from'] : '', is_string($_GET['to'] ?? null) ? $_GET['to'] : '', admcal_money($u));
        if (($u['role'] ?? '') !== 'owner') foreach ($ev as &$e) unset($e['email']);
        unset($e);
        /* compte de soutien limité à cette section, sans « Réservations et clients » : le planning, mais ni téléphone ni note interne */
        if (!sup_allows($u, 'resa')) foreach ($ev as &$e) unset($e['phone'], $e['note']);
        unset($e); json_out(['ev' => $ev]);
    }
    if ($path === '/calendriers/ver.json') {   // empreinte de l'état (aucune donnée) : la page se recharge seule dès qu'une réservation, une attribution ou une modification change
        header('Cache-Control: no-store');
        $r = q("SELECT (SELECT COUNT(*) FROM bookings) b1, (SELECT COALESCE(MAX(updated_at),'') FROM bookings) b2, (SELECT COUNT(*) FROM cal_assign) a1, (SELECT COALESCE(MAX(updated_at),'') FROM cal_assign) a2, (SELECT COALESCE(MAX(id),0) FROM mods) m1, (SELECT COUNT(*) FROM mods WHERE status='pending') m2, (SELECT COALESCE(MAX(id),0) FROM bk_log) l1")->fetch();
        json_out(['v' => substr(md5(json_encode(array_values($r ?: []))), 0, 12)]);
    }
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
    $boot = ['today' => today_ma(), 'lang' => 'fr', 'drivers' => $drivers, 'mgr' => $mgr, 'essai' => essai_env(),
        'resa' => sup_allows($u, 'resa') && rcp_page($u, '/reservations'), 'mods' => function_exists('dgm_role_view') && dgm_role_view($u), 'sync' => sup_allows($u, 'calendriers')];
    $v = fn(string $f) => av($f);
    shell($u, 'cal', 'Calendrier',
        '<link rel="stylesheet" href="/assets/svcal.css?v=' . $v('svcal.css') . '"><link rel="stylesheet" href="/assets/admcal.css?v=' . $v('admcal.css') . '">'
        . '<div class="cdr"><header class="cdr-top"><h1>Calendrier</h1><a class="cdr-sync" href="/synchronisation">Synchronisation <span aria-hidden="true">→</span></a></header>'
        . '<div class="cdr-tools" id="cdr-tools"></div><div id="cdr-cal" data-today="' . h(today_ma()) . '"></div></div>'
        . '<script id="cdrd" type="application/json">' . json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>'
        . '<script defer src="/assets/svcal.js?v=' . $v('svcal.js') . '"></script><script defer src="/assets/admcal.js?v=' . $v('admcal.js') . '"></script>');
}
