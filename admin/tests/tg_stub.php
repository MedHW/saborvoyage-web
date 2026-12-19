<?php
/* Falso servidor de la API de Telegram para las pruebas: guarda cada llamada en $SV_TG_LOG y responde ok. */
$m = basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
file_put_contents(getenv('SV_TG_LOG'), json_encode(['m' => $m, 'b' => json_decode(file_get_contents('php://input'), true)], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
header('Content-Type: application/json');
echo json_encode(['ok' => true, 'result' => $m === 'getMe' ? ['id' => 1, 'username' => 'SaborVoyageBot'] : ($m === 'getWebhookInfo' ? ['url' => ''] : ['message_id' => 7])]);
