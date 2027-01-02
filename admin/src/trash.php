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
    if ($kind === 'crew') return trim(($d['fn'] ?? '') . ' ' . ($d['ln'] ?? '')) ?: $id;
    return (string)($d['name'] ?? $d['n'] ?? ($kind === 'site' ? 'Réglages du site' : ($kind === 'txt' ? 'Textes modifiés' : ($kind === 'cal' ? 'Calendrier ' . $id : ($kind === 'px' ? 'Prix ' . $id : ($kind === 'rev' ? 'Avis ' . str_replace('--', ' / ', $id) : $id))))));
}
const KIND_LABEL = ['acc' => 'Logement', 'exc' => 'Excursion', 'fleet' => 'Véhicule', 'loc' => 'Lieu', 'tarif' => 'Tarifs transfert', 'cal' => 'Calendrier', 'px' => 'Prix des nuits', 'site' => 'Réglages', 'txt' => 'Textes', 'rev' => 'Avis', 'sg' => 'Hausses automatiques', 'crew' => 'Page Équipe'];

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
function handle_trash(array $u, string $method, bool $versions = false): never {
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
                elseif ($a === 'purge_all' && mb_strtoupper(trim((string)($_POST['word'] ?? ''))) !== 'VIDER') $err = 'Écrivez VIDER pour tout supprimer.';
                elseif ($a === 'purge_kind' && !isset(KIND_LABEL[(string)($_POST['kind'] ?? '')])) $err = 'Introuvable.';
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
    $ic = fn(string $p) => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
    $iBack = $ic('<path d="M9 14l-5-5 5-5M4 9h10a6 6 0 010 12h-3"/>'); $iDel = $ic('<path d="M4 7h16M9 7V4h6v3M6 7l1 14h10l1-14M10 11v6M14 11v6"/>');
    /* $ask = [question, bouton, mot à écrire] : la fenêtre de confirmation */
    $btn = fn(string $do, string $label, string $fields, string $cls = '', array $ask = [], string $aria = '') => '<form method="post"' . ($ask ? ' data-ask="' . h($ask[0]) . '" data-yes="' . h($ask[1]) . '"' . (!empty($ask[2]) ? ' data-word="' . h($ask[2]) . '"' : '') : '') . '><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="' . $do . '">' . $fields . '<button class="v3-bt ' . $cls . '"' . ($aria !== '' ? ' title="' . h($aria) . '" aria-label="' . h($aria) . '"' : '') . '>' . $label . '</button></form>';
    $hid = fn($n, $v) => '<input type="hidden" name="' . $n . '" value="' . h((string)$v) . '">';
    $own = $u['role'] === 'owner'; $gone = 'Cette action est irréversible.';
    $flash = ($err ? '<p class="sv-err">' . h($err) . '</p>' : '') . ($msg ? '<p class="sv-ok">' . h($msg) . '</p>' : '');
    $set = fn(string $t, string $s, string $acts) => '<li><div><b>' . h($t) . '</b><small>' . $s . '</small></div><span class="v3-act">' . $acts . '</span></li>';
    if ($versions) {
        $hist = $seed = '';
        foreach (q("SELECT * FROM revisions WHERE action<>'suppression' ORDER BY id DESC LIMIT 40")->fetchAll() as $r) {
            $d = json_decode($r['data'], true) ?: [];
            $hist .= $set(doc_title($r['kind'], $d, $r['doc_id']), h(KIND_LABEL[$r['kind']] ?? $r['kind']) . ' · avant le changement de <span class="notranslate">' . h($r['username'] ?: '—') . '</span> · ' . h(rs_dt($r['ts'])),
                $edit ? $btn('restore', 'Revenir', $hid('rev', $r['id']), 'sm', ['Revenir à cette version ? La version actuelle reste dans l\'historique.', 'Revenir']) : '');
        }
        foreach (seed_missing() as $s) $seed .= $set(doc_title($s['kind'], $s['data'], $s['id']), h(KIND_LABEL[$s['kind']] ?? $s['kind']) . ' · version d\'origine', $edit ? $btn('seed', 'Restaurer', $hid('kind', $s['kind']) . $hid('id', $s['id']), 'sm') : '');
        shell($u, 'trash', 'Versions', '<header class="v3-h"><h1>Versions</h1></header>' . $flash
          . '<section class="v3-sh">' . ($hist ? '<ul class="v3-set">' . $hist . '</ul>' : '<p class="v3-no"><b>Aucune version</b>Chaque modification garde ici la version précédente.</p>') . '</section>'
          . ($seed ? '<section class="v3-sh"><header><h2>Fiches d\'origine absentes du site</h2></header><ul class="v3-set">' . $seed . '</ul></section>' : '') . trash_dialog());
    }
    $byk = []; foreach (trash_items() as $r) $byk[$r['kind']][] = $r;
    $total = array_sum(array_map('count', $byk)); $cats = $secs = ''; $first = isset($byk[(string)($_GET['c'] ?? '')]) ? (string)$_GET['c'] : (string)array_key_first($byk);
    foreach ($byk as $k => $list) {
        $lab = KIND_LABEL[$k] ?? $k; $on = $k === $first; $n = count($list);
        $cats .= '<button type="button" data-c="' . h($k) . '"' . ($on ? ' class="on"' : '') . '><span>' . h($lab) . '</span><i>' . $n . '</i></button>';
        $secs .= '<section data-k="' . h($k) . '"' . ($on ? ' class="on"' : '') . '><header><h2><span>' . h($lab) . '</span> <i>' . $n . '</i></h2>'
          . ($own ? $btn('purge_kind', 'Vider la catégorie', $hid('kind', $k), 'sm bad', ['Vider la catégorie « ' . $lab . ' » ? ' . $gone, 'Vider']) : '') . '</header><ul class="v3-set">';
        foreach ($list as $r) {
            $t = doc_title($r['kind'], json_decode($r['data'], true) ?: [], $r['doc_id']);
            $secs .= $set($t, 'supprimé le ' . h(rs_dt($r['ts'])) . ' par <span class="notranslate">' . h($r['username'] ?: '—') . '</span>',
                ($edit ? $btn('restore', $iBack, $hid('rev', $r['id']), 'ic', [], 'Restaurer') : '') . ($own ? $btn('purge', $iDel, $hid('kind', $r['kind']) . $hid('id', $r['doc_id']), 'ic bad', ['Supprimer « ' . $t . ' » pour toujours ? ' . $gone, 'Supprimer'], 'Supprimer') : ''));
        }
        $secs .= '</ul></section>';
    }
    shell($u, 'trash', 'Corbeille', '<header class="v3-h"><h1>Corbeille</h1>' . ($own && $total ? $btn('purge_all', $iDel . '<span>Tout vider</span>', '', 'bad', ['Tout vider ? ' . $gone, 'Tout vider', 'VIDER']) : '') . '</header>' . $flash
      . ($total ? '<div class="v3-2c"><nav aria-label="Catégories">' . $cats . '</nav><div>' . $secs . '</div></div>' : '<section class="v3-sh"><p class="v3-no"><b>La corbeille est vide</b>Ce que vous supprimez arrive ici et peut être restauré.</p></section>') . trash_dialog());
}

/** Fenêtre de confirmation de la corbeille et choix de la catégorie. Sans JavaScript, le serveur garde ses contrôles (rôle, jeton, mot VIDER). */
function trash_dialog(): string {
    return '<dialog class="v3-dlg" id="tc-d" aria-labelledby="tc-m"><form method="dialog"><h2 id="tc-m"></h2><label id="tc-w" hidden><span>Écrivez VIDER pour confirmer</span><input id="tc-i" autocomplete="off" autocapitalize="characters"></label><div><button value="no" class="v3-bt">Annuler</button><button value="ok" class="v3-bt badf" id="tc-y"></button></div></form></dialog>'
      . '<script>(function(){var $=function(i){return document.getElementById(i)},d=$("tc-d"),w=$("tc-w"),i=$("tc-i"),y=$("tc-y"),f=null;'
      . 'document.addEventListener("submit",function(e){var t=e.target;if(!t.dataset||!t.dataset.ask||t.dataset.go)return;e.preventDefault();f=t;$("tc-m").textContent=t.dataset.ask;y.textContent=t.dataset.yes;w.hidden=!t.dataset.word;i.value="";y.disabled=!!t.dataset.word;d.returnValue="";d.showModal()});'
      . 'i.addEventListener("input",function(){y.disabled=i.value.trim().toUpperCase()!==(f&&f.dataset.word||"")});i.addEventListener("keydown",function(e){if(e.key==="Enter"){e.preventDefault();if(!y.disabled)y.click()}});'
      . 'd.addEventListener("close",function(){if(d.returnValue==="ok"&&f){if(f.dataset.word){var h=document.createElement("input");h.type="hidden";h.name="word";h.value=i.value;f.appendChild(h)}f.dataset.go="1";f.submit()}f=null});'
      . 'var c=document.querySelector(".v3-2c");if(c)c.querySelector("nav").onclick=function(e){var b=e.target.closest("[data-c]");if(!b)return;c.querySelectorAll("[data-c]").forEach(function(x){x.classList.toggle("on",x===b)});c.querySelectorAll("[data-k]").forEach(function(x){x.classList.toggle("on",x.dataset.k===b.dataset.c)})}})()</script>';
}
