<?php
declare(strict_types=1);
/* Registro permanente de las fechas del calendario de cada apartamento + exportación e importación.

   Las fechas "vivas" siguen en docs(kind='cal') (lo que lee la web, iCal y el admin). Cada vez que cambian (cal_update),
   se copian a la tabla plana `cal_dates`: una fila por periodo, que NO se borra cuando Airbnb/Booking lo quitan
   (se marca gone_at). Así existe siempre un historial consultable por SQL, independiente del diseño de la web.

   Formato de intercambio (JSON v1, ver docs/CALENDARIO_DATOS.md):
   {"format":"sabor-voyage-calendar","version":1,"exported_at":"…Z","calendars":[{"key":"<residencia>--<apto>","urls":{…},
     "dates":[{"a":"AAAA-MM-JJ","b":"AAAA-MM-JJ","src":"airbnb|booking|autre|manuel|site","title":"","uid":"","first_seen":"…","gone_at":null}]}]} */

const CD_FORMAT = 'sabor-voyage-calendar';
const CD_VERSION = 1;
const CD_SRC = ['airbnb', 'booking', 'autre', 'manuel', 'site'];

function ensure_caldata_schema(): void {
    static $ok = false; if ($ok) return; $ok = true;
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    db()->exec('CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v ' . (is_mysql() ? 'MEDIUMTEXT' : 'TEXT') . ' NOT NULL)' . $eng);
    db()->exec("CREATE TABLE IF NOT EXISTS cal_dates (id $ai, cal_key VARCHAR(130) NOT NULL, a VARCHAR(10) NOT NULL, b VARCHAR(10) NOT NULL, src VARCHAR(12) NOT NULL,
      title VARCHAR(80) NOT NULL DEFAULT '', uid VARCHAR(190) NOT NULL DEFAULT '', first_seen VARCHAR(19) NOT NULL, last_seen VARCHAR(19) NOT NULL, gone_at VARCHAR(19) NULL,
      UNIQUE (cal_key, a, b, src))$eng");
}

/** Copia los bloques actuales de un calendario al registro; los que ya no están se marcan gone_at (nunca se borran). */
function cal_ledger_sync(string $key, array $doc): void {
    ensure_caldata_schema();
    $now = gmdate('Y-m-d H:i:s'); $seen = [];
    foreach ($doc['blocks'] ?? [] as $b) {
        $a = (string)($b['a'] ?? ''); $e = (string)($b['b'] ?? ''); $s = (string)($b['src'] ?? 'manuel');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $a) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $e)) continue;
        $seen["$a|$e|$s"] = 1;
        $t = mb_substr((string)($b['t'] ?? ''), 0, 80); $uid = mb_substr((string)($b['uid'] ?? ''), 0, 190);
        $u = q('UPDATE cal_dates SET last_seen=?, gone_at=NULL, title=?, uid=? WHERE cal_key=? AND a=? AND b=? AND src=?', [$now, $t, $uid, $key, $a, $e, $s]);
        if ($u->rowCount() === 0 && !q('SELECT 1 FROM cal_dates WHERE cal_key=? AND a=? AND b=? AND src=?', [$key, $a, $e, $s])->fetch())
            q('INSERT INTO cal_dates (cal_key,a,b,src,title,uid,first_seen,last_seen) VALUES (?,?,?,?,?,?,?,?)', [$key, $a, $e, $s, $t, $uid, $now, $now]);
    }
    foreach (q('SELECT id,a,b,src FROM cal_dates WHERE cal_key=? AND gone_at IS NULL', [$key])->fetchAll() as $r)
        if (!isset($seen["{$r['a']}|{$r['b']}|{$r['src']}"])) q('UPDATE cal_dates SET gone_at=? WHERE id=?', [$now, $r['id']]);
}

/** Una sola vez: vuelca al registro los calendarios que ya existían antes de esta tabla. */
function cal_ledger_backfill(): void {
    ensure_caldata_schema();
    $f = q("SELECT 1 FROM meta WHERE k='cal_ledger_v1'")->fetch();
    if ($f) return;
    foreach (q("SELECT id FROM docs WHERE kind='cal'")->fetchAll(PDO::FETCH_COLUMN) as $key) cal_ledger_sync((string)$key, doc_get('cal', (string)$key) ?? []);
    q("INSERT INTO meta (k,v) VALUES ('cal_ledger_v1', ?)", [gmdate('c')]);
}

function cal_export_data(bool $withUrls): array {
    cal_ledger_backfill();
    $cals = [];
    foreach (q("SELECT id FROM docs WHERE kind='cal' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) as $key) $cals[(string)$key] = ['key' => (string)$key, 'urls' => new stdClass(), 'dates' => []];
    foreach ($cals as $key => $_) if ($withUrls) { $u = array_filter((array)((doc_get('cal', $key) ?? [])['urls'] ?? [])); if ($u) $cals[$key]['urls'] = $u; }
    foreach (q('SELECT cal_key,a,b,src,title,uid,first_seen,gone_at FROM cal_dates ORDER BY cal_key,a,b,src')->fetchAll() as $r) {
        $k = $r['cal_key']; if (!isset($cals[$k])) $cals[$k] = ['key' => $k, 'urls' => new stdClass(), 'dates' => []];
        $cals[$k]['dates'][] = ['a' => $r['a'], 'b' => $r['b'], 'src' => $r['src'], 'title' => $r['title'], 'uid' => $r['uid'], 'first_seen' => $r['first_seen'], 'gone_at' => $r['gone_at']];
    }
    return ['format' => CD_FORMAT, 'version' => CD_VERSION, 'exported_at' => gmdate('Y-m-d\TH:i:s\Z'), 'timezone' => 'Africa/Casablanca', 'nights' => '[a,b) : b = jour de départ, exclu', 'calendars' => array_values($cals)];
}

function cal_valid_day($v): bool { return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4)); }

/** Importa un JSON v1. Fusiona (sin duplicar, sin borrar nada). Devuelve ['cals'=>n,'added'=>n,'known'=>n,'history'=>n,'urls'=>n]. Lanza si el archivo no es válido. */
function cal_import_data(array $d, string $by, bool $urls): array {
    if (($d['format'] ?? '') !== CD_FORMAT) throw new RuntimeException('Ce fichier n\'est pas un export de calendrier Sabor Voyage.');
    if ((int)($d['version'] ?? 0) !== CD_VERSION) throw new RuntimeException('Version de format non prise en charge : ' . (int)($d['version'] ?? 0) . '.');
    ensure_caldata_schema();
    $res = ['cals' => 0, 'added' => 0, 'known' => 0, 'history' => 0, 'urls' => 0]; $n = 0;
    foreach ((array)($d['calendars'] ?? []) as $c) {
        $key = (string)($c['key'] ?? '');
        if (!preg_match('#^[a-z0-9_-]{1,64}--u[0-9a-z]*$#i', $key)) throw new RuntimeException('Clé de calendrier invalide : ' . mb_substr($key, 0, 60));
        $live = []; $hist = [];
        foreach ((array)($c['dates'] ?? []) as $r) {
            if (++$n > 50000) throw new RuntimeException('Fichier trop volumineux.');
            $a = $r['a'] ?? null; $b = $r['b'] ?? null; $s = (string)($r['src'] ?? '');
            if (!cal_valid_day($a) || !cal_valid_day($b) || $b <= $a || !in_array($s, CD_SRC, true)) throw new RuntimeException("Période invalide dans $key : " . json_encode([$a, $b, $s]));
            $row = ['a' => $a, 'b' => $b, 'src' => $s, 't' => mb_substr((string)($r['title'] ?? ''), 0, 80), 'uid' => mb_substr((string)($r['uid'] ?? ''), 0, 190)];
            if (empty($r['gone_at'])) $live[] = $row; else $hist[] = $row + ['first' => (string)($r['first_seen'] ?? ''), 'gone' => (string)$r['gone_at']];
        }
        $res['cals']++;
        cal_update($key, function (array $doc) use ($live, $c, $urls, &$res) {
            $have = [];
            foreach ($doc['blocks'] as $b) $have[($b['a'] ?? '') . '|' . ($b['b'] ?? '') . '|' . ($b['src'] ?? '')] = 1;
            foreach ($live as $r) {
                if (isset($have["{$r['a']}|{$r['b']}|{$r['src']}"])) { $res['known']++; continue; }
                $doc['blocks'][] = $r; $res['added']++;
            }
            if ($urls) foreach (['airbnb', 'booking', 'autre'] as $s) {
                $u = ical_clean_url((string)($c['urls'][$s] ?? ''));
                if ($u !== '' && trim((string)($doc['urls'][$s] ?? '')) === '') { $doc['urls'][$s] = $u; $res['urls']++; }
            }
            return $doc;
        }, $by);
        $now = gmdate('Y-m-d H:i:s');
        foreach ($hist as $r) { // historial: solo se añade si no existe ya
            if (q('SELECT 1 FROM cal_dates WHERE cal_key=? AND a=? AND b=? AND src=?', [$key, $r['a'], $r['b'], $r['src']])->fetch()) continue;
            q('INSERT INTO cal_dates (cal_key,a,b,src,title,uid,first_seen,last_seen,gone_at) VALUES (?,?,?,?,?,?,?,?,?)', [$key, $r['a'], $r['b'], $r['src'], $r['t'], $r['uid'], $r['first'] ?: $now, $r['gone'], $r['gone']]);
            $res['history']++;
        }
    }
    return $res;
}

/** GET /calendriers/export?format=json|csv — propietario y gestor. Los enlaces iCal (secretos) solo salen para el propietario. */
function cal_export_route(array $u): never {
    if (!can_edit($u)) json_out(['error' => 'forbidden'], 403);
    $data = cal_export_data($u['role'] === 'owner');
    audit('export_calendrier', $u, 'cal', '', 'Export des dates des calendriers');
    $fn = 'sabor-voyage-calendriers-' . gmdate('Y-m-d');
    header('Cache-Control: no-store');
    if (($_GET['format'] ?? 'json') === 'csv') {
        header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename=\"$fn.csv\"");
        $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
        fputcsv($o, ['cal_key', 'a', 'b', 'src', 'title', 'uid', 'first_seen', 'gone_at']);
        $safe = fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false && !is_numeric($v) ? "'" . $v : $v;
        foreach ($data['calendars'] as $c) foreach ($c['dates'] as $r) fputcsv($o, array_map($safe, [$c['key'], $r['a'], $r['b'], $r['src'], $r['title'], $r['uid'], $r['first_seen'], (string)$r['gone_at']]));
        fclose($o); exit;
    }
    header('Content-Type: application/json; charset=utf-8'); header("Content-Disposition: attachment; filename=\"$fn.json\"");
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT); exit;
}

/** Bloque HTML de la página Calendriers (exportar / importar). */
function cal_data_card(array $u, string $err = '', string $ok = ''): string {
    if (!can_edit($u)) return '';
    $h = '<section class="cl-sec"><h2>Sauvegarde des dates</h2>'
      . '<p class="hint">Toutes les dates des calendriers de logements (Airbnb, Booking, blocages manuels, réservations du site) sont gardées dans la base, <b>y compris celles que la plateforme a retirées ensuite</b>. Exportez-les pour les conserver ou les reprendre dans un autre site : aucune saisie à refaire.</p>'
      . '<p><a class="sv-btn ghost" href="/calendriers/export?format=json">Exporter (JSON)</a> <a class="sv-btn ghost" href="/calendriers/export?format=csv">Exporter (CSV, Excel)</a></p>';
    if ($u['role'] === 'owner') $h .= '<form method="post" action="/calendriers/import" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><label class="hint">Importer un export JSON (fusion : rien n\'est supprimé ni dupliqué)<br><input type="file" name="f" accept=".json,application/json" required></label> <button class="sv-btn ghost">Importer</button></form>';
    return $h . '</section>';
}

function cal_import_route(array $u): never {
    $err = ''; $ok = '';
    if ($u['role'] !== 'owner') { http_response_code(403); $err = 'Seul le propriétaire peut importer.'; }
    elseif (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée : rechargez la page.';
    elseif (empty($_FILES['f']['tmp_name']) || !is_uploaded_file($_FILES['f']['tmp_name']) || ($_FILES['f']['size'] ?? 0) > 8_000_000) $err = 'Fichier manquant ou trop gros.';
    else {
        try {
            $d = json_decode((string)file_get_contents($_FILES['f']['tmp_name']), true);
            if (!is_array($d)) throw new RuntimeException('Fichier JSON illisible.');
            $r = cal_import_data($d, $u['username'], true);
            audit('import_calendrier', $u, 'cal', '', json_encode($r));
            $ok = "Import terminé : {$r['added']} période(s) ajoutée(s), {$r['known']} déjà connue(s), {$r['history']} de l'historique, {$r['urls']} lien(s) iCal.";
        } catch (Throwable $e) { $err = $e->getMessage(); }
    }
    $_SESSION['cal_flash'] = [$err, $ok];
    header('Location: /calendriers'); exit;
}
