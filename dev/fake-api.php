<?php
// A stand-in for the Bizway Mensagens API, to try the module without an account. Any key starting with wsk_ works,
// except wsk_wrong. Sent messages are delivered a minute later.
declare(strict_types=1);

$answer = static function (int $status, array $body): bool {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body);
    return true;
};
$key = substr($_SERVER['HTTP_AUTHORIZATION'] ?? '', 7);
if (!str_starts_with($key, 'wsk_') || $key === 'wsk_wrong') {
    return $answer(401, ['statusCode' => 401, 'code' => 'API_KEY_INVALID', 'message' => 'Invalid API key']);
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$store = sys_get_temp_dir() . '/fake-api-messages.json';
$sent = (is_file($store) ? json_decode((string)file_get_contents($store), true) : null) ?: [];

if ($path === '/v1/sessions') {
    return $answer(200, [
        ['id' => 's_official0000000001', 'displayName' => 'Loja oficial', 'provider' => 'META', 'status' => 'connected', 'phone' => '5511987650001'],
        ['id' => 's_qrcode00000000002', 'displayName' => 'Atendimento', 'provider' => 'BAILEYS', 'status' => 'disconnected', 'phone' => '5511987650002'],
    ]);
}
if (preg_match('#^/v1/sessions/([\w-]+)/templates$#', $path, $m)) {
    if ($m[1] !== 's_official0000000001') {
        return $answer(409, ['statusCode' => 409, 'code' => 'TEMPLATES_NOT_SUPPORTED', 'message' => 'Not a Meta session']);
    }
    $t = static fn($name, $body, $vars, $status = 'APPROVED') => [
        'id' => (string)crc32($name), 'name' => $name, 'language' => 'pt_BR', 'category' => 'UTILITY', 'status' => $status,
        'rejectedReason' => null, 'header' => null, 'body' => $body, 'footer' => null, 'variables' => $vars, 'sendable' => $status === 'APPROVED',
    ];
    return $answer(200, ['truncated' => false, 'templates' => [
        $t('pedido_pago', 'Oi, {{1}}! Recebemos o pagamento do pedido {{2}}.', 2),
        $t('pedido_enviado', 'Seu pedido {{1}} saiu para entrega. Rastreio: {{2}} ({{3}})', 3),
        $t('pedido_cancelado', 'O pedido {{1}} foi cancelado.', 1),
        $t('promocao', 'Oferta!', 0, 'PENDING'),
    ]]);
}
if (preg_match('#^/v1/messages/(text|template)$#', $path, $m) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode((string)file_get_contents('php://input'), true);
    $idempotency = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '';
    foreach ($sent as $id => $message) {
        if ($idempotency !== '' && $message['key'] === $idempotency) {
            return $answer(200, ['id' => $id, 'status' => 'queued']);
        }
    }
    $id = sprintf('%08x-0000-4000-8000-%012x', random_int(0, 0xffffffff), random_int(0, 0xffffffffffff));
    $sent[$id] = ['key' => $idempotency, 'at' => time(), 'type' => $m[1], 'body' => $body];
    file_put_contents($store, json_encode($sent));
    error_log('Sent ' . $m[1] . ': ' . json_encode($body, JSON_UNESCAPED_UNICODE));
    return $answer(202, ['id' => $id, 'sessionId' => $body['sessionId'] ?? null, 'type' => $m[1], 'status' => 'queued']);
}
if ($path === '/v1/messages') {
    $out = [];
    foreach (explode(',', (string)($_GET['ids'] ?? '')) as $id) {
        if (isset($sent[$id])) {
            $out[] = ['id' => $id, 'status' => time() - $sent[$id]['at'] > 60 ? 'delivered' : 'sent', 'errorCode' => null, 'error' => null];
        }
    }
    return $answer(200, $out);
}
return $answer(404, ['statusCode' => 404, 'code' => 'NOT_FOUND', 'message' => 'No such route']);
