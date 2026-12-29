<?php
declare(strict_types=1);
require_once __DIR__ . '/langx.php';
/* Adaptadores de pasarela.
   gw_create(reserva)  -> ['url' => a donde mandar al cliente, 'token' => ..., 'ctoken' => ...]
   gw_status(reserva)  -> null si no se puede saber, o ['final','ok','code','amount_c','currency','tx','raw']
   Drivers: 'sandbox' (simulado, solo para pruebas, rotulado TEST) y 'payzone'.
   Config en config.local.php:  'payments' => ['gateway' => 'sandbox'|'payzone'|'none', ...]  (ver LISEZMOI). */

function http_call(string $method, string $url, ?array $json, ?string $basic, array $extra = []): array {
    $hdr = array_merge(['Accept: application/json', 'User-Agent: SaborVoyage/1.0 (+https://saborvoyage.com)'], $extra);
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

/* ---------- Metodos de pago ofrecidos al cliente ----------
   Lista propia en saborvoyage.com (circulos). Un metodo sale SOLO si (1) esta activado en Admin > Moyens de paiement y
   (2) hay un proveedor listo detras (pay_method_ready). Hoy: tarjeta (Payzone). Google/Apple Pay se encienden cuando Payzone
   los activa y nos da el codigo de PayWall (config payzone.method_codes). PayPal no tiene proveedor: sigue apagado.
   Para enchufar un proveedor nuevo (Stripe/PayPal): anadir su adaptador en gw_create/gw_status y devolver true aqui. */
const PAY_METHODS = ['card' => 'Carte bancaire', 'gpay' => 'Google Pay', 'apple' => 'Apple Pay', 'paypal' => 'PayPal'];
function pay_method_code(string $m): string {
    if ($m === 'card') return 'CREDIT_CARD';
    $c = gw_payzone_raw()['method_codes'] ?? [];
    return is_array($c) ? preg_replace('/[^A-Z_]/', '', strtoupper((string)($c[$m] ?? ''))) : '';
}
function pay_method_ready(string $m): bool {
    $g = pay_cfg()['gateway'];
    if ($g === 'none' || !isset(PAY_METHODS[$m])) return false;
    if ($m === 'card') return true;
    if ($g === 'sandbox') return $m !== 'paypal';       // simulacion para probar la lista; nunca mueve dinero
    if ($g !== 'payzone') return false;
    if ($m === 'apple') return true;   // Payzone ya muestra el boton de Apple Pay en su pagina (verificado): sin codigo, el cliente llega a esa misma pagina y lo toca alli; el codigo solo servira para abrirlo directo
    return $m === 'gpay' && pay_method_code($m) !== '';
}
function pay_methods_on(): array {
    $on = []; try { $on = json_decode((string)nt_meta_get('pay_methods'), true) ?: []; } catch (Throwable $e) {}
    return ['card' => true, 'gpay' => !empty($on['gpay']), 'apple' => !empty($on['apple']), 'paypal' => !empty($on['paypal'])];
}
/** Metodos que el cliente puede elegir ahora, en orden. */
function pay_methods_available(): array {
    $on = pay_methods_on(); $o = [];
    foreach (PAY_METHODS as $k => $_) if (!empty($on[$k]) && pay_method_ready($k)) $o[] = $k;
    return $o;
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

/* ---------- Payzone PayWall (documento «Payzone PayWall – step by step tutorial») ----------
   Cobro: el servidor firma un payload JSON (SHA-256 de paywall_secret + json) y el NAVEGADOR lo envia por POST a paywall_url
   (pagina /pay/go/<ref>, que se autoenvia). Aviso servidor-a-servidor: firma HMAC-SHA256 en X-callback-signature (notification_key).
   Estado: con api_base + caller_name + caller_password (OPCIONALES) se relee GET /api/v3/charges/{chargeId} con cabeceras HMAC.
   Sin ellos, el pago se confirma solo con la notificacion firmada (guardada en payments, status 'pznotif'). chargeId = token del intento.
   Los valores de la cuenta (paywall_url, merchant_account, claves, api_base) vienen del fichero «launch credentials» de Payzone
   y se ponen SOLO en config.local.php del servidor:
   'payments' => ['gateway' => 'payzone', 'payzone' => ['paywall_url' => '…', 'merchant_account' => '…', 'paywall_secret' => '…',
       'notification_key' => '…'  (+ opcional: 'api_base', 'caller_name', 'caller_password')]] */
function gw_payzone_cfg(): array {
    $pc = pay_cfg();
    /* error frecuente al copiar: las claves quedan en 'payments' en vez de 'payments' => ['payzone' => [...]] ; se aceptan tambien ahi */
    $loose = array_intersect_key($pc, array_flip(['paywall_url', 'merchant_account', 'paywall_secret', 'notification_key', 'api_base', 'caller_name', 'caller_password', 'skin']));
    $c = (is_array($pc['payzone'] ?? null) ? $pc['payzone'] : []) + $loose + ['paywall_url' => '', 'merchant_account' => '', 'paywall_secret' => '', 'notification_key' => '', 'api_base' => '', 'caller_name' => '', 'caller_password' => '', 'skin' => 'vps-1-vue'];
    foreach (['paywall_url', 'merchant_account', 'paywall_secret', 'notification_key'] as $k) {
        $c[$k] = trim((string)$c[$k]);   // un espace de copier-coller casserait la signature
        if ($c[$k] === '') throw new RuntimeException("Payzone : paramètre « $k » non renseigné dans config.local.php");
    }
    return $c;
}
/** Estado de la configuracion para el registro de errores: dice QUE falta o es raro, jamas el valor de una clave. */
function gw_diag(): string {
    $pc = pay_cfg(); $g = (string)($pc['gateway'] ?? '');
    if ($g !== 'payzone') return ' · gateway=' . $g;
    $c = (is_array($pc['payzone'] ?? null) ? $pc['payzone'] : []) + $pc;
    $miss = []; foreach (['paywall_url', 'merchant_account', 'paywall_secret', 'notification_key'] as $k) if (trim((string)($c[$k] ?? '')) === '') $miss[] = $k;
    $u = trim((string)($c['paywall_url'] ?? '')); $host = $u === '' ? '' : (string)parse_url($u, PHP_URL_HOST);
    $odd = []; foreach (['paywall_url', 'merchant_account', 'paywall_secret', 'notification_key'] as $k) { $v = (string)($c[$k] ?? ''); if ($v !== trim($v) || preg_match('/[\s\'"]/', trim($v))) $odd[] = $k; }
    if ($u !== '' && !preg_match('#^https://#i', $u)) $odd[] = 'paywall_url(sans https)';
    return ' · gateway=payzone · manquants: ' . ($miss ? implode(',', $miss) : 'aucun') . ' · hôte paywall: ' . ($host ?: '?') . ($odd ? ' · espaces/guillemets suspects: ' . implode(',', $odd) : '')
         . (isset($pc['paywall_url']) || isset($pc['merchant_account']) ? ' · note: clés lues dans payments (acceptées, mais le bon emplacement est payments.payzone)' : '');
}
/** Intento de pago: solo reserva un chargeId unico; la firma y el envio al paywall se hacen en /pay/go (gw_payzone_form). */
function gw_payzone_create(array $b): array {
    gw_payzone_cfg();
    $id = $b['ref'] . '-' . bin2hex(random_bytes(4));
    return ['token' => $id, 'ctoken' => '', 'url' => admin_base() . '/pay/go/' . $b['ref'] . '?k=' . book_k($b['ref']) . '&t=' . rawurlencode($id)];
}
/** Payload firmado para el paywall. */
function gw_payzone_payload(array $b, string $chargeId): array {
    $c = gw_payzone_cfg();
    $loc = ['fr' => 'fr_FR', 'en' => 'en_US', 'es' => 'es_ES', 'ar' => 'ar_EG'][$b['lang'] ?? 'fr'] ?? (in_array($b['lang'] ?? '', SITE_LANGS_X, true) ? 'en_US' : 'fr_FR');
    $p = [
        'merchantAccount' => $c['merchant_account'], 'timestamp' => time(), 'skin' => $c['skin'],
        'customerId' => 'c' . substr(hash('sha256', mb_strtolower((string)$b['email'])), 0, 24),
        'customerCountry' => 'MA', 'customerLocale' => $loc,
        'customerName' => mb_substr((string)$b['customer_name'], 0, 100), 'customerEmail' => (string)$b['email'],
        'chargeId' => $chargeId, 'orderId' => $b['ref'],
        'price' => number_format((int)$b['charge_c'] / 100, 2, '.', ''), 'currency' => 'MAD',
        'description' => mb_substr('Sabor Voyage ' . $b['ref'], 0, 100),
        'mode' => 'DEEP_LINK', 'paymentMethod' => (pay_method_code((string)($b['d']['pay_method'] ?? 'card')) ?: 'CREDIT_CARD'), 'showPaymentProfiles' => false,
        'callbackUrl' => gw_notify_url('payzone'),
        'successUrl' => gw_return_url($b, 'success'), 'failureUrl' => gw_return_url($b, 'fail'), 'cancelUrl' => gw_return_url($b, 'cancel'),
    ];
    $json = json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return ['url' => $c['paywall_url'], 'payload' => $json, 'signature' => hash('sha256', $c['paywall_secret'] . $json)];
}
/** PAUSA del cobro con Payzone (29-dic: su pagina responde «Forbidden»). true = el cliente ve un aviso con el WhatsApp, no se le manda a Payzone y NADA se marca como pagado.
 *  Para reactivar: cambiar a false (o poner 'paused' => false en payments de config.local.php). */
const PAY_PAUSED = true;
function pay_paused(): bool { $pc = pay_cfg(); return array_key_exists('paused', $pc) ? !empty($pc['paused']) : PAY_PAUSED; }
function gw_payzone_paused_page(array $b): never {
    $T = [
        'fr' => ['Le paiement en ligne est momentanément indisponible', 'Votre réservation est bien enregistrée. Écrivez-nous sur WhatsApp : nous vous envoyons un lien de paiement.'],
        'en' => ['Online payment is temporarily unavailable', 'Your booking is saved. Message us on WhatsApp and we will send you a payment link.'],
        'es' => ['El pago en línea no está disponible por el momento', 'Su reserva queda registrada. Escríbanos por WhatsApp y le enviamos un enlace de pago.'],
        'ar' => ['الدفع عبر الإنترنت غير متاح مؤقتًا', 'تم تسجيل حجزكم. راسلونا عبر واتساب وسنرسل لكم رابط الدفع.'],
        'de' => ['Die Online-Zahlung ist vorübergehend nicht verfügbar', 'Ihre Buchung ist gespeichert. Schreiben Sie uns per WhatsApp, wir senden Ihnen einen Zahlungslink.'],
        'ru' => ['Онлайн-оплата временно недоступна', 'Ваше бронирование сохранено. Напишите нам в WhatsApp, и мы пришлём ссылку для оплаты.'],
        'zh' => ['在线支付暂时无法使用', '您的预订已保存。请通过 WhatsApp 联系我们，我们将发送付款链接。'],
        'ja' => ['オンライン決済は一時的にご利用いただけません', 'ご予約は保存されています。WhatsAppでご連絡いただければ、お支払いリンクをお送りします。'],
        'ko' => ['온라인 결제를 일시적으로 이용할 수 없습니다', '예약은 저장되었습니다. WhatsApp으로 연락해 주시면 결제 링크를 보내 드립니다.'],
    ];
    $l = isset($T[$b['lang'] ?? '']) ? (string)$b['lang'] : 'fr'; [$h, $t] = $T[$l];
    $wa = trim((string)((doc_get('site', 'main') ?? [])['wa'] ?? '')); $num = preg_replace('/\D/', '', $wa);
    $btn = $num !== '' ? '<p><a href="https://wa.me/' . $num . '?text=' . rawurlencode($b['ref']) . '" style="display:inline-block;padding:12px 22px;border-radius:3px;background:#2a1a12;color:#fff;text-decoration:none">WhatsApp ' . htmlspecialchars($wa, ENT_QUOTES) . '</a></p>' : '';
    http_response_code(503); header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('Retry-After: 3600');
    echo '<!doctype html><html lang="' . $l . '"' . ($l === 'ar' ? ' dir="rtl"' : '') . '><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Sabor Voyage</title>'
       . '<body style="font:16px/1.5 system-ui;text-align:center;padding:56px 20px;color:#2a1a12;max-width:480px;margin:auto"><h1 style="font:600 22px system-ui">' . htmlspecialchars($h, ENT_QUOTES) . '</h1><p>' . htmlspecialchars($t, ENT_QUOTES) . '</p>' . $btn
       . '<p style="color:#7a6a60;font-size:14px">' . htmlspecialchars($b['ref'], ENT_QUOTES) . '</p>';
    exit;
}
/** Pagina que envia el POST al paywall. El secreto nunca sale del servidor; solo el payload y su firma. */
function gw_payzone_go(array $b, string $chargeId): never {
    if (pay_paused()) gw_payzone_paused_page($b);
    $f = gw_payzone_payload($b, $chargeId);
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('Referrer-Policy: origin');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="origin"><title>Paiement sécurisé</title>'
       . '<body style="font:16px system-ui;text-align:center;padding:48px 16px;color:#2a1a12"><p>Redirection vers le paiement sécurisé Payzone…</p>'
       . '<form id="f" method="POST" action="' . htmlspecialchars($f['url'], ENT_QUOTES) . '"><input type="hidden" name="payload" value="' . htmlspecialchars($f['payload'], ENT_QUOTES) . '">'
       . '<input type="hidden" name="signature" value="' . $f['signature'] . '"><noscript><button>Continuer</button></noscript></form><script>document.getElementById("f").submit()</script>';
    exit;
}
/** Cabeceras HMAC de la API (X-MerchantAccount, X-CallerName, X-HMAC-Timestamp, X-HMAC-Signature). */
function gw_payzone_api(string $method, string $path, ?array $body = null): array {
    $c = gw_payzone_cfg();
    $raw = $body === null ? '' : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $ts = (string)time();
    $sig = hash_hmac('sha256', $c['caller_name'] . $c['merchant_account'] . $ts . $path . $raw, $c['caller_password']);
    $hdr = ['Accept: application/json', 'Content-Type: application/json', 'User-Agent: SaborVoyage/1.0 (+https://saborvoyage.com)', 'X-MerchantAccount: ' . $c['merchant_account'],
            'X-CallerName: ' . $c['caller_name'], 'X-HMAC-Timestamp: ' . $ts, 'X-HMAC-Signature: ' . $sig];
    $ch = curl_init(rtrim($c['api_base'], '/') . $path);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => $hdr,
        CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $raw);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new RuntimeException('Réseau : ' . $err);
    return ['code' => $code, 'json' => json_decode((string)$r, true), 'body' => (string)$r];
}
/** Valida la firma de una notificacion: HMAC-SHA256 del cuerpo con notification_key == cabecera X-callback-signature. */
function gw_payzone_notify_ok(string $raw): bool {
    $c = gw_payzone_cfg();
    $h = (string)($_SERVER['HTTP_X_CALLBACK_SIGNATURE'] ?? '');
    return $h !== '' && hash_equals(strtolower(hash_hmac('sha256', $raw, $c['notification_key'])), strtolower($h));
}
/** Ajustes de Payzone tal cual (sin lanzar error si falta algo). */
function gw_payzone_raw(): array { $pc = pay_cfg(); return (is_array($pc['payzone'] ?? null) ? $pc['payzone'] : []) + $pc; }
/** ¿Los cobros de ahora son de PRUEBA? sandbox, 'test' => true en payments.payzone, o claves con aspecto de test (servidor o cuenta con «test/sandbox/demo/uat/staging»). */
function gw_is_test(): bool {
    $g = (string)(pay_cfg()['gateway'] ?? ''); if ($g === 'sandbox') return true; if ($g !== 'payzone') return false;
    $c = gw_payzone_raw(); if (!empty($c['test'])) return true;
    $host = (string)parse_url(trim((string)($c['paywall_url'] ?? '')), PHP_URL_HOST);
    return (bool)preg_match('/test|sandbox|demo|uat|staging/i', $host . ' ' . (string)($c['merchant_account'] ?? ''));
}
/** ¿El aviso/cargo verificado es de PRUEBA? Devuelve el motivo o ''. Cuenta comercial con aspecto de test, banderas de test del propio aviso o tarjeta de prueba conocida (BIN 411111, 424242, 555555, 510510). */
function gw_notice_test_reason(array $raw): string {
    $ma = (string)($raw['merchantAccount'] ?? '');
    if ($ma !== '' && preg_match('/test|sandbox|demo|uat|staging/i', $ma)) return 'compte marchand ' . mb_substr($ma, 0, 40);
    foreach (['test', 'testMode', 'isTest', 'sandbox'] as $k) if (!empty($raw[$k]) && $raw[$k] !== 'false' && $raw[$k] !== '0') return 'indicateur ' . $k;
    if (array_key_exists('livemode', $raw) && ($raw['livemode'] === false || $raw['livemode'] === 'false' || $raw['livemode'] === 0)) return 'livemode=false';
    if (preg_match('/(?<![0-9])(411111|424242|555555|510510)[0-9*xX. -]{6,}/', json_encode($raw, JSON_UNESCAPED_SLASHES) ?: '')) return 'carte de test';
    return '';
}
function gw_payzone_api_on(): bool { $pc = pay_cfg(); $c = (is_array($pc['payzone'] ?? null) ? $pc['payzone'] : []) + $pc; return !empty($c['api_base']) && !empty($c['caller_name']) && !empty($c['caller_password']); }
/** Guarda una notificacion YA verificada por firma. */
function gw_payzone_store_notice(array $b, string $chargeId, string $raw): void {
    q('INSERT INTO payments (booking_id,gateway,status,amount_c,currency,tx,raw,created_at) VALUES (?,?,?,?,?,?,?,?)',
      [$b['id'], 'payzone', 'pznotif', 0, 'MAD', 'pzn:' . mb_substr($chargeId, 0, 70), mb_substr($raw, 0, 8000), now_utc()]);
}
/** Interpreta un cargo (de una notificacion o de la API): solo CHARGED + transaccion APPROVED con resultCode 0 confirma. */
function gw_payzone_interpret(array $j): array {
    $st = (string)($j['status'] ?? '');
    $li = $j['lineItem'] ?? [];
    $amount = isset($li['amount']) ? (int)round(((float)$li['amount']) * 100) : -1;
    $tx = ''; $rc = null;
    /* solo cuenta la transaccion de COBRO aprobada: un REFUND/CREDIT aprobado (aviso de reembolso) no es un segundo cobro */
    foreach ($j['transactions'] ?? [] as $t) if (($t['state'] ?? '') === 'APPROVED' && in_array(strtoupper((string)($t['type'] ?? 'CHARGE')), ['CHARGE', 'SALE', 'CAPTURE', ''], true)) { $tx = (string)($t['gatewayProvidedId'] ?? ''); $rc = $t['resultCode'] ?? null; }
    $out = ['amount_c' => $amount, 'currency' => (string)($li['currency'] ?? ''), 'tx' => $tx ?: (string)($j['internalId'] ?? ''), 'raw' => $j, 'code' => $st];
    if ($st === 'CHARGED') return ['final' => true, 'ok' => ($rc === 0 || $rc === '0') && $tx !== ''] + $out;
    if (in_array($st, ['DECLINED', 'CANCELLED', 'ERROR', 'AUTH_REVERSED'], true)) return ['final' => true, 'ok' => false] + $out;
    return ['final' => false, 'ok' => false] + $out; // pendiente (CHARGE_PENDING, AUTHORIZED…)
}
function gw_payzone_status(array $b): ?array {
    if ($b['gw_token'] === '') return null;
    if (!gw_payzone_api_on()) { // sin API: avisos firmados de ese intento. Los avisos pueden llegar DESORDENADOS (reenvios): un «cobrado» gana siempre; si no, el ultimo estado final; si no, el ultimo.
        $rows = q("SELECT raw FROM payments WHERE booking_id=? AND gateway='payzone' AND status='pznotif' AND tx=? ORDER BY id DESC", [$b['id'], 'pzn:' . $b['gw_token']])->fetchAll();
        $final = null; $last = null;
        foreach ($rows as $row) {
            $j = json_decode((string)$row['raw'], true); if (!is_array($j)) continue;
            $r = gw_payzone_interpret($j);
            if (!empty($r['final']) && !empty($r['ok'])) return $r;
            if ($last === null) $last = $r;
            if ($final === null && !empty($r['final'])) $final = $r;
        }
        return $final ?? $last ?? ['final' => false, 'ok' => false];
    }
    try { $r = gw_payzone_api('GET', '/api/v3/charges/' . rawurlencode($b['gw_token'])); } catch (Throwable $e) { return null; }
    $j = $r['json'];
    if ($r['code'] === 404 || (is_array($j) && ($j['errorCode'] ?? '') === 'entity_not_found_error')) return ['final' => false, 'ok' => false, 'raw' => $j]; // el cliente aun no ha llegado a pagar
    if ($r['code'] !== 200 || !is_array($j) || !isset($j['status'])) return null;
    return gw_payzone_interpret($j);
}

/* ---------- Admin: Moyens de paiement (activar u ocultar cada metodo) ---------- */
function pay_methods_page(array $u): never {
    $err = ''; $ok = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expirée : rechargez la page.';
        elseif (!can_edit($u)) $err = 'Votre rôle est en lecture seule.';
        else {
            $on = ['card' => true]; foreach (['gpay', 'apple', 'paypal'] as $k) $on[$k] = !empty($_POST['m'][$k]);
            nt_meta_set('pay_methods', json_encode($on));
            audit('moyens_paiement', $u, 'payment', '', implode(', ', array_keys(array_filter($on))));
            $ok = 'Enregistré.';
        }
    }
    $on = pay_methods_on(); $gw = pay_cfg()['gateway'];
    $why = ['gpay' => 'Payzone doit d\'abord l\'activer sur votre compte, puis il faut renseigner son code dans la configuration du serveur.', 'apple' => '', 'paypal' => 'Aucun prestataire n\'est branché derrière PayPal : Payzone ne le traite pas.'];
    $rows = '';
    foreach (PAY_METHODS as $k => $label) {
        $ready = pay_method_ready($k); $shown = $k === 'card' ? $gw !== 'none' : (!empty($on[$k]) && $ready);
        $st = $k === 'card' ? ($gw === 'none' ? 'Fermé' : 'Toujours affiché') : (!$ready ? 'Pas encore possible' : (!empty($on[$k]) ? 'Affiché sur le site' : 'Masqué'));
        $rows .= '<label class="ch-sw row"><span><b>' . h($label) . '</b>' . (!$ready && $k !== 'card' ? '<small>' . h($why[$k]) . '</small>' : '') . '</span><span class="bd ' . ($shown ? 'bd-paid' : 'bd-pending') . '">' . h($st) . '</span>'
            . '<input type="checkbox" role="switch" name="m[' . $k . ']" value="1"' . (!empty($on[$k]) ? ' checked' : '') . ($k === 'card' || !can_edit($u) ? ' disabled' : ' onchange="this.form.submit()"') . '></label>';
    }
    $inner = '<h1>Moyens de paiement</h1>' . nt_flash($err, $ok)
      . '<p class="pg-s">Ce que vos clients voient au moment de payer. Un moyen n\'apparaît que s\'il est activé ici <b>et</b> prêt côté prestataire. Chaque interrupteur s\'enregistre tout seul ; l\'état à droite confirme ce que voient les clients.</p>'
      . '<form method="post"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><div class="tr-gc">' . $rows . '</div>'
      . (can_edit($u) ? '<p><button class="sv-btn">Enregistrer</button></p>' : '') . '</form>';
    shell($u, 'pm', 'Moyens de paiement', $inner);
}
