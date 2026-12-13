<?php
declare(strict_types=1);
/* Adaptadores de pasarela.
   gw_create(reserva)  -> ['url' => a donde mandar al cliente, 'token' => ..., 'ctoken' => ...]
   gw_status(reserva)  -> null si no se puede saber, o ['final','ok','code','amount_c','currency','tx','raw']
   Drivers: 'sandbox' (simulado, solo para pruebas, rotulado TEST) y 'payzone'.
   Config en config.local.php:  'payments' => ['gateway' => 'sandbox'|'payzone'|'none', ...]  (ver LISEZMOI). */

function http_call(string $method, string $url, ?array $json, ?string $basic): array {
    $hdr = ['Accept: application/json', 'User-Agent: SaborVoyages/1.0 (+https://saborvoyage.com)'];
    if ($json !== null) $hdr[] = 'Content-Type: application/json';
    if ($basic) $hdr[] = 'Authorization: Basic ' . base64_encode($basic);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => $hdr,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
        if ($json !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
        if ($r === false) throw new RuntimeException('Réseau : ' . $err);
    } else {
        $ctx = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $hdr), 'content' => $json !== null ? json_encode($json) : '', 'timeout' => 15, 'ignore_errors' => true]]);
        $r = @file_get_contents($url, false, $ctx);
        if ($r === false) throw new RuntimeException('Réseau indisponible');
        $code = 0; foreach ($http_response_header ?? [] as $l) if (preg_match('#^HTTP/\S+ (\d{3})#', $l, $m)) $code = (int)$m[1];
    }
    return ['code' => $code, 'json' => json_decode((string)$r, true), 'body' => (string)$r];
}

function gw_create(array $b): array {
    $g = pay_cfg()['gateway'];
    if ($g === 'sandbox') return gw_sandbox_create($b);
    if ($g === 'payzone') return gw_payzone_create($b);
    throw new RuntimeException('Passerelle non configurée');
}
function gw_status(array $b): ?array {
    $g = $b['gateway'];
    if ($g === 'sandbox') return gw_sandbox_status($b);
    if ($g === 'payzone') return gw_payzone_status($b);
    return null;
}
function gw_notify_url(string $gw): string { return admin_base() . '/pay/notify/' . $gw; }
function gw_return_url(array $b, string $r): string { return admin_base() . '/pay/return/' . $b['ref'] . '?k=' . book_k($b['ref']) . '&r=' . $r; }

/* ---------- Sandbox: pagina de pago simulada. Nunca mueve dinero. ---------- */
function gw_sandbox_create(array $b): array {
    $tok = 'SBX-' . $b['ref'] . '-' . bin2hex(random_bytes(4));
    return ['token' => $tok, 'ctoken' => '', 'url' => admin_base() . '/pay/sandbox?ref=' . $b['ref'] . '&k=' . book_k($b['ref']) . '&t=' . rawurlencode($tok)];
}
function gw_sandbox_status(array $b): ?array {
    $r = q("SELECT * FROM payments WHERE booking_id=? AND gateway='sandbox' AND tx=? ORDER BY id DESC LIMIT 1", [$b['id'], 'sbx:' . $b['gw_token']])->fetch();
    if (!$r) return ['final' => false, 'ok' => false];
    $raw = json_decode((string)$r['raw'], true) ?: [];
    $res = $raw['sandbox_result'] ?? '';
    if ($res === 'success') return ['final' => true, 'ok' => true, 'code' => '000', 'amount_c' => (int)$b['charge_c'], 'currency' => $b['charge_currency'], 'tx' => 'sbx:' . $b['gw_token'], 'raw' => $raw];
    return ['final' => true, 'ok' => false, 'code' => $res === 'cancel' ? 'CANCEL' : 'DECLINED', 'tx' => 'sbx:' . $b['gw_token'], 'raw' => $raw];
}
/** El "lado pasarela" de la simulacion: registra lo que el cliente pulso en la pagina de prueba. */
function gw_sandbox_record(array $b, string $result, string $token): void {
    q('INSERT INTO payments (booking_id,gateway,status,amount_c,currency,tx,raw,created_at) VALUES (?,?,?,?,?,?,?,?)',
      [$b['id'], 'sandbox', 'sbx', (int)$b['charge_c'], $b['charge_currency'], 'sbx:' . $token, json_encode(['sandbox_result' => $result]), now_utc()]);
}

/* ---------- Payzone (Payment Page API) ----------
   Documentacion: developers.payzone.ma/PaymentPageAPI (creacion de pago, notificaciones del servidor, consulta de estado).
   Autenticacion: HTTP Basic con el «originator» (6 cifras) y la contrasena que da Payzone al aprobar la cuenta.
   Lo marcado «A VALIDAR» no figura en la documentacion publica que se pudo leer: se confirma con Payzone / en su sandbox
   y se corrige aqui o por configuracion. Hasta que 'create_path' y 'redirect_tpl' esten rellenados, el driver se niega a funcionar
   (nunca simula un pago). */
function gw_payzone_cfg(): array {
    $c = (pay_cfg()['payzone'] ?? []) + ['base_url' => 'https://paiement.payzone.ma', 'originator' => '', 'password' => '', 'create_path' => '', 'redirect_tpl' => '',
        'status_path' => '/{merchantToken}/status', 'api_version' => '002.50', 'amount_unit' => 'minor'];
    foreach (['originator', 'password', 'create_path', 'redirect_tpl'] as $k) if ($c[$k] === '') throw new RuntimeException("Payzone : paramètre « $k » non renseigné dans config.local.php");
    return $c;
}
function gw_payzone_amount(array $c, int $cents): int|float { return $c['amount_unit'] === 'major' ? $cents / 100 : $cents; }
function gw_payzone_create(array $b): array {
    $c = gw_payzone_cfg();
    $body = [ // A VALIDAR: nombres exactos de los campos segun la tabla «Accepted parameters» de Payzone
        'apiVersion' => $c['api_version'],
        'paymentMode' => 'Single',
        'paymentMethod' => 'CreditCard',
        'ctrlCallbackURL' => gw_notify_url('payzone'),
        'ctrlRedirectURL' => gw_return_url($b, 'back'),
        'ctrlCustomData' => $b['ref'] . '|' . book_k($b['ref']),
        'order' => ['orderID' => $b['ref'], 'amount' => gw_payzone_amount($c, (int)$b['charge_c']), 'currency' => $b['charge_currency'], 'description' => mb_substr('Sabor Voyages ' . $b['ref'], 0, 100)],
        'shopper' => ['name' => $b['customer_name'], 'email' => $b['email']],
    ];
    $r = http_call('POST', rtrim($c['base_url'], '/') . '/' . ltrim($c['create_path'], '/'), $body, $c['originator'] . ':' . $c['password']);
    $j = $r['json'];
    if ($r['code'] !== 200 || !is_array($j) || (string)($j['code'] ?? '') !== '200' || empty($j['merchantToken'])) throw new RuntimeException('Payzone a refusé la création (HTTP ' . $r['code'] . ', ' . mb_substr((string)($j['message'] ?? $r['body']), 0, 160) . ')');
    $url = str_replace(['{customerToken}', '{merchantToken}'], [rawurlencode((string)($j['customerToken'] ?? '')), rawurlencode((string)$j['merchantToken'])], $c['redirect_tpl']);
    return ['token' => (string)$j['merchantToken'], 'ctoken' => (string)($j['customerToken'] ?? ''), 'url' => $url];
}
function gw_payzone_status(array $b): ?array {
    if ($b['gw_token'] === '') return null;
    $c = gw_payzone_cfg();
    $path = str_replace('{merchantToken}', rawurlencode($b['gw_token']), $c['status_path']);
    try { $r = http_call('GET', rtrim($c['base_url'], '/') . '/' . ltrim($path, '/') . '?apiVersion=' . rawurlencode($c['api_version']), null, $c['originator'] . ':' . $c['password']); }
    catch (Throwable $e) { return null; }
    $j = $r['json'];
    if ($r['code'] !== 200 || !is_array($j)) return null;
    // A VALIDAR: ruta exacta del codigo de resultado ("000" = pagado) y del importe en la respuesta de estado
    $code = (string)($j['lastInitialTransaction']['resultCode'] ?? $j['resultCode'] ?? $j['code'] ?? '');
    $amount = $j['order']['amount'] ?? $j['amount'] ?? null;
    $cur = (string)($j['order']['currency'] ?? $j['currency'] ?? '');
    if ($code === '') return ['final' => false, 'ok' => false, 'raw' => $j];
    $cents = $amount === null ? -1 : (int)round(((float)$amount) * ($c['amount_unit'] === 'major' ? 100 : 1));
    return ['final' => true, 'ok' => $code === '000', 'code' => $code, 'amount_c' => $cents, 'currency' => $cur ?: $b['charge_currency'], 'tx' => (string)($j['lastInitialTransaction']['transactionID'] ?? ''), 'raw' => $j];
}
