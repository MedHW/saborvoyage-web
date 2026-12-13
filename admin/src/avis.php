<?php
declare(strict_types=1);
/* Importation des avis Booking.com envoyés par le marque-page (assets/bk-import.js), lu dans le navigateur de l'équipe.
   - Le serveur ne lit jamais Booking (mur anti-bot) ; il reçoit ce que le navigateur a lu.
   - Les textes ne sont ni modifiés ni traduits. Une relecture n'écrase rien : un avis déjà connu garde son « Afficher » et sa place.
   - Authentification : jeton secret dans le marque-page (comme les liens iCal). */

function avis_token(): string { return ical_token('avis-import'); }

/** Nom de mois (fr/en/es/de/it/pt/nl, avec ou sans accents) → numéro. */
function avis_months(): array {
    static $m = null;
    if ($m) return $m;
    $L = [
        1 => 'janvier january enero januar gennaio janeiro januari jan ene gen janv', 2 => 'février fevrier february febrero februar febbraio fevereiro februari feb fév fev',
        3 => 'mars march marzo märz maerz marco março maart mar', 4 => 'avril april abril aprile apr avr abr',
        5 => 'mai may mayo maggio maio mei mag', 6 => 'juin june junio juni giugno junho jun giu',
        7 => 'juillet july julio juli luglio julho jul juil lug', 8 => 'août aout august agosto ago aug',
        9 => 'septembre september septiembre setiembre settembre setembro sept sep set', 10 => 'octobre october octubre oktober ottobre outubro oct okt ott out',
        11 => 'novembre november noviembre novembro nov', 12 => 'décembre decembre december diciembre dezember dicembre dezembro dec dic dez',
    ];
    $m = [];
    foreach ($L as $n => $names) foreach (explode(' ', $names) as $w) $m[$w] = $n;
    return $m;
}

/** «26 de septiembre de 2026», «September 2026», «26 septembre 2026» → «2026-09». '' si on ne comprend pas. */
function avis_ym(string $raw): string {
    if (!preg_match('/(20\d{2}|19\d{2})/', $raw, $y)) return '';
    $words = preg_split('/[^\p{L}]+/u', mb_strtolower($raw), -1, PREG_SPLIT_NO_EMPTY);
    $mo = avis_months();
    foreach ($words as $w) {
        $w = rtrim($w, '.');
        if (isset($mo[$w])) return sprintf('%04d-%02d', (int)$y[1], $mo[$w]);
    }
    if (preg_match('/\b(0?[1-9]|1[0-2])[\/.-](20\d{2})\b/', $raw, $z)) return sprintf('%04d-%02d', (int)$z[2], (int)$z[1]);
    return '';
}

/** /hotel/ma/<slug> d'une adresse Booking (sans langue ni paramètres) ; '' si ce n'en est pas une. */
function avis_slug(string $url): string {
    $h = strtolower((string)parse_url($url, PHP_URL_HOST));
    if (!preg_match('/(^|\.)booking\.com$/', $h)) return '';
    return preg_match('#/hotel/([a-z]{2})/([a-z0-9_-]+?)(?:\.[a-z]{2}(?:-[a-z]{2})?)?\.html#i', (string)parse_url($url, PHP_URL_PATH), $m) ? strtolower($m[1] . '/' . $m[2]) : '';
}

function avis_num($v): ?float { if (is_string($v)) $v = str_replace(',', '.', trim($v)); return ($v === '' || $v === null || !is_numeric($v)) ? null : round(max(1, min(10, (float)$v)), 1); }
function avis_txt($v, int $n): string { return mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$v))), 0, $n); }

/** Reçoit {t, url, score, count, items:[{name,country,room,stay,d,title,score,pos,neg}]} et fusionne dans les appartements reliés à ce lien. */
function rev_import(array $p): array {
    if (!hash_equals(avis_token(), (string)($p['t'] ?? ''))) return ['ok' => false, 'error' => 'token', '_code' => 403];
    $slug = avis_slug((string)($p['url'] ?? ''));
    if ($slug === '') return ['ok' => false, 'error' => 'url', '_code' => 400];
    $items = [];
    foreach (array_slice((array)($p['items'] ?? []), 0, 600) as $x) {
        if (!is_array($x)) continue;
        $pos = avis_txt($x['pos'] ?? '', 1500); $neg = avis_txt($x['neg'] ?? '', 1500);
        if ($pos === '' && $neg === '') continue;      // note seule, sans texte : rien à montrer
        $name = avis_txt($x['name'] ?? '', 60);
        $ym = avis_ym((string)($x['stay'] ?? '')) ?: avis_ym((string)($x['d'] ?? ''));
        $text = $pos !== '' ? $pos : $neg;
        $items[] = ['id' => substr(sha1($slug . '|' . $name . '|' . ($x['d'] ?? '') . '|' . $text), 0, 12), 'name' => $name, 'country' => avis_txt($x['country'] ?? '', 60),
            'date' => $ym, 'score' => avis_num($x['score'] ?? null), 'title' => avis_txt($x['title'] ?? '', 120), 'text' => $text, 'neg' => $pos !== '' ? $neg : '',
            'room' => avis_txt($x['room'] ?? '', 120), 'src' => 'bk', 'show' => false, '_t' => (string)($x['d'] ?? '')];
    }
    if (!$items) return ['ok' => false, 'error' => 'empty', '_code' => 422];
    $score = avis_num($p['score'] ?? null); $count = is_numeric($p['count'] ?? null) ? (int)$p['count'] : null;
    $acc = doc_all()['acc'];
    $done = []; $added = 0; $seen = 0;
    foreach ($acc as $a) foreach ($a['units'] ?? [] as $u) {
        $key = $a['id'] . '--' . ($u['id'] ?? '');
        $doc = doc_get('rev', $key);
        if (!$doc || avis_slug((string)($doc['url'] ?? '')) !== $slug) continue;
        $room = mb_strtolower(trim((string)($doc['room'] ?? '')));
        $mine = array_values(array_filter($items, fn($i) => $room === '' || mb_strpos(mb_strtolower($i['room']), $room) !== false));
        $have = []; foreach ((array)($doc['items'] ?? []) as $i) $have[$i['id'] ?? ''] = true;
        $first = empty($doc['items']);
        $new = array_values(array_filter($mine, fn($i) => !isset($have[$i['id']])));
        /* premier import : on coche d'emblée les meilleurs avis récents (9+ et un vrai texte) ; ensuite les nouveaux arrivent décochés */
        if ($first) {
            $good = array_values(array_filter($new, fn($i) => ($i['score'] ?? 0) >= 9 && mb_strlen($i['text']) >= 40));
            foreach (array_slice($good, 0, 6) as $g) foreach ($new as &$n) if ($n['id'] === $g['id']) $n['show'] = true; unset($n);
        }
        foreach ($new as &$n) unset($n['_t']); unset($n);
        $old = $doc;
        $doc['items'] = array_merge(array_values((array)($doc['items'] ?? [])), $new);
        if ($score !== null) $doc['score'] = $score;
        if ($count !== null) $doc['count'] = $count;
        $doc['synced'] = gmdate('Y-m-d\TH:i:s\Z');
        $doc = rev_clean($doc);
        if ($old != $doc) rev_save('rev', $key, 'modification', $old, 'import');
        doc_put('rev', $key, $doc, 'import');
        $added += count($new); $seen += count($mine);
        $done[] = ($a['name'] ?? $a['id']) . ' / ' . ($u['n'] ?? $u['id']);
    }
    if (!$done) return ['ok' => false, 'error' => 'unknown', 'slug' => $slug, '_code' => 200];
    $msg = $seen . ' avis lus' . ($added ? ', ' . $added . ' nouveau' . ($added > 1 ? 'x' : '') : ', aucun nouveau') . ' · ' . implode(', ', $done) . '. Retrouvez-les dans l\'onglet Avis de l\'admin.';
    return ['ok' => true, 'added' => $added, 'read' => $seen, 'units' => $done, 'msg' => $msg];
}
