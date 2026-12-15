<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/auth_guard.php';
requireAuth();

$ruc = trim($_GET['numero'] ?? '');

if (strlen($ruc) !== 11 || !ctype_digit($ruc)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'El RUC debe tener 11 dígitos numéricos exactos.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Cargar credencial de Decolecta (secrets.php con fallback a getenv)
$token = '';
$secretsFile = __DIR__ . '/config/secrets.php';
if (is_file($secretsFile)) {
    $secrets = require $secretsFile;
    if (!empty($secrets['decolecta_token'])) {
        $token = trim($secrets['decolecta_token']);
    }
}
if (empty($token)) {
    $token = trim((string)(getenv('DECOLECTA_TOKEN') ?: ''));
}

if (empty($token)) {
    http_response_code(503);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Servicio de consulta no configurado (falta token).'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$url = "https://api.decolecta.com/v1/ruc/$ruc";

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Authorization: Bearer $token",
    "Accept: application/json"
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr  = curl_error($ch);
curl_close($ch);

if ($response === false || !empty($curlErr)) {
    http_response_code(502);
    echo json_encode(['status' => 'error', 'message' => 'Error de conexión con el servicio externo.'], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code($httpCode ?: 200);
echo $response;
