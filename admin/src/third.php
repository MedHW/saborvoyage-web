<?php
declare(strict_types=1);
/* « Gérée par un tiers » (30-déc, demande de Mohamed) : le service a été assuré hors de la maison. Il quitte « À faire », ne demande plus de chauffeur,
   et on note comment il a été encaissé. Ouvert au propriétaire, au gestionnaire et au rôle « gestion » (choix de Mohamed, 30-déc), vérifié ici ; les autres encaissements restent fermés à la gestion.
   L'argent ne compte qu'une fois : espèces, carte et virement passent par booking_collect() ; « third » (le tiers garde l'argent) solde la réservation
   sans rien ajouter à nos comptes ni émettre de facture. La facture de solde attend THIRD_WAIT minutes : jusque-là, l'annulation remet tout en place. */

const THIRD_WAIT = 30;
const THIRD_HOW = ['cash' => 'Espèces', 'card' => 'Carte (TPE)', 'transfer' => 'Virement', 'third' => 'Le tiers garde l\'argent', 'none' => 'Pas encore encaissée'];
const THIRD_BACK = 'Gérée par un tiers. Si vous choisissez un chauffeur, elle revient à votre équipe et l\'encaissement noté est annulé.';
function third_role(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager', 'gestion'], true); }
function third_schema(): void {
    static $ok = false; if ($ok) return; $ok = true;
    db()->exec("CREATE TABLE IF NOT EXISTS svc_third (ev VARCHAR(64) NOT NULL PRIMARY KEY, ref VARCHAR(12) NOT NULL, how VARCHAR(10) NOT NULL DEFAULT '', took INT NOT NULL DEFAULT 0, drv VARCHAR(80) NOT NULL DEFAULT '', by_name VARCHAR(80) NOT NULL DEFAULT '', at_ts VARCHAR(19) NOT NULL)"
        . (is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''));
}
/** Services confiés à un tiers, parmi ceux demandés : [ev => ligne]. */
function third_map(array $evs): array {
    third_schema(); $o = [];
    foreach (array_chunk(array_values(array_unique($evs)), 400) as $c) foreach (q('SELECT * FROM svc_third WHERE ev IN (' . implode(',', array_fill(0, count($c), '?')) . ')', $c)->fetchAll() as $r) $o[$r['ev']] = $r;
    return $o;
}
function third_of(string $ref): array { third_schema(); return q('SELECT * FROM svc_third WHERE ref=? ORDER BY ev', [$ref])->fetchAll(); }
/** Les services d'une réservation qui peuvent passer chez un tiers. */
function third_legs(array $b): array { return $b['kind'] === 'rent' ? [$b['ref'] . '-p', $b['ref'] . '-r'] : array_column(svc_legs($b), 0); }
/** Un des services de la réservation est déjà en cours ou terminé : l'option « tiers » n'a plus de sens, « Encaisser » reste. */
function third_started(array $b): bool {
    $legs = third_legs($b); if (!$legs) return false; ensure_app_schema();
    return (bool)q('SELECT 1 FROM app_svc WHERE state IN (\'doing\',\'done\') AND ev IN (' . implode(',', array_fill(0, count($legs), '?')) . ') LIMIT 1', $legs)->fetch();
}
function third_as(array $u): array { return ['username' => (string)$u['username'], 'name' => (string)($u['name'] ?? ''), 'role' => 'boss', 'level' => 'edit', 'cals' => 'tr,ex,ac']; }

function third_set(array $u, array $b, string $how): array {
    if (!third_role($u)) return ['err' => 'Votre rôle ne permet pas cette action.'];
    if ($b['status'] !== 'paid') return ['err' => 'Seule une réservation confirmée peut être marquée.'];
    $legs = third_legs($b); if (!$legs) return ['err' => 'Ce type de réservation ne peut pas être confié à un tiers.'];
    $ref = (string)$b['ref']; third_schema(); ensure_collect_columns(); ensure_tc_schema(); ensure_app_schema(); ptn_schema();
    if (third_of($ref)) return ['err' => 'Cette réservation est déjà gérée par un tiers.'];
    $in = implode(',', array_fill(0, count($legs), '?')); $st = [];
    foreach (q("SELECT ev,state FROM app_svc WHERE ev IN ($in)", $legs)->fetchAll() as $r) $st[$r['ev']] = $r['state'];
    $started = in_array('doing', $st, true) || count(array_filter($legs, fn($e) => ($st[$e] ?? '') === 'done')) > 0;
    if ($started) {   // un service déjà commencé ou fait ne passe pas chez un tiers ; mais son encaissement se note quand même, sans toucher au chauffeur ni au service (31-déc)
        if (!isset(B_COLLECT[$how])) return ['err' => in_array('doing', $st, true) ? 'Un chauffeur a déjà commencé ce service : il ne peut plus être confié à un tiers. Pour noter l\'encaissement, utilisez « Encaisser ».' : 'Ce service est déjà terminé : il ne peut plus être confié à un tiers. Pour noter l\'encaissement, utilisez « Encaisser ».'];
        if (($u['role'] ?? '') === 'gestion') return ['err' => 'Un service déjà commencé ou fait ne se note pas ici : demandez à la direction de l\'encaisser.'];   // la gestion n\'a pas les encaissements ordinaires (Mohamed) : seule la porte « tiers » d\'avant lui reste ouverte
        if (balance_c($b) <= 0) return ['err' => 'Rien à encaisser : tout est déjà payé.'];
        $by = mb_substr((string)(($u['name'] ?? '') ?: $u['username']), 0, 80);
        $r = booking_collect($b, $how, ['id' => $u['id'] ?? null, 'username' => (string)$u['username'], 'name' => $by], 'service déjà commencé ou fait');
        return isset($r['ok']) ? ['ok' => $r['ok'] . ' Le chauffeur et le service restent inchangés.'] : $r;
    }
    $rest = balance_c($b); if ($rest <= 0) $how = ''; elseif (!isset(THIRD_HOW[$how])) return ['err' => 'Choisissez comment elle a été encaissée.'];
    $by = mb_substr((string)(($u['name'] ?? '') ?: $u['username']), 0, 80); $now = now_utc(); $old = [];
    foreach (q('SELECT ev,who FROM cal_assign WHERE ev IN (' . implode(',', array_fill(0, count($legs), '?')) . ')', $legs)->fetchAll() as $r) $old[$r['ev']] = (string)$r['who'];
    db()->beginTransaction();
    try {
        foreach ($legs as $e) q('INSERT INTO svc_third (ev,ref,how,took,drv,by_name,at_ts) VALUES (?,?,?,?,?,?,?)', [$e, $ref, $how, in_array($how, ['cash', 'card', 'transfer', 'third'], true) ? 1 : 0, $old[$e] ?? '', $by, $now]);
        if ($how === 'third') {
            if (!q("UPDATE bookings SET balance_paid_at=?, balance_how='third', balance_by=?, updated_at=? WHERE id=? AND status='paid' AND balance_paid_at IS NULL AND paid_c<total_c", [$now, $by, $now, $b['id']])->rowCount()) throw new RuntimeException('solde');
        } elseif (isset(B_COLLECT[$how])) {
            $r = booking_collect($b, $how, ['id' => $u['id'] ?? null, 'username' => (string)$u['username'], 'name' => $by], 'service géré par un tiers', false);
            if (isset($r['err'])) throw new RuntimeException('solde');
        }
        audit('tiers', $u, 'booking', $ref, $how === '' ? 'Déjà payée' : THIRD_HOW[$how] . ($rest > 0 && $how !== 'none' ? ' · ' . money($rest, (string)($b['currency'] ?: 'MAD')) : ''));
        db()->commit();
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); return ['err' => 'La réservation vient de changer. Rechargez la page.']; }
    foreach ($old as $e => $w) if ($w !== '') { try { svc_assign(third_as($u), (string)$e, ''); } catch (Throwable $x) {} }   // le chauffeur est libéré et prévenu
    if (function_exists('app_rev_bump')) app_rev_bump();
    return ['ok' => 'Gérée par un tiers.'];
}
/** Retour en arrière : le service revient « à faire », le chauffeur aussi ; l'encaissement est défait tant qu'aucune facture de solde n'est partie. */
function third_undo(array $u, array $b, string $skip = ''): array {
    if (!third_role($u)) return ['err' => 'Votre rôle ne permet pas cette action.'];
    $ref = (string)$b['ref']; $rows = third_of($ref); if (!$rows) return ['err' => 'Cette réservation n\'est pas gérée par un tiers.'];
    ensure_collect_columns(); ensure_bureau_schema(); $kept = false; $r = $rows[0];
    db()->beginTransaction();
    try {
        if (!q('DELETE FROM svc_third WHERE ref=?', [$ref])->rowCount()) throw new RuntimeException('déjà');
        if ((int)$r['took']) $kept = !q("UPDATE bookings SET balance_paid_at=NULL, balance_how=NULL, balance_by=NULL, updated_at=? WHERE id=? AND balance_paid_at=? AND balance_how=? AND NOT EXISTS (SELECT 1 FROM invoices i WHERE i.booking_id=bookings.id AND i.type='FA' AND i.stage='balance')",
            [now_utc(), $b['id'], $r['at_ts'], $r['how']])->rowCount();
        audit('tiers_annule', $u, 'booking', $ref, $kept ? 'L\'encaissement reste : sa facture est déjà émise' : 'Service remis à faire');
        db()->commit();
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); return ['err' => 'La réservation vient de changer. Rechargez la page.']; }
    if ($b['status'] === 'paid') foreach ($rows as $x) if ($x['drv'] !== '' && $x['ev'] !== $skip) { try { svc_assign(third_as($u), (string)$x['ev'], (string)$x['drv']); } catch (Throwable $e) {} }
    if (function_exists('app_rev_bump')) app_rev_bump();
    return ['ok' => $kept ? 'Remis à faire. L\'encaissement reste : sa facture est déjà émise.' : 'Remis à faire.'];
}
/** Choisir un chauffeur pour un service géré par un tiers : il revient d'abord à l'équipe (demandé explicitement par la fiche, « back »). null, ou le message d'erreur. */
function third_back(array $u, string $ev): ?string {
    if (!third_map([$ev])) return null;
    $b = booking_get(substr($ev, 0, 10)); if (!$b) return 'Réservation introuvable.';
    $r = third_undo($u, $b, $ev); return isset($r['ok']) ? null : (string)$r['err'];
}
/** POST /reservations/<ref>/tiers : do = set | undo. Réponse JSON pour la fiche du jour, retour à la réservation sinon. */
function third_api(array $u, string $ref): never {
    $js = !empty($_POST['j']); $end = function (array $r, int $c) use ($js, $ref): never {
        if ($js) json_out(isset($r['ok']) ? $r : ['error' => $r['err']], $c);
        if ($c === 403) { http_response_code(403); exit('Accès refusé'); }
        rs_flash($r['ok'] ?? null, $r['err'] ?? null); header('Location: /reservations/' . $ref, true, 303); exit;
    };
    if (!third_role($u)) $end(['err' => 'Votre rôle ne permet pas cette action.'], 403);
    if (!csrf_ok($_POST['csrf'] ?? null)) $end(['err' => 'Session expirée : rechargez la page.'], 403);
    ensure_booking_schema(); $b = booking_get($ref); if (!$b) $end(['err' => 'Réservation introuvable.'], 404);
    $do = (string)($_POST['do'] ?? ''); $r = $do === 'set' ? third_set($u, $b, (string)($_POST['how'] ?? '')) : ($do === 'undo' ? third_undo($u, $b) : ['err' => 'Action inconnue.']);
    $end($r, isset($r['ok']) ? 200 : 409);
}
/** Rappel dans la fiche de la réservation, avec le retour en arrière. */
function third_block(array $u, array $b): string {
    $r = third_of((string)$b['ref'])[0] ?? null; if (!$r) return '';
    if (function_exists('ptn_role') && ptn_role($u)) return '';   // la direction a le cadre complet (tiers, lien, état, montant) dans ptn_resa_block()
    return '<section class="ptn-st g"><span class="tg ok">Tiers</span><b>Gérée par un tiers</b><p>' . ($r['how'] !== '' ? '<span>' . h(THIRD_HOW[$r['how']] ?? '') . '</span> · ' : '') . h(rs_dt((string)$r['at_ts'])) . '</p>'
        . (third_role($u) ? '<div><form method="post" action="/reservations/' . h($b['ref']) . '/tiers"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="undo"><button class="sv-btn ghost">Remettre à faire</button></form></div>' : '') . '</section>';
}
