<?php
declare(strict_types=1);
/* Location de voitures : tarifas, tramos de 24 h, límites, cambios y cancelación, bono en nueve idiomas, privacidad. SQLite temporal. Uso: php admin/tests/rent_test.php */
$root = dirname(__DIR__); $conf = $root . '/config.local.php';
if (is_file($conf)) { fwrite(STDERR, "Refus : config.local.php existe.\n"); exit(2); }
$dbf = sys_get_temp_dir() . '/sv_rent_' . getmypid() . '.db';
file_put_contents($conf, '<?php return ' . var_export(['dsn' => 'sqlite:' . $dbf, 'user' => null, 'pass' => null, 'secret' => 't', 'payments' => ['gateway' => 'sandbox', 'ip_hourly' => 1000], 'notify_email' => 'team@x.com'], true) . ';');
register_shutdown_function(function () use ($conf, $dbf) { @unlink($conf); @unlink($dbf); });
foreach (['lib', 'views', 'trash', 'booking', 'ical', 'pay', 'pdf', 'bureau', 'invoice', 'stats', 'avis', 'promo_views', 'resa_views', 'ambassadors', 'notify', 'teamcal', 'app', 'dgm', 'dgm_views', 'rent'] as $f) require_once "$root/src/$f.php";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'admin.test';
$fail = 0; function ok(bool $c, string $w): void { global $fail; echo ($c ? '  ok  ' : ' FAIL ') . $w . "\n"; if (!$c) $fail++; }
create_schema(); ensure_booking_schema(); ensure_app_schema(); ensure_tc_schema(); ensure_bureau_schema(); dgm_schema(); promo_ensure(); mad_mark();
function plus(int $d): string { return (new DateTime('now', new DateTimeZone('Africa/Casablanca')))->modify("+$d days")->format('Y-m-d'); }
function req(array $x = []): array { return $x + ['kind' => 'rent', 'cat' => 'eco', 'gear' => 'a', 'air' => 'rak', 'd' => plus(10), 't' => '10:00', 'rd' => plus(14), 'rt' => '10:00', 'seat' => 1, 'driver' => true, 'flight' => 'AT 765']; }
function err(array $x): string { try { rent_price_booking(req($x)); return ''; } catch (BookingError $e) { return (string)($e->extra['code'] ?? 'error'); } }

/* 1. tarifas de salida: la manual, siempre 20 % menos */
$c = rent_conf(); $r = fn($k, $g) => rent_rate($c, $k, $g);
foreach (['eco' => [280, 350], 'com' => [300, 360], 'suv' => [320, 400], 'fam' => [480, 600], 'van' => [960, 1200]] as $k => [$m, $a]) ok($r($k, 'm') === $m && $r($k, 'a') === $a, "$k: manual $m, automático $a");
ok($r('zzz', 'a') === null && $r('eco', 'x') === null, 'categoría o caja desconocida: sin precio');

/* 2. tramos de 24 h con una hora de cortesía */
$n = fn($rd, $rt) => rent_days($c, '2027-03-01', '10:00', $rd, $rt);
ok($n('2027-03-02', '10:00') === 1 && $n('2027-03-02', '11:00') === 1 && $n('2027-03-02', '11:01') === 2 && $n('2027-03-05', '09:00') === 4 && $n('2027-03-01', '12:00') === 1 && $n('2027-03-01', '09:00') === 0, '24 h = 1 día; +60 min gratis; +61 min = otro día');
$p = rent_price_booking(req()); ok($p['total_c'] === 4 * 35000 && $p['details']['days'] === 4 && $p['details']['child_seats'] === 1 && $p['details']['franchise_eur'] === 500, '4 días × 350 = 1 400 MAD; el asiento de bebé no cuesta');
ok(rent_price_booking(req(['cat' => 'com', 'gear' => 'm']))['total_c'] === 120000, 'Clio manual 4 días = 1 200 MAD');

/* 3. lo que el servidor rechaza */
ok(err(['seat' => 3]) === 'seats' && err(['seat' => -1]) === 'seats' && err(['seat' => 2]) === '', 'asientos de bebé: 2 como máximo');
ok(err(['driver' => false]) === 'driver', 'sin confirmar edad y permiso no se reserva');
ok(err(['air' => 'xxx']) === 'place' && err(['air' => 'cmn']) === '', 'solo aeropuertos de la lista');
ok(err(['rd' => plus(9)]) === 'dates' && err(['rd' => plus(90)]) === 'dates', 'devolución antes de la recogida, o más de 60 días');
ok(err(['d' => plus(0), 't' => '23:59', 'rd' => plus(3)]) === 'lead', 'menos de 24 h de antelación');
ok(err(['cat' => 'zzz']) === 'rent' && err(['gear' => 'z']) === 'rent', 'categoría o caja inventada');

/* 4. reserva completa: 30 % y total, precio del navegador ignorado */
$mk = fn(array $x) => booking_create(req($x) + ['accepted' => true, 'rent_ok' => true, 'terms' => rent_public()['terms_v'], 'el' => 9000, 'lang' => 'es', 'customer' => ['name' => 'Ana Cliente', 'email' => 'ana' . random_int(1, 1 << 30) . '@x.com', 'phone' => '+34 600111222']]);
$o = $mk(['pay' => 'dep', 'expect' => 1400, 'expect_due' => 420]); $b = booking_get($o['ref']);
ok(str_starts_with($o['ref'], 'SV-V') && (int)$b['total_c'] === 140000 && (int)$b['due_c'] === 42000, '30 %: 420 de 1 400 MAD');
try { $mk(['pay' => 'full', 'expect' => 10, 'expect_due' => 10]); ok(false, 'precio trucado'); } catch (BookingError $e) { ok(($e->extra['code'] ?? '') === 'price', 'precio trucado: rechazado'); }

/* 5. número de coches por categoría */
$adm = ['username' => 'boss', 'role' => 'owner', 'id' => 1];
$post = ['on' => 1, 'air' => ['rak', 'cmn']] + RENT_DEF; foreach (RENT_CATS as $id => $x) $post['c'][$id] = ['on' => 1, 'ga' => 1, 'gm' => 1, 'auto' => (string)$x['auto'], 'man' => (string)$x['man'], 'seats' => $x['seats'], 'fr' => $x['fr'], 'cars' => $id === 'suv' ? 1 : ''];
ok(rent_save($post, $adm) === '' && rent_conf()['cats']['suv']['cars'] === 1 && rent_rate(rent_conf(), 'com', 'a') === 360, 'ajustes guardados sin cambiar los precios');
ok(err(['air' => 'aga']) === 'place', 'aeropuerto desactivado: rechazado');
$s = $mk(['cat' => 'suv', 'pay' => 'full']); q('UPDATE bookings SET is_test=0 WHERE ref=?', [$s['ref']]); ok(err(['cat' => 'suv']) === 'full' && err(['cat' => 'suv', 'd' => plus(14), 't' => '10:00', 'rd' => plus(16)]) === '', 'un solo SUV: ocupado en esas fechas, libre al devolverlo');
$bad = $post; $bad['c']['eco']['auto'] = 'abc'; ok(rent_save($bad, $adm) !== '', 'precio inválido: no se guarda');
$off = $post; unset($off['on']); rent_save($off, $adm); ok(err([]) === 'closed' && rent_public()['on'] === false, 'servicio cerrado: no se reserva'); rent_save($post, $adm);

/* 6. el catálogo público no enseña ajustes internos */
$pub = json_encode(rent_public()); ok(!str_contains($pub, 'cars') && !str_contains($pub, 'off_pct') && str_contains($pub, '"a":350'), 'catálogo: precios sí, número de coches no');
ok(!str_contains(json_encode(doc_all()), '"cars"'), 'doc_all no filtra los ajustes');

/* 7. cambio y cancelación */
q("UPDATE bookings SET status='paid', paid_c=due_c, paid_at=? WHERE ref=?", [now_utc(), $o['ref']]); $b = booking_get($o['ref']);
$all = $b['d']; $all['rdate'] = plus(15); ok(rent_delta($b, $all, 'x', 'y') === 35000, 'un día más: +350 MAD');
$all['rdate'] = plus(14); $all['rtime'] = '11:00'; ok(rent_delta($b, $all, 'x', 'y') === 0, 'una hora más: sin coste');
ok(dgm_cancel_full($b), 'a 10 días: reembolso íntegro');
$b4 = $b; $b4['d']['date'] = plus(4); $b4['starts_on'] = plus(4); ok(!dgm_cancel_full($b4), 'a 4 días: se conserva lo pagado');

/* 8. bono en los nueve idiomas y factura */
foreach (SITE_LANGS as $l) { $b['lang'] = $l; $t = json_encode(voucher_lines($b, $l), JSON_UNESCAPED_UNICODE);
    ok(str_contains($t, 'Dacia Sandero') && !preg_match('/%s|null/', $t) && ($l === 'fr' || !preg_match('/Sièges bébé|Tous risques|manuelle|Kilométrage/u', $t)), "bono $l"); }
ok(str_contains(inv_description($b, 'es', 'pay', 30), 'Alquiler de coche'), 'factura en español');
/* 8b. « o similar, según disponibilidad » acompaña siempre a los modelos */
foreach (SITE_LANGS as $l) { $w = rent_w($l, 'similar'); $b['lang'] = $l;
    ok(mb_strlen($w) > 9 && ($l === 'fr' || $w !== rent_w('fr', 'similar')) && str_contains(json_encode(voucher_lines($b, $l), JSON_UNESCAPED_UNICODE), 'Kia Picanto ' . $w) && str_contains(rent_service($b, $l), $w), "o similar, según disponibilidad: $l"); }
foreach (['fr', 'en', 'es'] as $l) ok(str_contains(inv_description($b, $l, 'pay', 30), rent_w($l, 'similar')), "factura: o similar ($l)");
$ctxt = function (array $x): string { $raw = rent_contract_pdf($x); $t = $raw; if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $m)) foreach ($m[1] as $z) $t .= (string)@gzuncompress($z); return $t; };
$b['lang'] = 'es'; $bo = $b; unset($bo['d']['sim']); ok(str_contains($ctxt($b), 'o similar, seg') && str_contains($ctxt($bo), 'o similar)') && !str_contains($ctxt($bo), 'o similar, seg'), 'contrato nuevo con la frase; contrato anterior sin cambios');
ok(str_contains(rent_team_text($b['d']), 'ou similaire, selon disponibilité'), 'aviso al equipo: o similar');

/* 9. condiciones propias: aceptación aparte, prueba guardada y contrato */
$code = function (array $x) use ($mk) { try { $mk($x + ['pay' => 'full']); return ''; } catch (BookingError $e) { return ($e->extra['code'] ?? '') . $e->http; } };
ok($code(['rent_ok' => false]) === 'terms422', 'sin aceptar las condiciones de alquiler no se reserva, aunque acepte las generales');
ok($code(['terms' => 'vieja']) === 'terms409' && $code(['terms' => '']) === 'terms409', 'condiciones cambiadas: hay que releerlas');
$d = $b['d']; $v = rent_terms_v(); ok($d['terms_v'] === $v && $d['terms_lang'] === 'es' && strlen($d['terms_at']) === 19 && $b['ip'] === '127.0.0.1', 'la reserva guarda versión, idioma, hora e IP');
ok(count(array_unique(array_map(fn($l) => json_encode(array_map(fn($a) => count($a[1]), RENT_TERMS[$l])), array_keys(RENT_TERMS)))) === 1, 'mismos artículos y párrafos en los cuatro idiomas');
$full = ['guar' => 700, 'fine_fee' => 50, 'min_age' => 25] + rent_conf();
foreach (['fr', 'en', 'es', 'ar'] as $l) { $t = json_encode(rent_terms($l, $full), JSON_UNESCAPED_UNICODE); ok(!preg_match('/\{[a-z]+\}/', $t) && str_contains($t, '700') && str_contains($t, '25'), "condiciones $l: valores del admin insertados"); }
ok(!str_contains(json_encode(rent_terms('fr')), 'Garantie'), 'sin garantía fijada, no se menciona');
$l1 = rent_terms_public('de'); ok($l1['lang'] === 'en' && $l1['v'] === $v, 'alemán lee el inglés, misma versión');
$old = json_encode(doc_get('rent', "t-$v-fr")['a']); $p2 = $post; $p2['min_age'] = 25; $p2['guar'] = 700; $p2['lessor'] = 'Loueur Test'; rent_save($p2, $adm);
ok(rent_terms_v() !== $v && json_encode(doc_get('rent', "t-$v-fr")['a']) === $old && !str_contains($old, '25 ans'), 'cambiar un ajuste crea otra versión y no toca lo ya aceptado');
ok(!str_contains(json_encode(rent_public()), 'Loueur Test'), 'la empresa que presta los coches no sale en el catálogo');
foreach (SITE_LANGS as $l) { $b['lang'] = $l; $pdf = rent_contract_pdf($b); ok(str_starts_with($pdf, '%PDF') && strlen($pdf) > 5000, "contrato $l"); }
$b['lang'] = 'fr'; ok(count(rent_contract_attach($b)) === 1 && rent_contract_attach(['kind' => 'acc'] + $b) === [], 'el contrato se adjunta solo a los alquileres');
ok(rcp_feature_ok(['role' => 'reception', 'scope' => 'resa'], '/reservations/SV-V123456/contrat.pdf') && !rcp_page(['role' => 'reception', 'scope' => ''], '/reservations/SV-V123456/contrat.pdf'), 'recepción: contrato solo con la opción Reservas');
$site = doc_get('site', 'main') ?? []; doc_put('site', 'main', ['raison' => ''] + $site, 'x'); rent_save($post, $adm); unset($GLOBALS['__bc']);
$raw = rent_contract_pdf($b); $txt = $raw; if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $sm)) foreach ($sm[1] as $x) $txt .= (string)@gzuncompress($x);
ok(trim((string)bureau_get('fiscal')['raison']) === '' && str_contains($txt, '(Loueur : Sabor Voyage)') && !str_contains($txt, 'fourni par'), 'razón social sin rellenar: el contrato nombra a Sabor Voyage y a ningún tercero');
if ($dir = getenv('SV_PDF_OUT')) { foreach (['fr', 'en', 'es'] as $l) { $b['lang'] = $l; file_put_contents("$dir/c-$l.pdf", rent_contract_pdf($b)); } }

echo $fail ? "$fail fallo(s)\n" : "OK\n"; exit($fail ? 1 : 0);
