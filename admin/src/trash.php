<?php
/* Corbeille + historial: nada se pierde. Cada modificacion o borrado guarda la version ANTERIOR de la ficha
   (tabla revisions). La corbeille muestra lo borrado y permite restaurarlo o borrarlo definitivamente. */
const REV_KEEP = 40;   // versiones guardadas por ficha

function create_revisions_schema(): void {
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $txt = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    db()->exec("CREATE TABLE IF NOT EXISTS revisions (id $ai, ts VARCHAR(19) NOT NULL, username VARCHAR(40) NOT NULL DEFAULT '', kind VARCHAR(16) NOT NULL, doc_id VARCHAR(64) NOT NULL, action VARCHAR(20) NOT NULL, data $txt NOT NULL)$eng");
}
function ensure_revisions(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try { q('SELECT 1 FROM revisions LIMIT 1'); } catch (Throwable $e) { create_revisions_schema(); }
}
function rev_save(string $kind, string $id, string $action, array $data, string $by): void {
    ensure_revisions();
    q('INSERT INTO revisions (ts,username,kind,doc_id,action,data) VALUES (?,?,?,?,?,?)', [gmdate('Y-m-d H:i:s'), $by, $kind, $id, $action, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    // limpieza: solo las ultimas REV_KEEP versiones de esa ficha (nunca se toca una suppression)
    $old = q("SELECT id FROM revisions WHERE kind=? AND doc_id=? AND action<>'suppression' ORDER BY id DESC", [$kind, $id])->fetchAll();
    foreach (array_slice($old, REV_KEEP) as $r) q('DELETE FROM revisions WHERE id=?', [$r['id']]);
}
function doc_title(string $kind, array $d, string $id): string {
    return (string)($d['name'] ?? $d['n'] ?? ($kind === 'site' ? 'Réglages du site' : ($kind === 'txt' ? 'Textes modifiés' : ($kind === 'cal' ? 'Calendrier ' . $id : ($kind === 'px' ? 'Prix ' . $id : ($kind === 'rev' ? 'Avis ' . str_replace('--', ' / ', $id) : $id))))));
}
const KIND_LABEL = ['acc' => 'Logement', 'exc' => 'Excursion', 'fleet' => 'Véhicule', 'loc' => 'Lieu', 'tarif' => 'Tarifs transfert', 'cal' => 'Calendrier', 'px' => 'Prix des nuits', 'site' => 'Réglages', 'txt' => 'Textes', 'rev' => 'Avis', 'sg' => 'Hausses automatiques'];

/** Borrados que siguen en la corbeille: ultima suppression de cada ficha que ya no existe. */
function trash_items(): array {
    ensure_revisions();
    $out = [];
    foreach (q("SELECT * FROM revisions WHERE action='suppression' ORDER BY id DESC")->fetchAll() as $r) {
        $k = $r['kind'] . '/' . $r['doc_id'];
        if (isset($out[$k]) || doc_get($r['kind'], $r['doc_id']) !== null) continue;
        $out[$k] = $r;
    }
    return array_values($out);
}
/** Datos de origen (instalacion) que ya no estan en la base: se pueden recuperar. */
function seed_missing(): array {
    $f = __DIR__ . '/seed.json';
    $seed = is_file($f) ? json_decode(file_get_contents($f), true) : [];
    $out = [];
    foreach (['acc', 'exc', 'fleet', 'loc', 'tarif'] as $k) foreach ($seed[$k] ?? [] as $i => $d) {
        if (doc_get($k, $d['id']) !== null) continue;
        $out[] = ['kind' => $k, 'id' => $d['id'], 'data' => $d, 'ord' => $i];
    }
    return $out;
}
function handle_trash(array $u, string $method): never {
    ensure_revisions();
    $msg = ''; $err = '';
    $edit = in_array($u['role'], ['owner', 'manager'], true);
    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée.';
        elseif (!$edit) $err = 'Votre rôle ne permet pas de modifier.';
        else {
            $a = $_POST['do'] ?? '';
            if ($a === 'restore') {
                $r = q('SELECT * FROM revisions WHERE id=?', [(int)($_POST['rev'] ?? 0)])->fetch();
                if (!$r) $err = 'Version introuvable.';
                else {
                    $d = json_decode($r['data'], true) ?: [];
                    $cur = doc_get($r['kind'], $r['doc_id']);
                    if ($cur !== null) rev_save($r['kind'], $r['doc_id'], 'avant_restauration', $cur, $u['username']);
                    unset($d['id']);
                    doc_put($r['kind'], $r['doc_id'], $d, $u['username']);
                    audit('restauration', $u, $r['kind'], $r['doc_id'], 'Version du ' . rs_dt($r['ts']));
                    $msg = 'Restauré : « ' . doc_title($r['kind'], $d, $r['doc_id']) . ' ». Visible sur le site en moins d\'une minute.';
                }
            } elseif ($a === 'seed') {
                $k = (string)($_POST['kind'] ?? ''); $id = (string)($_POST['id'] ?? '');
                $hit = null; foreach (seed_missing() as $s) if ($s['kind'] === $k && $s['id'] === $id) $hit = $s;
                if (!$hit) $err = 'Introuvable.';
                else { $d = $hit['data']; unset($d['id']); $d['o'] = $hit['ord']; doc_put($k, $id, $d, $u['username']); audit('restauration_origine', $u, $k, $id, 'Données d\'origine de l\'installation'); $msg = 'Restauré à l\'état d\'origine : « ' . doc_title($k, $d, $id) . ' ».'; }
            } elseif ($a === 'purge_kind' || $a === 'purge_all') {
                if ($u['role'] !== 'owner') $err = 'Seul le propriétaire peut supprimer définitivement.';
                else {
                    $only = $a === 'purge_kind' ? (string)($_POST['kind'] ?? '') : '';
                    $n = 0;
                    foreach (trash_items() as $r) {
                        if ($only !== '' && $r['kind'] !== $only) continue;
                        q('DELETE FROM revisions WHERE kind=? AND doc_id=?', [$r['kind'], $r['doc_id']]);
                        audit('suppression_definitive', $u, $r['kind'], $r['doc_id']);
                        $n++;
                    }
                    $msg = $n ? ($n === 1 ? '1 élément supprimé définitivement.' : $n . ' éléments supprimés définitivement.') : 'Rien à supprimer.';
                }
            } elseif ($a === 'purge') {
                if ($u['role'] !== 'owner') $err = 'Seul le propriétaire peut supprimer définitivement.';
                else {
                    $k = (string)($_POST['kind'] ?? ''); $id = (string)($_POST['id'] ?? '');
                    if (doc_get($k, $id) !== null) $err = 'Cette fiche existe : rien à supprimer.';
                    else { q('DELETE FROM revisions WHERE kind=? AND doc_id=?', [$k, $id]); audit('suppression_definitive', $u, $k, $id); $msg = 'Supprimé définitivement.'; }
                }
            }
        }
    }
    $btn = fn($do, $label, $fields, $cls = 'sv-btn ghost', $confirm = '') => '<form method="post" class="inl"' . ($confirm ? ' data-confirm="' . h($confirm) . '"' : '') . '><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="' . $do . '">' . $fields . '<button class="' . $cls . '">' . $label . '</button></form>';
    $hid = fn($n, $v) => '<input type="hidden" name="' . $n . '" value="' . h((string)$v) . '">';
    $own = $u['role'] === 'owner';
    $rows = ''; $byk = [];
    foreach (trash_items() as $r) $byk[$r['kind']][] = $r;
    $ico = fn($k) => '<span class="tc-k">' . h(KIND_LABEL[$k] ?? $k) . '</span>';
    foreach ($byk as $k => $list) {
        $lab = KIND_LABEL[$k] ?? $k;
        $rows .= '<section class="tc-cat"><header><h3>' . h($lab) . ' <i>' . count($list) . '</i></h3>'
          . ($own ? $btn('purge_kind', 'Vider cette catégorie', $hid('kind', $k), 'sv-txt x', 'Supprimer définitivement les ' . count($list) . ' élément(s) de la catégorie « ' . $lab . ' » ? Cette action est irréversible.') : '') . '</header><ul class="ul">';
        foreach ($list as $r) {
            $d = json_decode($r['data'], true) ?: [];
            $rows .= '<li class="uc"><div><b>' . h(doc_title($r['kind'], $d, $r['doc_id'])) . '</b><small>supprimé le ' . h(rs_dt($r['ts'])) . ' par ' . h($r['username'] ?: '—') . '</small></div><div class="acts">'
              . ($edit ? $btn('restore', 'Restaurer', $hid('rev', $r['id']), 'sv-btn') : '')
              . ($own ? $btn('purge', 'Supprimer', $hid('kind', $r['kind']) . $hid('id', $r['doc_id']), 'sv-txt x', 'Supprimer définitivement « ' . doc_title($r['kind'], $d, $r['doc_id']) . ' » ? Cette action est irréversible.') : '') . '</div></li>';
        }
        $rows .= '</ul></section>';
    }
    $total = array_sum(array_map('count', $byk));
    $all = $own && $total ? '<div class="tc-all">' . $btn('purge_all', 'Tout vider (' . $total . ')', '', 'sv-btn ghost danger-o', 'Supprimer définitivement TOUT le contenu de la corbeille (' . $total . ' élément(s)) ? Cette action est irréversible.') . '</div>' : '';
    $seed = '';
    foreach (seed_missing() as $s) {
        $seed .= '<li class="uc"><div><b>' . h(doc_title($s['kind'], $s['data'], $s['id'])) . '</b><small>' . h(KIND_LABEL[$s['kind']] ?? $s['kind']) . ' · version d\'origine (installation)</small></div><div class="acts">'
          . ($edit ? $btn('seed', 'Restaurer l\'original', $hid('kind', $s['kind']) . $hid('id', $s['id']), 'sv-btn') : '') . '</div></li>';
    }
    $hist = '';
    foreach (q("SELECT * FROM revisions WHERE action<>'suppression' ORDER BY id DESC LIMIT 40")->fetchAll() as $r) {
        $d = json_decode($r['data'], true) ?: [];
        $hist .= '<li class="uc"><div><b>' . h(doc_title($r['kind'], $d, $r['doc_id'])) . '</b><small>' . h(KIND_LABEL[$r['kind']] ?? $r['kind']) . ' · version du ' . h(rs_dt($r['ts'])) . ', avant un changement de ' . h($r['username'] ?: '—') . '</small></div><div class="acts">'
          . ($edit ? $btn('restore', 'Revenir à cette version', $hid('rev', $r['id']), 'sv-btn ghost', 'Revenir à cette version ? La version actuelle sera gardée dans l\'historique.') : '') . '</div></li>';
    }
    shell($u, 'trash', 'Corbeille', '<h1>Corbeille et historique</h1><p class="hint">Rien n\'est perdu : tout ce qui est supprimé arrive ici, et chaque modification garde la version précédente. Une restauration est visible sur le site en moins d\'une minute.</p>'
      . ($err ? '<p class="sv-err">' . h($err) . '</p>' : '') . ($msg ? '<p class="sv-ok">' . h($msg) . '</p>' : '')
      . '<h2>Supprimés</h2>' . $all . ($rows ?: '<p class="hint">La corbeille est vide.</p>')
      . ($seed ? '<h2>Données d\'origine manquantes</h2><p class="hint">Fiches de l\'installation qui ne sont plus dans la base (supprimées avant la corbeille). On peut les remettre à leur état d\'origine.</p><ul class="ul">' . $seed . '</ul>' : '')
      . '<h2>Historique des modifications</h2>' . ($hist ? '<ul class="ul">' . $hist . '</ul>' : '<p class="hint">Aucune modification enregistrée pour l\'instant.</p>') . trash_dialog());
}

/** Fenetre de confirmation propre (remplace window.confirm) + styles des categories. */
function trash_dialog(): string {
    return '<style>.tc-cat{margin:0 0 22px}.tc-cat header{display:flex;align-items:center;justify-content:space-between;gap:12px;border-bottom:1px solid var(--line,#ddd);margin-bottom:6px}.tc-cat h3{margin:0;font-size:15px}.tc-cat h3 i{font-style:normal;font-size:12px;opacity:.6;margin-left:6px}.tc-all{margin:0 0 16px}'
      . '#tc-d{border:1px solid #c9c3b8;border-radius:3px;padding:22px 24px;max-width:420px;background:#fff}#tc-d::backdrop{background:rgba(20,18,14,.45)}#tc-d p{margin:0 0 18px;line-height:1.5}#tc-d .r{display:flex;gap:10px;justify-content:flex-end}</style>'
      . '<dialog id="tc-d"><form method="dialog"><p id="tc-m"></p><div class="r"><button value="no" class="sv-btn ghost">Annuler</button><button value="ok" class="sv-btn danger-o">Confirmer</button></div></form></dialog>'
      . '<script>(function(){var d=document.getElementById("tc-d"),m=document.getElementById("tc-m"),f=null;document.addEventListener("submit",function(e){var t=e.target;if(!t.dataset||!t.dataset.confirm||t.dataset.ok)return;e.preventDefault();f=t;m.textContent=t.dataset.confirm;d.showModal()});d.addEventListener("close",function(){if(d.returnValue==="ok"&&f){f.dataset.ok="1";f.submit()}f=null})})()</script>';
}
