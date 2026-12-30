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
    $h = '<section class="rs-card svc-as" id="chauffeur" data-ref="' . h((string)$b['ref']) . '" data-csrf="' . h(csrf()) . '"><h2>Chauffeur</h2>';
    if ($ptn) $h .= '<p class="rs-note warn">Ce trajet est ' . ($ptn['status'] === 'accepted' ? 'cédé à <b>' . h($ptn['partner'] !== '' && function_exists('ptn_role') && ptn_role($u) ? $ptn['partner'] : 'un partenaire') . '</b>' : 'proposé à un partenaire') . '. Attribuer un chauffeur maison reste possible, mais pensez à retirer la sous-traitance.</p>';
    $th = third_map(array_column($legs, 0)); if ($th) $h .= '<p class="rs-note">' . THIRD_BACK . '</p>';
    foreach ($legs as [$ev, $lbl, $day, $tm]) {
        $t3 = isset($th[$ev]);
        $w = $cur[$ev] ?? ''; $open = false;   // la liste ne s'ouvre qu'au toucher (ou en arrivant par « Choisir le chauffeur ») : elle cachait le reste de la fiche
        $h .= '<div class="svc-leg"><div><b>' . h($lbl) . '</b><small>' . h(rs_d($day) . ($tm !== '' ? ' · ' . $tm : '')) . '</small></div>'
          . '<button type="button" class="svc-ch' . ($w === '' ? ' need' : '') . '" data-ev="' . h($ev) . '"' . ($t3 ? ' data-back="1"' : '') . ' aria-expanded="' . ($open ? 'true' : 'false') . '">' . ($w === '' ? '<span>Choisir le chauffeur</span>' : '<span class="notranslate">' . h($w) . '</span>') . '<i aria-hidden="true">' . ($w === '' ? '+' : '···') . '</i></button>'
          . '<ul class="svc-pick"' . ($open ? '' : ' hidden') . '>';
        foreach ($drv as $x) {
            $busy = svc_busy($x['name'], $ev, $day, $tm);
            $h .= '<li><button type="button" data-who="' . h($x['name']) . '"' . ($x['name'] === $w ? ' class="cur" aria-pressed="true"' : '') . '><span class="notranslate">' . h($x['name']) . '</span>'
              . ($busy ? '<em>' . ($busy[0]['time'] !== '' ? 'Déjà pris à ' . h($busy[0]['time']) : 'Déjà un service') . '</em>' : '') . '</button></li>';
        }
        if (!$drv) $h .= '<li>Aucun chauffeur actif.</li>';
        if ($w !== '') $h .= '<li><button type="button" data-who="" class="rm">Retirer le chauffeur</button></li>';
        $h .= '</ul></div>';
    }
    return $h . '<p class="svc-m" role="alert"></p></section>' . svc_js();
}
function svc_js(): string {   // un seul écouteur pour la page ; la réponse a 15 s au plus, puis le bloc est relu : il dit toujours ce qui est vraiment enregistré
    return <<<'JS'
<script>(function(){if(window._svcAs)return;window._svcAs=1;var d=document,tr=function(s){return window.ADM&&ADM.t?ADM.t(s):s};
function relire(s){var c=new AbortController(),t=setTimeout(function(){c.abort()},10000);return fetch(location.href,{credentials:"same-origin",cache:"no-store",signal:c.signal}).then(function(r){if(!r.ok||r.redirected)throw 0;return r.text()}).then(function(h){clearTimeout(t);var n=new DOMParser().parseFromString(h,"text/html").querySelector('.svc-as[data-ref="'+s.dataset.ref+'"]');if(!n)throw 0;s.replaceWith(n);return n})}
if(location.hash==="#chauffeur"){var o=d.querySelector(".svc-as .svc-ch.need"),p=o&&o.closest(".svc-leg").querySelector(".svc-pick");if(p){p.hidden=false;o.setAttribute("aria-expanded","true")}}
d.addEventListener("click",function(e){var t=e.target.closest&&e.target.closest(".svc-as button"),s=t&&t.closest(".svc-as");if(!s||s.classList.contains("w"))return;var l=t.closest(".svc-leg"),c=l&&l.querySelector(".svc-ch"),m=s.querySelector(".svc-m");if(!c)return;
if(t===c){var u=l.querySelector(".svc-pick");u.hidden=!u.hidden;c.setAttribute("aria-expanded",String(!u.hidden));return}
if(t.dataset.who===undefined)return;m.textContent="";s.classList.add("w");var who=t.dataset.who,back=!!c.dataset.back,ab=new AbortController(),tm=setTimeout(function(){ab.abort()},15000);
fetch("/reservations/"+s.dataset.ref+"/chauffeur",{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json"},body:JSON.stringify({csrf:s.dataset.csrf,ev:c.dataset.ev,who:who,back:back?1:0}),signal:ab.signal}).then(function(r){return r.json()}).then(function(j){clearTimeout(tm);
if(!j.ok){s.classList.remove("w");m.textContent=tr(j.error||"Erreur");return}if(back){location.reload();return}
c.querySelector("span").textContent=who||tr("Choisir le chauffeur");c.classList.toggle("need",!who);return relire(s).catch(function(){location.reload()})
}).catch(function(){clearTimeout(tm);relire(s).then(function(n){n.querySelector(".svc-m").textContent=tr("Réponse trop lente. Voici ce qui est enregistré.")}).catch(function(){s.classList.remove("w");m.textContent=tr("Pas de réseau. Réessayez.")})})})})()</script>
JS;
}
/** POST /reservations/<ref>/chauffeur : JSON {csrf, ev, who}. */
function svc_api(array $u, string $ref): never {
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in) || !csrf_ok((string)($in['csrf'] ?? ''))) json_out(['error' => 'Session expirée : rechargez la page.'], 403);
    if (!admcal_can_assign($u)) json_out(['error' => 'Votre rôle ne permet pas d\'attribuer.'], 403);
    session_write_close();   // l'attente d'un avis ne bloque plus les autres pages de la même personne
    $ev = (string)($in['ev'] ?? ''); if (!preg_match('/^' . preg_quote($ref, '/') . '(-out|-back)?$/', $ev)) json_out(['error' => 'Service inconnu.'], 400);
    $as = ['username' => (string)$u['username'], 'name' => (string)($u['name'] ?? ''), 'role' => 'boss', 'level' => 'edit', 'cals' => 'tr,ex,ac'];
    if (!empty($in['back']) && in_array((string)($in['who'] ?? ''), tc_people(), true) && ($e = third_back($u, $ev))) json_out(['error' => $e], 409);
    [$ok, $r] = svc_assign($as, $ev, (string)($in['who'] ?? ''));
    $ok ? json_out(['ok' => true, 'who' => $r]) : json_out(['error' => $r], 400);
}
