<?php
declare(strict_types=1);
/* Offres flash : un prix réduit, pour un service et une période, avec un compte à rebours facultatif.
   Quatre catégories : logements (acc), excursions (exc), transferts (trf) et voitures avec chauffeur (chauf).
   Une offre = un document `flash`. Le serveur seul calcule le prix : la web lit les mêmes règles (flash.js) pour l'affichage,
   mais le montant payé est toujours celui d'ici. Jamais de cumul : le meilleur pourcentage l'emporte, y compris face à la
   promotion fixe d'une excursion ; les codes promo s'appliquent ensuite sur le prix de l'offre, comme avant.
   Période (from, to) = jours du séjour ou de la sortie concernés. until = fin de la vente (compte à rebours), heure du Maroc. */

const FLASH_CATS = ['acc' => 'Logements', 'exc' => 'Excursions', 'trf' => 'Transferts', 'chauf' => 'Voitures avec chauffeur'];
const FLASH_MAX_PCT = 80;

function flash_can(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'manager'], true); }
/** Heure du Maroc en décalage fixe : +01 toute l'année, +00 pendant le ramadan. Ne dépend pas de la base de fuseaux du serveur, parfois ancienne. */
const FLASH_RAMADAN = [['2027-02-08', '2027-03-09'], ['2028-01-28', '2028-02-26'], ['2029-01-16', '2029-02-14'], ['2030-01-05', '2030-02-03'], ['2030-12-26', '2031-01-24']];
function flash_tz(?string $date = null): DateTimeZone {
    $d = $date ?? gmdate('Y-m-d');
    foreach (FLASH_RAMADAN as [$a, $b]) if ($d >= $a && $d <= $b) return new DateTimeZone('+00:00');
    return new DateTimeZone('+01:00');
}
/** Instant de fin à partir d'une heure locale « 2027-01-02T23:59 » (heure du Maroc) ; null si absente ou invalide. */
function flash_until_dt(string $s): ?DateTime {
    if (!preg_match('/^(\d{4}-\d{2}-\d{2})[T ]([01]\d|2[0-3]):([0-5]\d)$/', $s, $m) || !checkdate((int)substr($m[1], 5, 2), (int)substr($m[1], 8, 2), (int)substr($m[1], 0, 4))) return null;
    return new DateTime($m[1] . ' ' . $m[2] . ':' . $m[3], flash_tz($m[1]));
}
/** Nettoie une offre reçue du navigateur. Retourne [offre, null] ou [null, message]. */
function flash_clean(array $in, array $old = []): array {
    $d = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4));
    $cat = (string)($in['cat'] ?? '');
    if (!isset(FLASH_CATS[$cat])) return [null, 'Catégorie inconnue.'];
    $item = $cat === 'chauf' ? '' : trim((string)($in['item'] ?? '')); $unit = trim((string)($in['unit'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9_-]{0,60}$/', $item) || !preg_match('/^[A-Za-z0-9_-]{0,60}$/', $unit)) return [null, 'Service invalide.'];
    if (in_array($cat, ['acc', 'exc'], true) && $item === '') return [null, 'Choisissez le service.'];
    $from = (string)($in['from'] ?? ''); $to = (string)($in['to'] ?? '');
    if (!$d($from) || !$d($to) || $to < $from) return [null, 'Choisissez les dates de l\'offre.'];
    if (nights_between($from, $to) > 400) return [null, 'Période trop longue (400 jours au plus).'];
    $mode = ($in['mode'] ?? '') === 'fix' ? 'fix' : 'pct';
    $v = round((float)($in['v'] ?? 0), 2);
    if ($mode === 'pct' && ($v < 1 || $v > FLASH_MAX_PCT)) return [null, 'Le pourcentage doit être entre 1 et ' . FLASH_MAX_PCT . '.'];
    if ($mode === 'fix' && !in_array($cat, ['acc', 'exc'], true)) return [null, 'Un prix fixe n\'est possible que pour un logement ou une excursion.'];
    if ($mode === 'fix' && ($v <= 0 || $v > 1000000)) return [null, 'Prix invalide.'];
    $timer = !empty($in['timer']); $until = trim((string)($in['until'] ?? ''));
    if ($timer && !flash_until_dt($until)) return [null, 'Choisissez la fin du compte à rebours.'];
    if (!$timer) $until = '';
    $label = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F<>]+/u', ' ', (string)($in['label'] ?? ''))), 0, 60);
    $min = max(1, min(30, (int)($in['min'] ?? 1))); $pax = max(0, min(20, (int)($in['pax'] ?? 0)));
    if ($cat !== 'acc') { $min = 1; $pax = 0; }
    $img = trim((string)($in['img'] ?? '')); if (!preg_match('/^[A-Za-z0-9_\/.-]{0,80}$/', $img) || str_contains($img, '..')) return [null, 'Image invalide.'];
    $o = ['cat' => $cat, 'item' => $item, 'unit' => $cat === 'acc' ? $unit : '', 'from' => $from, 'to' => $to, 'mode' => $mode, 'v' => $v, 'timer' => $timer, 'until' => $until, 'label' => $label, 'on' => !empty($in['on']),
          'min' => $min, 'pax' => $pax, 'tr' => !empty($in['tr']), 'web' => !empty($in['web']), 'fam' => !empty($in['fam']), 'np' => !empty($in['np']), 'img' => $img,
          'o' => (int)($old['o'] ?? time())];
    return [$o, null];
}
function flash_all(): array {
    $o = [];
    foreach (q("SELECT id,data FROM docs WHERE kind='flash' ORDER BY ord, id")->fetchAll() as $r) {
        $d = json_decode($r['data'], true); if (!is_array($d)) continue;
        $d['id'] = $r['id']; $o[] = $d;
    }
    return $o;
}
/** L'offre est ouverte à la vente maintenant : activée, et (sans compte à rebours ou avant la fin). */
function flash_live(array $o, ?DateTime $now = null): bool {
    if (empty($o['on'])) return false;
    if (empty($o['timer'])) return true;
    $e = flash_until_dt((string)($o['until'] ?? '')); if (!$e) return false;
    return ($now ?? new DateTime('now', flash_tz())) <= $e;
}
/** Pourcentage de remise de l'offre sur un prix de base (en MAD). Prix fixe : écart avec le prix de base, jamais négatif. */
function flash_pct_of(array $o, float $base): float {
    if (($o['mode'] ?? 'pct') === 'fix') return $base > 0 ? max(0.0, min((float)FLASH_MAX_PCT, 100 * (1 - (float)$o['v'] / $base))) : 0.0;
    return (float)$o['v'];
}
/** Meilleure offre en cours pour un service et un jour (celle qui baisse le plus le prix de base). Liste facultative pour les tests. */
function flash_best(string $cat, string $item, string $unit, string $date, float $base, ?array $all = null, ?DateTime $now = null, ?int $nights = null, ?int $guests = null): ?array {
    $best = null; $bp = 0.0;
    foreach ($all ?? flash_all() as $o) {
        if (($o['cat'] ?? '') !== $cat || !flash_live($o, $now) || $date < ($o['from'] ?? '') || $date > ($o['to'] ?? '')) continue;
        if (($o['item'] ?? '') !== '' && ($o['item'] ?? '') !== $item) continue;
        if ($cat === 'acc' && ($o['unit'] ?? '') !== '' && ($o['unit'] ?? '') !== $unit) continue;
        if ($nights !== null && $nights < (int)($o['min'] ?? 1)) continue;   // séjour trop court pour l'offre
        if ($guests !== null && (int)($o['pax'] ?? 0) > 0 && $guests > (int)$o['pax']) continue;   // trop de personnes pour l'offre
        $p = flash_pct_of($o, $base);
        if ($p > $bp + 1e-9) { $best = $o; $bp = $p; }
    }
    return $best ? $best + ['pct' => $bp] : null;
}
/** Prix en centimes après remise : même formule que la web (flash.js). */
function flash_cents(float $mad, float $pct): int { return (int)round($mad * (100 - $pct)); }
/** Séjour avec offres : recalcule chaque nuit. Retourne ['total_c', 'nights_c', 'flash' => [[date, id, pct]]]. */
function flash_stay(array $stay, string $acc, string $unit, string $a, ?array $all = null, ?int $guests = null): array {
    $all = $all ?? flash_all(); $tot = 0; $L = []; $F = []; $N = count($stay['nights_c']); $tr = false; $fam = false; $np = false;
    foreach ($stay['nights_c'] as $i => $c) {
        $d = ics_add_days($a, $i); $base = $c / 100;
        $o = flash_best('acc', $acc, $unit, $d, $base, $all, null, $N, $guests);
        if ($o) {
            $n = ($o['mode'] === 'fix') ? (int)round((float)$o['v'] * 100) : flash_cents($base, (float)$o['v']);
            if ($n < $c) { $F[] = ['d' => $d, 'id' => (string)$o['id'], 'pct' => round(100 * (1 - $n / $c), 1)]; $c = $n; if (!empty($o['tr'])) $tr = true; if (!empty($o['fam'])) $fam = true; if (!empty($o['np'])) $np = true; }
        }
        $L[] = $c; $tot += $c;
    }
    return ['total_c' => $tot, 'nights_c' => $L, 'flash' => $F, 'flash_tr' => $tr, 'flash_fam' => $fam, 'flash_np' => $np] + $stay;
}
/** Remise sur un total de transfert ou de chauffeur, à la date du service. Retourne [centimes, offre|null]. */
function flash_total(string $cat, string $item, string $date, int $cents, ?array $all = null): array {
    $o = flash_best($cat, $item, '', $date, $cents / 100, $all);
    return $o ? [flash_cents($cents / 100, (float)$o['pct']), $o] : [$cents, null];
}
/** Version publique pour le site : seulement ce qui sert à afficher et calculer. Jamais l'auteur ni l'historique. */
function flash_public(): array {
    $now = new DateTime('now', flash_tz()); $out = [];
    foreach (flash_all() as $o) {
        if (!flash_live($o, $now) || ($o['to'] ?? '') < $now->format('Y-m-d')) continue;
        $e = flash_until_dt((string)($o['until'] ?? ''));
        $out[] = ['id' => $o['id'], 'cat' => $o['cat'], 'item' => $o['item'], 'unit' => $o['unit'] ?? '', 'from' => $o['from'], 'to' => $o['to'], 'mode' => $o['mode'], 'v' => $o['v'],
                  'until' => !empty($o['timer']) && $e ? $e->format('c') : '', 'label' => (string)($o['label'] ?? ''),
                  'min' => (int)($o['min'] ?? 1), 'pax' => (int)($o['pax'] ?? 0), 'tr' => !empty($o['tr']), 'web' => !empty($o['web']), 'fam' => !empty($o['fam']), 'np' => !empty($o['np']), 'img' => (string)($o['img'] ?? '')];
    }
    return $out;
}

/* ---------- Administration (direction : propriétaire et gérant) ---------- */
function flash_services(): array {
    $d = doc_all(); $S = ['acc' => [], 'exc' => [], 'trf' => [], 'chauf' => []];
    foreach ($d['acc'] as $a) $S['acc'][] = ['id' => $a['id'], 'n' => (string)($a['name'] ?? $a['id']), 'units' => array_map(fn($u) => ['id' => $u['id'] ?? '', 'n' => (string)($u['n'] ?? ''), 'p' => (float)($u['p'] ?? 0)], $a['units'] ?? [])];
    foreach ($d['exc'] as $x) $S['exc'][] = ['id' => $x['id'], 'n' => (string)($x['n'] ?? $x['id']), 'p' => (float)($x['p'] ?? 0), 'g' => (float)($x['g'] ?? 0), 't' => (string)($x['t'] ?? 'exc')];
    foreach ($d['fleet'] as $v) $S['trf'][] = ['id' => $v['id'], 'n' => (string)($v['n'] ?? $v['id'])];
    return $S;
}
/** Jours des autres calendriers autour de l'offre, pour choisir les dates sans se tromper : occupé, fermé, hausse, autres offres. */
function flash_calendar(string $cat, string $item, string $unit, string $from, string $to): array {
    $days = []; $mark = function (string $d, string $k) use (&$days) { $days[$d][$k] = 1; };
    $d = doc_all();
    for ($x = $from, $i = 0; $x <= $to && $i < 420; $x = ics_add_days($x, 1), $i++) {
        if ($cat === 'acc' && $item !== '') {
            $keys = $unit !== '' ? [$item . '--' . $unit] : array_map(fn($u) => $item . '--' . ($u['id'] ?? ''), array_filter((array)(array_values(array_filter($d['acc'], fn($a) => $a['id'] === $item))[0]['units'] ?? []), 'is_array'));
            $busy = $keys !== [];
            foreach ($keys as $k) { $c = $d['cal'][$k] ?? []; $has = false; foreach ($c['blocks'] ?? [] as $b) if ($x >= $b['a'] && $x < $b['b']) $has = true; if (!$has) $busy = false; }
            if ($busy) $mark($x, 'busy');
            if (px_surge((array)($d['sg']['rules'] ?? []), $x)) $mark($x, 'surge');
        }
        if ($cat === 'exc' && $item !== '' && !empty(($d['px'][exc_px_key($item, 'priv')] ?? [])['off'][$x])) $mark($x, 'closed');
    }
    return array_map(fn($v) => array_keys($v), $days);
}
function flash_data(): array {
    return ['cats' => FLASH_CATS, 'offers' => array_map(fn($o) => $o + ['live' => flash_live($o)], flash_all()), 'services' => flash_services(), 'today' => today_ma(), 'now' => (new DateTime('now', flash_tz()))->format('Y-m-d\TH:i')];
}
function flash_route(array $u, string $path, string $method): never {
    if (!flash_can($u)) {
        if ($path !== '/offres-flash' || $method !== 'GET') json_out(['error' => 'forbidden'], 403);
        http_response_code(403); shell($u, '', 'Accès refusé', '<h1>Accès refusé</h1><p>Cette page est réservée à la direction.</p>');
    }
    if ($path === '/offres-flash' && $method === 'GET') flash_page($u);
    header('Cache-Control: no-store');
    if ($path === '/offres-flash/data' && $method === 'GET') json_out(flash_data());
    if ($path === '/offres-flash/cal' && $method === 'GET') {
        $f = (string)($_GET['from'] ?? ''); $t = (string)($_GET['to'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $t) || $t < $f) json_out(['error' => 'dates'], 400);
        json_out(['days' => flash_calendar((string)($_GET['cat'] ?? ''), (string)($_GET['item'] ?? ''), (string)($_GET['unit'] ?? ''), $f, $t)]);
    }
    if ($method !== 'POST') json_out(['error' => 'introuvable'], 404);
    if (!csrf_ok($_SERVER['HTTP_X_CSRF'] ?? null)) json_out(['error' => 'Session expirée : rechargez la page.'], 403);
    $in = json_decode((string)file_get_contents('php://input'), true); if (!is_array($in)) $in = [];
    if ($path === '/offres-flash/save') {
        $id = (string)($in['id'] ?? ''); $old = $id !== '' ? (doc_get('flash', $id) ?? []) : [];
        if ($id !== '' && !$old) json_out(['error' => 'Offre introuvable.'], 404);
        [$o, $err] = flash_clean($in, $old);
        if ($err) json_out(['error' => $err], 422);
        if ($id === '') $id = 'f' . bin2hex(random_bytes(5));
        doc_put('flash', $id, $o, (string)$u['username']);
        audit('flash_save', $u, 'flash', $id, (FLASH_CATS[$o['cat']]) . ' · ' . $o['item'] . ' · ' . $o['from'] . ' → ' . $o['to'] . ' · ' . ($o['mode'] === 'fix' ? $o['v'] . ' MAD' : '-' . $o['v'] . ' %') . ($o['on'] ? '' : ' (désactivée)'));
        json_out(['ok' => true, 'id' => $id]);
    }
    if ($path === '/offres-flash/toggle') {
        $id = (string)($in['id'] ?? ''); $o = doc_get('flash', $id);
        if (!$o) json_out(['error' => 'Offre introuvable.'], 404);
        $o['on'] = !empty($in['on']); doc_put('flash', $id, $o, (string)$u['username']);
        audit('flash_toggle', $u, 'flash', $id, $o['on'] ? 'Offre activée' : 'Offre désactivée');
        json_out(['ok' => true]);
    }
    if ($path === '/offres-flash/delete') {
        $id = (string)($in['id'] ?? ''); if (!doc_get('flash', $id)) json_out(['error' => 'Offre introuvable.'], 404);
        doc_del('flash', $id); audit('flash_delete', $u, 'flash', $id, 'Offre supprimée');
        json_out(['ok' => true]);
    }
    json_out(['error' => 'introuvable'], 404);
}
function flash_page(array $u): never {
    $boot = json_encode(['csrf' => csrf(), 'role' => $u['role']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self'; frame-ancestors " . frame_anc() . "; form-action 'self'; base-uri 'none'");
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Offres flash · Sabor Voyage</title>'
       . '<link rel="icon" href="/assets/logo-v2.png"><link rel="stylesheet" href="/assets/base.css?v=' . av('base.css') . '"><link rel="stylesheet" href="/assets/panel.css?v=' . av('panel.css') . '">' . ui_css() . '<link rel="stylesheet" href="/assets/flash.css?v=' . av('flash.css') . '"></head>'
       . '<body class="' . ui_body('pn-page fl-page') . '">' . topbar($u, 'flash') . '<main class="fl" id="fl"><noscript>JavaScript est nécessaire pour afficher cette page.</noscript></main>'
       . '<script>window.FLBOOT=' . $boot . ';</script><script src="/assets/flash.js?v=' . av('flash.js') . '"></script>' . adm_js() . '</body></html>';
    exit;
}
