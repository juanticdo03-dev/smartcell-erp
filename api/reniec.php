<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config/auth_guard.php';
requireAuth();

require_once __DIR__ . '/config/db.php';

$dni = trim($_GET['dni'] ?? '');

if (strlen($dni) !== 8 || !ctype_digit($dni)) {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "El DNI debe contener exactamente 8 dígitos numéricos."
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/*
|--------------------------------------------------------------------------
| 1. Buscar primero en la base de datos local
|--------------------------------------------------------------------------
*/
try {
    $stmt = $pdo->prepare("
        SELECT id, dni, first_name, last_name, phone
        FROM clients
        WHERE dni = ?
          AND deleted_at IS NULL
        LIMIT 1
    ");
    $stmt->execute([$dni]);
    $cliente = $stmt->fetch();

    if ($cliente) {
        echo json_encode([
            "status" => "ok",
            "source" => "local",
            "data" => [
                "dni"              => $cliente['dni'],
                "nombres"          => $cliente['first_name'],
                "apellido_paterno" => $cliente['last_name'],
                "apellido_materno" => "",
                "nombre_completo"  => trim(
                    $cliente['first_name'] . ' ' . $cliente['last_name']
                ),
                "phone"            => $cliente['phone']
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "No se pudo consultar la base de datos local."
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/*
|--------------------------------------------------------------------------
| 2. Cargar credencial de Decolecta
|--------------------------------------------------------------------------
*/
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

/*
|--------------------------------------------------------------------------
| 3. Consultar Decolecta usando file_get_contents (No depende de cURL)
|--------------------------------------------------------------------------
*/
$url = "https://api.decolecta.com/v1/reniec/dni?numero=" . urlencode($dni);

$opciones = [
    'http' => [
        'method'        => 'GET',
        'header'        => "Authorization: Bearer " . $token . "\r\n" .
                           "Accept: application/json\r\n" .
                           "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64)\r\n",
        'timeout'       => 15,
        'ignore_errors' => true
    ],
    'ssl' => [
        'verify_peer'      => true,
        'verify_peer_name' => true
    ]
];

$contexto = stream_context_create($opciones);
$response = @file_get_contents($url, false, $contexto);

if ($response === false) {
    http_response_code(502);
    echo json_encode([
        "status" => "error",
        "message" => "No se pudo conectar con el servicio de consulta de DNI."
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$httpCode = 200;
$headers = [];
if (function_exists('http_get_last_response_headers')) {
    $headers = http_get_last_response_headers();
} else {
    $hdrVar = 'http_response_header';
    $headers = isset($$hdrVar) ? $$hdrVar : [];
}

if (!empty($headers) && is_array($headers)) {
    if (preg_match('/HTTP\/\d\.\d\s+(\d+)/', $headers[0], $coincidencias)) {
        $httpCode = intval($coincidencias[1]);
    }
}

if ($httpCode !== 200) {
    http_response_code(404);
    echo json_encode([
        "status" => "error",
        "message" => "No se encontraron datos para el DNI ingresado."
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$data = json_decode($response, true);

if (!is_array($data)) {
    http_response_code(502);
    echo json_encode([
        "status" => "error",
        "message" => "El servicio de DNI devolvió una respuesta no válida."
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/*
|--------------------------------------------------------------------------
| 4. Normalizar posibles formatos de respuesta
|--------------------------------------------------------------------------
*/
$nombres = trim(
    $data['nombres']
    ?? $data['first_name']
    ?? $data['name']
    ?? ''
);

$apellidoPaterno = trim(
    $data['apellidoPaterno']
    ?? $data['first_last_name']
    ?? $data['apellido_paterno']
    ?? $data['paterno']
    ?? ''
);

$apellidoMaterno = trim(
    $data['apellidoMaterno']
    ?? $data['second_last_name']
    ?? $data['apellido_materno']
    ?? $data['materno']
    ?? ''
);

if ($nombres === '' && $apellidoPaterno === '' && $apellidoMaterno === '') {
    http_response_code(404);
    echo json_encode([
        "status" => "error",
        "message" => "DNI no encontrado."
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$nombreCompleto = trim(
    $nombres . ' ' . $apellidoPaterno . ' ' . $apellidoMaterno
);

echo json_encode([
    "status" => "ok",
    "source" => "reniec",
    "data" => [
        "dni"              => $data['numero']
                              ?? $data['document_number']
                              ?? $dni,
        "nombres"          => $nombres,
        "apellido_paterno" => $apellidoPaterno,
        "apellido_materno" => $apellidoMaterno,
        "nombre_completo"  => $nombreCompleto,
        "phone"            => null
    ]
], JSON_UNESCAPED_UNICODE);

exit;