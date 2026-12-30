<?php
declare(strict_types=1);
/* Attribuer un chauffeur depuis la fiche d'une réservation (internes et externes, c'est la même table) : un bouton par trajet,
   la liste des chauffeurs avec un avertissement s'il a déjà un service à cette heure, un tap pour confirmer.
   Un seul serveur pour tout : svc_assign() (teamcal.php), la même que le calendrier, l'application et la création d'une réservation externe.
   Droits décidés ici : direction seulement (propriétaire, gestionnaire), comme dans le calendrier. */

/** Les services d'une réservation qu'on peut confier à un chauffeur : [identifiant, libellé, jour, heure]. */
function svc_legs(array $b): array {
    $d = json_decode((string)$b['details'], true) ?: []; $ref = (string)$b['ref'];
    if ($b['kind'] === 'exc') return [[$ref, 'Excursion', (string)$b['starts_on'], (string)($d['time'] ?? '')]];
    if (!in_array($b['kind'], ['transfer', 'chauf'], true)) return [];
    $o = [[$ref . '-out', ($d['trip'] ?? '') === 'ret' ? 'Aller' : 'Trajet', (string)($d['date'] ?? $b['starts_on']), (string)($d['time'] ?? '')]];
    if (($d['trip'] ?? '') === 'ret') $o[] = [$ref . '-back', 'Retour', (string)($d['rdate'] ?? $b['starts_on']), (string)($d['rtime'] ?? '')];
    return $o;
}

/** Bloc « Chauffeur » de la fiche : [html]. Vide si rien à attribuer ou rôle sans droit. */
function svc_block(array $u, array $b): string {
    if (!admcal_can_assign($u) || $b['status'] !== 'paid') return '';
    $legs = svc_legs($b); if (!$legs) return '';
    ensure_tc_schema(); $drv = array_values(array_filter(tc_drivers(), fn($x) => empty($x['legacy'])));
    $cur = []; foreach (q('SELECT ev,who FROM cal_assign WHERE ev IN (' . implode(',', array_fill(0, count($legs), '?')) . ')', array_column($legs, 0))->fetchAll() as $r) $cur[$r['ev']] = (string)$r['who'];
    $ptn = function_exists('ptn_active') ? ptn_active((string)$b['ref']) : null;
    $h = '<section class="rs-card svc-as" data-ref="' . h((string)$b['ref']) . '" data-csrf="' . h(csrf()) . '"><h2>Chauffeur</h2>';
    if ($ptn) $h .= '<p class="rs-note warn">Ce trajet est ' . ($ptn['status'] === 'accepted' ? 'cédé à <b>' . h($ptn['partner'] !== '' ? $ptn['partner'] : 'un partenaire') . '</b>' : 'proposé à un partenaire') . '. Attribuer un chauffeur maison reste possible, mais pensez à retirer la sous-traitance.</p>';
    foreach ($legs as [$ev, $lbl, $day, $tm]) {
        $w = $cur[$ev] ?? '';
        $h .= '<div class="svc-leg"><div><b>' . h($lbl) . '</b><small>' . h(rs_d($day) . ($tm !== '' ? ' · ' . $tm : '')) . '</small></div>'
          . '<button type="button" class="sv-btn' . ($w === '' ? '' : ' ghost') . '" data-ev="' . h($ev) . '">' . ($w === '' ? 'Attribuer un chauffeur' : h($w) . ' · changer') . '</button>'
          . '<ul class="svc-pick" hidden>';
        foreach ($drv as $x) {
            $busy = svc_busy($x['name'], $ev, $day, $tm);
            $h .= '<li><button type="button" data-who="' . h($x['name']) . '"' . ($x['name'] === $w ? ' class="cur"' : '') . '><i style="background:' . h((string)($x['color'] ?? '#555')) . '"></i>' . h($x['name'])
              . ($busy ? '<em>déjà un service' . ($busy[0]['time'] !== '' ? ' à ' . h($busy[0]['time']) : '') . '</em>' : '') . '</button></li>';
        }
        if ($w !== '') $h .= '<li><button type="button" data-who="" class="rm">Retirer le chauffeur</button></li>';
        $h .= '</ul></div>';
    }
    return $h . '<p class="svc-m rs-sub" role="status"></p></section>' . svc_js();
}
function svc_js(): string {
    return '<style>.svc-leg{display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center;justify-content:space-between;padding:10px 0;border-top:1px solid var(--line)}.svc-leg small{display:block;color:#777}.svc-pick{flex-basis:100%;list-style:none;margin:0;padding:0;display:grid;gap:6px}.svc-pick[hidden]{display:none}.svc-pick button{width:100%;min-height:48px;display:flex;align-items:center;gap:10px;border:1px solid var(--line);border-radius:3px;background:#fff;font:inherit;padding:0 14px;text-align:left}.svc-pick button.cur{border-color:#B5532F}.svc-pick i{width:12px;height:12px;border-radius:50%}.svc-pick em{margin-left:auto;font-style:normal;font-size:13px;color:#B5532F}</style>'
      . '<script>(function(){document.querySelectorAll(".svc-as").forEach(function(s){var m=s.querySelector(".svc-m");s.addEventListener("click",function(e){var t=e.target.closest("button");if(!t)return;var l=t.closest(".svc-leg");if(t.dataset.ev){var u=l.querySelector(".svc-pick");u.hidden=!u.hidden;return}if(t.dataset.who===undefined)return;'
      . 'var ev=l.querySelector("button[data-ev]").dataset.ev;m.textContent="…";fetch("/reservations/"+s.dataset.ref+"/chauffeur",{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json"},body:JSON.stringify({csrf:s.dataset.csrf,ev:ev,who:t.dataset.who})}).then(function(r){return r.json()}).then(function(j){if(j.ok)location.reload();else m.textContent=j.error||"Erreur"}).catch(function(){m.textContent="Erreur réseau"})})})})()</script>';
}
/** POST /reservations/<ref>/chauffeur : JSON {csrf, ev, who}. */
function svc_api(array $u, string $ref): never {
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in) || !csrf_ok((string)($in['csrf'] ?? ''))) json_out(['error' => 'Session expirée : rechargez la page.'], 403);
    if (!admcal_can_assign($u)) json_out(['error' => 'Votre rôle ne permet pas d\'attribuer.'], 403);
    $ev = (string)($in['ev'] ?? ''); if (!preg_match('/^' . preg_quote($ref, '/') . '(-out|-back)?$/', $ev)) json_out(['error' => 'Service inconnu.'], 400);
    $as = ['username' => (string)$u['username'], 'name' => (string)($u['name'] ?? ''), 'role' => 'boss', 'level' => 'edit', 'cals' => 'tr,ex,ac'];
    [$ok, $r] = svc_assign($as, $ev, (string)($in['who'] ?? ''));
    $ok ? json_out(['ok' => true, 'who' => $r]) : json_out(['error' => $r], 400);
}
