<?php
declare(strict_types=1);
/* Admin > Appartements : état de chaque appartement, fiche (équipements, accès, problèmes, ménages) et réglages.
   Réservé à la direction (propriétaire et gestionnaire) : contrôlé ici ET par sup_section_of('/appartements') = '#dir'. */

const CL_STATE_LBL = ['occupied' => 'Occupé', 'clean' => 'À nettoyer', 'ready' => 'Prêt', 'inactive' => 'Inactif'];
function cl_stage_lbl(): array { return ['out' => 'Départ des clients', 'start' => 'Arrivée sur place', 'clean' => 'Ménage', 'checks' => 'Contrôles', 'issues' => 'Problèmes', 'done' => 'Terminé']; }
function cl_fdate(string $d): string { if ($d === '') return ''; $t = strtotime($d); return $t ? date('d/m', $t) : $d; }
function cl_back(string $to, string $msg = ''): never { header('Location: ' . $to . ($msg !== '' ? (str_contains($to, '?') ? '&' : '?') . 'm=' . rawurlencode($msg) : ''), true, 303); exit; }
function cl_css(): string {
    return '<style>.cl-top{display:flex;gap:10px;flex-wrap:wrap;margin:0 0 14px}.cl-top a,.cl-top button{font:600 14px Inter,system-ui,sans-serif;padding:9px 14px;border:1px solid #cbd2d9;border-radius:10px;background:#fff;color:#1b2430;text-decoration:none;cursor:pointer}'
      . '.cl-l a.r{display:flex;align-items:center;gap:14px;padding:10px 12px;border:1px solid #e3e7eb;border-radius:10px;margin:0 0 8px;background:#fff;color:inherit;text-decoration:none}.cl-l img,.cl-l .ph{width:64px;height:48px;border-radius:10px;object-fit:cover;background:#e8ecef;flex:none}'
      . '.cl-l b{display:block}.cl-l small{color:#5b6672}.cl-l .s{margin-inline-start:auto;text-align:end;font-size:13px}.st{display:inline-block;padding:3px 10px;border-radius:99px;font-weight:700;font-size:12px;color:#fff}'
      . '.st-occupied{background:#2f6fb0}.st-clean{background:#c27a12}.st-ready{background:#1f8a5b}.st-inactive{background:#b3261e}'
      . '.cl-g{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:8px;margin:8px 0 14px}.cl-g label{display:flex;gap:8px;align-items:center;padding:9px 11px;border:1px solid #e3e7eb;border-radius:10px;background:#fff;cursor:pointer}'
      . '.cl-card{border:1px solid #e3e7eb;border-radius:10px;padding:14px;margin:0 0 14px;background:#fff}.cl-card h2{margin:0 0 10px;font-size:16px}.cl-row{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:6px 0}.cl-row input,.cl-row select{padding:7px 9px;border:1px solid #cbd2d9;border-radius:10px;font:inherit}'
      . '.cl-m{padding:9px 12px;background:#eef6f1;border:1px solid #bfdccb;border-radius:10px;margin:0 0 12px}.cl-w{width:100%;min-width:0}</style>';
}
function cl_form(string $act, string $extra, string $inner, string $to): string {
    return '<form method="post" action="' . h($to) . '" class="cl-row"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="' . h($act) . '">' . $extra . $inner . '</form>';
}
function cl_people(): array { return q("SELECT id,name,username FROM cal_users WHERE role='clean' AND active=1 ORDER BY name, username")->fetchAll(); }
function cl_who(int $uid, array $ppl): string { foreach ($ppl as $p) if ((int)$p['id'] === $uid) return trim((string)$p['name']) !== '' ? (string)$p['name'] : (string)$p['username']; return $uid ? '—' : 'Non assigné'; }

function clean_route(array $u, string $path, string $method): never {
    if (!cl_dir($u)) { http_response_code(403); page('Accès refusé', '<main class="pn"><p>Cette page est réservée à la direction.</p></main>'); }
    ensure_clean_schema(); ensure_tc_schema();
    $apts = cl_apts(); $ppl = cl_people(); $by = ['id' => (int)$u['id'], 'name' => (string)($u['name'] ?? $u['username']), 'username' => (string)$u['username']];
    $k = (string)($_GET['k'] ?? ($_POST['k'] ?? ''));
    if ($method === 'POST') {
        if (!csrf_ok((string)($_POST['csrf'] ?? ''))) { http_response_code(403); page('Session expirée', '<main class="pn"><p>Session expirée : rechargez la page.</p></main>'); }
        $do = (string)($_POST['do'] ?? '');
        if ($path === '/appartements/fiche' && isset($apts[$k])) {
            if ($do === 'save') {
                $eqs = array_column(cl_cfg()['equipment'], 'k'); $eq = array_values(array_intersect($eqs, array_map('strval', (array)($_POST['eq'] ?? []))));
                $row = [json_encode($eq), mb_substr(trim((string)($_POST['access'] ?? '')), 0, 300), mb_substr(trim((string)($_POST['note'] ?? '')), 0, 400), cl_now(), $by['username']];
                if (q('SELECT 1 FROM cl_apt WHERE apt=?', [$k])->fetch()) q('UPDATE cl_apt SET eq=?, access=?, note=?, updated_at=?, updated_by=? WHERE apt=?', array_merge($row, [$k]));
                else q('INSERT INTO cl_apt (eq,access,note,updated_at,updated_by,apt) VALUES (?,?,?,?,?,?)', array_merge($row, [$k]));
                audit('apt_fiche', $by, 'cl_apt', $k, implode(',', $eq)); app_rev_bump(); cl_back('/appartements/fiche?k=' . rawurlencode($k), 'Fiche enregistrée.');
            }
            if ($do === 'solve') {
                q("UPDATE cl_issue SET solved_at=?, solved_by=? WHERE id=? AND apt=? AND solved_at=''", [cl_now(), $by['username'], (int)($_POST['id'] ?? 0), $k]);
                audit('apt_probleme_resolu', $by, 'cl_issue', $k, (string)(int)($_POST['id'] ?? 0)); app_rev_bump(); cl_back('/appartements/fiche?k=' . rawurlencode($k), 'Problème marqué résolu.');
            }
            if ($do === 'mark_ready' || $do === 'mark_clean' || $do === 'issue') {   // Gestion : un geste (30-déc). L'état reste CALCULÉ par cl_state(), on ajoute seulement ce qui le fait changer.
                $day = today_ma(); $now = cl_now();
                if ($do === 'mark_ready') {
                    q("UPDATE cl_task SET state='done', stage='issues', end_at=? WHERE apt=? AND day=? AND state IN ('todo','doing')", [$now, $k, $day]);
                    if (!q("SELECT 1 FROM cl_task WHERE apt=? AND day=? AND state='done'", [$k, $day])->fetch()) q("INSERT INTO cl_task (apt,day,t_from,t_to,uid,state,stage,end_at,by_user,created_at) VALUES (?,?,?,?,0,'done','issues',?,?,?)", [$k, $day, '', '', $now, $by['username'], $now]);
                    audit('apt_pret', $by, 'cl_task', $k, 'Marqué propre et prêt'); app_rev_bump(); cl_back('/appartements/fiche?k=' . rawurlencode($k), 'Marqué propre et prêt.');
                }
                if ($do === 'mark_clean') {
                    if (!q("SELECT 1 FROM cl_task WHERE apt=? AND day=? AND state IN ('todo','doing')", [$k, $day])->fetch()) cl_task_create($by, $k, $day, '08:00', '20:00', 0);
                    cl_back('/appartements/fiche?k=' . rawurlencode($k), 'Marqué à nettoyer.');
                }
                $n = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 400); if ($n === '') cl_back('/appartements/fiche?k=' . rawurlencode($k), 'Écrivez quelques mots.');
                q('INSERT INTO cl_issue (task_id,apt,kinds,note,block,by_user,created_at) VALUES (0,?,?,?,0,?,?)', [$k, 'other', $n, $by['username'], $now]);
                audit('apt_probleme', $by, 'cl_issue', $k, $n); app_rev_bump(); cl_back('/appartements/fiche?k=' . rawurlencode($k), 'Problème signalé.');
            }
            if ($do === 'block') {
                $n = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 400);
                q('INSERT INTO cl_issue (task_id,apt,kinds,note,block,by_user,created_at) VALUES (0,?,?,?,1,?,?)', [$k, 'other', $n !== '' ? $n : 'Désactivé par la direction', $by['username'], cl_now()]);
                audit('apt_desactive', $by, 'cl_issue', $k); app_rev_bump(); cl_back('/appartements/fiche?k=' . rawurlencode($k), 'Appartement désactivé.');
            }
            if ($do === 'task') {
                $e = cl_task_create($by, $k, (string)($_POST['day'] ?? ''), (string)($_POST['from'] ?? ''), (string)($_POST['to'] ?? ''), (int)($_POST['uid'] ?? 0));
                cl_back('/appartements/fiche?k=' . rawurlencode($k), $e === '' ? 'Ménage créé.' : 'Vérifiez le jour, les heures et la personne.');
            }
        }
        if ($path === '/appartements/tache') {
            $id = (int)($_POST['id'] ?? 0); $t = cl_task_row($id);
            if ($t) {
                if ($do === 'assign') {
                    $uid = (int)($_POST['uid'] ?? 0);
                    if ($uid === 0 || q("SELECT 1 FROM cal_users WHERE id=? AND role='clean' AND active=1", [$uid])->fetch()) { $ch = q("UPDATE cl_task SET uid=? WHERE id=? AND state IN ('todo','doing') AND uid<>?", [$uid, $id, $uid])->rowCount(); if ($ch && $uid) cl_notify_assign($id, $uid); audit('menage_assigne', $by, 'cl_task', (string)$id, (string)$uid); app_rev_bump(); }
                }
                if ($do === 'void') { q("UPDATE cl_task SET state='void' WHERE id=? AND state='todo'", [$id]); audit('menage_annule', $by, 'cl_task', (string)$id); app_rev_bump(); }
            }
            cl_back((string)($_POST['to'] ?? '/appartements') === 'fiche' && isset($apts[$k]) ? '/appartements/fiche?k=' . rawurlencode($k) : '/appartements');
        }
        if ($path === '/appartements/planifier') { $n = cl_plan($by, 7); cl_back('/appartements', $n ? $n . ' ménage(s) proposé(s) pour les 7 prochains jours.' : 'Rien à ajouter : chaque départ a déjà son ménage.'); }
        if ($path === '/appartements/reglages') {
            $out = [];
            foreach (['checks', 'problems', 'equipment'] as $sec) {
                $rows = [];
                foreach ((array)($_POST[$sec] ?? []) as $r) {
                    if (!is_array($r) || !empty($r['del'])) continue;
                    $l = array_map('strval', array_values((array)($r['l'] ?? [])));
                    $key = (string)($r['k'] ?? ''); if ($key === '') $key = 'n' . substr(md5(($l[0] ?? '') . microtime()), 0, 6);
                    $rows[] = ['k' => $key, 'l' => $l, 'block' => $r['block'] ?? 0];
                }
                $new = ['k' => '', 'l' => array_map('strval', array_values((array)($_POST[$sec . '_new'] ?? [])))];
                if (trim((string)($new['l'][0] ?? '')) !== '') { $new['k'] = 'n' . substr(md5($new['l'][0] . microtime()), 0, 6); $new['block'] = !empty($_POST[$sec . '_new_block']) ? 1 : 0; $rows[] = $new; }
                $out[$sec] = cl_clean_list($rows, $sec === 'problems');
            }
            if ($out['checks'] === [] || $out['problems'] === [] || $out['equipment'] === []) cl_back('/appartements/reglages', 'Chaque liste doit garder au moins un élément.');
            nt_meta_set('cl_cfg', json_encode($out, JSON_UNESCAPED_UNICODE)); audit('apt_reglages', $by, 'meta', 'cl_cfg'); app_rev_bump();
            cl_back('/appartements/reglages', 'Réglages enregistrés.');
        }
        http_response_code(404); page('Introuvable', '<main class="pn"><p>Introuvable.</p></main>');
    }
    $msg = isset($_GET['m']) ? '<p class="cl-m">' . h(mb_substr((string)$_GET['m'], 0, 160)) . '</p>' : '';
    $ph = fn(array $a) => $a['ph'] !== '' ? '<img src="' . h($a['ph']) . '" alt="" loading="lazy" onerror="this.style.visibility=\'hidden\'">' : '<span class="ph"></span>';
    if ($path === '/appartements/fiche') {
        if (!isset($apts[$k])) { http_response_code(404); page('Introuvable', '<main class="pn"><p>Appartement inconnu.</p></main>'); }
        $a = $apts[$k]; $st = cl_state($k); $row = cl_apt_row($k); $cfg = cl_cfg(); $to = '/appartements/fiche?k=' . rawurlencode($k);
        $h = cl_css() . '<p><a href="/appartements">‹ Appartements</a></p>' . $msg . '<div class="cl-l"><div class="r" style="display:flex;align-items:center;gap:14px;margin:0 0 12px">' . $ph($a) . '<div><h1 style="margin:0">' . h($a['res'] . ' · ' . $a['name']) . '</h1><span class="st st-' . h($st['state']) . '">' . h(CL_STATE_LBL[$st['state']]) . '</span> <small>' . ($st['state'] === 'occupied' ? 'Départ le ' . h(cl_fdate($st['until'])) : ($st['next'] !== '' ? 'Prochaine arrivée le ' . h(cl_fdate($st['next'])) : 'Aucune arrivée prévue')) . '</small></div></div></div>';
        $h .= '<style>.cl-big button{all:revert;font:inherit;font-size:17px;font-weight:600;padding:14px 18px;border-radius:12px;border:1px solid #1b1a17;background:#1b1a17;color:#fff;min-height:48px;cursor:pointer}.cl-big button.alt{background:#fff;color:#1b1a17}.cl-big input{width:100%;font-size:16px;padding:12px;border-radius:10px;border:1px solid #cfc6b6;margin:6px 0}.cl-big form{display:block;margin:10px 0}</style><div class="cl-card cl-big"><h2>État de l\'appartement</h2><div class="cl-row">' . cl_form('mark_ready', '', '<button>Propre et prêt</button>', $to) . cl_form('mark_clean', '', '<button class="alt">À nettoyer</button>', $to) . '</div>'
            . cl_form('issue', '', '<input name="note" maxlength="400" placeholder="Quel problème ? (quelques mots)" required><button>Signaler un problème</button>', $to) . '</div>';
        $eqH = ''; foreach ($cfg['equipment'] as $e) $eqH .= '<label><input type="checkbox" name="eq[]" value="' . h($e['k']) . '"' . (in_array($e['k'], $row['eq'], true) ? ' checked' : '') . '> ' . h($e['l'][0]) . '</label>';
        $h .= '<form method="post" action="' . h($to) . '" class="cl-card"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="save"><h2>Ce que contient cet appartement</h2><p><small>Chaque équipement coché ajoute son contrôle au ménage.</small></p><div class="cl-g">' . $eqH . '</div>'
            . '<div class="cl-row"><label class="cl-w">Accès (visible par la personne de ménage le jour du ménage)<input class="cl-w" name="access" maxlength="300" value="' . h($row['access']) . '"></label></div>'
            . '<div class="cl-row"><label class="cl-w">Note interne pour le ménage<input class="cl-w" name="note" maxlength="400" value="' . h($row['note']) . '"></label></div><button class="cl-top" style="all:revert">Enregistrer</button></form>';
        $iss = ''; $pl = []; foreach (cl_problem_list() as $p) $pl[$p['k']] = $p['l'][0];
        foreach ($st['issues'] as $i) $iss .= '<div class="cl-row"><b>' . h(implode(', ', array_map(fn($x) => $pl[$x] ?? $x, $i['kinds']))) . '</b>' . ($i['block'] ? ' <span class="st st-inactive">Bloque</span>' : '') . '<small>' . h($i['note']) . ' · ' . h($i['by']) . '</small>' . cl_form('solve', '<input type="hidden" name="id" value="' . $i['id'] . '">', '<button>Marquer résolu</button>', $to) . '</div>';
        $h .= '<div class="cl-card"><h2>Problèmes ouverts</h2>' . ($iss ?: '<p><small>Aucun.</small></p>') . cl_form('block', '', '<input name="note" maxlength="400" placeholder="Motif (force majeure…)"><button>Désactiver l\'appartement</button>', $to) . '</div>';
        $tr = ''; $stL = cl_stage_lbl();
        foreach (q("SELECT * FROM cl_task WHERE apt=? AND state<>'void' ORDER BY day DESC, id DESC LIMIT 12", [$k])->fetchAll() as $t) {
            $tr .= '<div class="cl-row"><b>' . h(cl_fdate($t['day'])) . '</b> ' . h($t['t_from'] . '–' . $t['t_to']) . ' · ' . h(cl_who((int)$t['uid'], $ppl)) . ' · ' . h($t['state'] === 'done' ? 'Terminé à ' . cl_hm((string)$t['end_at']) : ($stL[$t['stage']] ?? '')) . '</div>';
        }
        $opt = '<option value="0">Non assigné</option>'; foreach ($ppl as $p) $opt .= '<option value="' . (int)$p['id'] . '">' . h(cl_who((int)$p['id'], $ppl)) . '</option>';
        $h .= '<div class="cl-card"><h2>Ménages</h2>' . ($tr ?: '<p><small>Aucun pour le moment.</small></p>') . cl_form('task', '', '<input type="date" name="day" value="' . h(today_ma()) . '" required><input type="time" name="from" value="11:30" required><input type="time" name="to" value="14:30" required><select name="uid">' . $opt . '</select><button>Créer un ménage</button>', $to) . '</div>';
        shell($u, 'apt', 'Appartement', $h);
    }
    if ($path === '/appartements/reglages') {
        $cfg = cl_cfg(); $h = cl_css() . '<p><a href="/appartements">‹ Appartements</a></p><h1>Réglages du ménage</h1>' . $msg . '<p><small>Libellés en français, anglais, espagnol et arabe. Le dernier choix des problèmes est toujours « Autre ».</small></p><form method="post" action="/appartements/reglages"><input type="hidden" name="csrf" value="' . h(csrf()) . '">';
        $sec = function (string $key, string $title, bool $prob) use ($cfg): string {
            $o = '<div class="cl-card"><h2>' . h($title) . '</h2>';
            foreach ($cfg[$key] as $i => $r) {
                $o .= '<div class="cl-row"><input type="hidden" name="' . $key . '[' . $i . '][k]" value="' . h($r['k']) . '">';
                foreach ($r['l'] as $j => $l) $o .= '<input name="' . $key . '[' . $i . '][l][' . $j . ']" value="' . h($l) . '" maxlength="60" placeholder="' . ['FR', 'EN', 'ES', 'AR'][$j] . '"' . ($j === 3 ? ' dir="rtl"' : '') . '>';
                if ($prob) $o .= '<label><input type="checkbox" name="' . $key . '[' . $i . '][block]" value="1"' . (!empty($r['block']) ? ' checked' : '') . '> Bloque l\'appartement</label>';
                $o .= '<label><input type="checkbox" name="' . $key . '[' . $i . '][del]" value="1"> Retirer</label></div>';
            }
            $o .= '<div class="cl-row"><b>Ajouter</b>'; foreach (['FR', 'EN', 'ES', 'AR'] as $j => $c) $o .= '<input name="' . $key . '_new[' . $j . ']" maxlength="60" placeholder="' . $c . '"' . ($j === 3 ? ' dir="rtl"' : '') . '>';
            if ($prob) $o .= '<label><input type="checkbox" name="' . $key . '_new_block" value="1"> Bloque l\'appartement</label>';
            return $o . '</div></div>';
        };
        $h .= $sec('checks', 'Contrôles de base', false) . $sec('problems', 'Problèmes', true) . $sec('equipment', 'Équipements', false) . '<button style="all:revert">Enregistrer</button></form>';
        shell($u, 'apt', 'Réglages du ménage', $h);
    }
    /* liste */
    $stL = cl_stage_lbl(); $h = cl_css() . '<h1>Appartements</h1>' . $msg . '<div class="cl-top">' . (($u['role'] ?? '') === 'gestion' ? '' : '<a href="/appartements/reglages">Réglages</a>') . cl_form('plan', '', '<button>Proposer les ménages de la semaine</button>', '/appartements/planifier') . '</div><div class="cl-l">';
    foreach ($apts as $key => $a) {
        $st = cl_state($key);
        $line = $st['state'] === 'occupied' ? 'Sort le ' . cl_fdate($st['until']) : ($st['next'] !== '' ? 'Libre · prochaine entrée le ' . cl_fdate($st['next']) : 'Libre');
        $h .= '<a class="r" href="/appartements/fiche?k=' . h(rawurlencode($key)) . '">' . $ph($a) . '<span><b>' . h($a['name']) . '</b><small>' . h($a['res']) . '</small></span><span class="s"><span class="st st-' . h($st['state']) . '">' . h(CL_STATE_LBL[$st['state']]) . '</span><br><small>' . h($line) . '</small></span></a>';
    }
    $h .= '</div>';
    $rows = q("SELECT * FROM cl_task WHERE state IN ('todo','doing') AND day>=? ORDER BY day, t_from, id LIMIT 60", [date('Y-m-d', strtotime(today_ma() . ' -2 days'))])->fetchAll();
    $tr = '';
    foreach ($rows as $t) {
        $opt = '<option value="0">Non assigné</option>'; foreach ($ppl as $p) $opt .= '<option value="' . (int)$p['id'] . '"' . ((int)$p['id'] === (int)$t['uid'] ? ' selected' : '') . '>' . h(cl_who((int)$p['id'], $ppl)) . '</option>';
        $tr .= '<div class="cl-row"><b>' . h(cl_fdate($t['day'])) . '</b> ' . h($t['t_from'] . '–' . $t['t_to']) . ' · ' . h($apts[$t['apt']]['name'] ?? $t['apt']) . ' · ' . h($stL[$t['stage']] ?? '')
            . cl_form('assign', '<input type="hidden" name="id" value="' . (int)$t['id'] . '">', '<select name="uid">' . $opt . '</select><button>Assigner</button>', '/appartements/tache') . ($t['state'] === 'todo' ? cl_form('void', '<input type="hidden" name="id" value="' . (int)$t['id'] . '">', '<button>Annuler</button>', '/appartements/tache') : '') . '</div>';
    }
    $h .= '<div class="cl-card" style="margin-top:18px"><h2>Ménages à venir</h2>' . ($tr ?: '<p><small>Aucun. « Proposer les ménages de la semaine » en crée un par départ.</small></p>') . ($ppl ? '' : '<p><small>Aucun compte Ménage : créez-en un dans Équipe.</small></p>') . '</div>';
    shell($u, 'apt', 'Appartements', $h);
}
