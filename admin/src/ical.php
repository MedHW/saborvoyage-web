<?php
declare(strict_types=1);
/* Sincronizacion iCal con Airbnb, Booking y terceros.
   - Importacion: lee los enlaces .ics de cada apartamento (cron + refresco perezoso), sustituye las fechas de ESA plataforma.
   - Exportacion: /ical/<res>-<apto>.ics (en index.php) usa ical_export().
   Cada calendario es un doc 'cal' con clave "<residencia>--<apto>":
     urls   {airbnb, booking, autre}
     blocks [{a:'YYYY-MM-DD', b:'YYYY-MM-DD' (salida, exclusiva), src: airbnb|booking|autre|manuel|site, t, uid?}]
     sync   {airbnb:{at, ok, n, err, tried}, ...}   estado de la ultima lectura de cada enlace
   Fechas de noche: [a, b) como en iCal (DTEND exclusivo): el dia de salida queda libre para una entrada. */

const ICAL_SRC_IMPORT = ['airbnb', 'booking', 'autre'];
const ICAL_TZ = 'Africa/Casablanca';

/* ---------- Lectura del formato .ics ---------- */
function ics_day(string $v, array $params, bool $isEnd): ?string {
    $v = trim($v);
    if (!preg_match('/^(\d{4})(\d{2})(\d{2})(?:T(\d{2})(\d{2})(\d{2})?(Z)?)?$/i', $v, $m)) return null;
    $date = "$m[1]-$m[2]-$m[3]";
    if (!isset($m[4]) || $m[4] === '' || strtoupper($params['VALUE'] ?? '') === 'DATE') return $date;
    try { // fecha-hora: se pasa al dia local de Marruecos
        $z = !empty($m[7]) ? new DateTimeZone('UTC') : (!empty($params['TZID']) ? @new DateTimeZone(trim($params['TZID'], '"')) : new DateTimeZone(ICAL_TZ));
    } catch (Throwable $e) { $z = new DateTimeZone(ICAL_TZ); }
    $dt = new DateTime("$date {$m[4]}:{$m[5]}:" . ($m[6] ?? '00'), $z);
    $dt->setTimezone(new DateTimeZone(ICAL_TZ));
    return $dt->format('Y-m-d');
}
function ics_add_days(string $d, int $n): string { return (new DateTime($d . ' 12:00:00'))->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d'); }

/** Devuelve ['events'=>[{a,b,t,uid}], 'skipped'=>n (cancelados/libres/repetitivos ignorados)]. Lanza si no es un calendario. */
function ics_parse(string $text, ?string $today = null): array {
    if (!preg_match('/BEGIN:VCALENDAR/i', $text)) throw new RuntimeException('Le lien ne renvoie pas un calendrier iCal.');
    $today = $today ?? today_ma();
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
    $lines = preg_split('/\r\n|\r|\n/', preg_replace('/(\r\n|\r|\n)[ \t]/', '', $text));
    $out = []; $skipped = 0; $ev = null; $horizon = ics_add_days($today, 1100);
    foreach ($lines as $l) {
        if ($l === '') continue;
        $u = strtoupper($l);
        if ($u === 'BEGIN:VEVENT') { $ev = ['p' => []]; continue; }
        if ($u === 'END:VEVENT') {
            if ($ev !== null) {
                $p = $ev['p']; $ev = null;
                if (strtoupper($p['STATUS'][1] ?? '') === 'CANCELLED' || strtoupper($p['TRANSP'][1] ?? '') === 'TRANSPARENT') { $skipped++; continue; }
                if (isset($p['RRULE'])) $skipped++; // las plataformas no usan repeticiones; se cuenta el primer bloque tal cual
                if (!isset($p['DTSTART'])) continue;
                $a = ics_day($p['DTSTART'][1], $p['DTSTART'][0], false);
                if (!$a) continue;
                $b = isset($p['DTEND']) ? ics_day($p['DTEND'][1], $p['DTEND'][0], true) : null;
                if (!$b && isset($p['DURATION']) && preg_match('/^P(?:(\d+)W)?(?:(\d+)D)?(?:T.*)?$/i', trim($p['DURATION'][1]), $d))
                    $b = ics_add_days($a, max(1, (int)($d[1] ?? 0) * 7 + (int)($d[2] ?? 0)));
                if (!$b || $b <= $a) $b = ics_add_days($a, 1);   // sin fin o fin raro: una noche
                if ($b < $today) continue;                          // ya pasado
                if ($a > $horizon) continue;
                if ($b > $horizon) $b = $horizon;
                $t = trim(str_replace(['\\n', '\\N'], ' ', preg_replace('/\\\\([,;\\\\])/', '$1', $p['SUMMARY'][1] ?? '')));
                $out[] = ['a' => $a, 'b' => $b, 't' => mb_substr($t, 0, 60), 'uid' => mb_substr(trim($p['UID'][1] ?? ''), 0, 80)];
                if (count($out) >= 3000) break;
            }
            continue;
        }
        if ($ev === null) continue;
        $i = strpos($l, ':'); if ($i === false) continue;
        $head = substr($l, 0, $i); $val = substr($l, $i + 1);
        $parts = explode(';', $head); $name = strtoupper(array_shift($parts));
        $params = [];
        foreach ($parts as $pp) { $kv = explode('=', $pp, 2); if (count($kv) === 2) $params[strtoupper($kv[0])] = $kv[1]; }
        if (!isset($ev['p'][$name])) $ev['p'][$name] = [$params, $val];
    }
    // sin duplicados exactos
    $seen = []; $res = [];
    foreach ($out as $e) { $k = $e['a'] . '|' . $e['b']; if (isset($seen[$k])) continue; $seen[$k] = 1; $res[] = $e; }
    usort($res, fn($x, $y) => [$x['a'], $x['b']] <=> [$y['a'], $y['b']]);
    return ['events' => $res, 'skipped' => $skipped];
}

/* ---------- Descarga segura de un enlace .ics ---------- */
function ical_public_ip(string $ip): bool { return (bool)filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE); }

/** GET con limites: https (o http solo si config 'ical_allow_private'), IP publica comprobada en cada salto, 3 MB, 12 s. */
function ical_fetch(string $url): string {
    if (!function_exists('curl_init')) throw new RuntimeException('Le serveur ne peut pas lire les liens (extension curl absente).');
    $test = !empty(cfg()['ical_allow_private']);
    for ($hop = 0; $hop < 5; $hop++) {
        $p = parse_url($url);
        $scheme = strtolower($p['scheme'] ?? ''); $host = trim($p['host'] ?? '', '[]');
        if (!$host || !in_array($scheme, $test ? ['https', 'http'] : ['https'], true)) throw new RuntimeException('Le lien doit commencer par https://');
        $port = (int)($p['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (!$test && $port !== 443) throw new RuntimeException('Port non autorisé dans le lien.');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : array_filter((array)@gethostbynamel($host), 'is_string');
        $ips = array_values($ips);
        if (!$ips) throw new RuntimeException('Adresse introuvable : ' . $host);
        if (!$test) foreach ($ips as $ip) if (!ical_public_ip($ip)) throw new RuntimeException('Adresse non autorisée.');
        $body = ''; $loc = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_USERAGENT => 'SaborVoyage-iCal/1.0', CURLOPT_HTTPHEADER => ['Accept: text/calendar, text/plain, */*'],
            CURLOPT_RESOLVE => ["$host:$port:{$ips[0]}"],   // se usa la IP ya comprobada (evita DNS rebinding)
            CURLOPT_ENCODING => '',
            CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$loc) { if (stripos($h, 'location:') === 0) $loc = trim(substr($h, 9)); return strlen($h); },
            CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$body) { $body .= $d; return strlen($body) > 3_000_000 ? 0 : strlen($d); },
        ]);
        if (!$test) curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        $ok = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $er = curl_error($ch); curl_close($ch);
        if (in_array($code, [301, 302, 303, 307, 308], true) && $loc !== '') {
            $url = preg_match('#^https?://#i', $loc) ? $loc : ($scheme . '://' . $host . ($port && !in_array($port, [80, 443], true) ? ':' . $port : '') . '/' . ltrim($loc, '/'));
            continue;
        }
        if ($ok === false && $body === '') throw new RuntimeException('Connexion impossible' . ($er ? ' (' . mb_substr($er, 0, 80) . ')' : '') . '.');
        if ($code >= 400 || $code === 0) throw new RuntimeException("La plateforme a répondu « $code »" . ($code === 404 || $code === 403 ? ' : lien périmé ou incorrect, recopiez-le depuis la plateforme.' : '.'));
        return $body;
    }
    throw new RuntimeException('Trop de redirections.');
}

/* ---------- Escritura segura del calendario ---------- */
/** Lee-modifica-escribe un calendario con cerrojo (la sync, una reserva y el admin pueden coincidir). */
function cal_update(string $key, callable $fn, string $by = 'sync'): array {
    $dir = __DIR__ . '/../storage'; if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $fh = @fopen($dir . '/ical.lock', 'c'); if ($fh) flock($fh, LOCK_EX);
    try {
        $doc = doc_get('cal', $key) ?? [];
        $doc['urls'] = ($doc['urls'] ?? []) + ['airbnb' => '', 'booking' => '', 'autre' => ''];
        $doc['blocks'] = array_values($doc['blocks'] ?? []);
        $doc['sync'] = $doc['sync'] ?? [];
        $r = $fn($doc);
        if (is_array($r)) $doc = $r;
        $doc['upd'] = gmdate('Y-m-d\TH:i:s\Z');
        doc_put('cal', $key, $doc, $by);
        return $doc;
    } finally { if ($fh) { flock($fh, LOCK_UN); fclose($fh); } }
}
function ical_clean_url(string $u): string {
    $u = trim($u);
    if (stripos($u, 'webcal://') === 0) $u = 'https://' . substr($u, 9); // « webcal:// » = https
    if (strlen($u) > 800 || !preg_match(empty(cfg()['ical_allow_private']) ? '#^https://[^\s<>"\']+$#i' : '#^https?://[^\s<>"\']+$#i', $u)) return '';
    return $u;
}

/* ---------- Sincronizacion ---------- */
/** Claves del enlace iCal de cada apartamento de una residencia: {"<res>--<apto>": clave}. El panel las usa para los enlaces «Enviar a Airbnb/Booking». */
function ical_tokens_for(string $accId, array $acc): array {
    $o = [];
    foreach ($acc['units'] ?? [] as $un) { $uid = (string)($un['id'] ?? ''); if ($uid === '') continue; $k = $accId . '--' . $uid; $o[$k] = ical_token($k); }
    return $o;
}
function ical_age(?string $at): int { return $at ? max(0, time() - (int)strtotime($at . ' UTC')) : PHP_INT_MAX; }

/** Lee los enlaces de un apartamento. $minAge>0: no vuelve a leer un enlace probado hace menos de $minAge segundos. */
function ical_sync_unit(string $key, int $minAge = 0): array {
    $doc = doc_get('cal', $key) ?? [];
    $res = [];
    foreach (ICAL_SRC_IMPORT as $src) {
        $url = ical_clean_url((string)($doc['urls'][$src] ?? ''));
        if ($url === '') continue;
        if ($minAge > 0 && ical_age($doc['sync'][$src]['tried'] ?? null) < $minAge) continue;
        $st = ['tried' => gmdate('Y-m-d H:i:s')];
        try {
            $r = ics_parse(ical_fetch($url));
            $st += ['ok' => true, 'at' => $st['tried'], 'n' => count($r['events']), 'err' => '', 'skipped' => $r['skipped']];
            $res[$src] = ['st' => $st, 'ev' => $r['events']];
        } catch (Throwable $e) {
            $st += ['ok' => false, 'err' => mb_substr($e->getMessage(), 0, 160)];
            $res[$src] = ['st' => $st, 'ev' => null];
        }
    }
    if (!$res) return $doc;
    $old = $doc['blocks'] ?? [];
    $new = cal_update($key, function (array $d) use ($res) {
        foreach ($res as $src => $r) {
            $prev = $d['sync'][$src] ?? [];
            if ($r['ev'] !== null) { // lectura buena: se sustituyen SOLO las fechas de esta plataforma
                $d['blocks'] = array_values(array_filter($d['blocks'], fn($b) => ($b['src'] ?? '') !== $src));
                foreach ($r['ev'] as $e) $d['blocks'][] = ['a' => $e['a'], 'b' => $e['b'], 'src' => $src, 't' => $e['t'], 'uid' => $e['uid']];
                $d['sync'][$src] = $r['st'];
            } else { // lectura fallida: se conservan las fechas anteriores y se anota el error
                $d['sync'][$src] = array_merge($prev, ['tried' => $r['st']['tried'], 'ok' => false, 'err' => $r['st']['err']]);
            }
        }
        return $d;
    });
    ical_alerts($key, $new);
    return $new;
}

/** Fechas ocupadas por dos origenes distintos a la vez: [{a,b,x,y}] (riesgo de doble reserva). */
function ical_conflicts(array $blocks): array {
    $o = []; $n = count($blocks);
    for ($i = 0; $i < $n; $i++) for ($j = $i + 1; $j < $n; $j++) {
        $x = $blocks[$i]; $y = $blocks[$j];
        if (($x['src'] ?? '') === ($y['src'] ?? '')) continue;
        $a = max($x['a'], $y['a']); $b = min($x['b'], $y['b']);
        if ($a < $b) $o[] = ['a' => $a, 'b' => $b, 'x' => $x['src'] ?? '', 'y' => $y['src'] ?? ''];
    }
    return $o;
}

/** Avisa por correo (una vez) de choques nuevos y de enlaces que llevan horas fallando. Nunca rompe la sync. */
function ical_alerts(string $key, array $doc): void {
    try {
        $to = manager_mail(); if (!$to) return;
        $lines = [];
        $conf = array_filter(ical_conflicts($doc['blocks'] ?? []), fn($c) => $c['b'] >= today_ma());
        $sig = md5(json_encode($conf));
        if ($conf && $sig !== ($doc['alert_conf'] ?? '')) {
            foreach (array_slice($conf, 0, 8) as $c) $lines[] = "DOUBLE RÉSERVATION POSSIBLE : du {$c['a']} au {$c['b']} ({$c['x']} et {$c['y']}).";
        }
        $stale = [];
        foreach (ICAL_SRC_IMPORT as $s) {
            $st = $doc['sync'][$s] ?? null;
            if ($st && empty($st['ok']) && ical_age($st['at'] ?? null) > 6 * 3600 && ical_age($doc['alert_stale'][$s] ?? null) > 24 * 3600) { $stale[] = $s; $lines[] = "Le lien $s ne se lit plus depuis plus de 6 h : " . ($st['err'] ?? ''); }
        }
        if ($sig !== ($doc['alert_conf'] ?? '') || $stale) {
            cal_update($key, function (array $d) use ($sig, $stale) {
                $d['alert_conf'] = $sig;
                foreach ($stale as $s) $d['alert_stale'][$s] = gmdate('Y-m-d H:i:s');
                return $d;
            }, 'alerte');
        }
        if ($lines) mail_send($to, 'Calendrier à vérifier · ' . str_replace('--', ' / ', $key), implode("\n", $lines) . "\n\nCalendriers : " . admin_base() . '/', '<pre style="font:14px/1.5 sans-serif;white-space:pre-wrap">' . h(implode("\n", $lines)) . '</pre>');
    } catch (Throwable $e) {}
}

/** Todos los apartamentos con enlaces cuya lectura tiene mas de $maxAge segundos. $budget: segundos maximos. */
function ical_sync_due(int $maxAge = 900, float $budget = 40): array {
    $t0 = microtime(true); $done = [];
    foreach (q("SELECT id FROM docs WHERE kind='cal'")->fetchAll(PDO::FETCH_COLUMN) as $key) {
        if (microtime(true) - $t0 > $budget) break;
        $d = doc_get('cal', (string)$key) ?? [];
        $due = false;
        foreach (ICAL_SRC_IMPORT as $s) if (ical_clean_url((string)($d['urls'][$s] ?? '')) !== '' && ical_age($d['sync'][$s]['tried'] ?? null) >= $maxAge) $due = true;
        if (!$due) continue;
        ical_sync_unit((string)$key, $maxAge);
        $done[] = $key;
    }
    return $done;
}

/** Disponibilidad publica de un apartamento (para la ficha del sitio): fechas ocupadas (iCal Airbnb/Booking/terceros, bloqueos manuales,
    reservas del sitio pagadas o en curso de pago) sin origen ni notas, y antiguedad de la ultima lectura. Relee los enlaces si tienen mas de 2 min. */
/** Relee los calendarios de Airbnb/Booking de un apartamento DESPUÉS de responder al visitante, y solo un proceso a la vez por apartamento.
 *  Antes cada visita con datos de más de 2 min esperaba esa lectura (hasta 12 s por plataforma) y, con muchas visitas a la vez, todas iban a Airbnb/Booking juntas.
 *  La comprobación real de fechas al reservar (acc_clash) sigue leyendo el calendario en el momento. */
function ical_refresh_later(string $key, array $doc, int $minAge): void {
    $due = false;
    foreach (ICAL_SRC_IMPORT as $src) if (ical_clean_url((string)($doc['urls'][$src] ?? '')) !== '' && ical_age($doc['sync'][$src]['tried'] ?? null) >= $minAge) $due = true;
    if (!$due) return;
    $lk = @fopen(store_dir() . '/ical-' . substr(md5($key), 0, 12) . '.lock', 'c');
    if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) { if ($lk) fclose($lk); return; }
    register_shutdown_function(function () use ($key, $minAge, $lk) {
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        @ignore_user_abort(true);
        try { ical_sync_unit($key, $minAge); } catch (Throwable $e) {}
        flock($lk, LOCK_UN); fclose($lk);
    });
}
function avail_public(string $acc, string $unit): array {
    $key = $acc . '--' . $unit;
    $doc = doc_get('cal', $key) ?? [];
    $linked = [];
    foreach (ICAL_SRC_IMPORT as $s) if (ical_clean_url((string)($doc['urls'][$s] ?? '')) !== '') $linked[] = $s;
    if ($linked) ical_refresh_later($key, $doc, 120);   // la lectura de Airbnb/Booking ya no retiene al visitante ni se repite en paralelo
    $out = [];
    foreach ($doc['blocks'] ?? [] as $k) if (!empty($k['a']) && !empty($k['b']) && $k['b'] > today_ma()) $out[] = ['a' => $k['a'], 'b' => $k['b']];
    $hold = gmdate('Y-m-d H:i:s', time() - 60 * (int)pay_cfg()['hold_minutes']);
    foreach (q("SELECT starts_on a, ends_on b FROM bookings WHERE kind='acc' AND item_id=? AND unit_id=? AND is_test=0 AND ends_on>? AND (status='paid' OR (status='pending' AND created_at>?))",
               [$acc, $unit, today_ma(), $hold])->fetchAll() as $r) $out[] = ['a' => $r['a'], 'b' => $r['b']];
    $age = null;
    foreach ($linked as $s) { $a = ical_age($doc['sync'][$s]['at'] ?? null); if ($a !== PHP_INT_MAX) $age = max($age ?? 0, $a); else { $age = null; break; } }
    $w = ['first' => today_ma(), 'last' => null];
    foreach ((doc_get('acc', $acc)['units'] ?? []) as $u) if (($u['id'] ?? '') === $unit) $w = acc_window($u);
    return ['blocks' => $out, 'linked' => $linked, 'age' => $age === null ? null : (int)$age, 'now' => gmdate('c'), 'first' => $w['first'], 'last' => $w['last']];
}

/** Refresco "perezoso" (por si el cron no esta puesto): como mucho cada 5 min, al terminar la respuesta. */
function ical_lazy(): void {
    $f = __DIR__ . '/../storage/ical.tick';
    if (is_file($f) && time() - (int)@filemtime($f) < 300) return;
    @touch($f);
    register_shutdown_function(function () {
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        @ignore_user_abort(true);
        try { ical_sync_due(900, 25); } catch (Throwable $e) {}
    });
}

/* ---------- Exportacion ---------- */
function ics_esc(string $s): string { return str_replace(["\\", ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $s); }

/** Texto .ics del apartamento. $for = airbnb|booking|autre: se omite lo que esa plataforma ya conoce. */
function ical_export(string $key, string $for = ''): string {
    $c = doc_get('cal', $key) ?? [];
    $cut = ics_add_days(today_ma(), -7); // no se envian estancias terminadas hace mas de una semana
    $stamp = gmdate('Ymd\THis\Z', strtotime((string)($c['upd'] ?? '2026-01-01T00:00:00Z')) ?: 0);
    $z = fn($d) => str_replace('-', '', $d);
    $o = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Sabor Voyage//Calendrier//FR', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:Sabor Voyage', 'X-WR-TIMEZONE:' . ICAL_TZ];
    $seen = [];
    foreach ($c['blocks'] ?? [] as $k) {
        $src = $k['src'] ?? '';
        if ($for !== '' && $src === $for) continue;
        if (($k['b'] ?? '') < $cut || empty($k['a'])) continue;
        $id = $k['a'] . '|' . $k['b'];
        if (isset($seen[$id])) continue; // dos origenes con las mismas fechas: un solo evento
        $seen[$id] = 1;
        $uid = md5($key . '|' . $id) . '@saborvoyage.com';
        array_push($o, 'BEGIN:VEVENT', "UID:$uid", "DTSTAMP:$stamp", 'DTSTART;VALUE=DATE:' . $z($k['a']), 'DTEND;VALUE=DATE:' . $z($k['b']), 'SUMMARY:Sabor Voyage - indisponible', 'TRANSP:OPAQUE', 'STATUS:CONFIRMED', 'END:VEVENT');
    }
    $o[] = 'END:VCALENDAR';
    return implode("\r\n", $o) . "\r\n";
}
