<?php
declare(strict_types=1);
/* « Aujourd'hui » : la journée en trois colonnes, à faire, en cours, terminés (choix de Mohamed, 30-déc : colonnes A, lignes et fiches en photo D, barre noire A).
   Trajets, excursions, arrivées et départs, voitures louées et ménages du jour. Une touche ouvre la fiche : le chauffeur, l'étape, ce qui reste à payer.
   Ouvert au propriétaire, au gestionnaire et au rôle « gestion » ; vérifié ici, jamais seulement dans le menu. Attribuer passe par svc_api(), la même porte que la fiche de réservation. */

function day_role(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager', 'gestion'], true); }

/** Photo d'un service, la même que sur le site ; '' si aucune. */
function svc_photo(string $kind, string $item = '', string $unit = '', bool $air = false): string {
    static $all = null; $all ??= doc_all();
    if ($kind === 'exc') foreach ($all['exc'] ?? [] as $e) if (($e['id'] ?? '') === $item) return cl_photo((string)($e['ph'][0] ?? ''));
    if ($kind === 'acc') foreach ($all['acc'] ?? [] as $a) if (($a['id'] ?? '') === $item) {
        foreach ($a['units'] ?? [] as $x) if (($x['id'] ?? '') === $unit && !empty($x['ph'][0])) return cl_photo((string)$x['ph'][0]);
        return cl_photo((string)($a['cover'] ?? ''));
    }
    if ($kind === 'transfer') return cl_photo($air ? 'accueil-chauffeur-v2' : 'chauffeur-prive-v2');
    if ($kind === 'chauf') return cl_photo('chauffeur-prive-v2');
    if ($kind === 'rent') return rent_photo($item);
    return '';
}
/** Photo de la catégorie de voiture : premier modèle, comme sur le site. */
function rent_photo(string $cat): string {
    $m = ['eco' => 'sandero', 'com' => 'clio', 'suv' => 'duster', 'fam' => 'jogger', 'van' => 'staria'][$cat] ?? '';
    return $m !== '' ? 'https://saborvoyage.com/img/voitures/' . $m . '.webp' : '';
}
function bk_photo(array $b): string {
    $d = is_array($b['d'] ?? null) ? $b['d'] : (json_decode((string)($b['details'] ?? ''), true) ?: []);
    return svc_photo((string)$b['kind'], (string)$b['item_id'], (string)($b['unit_id'] ?? ''), ($d['tkind'] ?? '') === 'air');
}
/** Vignette : la photo, ou la couleur du service quand il n'y en a pas. */
function ph_i(string $url): string { return '<i class="ph"' . ($url !== '' ? ' style="background-image:url(\'' . h($url) . '\')"' : '') . '></i>'; }

/** Tout ce qui se passe ce jour-là : lignes prêtes à afficher, triées par heure. */
function day_rows(string $day): array {
    ensure_tc_schema(); ensure_app_schema(); ensure_clean_schema(); ensure_task_schema();
    $sv = app_services($day); $mk = task_marks(array_column($sv, 'id')); $o = []; $bk = [];
    $refs = array_values(array_unique(array_column($sv, 'ref')));
    foreach (array_chunk($refs, 300) as $ch) foreach (q('SELECT ref,kind,item_id,unit_id,details FROM bookings WHERE ref IN (' . implode(',', array_fill(0, count($ch), '?')) . ')', $ch)->fetchAll() as $r) $bk[$r['ref']] = $r;
    $step = ['manifest' => 0, 'odo_start' => 0, 'docs' => 1, 'road' => 1, 'odo_end' => 2, 'car' => 2, 'close' => 3];
    foreach ($sv as $s) {
        $acc = $s['cal'] === 'ac'; $co = str_ends_with((string)$s['id'], '-co');
        $line = $acc ? ($co ? 'Départ' : 'Arrivée') . ' · ' . $s['label'] : (trim((string)($s['from'] ?? '')) !== '' ? $s['from'] . ' → ' . ($s['to'] ?? '') : (string)$s['label']);
        $st = (string)$s['state']; $o[] = ['id' => (string)$s['id'], 'ref' => (string)$s['ref'], 't' => (string)$s['time'], 'n' => (string)$s['client'], 'w' => $line, 'k' => preg_replace('/[^a-z]/', '', (string)($s['kc'] ?? '')), 'pax' => (int)($s['pax'] ?? 0),
            'who' => trim((string)($s['who'] ?? '')), 'need' => !$acc && trim((string)($s['who'] ?? '')) === '' && $st !== 'done', 'pick' => $st !== 'done', 's' => $st, 'e' => $step[$mk[$s['id']]['stage'] ?? 'road'] ?? 1,
            'steps' => ['Préparation', 'En route', 'Arrivé', 'Clôture'], 'late' => !empty($s['late']), 'end' => $st === 'done' && !empty($s['ended_at']) ? cl_hm((string)$s['ended_at']) : '', 'rest' => str_replace(',00', '', (string)($s['rest'] ?? '')), 'phone' => (string)($s['phone'] ?? ''),
            'note' => (string)($s['note'] ?? ''), 'map' => (string)($s['map'] ?? ''), 'flight' => (string)($s['flight'] ?? ''), 'ph' => isset($bk[$s['ref']]) ? bk_photo($bk[$s['ref']]) : '', 'mins' => $s['mins'], 'drv' => !$acc, 'th' => ($s['end_how'] ?? '') === 'third', 'can' => !$acc && $st === 'todo'];
    }
    /* Voitures louées : remise des clés et retour. Pas d'étape suivie par l'application : terminé quand la réservation l'est. */
    foreach (q("SELECT * FROM bookings WHERE kind='rent' AND status='paid' AND " . SV_SQL_REAL . ' AND (starts_on=? OR ends_on=?) ORDER BY id', [$day, $day])->fetchAll() as $b) {
        $th = third_of((string)$b['ref']) !== [];
        $d = json_decode((string)$b['details'], true) ?: []; $rest = balance_c($b);
        foreach ([['p', $b['starts_on'], (string)($d['time'] ?? ''), 'Remise des clés'], ['r', $b['ends_on'], (string)($d['rtime'] ?? ''), 'Retour de la voiture']] as [$x, $on, $t, $w]) if ($on === $day)
            $o[] = ['id' => $b['ref'] . '-' . $x, 'ref' => (string)$b['ref'], 't' => $t, 'n' => (string)$b['customer_name'], 'w' => $w . ' · ' . $b['item_label'], 'k' => 'rent', 'pax' => 0, 'who' => '', 'need' => false, 'pick' => false, 's' => !empty($b['done_at']) || $th ? 'done' : 'todo', 'e' => 0, 'steps' => [], 'late' => false,
                'end' => '', 'rest' => $rest > 0 ? rs_mad($rest) : '', 'phone' => (string)$b['phone'], 'note' => (string)$b['note'], 'map' => '', 'flight' => '', 'ph' => rent_photo((string)$b['item_id']), 'mins' => null, 'drv' => false, 'th' => $th, 'can' => !$th && empty($b['done_at'])];
    }
    /* Ménages */
    $apts = cl_apts(); $ppl = cl_people(); $cs = ['out' => 0, 'start' => 1, 'clean' => 2, 'checks' => 3, 'issues' => 3];
    foreach (q("SELECT * FROM cl_task WHERE day=? AND state<>'void' ORDER BY t_from, id", [$day])->fetchAll() as $t) { $a = $apts[$t['apt']] ?? null;
        $o[] = ['id' => 'm' . $t['id'], 'ref' => '', 'task' => (int)$t['id'], 'apt' => (string)$t['apt'], 't' => (string)$t['t_from'], 'n' => $a ? $a['res'] . ' · ' . $a['name'] : (string)$t['apt'], 'w' => 'Ménage', 'k' => 'co', 'pax' => 0, 'who' => (int)$t['uid'] ? cl_who((int)$t['uid'], $ppl) : '', 'uid' => (int)$t['uid'],
            'need' => !(int)$t['uid'] && $t['state'] !== 'done', 'pick' => $t['state'] !== 'done', 's' => (string)$t['state'], 'e' => $cs[$t['stage']] ?? 0, 'steps' => ['Départ des clients', 'Sur place', 'Ménage', 'Contrôles'], 'late' => false, 'end' => $t['state'] === 'done' ? cl_hm((string)$t['end_at']) : '',
            'rest' => '', 'phone' => '', 'note' => '', 'map' => '', 'flight' => '', 'ph' => $a['ph'] ?? '', 'mins' => null, 'drv' => false];
    }
    usort($o, fn($a, $b) => [$a['t'] === '' ? '99' : $a['t'], $a['id']] <=> [$b['t'] === '' ? '99' : $b['t'], $b['id']]);
    return $o;
}
function day_bar(array $r): string { $i = ''; foreach ($r['steps'] as $k => $x) $i .= '<i' . ($k <= $r['e'] ? ' class="x"' : '') . '></i>'; return '<span class="dy-pr" aria-hidden="true">' . $i . '</span>'; }
function day_item(array $r): string {
    $ask = isset($r['task']) ? 'Choisir la personne' : 'Choisir le chauffeur';
    return '<button type="button" class="dy-it k-' . $r['k'] . (!empty($r['ptn']) ? ' ptn' : '') . '" data-o="' . h($r['id']) . '">' . ph_i($r['ph']) . '<span class="dy-tx"><b class="notranslate">' . h($r['n']) . '</b><small>' . ($r['t'] !== '' ? '<strong>' . h($r['t']) . '</strong> ' : '') . h($r['w']) . '</small>'
        . ($r['s'] === 'doing' && $r['steps'] ? '<span class="dy-st">' . day_bar($r) . '<span>' . h($r['steps'][$r['e']]) . '</span></span>' : '') . (!empty($r['ptn']) ? '<small class="ptn-chip ' . $r['ptn'][0] . '">' . $r['ptn'][1] . '</small>' : '') . ($r['s'] === 'done' ? '<small class="dy-ok">' . (!empty($r['th']) ? 'Par un tiers' : ($r['end'] !== '' ? '<span>Terminé à</span> ' . h($r['end']) : 'Terminé')) . '</small>' : '') . '</span>'
        . '<span class="dy-r">' . ($r['need'] ? '<em class="need">' . $ask . '</em>' : ($r['who'] !== '' ? '<em class="notranslate">' . h($r['who']) . '</em>' : '')) . ($r['late'] ? '<em class="late">En retard</em>' : '') . ($r['s'] === 'done' && $r['rest'] !== '' ? '<em class="due">À encaisser</em>' : '') . '</span></button>';
}
/** Fiche ouverte au toucher. Les boutons ne font qu'appeler les pages existantes, qui vérifient le droit. */
function day_card(array $r, array $all, array $drv, array $ppl, bool $dir = false): string {
    $o = '<div class="dy-fh k-' . $r['k'] . '"' . ($r['ph'] !== '' ? ' style="background-image:linear-gradient(#0002,#000b 62%,#000d),url(\'' . h($r['ph']) . '\')"' : '') . '><button type="button" class="dy-x" data-x aria-label="Fermer">' . n3_i('x', 22) . '</button><small>' . h($r['t']) . '</small><h2 class="notranslate">' . h($r['n']) . '</h2><p>' . h($r['w']) . ($r['pax'] ? ' · ' . $r['pax'] . ' pers.' : '') . '</p></div><div class="dy-fb">';
    if ($r['pick'] || (!empty($r['th']) && $dir && $r['drv'] && $r['id'] !== '' && !isset($r['task']) && $r['k'] !== 'rent')) {
        if (!empty($r['th'])) $o .= '<p class="dy-tb">' . THIRD_BACK . '</p>';
        $task = isset($r['task']); $o .= '<div class="dy-pk"><p>' . ($task ? 'Qui fait le ménage ?' : ($r['drv'] ? 'Quel chauffeur ?' : 'Qui s\'en occupe ?')) . '</p><div>'; $any = false;
        if ($task) foreach ($ppl as $p) { $any = true; $o .= '<button type="button" class="notranslate' . ((int)$p['id'] === $r['uid'] ? ' on' : '') . '" data-uid="' . (int)$p['id'] . '" data-task="' . $r['task'] . '">' . h(cl_who((int)$p['id'], $ppl)) . '</button>'; }
        else foreach ($drv as $x) { $any = true; $busy = '';
            foreach ($all as $z) if ($z['id'] !== $r['id'] && $z['who'] === $x['name'] && $z['s'] !== 'done' && preg_match('/^\d\d:\d\d$/', $z['t']) && preg_match('/^\d\d:\d\d$/', $r['t']) && abs((int)substr($z['t'], 0, 2) * 60 + (int)substr($z['t'], 3) - (int)substr($r['t'], 0, 2) * 60 - (int)substr($r['t'], 3)) < 180) { $busy = $z['t']; break; }
            $o .= '<button type="button" class="' . ($x['name'] === $r['who'] ? 'on' : '') . '" data-ev="' . h($r['id']) . '" data-ref="' . h($r['ref']) . '" data-who="' . h($x['name']) . '" data-old="' . h($r['who']) . '"' . (!empty($r['th']) ? ' data-back="1"' : '') . '><b class="notranslate">' . h($x['name']) . '</b>' . ($busy !== '' && $x['name'] !== $r['who'] ? '<small>Déjà pris à ' . h($busy) . '</small>' : '') . '</button>'; }
        if (!$task && $r['who'] !== '') $o .= '<button type="button" class="rm" data-ev="' . h($r['id']) . '" data-ref="' . h($r['ref']) . '" data-who="" data-old="' . h($r['who']) . '">Retirer le chauffeur</button>';
        $o .= ($any ? '' : '<span>' . ($task ? 'Aucun compte Ménage.' : 'Aucun chauffeur enregistré.') . '</span>') . '</div></div>';
    } elseif ($r['who'] !== '') $o .= '<div class="dy-ln"><small>' . (isset($r['task']) ? 'Ménage' : 'Chauffeur') . '</small><b class="notranslate">' . h($r['who']) . '</b></div>';
    if (!empty($r['th'])) $o .= '<div class="dy-ln"><small>Service</small><b>Géré par un tiers</b></div>';
    if ($r['steps'] && empty($r['th'])) { $o .= '<ol class="dy-sl">'; $at = $r['s'] === 'done' ? 9 : ($r['s'] === 'doing' ? $r['e'] : -1); foreach ($r['steps'] as $i => $x) $o .= '<li class="' . ($i < $at ? 'dn' : ($i === $at ? 'cu' : '')) . '">' . h($x) . '</li>'; $o .= '</ol>'; }
    if (isset($r['task'])) return $o . '<div class="dy-ac">' . ($r['s'] === 'done' ? '' : '<button type="button" class="dy-go" data-clean="' . h($r['apt']) . '">C\'est propre</button>') . '<a href="/appartements/fiche?k=' . h(rawurlencode($r['apt'])) . '">Ouvrir l\'appartement</a></div></div>';
    if ($r['flight'] !== '') $o .= '<div class="dy-ln"><small>Vol</small><b class="notranslate">' . h($r['flight']) . '</b></div>';
    $o .= '<div class="dy-ln"><small>Paiement</small>' . ($r['rest'] !== '' ? '<b class="due"><span>Reste à payer</span> ' . h($r['rest']) . '</b>' : '<b>Tout est payé</b>') . '</div>';
    if ($r['note'] !== '') $o .= '<div class="dy-ln"><small>Note</small><span class="notranslate">' . h($r['note']) . '</span></div>';
    $tel = preg_replace('/[^+\d]/', '', $r['phone']);
    return $o . '<div class="dy-ac"><a class="dy-go" href="/reservations/' . h($r['ref']) . '">Ouvrir la réservation</a>' . (strlen((string)$tel) > 6 ? '<a href="tel:' . h($tel) . '">Appeler</a><a href="https://wa.me/' . h(ltrim($tel, '+')) . '" target="_blank" rel="noopener">WhatsApp</a>' : '') . ($r['map'] !== '' ? '<a href="' . h($r['map']) . '" target="_blank" rel="noopener">Itinéraire</a>' : '') . '</div>' . ($dir ? day_third($r) : '') . '</div>';
}
/** « Gérée par un tiers » : direction et gestion. Rien à payer : une touche. Sinon, comment elle a été encaissée. */
function day_third(array $r): string {
    if (!empty($r['th'])) return '<div class="dy-th"><button type="button" data-th="undo" data-ref="' . h($r['ref']) . '">Remettre à faire</button></div>';
    if (empty($r['can'])) return '';
    if ($r['rest'] === '') return '<div class="dy-th"><button type="button" data-th="set" data-how="" data-ref="' . h($r['ref']) . '">Déjà gérée par un tiers</button></div>';
    $o = '<div class="dy-th"><button type="button" data-ask aria-expanded="false">Déjà gérée par un tiers</button><div class="dy-pk" hidden><p>Comment a-t-elle été encaissée ?</p><div>';
    foreach (THIRD_HOW as $k => $l) $o .= '<button type="button" data-th="set" data-how="' . $k . '" data-ref="' . h($r['ref']) . '">' . h($l) . '</button>';
    return $o . '</div></div></div>';
}
function day_page(array $u): never {
    if (!day_role($u)) { http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Votre compte n\'a pas accès à cette section.</p>'); }
    ensure_booking_schema();
    if (($u['role'] ?? '') !== 'gestion') { try { invoices_sweep(5); } catch (Throwable $e) {} }   // comme l'ancien accueil : une facture restée en route part ici
    $tm = ($_GET['j'] ?? '') === 'demain'; $t0 = today_ma(); $day = $tm ? ics_add_days($t0, 1) : $t0; $rows = day_rows($day);
    if (function_exists('ptn_marks') && ptn_role($u)) { $pm = ptn_marks(array_column($rows, 'ref')); foreach ($rows as &$r0) if ($r0['ref'] !== '' && isset($pm[$r0['ref']]) && $pm[$r0['ref']]['st'] !== 'no') $r0['ptn'] = ptn_label($pm[$r0['ref']]); unset($r0); }   // déléguée à un partenaire : direction uniquement
    $drv = array_values(array_filter(tc_drivers(), fn($x) => empty($x['legacy']))); $ppl = cl_people();
    static $J = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $chk = 0; try { $chk = (int)q('SELECT COUNT(*) c FROM bookings WHERE ' . SV_SQL_REAL . ' AND ' . RS_CHECK_SQL)->fetch()['c']; } catch (Throwable $e) {}
    $by = ['todo' => [], 'doing' => [], 'done' => []]; foreach ($rows as $r) $by[$r['s']][] = $r;
    $cols = ['todo' => 'À faire', 'doing' => 'En cours', 'done' => 'Terminés']; $cnt = $col = $tpl = '';
    foreach ($cols as $s => $n) {
        $cnt .= '<button type="button" class="c-' . $s . '" data-flt="' . $s . '" aria-pressed="false"><b>' . count($by[$s]) . '</b><span>' . $n . '</span></button>';
        $col .= '<section class="dy-c c-' . $s . '"><h2><i></i>' . $n . '<span>' . count($by[$s]) . '</span></h2>' . (implode('', array_map('day_item', $by[$s])) ?: '<p class="dy-no">Rien pour le moment.</p>') . '</section>';
    }
    foreach ($rows as $r) $tpl .= '<template data-f="' . h($r['id']) . '">' . day_card($r, $rows, $drv, $ppl, third_role($u)) . '</template>';
    shell($u, 'today', 'Aujourd\'hui', '<link rel="stylesheet" href="/assets/day.css?v=' . av('day.css') . '"><div class="dy" data-csrf="' . h(csrf()) . '"><header class="dy-h"><h1>' . h(ucfirst($J[(int)date('w', strtotime($day))]) . ' ' . fr_day($day, false)) . '</h1><nav class="v3-seg" aria-label="Jour"><a href="/aujourdhui"' . ($tm ? '' : ' class="on" aria-current="page"') . '>Aujourd\'hui</a><a href="/aujourdhui?j=demain"' . ($tm ? ' class="on" aria-current="page"' : '') . '>Demain</a></nav></header>'
        . ($chk ? '<a class="dy-al" href="/reservations?s=check"><b>' . $chk . '</b> <span>' . ($chk > 1 ? 'réservations à vérifier' : 'réservation à vérifier') . '</span></a>' : '')
        . '<div class="dy-n">' . $cnt . '</div><div class="dy-3">' . $col . '</div>' . $tpl . '</div><script src="/assets/day.js?v=' . av('day.js') . '"></script>');
}
