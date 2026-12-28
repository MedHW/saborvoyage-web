<?php
declare(strict_types=1);
/* Service par étapes du chauffeur, du départ à la validation par la direction.
   Commencer → manifeste (photo) → compteur (photo + chiffre) → en route (photos, notes, frais) → compteur d'arrivée → état de la voiture → paiement, pourboire, note du client, envoi → la direction valide ou renvoie.
   Règles tenues ICI, jamais dans l'interface : l'ordre des étapes, ce qui est obligatoire, qui voit quoi.
   Rien ne s'efface : app_rec et app_file ne reçoivent que des INSERT. Une correction est une nouvelle ligne.
   Un envoi répété après une coupure de réseau (même cid) ne crée rien en double. */

/* État de la voiture : avant-dernière étape, juste avant le paiement (Mohamed, 26-dic). */
const TASK_CAR = ['manifest', 'odo_start', 'road', 'odo_end', 'car', 'close'];
/** Étapes par type de service. Check-in : pas de voiture, manifeste obligatoire. Check-out : sans manifeste (décision de Mohamed). */
const TASK_FLOW = ['ci' => ['manifest', 'docs', 'road', 'close'], 'co' => ['road', 'close']];
const TASK_DOC_MAX = 20;           // personnes par réservation
const TASK_DOCS_LEGACY_OK = true;  // applications d'avant l'étape « documents » : leur check-in passe, signalé à la direction. false quand toutes seront à jour
/** Question « couple » et acte de mariage : éteintes de série (avis juridique en attente) ; la direction les allume dans Suivi. Les photos d'identité, elles, sont toujours demandées. */
function task_docs_couple(): bool { return function_exists('nt_meta_get') && nt_meta_get('docs_couple') === '1'; }
const TASK_DOC_KINDS = ['idc', 'wed'];   // pièces d'identité et acte de mariage : jamais visibles par le chauffeur, même les siennes
const TASK_CHECKS = ['oil', 'battery', 'brakes', 'adblue', 'washer', 'tyres', 'lights'];   // 0 bon · 1 à surveiller · 2 problème
const TASK_EXP = ['fuel', 'parking', 'toll', 'wash', 'other'];
const TASK_CUR = ['MAD', 'EUR', 'USD', 'GBP'];
const TASK_FAR_M = 1500;        // fin déclarée à plus de 1,5 km de la destination : signalé à la direction, jamais bloquant
const TASK_PAY = ['cash', 'card', 'online', 'unpaid', 'none'];   // espèces · terminal (carte) · déjà réglé en ligne · le client n'a pas payé · rien à encaisser (montant inconnu)
/** Les applications installées avant ce contrôle envoient « send » sans champ « pay » : on les accepte (jamais de chauffeur bloqué) mais le dossier est signalé « paiement non déclaré ». À passer à false quand toutes les applications sont à jour. */
const TASK_PAY_LEGACY_OK = true;
const TASK_MAX_FILES = 60;      // par service
const TASK_IMG_B64 = 8_000_000;

final class TaskError extends RuntimeException { public function __construct(string $key, public int $http = 400) { parent::__construct($key); } }

function ensure_task_schema(): void {
    static $done = false; if ($done) return; $done = true;
    ensure_app_schema();
    $ai = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''; $p = db();
    $p->exec("CREATE TABLE IF NOT EXISTS app_task (ev VARCHAR(64) NOT NULL PRIMARY KEY, kind VARCHAR(8) NOT NULL, uid INT NOT NULL, who VARCHAR(80) NOT NULL DEFAULT '', day VARCHAR(10) NOT NULL, stage VARCHAR(12) NOT NULL, status VARCHAR(8) NOT NULL DEFAULT 'run', km_start INT NULL, km_end INT NULL, car_id INT NULL, snap TEXT NOT NULL, note VARCHAR(500) NOT NULL DEFAULT '', started_at VARCHAR(19) NOT NULL, sent_at VARCHAR(19) NULL, ok_at VARCHAR(19) NULL, ok_by VARCHAR(80) NOT NULL DEFAULT '')$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS app_rec (id $ai, ev VARCHAR(64) NOT NULL, uid INT NOT NULL, by_name VARCHAR(80) NOT NULL DEFAULT '', kind VARCHAR(12) NOT NULL, num INT NULL, amount INT NULL, cur VARCHAR(3) NOT NULL DEFAULT '', cat VARCHAR(12) NOT NULL DEFAULT '', body VARCHAR(1000) NOT NULL DEFAULT '', data TEXT NULL, file INT NULL, lat DOUBLE NULL, lng DOUBLE NULL, cid VARCHAR(48) NOT NULL UNIQUE, done_at VARCHAR(19) NULL, created_at VARCHAR(19) NOT NULL)$eng");
    $p->exec("CREATE TABLE IF NOT EXISTS app_file (id $ai, ev VARCHAR(64) NOT NULL DEFAULT '', uid INT NOT NULL, kind VARCHAR(12) NOT NULL, name VARCHAR(60) NOT NULL UNIQUE, sha VARCHAR(64) NOT NULL, w INT NOT NULL, h INT NOT NULL, bytes INT NOT NULL, created_at VARCHAR(19) NOT NULL)$eng");
    foreach (['app_rec' => 'ev', 'app_file' => 'sha', 'app_task' => 'status'] as $t => $c) try { $p->exec("CREATE INDEX ix_{$t}_$c ON $t ($c)"); } catch (Throwable $e) {}   // déjà là
}

/* ---------- Photos privées : hors du dossier public, servies seulement après contrôle ---------- */
/** Dossiers possibles, le premier utilisable sert à écrire : sabor-private (à côté de public_html), sinon admin/storage (fermé par .htaccess). */
function app_file_dirs(): array {
    $c = []; if ($d = (string)(cfg()['files_dir'] ?? '')) $c[] = $d;
    if (empty(cfg()['files_local'])) foreach (private_dirs() as $d) if (@is_dir($d)) $c[] = $d . '/files';   // pruebas: nunca la carpeta de fotos reales
    $c[] = root_dir() . '/storage/files';
    return array_values(array_unique($c));
}
function app_file_path(string $name): ?string {
    if (!preg_match('#^\d{4}-\d{2}/[a-f0-9]{32}\.jpg$#', $name)) return null;
    foreach (app_file_dirs() as $d) if (is_file("$d/$name")) return "$d/$name";
    return null;
}
/** Enregistre une photo (base64, avec ou sans « data: »). Recodée en JPEG : aucune métadonnée ni contenu caché ne reste. Retourne son numéro. */
function app_file_put(array $u, string $kind, string $ev, string $b64): int {
    ensure_task_schema();
    if (strlen($b64) > TASK_IMG_B64) throw new TaskError('img_big', 413);
    if (str_starts_with($b64, 'data:')) $b64 = (string)substr($b64, (int)strpos($b64, ',') + 1);
    $raw = base64_decode($b64, true);
    if ($raw === false || strlen($raw) < 200) throw new TaskError('img_none');
    $info = @getimagesizefromstring($raw);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > 26_000_000 || min($info[0], $info[1]) < 80) throw new TaskError('img_bad');
    if ($ev !== '' && (int)q('SELECT COUNT(*) c FROM app_file WHERE ev=?', [$ev])->fetch()['c'] >= TASK_MAX_FILES) throw new TaskError('img_many', 409);
    $im = @imagecreatefromstring($raw); if (!$im) throw new TaskError('img_bad');
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {   // photo envoyée telle quelle par un appareil : on la redresse
        $o = (int)((@exif_read_data('data://image/jpeg;base64,' . base64_encode($raw)) ?: [])['Orientation'] ?? 1);
        if ($r = [3 => 180, 6 => 270, 8 => 90][$o] ?? 0) $im = imagerotate($im, $r, 0) ?: $im;
    }
    $w = imagesx($im); $h = imagesy($im); $k = min(1, 1800 / max($w, $h)); $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
    $out = imagecreatetruecolor($nw, $nh); imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $name = gmdate('Y-m') . '/' . bin2hex(random_bytes(16)) . '.jpg'; $ok = false;
    foreach (app_file_dirs() as $d) {
        $sub = $d . '/' . dirname($name);
        if (!is_dir($sub) && !@mkdir($sub, 0750, true) && !is_dir($sub)) continue;
        if (@imagejpeg($out, "$d/$name", 82) && (int)@filesize("$d/$name") > 0) { $ok = "$d/$name"; @chmod($ok, 0640); break; }
    }
    if (!$ok) { error_log('app_file_put : aucun dossier inscriptible'); throw new TaskError('img_store', 500); }
    q('INSERT INTO app_file (ev,uid,kind,name,sha,w,h,bytes,created_at) VALUES (?,?,?,?,?,?,?,?,?)', [mb_substr($ev, 0, 64), (int)$u['id'], $kind, $name, hash('sha256', $raw), $nw, $nh, (int)filesize($ok), gmdate('Y-m-d H:i:s')]);
    return (int)db()->lastInsertId();
}
function app_file_get(int $id): ?array { ensure_task_schema(); return q('SELECT * FROM app_file WHERE id=?', [$id])->fetch() ?: null; }
/** Compte de l'application ou du calendrier : la direction voit tout, le chauffeur ses propres photos, le responsable des conducteurs seulement compteur et voiture. */
function app_file_can(array $u, array $f): bool {
    if (in_array($f['kind'], TASK_DOC_KINDS, true)) return tc_sees_money($u);   // pièces d'identité : la direction seulement, une fois envoyées
    if (tc_sees_money($u) || (int)$f['uid'] === (int)$u['id']) return true;
    return in_array($f['kind'], ['odo', 'veh'], true) && task_is_fleet($u);
}
/** Chaque ouverture d'une pièce d'identité ou d'un acte laisse une trace : qui, quand, quel service. */
function app_file_audit(array $u, ?array $f): void {
    if ($f && in_array($f['kind'], TASK_DOC_KINDS, true)) audit('doc_ouvert', ['id' => $u['id'] ?? null, 'username' => isset($u['username']) ? (string)$u['username'] : ''], 'booking', substr((string)$f['ev'], 0, 10), (string)$f['ev'] . ' · fichier ' . (int)$f['id']);
}
function app_file_send(?array $f): never {
    $p = $f ? app_file_path((string)$f['name']) : null;
    if (!$p) { http_response_code(404); header('Cache-Control: no-store'); exit('Not found'); }
    header('Content-Type: image/jpeg'); header('Content-Length: ' . filesize($p)); header('X-Content-Type-Options: nosniff'); header('Content-Disposition: inline; filename="photo-' . (int)$f['id'] . '.jpg"');
    header('Cache-Control: private, no-store, max-age=0'); header('Pragma: no-cache'); header('X-Robots-Tag: noindex, noarchive'); if (in_array($f['kind'], TASK_DOC_KINDS, true)) header('Content-Disposition: inline; filename="doc.jpg"');   // jamais gardée dans un navigateur partagé
    readfile($p); exit;
}

/* ---------- Qui voit quoi ---------- */
function task_is_fleet(array $u): bool { return function_exists('app_is_fleet') && app_is_fleet($u); }
/** full : tout le dossier · own : ce que ce chauffeur a envoyé · car : compteur et voiture · stage : seulement où en est le service · '' : rien */
function task_level(array $u, array $t): string {
    if (tc_sees_money($u)) return 'full';
    if (app_role($u) === 'driver') return task_holder($t) === tc_label($u) ? 'own' : (task_is_fleet($u) ? 'car' : '');
    return app_role($u) === 'admin' && in_array(task_cal((string)$t['kind']), tc_user_cals($u), true) ? 'stage' : '';
}
/** Le chauffeur à qui appartient le dossier : tant que le service n'est pas envoyé, celui à qui il est attribué MAINTENANT (retiré à quelqu'un, il ne le voit plus). */
function task_holder(array $t): string {
    if (in_array($t['status'], ['sent', 'ok'], true)) return (string)$t['who'];
    $ev = (string)$t['ev']; $as = tc_assignments(str_ends_with($ev, '-co') ? [$ev, substr($ev, 0, -3)] : [$ev]);
    return $as[$ev] ?? $as[substr($ev, 0, -3)] ?? (string)$t['who'];
}
/** Direction (propriétaire ou directeur qui peut modifier) : peut faire à la place du chauffeur assigné, tout ce que celui-ci peut faire. Réception, coordination et chef des conducteurs : non. */
function task_proxy_ok(array $u): bool { return app_can_add($u) && tc_sees_money($u); }
/** Le compte du chauffeur assigné à un service, par son nom affiché. */
function task_driver(string $label): ?array {
    if ($label === '') return null;
    foreach (q("SELECT * FROM cal_users WHERE role='driver' AND active=1")->fetchAll() as $d) if (tc_label($d) === $label) return $d;
    return null;
}
function task_cal(string $kind): string { return $kind === 'exc' ? 'ex' : ($kind === 'ci' || $kind === 'co' ? 'ac' : 'tr'); }

/* ---------- Lecture ---------- */
/** Voitures de l'agence [{id,plate,label}] : vide tant que le module des voitures n'est pas là ou n'en a aucune. */
function task_cars(): array { return function_exists('veh_cars') ? array_map(fn($c) => ['id' => (int)$c['id'], 'plate' => (string)$c['plate'], 'label' => (string)$c['label'], 'emoji' => (string)($c['emoji'] ?? '')], veh_cars()) : []; }
function task_flow(string $kind): array { return TASK_FLOW[$kind] ?? TASK_CAR; }
function task_get(string $ev): ?array {
    ensure_task_schema(); $t = q('SELECT * FROM app_task WHERE ev=?', [$ev])->fetch() ?: null;
    if ($t && $t['stage'] === 'car' && $t['km_end'] === null) {   // service commencé avec l'ancien ordre (voiture avant la route) : il part, la voiture viendra à l'arrivée
        q("UPDATE app_task SET stage='road' WHERE ev=? AND stage='car' AND km_end IS NULL", [$ev]); $t['stage'] = 'road';
    }
    return $t;
}
function task_car_done(string $ev): bool { return (bool)q("SELECT 1 FROM app_rec WHERE ev=? AND kind='car' LIMIT 1", [$ev])->fetch(); }
/** [ev => ['stage','status']] pour la liste du jour ou le calendrier. */
function task_marks(array $evs): array {
    ensure_task_schema(); $o = [];
    foreach (array_chunk(array_values(array_unique($evs)), 400) as $ch) foreach (q('SELECT ev,CASE WHEN stage=\'car\' AND km_end IS NULL THEN \'road\' ELSE stage END AS stage,status FROM app_task WHERE ev IN (' . implode(',', array_fill(0, count($ch), '?')) . ')', $ch)->fetchAll() as $r) $o[$r['ev']] = ['stage' => $r['stage'], 'status' => $r['status']];
    return $o;
}
/** Le service, même plusieurs jours après son départ ; s'il a été annulé entre-temps, ce que l'on savait en commençant. */
function task_service(string $ev, ?array $t): ?array {
    if (!$t) return app_find($ev);
    foreach (app_services((string)$t['day']) as $s) if ($s['id'] === $ev) return $s;
    $sn = json_decode((string)$t['snap'], true) ?: [];
    return $sn ? $sn + ['id' => $ev, 'cal' => task_cal((string)$t['kind']), 'type' => '', 'who' => $t['who'], 'state' => 'doing', 'time' => '', 'gone' => true] : null;
}
function task_recs(string $ev): array { return q('SELECT * FROM app_rec WHERE ev=? ORDER BY id', [$ev])->fetchAll(); }
const TASK_KM_JUMP = 1000;   // km de plus que le dernier relevé au départ : on fait confirmer
/** Cohérence du kilométrage. Aucun message ne donne le chiffre attendu. Envoyé après coup (sans réseau) : accepté et signalé, sinon la suite du service serait perdue. */
function task_km_gate(array $u, string $ev, string $cid, string $act, int $km, array $t, ?int $car): array {
    $late = !empty($u['_done_at']);
    if ($act === 'odo_start') {
        if (!$car || !function_exists('veh_floor') || ($floor = veh_floor($car)) === null) return [];
        if ($km < $floor) {
            if ($late) return ['low' => 1];
            task_km_note($u, $ev, 'km_no', $cid . ':no', $act, $km, $car); throw new TaskError('km_low');
        }
        if ($km <= $floor + TASK_KM_JUMP) return [];
        if (!$late) task_km_confirm($u, $ev, $cid, $act, $km, $car, 'km_check');
        return ['high' => 1];
    }
    $exp = $t['kind'] === 'chauf' ? 0 : (int)((json_decode((string)$t['snap'], true) ?: [])['km'] ?? 0);   // distance du transfert ; en chauffeur privé, « km » est le maximum inclus, pas un trajet
    if (!$exp || $km - (int)$t['km_start'] >= $exp) return [];
    if (!$late) task_km_confirm($u, $ev, $cid, $act, $km, (int)$t['car_id'], 'km_short');
    return ['short' => 1];
}
/** Premier envoi d'un chiffre douteux : refusé et noté. Le même chiffre envoyé une seconde fois passe (marche aussi avec une application pas encore mise à jour). */
function task_km_confirm(array $u, string $ev, string $cid, string $act, int $km, int $car, string $code): void {
    if (q("SELECT 1 FROM app_rec WHERE ev=? AND kind='km_ask' AND cat=? AND num=? AND cid<>?", [$ev, $act, $km, $cid . ':ask'])->fetch()) return;
    task_km_note($u, $ev, 'km_ask', $cid . ':ask', $act, $km, $car); throw new TaskError($code);
}
function task_km_note(array $u, string $ev, string $kind, string $cid, string $act, int $km, int $car): void {
    if (!q('SELECT 1 FROM app_rec WHERE cid=?', [$cid])->fetch()) task_rec($u, $ev, $kind, $cid, ['num' => $km, 'cat' => $act, 'data' => ['car' => $car]]);
}
/** Points à regarder par la direction, calculés à la lecture. */
function task_flags(array $t, array $recs): array {
    $f = [];
    if ($t['km_start'] !== null && $t['km_end'] !== null) {
        $d = (int)$t['km_end'] - (int)$t['km_start']; $exp = (int)((json_decode((string)$t['snap'], true) ?: [])['km'] ?? 0);
        if ($d > max(80, $exp * 2 + 40)) $f[] = 'km_long';
    }
    foreach ($recs as $r) {
        if (in_array($r['kind'], ['odo_start', 'odo_end', 'km_mark'], true)) foreach (array_keys(json_decode((string)$r['data'], true) ?: []) as $k) $f[] = 'km_' . $k;
        if ($r['kind'] === 'arrive' && $r['num'] !== null && (int)$r['num'] > TASK_FAR_M) $f[] = 'far';
        if ($r['kind'] === 'ok' && strpos((string)$r['data'], '"same"') !== false) $f[] = 'same_dir';
        if ($r['kind'] === 'sent' && strpos((string)$r['data'], '"dir"') !== false) $f[] = 'by_dir';
        if ($r['kind'] === 'arrive' && $r['lat'] === null && strpos((string)$r['data'], '"dir"') === false) $f[] = 'nopos';
        if ($r['kind'] === 'car' && in_array(2, (json_decode((string)$r['data'], true) ?: []), true)) $f[] = 'car';
        if ($r['kind'] === 'exp' && !$r['file']) $f[] = 'noticket';
        if ($r['kind'] === 'docs') { $d = json_decode((string)$r['data'], true) ?: []; if (!empty($d['gap'])) $f[] = 'docs_gap'; if (!empty($d['legacy'])) $f[] = 'docs_legacy'; }
    }
    $pr = array_values(array_filter($recs, fn($r) => $r['kind'] === 'pay'));
    if (!$pr && $t['status'] !== 'run') $f[] = 'paymiss';
    foreach ($pr as $r) { $d = json_decode((string)$r['data'], true) ?: []; if ($r['cat'] === 'unpaid') $f[] = 'unpaid'; elseif ($r['amount'] !== null && isset($d['due']) && (int)$r['amount'] < (int)$d['due']) $f[] = 'payshort'; }
    $ids = array_values(array_filter(array_map(fn($r) => (int)$r['file'], $recs)));
    if ($ids) { $in = implode(',', $ids); if (q("SELECT 1 FROM app_file a JOIN app_file b ON b.sha=a.sha AND b.id<>a.id WHERE a.id IN ($in) LIMIT 1")->fetch()) $f[] = 'dup'; }
    return array_values(array_unique($f));
}
/** Ce qui reste à encaisser sur place pour une réservation : lu SUR LE SERVEUR (réservation réelle + encaissements déjà déclarés dans l'application), jamais sur la parole du chauffeur.
    known : montant connu (réservation du site ou saisie à la main avec un total) · full : tout est déjà payé en ligne · due : centimes restant à encaisser (0 si inconnu). */
function task_pay_state(string $ref): array {
    ensure_task_schema(); $o = ['known' => false, 'full' => false, 'due' => 0, 'cur' => 'MAD'];
    if (!preg_match('/^SV-[A-Z0-9]{7}$/', $ref)) return $o;
    $b = q('SELECT total_c, paid_c, currency, balance_paid_at FROM bookings WHERE ref=?', [$ref])->fetch();
    if (!$b || (int)$b['total_c'] <= 0) return $o;
    $cur = (string)($b['currency'] ?: 'MAD'); $online = !empty($b['balance_paid_at']) ? 0 : max(0, (int)$b['total_c'] - (int)$b['paid_c']);
    $got = (int)(q("SELECT COALESCE(SUM(amount),0) s FROM app_rec WHERE kind='pay' AND cat IN ('cash','card') AND (ev=? OR ev LIKE ?)", [$ref, $ref . '-%'])->fetch()['s'] ?? 0);
    return ['known' => true, 'full' => $online === 0, 'due' => max(0, $online - $got), 'cur' => $cur];
}
/** Dernier contrôle avant d'envoyer : valide le mode de paiement déclaré et retourne la ligne à écrire. Rien ne s'écrit ici. */
function task_pay_check(string $ref, string $m, $amount, string $text): array {
    if (!in_array($m, TASK_PAY, true)) throw new TaskError('pay');
    $st = task_pay_state($ref); $cur = $st['cur']; $due = $st['due']; $settled = $st['known'] && $due === 0;
    if ($m === 'online') {   // « déjà payé en ligne » ne se croit pas sur parole : la réservation doit être réglée
        if (!$settled) throw new TaskError('pay_online', 409);
        return ['cat' => $st['full'] ? 'online' : 'prior', 'amount' => null, 'cur' => $cur, 'body' => $text, 'data' => null, 'due' => 0, 'short' => false];
    }
    if ($m === 'none') { if ($st['known']) throw new TaskError('pay_none', 409); return ['cat' => 'none', 'amount' => null, 'cur' => $cur, 'body' => $text, 'data' => null, 'due' => 0, 'short' => false]; }
    if ($settled) throw new TaskError('pay_paid', 409);   // plus rien à encaisser : seul « déjà réglé » est possible
    if ($m === 'unpaid') { if ($text === '') throw new TaskError('pay_text'); return ['cat' => 'unpaid', 'amount' => null, 'cur' => $cur, 'body' => $text, 'data' => ['due' => $due], 'due' => $due, 'short' => true]; }
    $a = task_amount($amount); if ($a === null && $st['known']) $a = $due;
    if (!$a) throw new TaskError('pay_amount');
    if ($st['known'] && $a > $due) throw new TaskError('pay_over');
    return ['cat' => $m, 'amount' => $a, 'cur' => $cur, 'body' => $text, 'data' => $st['known'] ? ['due' => $due] : null, 'due' => $due, 'short' => $st['known'] && $a < $due];
}
/** Dossier d'un service pour une personne. $level décide de tout ce qui sort : rien d'autre ne filtre plus loin. */
function task_view(array $t, string $level, int $uid = 0, bool $legacy = false): array {
    $sn = json_decode((string)$t['snap'], true) ?: [];
    $o = ['ev' => $t['ev'], 'kind' => $t['kind'], 'who' => $t['who'], 'day' => $t['day'], 'stage' => $t['stage'], 'status' => $t['status'], 'flow' => $legacy ? array_values(array_diff(task_flow((string)$t['kind']), ['docs'])) : task_flow((string)$t['kind']), 'started_at' => $t['started_at'], 'sent_at' => $t['sent_at'], 'ok_at' => $t['ok_at'], 'level' => $level];
    if ($legacy && $o['stage'] === 'docs') $o['stage'] = 'road';   // application d'avant l'étape « documents » : elle ne la connaît pas, elle continue
    $o['snap'] = array_intersect_key($sn, array_flip(['time', 'client', 'pax', 'from', 'to', 'label', 'hotel', 'ref', 'km', 'vehicle']));
    if ($level === 'stage') return $o;
    $all = task_recs((string)$t['ev']); $recs = array_filter($all, fn($r) => !in_array($r['kind'], ['km_no', 'km_ask', 'km_mark'], true));   // essais refusés : fiche de la voiture, côté direction
    if ($level === 'car') $recs = array_filter($recs, fn($r) => in_array($r['kind'], ['start', 'odo_start', 'odo_end', 'car', 'arrive', 'sent'], true));
    if ($level === 'own') $recs = array_filter($recs, fn($r) => (int)$r['uid'] === $uid || in_array($r['kind'], ['ok', 'back'], true));
    if ($level !== 'full') $recs = array_filter($recs, fn($r) => $r['kind'] !== 'doc');   // les photos de pièces d'identité ne sortent que vers la direction : le chauffeur voit seulement « fait »
    $o += ['km_start' => $t['km_start'] === null ? null : (int)$t['km_start'], 'km_end' => $t['km_end'] === null ? null : (int)$t['km_end'], 'ok_by' => $t['ok_by']];
    if ($level !== 'car') $o['note'] = $t['note'];
    if ($level === 'full' || $level === 'own') { $ids = []; $wed = false; foreach ($all as $r) if ($r['kind'] === 'doc') { if ($r['cat'] === 'wed') $wed = true; else $ids[(int)$r['num']] = 1; } $o['docs'] = ['ids' => array_keys($ids), 'wed' => $wed, 'couple_q' => task_docs_couple()]; }   // « fait » seulement : jamais l'image, jamais pour le chauffeur
    $cars = $t['car_id'] || (in_array($level, ['own', 'full'], true) && in_array($t['status'], ['run', 'back'], true)) ? task_cars() : [];
    if ($t['car_id'] && ($c = array_column($cars, null, 'id')[(int)$t['car_id']] ?? null)) $o['car'] = $c;
    if (in_array($level, ['own', 'full'], true) && in_array($t['status'], ['run', 'back'], true) && $cars) $o['cars'] = array_map(fn($c) => $c + ['state' => function_exists('veh_state') ? veh_state($c['id']) : null], $cars);
    $o['recs'] = array_values(array_map(fn($r) => ['id' => (int)$r['id'], 'kind' => $r['kind'], 'by' => $r['by_name'], 'num' => $r['num'] === null ? null : (int)$r['num'], 'amount' => $r['amount'] === null ? null : (int)$r['amount'], 'cur' => $r['cur'], 'cat' => $r['cat'], 'body' => $r['body'],
        'data' => $r['data'] && ($level === 'full' || !str_starts_with((string)$r['kind'], 'odo')) ? json_decode((string)$r['data'], true) : null, 'file' => $r['file'] ? (int)$r['file'] : null, 'lat' => $level === 'own' || $r['lat'] === null ? null : (float)$r['lat'], 'lng' => $level === 'own' || $r['lng'] === null ? null : (float)$r['lng'], 'at' => $r['created_at'], 'done' => $r['done_at']], $recs));
    if ($level === 'full') $o['flags'] = task_flags($t, $all);
    return $o;
}
/** Direction : dossiers par état, les plus anciens à valider d'abord. */
function task_list(string $status, int $limit = 60): array {
    ensure_task_schema();
    $ord = $status === 'ok' ? 'ok_at DESC' : ($status === 'sent' ? 'sent_at' : 'started_at DESC');
    return array_map(function ($t) { $v = task_view($t, 'full'); $s = ['exp' => 0, 'files' => 0, 'stars' => null, 'pay' => null, 'pay_c' => null]; foreach ($v['recs'] as $r) { if ($r['kind'] === 'exp') $s['exp'] += $r['amount']; if ($r['file']) $s['files']++; if ($r['kind'] === 'rate') $s['stars'] = $r['num']; if ($r['kind'] === 'pay') { $s['pay'] = $r['cat']; $s['pay_c'] = $r['amount']; } } unset($v['recs']); return $v + ['sum' => $s]; },
        q("SELECT * FROM app_task WHERE status=? ORDER BY $ord LIMIT " . $limit, [$status])->fetchAll());
}
function task_counts(): array { ensure_task_schema(); $o = ['sent' => 0, 'back' => 0, 'run' => 0, 'ok' => 0]; foreach (q('SELECT status, COUNT(*) c FROM app_task GROUP BY status')->fetchAll() as $r) $o[$r['status']] = (int)$r['c']; return $o; }
/** Chauffeur : services d'un autre jour à terminer ou renvoyés par la direction. */
function task_open_for(array $u, string $day): array {
    ensure_task_schema();
    return array_map(fn($t) => array_diff_key(task_view($t, 'stage'), ['level' => 1]) + ['note' => $t['status'] === 'back' ? $t['note'] : ''],
        array_values(array_filter(q("SELECT * FROM app_task WHERE who=? AND (status='back' OR (status='run' AND day<>?)) ORDER BY day DESC LIMIT 12", [tc_label($u), $day])->fetchAll(), fn($t) => task_level($u, $t) === 'own')));
}

/* ---------- Écriture ---------- */
function task_rec(array $u, string $ev, string $kind, string $cid, array $x = []): int {
    $pos = $x['pos'] ?? null; $by = (string)($x['by'] ?? tc_label($u));
    if (!empty($u['_actor'])) { $a = $u['_actor']; $by = 'Direction · ' . tc_label($a); $x['data'] = array_merge((array)($x['data'] ?? []), ['dir' => (string)$a['username'], 'dir_id' => (int)$a['id']]); $pos = null; }   // fait par la direction à la place du chauffeur : son nom et l'heure restent, la position du téléphone de la direction n'est jamais celle du service
    q('INSERT INTO app_rec (ev,uid,by_name,kind,num,amount,cur,cat,body,data,file,lat,lng,cid,done_at,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [$ev, (int)$u['id'], mb_substr($by, 0, 80), $kind, $x['num'] ?? null, $x['amount'] ?? null, $x['cur'] ?? '', $x['cat'] ?? '', mb_substr((string)($x['body'] ?? ''), 0, 1000),
        isset($x['data']) ? json_encode($x['data'], JSON_UNESCAPED_UNICODE) : null, $x['file'] ?? null, $pos['lat'] ?? null, $pos['lng'] ?? null, $cid, $u['_done_at'] ?? null, gmdate('Y-m-d H:i:s')]);
    return (int)db()->lastInsertId();
}
function task_text($v, int $max = 600): string { return trim(mb_substr(strip_tags(is_scalar($v) ? (string)$v : ''), 0, $max)); }
/** « 1 250,50 » → 125050. null si vide. */
function task_amount($v): ?int {
    $s = str_replace([' ', "\u{a0}", "\u{202f}"], '', trim(is_scalar($v) ? (string)$v : '')); if ($s === '') return null;
    if (!preg_match('/^\d{1,7}([.,]\d{1,2})?$/', $s)) throw new TaskError('amount');
    return (int)round((float)str_replace(',', '.', $s) * 100);
}
function task_km($v): int {
    $s = preg_replace('/[\s.,\x{a0}\x{202f}]/u', '', is_scalar($v) ? (string)$v : '');
    if (!preg_match('/^\d{1,7}$/', (string)$s) || (int)$s < 1) throw new TaskError('km');
    return (int)$s;
}
/** Une action du chauffeur. Tout ou rien : la photo, la ligne et le passage d'étape vont ensemble. Retourne le dossier à jour. */
function task_do(array $u, string $ev, string $act, array $in, ?array $pos): array {
    ensure_task_schema();
    if (function_exists('veh_schema')) veh_schema(); if (function_exists('bank_ensure')) bank_ensure();   // jamais de CREATE TABLE au milieu d'une transaction (MariaDB la fermerait)
    $actor = null;
    if (app_role($u) !== 'driver') { if (!task_proxy_ok($u)) throw new TaskError('forbidden', 403); $actor = $u; }   // direction : agit au nom du chauffeur assigné (voir plus bas)
    if (!preg_match('/^SV-[A-Z0-9]{7}(-out|-back|-co)?$/', $ev)) throw new TaskError('notfound', 404);
    $cid = (string)($in['cid'] ?? ''); if (!preg_match('/^[A-Za-z0-9-]{8,36}$/', $cid)) throw new TaskError('cid');
    $cid = (int)$u['id'] . ':' . $cid;
    $ago = (int)($in['ago'] ?? 0); $done = $ago > 90 && $ago < 7 * 86400 ? gmdate('Y-m-d H:i:s', time() - $ago) : null;   // fait sans réseau, reçu plus tard : les deux heures restent (durée écoulée, donc indépendante de l'horloge du téléphone)
    $t = task_get($ev); $s = task_service($ev, $t);
    if (!$s) throw new TaskError('notfound', 404);
    if ($actor) {   // le dossier, les gains et le chauffeur restent ceux du chauffeur assigné ; chaque ligne porte le nom de la direction et l'heure
        $drv = task_driver((string)($s['who'] ?? ''));
        if (!$drv) throw new TaskError('nodriver', 409);
        $u = $drv + ['_actor' => $actor]; $pos = null;
    }
    $u['_done_at'] = $done;
    $by = $actor ?? $u;
    if (($s['who'] ?? '') === '' || $s['who'] !== tc_label($u)) throw new TaskError('notmine', 403);
    if ($o = q('SELECT ev FROM app_rec WHERE cid=?', [$cid])->fetch()) { if ($o['ev'] !== $ev || !$t) throw new TaskError('cid'); return $t; }   // déjà reçu : le réseau avait coupé avant la réponse
    $kind = (string)$s['kc']; $flow = task_flow($t ? (string)$t['kind'] : $kind); $after = [];
    if ($act === 'start') {
        if ($t) return $t;
        if ($s['state'] === 'done') throw new TaskError('done', 409);
        if (!empty($s['gone'])) throw new TaskError('notfound', 404);
    } else {
        if (!$t) throw new TaskError('notstarted', 409);
        if (!in_array($t['status'], ['run', 'back'], true)) throw new TaskError('locked', 409);
    }
    $back = $t && $t['status'] === 'back'; $stage = (string)($t['stage'] ?? '');
    $dv = (int)($in['dv'] ?? 0) >= 2;   // l'application connaît l'étape « documents »
    $lskip = !$dv && TASK_DOCS_LEGACY_OK && $act === 'arrive' && $stage === 'docs' && !$back;   // vieille application : elle ne peut pas la faire ; passe, signalé
    if ($lskip) $stage = 'road';
    $cold = $act === 'car' && (int)($in['dv'] ?? 0) < 3 && $t && $stage === 'road' && $t['km_end'] === null && !$back && in_array('car', $flow, true) && !task_car_done($ev);   // application d'avant : elle envoie l'état de la voiture avant la route ; gardé, sans changer d'étape
    $need = function (string $st) use ($stage, $back, $flow) { if (!in_array($st, $flow, true)) throw new TaskError('order', 409); if ($stage !== $st && !$back) throw new TaskError('order', 409); };
    $next = fn(string $st) => $st === 'odo_end' && task_car_done($ev) ? 'close' : $flow[array_search($st, $flow, true) + 1];
    $img = (string)($in['img'] ?? ''); $photo = function (string $k, bool $must = true) use ($u, $ev, $img) { if ($img === '') { if ($must) throw new TaskError('img_none'); return null; } return app_file_put($u, $k, $ev, $img); };
    if (in_array($act, ['manifest', 'odo_start', 'car', 'odo_end'], true) && !$cold) $need($act);   // l'ordre d'abord : une étape hors de son tour répond « order », quel que soit ce qui manque
    $car = null;
    if ($act === 'odo_start' && ($cars = task_cars())) { $car = (int)($in['car'] ?? 0); if (!in_array($car, array_column($cars, 'id'), true)) throw new TaskError('car_pick'); }   // fiche des voitures : le compteur appartient à UNE voiture
    /* contrôles des champs avant d'écrire quoi que ce soit */
    $km = null;
    if ($act === 'odo_start' || $act === 'odo_end') {
        $need($act); $km = task_km($in['km'] ?? '');
        if ($act === 'odo_end' && $km < (int)$t['km_start']) throw new TaskError('km_less');
        if ($act === 'odo_start' && $back && $t['km_end'] !== null && $km > (int)$t['km_end']) throw new TaskError('km');
    }
    $mark = $km !== null && !$back ? task_km_gate($u, $ev, $cid, $act, $km, $t, $car) : [];   // dossier renvoyé : la voiture a roulé depuis, pas de comparaison
    if ($act === 'car' && ($new = (int)($in['car'] ?? 0)) && $new !== (int)$t['car_id']) {   // voiture corrigée à l'étape voiture : le compteur de départ est recomparé avec CETTE voiture
        if (!in_array($new, array_column(task_cars(), 'id'), true)) throw new TaskError('car_pick');
        if (!$back && $t['km_start'] !== null) $mark = task_km_gate($u, $ev, $cid, 'odo_start', (int)$t['km_start'], $t, $new);
        $car = $new;
    }
    $p = db(); $own = !$p->inTransaction(); if ($own) $p->beginTransaction();
    try {
        $move = function (string $from, array $set = []) use ($ev, $u, $next, $back) {   // l'étape n'avance que si personne ne l'a déjà fait avancer
            $sql = ['uid=?', 'who=?']; $a = [(int)$u['id'], tc_label($u)];
            if (!$back) { $sql[] = 'stage=?'; $a[] = $next($from); }
            foreach ($set as $k => $v) { $sql[] = "$k=?"; $a[] = $v; }
            $a[] = $ev; $w = ''; if (!$back) { $w = ' AND stage=?'; $a[] = $from; }
            if (q('UPDATE app_task SET ' . implode(',', $sql) . ' WHERE ev=?' . $w, $a)->rowCount() !== 1) throw new TaskError('order', 409);
        };
        switch ($act) {
            case 'start':
                $snap = array_intersect_key($s, array_flip(['time', 'client', 'phone', 'pax', 'from', 'to', 'label', 'hotel', 'ref', 'km', 'vehicle', 'flat', 'flng', 'tlat', 'tlng', 'kc', 'day', 'flight']));
                task_rec($u, $ev, 'start', $cid, ['pos' => $pos]);
                q('INSERT INTO app_task (ev,kind,uid,who,day,stage,status,snap,started_at) VALUES (?,?,?,?,?,?,?,?,?)', [$ev, $kind, (int)$u['id'], tc_label($u), $s['day'], $flow[0], 'run', json_encode($snap, JSON_UNESCAPED_UNICODE), gmdate('Y-m-d H:i:s')]);
                if ($s['state'] === 'todo') $after[] = fn() => app_set_state($s, 'doing', $by['username'], $pos);
                break;
            case 'doc':
                $need('docs'); $n = (int)($in['n'] ?? 0); $ty = (string)($in['ty'] ?? 'id');
                if ($n < 1 || $n > TASK_DOC_MAX || !in_array($ty, ['id', 'wed'], true)) throw new TaskError('doc_bad');
                $f = $photo($ty === 'wed' ? 'wed' : 'idc');   // une photo reprise s'ajoute : la plus récente compte, rien ne s'efface
                task_rec($u, $ev, 'doc', $cid, ['num' => $n, 'cat' => $ty, 'file' => $f]); break;
            case 'docs_done':
                $need('docs'); $pax = (int)($in['pax'] ?? 0); if ($pax < 1 || $pax > TASK_DOC_MAX) throw new TaskError('doc_bad');
                $have = []; $wed = false;
                foreach (q("SELECT num,cat FROM app_rec WHERE ev=? AND kind='doc'", [$ev])->fetchAll() as $r) { if ($r['cat'] === 'wed') $wed = true; else $have[(int)$r['num']] = 1; }
                $miss = []; for ($i = 1; $i <= $pax; $i++) if (!isset($have[$i])) $miss[] = $i;
                $couple = task_docs_couple() && !empty($in['couple']) && $in['couple'] !== 'false'; $gap = task_text($in['text'] ?? '', 300); $short = $miss || ($couple && !$wed);
                if ($short && mb_strlen($gap) < 3) throw new TaskError($miss ? 'docs_miss' : 'docs_wed');   // obligatoire : on ne passe qu'en disant pourquoi, et la direction le sait
                task_rec($u, $ev, 'docs', $cid, ['num' => $pax, 'body' => $short ? $gap : '', 'data' => ['couple' => $couple, 'wed' => $wed, 'miss' => $miss, 'gap' => $short]]); $move('docs');
                if ($short) $after[] = fn() => app_report($u, $s, 'docs', '');   // pas le motif ni de nom dans l'avis : la direction le lit dans le dossier
                break;
            case 'manifest':
                $need('manifest'); task_rec($u, $ev, 'manifest', $cid, ['file' => $photo('manifest'), 'pos' => $pos]); $move('manifest'); break;
            case 'odo_start': case 'odo_end':
                $f = $photo('odo'); task_rec($u, $ev, $act, $cid, ['num' => $km, 'file' => $f, 'pos' => $pos] + ($mark ? ['data' => $mark] : [])); $move($act, $act === 'odo_start' ? ['km_start' => $km, 'car_id' => $car] : ['km_end' => $km]);
                if ($act === 'odo_end' && task_car_done($ev) && function_exists('veh_log')) veh_log($u, $ev, 'end', ['km' => $km, 'km_photo' => $f, 'car_id' => $t['car_id'] === null ? null : (int)$t['car_id']]);
                break;
            case 'car':
                if (!$cold) $need('car'); $c = [];
                foreach (TASK_CHECKS as $k) { $v = $in['checks'][$k] ?? null; if (!in_array($v, [0, 1, 2], true)) throw new TaskError('checks'); $c[$k] = $v; }
                $txt = task_text($in['text'] ?? ''); if (in_array(2, $c, true) && $txt === '') throw new TaskError('car_note');
                $vc = $car ?? ($t['car_id'] === null ? null : (int)$t['car_id']); $was = $vc && function_exists('veh_state') ? (veh_state($vc)['checks'] ?? []) : [];
                $f = $photo('veh', false); task_rec($u, $ev, 'car', $cid, ['data' => $c, 'body' => $txt, 'file' => $f, 'pos' => $pos]);
                if (!$cold) $move('car', $car ? ['car_id' => $car] : []); elseif ($car) q('UPDATE app_task SET car_id=? WHERE ev=?', [$car, $ev]);
                if ($mark) task_rec($u, $ev, 'km_mark', $cid . ':m', ['data' => $mark]);
                if (function_exists('veh_log')) {   // départ puis arrivée, avec la voiture confirmée ici : le dernier relevé de la fiche reste celui de l'arrivée
                    $od = fn(string $k) => (int)(q('SELECT file FROM app_rec WHERE ev=? AND kind=? ORDER BY id DESC LIMIT 1', [$ev, $k])->fetch()['file'] ?? 0);
                    veh_log($u, $ev, 'start', ['km' => (int)$t['km_start'], 'km_photo' => $od('odo_start'), 'note' => $txt, 'car_id' => $vc] + $c);
                    if ($t['km_end'] !== null) veh_log($u, $ev, 'end', ['km' => (int)$t['km_end'], 'km_photo' => $od('odo_end'), 'car_id' => $vc]);
                }
                if (array_filter(TASK_CHECKS, fn($k) => $c[$k] === 2 && ($was[$k] ?? 0) !== 2)) $after[] = fn() => app_report($u, $s, 'car', $txt);   // une panne déjà connue et seulement confirmée ne réalerte pas
                break;
            case 'photo': task_rec($u, $ev, 'photo', $cid, ['file' => $photo('trip'), 'body' => task_text($in['text'] ?? ''), 'pos' => $pos]); break;
            case 'comment': $txt = task_text($in['text'] ?? ''); if ($txt === '') throw new TaskError('text'); task_rec($u, $ev, 'comment', $cid, ['body' => $txt, 'pos' => $pos]); break;
            case 'collab':   // commission de collaboration (boutique, bazar) : seulement excursions et attractions ; même déclaration et même validation que dans Gains, liée à ce service
                if (($t['kind'] ?? '') !== 'exc' || !function_exists('bank_collab_declare')) throw new TaskError('collab_kind', 409);
                $ct = task_text($in['text'] ?? '', 80); $ca = task_amount($in['amount'] ?? '');
                if (mb_strlen($ct) < 2) throw new TaskError('collab_concept'); if (!$ca || $ca < 100) throw new TaskError('collab_amount');
                bank_ensure();
                if (q("SELECT 1 FROM bank_collab WHERE ev=? AND received_c=? AND LOWER(concept)=? AND status<>'no'", [$ev, $ca, mb_strtolower($ct)])->fetch()) throw new TaskError('collab_dup', 409);   // pas deux fois la même sans le vouloir
                task_rec($u, $ev, 'collab', $cid, ['amount' => $ca, 'cur' => 'MAD', 'body' => $ct, 'pos' => $pos]);
                [$okc, $ec] = bank_collab_declare($u, $ev, $ct, $ca); if (!$okc) throw new TaskError('collab');
                break;
            case 'expense':
                $cat = (string)($in['cat'] ?? ''); if (!in_array($cat, TASK_EXP, true)) throw new TaskError('cat');
                $a = task_amount($in['amount'] ?? ''); if (!$a) throw new TaskError('amount');
                task_rec($u, $ev, 'exp', $cid, ['amount' => $a, 'cur' => 'MAD', 'cat' => $cat, 'body' => task_text($in['text'] ?? ''), 'file' => $photo('receipt', $cat !== 'parking'), 'pos' => $pos]); break;   // un gardien de parking ne donne pas toujours de ticket : accepté, mais signalé
            case 'arrive':
                if ($lskip && q("UPDATE app_task SET stage='road' WHERE ev=? AND stage='docs'", [$ev])->rowCount() === 1) { task_rec($u, $ev, 'docs', $cid . ':d', ['num' => 0, 'data' => ['legacy' => true, 'gap' => true]]); $after[] = fn() => app_report($u, $s, 'docs', ''); }
                $need('road'); $d = null;
                if ($pos && isset($s['tlat'], $s['tlng'])) $d = (int)round(app_dist_m($pos['lat'], $pos['lng'], (float)$s['tlat'], (float)$s['tlng']));
                task_rec($u, $ev, 'arrive', $cid, ['num' => $d, 'pos' => $pos]); $move('road'); break;
            case 'send':
                if ($stage !== 'close') throw new TaskError('order', 409);
                $tip = task_amount($in['tip'] ?? ''); $cur = in_array($in['cur'] ?? 'MAD', TASK_CUR, true) ? (string)($in['cur'] ?? 'MAD') : 'MAD';
                $st = (int)($in['stars'] ?? 0); if ($st < 0 || $st > 5) throw new TaskError('stars');
                $txt = task_text($in['text'] ?? '');
                if (!q("SELECT 1 FROM app_rec WHERE ev=? AND kind='pay'", [$ev])->fetch()) {   // dernier contrôle : le paiement. Un service renvoyé puis complété ne le redemande pas.
                    if (isset($in['pay'])) {
                        $ref = (string)(((json_decode((string)$t['snap'], true) ?: [])['ref'] ?? '') ?: substr($ev, 0, 10));
                        $py = task_pay_check($ref, (string)$in['pay'], $in['pay_amount'] ?? '', task_text($in['pay_text'] ?? '', 300));
                        task_rec($u, $ev, 'pay', $cid . ':p', ['cat' => $py['cat'], 'amount' => $py['amount'], 'cur' => $py['cur'], 'body' => $py['body'], 'data' => $py['data'], 'pos' => $pos]);
                        if ($py['short']) $after[] = function () use ($u, $s, $ev, $py) { foreach (app_bosses() as $b) if (tc_sees_money($b)) app_notify((int)$b['id'], 'unpaid', app_t('unpaid', app_lang_of($b), tc_label($u)), app_summary($s) . ' · ' . ($py['cat'] === 'unpaid' ? 'non payé' : 'encaissement partiel'), $ev, 'unp:' . $ev . ':' . $b['id'], tc_label($u)); };
                    } elseif (!TASK_PAY_LEGACY_OK) throw new TaskError('pay');
                }
                if ($tip) task_rec($u, $ev, 'tip', $cid . ':t', ['amount' => $tip, 'cur' => $cur]);
                if ($st) task_rec($u, $ev, 'rate', $cid . ':r', ['num' => $st, 'body' => $txt]); elseif ($txt !== '') task_rec($u, $ev, 'comment', $cid . ':c', ['body' => $txt]);
                task_rec($u, $ev, 'sent', $cid, ['pos' => $pos]);
                if (q("UPDATE app_task SET status='sent', sent_at=?, uid=?, who=? WHERE ev=? AND status=?", [gmdate('Y-m-d H:i:s'), (int)$u['id'], tc_label($u), $ev, $t['status']])->rowCount() !== 1) throw new TaskError('locked', 409);
                if ($s['state'] !== 'done') $after[] = fn() => app_set_state($s, 'done', $by['username'], $pos, 'manual');
                $after[] = function () use ($u, $s, $ev) { foreach (app_bosses() as $b) if (tc_sees_money($b)) app_notify((int)$b['id'], 'review', app_t('review', app_lang_of($b), tc_label($u)), app_summary($s), $ev, 'rev:' . $ev . ':' . $b['id'] . ':' . bin2hex(random_bytes(3)), tc_label($u)); };
                break;
            default: throw new TaskError('unknown', 404);
        }
        if ($own) $p->commit();
    } catch (Throwable $e) {
        if ($own && $p->inTransaction()) $p->rollBack();
        if (!$e instanceof TaskError && q('SELECT 1 FROM app_rec WHERE cid=?', [$cid])->fetch() && ($t = task_get($ev))) return $t;   // deux envois identiques au même instant : le premier a gagné
        throw $e;
    }
    if ($actor) audit('service_direction', ['id' => (int)$actor['id'], 'username' => (string)$actor['username']], 'booking', substr($ev, 0, 10), $ev . ' · ' . $act . ' · pour ' . tc_label($u));
    foreach ($after as $f) try { $f(); } catch (Throwable $e) { error_log('task_do after: ' . $e->getMessage()); }
    app_rev_bump();
    return task_get($ev);
}
/** La direction valide (définitif) ou renvoie avec un motif. $by : ['id','name','username'] ; $in : champs éventuels du module des gains. */
function task_review(array $by, string $ev, string $do, string $note, array $in = []): array {
    ensure_task_schema(); foreach (['bank_schema', 'ensure_bank_schema'] as $f) if (function_exists($f)) $f();   // idem
    $t = task_get($ev); if (!$t) throw new TaskError('notfound', 404);
    if ($t['status'] !== 'sent') throw new TaskError('locked', 409);
    $note = task_text($note, 500); if (!in_array($do, ['ok', 'back'], true)) throw new TaskError('unknown', 404);
    if ($do === 'back' && $note === '') throw new TaskError('text');
    $me = (string)preg_replace('/^cal:/', '', (string)($by['username'] ?? ''));
    $same = $do === 'ok' && $me !== '' && q('SELECT 1 FROM app_rec WHERE ev=? AND data LIKE ?', [$ev, '%"dir":' . json_encode($me) . '%'])->fetch();   // la même personne a rempli à la place du chauffeur puis valide : permis, mais écrit dans le dossier
    $now = gmdate('Y-m-d H:i:s'); $p = db(); $p->beginTransaction();
    try {
        if (q('UPDATE app_task SET status=?, note=?, ok_at=?, ok_by=? WHERE ev=? AND status=?', [$do, $note, $do === 'ok' ? $now : null, $do === 'ok' ? mb_substr($by['name'], 0, 80) : '', $ev, 'sent'])->rowCount() !== 1) throw new TaskError('locked', 409);
        if ($do === 'ok' && function_exists('bank_task_value') && ($e = bank_task_value($ev, $in, $by))) throw new TaskError($e);
        task_rec(['id' => 0, 'name' => $by['name'], 'username' => $by['username']], $ev, $do, 'rv:' . bin2hex(random_bytes(12)), ['body' => $note] + ($same ? ['data' => ['same' => $me]] : []));
        if ($do === 'ok' && function_exists('bank_task_approved')) bank_task_approved(task_get($ev), $by);
        $p->commit();
    } catch (Throwable $e) { if ($p->inTransaction()) $p->rollBack(); throw $e; }
    audit($do === 'ok' ? 'service_valide' : 'service_renvoye', ['id' => $by['id'] ?? null, 'username' => $by['username']], 'booking', substr($ev, 0, 10), $ev . ($same ? ' · rempli et validé par la même personne' : '') . ($note !== '' ? ' : ' . $note : ''));
    $s = json_decode((string)$t['snap'], true) ?: []; $d = q('SELECT * FROM cal_users WHERE id=? AND active=1', [$t['uid']])->fetch();
    if ($d) app_notify((int)$d['id'], $do === 'ok' ? 'approved' : 'returned', app_t($do === 'ok' ? 'approved' : 'returned', app_lang_of($d), trim(($s['time'] ?? '') . ' ' . ($s['from'] ?? $s['label'] ?? ''))), $note, $ev, 'rvd:' . $ev . ':' . bin2hex(random_bytes(3)), $by['name']);
    app_rev_bump();
    if ($do === 'ok' && function_exists('booking_collect_from_task')) { try { booking_collect_from_task((string)(($s['ref'] ?? '') ?: substr($ev, 0, 10)), ['id' => $by['id'] ?? null, 'username' => (string)$by['username'], 'name' => (string)$by['name']]); } catch (Throwable $e) {} }   // le chauffeur a tout encaissé : la réservation passe « solde encaissé »
    return task_get($ev);
}

/** Plan de suppression des pièces d'identité (NON activé : la règle de Mohamed est que rien ne s'efface).
    Active seulement si cfg()['docs_keep_days'] est un nombre > 0 ; ne supprime que le fichier sur disque, la ligne reste (trace). $dry : compte sans rien effacer. Aucun appel automatique pour l'instant. */
function task_docs_purge(?int $days = null, bool $dry = true): int {
    ensure_task_schema(); $days ??= (int)(cfg()['docs_keep_days'] ?? 0); if ($days < 1) return 0;
    $cut = gmdate('Y-m-d H:i:s', time() - $days * 86400); $n = 0;
    foreach (q("SELECT * FROM app_file WHERE kind IN ('idc','wed') AND created_at<?", [$cut])->fetchAll() as $f) {
        $p = app_file_path((string)$f['name']); if (!$p) continue; $n++;
        if (!$dry) { @unlink($p); audit('doc_purge', null, 'booking', substr((string)$f['ev'], 0, 10), (string)$f['ev'] . ' · fichier ' . (int)$f['id']); }
    }
    return $n;
}
