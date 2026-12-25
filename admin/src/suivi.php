<?php
declare(strict_types=1);
/* Suivi des services (propriétaire et gestionnaire uniquement, section '#dir' de support.php) :
   ce que chaque chauffeur a envoyé (manifeste, compteur, frais, pourboire) et la validation. Rien ne se supprime.
   Même fiche que dans l'application : assets/svtask.js. Les règles sont dans task.php. */
function suivi_ok(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager'], true); }
function suivi_route(array $u, string $path, string $method): never {
    if (!suivi_ok($u)) { http_response_code(403); page('Accès refusé', '<main class="pn"><p>Cette page est réservée à la direction.</p></main>'); }
    ensure_task_schema();
    if ($path === '/suivi/photo') { header('Referrer-Policy: no-referrer'); $f = app_file_get((int)($_GET['id'] ?? 0)); app_file_audit($u, $f); app_file_send($f); }
    if ($path === '/suivi/api') {
        try {
            if ($method === 'GET') {
                $t = task_get((string)($_GET['ev'] ?? '')); if (!$t) json_out(['error' => 'notfound'], 404);
            } else {
                $in = json_decode((string)file_get_contents('php://input'), true);
                if (!is_array($in) || !csrf_ok((string)($in['csrf'] ?? ''))) json_out(['error' => 'csrf'], 403);
                if (!can_edit($u)) json_out(['error' => 'forbidden'], 403);
                $t = task_review(['id' => (int)$u['id'], 'name' => (string)($u['name'] ?? $u['username']), 'username' => (string)$u['username']], (string)($in['ev'] ?? ''), (string)($in['act'] ?? ''), (string)($in['text'] ?? ''), (array)($in['f'] ?? []));
            }
            json_out(['task' => ['level' => 'full'] + task_view($t, 'full') + ($t['status'] === 'sent' && function_exists('bank_task_field') ? ['field' => bank_task_field($t)] : [])]);
        } catch (TaskError $e) { json_out(['error' => $e->getMessage()], $e->http); }
    }
    if ($path !== '/suivi') { http_response_code(404); page('Introuvable', '<main class="pn"><p>Page introuvable.</p></main>'); }
    if ($method === 'POST' && $path === '/suivi' && isset($_POST['docs_couple'])) {   // interrupteur : question « couple » + acte de mariage
        if (!csrf_ok((string)($_POST['csrf'] ?? '')) || !can_edit($u)) { http_response_code(403); exit('Forbidden'); }
        $on = $_POST['docs_couple'] === '1'; nt_meta_set('docs_couple', $on ? '1' : '0'); audit('docs_couple', $u, 'config', '', $on ? 'on' : 'off'); header('Location: /suivi'); exit;
    }
    $dc = task_docs_couple(); $dform = can_edit($u) ? '<form method="post" action="/suivi" class="sui-dc"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="docs_couple" value="' . ($dc ? '0' : '1') . '"><span>Check-in : demander aussi si les clients sont en couple et l’acte de mariage — <b>' . ($dc ? 'activé' : 'désactivé') . '</b></span> <button type="submit">' . ($dc ? 'Désactiver' : 'Activer') . '</button></form>' : '';
    $n = task_counts(); $st = isset($n[$_GET['s'] ?? '']) ? (string)$_GET['s'] : 'sent';
    $tabs = ''; foreach (['sent' => 'À valider', 'back' => 'Renvoyés', 'run' => 'En cours', 'ok' => 'Validés'] as $k => $l)
        $tabs .= '<a href="/suivi?s=' . $k . '"' . ($k === $st ? ' class="on" aria-current="page"' : '') . '>' . $l . ($n[$k] && $k !== 'ok' ? ' <i>' . $n[$k] . '</i>' : '') . '</a>';
    $empty = ['sent' => 'Rien à valider.', 'back' => 'Aucun service renvoyé.', 'run' => 'Aucun service en cours.', 'ok' => 'Aucun service validé pour le moment.'][$st];
    $boot = ['tasks' => task_list($st, 120), 'csrf' => csrf(), 'edit' => can_edit($u), 'empty' => $empty];
    shell($u, 'suivi', 'Suivi des services', '<link rel="stylesheet" href="/assets/svcal.css?v=' . av('svcal.css') . '"><link rel="stylesheet" href="/assets/svtask.css?v=' . av('svtask.css') . '">'
        . '<style>.sui{max-width:860px}.sui h1{margin:0 0 4px}.sui-s{color:#6F6A5E;margin:0 0 18px}.sui-t{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:16px}.sui-t a{padding:9px 15px;border:1px solid #E6E0D3;border-radius:10px;text-decoration:none;color:inherit;font-weight:600;background:#FFFEFB}.sui-t a.on{background:#1C1B18;border-color:#1C1B18;color:#fff}.sui-t i{font-style:normal;background:#A8512D;color:#fff;border-radius:9px;padding:1px 7px;font-size:12px;margin-inline-start:4px}.sui-l{border:1px solid #E6E0D3;border-radius:12px;overflow:hidden;background:#FFFEFB}.sui-l .svt-i:last-child{border-bottom:0}.sui-l p{margin:0;padding:22px;color:#6F6A5E}</style>'
        . '<div class="sui"><h1>Suivi des services</h1><p class="sui-s">Ce que chaque chauffeur a envoyé, étape par étape. Rien ne se supprime.</p><nav class="sui-t" aria-label="État">' . $tabs . '</nav>' . $dform . '<div class="sui-l" id="sui"></div><div id="suih" class="svc"></div></div>'
        . '<script id="suid" type="application/json">' . json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script><script defer src="/assets/svcal.js?v=' . av('svcal.js') . '"></script><script defer src="/assets/svtask.js?v=' . av('svtask.js') . '"></script><script defer src="/assets/suivi.js?v=' . av('suivi.js') . '"></script>');
}
